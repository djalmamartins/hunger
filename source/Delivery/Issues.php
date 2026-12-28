<?php

declare(strict_types=1);

namespace Source\Delivery;

use PDO;
use Source\Orders\OrderError;
use Source\Orders\Orders;
use Source\Orders\PixPayments;
use Source\Orders\Status;

/**
 * Problema na hora da entrega: chegada, motivo, espera e entrega não concluída.
 * O entregador não é obrigado a subir e não perde o ganho por culpa do cliente. Quem define a culpa de forma final é a equipe Hunger.
 */
final class Issues
{
    public const WAIT_MINUTES = 10;
    public const CALLS = 2;
    /** Mais longe que isto do endereço, o entregador ainda não chegou. */
    public const AT_METERS = 300;
    /** Sem resposta da loja neste tempo, o pedido não precisa voltar. */
    public const DECIDE_MINUTES = 10;

    /** wait: conta a espera. calls: ligações antes de encerrar. message: o que o cliente lê. closed: o que ele lê se a entrega não se concluir. */
    public const REASONS = [
        'no_show' => ['label' => 'Cliente não aparece', 'hint' => 'Avisamos o cliente. Espere no local e ligue para ele.', 'message' => 'Seu pedido chegou. Pode vir buscar?',
            'wait' => true, 'calls' => self::CALLS, 'fault' => 'customer', 'closed' => 'O entregador esperou no endereço e não encontrou ninguém para receber.'],
        'go_up' => ['label' => 'Cliente quer que eu suba', 'hint' => 'Você não precisa subir. Pedimos ao cliente para vir até você.', 'message' => 'A entrega é na portaria ou no portão. Pode descer?',
            'wait' => true, 'calls' => self::CALLS, 'fault' => 'customer', 'closed' => 'O entregador esperou na portaria e ninguém foi buscar o pedido.'],
        'no_code' => ['label' => 'Cliente não quer falar o código', 'hint' => 'Não entregue sem o código. Mostramos o número ao cliente e explicamos para que ele serve.', 'message' => 'Fale o código ao entregador com o pedido na sua frente. Ele confirma que o pedido chegou até você.',
            'wait' => true, 'calls' => 0, 'fault' => 'customer', 'closed' => 'O pedido só é entregue com o código, e ele não foi informado.'],
        'took_order' => ['label' => 'Pegou o pedido e não falou o código', 'hint' => 'A equipe Hunger vai conferir e concluir a entrega. Você não precisa esperar no local.', 'message' => 'Você recebeu o pedido? Fale o código ao entregador para concluir a entrega.',
            'wait' => false, 'calls' => 0, 'fault' => 'customer', 'closed' => 'A equipe Hunger encerrou esta entrega.'],
        'no_payment' => ['label' => 'Não quer ou não consegue pagar', 'hint' => 'Não entregue sem receber. A loja foi avisada e pode falar com o cliente.', 'message' => 'O pagamento é feito na entrega. Se precisar de ajuda, fale com a loja.',
            'wait' => true, 'calls' => 0, 'fault' => 'customer', 'closed' => 'O pagamento na entrega não foi feito.'],
        'wrong_address' => ['label' => 'Endereço errado', 'hint' => 'Ligue para o cliente e confirme o endereço. A loja foi avisada.', 'message' => 'O entregador não encontrou o seu endereço. Atenda a ligação dele, por favor.',
            'wait' => true, 'calls' => self::CALLS, 'fault' => 'customer', 'closed' => 'O entregador não encontrou o endereço informado.'],
        'wrong_order' => ['label' => 'Pedido errado ou estragado', 'hint' => 'A loja foi avisada e vai decidir com o cliente.', 'message' => 'Avisamos a loja sobre o problema com o seu pedido.',
            'wait' => true, 'calls' => 0, 'fault' => 'store', 'closed' => 'Houve um problema com o pedido. Fale com a loja.'],
        'unsafe' => ['label' => 'Não me sinto seguro aqui', 'hint' => 'Saia do local agora. Em emergência, ligue 190. A equipe Hunger vai ligar para você.', 'message' => null,
            'wait' => false, 'calls' => 0, 'fault' => null, 'closed' => 'O entregador não conseguiu concluir a entrega.'],
        // Aberto só pela equipe Hunger, sem relato do entregador.
        'staff' => ['label' => 'Encerrada pela equipe Hunger', 'hint' => '', 'message' => null, 'wait' => false, 'calls' => 0, 'fault' => null, 'closed' => 'A equipe Hunger encerrou esta entrega.'],
    ];

    public const FAULTS = ['customer' => 'Do cliente', 'store' => 'Da loja', 'courier' => 'Do entregador'];

    public function __construct(private PDO $db)
    {
    }

    /** Motivos que cabem neste pedido. Quem aceitou uma entrega na porta não reclama de ter que subir. @return list<array{key:string,label:string,danger:bool}> */
    public static function reasons(object $order): array
    {
        $out = [];
        foreach ($order->status === Status::DELIVERING ? self::REASONS : [] as $key => $r) {
            if ($key !== 'staff' && !($key === 'go_up' && (int)$order->at_door) && !($key === 'no_payment' && Status::prepaid($order))) {
                $out[] = ['key' => $key, 'label' => $r['label'], 'danger' => $key === 'unsafe'];
            }
        }
        return $out;
    }

    /** Problema em aberto de cada pedido. @param list<object> $orders @return array<int,object> por id do pedido */
    public function open(array $orders): array
    {
        return $this->latest($orders, 'open');
    }

    /** Resultado da entrega que não se concluiu. @param list<object> $orders @return array<int,object> */
    public function failed(array $orders): array
    {
        return $this->latest($orders, 'failed');
    }

    /** @return array<int,object> */
    private function latest(array $orders, string $status): array
    {
        if ($orders === []) {
            return [];
        }
        $this->expireGoods();
        $in = implode(',', array_map(static fn(object $o): int => (int)$o->id, $orders));
        $out = [];
        foreach ($this->db->query("SELECT i.*, o.coming_at FROM delivery_issues i JOIN orders o ON o.id = i.order_id WHERE i.order_id IN ({$in}) AND i.status = '{$status}' ORDER BY i.id")->fetchAll() as $issue) {
            $out[(int)$issue->order_id] = $issue;
        }
        return $out;
    }

    /** Se o entregador já pode encerrar a entrega. */
    public static function canClose(object $issue): bool
    {
        $r = self::REASONS[$issue->reason];
        return $issue->status === 'open' && $r['wait'] && (int)$issue->calls >= $r['calls'] && strtotime((string)$issue->wait_until) <= time();
    }

    /** Se a loja já pode encerrar: na hora quando o problema é com ela ou com o pagamento; nos outros, depois da mesma espera. */
    public static function storeCanClose(object $issue): bool
    {
        return $issue->status === 'open' && (in_array($issue->reason, ['wrong_order', 'no_payment'], true) || (self::REASONS[$issue->reason]['wait'] && strtotime((string)$issue->wait_until) <= time()));
    }

    public function arrive(object $order): void
    {
        $this->locked($order, function (object $o): void {
            $this->here($o);
            $this->markArrival($o);
        });
    }

    public function report(object $order, string $reason, int $userId): void
    {
        $r = $reason === 'staff' ? null : self::REASONS[$reason] ?? null;
        if ($r === null) {
            throw new OrderError('Escolha o que aconteceu.');
        }
        if ($reason === 'go_up' && (int)$order->at_door) {
            throw new OrderError('Este cliente precisa receber na porta, e a corrida avisou antes do aceite. Se o prédio não deixar subir, fale com a equipe Hunger.');
        }
        if ($reason === 'no_payment' && Status::prepaid($order)) {
            throw new OrderError('Este pedido já está pago. Não cobre nada do cliente.');
        }
        $this->locked($order, function (object $o) use ($reason, $r, $userId): void {
            if ($this->open([$o]) !== []) {
                throw new OrderError('Já existe um problema aberto nesta entrega.');
            }
            // Endereço errado e risco valem em qualquer lugar.
            $far = in_array($reason, ['wrong_address', 'unsafe'], true) ? $this->distance($o) : $this->here($o);
            if ($reason !== 'unsafe') {
                $this->markArrival($o);
            }
            $this->insert($o, $reason, $far, $r['wait']);
            if ($reason === 'unsafe') {
                $this->fail($o, null, $userId);
            }
        });
    }

    private function insert(object $o, string $reason, ?int $distance, bool $wait): void
    {
        $until = $wait ? 'NOW() + INTERVAL ' . self::WAIT_MINUTES . ' MINUTE' : 'NULL';
        $this->db->prepare("INSERT INTO delivery_issues (tenant_id, store_id, order_id, courier_id, reason, distance_m, opened_at, wait_until) VALUES (:t, :s, :o, :c, :r, :d, NOW(), {$until})")
            ->execute(['t' => $o->tenant_id, 's' => $o->store_id, 'o' => $o->id, 'c' => $o->courier_id, 'r' => $reason, 'd' => $distance]);
    }

    /** O entregador ligou para o cliente. */
    public function call(object $order): void
    {
        $this->locked($order, fn(object $o) => $this->db->prepare("UPDATE delivery_issues SET calls = LEAST(calls + 1, 99) WHERE order_id = :o AND status = 'open'")->execute(['o' => $o->id]));
    }

    /** O cliente apareceu: volta para o código. */
    public function resolve(object $order, int $userId): void
    {
        $this->locked($order, function (object $o) use ($userId): void {
            $this->needIssue($o);
            $this->settle((int)$o->id, $userId);
        });
    }

    /** Fecha o que estiver aberto sem mudar o pedido. Também vale quando a entrega se conclui. */
    public function settle(int $orderId, ?int $userId): void
    {
        $this->db->prepare("UPDATE delivery_issues SET status = 'resolved', closed_at = NOW(), closed_by = :u WHERE order_id = :o AND status = 'open'")->execute(['o' => $orderId, 'u' => $userId]);
    }

    /** O entregador encerra depois da espera. */
    public function close(object $order, int $userId): void
    {
        $this->locked($order, function (object $o) use ($userId): void {
            $issue = $this->needIssue($o);
            if (!self::canClose($issue)) {
                throw new OrderError(self::REASONS[$issue->reason]['wait'] ? 'Ainda não dá para encerrar. Termine a espera e as ligações.' : 'A loja ou a equipe Hunger precisa resolver esta entrega.', 'cannot_close');
            }
            $this->fail($o, self::REASONS[$issue->reason]['fault'], $userId);
        });
    }

    public function closeByStore(object $order, int $userId): void
    {
        $this->locked($order, function (object $o) use ($userId): void {
            $issue = $this->needIssue($o);
            if (!self::storeCanClose($issue)) {
                throw new OrderError('Ainda não dá para encerrar esta entrega. Fale com a equipe Hunger se for urgente.', 'cannot_close');
            }
            $this->fail($o, self::REASONS[$issue->reason]['fault'], $userId);
        });
    }

    /** A equipe Hunger encerra quando precisar e diz de quem foi a falha. */
    public function closeByTeam(object $order, string $fault, string $note, int $userId): void
    {
        if (!isset(self::FAULTS[$fault]) || trim($note) === '') {
            throw new OrderError('Diga de quem foi a falha e o que aconteceu.');
        }
        $this->locked($order, function (object $o) use ($fault, $note, $userId): void {
            if ($this->open([$o]) === []) {
                $this->insert($o, 'staff', null, false);
            }
            $this->fail($o, $fault, $userId);
            $this->db->prepare("UPDATE delivery_issues SET reviewed_at = NOW(), reviewed_by = :u, review_note = :n WHERE order_id = :o AND status = 'failed'")->execute(['u' => $userId, 'n' => mb_substr(trim($note), 0, 255), 'o' => $o->id]);
        });
    }

    private function fail(object $o, ?string $fault, int $userId): void
    {
        $issue = $this->needIssue($o);
        Orders::transition($this->db, $o, Status::CANCELLED, $userId, self::REASONS[$issue->reason]['closed'], self::REASONS[$issue->reason]['label']);
        $this->db->prepare("UPDATE delivery_issues SET status = 'failed', closed_at = NOW(), closed_by = :u, goods = :g, customer_hold = :h WHERE id = :id")
            ->execute(['u' => $userId, 'g' => $issue->reason === 'took_order' ? null : 'pending', 'h' => (int)($fault === 'customer' && !Status::prepaid($o)), 'id' => $issue->id]);
        $this->applyFault((int)$issue->id, $o, $fault);
    }

    /** O dinheiro segue a culpa: só o erro do entregador tira o ganho dele, e aí o Hunger cobre a loja. Na equipe da loja, o acerto é entre eles. */
    private function applyFault(int $issueId, object $o, ?string $fault): void
    {
        $hunger = $o->courier_pool === 'hunger' && $o->courier_id !== null;
        $earns = $hunger && $fault !== 'courier';
        $this->db->prepare('UPDATE delivery_issues SET fault = :f, earning = :e, paid_by = :p, store_cover = :c WHERE id = :id')->execute(['id' => $issueId, 'f' => $fault,
            'e' => $earns ? $o->courier_fee : 0, 'p' => $earns ? ($fault === 'store' ? 'store' : 'hunger') : null,
            'c' => $hunger && $fault === 'courier' ? decimal(cents($o->subtotal) - cents($o->discount)) : 0]);
        (new PixPayments($this->db))->followFault((int)$o->id, $fault);
    }

    /** A equipe confere o caso: confirma ou troca a culpa e libera o cliente. */
    public function review(object $order, string $fault, bool $release, string $note, int $userId): void
    {
        $issue = $this->failed([$order])[(int)$order->id] ?? throw new OrderError('Esta entrega não foi encerrada com problema.');
        if (!isset(self::FAULTS[$fault])) {
            throw new OrderError('Diga de quem foi a falha.');
        }
        if (trim($note) === '') {
            throw new OrderError($fault === 'courier' ? 'Ouça o entregador e escreva o que ele contou.' : 'Escreva o que foi conversado.');
        }
        $own = !$this->db->inTransaction() && $this->db->beginTransaction();
        $this->applyFault((int)$issue->id, $order, $fault);
        $this->db->prepare('UPDATE delivery_issues SET customer_hold = IF(:keep, customer_hold, 0), reviewed_at = NOW(), reviewed_by = :u, review_note = :n WHERE id = :id')
            ->execute(['keep' => (int)($fault === 'customer' && !$release), 'u' => $userId, 'n' => mb_substr(trim($note), 0, 255), 'id' => $issue->id]);
        if ($own) {
            $this->db->commit();
        }
    }

    /** A loja decide se o pedido volta. A volta vale metade da taxa de entrega, paga por ela. */
    public function goods(object $order, bool $return): void
    {
        $this->expireGoods();
        $fee = $return && $order->courier_pool === 'hunger' ? decimal((int)round(cents($order->courier_fee) / 2)) : 0;
        $this->change("UPDATE delivery_issues SET goods = :g, return_fee = :f WHERE order_id = :o AND status = 'failed' AND goods = 'pending'", ['o' => $order->id, 'g' => $return ? 'return' : 'discard', 'f' => $fee], 'O prazo para decidir acabou, e o entregador já foi liberado.');
    }

    /** O pedido voltou para a loja: só aqui o entregador recebe pela volta. */
    public function received(object $order): void
    {
        $this->change("UPDATE delivery_issues SET goods = 'returned' WHERE order_id = :o AND status = 'failed' AND goods = 'return'", ['o' => $order->id], 'Este pedido não está voltando para a loja.');
    }

    public function dismiss(object $order): void
    {
        if (($this->failed([$order])[(int)$order->id]->goods ?? null) !== 'discard') {
            throw new OrderError('Esta entrega ainda precisa de uma resposta.');
        }
        $this->db->prepare("UPDATE delivery_issues SET dismissed_at = COALESCE(dismissed_at, NOW()) WHERE order_id = :o AND status = 'failed'")->execute(['o' => $order->id]);
    }

    /** O cliente avisa que está indo buscar. */
    public function coming(object $order): void
    {
        if ($order->status !== Status::DELIVERING || $order->arrived_at === null) {
            throw new OrderError('O entregador ainda não chegou.');
        }
        $this->db->prepare("UPDATE orders SET coming_at = COALESCE(coming_at, NOW()) WHERE id = :o AND status = 'delivering'")->execute(['o' => $order->id]);
    }

    /** O que o cliente vê depois da chegada. Nulo antes dela e fora da entrega. */
    public function arrival(object $order): ?object
    {
        if ($order->status !== Status::DELIVERING || $order->arrived_at === null) {
            return null;
        }
        $issue = $this->open([$order])[(int)$order->id] ?? null;
        return (object)['arrived_at' => $order->arrived_at, 'wait_until' => $issue?->wait_until, 'coming_at' => $order->coming_at,
            'message' => $issue ? self::REASONS[$issue->reason]['message'] : ((int)$order->at_door ? 'Seu pedido chegou. O entregador vai até a sua porta.' : 'Seu pedido chegou. Pode vir buscar na portaria ou no portão.')];
    }

    /** Telefone da equipe Hunger para o entregador, informado no CMS. */
    public static function supportPhone(PDO $db): ?string
    {
        return $db->query("SELECT value FROM site_settings WHERE name = 'courier_support_phone'")->fetchColumn() ?: null;
    }

    /** Pagamento na entrega suspenso até a equipe falar com o cliente. Vale para a conta e para o telefone do pedido. */
    public function held(?int $userId, string $phone): bool
    {
        $stmt = $this->db->prepare("SELECT 1 FROM delivery_issues i JOIN orders o ON o.id = i.order_id WHERE i.customer_hold = 1 AND (o.user_id = :u OR (:p1 <> '' AND o.customer_phone = :p2)) LIMIT 1");
        $stmt->execute(['u' => $userId, 'p1' => $phone, 'p2' => $phone]);
        return (bool)$stmt->fetchColumn();
    }

    private function expireGoods(): void
    {
        $this->db->exec("UPDATE delivery_issues SET goods = 'discard' WHERE status = 'failed' AND goods = 'pending' AND closed_at < NOW() - INTERVAL " . self::DECIDE_MINUTES . ' MINUTE');
    }

    private function change(string $sql, array $bind, string $error): void
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($bind);
        if ($stmt->rowCount() === 0) {
            throw new OrderError($error);
        }
    }

    private function needIssue(object $o): object
    {
        return $this->open([$o])[(int)$o->id] ?? throw new OrderError('Não há problema aberto nesta entrega.');
    }

    private function markArrival(object $o): void
    {
        $this->db->prepare('UPDATE orders SET arrived_at = COALESCE(arrived_at, NOW()) WHERE id = :o')->execute(['o' => $o->id]);
    }

    /** Distância até o endereço; recusa quem ainda está longe. Sem os dois pontos não há o que conferir. */
    private function here(object $o): ?int
    {
        $meters = $this->distance($o);
        if ($o->arrived_at === null && $meters !== null && $meters > self::AT_METERS) {
            throw new OrderError('Você ainda está longe do endereço. Chegue mais perto e tente de novo.', 'too_far');
        }
        return $meters;
    }

    private function distance(object $o): ?int
    {
        $to = Tracking::point($o->lat, $o->lng);
        $stmt = $this->db->prepare('SELECT lat, lng, accuracy FROM courier_positions WHERE courier_id = :c AND recorded_at >= NOW() - INTERVAL 180 SECOND');
        $stmt->execute(['c' => $o->courier_id]);
        $p = $stmt->fetch();
        // A margem do GPS conta a favor do entregador.
        return $to === null || !$p ? null : max(0, (int)round(Tracking::meters($to, ['lat' => (float)$p->lat, 'lng' => (float)$p->lng])) - (int)$p->accuracy);
    }

    /** @param callable(object):mixed $work recebe o pedido travado, ainda em entrega e com o mesmo entregador */
    private function locked(object $order, callable $work): void
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT * FROM orders WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $order->id]);
            $current = $stmt->fetch();
            if (!$current || $current->status !== Status::DELIVERING || $current->courier_id === null || $current->courier_id !== $order->courier_id) {
                throw new OrderError('Esta entrega não está mais em andamento.');
            }
            $work($current);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
