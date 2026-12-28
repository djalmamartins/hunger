<?php

declare(strict_types=1);

namespace Source\Delivery;

use PDO;
use Source\Orders\OrderError;
use Source\Orders\Status;

/**
 * Nota que o entregador dá ao cliente: estrelas e, com 1 ou 2, um motivo pronto. Sem texto.
 * Só a equipe Hunger vê. A nota não bloqueia ninguém nem muda corrida: relatos de entregadores diferentes pedem uma conversa.
 */
final class CustomerRatings
{
    public const REASONS = ['slow' => 'Demorou a descer', 'go_up' => 'Quis que eu subisse', 'no_code' => 'Não falou o código', 'rude' => 'Me tratou mal', 'payment' => 'Problema para pagar'];
    /** Só aparece em entrega na porta. */
    private const DOOR = ['door' => 'Pediu na porta sem precisar'];
    private const DAYS = 7;
    /** Relatos de tantos entregadores diferentes, neste período, abrem uma conversa. */
    public const REPORTS = 3;
    private const REPORT_DAYS = 90;

    public function __construct(private PDO $db)
    {
    }

    public static function label(?string $reason): ?string
    {
        return (self::REASONS + self::DOOR)[$reason] ?? null;
    }

    /** @return array<string,string> */
    private static function reasons(object $order): array
    {
        return (int)$order->at_door ? array_diff_key(self::REASONS, ['go_up' => 1]) + self::DOOR : self::REASONS;
    }

    /** Pedidos que ainda aceitam nota. @param list<object> $orders @return array<int,list<array{key:string,label:string}>> motivos por id do pedido */
    public function pending(array $orders): array
    {
        if ($orders === []) {
            return [];
        }
        $ids = implode(',', array_map(static fn(object $o): int => (int)$o->id, $orders));
        $rated = $this->db->query("SELECT order_id FROM customer_ratings WHERE order_id IN ({$ids})")->fetchAll(PDO::FETCH_COLUMN);
        $out = [];
        foreach ($orders as $o) {
            if (!in_array((int)$o->id, array_map('intval', $rated), true) && self::rateable($o)) {
                $r = self::reasons($o);
                $out[(int)$o->id] = array_map(static fn(string $k, string $l): array => ['key' => $k, 'label' => $l], array_keys($r), $r);
            }
        }
        return $out;
    }

    private static function rateable(object $o): bool
    {
        $end = $o->status === Status::COMPLETED ? $o->completed_at : (Status::failed($o) ? $o->cancelled_at : null);
        return $end !== null && strtotime((string)$end) >= time() - self::DAYS * 86400;
    }

    public function rate(object $order, int $courierId, int $rating, string $reason): void
    {
        if (!self::rateable($order)) {
            throw new OrderError('Só dá para avaliar uma entrega terminada nos últimos ' . self::DAYS . ' dias.');
        }
        if ($rating < 1 || $rating > 5) {
            throw new OrderError('Escolha de 1 a 5 estrelas.');
        }
        $stmt = $this->db->prepare('INSERT IGNORE INTO customer_ratings (order_id, courier_id, user_id, rating, reason) VALUES (:o, :c, :u, :r, :m)');
        $stmt->execute(['o' => $order->id, 'c' => $courierId, 'u' => $order->user_id, 'r' => $rating, 'm' => $rating <= 2 && isset(self::reasons($order)[$reason]) ? $reason : null]);
        if ($stmt->rowCount() !== 1) {
            throw new OrderError('Você já avaliou esta entrega.');
        }
    }

    /** Clientes com relatos de vários entregadores desde a última conversa. @return list<object> */
    public function toTalk(): array
    {
        return $this->db->query("SELECT u.id, u.name, u.phone, COUNT(DISTINCT x.courier_id) AS couriers, COUNT(*) AS reports, MAX(x.at) AS last_at FROM (
                SELECT user_id, courier_id, created_at AS at FROM customer_ratings WHERE rating <= 2
                UNION ALL SELECT o.user_id, i.courier_id, i.closed_at FROM delivery_issues i JOIN orders o ON o.id = i.order_id WHERE i.status = 'failed' AND i.fault = 'customer'
            ) x JOIN users u ON u.id = x.user_id AND u.status <> 'closed'
            WHERE x.at >= NOW() - INTERVAL " . self::REPORT_DAYS . " DAY AND x.at > COALESCE((SELECT MAX(t.created_at) FROM customer_talks t WHERE t.user_id = u.id), '2000-01-01')
            GROUP BY u.id, u.name, u.phone HAVING couriers >= " . self::REPORTS . ' ORDER BY last_at DESC LIMIT 50')->fetchAll();
    }

    public function talked(int $userId, string $note, int $by): void
    {
        if (trim($note) === '') {
            throw new OrderError('Escreva o que foi conversado.');
        }
        $this->db->prepare('INSERT INTO customer_talks (user_id, note, created_by) SELECT id, :n, :b FROM users WHERE id = :u')->execute(['n' => mb_substr(trim($note), 0, 255), 'b' => $by, 'u' => $userId]);
    }
}
