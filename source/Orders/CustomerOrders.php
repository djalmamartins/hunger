<?php

declare(strict_types=1);

namespace Source\Orders;

use PDO;
use Source\Core\Connect;

/** Pedidos vistos por quem comprou: só os da própria conta. */
final class CustomerOrders
{
    private PDO $db;

    public function __construct(private int $userId, ?PDO $pdo = null)
    {
        $this->db = $pdo ?? Connect::getInstance();
    }

    /** @return list<object> */
    public function list(): array
    {
        (new PixPayments($this->db))->expire();
        $stmt = $this->db->prepare('SELECT o.*, s.name AS store, s.slug AS store_slug, s.logo AS store_logo FROM orders o JOIN stores s ON s.id = o.store_id WHERE o.user_id = :u ORDER BY o.created_at DESC LIMIT 60');
        $stmt->execute(['u' => $this->userId]);
        return array_map([$this, 'withCode'], (new PixPayments($this->db))->attach(Orders::attachItems($this->db, $stmt->fetchAll())));
    }

    public function find(string $uuid): ?object
    {
        (new PixPayments($this->db))->expire();
        $stmt = $this->db->prepare('SELECT o.*, s.name AS store, s.slug AS store_slug, s.logo AS store_logo, s.phone AS store_phone, u.name AS courier_name, r.rating, r.comment AS review
            FROM orders o JOIN stores s ON s.id = o.store_id LEFT JOIN couriers c ON c.id = o.courier_id LEFT JOIN users u ON u.id = c.user_id
            LEFT JOIN reviews r ON r.order_id = o.id WHERE o.user_id = :u AND o.uuid = :id');
        $stmt->execute(['u' => $this->userId, 'id' => $uuid]);
        $order = $stmt->fetch();
        return $order ? $this->withCode((new PixPayments($this->db))->attach(Orders::attachItems($this->db, [$order]))[0]) : null;
    }

    private function withCode(object $order): object
    {
        $order->delivery_code = (new Handoff($this->db))->customerCode($order);
        return $order;
    }

    public function review(string $uuid, int $rating, string $comment): void
    {
        $order = $this->find($uuid);
        if ($order === null || $order->status !== Status::COMPLETED) {
            throw new OrderError('Só dá para avaliar um pedido concluído.');
        }
        if ($order->rating !== null) {
            throw new OrderError('Este pedido já foi avaliado.');
        }
        if ($rating < 1 || $rating > 5) {
            throw new OrderError('Escolha de 1 a 5 estrelas.');
        }
        $this->db->prepare('INSERT INTO reviews (tenant_id, store_id, order_id, user_id, rating, comment) VALUES (:t, :s, :o, :u, :r, :c)')
            ->execute(['t' => $order->tenant_id, 's' => $order->store_id, 'o' => $order->id, 'u' => $this->userId, 'r' => $rating, 'c' => mb_substr(trim($comment), 0, 500) ?: null]);
    }
}
