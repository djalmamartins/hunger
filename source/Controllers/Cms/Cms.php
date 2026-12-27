<?php

declare(strict_types=1);

namespace Source\Controllers\Cms;

use Source\Catalog\StoreAdmin;
use Source\Platform\Business;
use Source\Platform\Modules;
use Source\Platform\Onboarding;
use Source\Support\Audit;
use Source\Support\ValidationError;

/** CMS da equipe Hunger (cms.): visão geral, contatos, planos, categorias, site e histórico. As outras telas têm controlador próprio. */
final class Cms extends Desk
{
    private const SETTINGS = ['stat_stores' => 'Restaurantes (ex.: +1.500)', 'stat_rating' => 'Avaliação média (ex.: 4,9)', 'stat_time' => 'Tempo médio (ex.: 25 min)'];
    public const LEAD_STATUS = ['new' => 'Novo', 'contacted' => 'Em conversa', 'converted' => 'Virou parceiro', 'discarded' => 'Descartado'];

    public function dashboard(array $data): void
    {
        if (!$this->open()) {
            return;
        }
        $on = new Onboarding();
        $drafts = self::rows("SELECT s.* FROM stores s WHERE s.status = 'draft' ORDER BY s.created_at LIMIT 8");
        foreach ($drafts as $s) {
            $s->missing = $on->blockers($s);
        }
        $byDay = array_column(self::rows("SELECT DATE(created_at) AS d, COUNT(*) AS n, SUM(total) AS v FROM orders WHERE status <> 'cancelled' AND created_at >= CURDATE() - INTERVAL 13 DAY GROUP BY DATE(created_at)"), null, 'd');
        $days = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $days[] = ['day' => $d, 'n' => (int)($byDay[$d]->n ?? 0), 'cents' => cents($byDay[$d]->v ?? 0)];
        }
        $this->render('dashboard', ['title' => 'Visão geral', 'current' => 'inicio', 'days' => $days, 'drafts' => $drafts,
            'late' => self::rows("SELECT o.uuid, o.number, o.created_at, s.name AS store, s.phone FROM orders o JOIN stores s ON s.id = o.store_id WHERE o.status = 'new' AND o.created_at < NOW() - INTERVAL 10 MINUTE ORDER BY o.created_at LIMIT 8"),
            'couriers' => self::rows("SELECT c.id, u.name, c.city, COALESCE(c.applied_at, c.created_at) AS at FROM couriers c JOIN users u ON u.id = c.user_id WHERE c.status = 'pending' ORDER BY at LIMIT 8"),
            'leads' => self::rows("SELECT * FROM leads WHERE status = 'new' AND kind IN ('store', 'courier') ORDER BY id LIMIT 8"),
            'top' => self::rows("SELECT s.uuid, s.name, s.logo, COUNT(*) AS n, SUM(o.total) AS v FROM orders o JOIN stores s ON s.id = o.store_id WHERE o.status <> 'cancelled' AND o.created_at >= CURDATE() - INTERVAL 6 DAY GROUP BY s.id ORDER BY v DESC LIMIT 5"),
            'n' => self::row("SELECT (SELECT COUNT(*) FROM stores WHERE status = 'active') AS stores, (SELECT COUNT(*) FROM couriers WHERE status = 'approved' AND is_online = 1) AS online,
                (SELECT COUNT(*) FROM orders WHERE created_at >= CURDATE()) AS orders, (SELECT COALESCE(SUM(total), 0) FROM orders WHERE created_at >= CURDATE() AND status <> 'cancelled') AS sales")]);
    }

    public function leads(array $data): void
    {
        if (!$this->open()) {
            return;
        }
        $kinds = ['store' => 'Quer vender', 'courier' => 'Quer entregar', 'newsletter' => 'Novidades', 'plus' => 'Hunger+'];
        $kind = self::query('tipo', 20);
        $where = isset($kinds[$kind]) ? 'WHERE l.kind = :k' : '';
        $this->render('leads', ['title' => 'Contatos', 'current' => 'contatos', 'kinds' => $kinds, 'kind' => $kind, 'labels' => self::LEAD_STATUS]
            + self::paged("SELECT l.*, t.uuid AS tenant_uuid, t.trade_name AS tenant FROM leads l LEFT JOIN tenants t ON t.id = l.tenant_id {$where} ORDER BY l.status = 'new' DESC, l.id DESC", $where ? ['k' => $kind] : []));
    }

    public function saveLead(array $data): void
    {
        $this->act($data, '/contatos', function () use ($data): void {
            $status = (string)($data['status'] ?? '');
            if (!isset(self::LEAD_STATUS[$status])) {
                throw new ValidationError('Escolha a situação do contato.');
            }
            self::run('UPDATE leads SET status = :s, notes = :n WHERE id = :id', ['s' => $status, 'n' => mb_substr(trim((string)($data['notes'] ?? '')), 0, 500) ?: null, 'id' => (int)($data['lead'] ?? 0)]);
            Audit::record('update', 'leads', (int)($data['lead'] ?? 0), null, ['status' => $status]);
        }, 'Contato atualizado.');
    }

    public function plans(array $data): void
    {
        if ($this->open()) {
            $plans = self::rows('SELECT p.*, (SELECT COUNT(*) FROM tenants t WHERE t.plan_id = p.id) AS tenants FROM plans p ORDER BY p.id');
            foreach ($plans as $p) {
                $p->modules = Modules::fromJson($p->modules_json);
            }
            $this->render('plans', ['title' => 'Planos', 'current' => 'planos', 'plans' => $plans, 'catalog' => Modules::CATALOG]);
        }
    }

    public function savePlan(array $data): void
    {
        $this->act($data, '/planos', function () use ($data): void {
            $id = (int)($data['plan'] ?? 0);
            $row = ['name' => Onboarding::text($data, 'name', 80, 'Dê um nome para o plano.'), 'commission_percent' => Onboarding::percent($data['commission_percent'] ?? '') ?? '0.00',
                'monthly_price' => Onboarding::money($data['monthly_price'] ?? '', 'Confira a mensalidade.') ?? '0.00', 'active' => empty($data['active']) ? 0 : 1,
                'modules_json' => json_encode(Modules::clean(array_map('strval', (array)($data['modules'] ?? [])))), 'description' => Onboarding::text($data, 'description', 255)];
            if ($id > 0) {
                if (!$row['active'] && self::row('SELECT 1 AS x FROM plans WHERE active = 1 AND id <> :id LIMIT 1', ['id' => $id]) === null) {
                    throw new ValidationError('Deixe pelo menos um plano disponível para empresas novas.');
                }
                self::transaction(static function () use ($row, $id): void {
                    self::run('UPDATE plans SET name = :name, description = :description, commission_percent = :commission_percent, monthly_price = :monthly_price, active = :active, modules_json = :modules_json WHERE id = :id', $row + ['id' => $id]);
                    (new Modules())->assertStoresCanSell();
                });
            } else {
                $code = substr(str_slug((string)$row['name']), 0, 34) ?: 'plano';
                if (self::row('SELECT id FROM plans WHERE code = :c', ['c' => $code]) !== null) {
                    $code .= '-' . bin2hex(random_bytes(2));
                }
                self::run('INSERT INTO plans (code, name, description, commission_percent, monthly_price, active, modules_json) VALUES (:code, :name, :description, :commission_percent, :monthly_price, :active, :modules_json)', $row + ['code' => $code]);
                $id = (int)self::db()->lastInsertId();
            }
            Audit::record('update', 'plans', $id, null, $row);
        }, 'Plano salvo.');
    }

    /** O que o Hunger oferece às lojas: o que já funciona, em quais planos está, quem usa e o que ainda é plano. */
    public function modules(array $data): void
    {
        if ($this->open()) {
            $plans = self::rows('SELECT id, name, modules_json FROM plans WHERE active = 1 ORDER BY id');
            foreach ($plans as $p) {
                $p->modules = Modules::fromJson($p->modules_json);
            }
            $this->render('modules', ['title' => 'Módulos', 'current' => 'modulos', 'plans' => $plans, 'prices' => (new Modules())->prices(), 'adoption' => (new Business())->adoption(),
                'companies' => (int)self::row('SELECT COUNT(*) AS n FROM tenants')->n]);
        }
    }

    public function savePrices(array $data): void
    {
        $this->act($data, '/modulos', function () use ($data): void {
            $prices = [];
            foreach (array_keys(Modules::CATALOG) as $k) {
                $prices[$k] = Onboarding::money(((array)($data['price'] ?? []))[$k] ?? '', 'Confira o preço de ' . Modules::CATALOG[$k][0] . '.');
            }
            self::transaction(static fn() => (new Modules())->savePrices($prices));
        }, 'Preços salvos.');
    }

    public function business(array $data): void
    {
        if ($this->open()) {
            $b = new Business();
            $this->render('business', ['title' => 'Negócio', 'current' => 'negocio', 'cost' => $b->fixedCost(), 'funnel' => $b->funnel(), 'quiet' => $b->quiet(), 'adoption' => $b->adoption(),
                'unpriced' => self::row('SELECT 1 AS x FROM plans WHERE active = 1 AND (commission_percent > 0 OR monthly_price > 0) LIMIT 1') === null] + $b->report());
        }
    }

    public function saveCost(array $data): void
    {
        $this->act($data, '/negocio', function () use ($data): void {
            $cost = Onboarding::money($data['cost'] ?? '', 'Confira o custo fixo.');
            $cost === null ? self::run("DELETE FROM site_settings WHERE name = 'business_fixed_cost'")
                : self::run("INSERT INTO site_settings (name, value) VALUES ('business_fixed_cost', :v) ON DUPLICATE KEY UPDATE value = VALUES(value)", ['v' => cents($cost)]);
            Audit::record('update', 'site_settings', null, null, ['business_fixed_cost' => $cost]);
        }, 'Custo fixo salvo.');
    }

    public function cuisines(array $data): void
    {
        if ($this->open()) {
            $this->render('cuisines', ['title' => 'Categorias', 'current' => 'categorias', 'cuisines' => self::rows('SELECT c.*, (SELECT COUNT(*) FROM stores s WHERE s.cuisine_id = c.id) AS stores FROM cuisines c ORDER BY c.position, c.name')]);
        }
    }

    public function saveCuisine(array $data): void
    {
        $this->act($data, '/categorias', function () use ($data): void {
            $id = (int)($data['cuisine'] ?? 0);
            $row = ['name' => Onboarding::text($data, 'name', 60, 'Dê um nome para a categoria.'), 'position' => max(0, min(999, (int)($data['position'] ?? 0))), 'active' => empty($data['active']) ? 0 : 1];
            $slug = substr(str_slug((string)$row['name']), 0, 40);
            if ($id === 0 && ($slug === '' || self::row('SELECT id FROM cuisines WHERE slug = :s', ['s' => $slug]) !== null)) {
                throw new ValidationError('Já existe uma categoria com este nome.');
            }
            $image = StoreAdmin::storeImage($_FILES['image'] ?? null, 320);
            if ($image !== null) {
                $row['image'] = $image;
            }
            // O endereço da categoria não muda com o nome: links antigos continuam abrindo.
            $row += $id === 0 ? ['slug' => $slug] : [];
            $set = implode(', ', array_map(static fn(string $k): string => "{$k} = :{$k}", array_keys($row)));
            self::run($id > 0 ? "UPDATE cuisines SET {$set} WHERE id = :id" : "INSERT INTO cuisines SET {$set}", $row + ($id > 0 ? ['id' => $id] : []));
            Audit::record($id > 0 ? 'update' : 'create', 'cuisines', $id ?: (int)self::db()->lastInsertId(), null, $row);
        }, 'Categoria salva.');
    }

    public function site(array $data): void
    {
        if ($this->open()) {
            $this->render('site', ['title' => 'Site', 'current' => 'site', 'fields' => self::SETTINGS, 'values' => self::db()->query('SELECT name, value FROM site_settings')->fetchAll(\PDO::FETCH_KEY_PAIR),
                'testimonials' => self::rows('SELECT * FROM testimonials ORDER BY id')]);
        }
    }

    public function saveSite(array $data): void
    {
        $this->act($data, '/site', function () use ($data): void {
            foreach (array_keys(self::SETTINGS) as $name) {
                $value = mb_substr(trim((string)($data[$name] ?? '')), 0, 40);
                $value === '' ? self::run('DELETE FROM site_settings WHERE name = :n', ['n' => $name])
                    : self::run('INSERT INTO site_settings (name, value) VALUES (:n, :v) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['n' => $name, 'v' => $value]);
            }
            Audit::record('update', 'site_settings');
        }, 'Site atualizado.');
    }

    public function saveTestimonial(array $data): void
    {
        $this->act($data, '/site', function () use ($data): void {
            $id = (int)($data['testimonial'] ?? 0);
            $row = ['name' => Onboarding::text($data, 'name', 80, 'Informe o nome de quem deu o depoimento.'), 'text' => Onboarding::text($data, 'text', 255, 'Escreva o depoimento.'), 'active' => empty($data['active']) ? 0 : 1];
            $photo = StoreAdmin::storeImage($_FILES['photo'] ?? null, 200);
            if ($photo !== null) {
                $row['photo'] = $photo;
            }
            $set = implode(', ', array_map(static fn(string $k): string => "{$k} = :{$k}", array_keys($row)));
            self::run($id > 0 ? "UPDATE testimonials SET {$set} WHERE id = :id" : "INSERT INTO testimonials SET {$set}", $row + ($id > 0 ? ['id' => $id] : []));
            Audit::record('update', 'testimonials', $id ?: (int)self::db()->lastInsertId(), null, $row);
        }, 'Depoimento salvo.');
    }

    public function audit(array $data): void
    {
        if ($this->open()) {
            $this->render('audit', ['title' => 'Histórico', 'current' => 'historico'] + self::paged('SELECT a.*, u.name AS person, t.trade_name AS tenant, s.name AS store FROM system_audit_logs a LEFT JOIN users u ON u.id = a.users_id
                LEFT JOIN tenants t ON t.id = a.tenant_id LEFT JOIN stores s ON s.id = a.store_id ORDER BY a.id DESC'));
        }
    }
}
