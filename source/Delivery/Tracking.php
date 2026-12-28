<?php

declare(strict_types=1);

namespace Source\Delivery;

use PDO;
use Source\Orders\OrderError;
use Source\Orders\Status;
use Source\Support\ValidationError;

/**
 * Posição do entregador. Guarda só a última, enquanto ele está disponível ou com pedido a caminho, e apaga no fim (LGPD).
 * Disponível, ela só serve para escolher quem está mais perto da loja (Dispatch). Quem vê é o cliente do pedido a caminho.
 */
final class Tracking
{
    /** A partir desta distância do endereço, em metros, o cliente é avisado de que o entregador está perto. */
    public const NEAR_METERS = 500;
    /** Quem fechou o aplicativo sem ficar indisponível deixa a posição para trás: ela é apagada depois disto. */
    private const KEEP_MINUTES = 10;
    /** Posição mais velha que isto não é mostrada: o entregador pode ter saído do aplicativo. */
    private const FRESH_SECONDS = 180;

    public function __construct(private PDO $db)
    {
    }

    /** @return array{lat:float,lng:float}|null ponto válido, ou nulo quando não foi informado */
    public static function point(mixed $lat, mixed $lng): ?array
    {
        if (!is_numeric($lat) || !is_numeric($lng)) {
            return null;
        }
        [$lat, $lng] = [round((float)$lat, 6), round((float)$lng, 6)];
        return abs($lat) <= 90 && abs($lng) <= 180 && ($lat !== 0.0 || $lng !== 0.0) ? ['lat' => $lat, 'lng' => $lng] : null;
    }

    /** Distância em linha reta, em metros. */
    public static function meters(array $a, array $b): float
    {
        $h = sin(deg2rad($b['lat'] - $a['lat']) / 2) ** 2 + cos(deg2rad($a['lat'])) * cos(deg2rad($b['lat'])) * sin(deg2rad($b['lng'] - $a['lng']) / 2) ** 2;
        return 12_742_000 * asin(sqrt($h));
    }

    public function record(int $courierId, mixed $lat, mixed $lng, mixed $accuracy): void
    {
        $point = self::point($lat, $lng) ?? throw new ValidationError('Posição inválida.');
        $this->db->exec('DELETE FROM courier_positions WHERE recorded_at < NOW() - INTERVAL ' . self::KEEP_MINUTES . ' MINUTE');
        // A condição vai no próprio INSERT: posição que chega depois da entrega ou de ficar indisponível não é gravada.
        $stmt = $this->db->prepare("INSERT INTO courier_positions (courier_id, lat, lng, accuracy, recorded_at)
            SELECT :c, :lat, :lng, :a, NOW() FROM DUAL WHERE EXISTS (SELECT 1 FROM orders WHERE courier_id = :c2 AND status = 'delivering') OR EXISTS (SELECT 1 FROM couriers WHERE id = :c3 AND status = 'approved' AND other_stores = 1 AND is_online = 1)
            ON DUPLICATE KEY UPDATE lat = VALUES(lat), lng = VALUES(lng), accuracy = VALUES(accuracy), recorded_at = VALUES(recorded_at)");
        $stmt->execute(['c' => $courierId, 'c2' => $courierId, 'c3' => $courierId, 'lat' => $point['lat'], 'lng' => $point['lng'], 'a' => is_numeric($accuracy) ? max(0, min(65535, (int)round((float)$accuracy))) : null]);
        if ($stmt->rowCount() === 0 && !$this->needed($courierId)) {
            throw new OrderError('A posição só é usada enquanto você está disponível ou em entrega.');
        }
    }

    /** Chamado quando um pedido deixa de estar a caminho ou o entregador fica indisponível. */
    public function forget(int $courierId): void
    {
        if (!$this->needed($courierId)) {
            $this->db->prepare('DELETE FROM courier_positions WHERE courier_id = :c')->execute(['c' => $courierId]);
        }
    }

    private function needed(int $courierId): bool
    {
        $stmt = $this->db->prepare("SELECT EXISTS (SELECT 1 FROM orders WHERE courier_id = :c AND status = 'delivering') OR EXISTS (SELECT 1 FROM couriers WHERE id = :c2 AND status = 'approved' AND other_stores = 1 AND is_online = 1)");
        $stmt->execute(['c' => $courierId, 'c2' => $courierId]);
        return (bool)$stmt->fetchColumn();
    }

    /** O que o cliente vê do pedido dele. Nulo fora da entrega. */
    public function forOrder(object $order): ?array
    {
        if ($order->status !== Status::DELIVERING || $order->courier_id === null) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT lat, lng, accuracy, recorded_at FROM courier_positions WHERE courier_id = :c AND recorded_at >= :since AND recorded_at >= NOW() - INTERVAL ' . self::FRESH_SECONDS . ' SECOND');
        $stmt->execute(['c' => $order->courier_id, 'since' => $order->delivering_at]);
        $p = $stmt->fetch();
        return ['courier' => $p ? ['lat' => (float)$p->lat, 'lng' => (float)$p->lng, 'accuracy' => $p->accuracy !== null ? (int)$p->accuracy : null, 'at' => (new \DateTimeImmutable($p->recorded_at))->format(DATE_ATOM)] : null,
            'destination' => self::point($order->lat, $order->lng), 'near_meters' => self::NEAR_METERS];
    }
}
