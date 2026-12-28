<?php

declare(strict_types=1);

namespace Source\Orders;

use PDO;
use Source\Catalog\Stores;
use Source\Core\Connect;
use Source\Delivery\Issues;
use Source\Delivery\Tracking;
use Source\Platform\Commission;
use Source\Platform\Modules;

/**
 * Fechamento do pedido. O navegador manda só o que foi escolhido (produto, quantidade, adicionais);
 * preço, taxa, desconto e disponibilidade são sempre os do banco.
 */
final class Checkout
{
    private PDO $db;

    public function __construct(?PDO $pdo = null)
    {
        $this->db = $pdo ?? Connect::getInstance();
    }

    public static function districtKey(string $district): string
    {
        return str_slug($district);
    }

    /**
     * Calcula o pedido sem gravar. Valores em centavos.
     * @param list<array{id?:mixed,qty?:mixed,options?:mixed}> $items
     * @return array{items:list<array>,subtotal:int,fee:int,courier_fee:int,discount:int,total:int,commission:int,free_delivery:bool,coupon_id:?int,eta_min:int,eta_max:int}
     */
    public function quote(object $store, array $items, string $type, string $district = '', string $coupon = '', bool $lock = false): array
    {
        if (!isset(Status::TYPES[$type])) {
            throw new OrderError('Escolha entrega ou retirada.');
        }
        if ($items === [] || count($items) > 60) {
            throw new OrderError($items === [] ? 'Seu carrinho está vazio.' : 'O carrinho tem itens demais para um pedido só.');
        }
        // Módulo desligado vale aqui, no fechamento, e não só na tela: site, aplicativo e painel passam por este cálculo.
        $modules = (new Modules($this->db))->forTenant((int)$store->tenant_id);
        if ($type === 'delivery' && !in_array('entrega', $modules, true)) {
            throw new OrderError('Esta loja não faz entrega. Escolha retirar na loja.');
        }
        $promos = in_array('promocoes', $modules, true);
        $lines = [];
        $subtotal = 0;
        $findProduct = $this->db->prepare('SELECT * FROM products WHERE uuid = :u AND store_id = :s AND available = 1 AND deleted_at IS NULL');
        $findOption = $this->db->prepare('SELECT * FROM product_options WHERE id = :o AND product_id = :p AND available = 1');
        foreach ($items as $item) {
            $qty = filter_var(is_array($item) ? ($item['qty'] ?? null) : null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99]]);
            if ($qty === false) {
                throw new OrderError('Confira a quantidade dos itens.');
            }
            $findProduct->execute(['u' => (string)($item['id'] ?? ''), 's' => $store->id]);
            $product = $findProduct->fetch();
            if (!$product) {
                throw new OrderError('Um item do carrinho não está mais disponível. Remova e tente de novo.');
            }
            $unit = cents($promos ? $product->promo_price ?? $product->price : $product->price);
            $names = [];
            foreach (array_unique(array_map('intval', (array)($item['options'] ?? []))) as $optionId) {
                $findOption->execute(['o' => $optionId, 'p' => $product->id]);
                $option = $findOption->fetch();
                if (!$option) {
                    throw new OrderError('Um adicional de ' . $product->name . ' não está mais disponível.');
                }
                $unit += cents($option->price);
                $names[] = $option->name;
            }
            $lines[] = ['product_id' => (int)$product->id, 'name' => $product->name, 'options_text' => $names ? implode(', ', $names) : null,
                'image' => $product->image, 'quantity' => $qty, 'unit' => $unit, 'total' => $unit * $qty];
            $subtotal += $unit * $qty;
        }

        $fee = $courierFee = 0;
        $etaMin = (int)$store->prep_minutes;
        $etaMax = $etaMin + 10;
        if ($type === 'delivery') {
            if (trim($district) === '') {
                throw new OrderError('Informe o bairro para calcular a entrega.');
            }
            $stmt = $this->db->prepare('SELECT * FROM delivery_areas WHERE store_id = :s AND district_key = :d AND active = 1');
            $stmt->execute(['s' => $store->id, 'd' => self::districtKey($district)]);
            $area = $stmt->fetch();
            if (!$area) {
                throw new OrderError('Esta loja ainda não entrega em ' . mb_substr(trim($district), 0, 60) . '.');
            }
            // A taxa é a soma do que a loja paga ao entregador com o que ela quer ganhar. Entrega grátis não tira nada dele.
            $courierFee = cents($area->fee) - cents($area->store_gain);
            $fee = $area->free_over !== null && $subtotal >= cents($area->free_over) ? 0 : cents($area->fee);
            [$etaMin, $etaMax] = [(int)$area->eta_min, (int)$area->eta_max];
        }
        if ($type !== 'counter' && $subtotal < cents($store->min_order)) {
            throw new OrderError('O pedido mínimo desta loja é ' . money(cents($store->min_order)) . '.');
        }

        if (trim($coupon) !== '' && !in_array('cupons', $modules, true)) {
            throw new OrderError('Esta loja não aceita cupons.');
        }
        [$couponId, $discount, $shipping] = trim($coupon) === '' ? [null, 0, false] : $this->coupon((int)$store->id, $coupon, $subtotal, $fee, $lock);
        $base = $type === 'counter' ? 0 : $subtotal - ($shipping ? 0 : $discount);
        return ['items' => $lines, 'subtotal' => $subtotal, 'fee' => $fee, 'courier_fee' => $courierFee, 'discount' => $discount,
            'total' => $subtotal + $fee - $discount, 'commission' => Commission::of($base, Commission::rate($this->db, (int)$store->tenant_id)),
            'free_delivery' => $courierFee > 0 && ($fee === 0 || $shipping), 'coupon_id' => $couponId, 'eta_min' => $etaMin, 'eta_max' => $etaMax];
    }

    /** @return array{0:int,1:int,2:bool} id, desconto em centavos e se o desconto é da entrega */
    private function coupon(int $storeId, string $code, int $subtotal, int $fee, bool $lock): array
    {
        $stmt = $this->db->prepare('SELECT * FROM coupons WHERE store_id = :s AND code = :c AND active = 1 AND (expires_on IS NULL OR expires_on >= CURDATE())' . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute(['s' => $storeId, 'c' => mb_strtoupper(trim($code))]);
        $coupon = $stmt->fetch();
        if (!$coupon) {
            throw new OrderError('Cupom inválido ou vencido.');
        }
        if ($subtotal < cents($coupon->min_order)) {
            throw new OrderError('Este cupom vale para pedidos a partir de ' . money(cents($coupon->min_order)) . '.');
        }
        if ($coupon->max_uses !== null) {
            $used = $this->db->prepare("SELECT COUNT(*) FROM orders WHERE coupon_id = :c AND status <> 'cancelled'");
            $used->execute(['c' => $coupon->id]);
            if ((int)$used->fetchColumn() >= (int)$coupon->max_uses) {
                throw new OrderError('Este cupom já atingiu o limite de usos.');
            }
        }
        $discount = match ($coupon->type) {
            'percent' => (int)round($subtotal * (float)$coupon->value / 100),
            'shipping' => $fee,
            default => cents($coupon->value),
        };
        return [(int)$coupon->id, min($discount, $coupon->type === 'shipping' ? $fee : $subtotal), $coupon->type === 'shipping'];
    }

    /**
     * Grava o pedido. Repetir a mesma request_key devolve o pedido já criado.
     * @return string uuid do pedido
     */
    public function place(object $store, array $input, ?int $userId, string $channel = 'site'): string
    {
        $type = (string)($input['type'] ?? '');
        $key = (string)($input['request_key'] ?? '');
        $key = preg_match('/^[0-9a-f-]{36}$/', $key) ? $key : null;
        if ($key !== null && ($existing = $this->findByKey((int)$store->id, $key, $userId)) !== null) {
            return $existing;
        }
        if ($type !== 'counter' && !$store->open) {
            throw new OrderError('A loja está fechada agora.');
        }
        if ($type === 'counter' && $channel !== 'painel' || $type === 'pickup' && !(int)$store->accepts_pickup) {
            throw new OrderError('Esta forma de pedido não está disponível nesta loja.');
        }
        $text = static fn(string $k, int $max): ?string => ($v = mb_substr(trim((string)($input[$k] ?? '')), 0, $max)) !== '' ? $v : null;
        $name = $text('customer_name', 160) ?? ($type === 'counter' ? 'Balcão' : null);
        $phone = digits($input['customer_phone'] ?? '');
        if ($name === null || mb_strlen($name) < 2) {
            throw new OrderError('Informe o nome de quem vai receber.');
        }
        if ($type !== 'counter' && !preg_match('/^\d{10,11}$/', $phone)) {
            throw new OrderError('Informe um telefone com DDD.');
        }
        if ($type === 'delivery' && ($text('street', 160) === null || $text('address_number', 20) === null)) {
            throw new OrderError('Informe a rua e o número da entrega.');
        }
        $payment = (string)($input['payment_method'] ?? '');
        if (!isset(Status::PAYMENTS[$payment])) {
            throw new OrderError('Escolha a forma de pagamento.');
        }

        $online = $payment === PixPayments::METHOD;
        // Só o aplicativo mostra o código para pagar.
        if ($online && ($channel !== 'app' || $userId === null || $type === 'counter' || !PixPayments::accepts($store))) {
            throw new OrderError('Esta loja não recebe Pix pelo aplicativo. Escolha outra forma de pagamento.');
        }
        if ($type !== 'counter' && !$online && (new Issues($this->db))->held($userId, $phone)) {
            throw new OrderError('Seu último pedido não pôde ser entregue. Antes de um novo pedido com pagamento na entrega, a equipe Hunger precisa falar com você.'
                . ($channel === 'app' && PixPayments::accepts($store) ? ' Para pedir agora, pague por Pix no aplicativo.' : ''), 'delivery_hold');
        }

        $this->db->beginTransaction();
        try {
            $q = $this->quote($store, (array)($input['items'] ?? []), $type, (string)($input['district'] ?? ''), (string)($input['coupon'] ?? ''), true);
            $change = $payment === 'cash' && trim((string)($input['change_for'] ?? '')) !== '' ? parse_money($input['change_for']) : null;
            if ($change !== null && $change < $q['total']) {
                throw new OrderError('O troco precisa ser para um valor maior que o total (' . money($q['total']) . ').');
            }
            if ($online && $q['total'] <= 0) {
                throw new OrderError('Este pedido não tem valor a pagar. Escolha outra forma de pagamento.');
            }
            $this->db->prepare('UPDATE stores SET last_order_number = LAST_INSERT_ID(last_order_number + 1) WHERE id = :s')->execute(['s' => $store->id]);
            $number = (int)$this->db->lastInsertId();
            $uuid = (string)$this->db->query('SELECT UUID()')->fetchColumn();
            $delivery = $type === 'delivery';
            $point = $delivery ? Tracking::point($input['lat'] ?? null, $input['lng'] ?? null) : null;
            $row = [
                'uuid' => $uuid, 'tenant_id' => $store->tenant_id, 'store_id' => $store->id, 'number' => $number, 'request_key' => $key, 'user_id' => $userId,
                'type' => $type, 'courier_pool' => $delivery && $this->ownTeam((int)$store->id) ? 'store' : 'hunger', 'channel' => $channel, 'customer_name' => $name, 'customer_phone' => $phone !== '' ? $phone : null,
                'street' => $delivery ? $text('street', 160) : null, 'address_number' => $delivery ? $text('address_number', 20) : null,
                'complement' => $delivery ? $text('complement', 80) : null, 'district' => $delivery ? $text('district', 80) : null,
                'city' => $delivery ? $store->city : null, 'state' => $delivery ? $store->state : null,
                'zipcode' => $delivery && strlen(digits($input['zipcode'] ?? '')) === 8 ? digits($input['zipcode']) : null,
                'lat' => $point['lat'] ?? null, 'lng' => $point['lng'] ?? null, 'at_door' => (int)($delivery && !empty($input['at_door'])),
                'subtotal' => decimal($q['subtotal']), 'delivery_fee' => decimal($q['fee']), 'courier_fee' => decimal($q['courier_fee']),
                'discount' => decimal($q['discount']), 'total' => decimal($q['total']), 'commission' => decimal($q['commission']), 'free_delivery' => (int)$q['free_delivery'], 'coupon_id' => $q['coupon_id'],
                'payment_method' => $payment, 'change_for' => $change !== null ? decimal($change) : null, 'notes' => $text('notes', 255),
                'eta_min' => $q['eta_min'], 'eta_max' => $q['eta_max'],
            ];
            $columns = array_keys($row);
            $this->db->prepare('INSERT INTO orders (' . implode(',', $columns) . ') VALUES (:' . implode(',:', $columns) . ')')->execute($row);
            $orderId = (int)$this->db->lastInsertId();
            $insert = $this->db->prepare('INSERT INTO order_items (tenant_id, store_id, order_id, product_id, name, options_text, image, quantity, unit_price, total)
                VALUES (:t, :s, :o, :p, :n, :x, :i, :q, :u, :l)');
            foreach ($q['items'] as $l) {
                $insert->execute(['t' => $store->tenant_id, 's' => $store->id, 'o' => $orderId, 'p' => $l['product_id'], 'n' => $l['name'], 'x' => $l['options_text'],
                    'i' => $l['image'], 'q' => $l['quantity'], 'u' => decimal($l['unit']), 'l' => decimal($l['total'])]);
            }
            if ($online) {
                (new PixPayments($this->db))->open($orderId, $store, $number, $q['total']);
            }
            $this->db->prepare("INSERT INTO order_events (order_id, status, user_id) VALUES (:o, 'new', :u)")->execute(['o' => $orderId, 'u' => $userId]);
            $this->db->commit();
            return $uuid;
        } catch (\Throwable $error) {
            $this->db->rollBack();
            // Dois envios ao mesmo tempo com a mesma chave: o segundo devolve o pedido do primeiro.
            if ($key !== null && $error instanceof \PDOException && $error->getCode() === '23000' && ($existing = $this->findByKey((int)$store->id, $key, $userId)) !== null) {
                return $existing;
            }
            throw $error;
        }
    }

    /** A loja que entrega com a própria equipe já nasce como quem leva; ao ficar pronto, o pedido ainda pode passar para o Hunger. */
    private function ownTeam(int $storeId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM stores s WHERE s.id = :s AND s.own_delivery = 1 AND EXISTS (SELECT 1 FROM store_couriers m WHERE m.store_id = s.id)');
        $stmt->execute(['s' => $storeId]);
        return (bool)$stmt->fetchColumn();
    }

    private function findByKey(int $storeId, string $key, ?int $userId): ?string
    {
        $stmt = $this->db->prepare('SELECT uuid FROM orders WHERE store_id = :s AND request_key = :k AND user_id <=> :u');
        $stmt->execute(['s' => $storeId, 'k' => $key, 'u' => $userId]);
        return $stmt->fetchColumn() ?: null;
    }
}
