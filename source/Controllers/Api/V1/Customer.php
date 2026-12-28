<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Source\Catalog\Cities;
use Source\Catalog\Stores;
use Source\Core\Connect;
use Source\Delivery\Issues;
use Source\Delivery\Tracking;
use Source\Models\User;
use Source\Orders\Checkout;
use Source\Orders\CustomerOrders;
use Source\Orders\OrderError;
use Source\Orders\PixPayments;
use Source\Orders\Status;
use Source\Platform\Commission;
use Source\Support\ValidationError;

/** Aplicativo do cliente: prévia do total, pedidos, avaliação, endereços e favoritos. */
final class Customer extends Endpoint
{
    private static function store(array $in): object
    {
        return (new Stores())->bySlug(self::str($in, 'store')) ?? throw self::notFound('Loja não encontrada.');
    }

    private static function view(object $o): array
    {
        $steps = [];
        foreach (['created_at' => Status::NEW, 'confirmed_at' => Status::CONFIRMED, 'preparing_at' => Status::PREPARING, 'ready_at' => Status::READY, 'delivering_at' => Status::DELIVERING, 'completed_at' => Status::COMPLETED, 'cancelled_at' => Status::CANCELLED] as $column => $status) {
            if ($o->{$column} !== null) {
                $steps[$status] = self::at($o->{$column});
            }
        }
        $arrival = (new Issues(Connect::getInstance()))->arrival($o);
        return ['id' => $o->uuid, 'number' => (int)$o->number, 'status' => $o->status, 'label' => Status::label($o), 'failed' => Status::failed($o), 'at_door' => (bool)$o->at_door,
            'arrival' => $arrival ? ['arrived_at' => self::at($arrival->arrived_at), 'wait_until' => self::at($arrival->wait_until), 'message' => $arrival->message, 'coming_at' => self::at($arrival->coming_at)] : null, 'type' => $o->type, 'steps' => $steps,
            'store' => ['slug' => $o->store_slug, 'name' => $o->store, 'logo' => $o->store_logo ? asset($o->store_logo) : null, 'phone' => $o->store_phone ?? null],
            'items' => self::items($o), 'subtotal' => cents($o->subtotal), 'fee' => cents($o->delivery_fee), 'discount' => cents($o->discount), 'total' => cents($o->total), 'split' => Commission::splitLines($o, $o->store),
            'payment' => Status::PAYMENTS[$o->payment_method] ?? $o->payment_method, 'pix' => self::pix($o), 'change_for' => $o->change_for !== null ? cents($o->change_for) : null, 'notes' => $o->notes, 'cancel_reason' => $o->cancel_reason,
            'eta' => [self::at(date('Y-m-d H:i:s', strtotime($o->created_at) + 60 * (int)$o->eta_min)), self::at(date('Y-m-d H:i:s', strtotime($o->created_at) + 60 * (int)$o->eta_max))],
            'address' => $o->street !== null ? ['street' => $o->street, 'number' => $o->address_number, 'complement' => $o->complement, 'district' => $o->district, 'city' => $o->city, 'state' => $o->state] : null,
            'delivery_code' => $o->delivery_code,
            'tracking' => (new Tracking(Connect::getInstance()))->forOrder($o),
            'courier' => !empty($o->courier_name) ? explode(' ', $o->courier_name)[0] : null, 'rating' => isset($o->rating) ? (int)$o->rating : null,
            'can_cancel' => $o->status === Status::NEW, 'can_review' => property_exists($o, 'rating') && $o->rating === null && $o->status === Status::COMPLETED];
    }

    /** O código só vai enquanto ainda é para pagar. */
    private static function pix(object $o): ?array
    {
        return $o->pix === null ? null : ['state' => $o->pix->state, 'message' => PixPayments::message($o, $o->store), 'amount' => cents($o->pix->amount), 'receiver' => $o->pix->receiver,
            'code' => $o->pix->state === 'waiting' ? $o->pix->code : null, 'expires_at' => self::at($o->pix->expires_at), 'can_claim' => PixPayments::canClaim($o)];
    }

    public function quote(array $data): void
    {
        $this->run(function (array $in): array {
            $store = self::store($in);
            self::sameCity($store, $in);
            $q = (new Checkout())->quote($store, (array)($in['items'] ?? []), self::str($in, 'type') ?: 'delivery', self::str($in, 'district'), self::str($in, 'coupon'));
            return ['subtotal' => $q['subtotal'], 'fee' => $q['fee'], 'discount' => $q['discount'], 'total' => $q['total'], 'eta' => [$q['eta_min'], $q['eta_max']]];
        });
    }

    public function place(array $data): void
    {
        $this->run(function (array $in): array {
            $user = $this->user();
            $store = self::store($in);
            self::sameCity($store, $in);
            // Só estes campos são lidos: preço nunca vem do aplicativo.
            $names = ['type', 'request_key', 'customer_name', 'customer_phone', 'street', 'address_number', 'complement', 'district', 'zipcode', 'payment_method', 'change_for', 'coupon', 'notes', 'lat', 'lng', 'at_door'];
            $fields = array_combine($names, array_map(static fn(string $k): string => self::str($in, $k), $names));
            $id = (new Checkout())->place($store, ['items' => (array)($in['items'] ?? [])] + $fields, $user->id, 'app');
            return self::view((new CustomerOrders($user->id))->find($id));
        }, 201);
    }

    public function orders(array $data): void
    {
        $this->run(fn(): array => array_map([self::class, 'view'], (new CustomerOrders($this->user()->id))->list()));
    }

    private function order(User $user, array $data): object
    {
        return (new CustomerOrders($user->id))->find((string)$data['id']) ?? throw self::notFound('Pedido não encontrado.');
    }

    public function show(array $data): void
    {
        $this->run(fn(): array => self::view($this->order($this->user(), $data)));
    }

    /** O cliente só cancela enquanto a loja não confirmou. */
    public function cancel(array $data): void
    {
        $this->run(function () use ($data): array {
            $user = $this->user();
            $order = $this->order($user, $data);
            if ($order->status !== Status::NEW) {
                throw new OrderError('A loja já confirmou este pedido. Fale com ela para cancelar.');
            }
            \Source\Orders\Orders::transition(Connect::getInstance(), $order, Status::CANCELLED, $user->id, 'Cancelado pelo cliente');
            return self::view($this->order($user, $data));
        });
    }

    /** "Estou descendo": o entregador vê que o cliente está a caminho. */
    public function coming(array $data): void
    {
        $this->run(function () use ($data): array {
            $user = $this->user();
            (new Issues(Connect::getInstance()))->coming($this->order($user, $data));
            return self::view($this->order($user, $data));
        });
    }

    /** "Já paguei". Só avisa a loja: quem diz que o dinheiro caiu é ela. */
    public function paid(array $data): void
    {
        $this->run(function () use ($data): array {
            $user = $this->user();
            (new PixPayments(Connect::getInstance()))->claim($this->order($user, $data));
            return self::view($this->order($user, $data));
        });
    }

    public function review(array $data): void
    {
        $this->run(function (array $in) use ($data): array {
            $user = $this->user();
            (new CustomerOrders($user->id))->review((string)$data['id'], (int)($in['rating'] ?? 0), self::str($in, 'comment'));
            return self::view($this->order($user, $data));
        });
    }

    private static function addressList(int $userId): array
    {
        $stmt = Connect::getInstance()->prepare('SELECT * FROM customer_addresses WHERE user_id = :u ORDER BY id DESC');
        $stmt->execute(['u' => $userId]);
        return array_map(static fn(object $a): array => ['id' => (int)$a->id, 'label' => $a->label, 'street' => $a->street, 'number' => $a->number, 'complement' => $a->complement,
            'district' => $a->district, 'city' => $a->city, 'state' => $a->state, 'zipcode' => $a->zipcode, 'point' => Tracking::point($a->lat, $a->lng), 'at_door' => (bool)$a->at_door], $stmt->fetchAll());
    }

    public function addresses(array $data): void
    {
        $this->run(fn(): array => self::addressList($this->user()->id));
    }

    private static function sameCity(object $store, array $in): void
    {
        $city = self::str($in, 'city');
        if ($city !== '' && self::str($in, 'type') !== 'pickup') {
            Cities::requireDelivery($store, $city, self::str($in, 'state'));
        }
    }

    /** Campos do endereço já conferidos, prontos para gravar. */
    private static function addressFields(array $in): array
    {
        $cut = static fn(string $k, int $n): string => mb_substr(trim(self::str($in, $k)), 0, $n);
        if ($cut('street', 160) === '' || $cut('number', 20) === '' || $cut('district', 80) === '' || $cut('city', 80) === '' || !preg_match('/^[A-Za-z]{2}$/', $cut('state', 2))) {
            throw new ValidationError('Preencha rua, número, bairro, cidade e estado.');
        }
        $city = (new Cities())->require($cut('city', 80), $cut('state', 2));
        $zip = digits(self::str($in, 'zipcode'));
        $point = Tracking::point($in['lat'] ?? null, $in['lng'] ?? null);
        return ['l' => $cut('label', 40) ?: 'Casa', 's' => $cut('street', 160), 'n' => $cut('number', 20), 'c' => $cut('complement', 80) ?: null, 'd' => $cut('district', 80),
            'ci' => $city->city, 'st' => $city->state, 'z' => strlen($zip) === 8 ? $zip : null, 'lat' => $point['lat'] ?? null, 'lng' => $point['lng'] ?? null, 'ad' => (int)!empty($in['at_door'])];
    }

    public function addAddress(array $data): void
    {
        $this->run(function (array $in): array {
            $user = $this->user();
            $fields = self::addressFields($in);
            if (count(self::addressList($user->id)) >= 20) {
                throw new ValidationError('Você já tem 20 endereços salvos. Apague um para adicionar outro.');
            }
            Connect::getInstance()->prepare('INSERT INTO customer_addresses (user_id, label, street, number, complement, district, city, state, zipcode, lat, lng, at_door) VALUES (:u, :l, :s, :n, :c, :d, :ci, :st, :z, :lat, :lng, :ad)')
                ->execute(['u' => $user->id] + $fields);
            return self::addressList($user->id);
        }, 201);
    }

    /** Pedido já feito não muda: ele guarda a própria cópia do endereço. */
    public function editAddress(array $data): void
    {
        $this->run(function (array $in) use ($data): array {
            $user = $this->user();
            $id = (int)$data['id'];
            if (!in_array($id, array_column(self::addressList($user->id), 'id'), true)) {
                throw self::notFound('Endereço não encontrado.');
            }
            Connect::getInstance()->prepare('UPDATE customer_addresses SET label = :l, street = :s, number = :n, complement = :c, district = :d, city = :ci, state = :st, zipcode = :z, lat = :lat, lng = :lng, at_door = :ad WHERE id = :i AND user_id = :u')
                ->execute(['i' => $id, 'u' => $user->id] + self::addressFields($in));
            return self::addressList($user->id);
        });
    }

    public function removeAddress(array $data): void
    {
        $this->run(function () use ($data): array {
            $user = $this->user();
            Connect::getInstance()->prepare('DELETE FROM customer_addresses WHERE id = :i AND user_id = :u')->execute(['i' => (int)$data['id'], 'u' => $user->id]);
            return self::addressList($user->id);
        });
    }

    public function favorites(array $data): void
    {
        $this->run(fn(): array => array_map([Api::class, 'summary'], (new Stores())->list(['favorites_of' => $this->user()->id])));
    }

    public function favorite(array $data): void
    {
        $this->run(function (array $in): array {
            $user = $this->user();
            $on = !empty($in['favorite']);
            $sql = $on ? 'INSERT IGNORE INTO favorites (store_id, user_id) VALUES (:s, :u)' : 'DELETE FROM favorites WHERE store_id = :s AND user_id = :u';
            Connect::getInstance()->prepare($sql)->execute(['s' => self::store($in)->id, 'u' => $user->id]);
            return ['favorite' => $on];
        });
    }
}
