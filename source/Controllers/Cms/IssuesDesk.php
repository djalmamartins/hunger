<?php

declare(strict_types=1);

namespace Source\Controllers\Cms;

use Source\Delivery\Issues;
use Source\Support\Audit;
use Source\Support\ValidationError;

/** Problemas na entrega: o que está acontecendo agora e o que a equipe ainda precisa conferir. */
final class IssuesDesk extends Desk
{
    public function index(array $data): void
    {
        if (!$this->open()) {
            return;
        }
        $status = self::query('situacao', 20);
        $where = match ($status) {
            'review' => "i.status = 'failed' AND i.reviewed_at IS NULL",
            'closed' => "i.status = 'failed'",
            'held' => 'i.customer_hold = 1',
            default => "i.status = 'open'",
        };
        // Quem não se sente seguro vem primeiro: a equipe liga para o entregador.
        $this->render('issues', ['title' => 'Problemas', 'current' => 'problemas', 'status' => $status, 'phone' => Issues::supportPhone(self::db()),
            'urgent' => self::rows("SELECT o.uuid, o.number, u.name, u.phone FROM delivery_issues i JOIN orders o ON o.id = i.order_id JOIN couriers c ON c.id = i.courier_id JOIN users u ON u.id = c.user_id
                WHERE i.reason = 'unsafe' AND i.reviewed_at IS NULL ORDER BY i.id DESC LIMIT 10")]
            + self::paged("SELECT i.*, o.uuid, o.number, o.customer_name, s.name AS store, u.name AS courier FROM delivery_issues i JOIN orders o ON o.id = i.order_id JOIN stores s ON s.id = o.store_id
                LEFT JOIN couriers c ON c.id = i.courier_id LEFT JOIN users u ON u.id = c.user_id WHERE {$where} ORDER BY i.id DESC"));
    }

    /** Telefone da equipe que aparece para o entregador quando ele tem um problema. */
    public function savePhone(array $data): void
    {
        $this->act($data, '/problemas', function () use ($data): void {
            $phone = digits($data['phone'] ?? '');
            if ($phone !== '' && !preg_match('/^\d{10,11}$/', $phone)) {
                throw new ValidationError('Informe o telefone com DDD.');
            }
            $phone === '' ? self::run("DELETE FROM site_settings WHERE name = 'courier_support_phone'")
                : self::run("INSERT INTO site_settings (name, value) VALUES ('courier_support_phone', :v) ON DUPLICATE KEY UPDATE value = VALUES(value)", ['v' => $phone]);
            Audit::record('update', 'site_settings', null, null, ['courier_support_phone' => $phone]);
        }, 'Telefone salvo.');
    }
}
