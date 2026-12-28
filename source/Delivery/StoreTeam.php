<?php

declare(strict_types=1);

namespace Source\Delivery;

use Source\Support\Audit;
use Source\Support\ValidationError;
use Source\Tenancy\TenantRepository;

/** Equipe de entrega da loja em uso no painel: convites, entregadores e a escolha de quem entrega. Uso gratuito em qualquer plano. */
final class StoreTeam extends TenantRepository
{
    public const INVITE_DAYS = 7;
    /** Sem letras e números que se confundem ao falar ou digitar. */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** @return list<object> id (do entregador), name, phone, vehicle, is_online, active (pedidos da loja com ele agora), deliveries (da loja, concluídas), since */
    public function members(): array
    {
        [$scope, $bind] = $this->storeScope('m');
        $count = "(SELECT COUNT(*) FROM orders o WHERE o.store_id = m.store_id AND o.courier_id = c.id AND o.courier_pool = 'store' AND o.status %s)";
        $stmt = $this->db()->prepare('SELECT c.id, u.name, u.phone, c.vehicle, c.is_online, m.created_at AS since, ' . sprintf($count, "IN ('ready','delivering')") . ' AS active, ' . sprintf($count, "= 'completed'") . " AS deliveries
            FROM store_couriers m JOIN couriers c ON c.id = m.courier_id JOIN users u ON u.id = c.user_id WHERE {$scope} ORDER BY u.name");
        $stmt->execute($bind);
        return $stmt->fetchAll();
    }

    /** Convites que ainda valem. O código não volta a aparecer: o banco guarda só o hash. @return list<object> id, name, expires_at */
    public function invites(): array
    {
        [$scope, $bind] = $this->storeScope();
        $stmt = $this->db()->prepare("SELECT id, name, expires_at FROM store_courier_invites WHERE {$scope} AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC");
        $stmt->execute($bind);
        return $stmt->fetchAll();
    }

    /** Código de 8 caracteres (ABCD-EFGH) para uma pessoa entrar pelo aplicativo do entregador. Mostre só agora. */
    public function invite(string $name, int $userId): string
    {
        $name = mb_substr(trim($name), 0, 80);
        if ($name === '') {
            throw new ValidationError('Escreva o nome do entregador.');
        }
        if (count($this->invites()) >= 20) {
            throw new ValidationError('Há convites demais em aberto. Cancele os que não vai usar.');
        }
        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        $this->db()->prepare('INSERT INTO store_courier_invites (tenant_id, store_id, name, code_hash, expires_at, created_by) VALUES (:tenant_id, :store_id, :n, :h, NOW() + INTERVAL ' . self::INVITE_DAYS . ' DAY, :u)')
            ->execute($this->scopeValues() + ['n' => $name, 'h' => Membership::hash($code), 'u' => $userId]);
        Audit::record('create', 'store_courier_invites', (int)$this->db()->lastInsertId(), null, ['nome' => $name]);
        return substr($code, 0, 4) . '-' . substr($code, 4);
    }

    public function cancelInvite(int $id): void
    {
        [$scope, $bind] = $this->storeScope();
        $this->db()->prepare("DELETE FROM store_courier_invites WHERE {$scope} AND id = :id AND used_at IS NULL")->execute($bind + ['id' => $id]);
    }

    public function remove(int $courierId): void
    {
        (new Membership($this->db()))->leave($this->scopeValues()['store_id'], $courierId);
    }

    public function ownDelivery(): bool
    {
        [, $bind] = $this->storeScope();
        $stmt = $this->db()->prepare('SELECT own_delivery FROM stores WHERE tenant_id = :scope_tenant AND id = :scope_store');
        $stmt->execute($bind);
        return (bool)$stmt->fetchColumn();
    }

    /** Ligado, todo pedido de entrega que fica pronto já chama a equipe. A loja ainda pode chamar o Hunger em cada pedido. */
    public function setOwnDelivery(bool $on): void
    {
        [, $bind] = $this->storeScope();
        $before = $this->ownDelivery();
        $this->db()->prepare('UPDATE stores SET own_delivery = :o WHERE tenant_id = :scope_tenant AND id = :scope_store')->execute($bind + ['o' => (int)$on]);
        if ($before !== $on) {
            Audit::record('update', 'stores', $bind['scope_store'], ['entrega_propria' => $before], ['entrega_propria' => $on]);
        }
    }
}
