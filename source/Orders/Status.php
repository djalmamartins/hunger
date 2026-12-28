<?php

declare(strict_types=1);

namespace Source\Orders;

/** Situações do pedido e para onde cada uma pode ir. */
final class Status
{
    public const NEW = 'new';
    public const CONFIRMED = 'confirmed';
    public const PREPARING = 'preparing';
    public const READY = 'ready';
    public const DELIVERING = 'delivering';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';

    public const OPEN = [self::NEW, self::CONFIRMED, self::PREPARING, self::READY, self::DELIVERING];

    public const LABELS = [
        self::NEW => 'Novo pedido', self::CONFIRMED => 'Confirmado', self::PREPARING => 'Em preparo', self::READY => 'Pronto',
        self::DELIVERING => 'Em entrega', self::COMPLETED => 'Concluído', self::CANCELLED => 'Cancelado',
    ];

    public const TYPES = ['delivery' => 'Delivery', 'pickup' => 'Retirada', 'counter' => 'Balcão'];

    public const PAYMENTS = ['pix_online' => 'Pix pelo aplicativo', 'pix' => 'Pix na entrega', 'card' => 'Cartão na entrega', 'cash' => 'Dinheiro'];

    public const RECEIVED = ['pix_online' => 'Pix pelo aplicativo', 'pix' => 'Pix', 'card' => 'Cartão', 'cash' => 'Dinheiro'];

    /** Formas de pagar na entrega, na retirada ou no balcão. @param array<string,string> $labels @return array<string,string> */
    public static function inPerson(array $labels = self::PAYMENTS): array
    {
        return array_diff_key($labels, [PixPayments::METHOD => true]);
    }

    /** Pago antes, pelo aplicativo: ninguém cobra de novo na entrega. */
    public static function prepaid(object $order): bool
    {
        return $order->payment_method === PixPayments::METHOD;
    }

    /** @return list<string> */
    public static function next(string $status, string $type): array
    {
        return match ($status) {
            self::NEW => [self::CONFIRMED, self::CANCELLED],
            self::CONFIRMED => [self::PREPARING, self::CANCELLED],
            self::PREPARING => [self::READY, self::CANCELLED],
            self::READY => [$type === 'delivery' ? self::DELIVERING : self::COMPLETED, self::CANCELLED],
            self::DELIVERING => [self::COMPLETED],
            default => [],
        };
    }

    /** Saiu para entrega e voltou: só Delivery\Issues cancela um pedido que já está com o entregador. */
    public static function failed(object $order): bool
    {
        return $order->status === self::CANCELLED && $order->delivering_at !== null;
    }

    public static function label(object $order): string
    {
        return self::failed($order) ? 'Não entregue' : self::LABELS[$order->status] ?? $order->status;
    }

    public static function allows(string $from, string $to, string $type): bool
    {
        return in_array($to, self::next($from, $type), true);
    }
}
