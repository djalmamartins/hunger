<?php

declare(strict_types=1);

namespace Source\Orders;

use PDO;
use Source\Platform\Commission;
use Source\Tenancy\TenantRepository;

/** Números do painel. Venda = pedido não cancelado. Variação sem base de comparação vira null, nunca um número inventado. */
final class Metrics extends TenantRepository
{
    private function row(string $sql, array $extra = []): object
    {
        [$scope, $bind] = $this->storeScope();
        $stmt = $this->db()->prepare(str_replace('{scope}', $scope, $sql));
        $stmt->execute($bind + $extra);
        return $stmt->fetch();
    }

    /** @return list<object> */
    private function rows(string $sql, array $extra = [], string $alias = ''): array
    {
        [$scope, $bind] = $this->storeScope($alias);
        $stmt = $this->db()->prepare(str_replace('{scope}', $scope, $sql));
        $stmt->execute($bind + $extra);
        return $stmt->fetchAll();
    }

    /** Hoje contra ontem até o mesmo horário. */
    public function today(): array
    {
        $sql = "SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS v, AVG(CASE WHEN ready_at IS NOT NULL AND confirmed_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, confirmed_at, ready_at) END) AS prep
            FROM orders WHERE {scope} AND status <> 'cancelled' AND created_at >= :from AND created_at < :to";
        $now = new \DateTimeImmutable();
        $t = $this->row($sql, ['from' => $now->format('Y-m-d 00:00:00'), 'to' => $now->modify('+1 second')->format('Y-m-d H:i:s')]);
        $y = $this->row($sql, ['from' => $now->modify('-1 day')->format('Y-m-d 00:00:00'), 'to' => $now->modify('-1 day')->format('Y-m-d H:i:s')]);
        $change = static fn(float $a, float $b): ?int => $b > 0 ? (int)round(($a - $b) / $b * 100) : null;
        $ticket = (int)$t->n > 0 ? intdiv(cents($t->v), (int)$t->n) : 0;
        $ticketY = (int)$y->n > 0 ? intdiv(cents($y->v), (int)$y->n) : 0;
        $rating = $this->row('SELECT ROUND(AVG(rating), 1) AS r, COUNT(*) AS n, ROUND(AVG(CASE WHEN created_at < CURDATE() - INTERVAL 7 DAY THEN rating END), 1) AS before_week FROM reviews WHERE {scope}');
        return [
            'orders' => (int)$t->n, 'orders_change' => $change((float)$t->n, (float)$y->n),
            'sales' => cents($t->v), 'sales_change' => $change((float)$t->v, (float)$y->v),
            'ticket' => $ticket, 'ticket_change' => (int)$t->n > 0 ? $change($ticket, $ticketY) : null,
            'prep' => $t->prep !== null ? (int)round((float)$t->prep) : null,
            'prep_change' => $t->prep !== null ? $change((float)$t->prep, (float)$y->prep) : null,
            'rating' => $rating->r !== null ? (float)$rating->r : null, 'reviews' => (int)$rating->n,
            'rating_change' => $rating->r !== null && $rating->before_week !== null ? round((float)$rating->r - (float)$rating->before_week, 1) : null,
        ];
    }

    /** @return list<int> vendas de hoje por hora, em centavos (24 posições) */
    public function salesByHour(): array
    {
        $out = array_fill(0, 24, 0);
        foreach ($this->rows("SELECT HOUR(created_at) AS h, SUM(total) AS v FROM orders WHERE {scope} AND status <> 'cancelled' AND created_at >= CURDATE() GROUP BY HOUR(created_at)") as $r) {
            $out[(int)$r->h] = cents($r->v);
        }
        return $out;
    }

    /** @return list<object> */
    public function topProducts(int $days = 30, int $limit = 5): array
    {
        return $this->rows("SELECT i.name, MAX(i.image) AS image, SUM(i.quantity) AS n, COUNT(DISTINCT i.order_id) AS orders, SUM(i.total) AS v FROM order_items i
            JOIN orders o ON o.id = i.order_id AND o.status <> 'cancelled' AND o.created_at >= CURDATE() - INTERVAL {$days} DAY
            WHERE {scope} GROUP BY i.product_id, i.name ORDER BY n DESC LIMIT {$limit}", [], 'i');
    }

    /** Relatório do período: por dia, por forma de pagamento e por tipo. */
    public function period(int $days): array
    {
        $where = "WHERE {scope} AND created_at >= CURDATE() - INTERVAL " . ($days - 1) . ' DAY';
        $byDay = array_column($this->rows("SELECT DATE(created_at) AS d, COUNT(*) AS n, SUM(total) AS v FROM orders {$where} AND status <> 'cancelled' GROUP BY DATE(created_at)"), null, 'd');
        $series = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $series[] = ['day' => $d, 'n' => (int)($byDay[$d]->n ?? 0), 'cents' => cents($byDay[$d]->v ?? 0)];
        }
        return [
            'series' => $series,
            'sum' => $this->row("SELECT COUNT(CASE WHEN status <> 'cancelled' THEN 1 END) AS n, COUNT(CASE WHEN status = 'cancelled' THEN 1 END) AS cancelled,
                COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total END), 0) AS total, COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN discount END), 0) AS discount,
                COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN delivery_fee END), 0) AS fees,
                COALESCE(SUM(CASE WHEN payment_status = 'paid' AND status <> 'cancelled' THEN total END), 0) AS received FROM orders {$where}"),
            'payments' => $this->rows("SELECT payment_method AS k, COUNT(*) AS n, SUM(total) AS v FROM orders {$where} AND status <> 'cancelled' GROUP BY payment_method ORDER BY v DESC"),
            'types' => $this->rows("SELECT type AS k, COUNT(*) AS n, SUM(total) AS v FROM orders {$where} AND status <> 'cancelled' GROUP BY type ORDER BY v DESC"),
        ];
    }

    /**
     * Divisão dos pedidos entregues, em centavos: o que é da loja, a comissão e a taxa dos entregadores do Hunger.
     * Entrega não concluída entra à parte: o que a loja paga ao entregador, menos o que o Hunger cobre dela e o que ficou de um Pix que não voltou inteiro.
     * @return array{n:int,products:int,discount:int,fees:int,rate:int,commission:int,couriers:int,failed:int,net:int}
     */
    public function share(int $days, int $rate): array
    {
        $s = $this->rows('SELECT COUNT(*) AS n, COALESCE(SUM(o.subtotal), 0) AS products, COALESCE(SUM(o.discount), 0) AS discount, COALESCE(SUM(o.delivery_fee), 0) AS fees,
                COALESCE(SUM(' . Commission::BASE . '), 0) AS base, COALESCE(SUM(' . Commission::COURIER . "), 0) AS couriers
            FROM orders o WHERE {scope} AND o.status = 'completed' AND o.created_at >= CURDATE() - INTERVAL " . ($days - 1) . ' DAY', [], 'o')[0];
        $out = ['n' => (int)$s->n, 'products' => cents($s->products), 'discount' => cents($s->discount), 'fees' => cents($s->fees), 'rate' => $rate,
            'commission' => Commission::of(cents($s->base), $rate), 'couriers' => cents($s->couriers)];
        $out['failed'] = cents($this->rows("SELECT COALESCE(SUM(IF(i.paid_by = 'store', i.earning, 0) + IF(i.goods = 'returned', i.return_fee, 0) - i.store_cover
                - CASE p.refund WHEN 'denied' THEN p.amount WHEN 'due' THEN p.amount - p.refund_amount WHEN 'done' THEN p.amount - p.refund_amount ELSE 0 END), 0) AS v
            FROM delivery_issues i LEFT JOIN order_payments p ON p.order_id = i.order_id
            WHERE {scope} AND i.status = 'failed' AND i.closed_at >= CURDATE() - INTERVAL " . ($days - 1) . ' DAY', [], 'i')[0]->v);
        return $out + ['net' => $out['products'] - $out['discount'] + $out['fees'] - $out['commission'] - $out['couriers'] - $out['failed']];
    }

    /**
     * Pix que caiu na chave da loja por pedidos já entregues, e o que ela deve ao Hunger por eles: a comissão e a taxa dos entregadores.
     * As devoluções pendentes são todas, de qualquer data.
     * @return array{n:int,total:int,commission:int,couriers:int,owed:int,refunds:int,refunds_n:int}
     */
    public function pix(int $days, int $rate): array
    {
        $s = $this->rows('SELECT COUNT(*) AS n, COALESCE(SUM(o.total), 0) AS total, COALESCE(SUM(' . Commission::BASE . '), 0) AS base, COALESCE(SUM(' . Commission::COURIER . "), 0) AS couriers
            FROM orders o WHERE {scope} AND o.status = 'completed' AND o.payment_method = '" . PixPayments::METHOD . "' AND o.created_at >= CURDATE() - INTERVAL " . ($days - 1) . ' DAY', [], 'o')[0];
        $r = $this->row("SELECT COUNT(*) AS n, COALESCE(SUM(refund_amount), 0) AS v FROM order_payments WHERE {scope} AND refund = 'due'");
        $out = ['n' => (int)$s->n, 'total' => cents($s->total), 'commission' => Commission::of(cents($s->base), $rate), 'couriers' => cents($s->couriers), 'refunds' => cents($r->v), 'refunds_n' => (int)$r->n];
        return $out + ['owed' => $out['commission'] + $out['couriers']];
    }

    /** @return list<object> */
    public function customers(string $q = ''): array
    {
        $extra = [];
        $filter = '';
        if ($q !== '') {
            $filter = ' AND customer_name LIKE :q';
            $extra['q'] = '%' . addcslashes($q, '%_\\') . '%';
        }
        return $this->rows("SELECT MAX(customer_name) AS name, customer_phone AS phone, COUNT(*) AS n, SUM(total) AS v, MAX(created_at) AS last_at FROM orders
            WHERE {scope} AND status <> 'cancelled' AND customer_phone IS NOT NULL{$filter} GROUP BY customer_phone ORDER BY last_at DESC LIMIT 200", $extra);
    }
}
