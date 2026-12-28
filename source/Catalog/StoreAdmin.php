<?php

declare(strict_types=1);

namespace Source\Catalog;

use Source\Orders\Checkout;
use Source\Platform\Commission;
use Source\Platform\Modules;
use Source\Support\Audit;
use Source\Support\MapPoint;
use Source\Support\ValidationError;
use Source\Tenancy\TenantContext;
use Source\Tenancy\TenantRepository;

/** Cadastros da loja em uso no painel: cardápio, cupons, horários, área de entrega, dados e avaliações. */
final class StoreAdmin extends TenantRepository
{
    /** @return list<object> */
    private function all(string $sql, array $extra = [], string $alias = ''): array
    {
        [$scope, $bind] = $this->storeScope($alias);
        $stmt = $this->db()->prepare(str_replace('{scope}', $scope, $sql));
        $stmt->execute($bind + $extra);
        return $stmt->fetchAll();
    }

    private function run(string $sql, array $extra = []): int
    {
        [$scope, $bind] = $this->storeScope();
        $stmt = $this->db()->prepare(str_replace('{scope}', $scope, $sql));
        $stmt->execute($bind + $extra);
        return $stmt->rowCount();
    }

    private function insert(string $table, array $row): int
    {
        $row = $this->scopeValues() + $row;
        $cols = array_keys($row);
        $this->db()->prepare("INSERT INTO {$table} (" . implode(',', $cols) . ') VALUES (:' . implode(',:', $cols) . ')')->execute($row);
        return (int)$this->db()->lastInsertId();
    }

    private static function text(array $d, string $k, int $max, ?string $required = null): ?string
    {
        $v = mb_substr(trim((string)($d[$k] ?? '')), 0, $max);
        if ($v === '' && $required !== null) {
            throw new ValidationError($required);
        }
        return $v !== '' ? $v : null;
    }

    private static function price(array $d, string $k, string $message, bool $optional = false): ?string
    {
        if ($optional && trim((string)($d[$k] ?? '')) === '') {
            return null;
        }
        $cents = parse_money($d[$k] ?? '');
        if ($cents === null) {
            throw new ValidationError($message);
        }
        return decimal($cents);
    }

    /** Com Promoções desligado, o preço promocional guardado não aparece nem muda. */
    public function hasPromos(): bool
    {
        return (new Modules())->enabled('promocoes', TenantContext::requireTenant());
    }

    /** Comissão desta loja, em centésimos de por cento. */
    public function commission(): int
    {
        return Commission::rate($this->db(), TenantContext::requireTenant());
    }

    public function store(): object
    {
        $stmt = $this->db()->prepare('SELECT s.*, c.name AS cuisine FROM stores s LEFT JOIN cuisines c ON c.id = s.cuisine_id WHERE s.id = :s AND s.tenant_id = :t');
        $stmt->execute(['s' => TenantContext::requireStore(), 't' => TenantContext::requireTenant()]);
        return $stmt->fetch();
    }

    /** @return list<object> lojas que a pessoa pode abrir */
    public function options(): array
    {
        $ids = TenantContext::storeIds();
        if ($ids === []) {
            return [];
        }
        $stmt = $this->db()->prepare('SELECT uuid, name FROM stores WHERE tenant_id = ? AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY name');
        $stmt->execute([TenantContext::requireTenant(), ...$ids]);
        return $stmt->fetchAll();
    }

    /** Cardápio completo, com itens pausados. @return list<object> */
    public function menu(): array
    {
        $cats = $this->all('SELECT * FROM menu_categories WHERE {scope} ORDER BY position, id');
        $products = [];
        $all = $this->all('SELECT * FROM products WHERE {scope} AND deleted_at IS NULL ORDER BY position, id');
        Choices::attach($this->db(), $all, true);
        foreach ($all as $p) {
            $products[(int)$p->category_id][] = $p;
        }
        foreach ($cats as $c) {
            $c->products = $products[(int)$c->id] ?? [];
        }
        return $cats;
    }

    public function product(string $uuid): ?object
    {
        $p = $this->all('SELECT * FROM products WHERE {scope} AND uuid = :u AND deleted_at IS NULL', ['u' => $uuid])[0] ?? null;
        if ($p !== null) {
            Choices::attach($this->db(), [$p], true);
        }
        return $p;
    }

    public function addCategory(array $d): void
    {
        $id = $this->insert('menu_categories', ['name' => self::text($d, 'name', 80, 'Dê um nome para a categoria.'), 'position' => count($this->all('SELECT id FROM menu_categories WHERE {scope}')) + 1]);
        Audit::record('create', 'menu_categories', $id, null, ['name' => $d['name']]);
    }

    public function removeCategory(int $id): void
    {
        if ($this->all('SELECT id FROM products WHERE {scope} AND category_id = :c LIMIT 1', ['c' => $id]) !== []) {
            throw new ValidationError('Esta categoria tem ou já teve produtos. Mova os produtos para outra categoria e renomeie esta, se precisar.');
        }
        $this->run('DELETE FROM menu_categories WHERE {scope} AND id = :c', ['c' => $id]);
        Audit::record('delete', 'menu_categories', $id);
    }

    public function saveProduct(?string $uuid, array $d, ?array $file): void
    {
        $category = (int)($d['category_id'] ?? 0);
        if ($this->all('SELECT id FROM menu_categories WHERE {scope} AND id = :c', ['c' => $category]) === []) {
            throw new ValidationError('Escolha a categoria do produto.');
        }
        $row = [
            'category_id' => $category, 'name' => self::text($d, 'name', 120, 'Dê um nome para o produto.'), 'description' => self::text($d, 'description', 255),
            'price' => self::price($d, 'price', 'Informe o preço, por exemplo 32,90.'), 'promo_price' => self::price($d, 'promo_price', 'Confira o preço promocional.', true),
            'available' => empty($d['available']) ? 0 : 1,
        ];
        if (!$this->hasPromos()) {
            unset($row['promo_price']);
        } elseif ($row['promo_price'] !== null && cents($row['promo_price']) >= cents($row['price'])) {
            throw new ValidationError('O preço promocional precisa ser menor que o preço normal.');
        }
        // O último campo do formulário prova que ele chegou inteiro; sem ele, salvar apagaria opções.
        if (!isset($d['groups_end']) && (isset($d['groups']) || isset($d['option_name']))) {
            throw new ValidationError('O formulário não chegou completo. Abra o produto de novo e repita a mudança.');
        }
        $groups = isset($d['groups_end']) ? Choices::fromForm((array)($d['groups'] ?? [])) : null;
        $image = self::storeImage($file);
        if ($image !== null) {
            $row['image'] = $image;
        }
        $db = $this->db();
        $before = null;
        $db->beginTransaction();
        try {
            if ($uuid === null) {
                $id = $this->insert('products', $row + ['uuid' => self::uuid()]);
                Audit::record('create', 'products', $id, null, $row);
            } else {
                $before = $this->product($uuid) ?? throw new ValidationError('Produto não encontrado.');
                $id = (int)$before->id;
                $this->run('UPDATE products SET ' . implode(', ', array_map(static fn(string $k): string => "{$k} = :{$k}", array_keys($row))) . ' WHERE {scope} AND id = :id', $row + ['id' => $id]);
                Audit::record('update', 'products', $id, array_intersect_key((array)$before, $row), $row);
            }
            if ($groups !== null) {
                $this->saveGroups($id, $before->groups ?? [], $groups);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /** Grupo e opção que continuam mantêm o id: é ele que está nos carrinhos já montados. @param list<object> $before */
    private function saveGroups(int $product, array $before, array $groups): void
    {
        $old = ['option_groups' => array_map(static fn(object $g): int => (int)$g->id, $before), 'product_options' => []];
        $parent = [];
        foreach ($before as $g) {
            foreach ($g->options as $o) {
                $old['product_options'][] = (int)$o->id;
                $parent[(int)$o->id] = (int)$g->id;
            }
        }
        $kept = ['option_groups' => [], 'product_options' => []];
        $put = function (string $table, int $id, array $row) use ($old, &$kept): int {
            if (in_array($id, $old[$table], true) && !in_array($id, $kept[$table], true)) {
                $this->run("UPDATE {$table} SET " . implode(', ', array_map(static fn(string $k): string => "{$k} = :{$k}", array_keys($row))) . ' WHERE {scope} AND id = :id', $row + ['id' => $id]);
            } else {
                $id = $this->insert($table, $row);
            }
            return $kept[$table][] = $id;
        };
        foreach ($groups as $g) {
            $group = $put('option_groups', $g['id'], $g['row'] + ['product_id' => $product]);
            foreach ($g['options'] as $o) {
                $put('product_options', ($parent[$o['id']] ?? 0) === $group ? $o['id'] : 0, $o['row'] + ['product_id' => $product, 'group_id' => $group]);
            }
        }
        foreach ($old as $table => $ids) {
            foreach (array_diff($ids, $kept[$table]) as $id) {
                $this->run("DELETE FROM {$table} WHERE {scope} AND id = :id", ['id' => $id]);
            }
        }
    }

    public function toggleProduct(string $uuid): void
    {
        $this->run('UPDATE products SET available = 1 - available WHERE {scope} AND uuid = :u AND deleted_at IS NULL', ['u' => $uuid]);
        Audit::record('update', 'products', $uuid, null, ['available' => 'alternado']);
    }

    /** Tira do cardápio sem apagar: pedidos antigos continuam íntegros. */
    public function removeProduct(string $uuid): void
    {
        $this->run('UPDATE products SET deleted_at = NOW(), available = 0 WHERE {scope} AND uuid = :u', ['u' => $uuid]);
        Audit::record('delete', 'products', $uuid);
    }

    public function setPromo(string $uuid, string $price): void
    {
        $p = $this->product($uuid) ?? throw new ValidationError('Produto não encontrado.');
        $promo = self::price(['p' => $price], 'p', 'Informe o preço promocional, por exemplo 24,90.', true);
        if ($promo !== null && (cents($promo) >= cents($p->price) || cents($promo) <= 0)) {
            throw new ValidationError('O preço promocional precisa ser menor que ' . money(cents($p->price)) . '.');
        }
        $this->run('UPDATE products SET promo_price = :v WHERE {scope} AND id = :id', ['v' => $promo, 'id' => $p->id]);
        Audit::record('update', 'products', (int)$p->id, ['promo_price' => $p->promo_price], ['promo_price' => $promo]);
    }

    /** Foto enviada: confere o conteúdo, reduz e grava como WebP em storage/uploads. */
    public static function storeImage(?array $file, int $width = 900): ?string
    {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 6 * 1048576 || !is_uploaded_file($file['tmp_name'])) {
            throw new ValidationError('A foto precisa ter até 6 MB.');
        }
        $info = @getimagesize($file['tmp_name']);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] * $info[1] > 40000000) {
            throw new ValidationError('Envie uma foto em JPG, PNG ou WebP.');
        }
        $source = imagecreatefromstring((string)file_get_contents($file['tmp_name']));
        if ($source === false) {
            throw new ValidationError('Não consegui ler esta foto. Tente outra.');
        }
        imagepalettetotruecolor($source);
        $image = $info[0] > $width ? imagescale($source, $width) : $source;
        $name = bin2hex(random_bytes(16)) . '.webp';
        imagewebp($image, CONF_ROOT . '/storage/uploads/' . $name, 84);
        return 'foto/' . $name;
    }

    /** @return list<object> */
    public function coupons(): array
    {
        return $this->all("SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.coupon_id = c.id AND o.status <> 'cancelled') AS uses FROM coupons c WHERE {scope} ORDER BY c.active DESC, c.id DESC", [], 'c');
    }

    public function addCoupon(array $d): void
    {
        $code = mb_strtoupper(trim((string)($d['code'] ?? '')));
        if (!preg_match('/^[A-Z0-9]{3,30}$/', $code)) {
            throw new ValidationError('O código do cupom usa só letras e números, com 3 a 30 caracteres.');
        }
        $type = (string)($d['type'] ?? '');
        if (!in_array($type, ['percent', 'fixed', 'shipping'], true)) {
            throw new ValidationError('Escolha o tipo de desconto.');
        }
        $value = $type === 'shipping' ? '0.00' : self::price($d, 'value', 'Informe o valor do desconto.');
        if ($type !== 'shipping' && (cents($value) <= 0 || $type === 'percent' && cents($value) > 10000)) {
            throw new ValidationError('Confira o valor do desconto.');
        }
        $expires = (string)($d['expires_on'] ?? '');
        $max = (int)($d['max_uses'] ?? 0);
        if ($this->all('SELECT id FROM coupons WHERE {scope} AND code = :c', ['c' => $code]) !== []) {
            throw new ValidationError('Já existe um cupom com este código.');
        }
        $id = $this->insert('coupons', ['code' => $code, 'type' => $type, 'value' => $value, 'min_order' => self::price($d, 'min_order', 'Confira o pedido mínimo.', true) ?? '0.00',
            'max_uses' => $max > 0 ? $max : null, 'expires_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $expires) ? $expires : null]);
        Audit::record('create', 'coupons', $id, null, ['code' => $code]);
    }

    public function toggleCoupon(int $id): void
    {
        $this->run('UPDATE coupons SET active = 1 - active WHERE {scope} AND id = :id', ['id' => $id]);
        Audit::record('update', 'coupons', $id, null, ['active' => 'alternado']);
    }

    /** @return list<object> */
    public function hours(): array
    {
        return $this->all('SELECT * FROM store_hours WHERE {scope} ORDER BY weekday, opens');
    }

    public function saveHours(array $d): void
    {
        $rows = [];
        for ($w = 0; $w < 7; $w++) {
            if (empty($d['on'][$w])) {
                continue;
            }
            $o = (string)($d['opens'][$w] ?? '');
            $c = (string)($d['closes'][$w] ?? '');
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $o) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $c)) {
                throw new ValidationError('Preencha a abertura e o fechamento dos dias marcados.');
            }
            $rows[] = ['weekday' => $w, 'opens' => $o, 'closes' => $c];
        }
        $db = $this->db();
        $db->beginTransaction();
        $this->run('DELETE FROM store_hours WHERE {scope}');
        foreach ($rows as $r) {
            $this->insert('store_hours', $r);
        }
        $db->commit();
        Audit::record('update', 'store_hours', TenantContext::storeId(), null, ['dias' => count($rows)]);
    }

    /** @return list<object> */
    public function areas(): array
    {
        return $this->all('SELECT * FROM delivery_areas WHERE {scope} ORDER BY active DESC, district');
    }

    public function saveArea(array $d): void
    {
        $district = self::text($d, 'district', 80, 'Informe o bairro.');
        $min = (int)($d['eta_min'] ?? 0);
        $max = (int)($d['eta_max'] ?? 0);
        if ($min < 5 || $max < $min || $max > 240) {
            throw new ValidationError('Confira o tempo de entrega (mínimo e máximo, em minutos).');
        }
        // A loja digita as duas partes; o que o cliente paga é a soma.
        $pay = cents(self::price($d, 'courier_pay', 'Informe quanto você paga ao entregador.'));
        $gain = cents(self::price($d, 'store_gain', 'Confira quanto você quer ganhar com a entrega.', true) ?? 0);
        if ($pay === 0 && $gain > 0) {
            throw new ValidationError('Informe quanto você paga ao entregador. Só a loja ganhar com a entrega não é possível.');
        }
        $row = $this->scopeValues() + ['district' => $district, 'district_key' => Checkout::districtKey((string)$district), 'fee' => decimal($pay + $gain), 'store_gain' => decimal($gain),
            'free_over' => self::price($d, 'free_over', 'Confira o valor do frete grátis.', true), 'eta_min' => $min, 'eta_max' => $max];
        $this->db()->prepare('INSERT INTO delivery_areas (tenant_id, store_id, district, district_key, fee, store_gain, free_over, eta_min, eta_max) VALUES (:tenant_id, :store_id, :district, :district_key, :fee, :store_gain, :free_over, :eta_min, :eta_max)
            ON DUPLICATE KEY UPDATE district = VALUES(district), fee = VALUES(fee), store_gain = VALUES(store_gain), free_over = VALUES(free_over), eta_min = VALUES(eta_min), eta_max = VALUES(eta_max), active = 1')->execute($row);
        Audit::record('update', 'delivery_areas', TenantContext::storeId(), null, ['district' => $district, 'fee' => $row['fee'], 'store_gain' => $row['store_gain']]);
    }

    public function toggleArea(int $id): void
    {
        $this->run('UPDATE delivery_areas SET active = 1 - active WHERE {scope} AND id = :id', ['id' => $id]);
    }

    /** @return list<object> */
    public function reviews(int $limit = 100): array
    {
        return $this->all('SELECT r.*, o.customer_name, o.number FROM reviews r JOIN orders o ON o.id = r.order_id WHERE {scope} ORDER BY r.created_at DESC LIMIT ' . $limit, [], 'r');
    }

    public function reply(int $id, string $text): void
    {
        $this->run('UPDATE reviews SET reply = :x, replied_at = NOW() WHERE {scope} AND id = :id', ['x' => mb_substr(trim($text), 0, 500) ?: null, 'id' => $id]);
        Audit::record('update', 'reviews', $id);
    }

    /** @param array<string,array> $files logo e capa enviadas; $platform libera os campos que só a equipe Hunger muda */
    public function saveStore(array $d, array $files = [], bool $platform = false): void
    {
        $cuisine = (int)($d['cuisine_id'] ?? 0);
        $prep = (int)($d['prep_minutes'] ?? 0);
        if ($prep < 5 || $prep > 240) {
            throw new ValidationError('O tempo de preparo precisa ficar entre 5 e 240 minutos.');
        }
        $before = $this->store();
        $row = Cities::ofStore($d, $before) + (isset($d['point']) ? MapPoint::parse((string)$d['point']) : []) + ['name' => self::text($d, 'name', 160, 'Informe o nome da loja.'), 'description' => self::text($d, 'description', 255), 'phone' => substr(digits($d['phone'] ?? ''), 0, 11) ?: null,
            'cuisine_id' => $cuisine > 0 ? $cuisine : null, 'prep_minutes' => $prep, 'min_order' => self::price($d, 'min_order', 'Confira o pedido mínimo.', true) ?? '0.00',
            'accepts_pickup' => empty($d['accepts_pickup']) ? 0 : 1, 'street' => self::text($d, 'street', 160), 'number' => self::text($d, 'number', 20),
            'district' => self::text($d, 'district', 80)];
        if (!$row['accepts_pickup'] && !(new Modules())->enabled('entrega', TenantContext::requireTenant())) {
            throw new ValidationError('Esta loja está sem o módulo Entrega. Mantenha a retirada ligada para continuar recebendo pedidos.');
        }
        $row['price_level'] = max(1, min(4, (int)($d['price_level'] ?? 2)));
        if ($platform) {
            $row['kind'] = ($d['kind'] ?? '') === 'market' ? 'market' : 'restaurant';
        }
        foreach (['logo' => 400, 'cover' => 1200] as $field => $width) {
            $image = self::storeImage($files[$field] ?? null, $width);
            if ($image !== null) {
                $row[$field] = $image;
            }
        }
        $stmt = $this->db()->prepare('UPDATE stores SET ' . implode(', ', array_map(static fn(string $k): string => "{$k} = :{$k}", array_keys($row))) . ' WHERE id = :id AND tenant_id = :t');
        $stmt->execute($row + ['id' => TenantContext::requireStore(), 't' => TenantContext::requireTenant()]);
        Audit::record('update', 'stores', TenantContext::storeId(), array_intersect_key((array)$before, $row), $row);
    }

    public function setPaused(bool $paused): void
    {
        $this->db()->prepare('UPDATE stores SET is_paused = :p WHERE id = :id AND tenant_id = :t')->execute(['p' => (int)$paused, 'id' => TenantContext::requireStore(), 't' => TenantContext::requireTenant()]);
        Audit::record('update', 'stores', TenantContext::storeId(), ['is_paused' => (int)!$paused], ['is_paused' => (int)$paused]);
    }

    /** @return list<object> */
    public function team(): array
    {
        $stmt = $this->db()->prepare("SELECT m.id, m.store_id, m.user_id, u.name, u.email, u.last_login_at, r.name AS role FROM memberships m JOIN users u ON u.id = m.user_id JOIN access_roles r ON r.id = m.role_id
            WHERE m.tenant_id = :t AND (m.store_id IS NULL OR m.store_id = :s) AND m.status = 'active' ORDER BY m.store_id IS NOT NULL, u.name");
        $stmt->execute(['t' => TenantContext::requireTenant(), 's' => TenantContext::requireStore()]);
        return $stmt->fetchAll();
    }

    /** Acrescenta uma pessoa a esta loja. O papel de administrador da empresa não é dado por aqui. */
    public function addMember(array $d): void
    {
        $role = $this->db()->prepare("SELECT id FROM access_roles WHERE tenant_id IS NULL AND slug = :s AND scope = 'store'");
        $role->execute(['s' => (string)($d['role'] ?? '')]);
        $roleId = (int)$role->fetchColumn();
        if ($roleId === 0) {
            throw new ValidationError('Escolha a função da pessoa.');
        }
        // Uma conta que já existe não é vinculada sem a pessoa saber: por enquanto só contas novas.
        $user = \Source\Services\Accounts::create((string)($d['name'] ?? ''), (string)($d['email'] ?? ''), '', (string)($d['password'] ?? ''));
        $this->db()->prepare('INSERT INTO memberships (user_id, tenant_id, store_id, role_id) VALUES (:u, :t, :s, :r)')
            ->execute(['u' => $user->id, 't' => TenantContext::requireTenant(), 's' => TenantContext::requireStore(), 'r' => $roleId]);
        Audit::record('create', 'memberships', $user->id, null, ['role' => $d['role']]);
    }

    public function removeMember(int $id, int $actorId): void
    {
        $stmt = $this->db()->prepare("UPDATE memberships SET status = 'inactive' WHERE id = :id AND tenant_id = :t AND store_id = :s AND user_id <> :me");
        $stmt->execute(['id' => $id, 't' => TenantContext::requireTenant(), 's' => TenantContext::requireStore(), 'me' => $actorId]);
        if ($stmt->rowCount() !== 1) {
            throw new ValidationError('Não dá para retirar este acesso por aqui.');
        }
        Audit::record('delete', 'memberships', $id);
    }
}
