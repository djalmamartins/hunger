<?php

declare(strict_types=1);

namespace Source\Orders;

use PDO;

/**
 * Passagem do pedido de mão em mão, com código de 4 números.
 * Retirada: o entregador fala o código dele e a loja confere. Entrega ou retirada pelo cliente: o cliente fala o dele.
 * Entregador da equipe da loja sai sem código, mas entrega com o do cliente. Pedido levado sem o aplicativo não usa código. Quem recebe um código nunca vê o do outro.
 */
final class Handoff
{
    /** Começo da nota no histórico quando o pedido passou sem código. */
    public const RELEASED = 'Sem código: ';
    public const PICKUP = 'pickup';
    public const CUSTOMER = 'customer';
    private const TRIES = 5;

    /** Recusa que só aparece depois de gravar a tentativa. */
    private ?OrderError $error = null;

    public function __construct(private PDO $db)
    {
    }

    /** Qual código esta mudança exige; nulo quando nenhum. */
    public static function required(object $order, string $to): ?string
    {
        $courier = $order->type === 'delivery' && $order->courier_id !== null;
        return match (true) {
            $to === Status::DELIVERING && $courier && $order->courier_pool !== 'store' => self::PICKUP,
            $to === Status::COMPLETED && ($courier || $order->type === 'pickup') => self::CUSTOMER,
            default => null,
        };
    }

    /** Próxima passagem de um pedido em aberto, ou nulo. Depois da entrega não há código: ele é apagado, e pedir de novo criaria outro número. */
    public static function next(object $order): ?string
    {
        return in_array($order->status, [Status::READY, Status::DELIVERING], true) ? self::required($order, self::target($order)) : null;
    }

    private static function target(object $order): string
    {
        return in_array($order->status, [Status::READY, Status::DELIVERING], true) ? Status::next($order->status, $order->type)[0] : $order->status;
    }

    /** Código que o entregador fala na loja. Só para o entregador da corrida. */
    public function pickupCode(object $order): ?string
    {
        return self::next($order) === self::PICKUP ? $this->codes((int)$order->id)->pickup_code : null;
    }

    /** Código que o cliente fala ao receber. Só para quem comprou. */
    public function customerCode(object $order): ?string
    {
        return self::next($order) === self::CUSTOMER ? $this->codes((int)$order->id)->customer_code : null;
    }

    /** Código que a loja vê na tela para comparar com o que ouve no balcão. O da entrega na casa do cliente nunca aparece para ela. */
    public function shownCode(object $order): ?string
    {
        return $order->status === Status::READY && ($kind = self::next($order)) !== null ? $this->codes((int)$order->id)->{$kind . '_code'} : null;
    }

    /** A loja ouviu o código e confirmou com um toque. $shown é o que estava na tela dela: se o entregador mudou, não vale mais. */
    public function release(object $order, string $shown, int $userId, ?string $received = null): string
    {
        return $this->locked($order, function (object $current, string $kind, string $to) use ($shown, $userId, $received): string {
            if ($current->status !== Status::READY) {
                throw new OrderError('Este pedido só é concluído com o código do cliente.', 'code_required');
            }
            if (!hash_equals($this->codes((int)$current->id, true)->{$kind . '_code'}, $shown)) {
                throw new OrderError('O código deste pedido mudou. Confira o novo número antes de liberar.', 'code_changed');
            }
            $this->pass($current, $to, $userId, 'Código conferido pela loja', $received);
            return $to;
        });
    }

    /** O entregador digita o código do cliente. Erro conta uma tentativa mesmo que nada mais seja gravado. */
    public function confirm(object $order, string $code, int $userId, ?string $received = null): string
    {
        return $this->locked($order, function (object $current, string $kind, string $to) use ($code, $userId, $received): string {
            $codes = $this->codes((int)$current->id, true);
            $tries = (int)$codes->{$kind . '_tries'};
            if ($tries < self::TRIES && !hash_equals($codes->{$kind . '_code'}, digits($code))) {
                $this->db->prepare("UPDATE order_codes SET {$kind}_tries = {$kind}_tries + 1 WHERE order_id = :o")->execute(['o' => $current->id]);
                $left = self::TRIES - ++$tries;
                if ($left > 0) {
                    return $this->refuse('Código incorreto. ' . ($left === 1 ? 'Resta 1 tentativa.' : "Restam {$left} tentativas."), 'wrong_code');
                }
            }
            if ($tries >= self::TRIES) {
                return $this->refuse('Código bloqueado depois de ' . self::TRIES . ' erros. A loja ou a equipe Hunger pode liberar sem código, contando o motivo.', 'code_locked');
            }
            $this->pass($current, $to, $userId, 'Com código', $received);
            $this->db->prepare('UPDATE orders SET used_code = :c WHERE id = :id')->execute(['c' => $codes->{$kind . '_code'}, 'id' => $current->id]);
            return $to;
        });
    }

    /** Saída para quando a pessoa não tem o código. Quem liberou e o motivo ficam no histórico do pedido. */
    public function withoutCode(object $order, string $reason, int $userId, ?string $received = null): string
    {
        $reason = mb_substr(trim($reason), 0, 200);
        if ($reason === '') {
            throw new OrderError('Conte por que o pedido foi liberado sem o código.');
        }
        return $this->locked($order, function (object $current, string $kind, string $to) use ($reason, $userId, $received): string {
            $this->pass($current, $to, $userId, self::RELEASED . $reason, $received);
            return $to;
        });
    }

    /** A corrida voltou para a lista: o código do entregador anterior deixa de valer. */
    public function renewPickup(int $orderId): void
    {
        $this->db->prepare('UPDATE order_codes SET pickup_code = :c, pickup_tries = 0 WHERE order_id = :o')->execute(['c' => self::random(), 'o' => $orderId]);
    }

    /** @param callable(object,string,string):string $work */
    private function locked(object $order, callable $work): string
    {
        $this->error = null;
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT * FROM orders WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $order->id]);
            $current = $stmt->fetch();
            $to = $current ? self::target($current) : '';
            $kind = $current ? self::required($current, $to) : null;
            if ($kind === null || $current->status !== $order->status || $current->courier_id !== $order->courier_id) {
                throw new OrderError('Este pedido acabou de ser alterado por outra pessoa. Atualize a tela.');
            }
            $result = $work($current, $kind, $to);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return $this->error === null ? $result : throw $this->error;
    }

    private function refuse(string $message, string $slug): string
    {
        $this->error = new OrderError($message, $slug);
        return '';
    }

    private function pass(object $order, string $to, int $userId, string $note, ?string $received): void
    {
        Orders::transition($this->db, $order, $to, $userId, null, $note);
        if ($to === Status::COMPLETED) {
            $received = Status::prepaid($order) || $received === null || $received === '' ? $order->payment_method : $received;
            if (!isset(Status::RECEIVED[$received]) || ($received === PixPayments::METHOD && !Status::prepaid($order))) {
                throw new OrderError('Escolha como o pagamento foi recebido.');
            }
            $this->db->prepare('UPDATE orders SET received_method = :m WHERE id = :id')->execute(['m' => $received, 'id' => $order->id]);
        }
    }

    /** Os códigos nascem na primeira vez em que alguém precisa deles. */
    private function codes(int $orderId, bool $lock = false): object
    {
        $stmt = $this->db->prepare('SELECT * FROM order_codes WHERE order_id = :o' . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute(['o' => $orderId]);
        if ($row = $stmt->fetch()) {
            return $row;
        }
        $this->db->prepare('INSERT IGNORE INTO order_codes (order_id, pickup_code, customer_code) VALUES (:o, :p, :c)')->execute(['o' => $orderId, 'p' => self::random(), 'c' => self::random()]);
        $stmt->execute(['o' => $orderId]);
        return $stmt->fetch();
    }

    private static function random(): string
    {
        return str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }
}
