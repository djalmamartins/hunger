<?php

declare(strict_types=1);

namespace Source\Controllers\Cms;

use Source\Delivery\CourierSignup;
use Source\Support\Audit;
use Source\Support\Documents;
use Source\Support\ValidationError;

/** Entregadores: fila de inscrições, documentos, aprovação, recusa com motivo e bloqueio. Quem é só da equipe de uma loja não precisa de aprovação e fica como 'draft'. */
final class Couriers extends Desk
{
    public const STATUS = ['draft' => 'Inscrição incompleta', 'pending' => 'Em análise', 'approved' => 'Aprovado', 'rejected' => 'Recusado', 'blocked' => 'Bloqueado'];
    /** Lojas em que o entregador (c) está na equipe, ou nulo. */
    private const TEAMS = "(SELECT GROUP_CONCAT(s.name ORDER BY s.name SEPARATOR ', ') FROM store_couriers m JOIN stores s ON s.id = m.store_id WHERE m.courier_id = c.id) AS teams";

    public function index(array $data): void
    {
        if (!$this->open()) {
            return;
        }
        $q = self::query('q');
        $status = self::query('situacao', 20);
        $where = '1 = 1';
        $bind = [];
        if (isset(self::STATUS[$status])) {
            $where .= ' AND c.status = :st';
            $bind['st'] = $status;
        }
        if ($q !== '') {
            $where .= ' AND (u.name LIKE :q1 OR u.email LIKE :q2 OR c.city LIKE :q3)';
            $bind += ['q1' => self::like($q), 'q2' => self::like($q), 'q3' => self::like($q)];
        }
        $list = self::paged("SELECT c.*, u.name, u.email, u.phone, (SELECT COUNT(*) FROM orders o WHERE o.courier_id = c.id AND o.status = 'completed') AS deliveries,
                " . self::TEAMS . "
            FROM couriers c JOIN users u ON u.id = c.user_id WHERE {$where} ORDER BY c.status = 'pending' DESC, COALESCE(c.applied_at, c.created_at) DESC", $bind);
        $counts = self::db()->query('SELECT status, COUNT(*) FROM couriers GROUP BY status')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $this->render('couriers', ['title' => 'Entregadores', 'current' => 'entregadores', 'q' => $q, 'status' => $status, 'counts' => $counts, 'labels' => self::STATUS] + $list);
    }

    private function find(array $data): ?object
    {
        $c = self::row('SELECT c.*, u.name, u.email, u.phone, u.status AS account, r.name AS reviewer, ' . self::TEAMS . ' FROM couriers c JOIN users u ON u.id = c.user_id LEFT JOIN users r ON r.id = c.reviewed_by WHERE c.id = :id', ['id' => (int)($data['id'] ?? 0)]);
        if ($c !== null) {
            $c->documents = array_column(self::rows('SELECT kind, file, created_at FROM courier_documents WHERE courier_id = :c', ['c' => $c->id]), null, 'kind');
        }
        return $c;
    }

    /** O que impede ou pede atenção na aprovação. @return list<string> */
    public static function pending(object $c): array
    {
        $motor = $c->vehicle !== 'bicicleta';
        $birth = $c->birth_date ? new \DateTimeImmutable($c->birth_date) : null;
        $checks = [
            'Conta ativa' => $c->account === 'active',
            'CPF válido' => Documents::cpf((string)$c->document) !== null,
            'Telefone' => (string)$c->phone !== '',
            'Cidade' => (string)$c->city !== '',
            'Ter 18 anos ou mais' => $birth !== null && $birth <= new \DateTimeImmutable('-18 years'),
            'Foto do rosto' => isset($c->documents['selfie']),
        ] + ($motor ? [
            'Número da CNH' => (string)$c->license_number !== '',
            'CNH dentro da validade' => $c->license_expires_on !== null && $c->license_expires_on >= date('Y-m-d'),
            'Foto da CNH' => isset($c->documents['license']),
            'Placa do veículo' => (string)$c->plate !== '',
            'Foto do veículo' => isset($c->documents['vehicle']),
        ] : []);
        return array_keys(array_filter($checks, static fn(bool $ok): bool => !$ok));
    }

    public function show(array $data): void
    {
        if (!$this->open()) {
            return;
        }
        $c = $this->find($data);
        if ($c === null) {
            $this->say('warning', 'Entregador não encontrado.');
            redirect('/entregadores');
            return;
        }
        $this->render('courier', ['title' => $c->name, 'current' => 'entregadores', 'c' => $c, 'missing' => self::pending($c), 'labels' => self::STATUS, 'kinds' => CourierSignup::DOCUMENTS,
            'n' => self::row("SELECT COUNT(*) AS n, COALESCE(SUM(IF(courier_pool = 'hunger', courier_fee, 0)), 0) AS v FROM orders WHERE courier_id = :c AND status = 'completed'", ['c' => $c->id])]);
    }

    public function review(array $data): void
    {
        $to = (string)($data['status'] ?? '');
        $this->act($data, '/entregadores/' . (int)($data['id'] ?? 0), function () use ($data, $to): void {
            $c = $this->find($data) ?? throw new ValidationError('Entregador não encontrado.');
            $note = mb_substr(trim((string)($data['note'] ?? '')), 0, 255);
            $from = ['approved' => ['pending', 'rejected', 'blocked'], 'rejected' => ['pending'], 'blocked' => ['approved', 'draft'], 'draft' => ['blocked']][$to] ?? throw new ValidationError('Ação desconhecida.');
            if (!in_array($c->status, $from, true)) {
                throw new ValidationError('A situação deste entregador mudou. Confira a tela e tente de novo.');
            }
            if (($to === 'draft' || $c->status === 'draft') && $c->teams === null) {
                throw new ValidationError('Este entregador não está na equipe de nenhuma loja.');
            }
            if ($to === 'approved' && ($missing = self::pending($c)) !== []) {
                throw new ValidationError('Não dá para aprovar ainda. Falta: ' . mb_strtolower(implode('; ', $missing)) . '.');
            }
            if (!in_array($to, ['approved', 'draft'], true) && $note === '') {
                throw new ValidationError('Escreva o motivo. O entregador vai ler no aplicativo.');
            }
            if ($to === 'blocked' && self::row("SELECT 1 AS x FROM orders WHERE courier_id = :c AND status IN ('ready','delivering') LIMIT 1", ['c' => $c->id]) !== null) {
                throw new ValidationError('Este entregador está com uma entrega em andamento. Espere terminar para bloquear.');
            }
            if (self::run('UPDATE couriers SET status = :s, is_online = 0, review_note = :n, reviewed_at = NOW(), reviewed_by = :u WHERE id = :id AND status = :f',
                ['s' => $to, 'n' => $note ?: null, 'u' => $this->user->id, 'id' => $c->id, 'f' => $c->status]) !== 1) {
                throw new ValidationError('A situação deste entregador mudou. Confira a tela e tente de novo.');
            }
            Audit::record('update', 'couriers', (int)$c->id, ['status' => $c->status], ['status' => $to, 'motivo' => $note]);
        }, ['approved' => 'Entregador aprovado. Ele já pode ficar disponível.', 'rejected' => 'Inscrição devolvida com o motivo. Ele pode corrigir e enviar de novo.', 'blocked' => 'Entregador bloqueado.', 'draft' => 'Entregador liberado só para a equipe da loja.'][$to] ?? '');
    }

    /** Documento do entregador: fica fora da pasta pública e só a equipe Hunger abre. Cada abertura entra no histórico. */
    public function document(array $data): void
    {
        if (!$this->open()) {
            return;
        }
        $c = $this->find($data);
        $file = (string)($c?->documents[(string)($data['kind'] ?? '')]->file ?? '');
        $path = CourierSignup::path($file);
        if (preg_match('/^[0-9a-f]{32}\.jpg$/', $file) !== 1 || !is_file($path)) {
            http_response_code(404);
            return;
        }
        Audit::record('view', 'courier_documents', (int)$c->id, null, ['kind' => (string)$data['kind']]);
        header('Content-Type: image/jpeg');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
    }
}
