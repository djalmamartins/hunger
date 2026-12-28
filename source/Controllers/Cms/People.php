<?php

declare(strict_types=1);

namespace Source\Controllers\Cms;

use Source\Delivery\CustomerRatings;
use Source\Models\User;
use Source\Services\AccessLinks;
use Source\Services\Accounts;
use Source\Services\SessionRevocation;
use Source\Support\Audit;
use Source\Support\Surface;
use Source\Support\ValidationError;

/** Contas de clientes (bloqueio e senha esquecida) e a equipe que usa o CMS. */
final class People extends Desk
{
    public function index(array $data): void
    {
        if (!$this->open()) {
            return;
        }
        $q = self::query('q');
        $this->render('people', ['title' => 'Clientes', 'current' => 'clientes', 'q' => $q, 'talks' => (new CustomerRatings(self::db()))->toTalk()] + self::paged("SELECT u.*, (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id AND o.status <> 'cancelled') AS orders,
            (SELECT COALESCE(SUM(o.total), 0) FROM orders o WHERE o.user_id = u.id AND o.status = 'completed') AS spent, (SELECT ROUND(AVG(r.rating), 1) FROM customer_ratings r WHERE r.user_id = u.id) AS stars FROM users u
            WHERE u.is_platform_admin = 0 AND u.status <> 'closed' AND NOT EXISTS (SELECT 1 FROM couriers c WHERE c.user_id = u.id) AND NOT EXISTS (SELECT 1 FROM memberships m WHERE m.user_id = u.id AND m.status = 'active')"
            . ($q !== '' ? ' AND (u.name LIKE :q1 OR u.email LIKE :q2)' : '') . ' ORDER BY u.id DESC', $q !== '' ? ['q1' => self::like($q), 'q2' => self::like($q)] : []));
    }

    public function act(array $data, string $back = '', ?callable $do = null, string $ok = ''): void
    {
        if ($do !== null) {
            parent::act($data, $back, $do, $ok);
            return;
        }
        parent::act($data, '/clientes', function () use ($data): void {
            $u = User::findById((int)($data['user'] ?? 0));
            // 'closed' é conta que a própria pessoa excluiu: não volta.
            if ($u === null || $u->isPlatformAdmin || $u->status === 'closed') {
                throw new ValidationError('Pessoa não encontrada.');
            }
            if (($data['do'] ?? '') === 'talked') {
                (new CustomerRatings(self::db()))->talked($u->id, (string)($data['note'] ?? ''), $this->user->id);
                Audit::record('create', 'customer_talks', $u->id, null, ['nota' => (string)$data['note']]);
                return;
            }
            if (($data['do'] ?? '') === 'link') {
                if ($u->status !== User::STATUS_ACTIVE) {
                    throw new ValidationError('Libere a conta antes de gerar o link.');
                }
                $this->showAccess(['name' => $u->name, 'phone' => (string)self::row('SELECT phone FROM users WHERE id = :id', ['id' => $u->id])->phone ?: null, 'url' => AccessLinks::create($u->id, Surface::SITE)]);
                return;
            }
            $to = $u->status === User::STATUS_ACTIVE ? 'blocked' : User::STATUS_ACTIVE;
            self::run('UPDATE users SET status = :s WHERE id = :id', ['s' => $to, 'id' => $u->id]);
            (new SessionRevocation())->revokeAll($u->id);
            Audit::record('update', 'users', $u->id, ['status' => $u->status], ['status' => $to]);
        }, ($data['do'] ?? '') === 'link' ? 'Link criado.' : 'Conta atualizada.');
    }

    public function team(array $data): void
    {
        if ($this->open()) {
            $this->render('team', ['title' => 'Equipe', 'current' => 'equipe', 'team' => self::rows('SELECT * FROM users WHERE is_platform_admin = 1 ORDER BY name')]);
        }
    }

    public function saveTeam(array $data): void
    {
        parent::act($data, '/equipe', function () use ($data): void {
            if (isset($data['remove'])) {
                $id = (int)$data['remove'];
                if ($id === $this->user->id) {
                    throw new ValidationError('Você não pode retirar o próprio acesso.');
                }
                if (self::run('UPDATE users SET is_platform_admin = 0 WHERE id = :id AND is_platform_admin = 1', ['id' => $id]) !== 1) {
                    throw new ValidationError('Pessoa não encontrada.');
                }
                (new SessionRevocation())->revokeAll($id);
                Audit::record('update', 'users', $id, ['is_platform_admin' => 1], ['is_platform_admin' => 0]);
                return;
            }
            // Conta que já existe não vira equipe por aqui: evita dar a chave de tudo por um e-mail digitado errado.
            $u = Accounts::invite((string)($data['name'] ?? ''), (string)($data['email'] ?? ''), (string)($data['phone'] ?? ''));
            self::run('UPDATE users SET is_platform_admin = 1 WHERE id = :id', ['id' => $u->id]);
            Audit::record('create', 'users', $u->id, null, ['is_platform_admin' => 1]);
            $this->showAccess(['name' => $u->name, 'phone' => digits($data['phone'] ?? '') ?: null, 'url' => AccessLinks::create($u->id, Surface::CMS)]);
        }, 'Equipe atualizada.');
    }
}
