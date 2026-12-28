<?php

declare(strict_types=1);

namespace Source\Orders;

use PDO;
use Source\Delivery\Dispatch;
use Source\Delivery\Tracking;
use Source\Support\Audit;
use Source\Tenancy\TenantRepository;

/** Pedidos da loja em uso no painel. Toda consulta leva tenant_id e store_id da sessão. */
final class Orders extends TenantRepository
{
    /** Quadro: pedidos em aberto do dia, com itens. @return list<object> */
    public function board(string $type = '', string $q = ''): array
    {
        [$scope, $bind] = $this->storeScope('o');
        $sql = "SELECT o.*, u.name AS courier_name FROM orders o LEFT JOIN couriers c ON c.id = o.courier_id LEFT JOIN users u ON u.id = c.user_id
            WHERE {$scope} AND o.status IN ('new','confirmed','preparing','ready','delivering')";
        if (isset(Status::TYPES[$type])) {
            $sql .= ' AND o.type = :type';
            $bind['type'] = $type;
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $sql .= ' AND (o.customer_name LIKE :q1 OR o.number = :qn OR EXISTS (SELECT 1 FROM order_items i WHERE i.order_id = o.id AND i.name LIKE :q2))';
            $bind += ['q1' => $like, 'q2' => $like, 'qn' => (int)ltrim($q, '#')];
        }
        $stmt = $this->db()->prepare($sql . ' ORDER BY o.created_at');
        $stmt->execute($bind);
        $orders = $this->withItems($stmt->fetchAll());
        $calls = (new Dispatch($this->db()))->states($orders);
        foreach ($orders as $o) {
            $o->call = $calls[(int)$o->id] ?? null;
        }
        return $orders;
    }

    /** @return list<object> */
    public function recent(int $limit = 5): array
    {
        [$scope, $bind] = $this->storeScope();
        $stmt = $this->db()->prepare("SELECT * FROM orders WHERE {$scope} AND status <> 'cancelled' ORDER BY created_at DESC, id DESC LIMIT " . $limit);
        $stmt->execute($bind);
        return $this->withItems($stmt->fetchAll());
    }

    /** @return list<object> */
    public function history(int $limit = 60): array
    {
        [$scope, $bind] = $this->storeScope();
        $stmt = $this->db()->prepare("SELECT * FROM orders WHERE {$scope} AND status IN ('completed','cancelled') ORDER BY created_at DESC LIMIT " . $limit);
        $stmt->execute($bind);
        return $this->withItems($stmt->fetchAll());
    }

    public function find(string $uuid): ?object
    {
        [$scope, $bind] = $this->storeScope('o');
        $stmt = $this->db()->prepare("SELECT o.*, u.name AS courier_name FROM orders o LEFT JOIN couriers c ON c.id = o.courier_id LEFT JOIN users u ON u.id = c.user_id
            WHERE {$scope} AND o.uuid = :uuid");
        $stmt->execute($bind + ['uuid' => $uuid]);
        $order = $stmt->fetch();
        if (!$order) {
            return null;
        }
        $order = $this->withItems([$order])[0];
        $events = $this->db()->prepare('SELECT e.*, u.name AS user_name FROM order_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.order_id = :o ORDER BY e.id');
        $events->execute(['o' => $order->id]);
        $order->events = $events->fetchAll();
        return $order;
    }

    /** @return array<string,int> quantos em cada situação aberta, e o total por tipo */
    public function counts(): array
    {
        [$scope, $bind] = $this->storeScope();
        $stmt = $this->db()->prepare("SELECT status, type, COUNT(*) AS n FROM orders WHERE {$scope} AND status IN ('new','confirmed','preparing','ready','delivering') GROUP BY status, type");
        $stmt->execute($bind);
        $out = array_fill_keys([...Status::OPEN, ...array_keys(Status::TYPES), 'all'], 0);
        foreach ($stmt->fetchAll() as $row) {
            foreach ([$row->status, $row->type, 'all'] as $k) {
                $out[$k] += (int)$row->n;
            }
        }
        return $out;
    }

    /** Muda quando qualquer pedido da loja muda ou quando a corrida passa para outro entregador: o painel só recarrega quando este valor é outro. */
    public function stamp(): string
    {
        [$scope, $bind] = $this->storeScope();
        $stmt = $this->db()->prepare("SELECT CONCAT(COUNT(*), '-', COALESCE(MAX(updated_at), '')) FROM orders WHERE {$scope}");
        $stmt->execute($bind);
        $changed = (string)$stmt->fetchColumn();
        $stmt = $this->db()->prepare("SELECT id, store_id, status, courier_id, courier_called_at, courier_pool FROM orders WHERE {$scope} AND status = 'ready' AND courier_id IS NULL AND courier_called_at IS NOT NULL ORDER BY id");
        $stmt->execute($bind);
        $calls = array_map(static fn(array $c): string => $c['state'] . $c['courier_id'], (new Dispatch($this->db()))->states($stmt->fetchAll()));
        return md5($changed . json_encode($calls));
    }

    public function move(string $uuid, string $to, int $userId, ?string $reason = null): void
    {
        $order = $this->find($uuid) ?? throw new OrderError('Pedido não encontrado.');
        self::transition($this->db(), $order, $to, $userId, $reason);
    }

    /** @param list<object> $orders @return array<string,string> códigos que a loja confere agora, por pedido */
    public function codes(array $orders): array
    {
        $handoff = new Handoff($this->db());
        $out = [];
        foreach ($orders as $order) {
            if (($code = $handoff->shownCode($order)) !== null) {
                $out[$order->uuid] = $code;
            }
        }
        return $out;
    }

    /** Libera o pedido no balcão: com o código que a loja viu e ouviu, ou sem ele, com motivo. */
    public function handoff(string $uuid, int $userId, string $shown, string $reason = '', ?string $received = null): string
    {
        $order = $this->find($uuid) ?? throw new OrderError('Pedido não encontrado.');
        $handoff = new Handoff($this->db());
        if (trim($reason) === '') {
            return $handoff->release($order, $shown, $userId, $received);
        }
        $to = $handoff->withoutCode($order, $reason, $userId, $received);
        Audit::record('update', 'orders', (int)$order->id, ['status' => $order->status], ['status' => $to, 'sem_codigo' => $reason]);
        return $to;
    }

    /** Chama entregador para um pedido pronto: do Hunger ou da equipe da loja ($pool 'store'). Enquanto ninguém aceitou, dá para trocar. */
    public function callCourier(string $uuid, string $pool = 'hunger'): void
    {
        $pool = $pool === 'store' ? 'store' : 'hunger';
        [$scope, $bind] = $this->storeScope();
        if ($pool === 'store') {
            $team = $this->db()->prepare("SELECT 1 FROM store_couriers WHERE {$scope} LIMIT 1");
            $team->execute($bind);
            if (!$team->fetchColumn()) {
                throw new OrderError('A loja ainda não tem entregador na equipe. Convide um primeiro.');
            }
        }
        $stmt = $this->db()->prepare("UPDATE orders SET courier_called_at = IF(courier_pool = :p1, COALESCE(courier_called_at, NOW()), NOW()), courier_pool = :p2
            WHERE {$scope} AND uuid = :uuid AND type = 'delivery' AND status = 'ready' AND courier_id IS NULL");
        $stmt->execute($bind + ['uuid' => $uuid, 'p1' => $pool, 'p2' => $pool]);
        $order = $this->find($uuid);
        if ($order === null || $order->courier_called_at === null) {
            throw new OrderError('Só dá para chamar entregador para um pedido de delivery que está pronto.');
        }
        if ($order->courier_pool !== $pool) {
            throw new OrderError(($order->courier_name ?? 'Um entregador') . ' já aceitou este pedido.');
        }
        if ($pool === 'store') {
            (new Dispatch($this->db()))->clear((int)$order->id);
        }
    }

    /**
     * Troca de situação com trava: se outra pessoa mudou o pedido antes, nada é gravado.
     * Passagem que exige código só entra por Handoff, que manda em $proof como ela foi liberada.
     */
    public static function transition(PDO $db, object $order, string $to, ?int $userId, ?string $reason = null, ?string $proof = null): void
    {
        if (!Status::allows($order->status, $to, $order->type)) {
            throw new OrderError('O pedido #' . $order->number . ' está como "' . (Status::LABELS[$order->status] ?? $order->status) . '" e não pode ir para "' . (Status::LABELS[$to] ?? $to) . '".');
        }
        if ($proof === null && ($kind = Handoff::required($order, $to)) !== null) {
            throw new OrderError($kind === Handoff::PICKUP ? 'Confira o código do entregador para liberar o pedido.' : 'Este pedido só é concluído com o código do cliente.', 'code_required');
        }
        $extra = $to === Status::COMPLETED ? ", payment_status = 'paid'" : '';
        $bind = ['id' => $order->id, 'to' => $to, 'from' => $order->status];
        if ($to === Status::CANCELLED) {
            $extra = ', cancel_reason = :reason';
            $bind['reason'] = $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : 'Recusado pela loja';
        }
        $own = !$db->inTransaction() && $db->beginTransaction();
        $stmt = $db->prepare("UPDATE orders SET status = :to, {$to}_at = NOW(){$extra} WHERE id = :id AND status = :from");
        $stmt->execute($bind);
        if ($stmt->rowCount() !== 1) {
            if ($own) {
                $db->rollBack();
            }
            throw new OrderError('Este pedido acabou de ser alterado por outra pessoa. Atualize a tela.');
        }
        $db->prepare('INSERT INTO order_events (order_id, status, note, user_id) VALUES (:o, :s, :n, :u)')
            ->execute(['o' => $order->id, 's' => $to, 'n' => $bind['reason'] ?? $proof, 'u' => $userId]);
        if ($to === Status::READY && $order->type === 'delivery') {
            // Loja que entrega com a própria equipe não precisa chamar pedido por pedido.
            $db->prepare("UPDATE orders o JOIN stores s ON s.id = o.store_id AND s.own_delivery = 1 SET o.courier_pool = 'store', o.courier_called_at = NOW()
                WHERE o.id = :o AND EXISTS (SELECT 1 FROM store_couriers m WHERE m.store_id = o.store_id)")->execute(['o' => $order->id]);
        }
        if ($order->status === Status::DELIVERING && $order->courier_id !== null) {
            (new Tracking($db))->forget((int)$order->courier_id);
        }
        if (Status::next($to, $order->type) === []) {
            $db->prepare('DELETE FROM order_codes WHERE order_id = :o')->execute(['o' => $order->id]);
        }
        if ($own) {
            $db->commit();
        }
    }

    /** @param list<object> $orders @return list<object> */
    private function withItems(array $orders): array
    {
        return self::attachItems($this->db(), $orders);
    }

    /** @param list<object> $orders @return list<object> */
    public static function attachItems(PDO $db, array $orders): array
    {
        if ($orders === []) {
            return [];
        }
        $ids = array_map(static fn(object $o): int => (int)$o->id, $orders);
        $stmt = $db->prepare('SELECT * FROM order_items WHERE order_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id');
        $stmt->execute($ids);
        $items = [];
        foreach ($stmt->fetchAll() as $i) {
            $items[(int)$i->order_id][] = $i;
        }
        foreach ($orders as $o) {
            $o->items = $items[(int)$o->id] ?? [];
        }
        return $orders;
    }
}
