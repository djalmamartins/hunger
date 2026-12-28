<?php

declare(strict_types=1);

namespace Source\Orders;

use PDO;

/**
 * Pix pago no aplicativo, antes do preparo. Hoje o dinheiro cai na chave da loja e ela confere na conta: o que o cliente diz não vale como pagamento.
 * Um provedor com confirmação automática entra por aqui: grava o próprio código em open() e chama confirm() quando avisar que caiu. As telas não mudam.
 */
final class PixPayments
{
    public const METHOD = 'pix_online';
    /** Sem pagamento nem aviso do cliente neste tempo, o pedido é cancelado. */
    public const MINUTES = 15;
    /** Depois do cancelamento, por quantos dias o cliente ainda pode avisar que tinha pago. */
    private const CLAIM_DAYS = 7;

    public function __construct(private PDO $db)
    {
    }

    public static function accepts(object $store): bool
    {
        return !empty($store->pix_key) && !empty($store->pix_name);
    }

    /** Guarda o código do pedido. Roda dentro da gravação do pedido. */
    public function open(int $orderId, object $store, int $number, int $cents): void
    {
        $reference = 'HUNGER' . $number;
        $this->db->prepare('INSERT INTO order_payments (order_id, tenant_id, store_id, amount, code, reference, receiver, expires_at) VALUES (:o, :t, :s, :a, :c, :r, :n, NOW() + INTERVAL ' . self::MINUTES . ' MINUTE)')
            ->execute(['o' => $orderId, 't' => $store->tenant_id, 's' => $store->id, 'a' => decimal($cents), 'r' => $reference, 'n' => $store->pix_name,
                'c' => PixCode::build($store->pix_key, $store->pix_name, PixCode::plain((string)$store->city, 15) ?: 'BRASIL', $cents, $reference)]);
    }

    /** Põe em cada pedido o Pix dele, ou nulo. @param list<object> $orders @return list<object> */
    public function attach(array $orders): array
    {
        $rows = [];
        if ($orders !== []) {
            $in = implode(',', array_map(static fn(object $o): int => (int)$o->id, $orders));
            $rows = array_column($this->db->query("SELECT p.*, p.order_id AS id FROM order_payments p WHERE p.order_id IN ({$in})")->fetchAll(), null, 'order_id');
        }
        foreach ($orders as $o) {
            $o->pix = $rows[$o->id] ?? null;
            if ($o->pix !== null) {
                $o->pix->state = self::state($o, $o->pix);
            }
        }
        return $orders;
    }

    /** waiting, checking (o cliente avisou), paid, lapsed (cancelado sem pagar) ou a situação da devolução. */
    private static function state(object $order, object $pix): string
    {
        return match (true) {
            $pix->refund !== null => $pix->refund,
            $pix->paid_at !== null => 'paid',
            $order->status === Status::CANCELLED => 'lapsed',
            default => $pix->claimed_at !== null ? 'checking' : 'waiting',
        };
    }

    /** O que o cliente lê, no aplicativo e no site. */
    public static function message(object $order, string $store): string
    {
        $value = money(cents($order->pix->amount));
        $back = money(cents($order->pix->refund_amount ?? $order->pix->amount));
        $kept = cents($order->pix->amount) - cents($order->pix->refund_amount ?? $order->pix->amount);
        $fee = $kept > 0 ? ' A taxa de entrega de ' . money($kept) . ' não volta, porque o entregador foi até o endereço.' : '';
        return match ($order->pix->state) {
            'waiting' => "Copie o código e pague no aplicativo do seu banco. Depois volte aqui e toque em Já paguei. O preparo começa quando {$store} confirmar que o dinheiro caiu.",
            'checking' => "Avisamos {$store}. O preparo começa assim que a loja confirmar que o dinheiro caiu.",
            'paid' => "{$store} recebeu o seu Pix de {$value}. Não há nada a pagar na entrega ou na retirada.",
            'lapsed' => 'Não pague mais o código deste pedido. Se você já tinha pago, avise a loja para ela conferir e devolver.',
            'check' => "Avisamos {$store}. Se o Pix de {$value} tiver caído, a loja devolve o valor.",
            'not_found' => "{$store} não encontrou este Pix. Se o dinheiro saiu da sua conta, ligue para a loja com o comprovante em mãos.",
            'review' => "A equipe Hunger está analisando a devolução de {$back} e vai dar uma resposta.{$fee}",
            'due' => "{$store} vai devolver {$back} por Pix, para a conta que pagou.{$fee}",
            'done' => "{$store} informou que devolveu {$back} em " . date('d/m \à\s H:i', strtotime((string)$order->pix->refund_at)) . ".{$fee}",
            'denied' => 'A devolução não foi aprovada. Motivo: ' . $order->pix->refund_note,
        };
    }

    public static function canClaim(object $order): bool
    {
        return $order->pix->state === 'waiting' || ($order->pix->state === 'lapsed' && strtotime((string)$order->created_at) > time() - 86400 * self::CLAIM_DAYS);
    }

    /** "Já paguei": segura o pedido e chama a loja para conferir. */
    public function claim(object $order): void
    {
        $this->locked($order, function (object $o): void {
            // Tocar de novo, ou depois que a loja confirmou, não muda nada.
            if (self::canClaim($o)) {
                $this->db->prepare('UPDATE order_payments SET claimed_at = NOW(), refund = :r WHERE order_id = :o')->execute(['r' => $o->status === Status::CANCELLED ? 'check' : null, 'o' => $o->id]);
            }
        });
    }

    /** O dinheiro caiu. Pedido novo segue confirmado; pedido já cancelado passa a dever a devolução. */
    public function confirm(object $order, ?int $userId, string $proof = 'Pix conferido pela loja'): void
    {
        $this->locked($order, function (object $o) use ($userId, $proof): void {
            if (!in_array($o->pix->state, ['waiting', 'checking', 'lapsed', 'check', 'not_found'], true)) {
                throw new OrderError('O Pix deste pedido já foi resolvido. Atualize a tela.');
            }
            $cancelled = $o->status === Status::CANCELLED;
            $this->db->prepare('UPDATE order_payments SET paid_at = NOW(), confirmed_by = :u, refund = :r WHERE order_id = :o')->execute(['u' => $userId, 'r' => $cancelled ? 'due' : null, 'o' => $o->id]);
            $this->settle((int)$o->id);
            $this->db->prepare("UPDATE orders SET payment_status = 'paid', received_method = :m WHERE id = :o")->execute(['m' => self::METHOD, 'o' => $o->id]);
            if (!$cancelled) {
                $o->payment_status = 'paid';
                Orders::transition($this->db, $o, Status::CONFIRMED, $userId, null, $proof);
            }
        });
    }

    /** Pedido cancelado em que o cliente disse que pagou, e a loja não achou o dinheiro. */
    public function missing(object $order, int $userId): void
    {
        $this->resolve($order, ['check'], 'not_found', $userId, null);
    }

    /** A loja devolveu o dinheiro pelo aplicativo do banco. */
    public function refunded(object $order, int $userId): void
    {
        $this->resolve($order, ['due'], 'done', $userId, null);
    }

    /** Falha do cliente ou risco para o entregador: uma pessoa da equipe Hunger decide se o dinheiro volta. */
    public function decide(object $order, bool $refund, string $note, int $userId): void
    {
        $note = mb_substr(trim($note), 0, 255);
        if ($note === '') {
            throw new OrderError('Escreva o motivo da decisão. O cliente vai ler quando não houver devolução.');
        }
        $this->resolve($order, ['review', 'denied'], $refund ? 'due' : 'denied', $userId, $note);
    }

    private function resolve(object $order, array $from, string $to, int $userId, ?string $note): void
    {
        $this->locked($order, function (object $o) use ($from, $to, $userId, $note): void {
            if (!in_array($o->pix->state, $from, true)) {
                throw new OrderError('O Pix deste pedido já foi resolvido. Atualize a tela.');
            }
            $this->db->prepare('UPDATE order_payments SET refund = :r, refund_by = :u, refund_at = NOW(), refund_note = COALESCE(:n, refund_note) WHERE order_id = :o')->execute(['r' => $to, 'u' => $userId, 'n' => $note, 'o' => $o->id]);
            $this->settle((int)$o->id);
        });
    }

    /** O pedido foi cancelado: dinheiro que entrou volta inteiro, e aviso do cliente ainda precisa ser conferido. */
    public function cancelled(int $orderId): void
    {
        $this->db->prepare("UPDATE order_payments SET refund = IF(paid_at IS NOT NULL, 'due', IF(claimed_at IS NOT NULL, 'check', NULL)) WHERE order_id = :o")->execute(['o' => $orderId]);
        $this->settle($orderId);
    }

    /** Entrega não concluída: a devolução acompanha a falha, também quando a equipe troca. Dinheiro já devolvido não muda. */
    public function followFault(int $orderId, ?string $fault): void
    {
        $byPerson = $fault === null || $fault === 'customer';
        $this->db->prepare('UPDATE order_payments SET refund = :r WHERE order_id = :o AND paid_at IS NOT NULL AND ' . ($byPerson ? "refund = 'due' AND refund_note IS NULL" : "refund IN ('review','denied')"))
            ->execute(['r' => $byPerson ? 'review' : 'due', 'o' => $orderId]);
        $this->settle($orderId);
    }

    /**
     * Quanto volta e quem paga o entregador. Falha do cliente: a taxa de entrega que ele pagou não volta, e a loja paga o entregador com ela.
     * Risco para o entregador, sem culpa definida: volta tudo e o Hunger paga. Sem devolução, a taxa sai do pedido, que está com a loja.
     */
    private function settle(int $orderId): void
    {
        $this->db->prepare("UPDATE order_payments p JOIN orders o ON o.id = p.order_id LEFT JOIN delivery_issues i ON i.order_id = p.order_id AND i.status = 'failed'
            SET p.refund_amount = p.amount - IF(i.fault = 'customer' AND o.free_delivery = 0, o.delivery_fee, 0) WHERE p.order_id = :o AND p.paid_at IS NOT NULL AND p.refund IN ('review','due','denied')")->execute(['o' => $orderId]);
        $this->db->prepare("UPDATE delivery_issues i JOIN order_payments p ON p.order_id = i.order_id SET i.paid_by = IF(i.fault IS NULL AND p.refund IN ('due','done'), 'hunger', 'store')
            WHERE i.order_id = :o AND i.status = 'failed' AND i.paid_by IS NOT NULL AND p.paid_at IS NOT NULL AND (i.fault IS NULL OR i.fault = 'customer')")->execute(['o' => $orderId]);
    }

    /** Cancela os pedidos que ninguém pagou no prazo. Roda quando alguém olha os pedidos, sem depender de tarefa agendada. */
    public function expire(): void
    {
        $late = $this->db->query("SELECT o.* FROM order_payments p JOIN orders o ON o.id = p.order_id WHERE o.status = 'new' AND p.paid_at IS NULL AND p.claimed_at IS NULL AND p.expires_at < NOW() LIMIT 50")->fetchAll();
        foreach ($late as $order) {
            try {
                $this->locked($order, function (object $o): void {
                    if ($o->pix->state === 'waiting') {
                        Orders::transition($this->db, $o, Status::CANCELLED, null, 'O Pix não foi pago em ' . self::MINUTES . ' minutos.');
                    }
                });
            } catch (OrderError) {
                // Outra pessoa mudou o pedido no mesmo instante: vale o que ela fez.
            }
        }
    }

    /** @param callable(object):void $work recebe o pedido travado, com o Pix */
    private function locked(object $order, callable $work): void
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT * FROM orders WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $order->id]);
            $current = $stmt->fetch();
            if (!$current || $this->attach([$current])[0]->pix === null) {
                throw new OrderError('Este pedido não tem Pix pelo aplicativo.');
            }
            $work($current);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
