<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;
use Source\Core\Connect;
use Source\Orders\PixPayments;

/**
 * Números do negócio Hunger, só com o que está no banco. Valores em centavos.
 * Venda = produtos menos desconto de pedidos concluídos, sem a taxa de entrega, que é do entregador.
 * Pedido de balcão entra nas vendas, mas não paga comissão: não veio pelo Hunger.
 * Comissão e mensalidade são estimativas com as condições de hoje: o sistema ainda não cobra.
 */
final class Business
{
    private PDO $db;

    public function __construct(?PDO $pdo = null)
    {
        $this->db = $pdo ?? Connect::getInstance();
    }

    /** @return list<object> */
    private function rows(string $sql, array $bind = []): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($bind);
        return $stmt->fetchAll();
    }

    /** Condições de cada empresa: a combinada com ela ou a do plano. Só paga mensalidade quem tem loja no ar. @return array<int,object> */
    public function companies(): array
    {
        $prices = (new Modules($this->db))->prices();
        $extras = [];
        foreach ($this->rows('SELECT m.tenant_id, m.module, p.modules_json FROM tenant_modules m JOIN tenants t ON t.id = m.tenant_id LEFT JOIN plans p ON p.id = t.plan_id WHERE m.enabled = 1') as $m) {
            if (!in_array($m->module, Modules::fromJson($m->modules_json), true)) {
                $extras[(int)$m->tenant_id] = ($extras[(int)$m->tenant_id] ?? 0) + ($prices[$m->module] ?? 0);
            }
        }
        $out = [];
        foreach ($this->rows("SELECT t.id, t.uuid, t.trade_name, t.status, t.plan_id, p.name AS plan, COALESCE(t.commission_percent, p.commission_percent, 0) AS percent, COALESCE(t.monthly_price, p.monthly_price, 0) AS monthly,
            (SELECT COUNT(*) FROM stores s WHERE s.tenant_id = t.id AND s.status = 'active') AS live FROM tenants t LEFT JOIN plans p ON p.id = t.plan_id ORDER BY t.trade_name") as $t) {
            $t->live = in_array($t->status, ['trial', 'active'], true) ? (int)$t->live : 0;
            $t->monthly = $t->live > 0 ? cents($t->monthly) : 0;
            $t->extras = $t->live > 0 ? $extras[(int)$t->id] ?? 0 : 0;
            $out[(int)$t->id] = $t;
        }
        return $out;
    }

    /**
     * Últimos meses, do mais antigo ao atual.
     * @return array{months:array<string,array{sales:int,orders:int,cancelled:int,companies:int,commission:int}>,companies:array<int,object>}
     */
    public function report(int $months = 6): array
    {
        $companies = $this->companies();
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $out[(new \DateTimeImmutable('first day of this month'))->modify("-{$i} months")->format('Y-m')] = ['sales' => 0, 'orders' => 0, 'cancelled' => 0, 'companies' => 0, 'commission' => 0];
        }
        $current = (string)array_key_last($out);
        foreach ($companies as $c) {
            $c->sales = $c->orders = $c->commission = $c->pix = 0;
        }
        foreach ($this->rows("SELECT tenant_id, DATE_FORMAT(created_at, '%Y-%m') AS m, SUM(status = 'completed') AS n, SUM(status = 'cancelled') AS x, COALESCE(SUM(IF(status = 'completed', subtotal - discount, 0)), 0) AS v,
            COALESCE(SUM(IF(status = 'completed', " . Commission::BASE . ", 0)), 0) AS base
            FROM orders o WHERE created_at >= :from GROUP BY tenant_id, m", ['from' => array_key_first($out) . '-01']) as $r) {
            if (!isset($out[$r->m])) {
                continue;
            }
            $sales = cents($r->v);
            $commission = Commission::of(cents($r->base), cents($companies[(int)$r->tenant_id]->percent));
            $out[$r->m]['sales'] += $sales;
            $out[$r->m]['orders'] += (int)$r->n;
            $out[$r->m]['cancelled'] += (int)$r->x;
            $out[$r->m]['companies'] += (int)$r->n > 0 ? 1 : 0;
            $out[$r->m]['commission'] += $commission;
            if ($r->m === $current) {
                [$companies[(int)$r->tenant_id]->sales, $companies[(int)$r->tenant_id]->orders, $companies[(int)$r->tenant_id]->commission] = [$sales, (int)$r->n, $commission];
            }
        }
        // Pix pelo aplicativo cai inteiro na chave da loja: ela fica devendo a comissão e a taxa do entregador do Hunger.
        foreach ($this->rows("SELECT o.tenant_id, SUM(" . Commission::BASE . ") AS base, SUM(" . Commission::COURIER . ") AS couriers FROM orders o
            WHERE o.status = 'completed' AND o.payment_method = '" . PixPayments::METHOD . "' AND o.created_at >= :from GROUP BY o.tenant_id", ['from' => $current . '-01']) as $r) {
            $company = $companies[(int)$r->tenant_id];
            $company->pix = Commission::of(cents($r->base), cents($company->percent)) + cents($r->couriers);
        }
        return ['months' => $out, 'companies' => $companies];
    }

    /** Custo fixo por mês informado pela equipe, em centavos. Nulo enquanto ninguém informou. */
    public function fixedCost(): ?int
    {
        $value = $this->rows("SELECT value FROM site_settings WHERE name = 'business_fixed_cost'")[0]->value ?? null;
        return $value === null ? null : (int)$value;
    }

    /** Quanto as entregas não concluídas custam ao Hunger neste mês: ganho do entregador e pedido que ele cobre da loja. @return array{n:int,cents:int} */
    public function failedDeliveries(): array
    {
        $r = $this->rows("SELECT COUNT(*) AS n, COALESCE(SUM(IF(paid_by = 'hunger', earning, 0) + store_cover), 0) AS v FROM delivery_issues WHERE status = 'failed' AND closed_at >= DATE_FORMAT(NOW(), '%Y-%m-01')")[0];
        return ['n' => (int)$r->n, 'cents' => cents($r->v)];
    }

    /** Pedidos por mês para o ganho por pedido, somado às mensalidades, pagar o custo fixo. Nulo sem ganho por pedido para dividir. */
    public static function breakEven(int $cost, int $monthly, int $commission, int $orders): ?int
    {
        if ($cost <= $monthly) {
            return 0;
        }
        return $commission > 0 && $orders > 0 ? (int)ceil(($cost - $monthly) * $orders / $commission) : null;
    }

    /** Empresas que usam cada módulo. @return array<string,int> */
    public function adoption(): array
    {
        $select = implode(', ', array_map(static fn(string $k): string => in_array($k, Modules::ESSENTIAL, true) ? "COUNT(*) AS {$k}" : 'COALESCE(SUM(' . Modules::sql($k, 't.id') . "), 0) AS {$k}", array_keys(Modules::CATALOG)));
        return array_map('intval', (array)$this->rows("SELECT {$select} FROM tenants t")[0]);
    }

    /** Lojas no ar há mais de 14 dias que não recebem pedido há 14 dias. @return list<object> */
    public function quiet(): array
    {
        return $this->rows("SELECT s.uuid, s.name, s.phone, (SELECT MAX(o.created_at) FROM orders o WHERE o.store_id = s.id) AS last_order FROM stores s JOIN tenants t ON t.id = s.tenant_id AND t.status IN ('trial', 'active')
            WHERE s.status = 'active' AND COALESCE(s.published_at, s.created_at) < NOW() - INTERVAL 14 DAY AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.store_id = s.id AND o.created_at >= NOW() - INTERVAL 14 DAY) ORDER BY last_order LIMIT 10");
    }

    /** Do contato à loja no ar. */
    public function funnel(): object
    {
        return $this->rows("SELECT (SELECT COUNT(*) FROM leads WHERE kind = 'store' AND status IN ('new', 'contacted')) AS leads, (SELECT COUNT(*) FROM stores WHERE status = 'draft') AS drafts,
            (SELECT COUNT(*) FROM stores s JOIN tenants t ON t.id = s.tenant_id AND t.status IN ('trial', 'active') WHERE s.status = 'active') AS live, (SELECT COUNT(*) FROM stores WHERE status = 'inactive') AS inactive")[0];
    }
}
