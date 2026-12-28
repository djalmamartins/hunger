<?php

declare(strict_types=1);

namespace Source\Controllers\Cms;

use Source\Delivery\Issues;
use Source\Orders\Handoff;
use Source\Orders\OrderError;
use Source\Orders\Orders;
use Source\Orders\PixPayments;
use Source\Orders\Status;
use Source\Support\Audit;
use Source\Support\ValidationError;

/** Pedidos de todas as lojas, para a equipe atender cliente e loja. */
final class OrdersDesk extends Desk
{
    public function index(array $data): void
    {
        if (!$this->open()) {
            return;
        }
        (new PixPayments(self::db()))->expire();
        $q = self::query('q');
        $status = self::query('situacao', 20);
        $where = '1 = 1';
        $bind = [];
        if ($status === 'late') {
            $where .= " AND o.status = 'new' AND o.created_at < NOW() - INTERVAL 10 MINUTE";
        } elseif ($status === 'open') {
            $where .= " AND o.status IN ('new','confirmed','preparing','ready','delivering')";
        } elseif (isset(Status::LABELS[$status])) {
            $where .= ' AND o.status = :st';
            $bind['st'] = $status;
        }
        if ($q !== '') {
            $where .= ' AND (o.customer_name LIKE :q1 OR s.name LIKE :q2 OR o.number = :n)';
            $bind += ['q1' => self::like($q), 'q2' => self::like($q), 'n' => (int)ltrim($q, '#')];
        }
        $this->render('orders', ['title' => 'Pedidos', 'current' => 'pedidos', 'q' => $q, 'status' => $status]
            + self::paged("SELECT o.*, s.name AS store FROM orders o JOIN stores s ON s.id = o.store_id WHERE {$where} ORDER BY o.created_at DESC, o.id DESC", $bind));
    }

    private function find(array $data): ?object
    {
        return self::row('SELECT o.*, s.name AS store, s.uuid AS store_uuid, s.phone AS store_phone, u.name AS courier_name, u.phone AS courier_phone FROM orders o JOIN stores s ON s.id = o.store_id
            LEFT JOIN couriers c ON c.id = o.courier_id LEFT JOIN users u ON u.id = c.user_id WHERE o.uuid = :u', ['u' => (string)($data['id'] ?? '')]);
    }

    public function show(array $data): void
    {
        if (!$this->open()) {
            return;
        }
        $o = $this->find($data);
        if ($o === null) {
            $this->missing('Pedido não encontrado.', '/pedidos');
            return;
        }
        $o = (new PixPayments(self::db()))->attach(Orders::attachItems(self::db(), [$o]))[0];
        $this->render('order', ['title' => 'Pedido #' . $o->number, 'current' => 'pedidos', 'o' => $o,
            'events' => self::rows('SELECT e.*, u.name AS user_name FROM order_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.order_id = :o ORDER BY e.id', ['o' => $o->id]),
            'issue' => (new Issues(self::db()))->open([$o])[(int)$o->id] ?? null, 'failure' => (new Issues(self::db()))->failed([$o])[(int)$o->id] ?? null,
            'rating' => self::row('SELECT rating, reason FROM customer_ratings WHERE order_id = :o', ['o' => $o->id])]);
    }

    public function update(array $data): void
    {
        match ($data['do'] ?? '') {
            'release' => $this->release($data),
            'handoff' => $this->handoff($data),
            'issue-close', 'issue-resolve', 'issue-review', 'issue-received' => $this->issue($data),
            'pix-refund', 'pix-deny' => $this->pix($data),
            default => $this->cancel($data),
        };
    }

    /** Tira a corrida de um entregador que ainda não retirou: ela volta para a lista, menos para ele. */
    private function release(array $data): void
    {
        $this->act($data, '/pedidos/' . (string)($data['id'] ?? ''), function () use ($data): void {
            $o = $this->find($data) ?? throw new ValidationError('Pedido não encontrado.');
            if (self::run("UPDATE orders SET courier_id = NULL, courier_called_at = COALESCE(courier_called_at, NOW()) WHERE id = :id AND courier_id = :c AND status = 'ready'", ['id' => $o->id, 'c' => (int)$o->courier_id]) !== 1) {
                throw new ValidationError('O entregador já retirou este pedido.');
            }
            self::run('INSERT IGNORE INTO courier_refusals (courier_id, order_id) VALUES (:c, :o)', ['c' => $o->courier_id, 'o' => $o->id]);
            (new Handoff(self::db()))->renewPickup((int)$o->id);
            Audit::record('update', 'orders', (int)$o->id, ['courier' => $o->courier_name], ['courier' => null]);
        }, 'A corrida voltou para os outros entregadores.');
    }

    /** Quem devia falar o código não tem: a equipe passa o pedido adiante e o motivo fica no histórico. */
    private function handoff(array $data): void
    {
        $this->act($data, '/pedidos/' . (string)($data['id'] ?? ''), function () use ($data): void {
            $o = $this->find($data) ?? throw new ValidationError('Pedido não encontrado.');
            $reason = trim((string)($data['reason'] ?? ''));
            $to = (new Handoff(self::db()))->withoutCode($o, $reason !== '' ? 'Equipe Hunger: ' . $reason : '', $this->user->id, (string)($data['payment_method'] ?? '') ?: null);
            Audit::record('update', 'orders', (int)$o->id, ['status' => $o->status], ['status' => $to, 'sem_codigo' => $reason]);
        }, 'Pedido liberado sem código.');
    }

    /** Problema na entrega: a equipe resolve, encerra dizendo de quem foi a falha, confere depois e confirma a volta do pedido. */
    private function issue(array $data): void
    {
        $this->act($data, '/pedidos/' . (string)($data['id'] ?? ''), function () use ($data): void {
            $o = $this->find($data) ?? throw new ValidationError('Pedido não encontrado.');
            $issues = new Issues(self::db());
            [$fault, $note] = [(string)($data['fault'] ?? ''), (string)($data['note'] ?? '')];
            match ($data['do']) {
                'issue-resolve' => $issues->resolve($o, $this->user->id),
                'issue-close' => $issues->closeByTeam($o, $fault, $note, $this->user->id),
                'issue-review' => $issues->review($o, $fault, !empty($data['release']), $note, $this->user->id),
                'issue-received' => $issues->received($o),
            };
            Audit::record('update', 'delivery_issues', (int)$o->id, null, ['acao' => $data['do'], 'culpa' => $fault, 'nota' => $note]);
        }, 'Entrega atualizada.');
    }

    /** Pedido pago que não foi entregue: uma pessoa decide se o dinheiro volta. Dá para rever uma negativa. */
    private function pix(array $data): void
    {
        $this->act($data, '/pedidos/' . (string)($data['id'] ?? ''), function () use ($data): void {
            $o = $this->find($data) ?? throw new ValidationError('Pedido não encontrado.');
            $note = (string)($data['note'] ?? '');
            (new PixPayments(self::db()))->decide($o, $data['do'] === 'pix-refund', $note, $this->user->id);
            Audit::record('update', 'order_payments', (int)$o->id, null, ['acao' => $data['do'], 'motivo' => $note]);
        }, 'Decisão registrada. O cliente e a loja veem o resultado.');
    }

    private function cancel(array $data): void
    {
        $this->act($data, '/pedidos/' . (string)($data['id'] ?? ''), function () use ($data): void {
            $o = $this->find($data) ?? throw new ValidationError('Pedido não encontrado.');
            $reason = trim((string)($data['reason'] ?? ''));
            if ($reason === '') {
                throw new ValidationError('Escreva o motivo do cancelamento. O cliente e a loja vão ver.');
            }
            Orders::transition(self::db(), $o, Status::CANCELLED, $this->user->id, 'Equipe Hunger: ' . $reason);
            Audit::record('update', 'orders', (int)$o->id, ['status' => $o->status], ['status' => 'cancelled', 'motivo' => $reason]);
        }, 'Pedido cancelado.');
    }
}
