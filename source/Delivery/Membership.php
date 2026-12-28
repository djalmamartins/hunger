<?php

declare(strict_types=1);

namespace Source\Delivery;

use PDO;
use Source\Support\Audit;
use Source\Support\ValidationError;

/**
 * Entregador na equipe de uma loja, pelo lado dele. Quem responde por ele é a loja: não depende da aprovação do Hunger.
 * Para pegar corrida de outras lojas, ele faz a inscrição normal (CourierSignup) e continua na equipe.
 */
final class Membership
{
    public function __construct(private PDO $db)
    {
    }

    /** Lojas em que ele está na equipe. @return list<object> */
    public function stores(int $courierId): array
    {
        $stmt = $this->db->prepare('SELECT s.id, s.uuid, s.name, s.logo, s.city FROM store_couriers m JOIN stores s ON s.id = m.store_id WHERE m.courier_id = :c ORDER BY s.name');
        $stmt->execute(['c' => $courierId]);
        return $stmt->fetchAll();
    }

    /** Entra na equipe com o código que a loja passou. O código vale uma vez. Devolve o nome da loja. */
    public function join(int $userId, string $code): string
    {
        $wrong = 'Código não encontrado ou vencido. Peça um novo para a loja.';
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT i.id, i.tenant_id, i.store_id, s.name, s.city FROM store_courier_invites i JOIN stores s ON s.id = i.store_id
                WHERE i.code_hash = :h AND i.used_at IS NULL AND i.expires_at > NOW() FOR UPDATE');
            $stmt->execute(['h' => self::hash($code)]);
            $invite = $stmt->fetch() ?: throw new ValidationError($wrong);
            $courier = (new CourierSignup($userId, $this->db))->courier();
            if ($courier !== null && $courier->status === 'blocked') {
                throw new ValidationError('Seu acesso está pausado. Fale com a equipe do Hunger.');
            }
            if ($courier === null) {
                $this->db->prepare("INSERT INTO couriers (user_id, city, status) VALUES (:u, :c, 'draft')")->execute(['u' => $userId, 'c' => $invite->city]);
            }
            $courierId = $courier !== null ? (int)$courier->id : (int)$this->db->lastInsertId();
            $this->db->prepare('INSERT IGNORE INTO store_couriers (tenant_id, store_id, courier_id) VALUES (:t, :s, :c)')->execute(['t' => $invite->tenant_id, 's' => $invite->store_id, 'c' => $courierId]);
            $this->db->prepare('UPDATE store_courier_invites SET used_at = NOW() WHERE id = :i')->execute(['i' => $invite->id]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        Audit::record('create', 'store_couriers', $courierId, null, ['loja' => $invite->name]);
        return $invite->name;
    }

    /** Sai da equipe, por vontade dele ou da loja. Com pedido da loja em mãos, só depois de terminar. */
    public function leave(int $storeId, int $courierId, bool $himself = false): void
    {
        $this->db->beginTransaction();
        try {
            // A mesma trava do aceite: não dá para sair e pegar um pedido ao mesmo tempo.
            $this->db->prepare('SELECT id FROM couriers WHERE id = :c FOR UPDATE')->execute(['c' => $courierId]);
            $busy = $this->db->prepare("SELECT 1 FROM orders WHERE store_id = :s AND courier_id = :c AND courier_pool = 'store' AND status IN ('ready','delivering') LIMIT 1");
            $busy->execute(['s' => $storeId, 'c' => $courierId]);
            if ($busy->fetchColumn()) {
                throw new ValidationError($himself ? 'Você ainda tem um pedido desta loja. Termine a entrega antes de sair.' : 'Há pedido desta loja com este entregador. Termine a entrega antes.');
            }
            $stmt = $this->db->prepare('DELETE FROM store_couriers WHERE store_id = :s AND courier_id = :c');
            $stmt->execute(['s' => $storeId, 'c' => $courierId]);
            if ($stmt->rowCount() !== 1) {
                throw new ValidationError('Este entregador não está na equipe da loja.');
            }
            if ($this->stores($courierId) === []) {
                // Sem equipe, a escolha deixa de existir; quem não é aprovado pelo Hunger também não tem mais o que receber.
                $this->db->prepare("UPDATE couriers SET other_stores = 1, is_online = IF(status = 'approved', is_online, 0) WHERE id = :c")->execute(['c' => $courierId]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        Audit::record('delete', 'store_couriers', $courierId, ['loja' => $storeId], null);
    }

    public static function hash(string $code): string
    {
        return hash('sha256', strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $code)));
    }
}
