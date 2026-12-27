<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\AccessLinks;
use Source\Services\Accounts;
use Source\Support\Audit;
use Source\Support\Documents;
use Source\Support\Surface;
use Source\Support\ValidationError;

/** Da empresa nova até a loja no ar: cadastro, pessoa responsável, o que falta e publicação. Só a equipe Hunger usa. */
final class Onboarding
{
    private PDO $db;

    public function __construct(?PDO $pdo = null)
    {
        $this->db = $pdo ?? Connect::getInstance();
    }

    /**
     * Cria a loja em preparação. Sem empresa informada, cria também a empresa e o acesso da pessoa responsável.
     * @return array{store:string, access:?array{name:string,phone:?string,url:?string}}
     */
    public function create(array $d, ?object $tenant = null, int $leadId = 0): array
    {
        $name = self::text($d, 'name', 160, 'Informe o nome da loja.');
        $city = self::text($d, 'city', 80, 'Informe a cidade.');
        $state = strtoupper((string)self::text($d, 'state', 2, 'Informe o estado.'));
        if (preg_match('/^[A-Z]{2}$/', $state) !== 1) {
            throw new ValidationError('Informe o estado com duas letras, por exemplo MG.');
        }
        $kind = ($d['kind'] ?? '') === 'market' ? 'market' : 'restaurant';
        $cuisine = $this->db->prepare('SELECT id FROM cuisines WHERE id = :c');
        $cuisine->execute(['c' => (int)($d['cuisine_id'] ?? 0)]);
        $access = null;
        $this->db->beginTransaction();
        try {
            if ($tenant === null) {
                $company = $this->company($d, $name);
                $tenantId = $this->insert('tenants', $company + ['uuid' => $this->uuid(), 'slug' => $this->slug('tenants', $company['trade_name']), 'status' => 'active']);
                Audit::record('create', 'tenants', $tenantId, null, ['trade_name' => $company['trade_name']]);
            } else {
                $tenantId = (int)$tenant->id;
            }
            $uuid = $this->uuid();
            $storeId = $this->insert('stores', ['uuid' => $uuid, 'tenant_id' => $tenantId, 'slug' => $this->slug('stores', (string)$name), 'name' => $name, 'kind' => $kind,
                'cuisine_id' => (int)$cuisine->fetchColumn() ?: null, 'phone' => self::phone($d['phone'] ?? ''), 'street' => self::text($d, 'street', 160), 'number' => self::text($d, 'number', 20),
                'district' => self::text($d, 'district', 80), 'city' => $city, 'state' => $state, 'zipcode' => strlen(digits($d['zipcode'] ?? '')) === 8 ? digits($d['zipcode']) : null, 'status' => 'draft']);
            Audit::record('create', 'stores', $storeId, null, ['name' => $name, 'status' => 'draft']);
            if ($tenant === null) {
                $access = $this->grant($tenantId, null, 'dono', (string)($d['owner_name'] ?? ''), (string)($d['owner_email'] ?? ''), (string)($d['owner_phone'] ?? ''));
            }
            if ($leadId > 0) {
                $this->db->prepare("UPDATE leads SET status = 'converted', tenant_id = :t WHERE id = :id AND kind = 'store'")->execute(['t' => $tenantId, 'id' => $leadId]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return ['store' => $uuid, 'access' => $access];
    }

    /** Campos da empresa, conferidos. @return array<string,mixed> */
    public function company(array $d, ?string $fallbackName = null, int $tenantId = 0): array
    {
        $trade = self::text($d, 'trade_name', 160) ?? $fallbackName ?? throw new ValidationError('Informe o nome da empresa.');
        $cnpj = null;
        if (trim((string)($d['cnpj'] ?? '')) !== '') {
            $cnpj = Documents::cnpj((string)$d['cnpj']) ?? throw new ValidationError('Confira o CNPJ: os números não batem.');
            $used = $this->db->prepare('SELECT trade_name FROM tenants WHERE cnpj = :c AND id <> :id');
            $used->execute(['c' => $cnpj, 'id' => $tenantId]);
            if ($other = $used->fetchColumn()) {
                throw new ValidationError('Este CNPJ já está em ' . $other . '. Para outra loja da mesma empresa, abra a empresa e use Nova loja.');
            }
        }
        $email = mb_strtolower(trim((string)($d['company_email'] ?? $d['owner_email'] ?? '')));
        if ($email !== '' && !is_email($email)) {
            throw new ValidationError('Confira o e-mail da empresa.');
        }
        $plan = $this->db->prepare('SELECT id FROM plans WHERE id = :p');
        $plan->execute(['p' => (int)($d['plan_id'] ?? 0)]);
        $planId = (int)$plan->fetchColumn();
        if ($planId === 0) {
            throw new ValidationError('Escolha o plano da empresa.');
        }
        return ['trade_name' => $trade, 'legal_name' => self::text($d, 'legal_name', 160) ?? $trade, 'cnpj' => $cnpj, 'contact_name' => self::text($d, 'contact_name', 160) ?? self::text($d, 'owner_name', 160),
            'email' => $email ?: null, 'phone' => self::phone($d['company_phone'] ?? $d['owner_phone'] ?? ''), 'plan_id' => $planId, 'commission_percent' => self::percent($d['commission_percent'] ?? ''),
            'monthly_price' => self::money($d['monthly_price'] ?? '', 'Confira o valor da mensalidade.'), 'notes' => self::text($d, 'notes', 1000)];
    }

    /**
     * Dá acesso ao painel. Conta nova recebe um link para criar a senha; conta que já existe entra com a senha que tem.
     * @return array{name:string,phone:?string,url:?string}
     */
    public function grant(int $tenantId, ?int $storeId, string $role, string $name, string $email, string $phone): array
    {
        $stmt = $this->db->prepare('SELECT id, scope FROM access_roles WHERE tenant_id IS NULL AND slug = :s');
        $stmt->execute(['s' => $role]);
        $found = $stmt->fetch() ?: throw new ValidationError('Escolha a função da pessoa.');
        $storeId = $found->scope === 'tenant' ? null : $storeId;
        $user = User::findByEmail($email);
        $new = $user === null;
        $user ??= Accounts::invite($name, $email, $phone);
        if ($user->status !== User::STATUS_ACTIVE) {
            throw new ValidationError('A conta deste e-mail está bloqueada. Libere em Clientes antes de dar o acesso.');
        }
        // O índice único não pega store_id nulo: confere antes de gravar.
        $has = $this->db->prepare('SELECT id FROM memberships WHERE user_id = :u AND tenant_id = :t AND store_id <=> :s AND role_id = :r');
        $bind = ['u' => $user->id, 't' => $tenantId, 's' => $storeId, 'r' => $found->id];
        $has->execute($bind);
        if ($id = (int)$has->fetchColumn()) {
            $this->db->prepare("UPDATE memberships SET status = 'active' WHERE id = :id")->execute(['id' => $id]);
        } else {
            $this->db->prepare('INSERT INTO memberships (user_id, tenant_id, store_id, role_id) VALUES (:u, :t, :s, :r)')->execute($bind);
        }
        Audit::record('create', 'memberships', $user->id, null, ['role' => $role]);
        return ['name' => $user->name, 'phone' => digits($phone) ?: null, 'url' => $new ? AccessLinks::create($user->id, Surface::PAINEL) : null];
    }

    /**
     * O que falta para a loja abrir. Obrigatório trava a publicação; o resto é recomendação.
     * @return list<array{key:string,label:string,done:bool,required:bool,path:string}>
     */
    public function checklist(object $store): array
    {
        $count = function (string $sql) use ($store): int {
            $stmt = $this->db->prepare($sql);
            $stmt->execute(['s' => $store->id]);
            return (int)$stmt->fetchColumn();
        };
        $owner = $this->db->prepare("SELECT COUNT(*) FROM memberships m JOIN users u ON u.id = m.user_id AND u.status = 'active' JOIN access_roles r ON r.id = m.role_id AND r.slug IN ('dono', 'gerente')
            WHERE m.tenant_id = :t AND m.status = 'active' AND (m.store_id IS NULL OR m.store_id = :s)");
        $owner->execute(['t' => $store->tenant_id, 's' => $store->id]);
        $areas = $count('SELECT COUNT(*) FROM delivery_areas WHERE store_id = :s AND active = 1') > 0 && (new Modules($this->db))->enabled('entrega', (int)$store->tenant_id);
        $item = static fn(string $key, string $label, bool $done, bool $required, string $path): array => compact('key', 'label', 'done', 'required', 'path');
        return [
            $item('owner', 'Pessoa responsável com acesso ao painel', (int)$owner->fetchColumn() > 0, true, '/equipe'),
            $item('address', 'Endereço completo e telefone', !in_array('', array_map('strval', [$store->street, $store->number, $store->district, $store->city, $store->phone]), true), true, '/dados'),
            $item('cuisine', 'Categoria da loja', $store->cuisine_id !== null, true, '/dados'),
            $item('hours', 'Horário de funcionamento', $count('SELECT COUNT(*) FROM store_hours WHERE store_id = :s') > 0, true, '/horarios'),
            $item('area', 'Bairros atendidos ou retirada na loja', (int)$store->accepts_pickup === 1 || $areas, true, '/area-de-entrega'),
            $item('menu', 'Pelo menos um produto disponível', $count('SELECT COUNT(*) FROM products WHERE store_id = :s AND available = 1 AND deleted_at IS NULL') > 0, true, '/cardapio'),
            $item('photos', 'Logo e foto de capa', (string)$store->logo !== '' && (string)$store->cover !== '', false, '/dados'),
            $item('delivery', 'Entrega configurada por bairro', $areas, false, '/area-de-entrega'),
        ];
    }

    /** @return list<string> pendências que impedem a publicação */
    public function blockers(object $store): array
    {
        return array_values(array_map(static fn(array $i): string => $i['label'], array_filter($this->checklist($store), static fn(array $i): bool => $i['required'] && !$i['done'])));
    }

    public function publish(object $store): void
    {
        $missing = $this->blockers($store);
        if ($missing !== []) {
            throw new ValidationError('Ainda falta: ' . mb_strtolower(implode('; ', $missing)) . '.');
        }
        $this->db->prepare("UPDATE stores SET status = 'active', status_note = NULL, published_at = COALESCE(published_at, NOW()) WHERE id = :id")->execute(['id' => $store->id]);
        Audit::record('update', 'stores', (int)$store->id, ['status' => $store->status], ['status' => 'active']);
    }

    /** Tira do ar. Pedidos em aberto precisam terminar antes: o cliente não pode ficar sem resposta. */
    public function unpublish(object $store, string $reason): void
    {
        $reason = mb_substr(trim($reason), 0, 255);
        if ($reason === '') {
            throw new ValidationError('Conte o motivo, para a equipe saber depois.');
        }
        $open = $this->db->prepare("SELECT COUNT(*) FROM orders WHERE store_id = :s AND status IN ('new','confirmed','preparing','ready','delivering')");
        $open->execute(['s' => $store->id]);
        if (($n = (int)$open->fetchColumn()) > 0) {
            throw new ValidationError("A loja tem {$n} " . ($n === 1 ? 'pedido' : 'pedidos') . ' em andamento. Pause a loja, espere terminar e tente de novo.');
        }
        $this->db->prepare("UPDATE stores SET status = 'inactive', status_note = :n, is_featured = 0 WHERE id = :id")->execute(['n' => $reason, 'id' => $store->id]);
        Audit::record('update', 'stores', (int)$store->id, ['status' => $store->status], ['status' => 'inactive', 'reason' => $reason]);
    }

    private function insert(string $table, array $row): int
    {
        $cols = array_keys($row);
        $this->db->prepare("INSERT INTO {$table} (" . implode(',', $cols) . ') VALUES (:' . implode(',:', $cols) . ')')->execute($row);
        return (int)$this->db->lastInsertId();
    }

    private function uuid(): string
    {
        return (string)$this->db->query('SELECT UUID()')->fetchColumn();
    }

    /** Endereço livre: "burger-house", depois "burger-house-2". */
    private function slug(string $table, string $name): string
    {
        $base = substr(str_slug($name), 0, 50) ?: 'loja';
        $stmt = $this->db->prepare("SELECT 1 FROM {$table} WHERE slug = :s");
        for ($i = 1, $slug = $base; ; $slug = $base . '-' . ++$i) {
            $stmt->execute(['s' => $slug]);
            if (!$stmt->fetchColumn()) {
                return $slug;
            }
        }
    }

    public static function text(array $d, string $k, int $max, ?string $required = null): ?string
    {
        $v = mb_substr(trim((string)($d[$k] ?? '')), 0, $max);
        if ($v === '' && $required !== null) {
            throw new ValidationError($required);
        }
        return $v !== '' ? $v : null;
    }

    public static function phone(mixed $value): ?string
    {
        $phone = digits($value);
        if ($phone !== '' && preg_match('/^\d{10,11}$/', $phone) !== 1) {
            throw new ValidationError('Informe o telefone com DDD.');
        }
        return $phone ?: null;
    }

    public static function percent(mixed $value): ?string
    {
        if (trim((string)$value) === '') {
            return null;
        }
        $cents = parse_money(str_replace('%', '', (string)$value));
        if ($cents === null || $cents > 10000) {
            throw new ValidationError('A comissão precisa ficar entre 0 e 100%.');
        }
        return decimal($cents);
    }

    public static function money(mixed $value, string $message): ?string
    {
        if (trim((string)$value) === '') {
            return null;
        }
        $cents = parse_money($value) ?? throw new ValidationError($message);
        return decimal($cents);
    }
}
