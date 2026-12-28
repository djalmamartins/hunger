<?php

declare(strict_types=1);

namespace Source\Delivery;

use PDO;
use Source\Core\Connect;
use Source\Orders\Handoff;
use Source\Orders\OrderError;
use Source\Orders\Orders;
use Source\Orders\Status;

/** Mesa do entregador: corridas novas da cidade dele, em rota, concluídas e ganhos. */
final class CourierDesk
{
    private const SELECT = 'SELECT o.*, s.name AS store, s.logo AS store_logo, s.phone AS store_phone, s.street AS store_street, s.number AS store_number,
        s.district AS store_district, s.city AS store_city, s.state AS store_state, s.lat AS store_lat, s.lng AS store_lng FROM orders o JOIN stores s ON s.id = o.store_id';

    private PDO $db;
    /** @var list<object>|null */
    private ?array $teams = null;

    public function __construct(public readonly object $courier, ?PDO $pdo = null)
    {
        $this->db = $pdo ?? Connect::getInstance();
    }

    public static function forUser(int $userId, ?PDO $pdo = null): ?self
    {
        $db = $pdo ?? Connect::getInstance();
        $stmt = $db->prepare('SELECT * FROM couriers WHERE user_id = :u');
        $stmt->execute(['u' => $userId]);
        $courier = $stmt->fetch();
        return $courier ? new self($courier, $db) : null;
    }

    public function approved(): bool
    {
        return $this->courier->status === 'approved';
    }

    /** Lojas em que ele está na equipe. @return list<object> */
    public function teams(): array
    {
        return $this->teams ??= $this->courier->status === 'blocked' ? [] : (new Membership($this->db))->stores((int)$this->courier->id);
    }

    /** Aprovado pelo Hunger, ou da equipe de uma loja e então só com os pedidos dela. */
    public function canWork(): bool
    {
        return $this->approved() || $this->teams() !== [];
    }

    /** Aprovado que também é da equipe de uma loja escolhe se recebe corrida das outras. */
    public function setOtherStores(bool $on): void
    {
        $this->db->prepare('UPDATE couriers SET other_stores = :o WHERE id = :c')->execute(['o' => (int)($on || $this->teams() === []), 'c' => $this->courier->id]);
        if (!$on) {
            (new Tracking($this->db))->forget((int)$this->courier->id);
        }
    }

    /** O que ele pode aceitar agora: pedidos da equipe dele primeiro, depois corridas na vez dele e as abertas para todos. @return list<object> */
    public function available(): array
    {
        if (!$this->canWork() || !(int)$this->courier->is_online) {
            return [];
        }
        $teams = implode(',', array_map(static fn(object $s): int => (int)$s->id, $this->teams())) ?: '0';
        // Com pedido da própria loja em mãos, não chega corrida de outra (Dispatch::FREE).
        $stmt = $this->db->prepare(self::SELECT . " JOIN couriers c ON c.id = :me WHERE o.status = 'ready' AND o.type = 'delivery' AND o.courier_id IS NULL AND o.courier_called_at IS NOT NULL
            AND ((o.courier_pool = 'store' AND o.store_id IN ({$teams})) OR (o.courier_pool = 'hunger' AND s.city = c.city AND " . Dispatch::FREE . "))
            AND NOT EXISTS (SELECT 1 FROM courier_refusals r WHERE r.order_id = o.id AND r.courier_id = c.id) ORDER BY o.courier_pool = 'store' DESC, o.courier_called_at LIMIT 20");
        $stmt->execute(['me' => $this->courier->id]);
        $orders = $stmt->fetchAll();
        $states = (new Dispatch($this->db))->states($orders);
        $mine = [];
        foreach ($orders as $o) {
            $state = $states[(int)$o->id];
            if (Dispatch::allows($state, (int)$this->courier->id)) {
                $o->offer_seconds = $state['seconds'];
                $mine[] = $o;
            }
        }
        return array_map([$this, 'hideCustomer'], Orders::attachItems($this->db, $mine));
    }

    /** Antes do aceite o entregador vê só o bairro do cliente: nome, telefone e endereço aparecem depois (LGPD). */
    private function hideCustomer(object $o): object
    {
        $o->customer_name = 'Cliente em ' . $o->district;
        $o->customer_phone = $o->street = $o->address_number = $o->complement = $o->notes = $o->zipcode = $o->lat = $o->lng = null;
        return $o;
    }

    /** @return list<object> */
    public function mine(bool $done = false): array
    {
        $where = $done ? "(o.status = 'completed' OR (o.status = 'cancelled' AND o.delivering_at IS NOT NULL)) ORDER BY COALESCE(o.completed_at, o.cancelled_at)" : "o.status IN ('ready','delivering') ORDER BY o.created_at";
        $stmt = $this->db->prepare(self::SELECT . " WHERE o.courier_id = :c AND {$where} DESC LIMIT 50");
        $stmt->execute(['c' => $this->courier->id]);
        $rows = Orders::attachItems($this->db, $stmt->fetchAll());
        $issues = new Issues($this->db);
        if ($done) {
            $failed = $issues->failed($rows);
            $pending = (new CustomerRatings($this->db))->pending($rows);
            foreach ($rows as $o) {
                $o->failure = $failed[(int)$o->id] ?? null;
                $o->rate_reasons = $pending[(int)$o->id] ?? null;
            }
            return array_map([$this, 'hideCustomer'], $this->withReleased($rows));
        }
        $open = $issues->open($rows);
        $handoff = new Handoff($this->db);
        foreach ($rows as $o) {
            $o->pickup_code = $handoff->pickupCode($o);
            $o->issue = $open[(int)$o->id] ?? null;
            $o->issue_reasons = $o->issue === null ? Issues::reasons($o) : [];
        }
        return $rows;
    }

    /** Entregas não concluídas que ainda pedem algo dele: esperar a loja decidir, levar o pedido de volta ou só tomar ciência. @return list<object> */
    public function closed(): array
    {
        return array_values(array_filter($this->mine(true), static fn(object $o): bool => $o->failure !== null
            && (in_array($o->failure->goods, ['pending', 'return'], true) || ($o->failure->goods === 'discard' && $o->failure->dismissed_at === null))));
    }

    /** Uma corrida dele, em andamento ou encerrada. */
    public function ride(string $uuid): ?object
    {
        foreach ([false, true] as $done) {
            foreach ($this->mine($done) as $o) {
                if ($o->uuid === $uuid) {
                    return $o;
                }
            }
        }
        return null;
    }

    /** Chegada, problema na entrega e nota do cliente. */
    public function act(string $uuid, string $action, string $reason = '', int $rating = 0): void
    {
        $order = $this->ride($uuid) ?? throw new OrderError('Esta entrega não está com você.');
        $issues = new Issues($this->db);
        $me = (int)$this->courier->user_id;
        match ($action) {
            'arrive' => $issues->arrive($order),
            'issue' => $issues->report($order, $reason, $me),
            'call' => $issues->call($order),
            'resolve' => $issues->resolve($order, $me),
            'close' => $issues->close($order, $me),
            'dismiss' => $issues->dismiss($order),
            'rate' => (new CustomerRatings($this->db))->rate($order, (int)$this->courier->id, $rating, $reason),
        };
    }

    /** Marca as entregas concluídas sem código pela loja ou pela equipe Hunger. @param list<object> $orders @return list<object> */
    private function withReleased(array $orders): array
    {
        $ids = implode(',', array_map(static fn(object $o): int => (int)$o->id, $orders)) ?: '0';
        $stmt = $this->db->prepare("SELECT order_id FROM order_events WHERE order_id IN ({$ids}) AND status = 'completed' AND note LIKE :n");
        $stmt->execute(['n' => Handoff::RELEASED . '%']);
        $released = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        foreach ($orders as $o) {
            $o->released = in_array((int)$o->id, $released, true);
        }
        return $orders;
    }

    public function setOnline(bool $online): void
    {
        $this->db->prepare('UPDATE couriers SET is_online = :o WHERE id = :c')->execute(['o' => (int)($online && $this->canWork()), 'c' => $this->courier->id]);
        if (!$online) {
            (new Tracking($this->db))->forget((int)$this->courier->id);
        }
    }

    public function accept(string $uuid): void
    {
        $this->db->beginTransaction();
        try {
            $this->db->prepare('SELECT id FROM couriers WHERE id = :c FOR UPDATE')->execute(['c' => $this->courier->id]);
            // Quem acabou de sair da equipe não aceita com a lista antiga.
            $this->teams = null;
            // Com o pedido travado, a vez não muda entre a conferência e a gravação.
            $lock = $this->db->prepare('SELECT id FROM orders WHERE uuid = :u FOR UPDATE');
            $lock->execute(['u' => $uuid]);
            $id = (int)$lock->fetchColumn();
            if (!in_array($uuid, array_column($this->available(), 'uuid'), true)) {
                throw new OrderError('Esta corrida não está mais disponível para você.');
            }
            $stmt = $this->db->prepare("UPDATE orders SET courier_id = :c WHERE id = :o AND courier_id IS NULL AND status = 'ready'");
            $stmt->execute(['c' => $this->courier->id, 'o' => $id]);
            if ($stmt->rowCount() !== 1) {
                throw new OrderError('Outro entregador aceitou esta corrida primeiro.');
            }
            (new Dispatch($this->db))->clear($id);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function refuse(string $uuid): void
    {
        $this->db->prepare("INSERT IGNORE INTO courier_refusals (courier_id, order_id) SELECT :c, id FROM orders WHERE uuid = :u AND courier_id IS NULL AND status = 'ready'")
            ->execute(['c' => $this->courier->id, 'u' => $uuid]);
    }

    /** Entregou: confere o código do cliente e registra como recebeu. A retirada quem libera é a loja, menos para a equipe dela, que marca a própria saída. */
    public function advance(string $uuid, string $code, ?string $received = null): string
    {
        foreach ($this->mine() as $order) {
            if ($order->uuid === $uuid) {
                if ($order->status === Status::READY && $order->courier_pool === 'store') {
                    Orders::transition($this->db, $order, Status::DELIVERING, (int)$this->courier->user_id, null, 'Saída marcada pelo entregador da loja');
                    return Status::DELIVERING;
                }
                if ($order->status === Status::READY) {
                    throw new OrderError('Fale o seu código na loja. Ela confere e libera o pedido.', 'store_release');
                }
                return (new Handoff($this->db))->confirm($order, $code, (int)$this->courier->user_id, $received);
            }
        }
        throw new OrderError('Esta entrega não está com você.');
    }

    /** Pedido da equipe conta como entrega, mas sem valor: o pagamento dele é combinado com a loja. @return array{today:int,today_cents:int,total:int,week:list<array{day:string,cents:int,n:int}>} */
    public function earnings(): array
    {
        $stmt = $this->db->prepare("SELECT DATE(completed_at) AS d, COUNT(*) AS n, SUM(IF(courier_pool = 'hunger', courier_fee, 0)) AS v FROM orders
            WHERE courier_id = :c AND status = 'completed' AND completed_at >= CURDATE() - INTERVAL 6 DAY GROUP BY DATE(completed_at)");
        $stmt->execute(['c' => $this->courier->id]);
        $rows = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), null, 'd');
        // Entrega não concluída não conta como entrega, mas o ganho dela e o da volta entram no dia em que foi encerrada.
        $stmt = $this->db->prepare("SELECT DATE(closed_at) AS d, SUM(earning + IF(goods = 'returned', return_fee, 0)) AS v FROM delivery_issues
            WHERE courier_id = :c AND status = 'failed' AND closed_at >= CURDATE() - INTERVAL 6 DAY GROUP BY DATE(closed_at)");
        $stmt->execute(['c' => $this->courier->id]);
        $failed = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $week = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = date('Y-m-d', strtotime("-{$i} days"));
            $week[] = ['day' => $day, 'cents' => cents($rows[$day]['v'] ?? 0) + cents($failed[$day] ?? 0), 'n' => (int)($rows[$day]['n'] ?? 0)];
        }
        $total = $this->db->prepare("SELECT COUNT(*) FROM orders WHERE courier_id = :c AND status = 'completed'");
        $total->execute(['c' => $this->courier->id]);
        return ['today' => $week[6]['n'], 'today_cents' => $week[6]['cents'], 'total' => (int)$total->fetchColumn(), 'week' => $week];
    }
}
