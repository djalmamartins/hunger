<?php

declare(strict_types=1);

namespace Source\Controllers\Cms;

use Source\Platform\Business;
use Source\Platform\Commission;
use Source\Platform\Modules;
use Source\Platform\Onboarding;
use Source\Support\Audit;
use Source\Support\ValidationError;

/** Empresas: dados fiscais, plano, condições combinadas, módulos e lojas. */
final class Companies extends Desk
{
    public function index(array $data): void
    {
        if (!$this->open()) {
            return;
        }
        $q = self::query('q');
        $doc = strtoupper((string)preg_replace('/[^0-9A-Za-z]/', '', $q));
        $list = self::paged("SELECT t.*, p.name AS plan, (SELECT COUNT(*) FROM stores s WHERE s.tenant_id = t.id) AS stores, (SELECT COUNT(*) FROM stores s WHERE s.tenant_id = t.id AND s.status = 'active') AS live
            FROM tenants t LEFT JOIN plans p ON p.id = t.plan_id" . ($q !== '' ? ' WHERE t.trade_name LIKE :q1 OR t.legal_name LIKE :q2 OR t.contact_name LIKE :q3 OR (:d1 <> \'\' AND t.cnpj = :d2)' : '') . ' ORDER BY t.trade_name',
            $q !== '' ? ['q1' => self::like($q), 'q2' => self::like($q), 'q3' => self::like($q), 'd1' => $doc, 'd2' => $doc] : []);
        $this->render('companies', ['title' => 'Empresas', 'current' => 'empresas', 'q' => $q] + $list);
    }

    private function find(array $data): ?object
    {
        return self::row('SELECT t.*, p.name AS plan, p.commission_percent AS plan_commission, p.monthly_price AS plan_monthly FROM tenants t LEFT JOIN plans p ON p.id = t.plan_id WHERE t.uuid = :u', ['u' => (string)($data['id'] ?? '')]);
    }

    public function show(array $data): void
    {
        if (!$this->open()) {
            return;
        }
        $t = $this->find($data);
        if ($t === null) {
            $this->missing('Empresa não encontrada.', '/empresas');
            return;
        }
        $sum = self::row('SELECT COALESCE(SUM(' . Commission::BASE . '), 0) AS v, COALESCE(SUM(' . Commission::COURIER . "), 0) AS fees FROM orders o WHERE o.tenant_id = :t AND o.status = 'completed' AND o.created_at >= CURDATE() - INTERVAL 30 DAY", ['t' => $t->id]);
        $sales = cents($sum->v);
        $modules = new Modules();
        $percent = (float)($t->commission_percent ?? $t->plan_commission ?? 0);
        $this->render('company', ['title' => $t->trade_name, 'current' => 'empresas', 'tenant' => $t, 'stores' => self::rows('SELECT * FROM stores WHERE tenant_id = :t ORDER BY name', ['t' => $t->id]),
            'plans' => self::rows('SELECT * FROM plans WHERE active = 1 OR id = :p ORDER BY id', ['p' => (int)$t->plan_id]), 'modules' => $modules->forTenant((int)$t->id), 'planModules' => $modules->planModules((int)$t->id),
            'prices' => $modules->prices(), 'cost' => (new Business())->companies()[(int)$t->id],
            'sales' => $sales, 'percent' => $percent, 'commission' => Commission::of($sales, cents($percent)), 'fees' => cents($sum->fees)]);
    }

    /** Executa sobre a empresa do endereço. */
    private function change(array $data, callable $do, string $ok): void
    {
        $this->act($data, '/empresas/' . (string)($data['id'] ?? ''), fn() => $do($this->find($data) ?? throw new ValidationError('Empresa não encontrada.')), $ok);
    }

    public function save(array $data): void
    {
        $this->change($data, function (object $t) use ($data): void {
            $row = (new Onboarding())->company($data, null, (int)$t->id);
            self::transaction(static function () use ($t, $row): void {
                self::run('UPDATE tenants SET ' . implode(', ', array_map(static fn(string $k): string => "{$k} = :{$k}", array_keys($row))) . ' WHERE id = :id', $row + ['id' => $t->id]);
                (new Modules())->assertStoresCanSell();
                Audit::record('update', 'tenants', (int)$t->id, array_intersect_key((array)$t, $row), $row);
            });
        }, 'Empresa salva.');
    }

    public function status(array $data): void
    {
        $this->change($data, function (object $t): void {
            $to = $t->status === 'suspended' ? 'active' : 'suspended';
            if ($to === 'suspended' && self::row("SELECT 1 AS x FROM orders WHERE tenant_id = :t AND status IN ('new','confirmed','preparing','ready','delivering') LIMIT 1", ['t' => $t->id]) !== null) {
                throw new ValidationError('A empresa tem pedidos em andamento. Pause as lojas, espere terminar e tente de novo.');
            }
            self::run('UPDATE tenants SET status = :s WHERE id = :id', ['s' => $to, 'id' => $t->id]);
            Audit::record('update', 'tenants', (int)$t->id, ['status' => $t->status], ['status' => $to]);
        }, 'Situação da empresa atualizada.');
    }

    public function modules(array $data): void
    {
        $this->change($data, fn(object $t) => self::transaction(static function () use ($t, $data): void {
            $modules = new Modules();
            $modules->save((int)$t->id, array_map('strval', (array)($data['modules'] ?? [])));
            $modules->assertStoresCanSell();
        }), 'Módulos salvos. Já vale no painel, no site e nos aplicativos.');
    }
}
