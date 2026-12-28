<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;

/** Comissão do Hunger: só sobre os produtos. A taxa de entrega nunca entra, e pedido de balcão também não. */
final class Commission
{
    /** Valor do pedido (o) que conta. Cupom de entrega grátis desconta a taxa, não os produtos. */
    public const BASE = "IF(o.type = 'counter', 0, o.subtotal - IF(EXISTS (SELECT 1 FROM coupons k WHERE k.id = o.coupon_id AND k.type = 'shipping'), 0, o.discount))";
    /** Parte do pedido (o) que é do entregador do Hunger. Entrega da própria loja fica com ela. */
    public const COURIER = "IF(o.type = 'delivery' AND o.courier_id IS NOT NULL AND o.courier_pool = 'hunger', o.courier_fee, 0)";

    /** Comissão da empresa em centésimos de por cento (8% = 800): a combinada com ela ou a do plano. */
    public static function rate(PDO $db, int $tenantId): int
    {
        $stmt = $db->prepare('SELECT COALESCE(t.commission_percent, p.commission_percent, 0) FROM tenants t LEFT JOIN plans p ON p.id = t.plan_id WHERE t.id = :t');
        $stmt->execute(['t' => $tenantId]);
        return cents($stmt->fetchColumn() ?: 0);
    }

    public static function of(int $cents, int $rate): int
    {
        return (int)round($cents * $rate / 10000);
    }

    /** Menor preço em que a loja recebe pelo menos $net depois da comissão. Somar a porcentagem não basta: ela incide sobre o preço final. */
    public static function priceFor(int $net, int $rate): ?int
    {
        return $rate >= 10000 ? null : intdiv($net * 10000 + 9999 - $rate, 10000 - $rate);
    }

    /** 800 vira "8", 1250 vira "12,5". */
    public static function label(int $rate): string
    {
        return rtrim(rtrim(number_format($rate / 100, 2, ',', ''), '0'), ',');
    }

    /**
     * Para onde vai o que o cliente paga, em centavos: loja + entregador + Hunger = total (Portaria Senacon 61/2026).
     * 'courier' é nulo quando a loja entrega com gente dela: o pagamento é combinado entre os dois e o Hunger não conhece o valor.
     * 'gain' é a parte da taxa de entrega que fica com a loja; 'free' diz que a loja paga a entrega no lugar do cliente.
     * Nulo para pedido de balcão, que não passa pelo Hunger, e para cancelado, que não tem o que dividir.
     * @return array{total:int,store:int,courier:?int,hunger:int,delivery:bool,gain:int,free:bool}|null
     */
    public static function split(object $o): ?array
    {
        if ($o->type === 'counter' || $o->status === 'cancelled') {
            return null;
        }
        $delivery = $o->type === 'delivery';
        // Saiu sem entregador no aplicativo: foi a loja que levou.
        $byStore = $o->courier_pool === 'store' || ($o->courier_id === null && in_array($o->status, ['delivering', 'completed'], true));
        $courier = $delivery && !$byStore ? cents($o->courier_fee) : null;
        [$total, $hunger, $free] = [cents($o->total), cents($o->commission), (bool)$o->free_delivery];
        return ['total' => $total, 'store' => $total - $hunger - (int)$courier, 'courier' => $courier, 'hunger' => $hunger, 'delivery' => $delivery,
            'gain' => $courier === null || $free ? 0 : max(0, cents($o->delivery_fee) - $courier), 'free' => $free];
    }

    /**
     * O quadro pronto para a tela: nome, valor em centavos (nulo quando é a loja que combina) e explicação curta.
     * @return list<array{label:string,cents:?int,note:?string}>
     */
    public static function splitLines(object $o, string $store): array
    {
        $s = self::split($o);
        if ($s === null) {
            return [];
        }
        $courier = match (true) {
            $s['courier'] === null => 'Entrega feita pela loja, que paga o entregador.',
            $s['free'] => 'Entrega grátis: quem paga é a loja.',
            $s['gain'] === 0 => 'A taxa de entrega vai inteira para quem entrega.',
            default => 'Parte da taxa de entrega.',
        };
        return array_values(array_filter([
            ['label' => $store, 'cents' => $s['store'], 'note' => $s['gain'] > 0 ? 'Inclui ' . money($s['gain']) . ' da taxa de entrega.' : null],
            $s['delivery'] ? ['label' => 'Entregador', 'cents' => $s['courier'], 'note' => $courier] : null,
            ['label' => 'Hunger', 'cents' => $s['hunger'], 'note' => 'Comissão sobre os produtos, paga pela loja.'],
        ]));
    }
}
