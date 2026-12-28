<?php

declare(strict_types=1);

namespace Source\Delivery;

use PDO;
use Source\Orders\Status;

/**
 * Escolhe quem recebe a corrida: o entregador disponível mais perto da loja, um de cada vez.
 * Quem não responde em OFFER_SECONDS passa a vez. Sem mais ninguém, ou sem ponto da loja, a corrida abre para todos da cidade.
 * Não há tarefa agendada: a vez anda quando algum entregador ou a loja lê a lista.
 */
final class Dispatch
{
    public const OFFER_SECONDS = 40;
    /** Posição mais velha que isto não serve para escolher: o aplicativo pode estar fechado. */
    private const FRESH_SECONDS = 90;

    /** Entregador (c) que recebe corrida do Hunger agora: aprovado, aceita outras lojas e sem pedido da própria loja em mãos. */
    public const FREE = "c.status = 'approved' AND c.other_stores = 1 AND NOT EXISTS (SELECT 1 FROM orders t WHERE t.courier_id = c.id AND t.courier_pool = 'store' AND t.status IN ('ready','delivering'))";

    public function __construct(private PDO $db)
    {
    }

    /**
     * Situação de cada corrida que espera entregador, já passando a vez de quem não respondeu.
     *
     * @param list<object> $orders pedidos com id, store_id, status, courier_id, courier_called_at e courier_pool
     * @return array<int,array{state:string,courier_id:?int,courier:?string,until:?string,seconds:?int}> por id do pedido.
     *   state: team (para a equipe da loja, sem vez), offered (na vez de um entregador), open (para todos) ou unanswered (para todos, porque ninguém da vez respondeu)
     */
    public function states(array $orders): array
    {
        $waiting = $team = [];
        $none = ['courier_id' => null, 'courier' => null, 'until' => null, 'seconds' => null];
        foreach ($orders as $o) {
            if ($o->status === Status::READY && $o->courier_id === null && $o->courier_called_at !== null) {
                if ($o->courier_pool === 'store') {
                    $team[(int)$o->id] = ['state' => 'team'] + $none;
                } else {
                    $waiting[(int)$o->id] = $o;
                }
            }
        }
        if (!$waiting) {
            return $team;
        }
        $states = $this->read(array_keys($waiting));
        $moved = [];
        foreach ($waiting as $id => $o) {
            if ($states[$id] === null && $this->advance($id)) {
                $moved[] = $id;
            }
        }
        $states = ($moved ? $this->read($moved) : []) + $states;
        return array_map(static fn(?array $s): array => $s ?? ['state' => 'open'] + $none, $states) + $team;
    }

    /** Se este entregador pode ver e aceitar a corrida agora. */
    public static function allows(array $state, int $courierId): bool
    {
        return $state['state'] !== 'offered' || $state['courier_id'] === $courierId;
    }

    /** Corrida aceita: as ofertas acabam. Se ela voltar para a lista, a escolha começa de novo. */
    public function clear(int $orderId): void
    {
        $this->db->prepare('DELETE FROM courier_offers WHERE order_id = :o')->execute(['o' => $orderId]);
    }

    /** Última oferta de cada pedido. Nulo quando está na hora de escolher alguém. @param list<int> $ids @return array<int,?array> */
    private function read(array $ids): array
    {
        $in = implode(',', array_map('intval', $ids));
        $rows = $this->db->query("SELECT f.order_id, f.courier_id, u.name, f.offered_at + INTERVAL " . self::OFFER_SECONDS . " SECOND AS until,
                TIMESTAMPDIFF(SECOND, NOW(), f.offered_at + INTERVAL " . self::OFFER_SECONDS . " SECOND) AS seconds,
                (SELECT COUNT(*) FROM courier_offers x WHERE x.order_id = f.order_id AND x.courier_id IS NOT NULL) AS tried,
                (c.is_online = 1 AND " . self::FREE . " AND NOT EXISTS (SELECT 1 FROM courier_refusals r WHERE r.order_id = f.order_id AND r.courier_id = f.courier_id)) AS standing
            FROM courier_offers f LEFT JOIN couriers c ON c.id = f.courier_id LEFT JOIN users u ON u.id = c.user_id
            WHERE f.id IN (SELECT MAX(id) FROM courier_offers WHERE order_id IN ({$in}) GROUP BY order_id)")->fetchAll();
        $states = array_fill_keys($ids, null);
        foreach ($rows as $r) {
            if ($r->courier_id === null) {
                $states[(int)$r->order_id] = ['state' => (int)$r->tried ? 'unanswered' : 'open', 'courier_id' => null, 'courier' => null, 'until' => null, 'seconds' => null];
            } elseif ((int)$r->standing && (int)$r->seconds > 0) {
                $states[(int)$r->order_id] = ['state' => 'offered', 'courier_id' => (int)$r->courier_id, 'courier' => explode(' ', trim($r->name))[0], 'until' => $r->until, 'seconds' => (int)$r->seconds];
            }
        }
        return $states;
    }

    /** Passa a vez. Falso quando a loja não tem ponto no mapa: aí não há o que comparar e nada é gravado. */
    private function advance(int $orderId): bool
    {
        $own = !$this->db->inTransaction() && $this->db->beginTransaction();
        try {
            // A trava no pedido impede que duas leituras ao mesmo tempo ofereçam a corrida a duas pessoas.
            $stmt = $this->db->prepare("SELECT o.id, s.lat, s.lng, s.city FROM orders o JOIN stores s ON s.id = o.store_id WHERE o.id = :o AND o.status = 'ready' AND o.courier_id IS NULL AND o.courier_pool = 'hunger' FOR UPDATE");
            $stmt->execute(['o' => $orderId]);
            $order = $stmt->fetch();
            $store = $order ? Tracking::point($order->lat, $order->lng) : null;
            if ($store !== null && $this->read([$orderId])[$orderId] === null) {
                $this->db->prepare('INSERT INTO courier_offers (order_id, courier_id, offered_at) VALUES (:o, :c, NOW())')
                    ->execute(['o' => $orderId, 'c' => $this->nearest($orderId, $order->city, $store)]);
            }
            if ($own) {
                $this->db->commit();
            }
            return $store !== null;
        } catch (\Throwable $e) {
            if ($own) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** Disponível mais perto da loja que ainda não teve a vez nem recusou. */
    private function nearest(int $orderId, string $city, array $store): ?int
    {
        $stmt = $this->db->prepare("SELECT c.id, p.lat, p.lng FROM couriers c JOIN courier_positions p ON p.courier_id = c.id AND p.recorded_at >= NOW() - INTERVAL " . self::FRESH_SECONDS . " SECOND
            WHERE " . self::FREE . " AND c.is_online = 1 AND c.city = :city
            AND NOT EXISTS (SELECT 1 FROM courier_refusals r WHERE r.order_id = :o1 AND r.courier_id = c.id)
            AND NOT EXISTS (SELECT 1 FROM courier_offers f WHERE f.order_id = :o2 AND f.courier_id = c.id)");
        $stmt->execute(['city' => $city, 'o1' => $orderId, 'o2' => $orderId]);
        [$best, $least] = [null, INF];
        foreach ($stmt->fetchAll() as $c) {
            $meters = Tracking::meters($store, ['lat' => (float)$c->lat, 'lng' => (float)$c->lng]);
            if ($meters < $least) {
                [$best, $least] = [(int)$c->id, $meters];
            }
        }
        return $best;
    }
}
