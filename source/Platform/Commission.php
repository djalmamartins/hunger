<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;

/** Comissão do Hunger: só sobre os produtos. A taxa de entrega nunca entra, e pedido de balcão também não. */
final class Commission
{
    /** Valor do pedido (o) que conta. Cupom de entrega grátis desconta a taxa, não os produtos. */
    public const BASE = "IF(o.type = 'counter', 0, o.subtotal - IF(EXISTS (SELECT 1 FROM coupons k WHERE k.id = o.coupon_id AND k.type = 'shipping'), 0, o.discount))";
    /** Taxa do pedido (o) que é do entregador do Hunger. Entrega da própria loja fica com ela. */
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
}
