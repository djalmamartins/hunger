<?php

declare(strict_types=1);

namespace Source\Controllers\Cms;

use Source\Catalog\Cities;
use Source\Catalog\StoreAdmin;
use Source\Catalog\Stores;
use Source\Platform\Onboarding;
use Source\Services\AccessLinks;
use Source\Support\Audit;
use Source\Support\Surface;
use Source\Support\ValidationError;
use Source\Tenancy\TenantContext;

/** Restaurantes e mercados: lista, cadastro novo e tudo que a loja tem (dados, horários, área, cardápio e equipe). */
final class StoresDesk extends Desk
{
    private StoreAdmin $admin;
    private object $current;

    public function index(array $data): void
    {
        if (!$this->open()) {
            return;
        }
        $q = self::query('q');
        $status = self::query('situacao', 20);
        $kind = self::query('tipo', 20);
        $where = '1 = 1';
        $bind = [];
        if ($q !== '') {
            $where .= ' AND (s.name LIKE :q1 OR s.city LIKE :q2 OR t.trade_name LIKE :q3)';
            $bind += ['q1' => self::like($q), 'q2' => self::like($q), 'q3' => self::like($q)];
        }
        if (in_array($status, ['draft', 'active', 'inactive'], true)) {
            $where .= ' AND s.status = :st';
            $bind['st'] = $status;
        }
        if (in_array($kind, ['restaurant', 'market'], true)) {
            $where .= ' AND s.kind = :k';
            $bind['k'] = $kind;
        }
        $list = self::paged("SELECT s.*, t.trade_name AS tenant, t.status AS tenant_status, c.name AS cuisine,
            (SELECT COUNT(*) FROM orders o WHERE o.store_id = s.id AND o.status <> 'cancelled' AND o.created_at >= CURDATE() - INTERVAL 30 DAY) AS orders,
            (SELECT ROUND(AVG(r.rating), 1) FROM reviews r WHERE r.store_id = s.id) AS rating
            FROM stores s JOIN tenants t ON t.id = s.tenant_id LEFT JOIN cuisines c ON c.id = s.cuisine_id WHERE {$where} ORDER BY s.status = 'draft' DESC, s.name", $bind);
        $counts = self::db()->query('SELECT status, COUNT(*) FROM stores GROUP BY status')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $this->render('stores', ['title' => 'Restaurantes', 'current' => 'lojas', 'q' => $q, 'status' => $status, 'kind' => $kind, 'counts' => $counts, 'cities' => (new Cities())->served()] + $list);
    }

    public function create(array $data): void
    {
        if (!$this->open()) {
            return;
        }
        $lead = self::row("SELECT * FROM leads WHERE id = :id AND kind = 'store'", ['id' => (int)self::query('contato', 12)]);
        $old = $lead ? ['owner_name' => $lead->name, 'owner_email' => $lead->email, 'owner_phone' => $lead->phone, 'phone' => $lead->phone, 'lead' => $lead->id] : [];
        $this->createPage($old, null, $this->tenant(self::query('empresa', 36)), $lead);
    }

    public function store(array $data): void
    {
        if (!$this->open() || !$this->checked($data, '/lojas/nova')) {
            return;
        }
        $tenant = $this->tenant((string)($data['tenant'] ?? ''));
        if (!empty($data['tenant']) && $tenant === null) {
            $this->missing('Empresa não encontrada.', '/empresas');
            return;
        }
        try {
            $made = (new Onboarding())->create($data, $tenant, (int)($data['lead'] ?? 0));
        } catch (ValidationError $e) {
            $this->createPage($data, $e->getMessage(), $tenant, null, 422);
            return;
        }
        if ($made['access'] !== null) {
            $this->showAccess($made['access']);
        }
        $this->say('success', 'Loja cadastrada. Ela só aparece para os clientes depois que você publicar.');
        redirect('/lojas/' . $made['store']);
    }

    private function createPage(array $old, ?string $error, ?object $tenant, ?object $lead, int $status = 200): void
    {
        $this->render('store-new', ['title' => 'Nova loja', 'current' => 'lojas', 'old' => $old, 'error' => $error, 'tenant' => $tenant, 'lead' => $lead, 'cuisines' => (new Stores())->cuisines(),
            'plans' => self::rows('SELECT * FROM plans WHERE active = 1 ORDER BY id')], $status);
    }

    private function tenant(string $uuid): ?object
    {
        return $uuid !== '' ? self::row('SELECT * FROM tenants WHERE uuid = :u', ['u' => $uuid]) : null;
    }

    /** Porta das telas de uma loja: o escopo vem do endereço e vale só nesta requisição. */
    private function enter(array $data): bool
    {
        if (!$this->open()) {
            return false;
        }
        if (!TenantContext::bootForPlatform($this->user, (string)($data['id'] ?? ''))) {
            $this->missing('Loja não encontrada.', '/lojas');
            return false;
        }
        $this->admin = new StoreAdmin();
        $this->current = $this->admin->store();
        return true;
    }

    private function base(): string
    {
        return '/lojas/' . $this->current->uuid;
    }

    private function page(string $page, string $tab, array $data = []): void
    {
        $this->render($page, $data + ['title' => $this->current->name, 'current' => 'lojas', 'tab' => $tab, 'store' => $this->current, 'base' => $this->base()]);
    }

    private function change(array $data, string $tab, callable $do, string $ok): void
    {
        if ($this->enter($data)) {
            $this->act($data, $this->base() . $tab, $do, $ok);
        }
    }

    public function show(array $data): void
    {
        if (!$this->enter($data)) {
            return;
        }
        $s = $this->current;
        $this->page('store', 'resumo', ['checklist' => (new Onboarding())->checklist($s), 'tenant' => self::row('SELECT * FROM tenants WHERE id = :id', ['id' => $s->tenant_id]),
            'n' => self::row("SELECT COUNT(*) AS orders, COALESCE(SUM(total), 0) AS sales, (SELECT COUNT(*) FROM orders x WHERE x.store_id = :s2 AND x.status = 'cancelled' AND x.created_at >= CURDATE() - INTERVAL 30 DAY) AS cancelled,
                (SELECT ROUND(AVG(rating), 1) FROM reviews r WHERE r.store_id = :s3) AS rating, (SELECT ROUND(AVG(TIMESTAMPDIFF(SECOND, x.created_at, x.confirmed_at)) / 60) FROM orders x WHERE x.store_id = :s4 AND x.confirmed_at IS NOT NULL AND x.created_at >= CURDATE() - INTERVAL 30 DAY) AS answer
                FROM orders WHERE store_id = :s AND status <> 'cancelled' AND created_at >= CURDATE() - INTERVAL 30 DAY", ['s' => $s->id, 's2' => $s->id, 's3' => $s->id, 's4' => $s->id]),
            'open' => !(int)$s->is_paused && (new Stores())->withinHours((int)$s->id)]);
    }

    public function act(array $data, string $back = '', ?callable $do = null, string $ok = ''): void
    {
        if ($do !== null) {
            parent::act($data, $back, $do, $ok);
            return;
        }
        if (!$this->enter($data)) {
            return;
        }
        $s = $this->current;
        $on = new Onboarding();
        [$do, $ok] = match ((string)($data['do'] ?? '')) {
            'publish' => [fn() => $on->publish($s), 'Loja no ar. Os clientes já podem encontrar e pedir.'],
            'unpublish' => [fn() => $on->unpublish($s, (string)($data['reason'] ?? '')), 'Loja fora do ar.'],
            'pause' => [fn() => $this->admin->setPaused(!(int)$s->is_paused), (int)$s->is_paused ? 'Loja liberada para receber pedidos no horário dela.' : 'Loja pausada: não recebe pedidos novos.'],
            'featured' => [function () use ($s): void {
                if ($s->status !== 'active') {
                    throw new ValidationError('Só uma loja no ar pode ficar em destaque.');
                }
                self::run('UPDATE stores SET is_featured = 1 - is_featured WHERE id = :id', ['id' => $s->id]);
                Audit::record('update', 'stores', (int)$s->id, ['is_featured' => (int)$s->is_featured], ['is_featured' => 1 - (int)$s->is_featured]);
            }, 'Destaque atualizado.'],
            default => [static fn() => throw new ValidationError('Ação desconhecida.'), ''],
        };
        parent::act($data, $this->base(), $do, $ok);
    }

    public function settings(array $data): void
    {
        if ($this->enter($data)) {
            $this->page('store-settings', 'dados', ['cuisines' => (new Stores())->cuisines()]);
        }
    }

    public function saveSettings(array $data): void
    {
        $this->change($data, '/dados', fn() => $this->admin->saveStore($data, $_FILES, true), 'Dados da loja salvos.');
    }

    public function hours(array $data): void
    {
        if ($this->enter($data)) {
            $this->page('store-hours', 'horarios', ['hours' => $this->admin->hours()]);
        }
    }

    public function saveHours(array $data): void
    {
        $this->change($data, '/horarios', fn() => $this->admin->saveHours($data), 'Horários salvos.');
    }

    public function areas(array $data): void
    {
        if ($this->enter($data)) {
            $this->page('store-areas', 'area', ['areas' => $this->admin->areas()]);
        }
    }

    public function saveArea(array $data): void
    {
        $this->change($data, '/area-de-entrega', fn() => isset($data['toggle']) ? $this->admin->toggleArea((int)$data['toggle']) : $this->admin->saveArea($data), 'Área de entrega atualizada.');
    }

    public function menu(array $data): void
    {
        if ($this->enter($data)) {
            $this->page('store-menu', 'cardapio', ['categories' => $this->admin->menu(), 'promos' => $this->admin->hasPromos(), 'rate' => $this->admin->commission()]);
        }
    }

    public function menuAct(array $data): void
    {
        $id = (string)($data['item'] ?? '');
        $this->change($data, '/cardapio', fn() => match ((string)($data['do'] ?? '')) {
            'add-category' => $this->admin->addCategory($data),
            'remove-category' => $this->admin->removeCategory((int)$id),
            'toggle' => $this->admin->toggleProduct($id),
            'remove' => $this->admin->removeProduct($id),
            default => throw new ValidationError('Ação desconhecida.'),
        }, 'Cardápio atualizado.');
    }

    public function productForm(array $data): void
    {
        if (!$this->enter($data)) {
            return;
        }
        $id = (string)($data['product'] ?? '');
        $product = $id !== '' ? $this->admin->product($id) : null;
        if ($id !== '' && $product === null) {
            $this->missing('Produto não encontrado.', $this->base() . '/cardapio');
            return;
        }
        $this->page('store-product', 'cardapio', ['title' => $product ? 'Editar produto' : 'Novo produto', 'product' => $product, 'categories' => $this->admin->menu(), 'promos' => $this->admin->hasPromos(), 'rate' => $this->admin->commission()]);
    }

    public function saveProduct(array $data): void
    {
        $this->change($data, '/cardapio', fn() => $this->admin->saveProduct((string)($data['product'] ?? '') ?: null, $data, $_FILES['image'] ?? null), 'Produto salvo.');
    }

    public function team(array $data): void
    {
        if ($this->enter($data)) {
            $this->page('store-team', 'equipe', ['team' => $this->admin->team(), 'roles' => self::rows('SELECT slug, name, description FROM access_roles WHERE tenant_id IS NULL ORDER BY id')]);
        }
    }

    public function saveTeam(array $data): void
    {
        $this->change($data, '/equipe', function () use ($data): void {
            $member = fn(string $k): object => self::row("SELECT m.id, m.user_id, u.name, u.phone FROM memberships m JOIN users u ON u.id = m.user_id WHERE m.id = :id AND m.tenant_id = :t AND m.status = 'active'",
                ['id' => (int)$data[$k], 't' => TenantContext::requireTenant()]) ?? throw new ValidationError('Pessoa não encontrada.');
            if (isset($data['remove'])) {
                $m = $member('remove');
                self::run("UPDATE memberships SET status = 'inactive' WHERE id = :id", ['id' => $m->id]);
                Audit::record('delete', 'memberships', (int)$m->id);
            } elseif (isset($data['link'])) {
                $m = $member('link');
                $this->showAccess(['name' => $m->name, 'phone' => $m->phone, 'url' => AccessLinks::create((int)$m->user_id, Surface::PAINEL)]);
            } else {
                $this->showAccess((new Onboarding())->grant(TenantContext::requireTenant(), TenantContext::requireStore(), (string)($data['role'] ?? ''), (string)($data['name'] ?? ''), (string)($data['email'] ?? ''), (string)($data['phone'] ?? '')));
            }
        }, 'Equipe atualizada.');
    }
}
