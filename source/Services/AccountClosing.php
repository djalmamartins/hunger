<?php

declare(strict_types=1);

namespace Source\Services;

use PDO;
use Source\Core\Connect;
use Source\Delivery\CourierSignup;
use Source\Models\User;
use Source\Support\Audit;
use Source\Support\ValidationError;

/**
 * Exclusão da conta pedida pela própria pessoa (LGPD e exigência da App Store e do Google Play).
 * Apaga dados pessoais, endereços, favoritos, documentos e tokens. O pedido fica, sem telefone nem endereço, porque também é registro de venda da loja.
 */
final class AccountClosing
{
    public static function close(User $user, string $password, ?PDO $pdo = null): void
    {
        $db = $pdo ?? Connect::getInstance();
        if (!$user->passwordMatches($password)) {
            throw new ValidationError('Senha incorreta.');
        }
        $has = static function (string $sql) use ($db, $user): bool {
            $stmt = $db->prepare($sql);
            $stmt->execute(array_fill(0, substr_count($sql, '?'), $user->id));
            return (int)$stmt->fetchColumn() > 0;
        };
        if ($user->isPlatformAdmin || $has('SELECT COUNT(*) FROM memberships WHERE user_id = ?')) {
            throw new ValidationError('Esta conta faz parte da equipe de uma loja ou do Hunger. Peça ao administrador para retirar o seu acesso antes.');
        }
        if ($has("SELECT COUNT(*) FROM orders WHERE status IN ('new','confirmed','preparing','ready','delivering') AND (user_id = ? OR courier_id IN (SELECT id FROM couriers WHERE user_id = ?))")) {
            throw new ValidationError('Você tem pedido ou entrega em andamento. Tente de novo quando terminar.');
        }
        $files = CourierSignup::files($user->id, $db);
        $run = static fn(string $sql) => $db->prepare($sql)->execute(array_fill(0, substr_count($sql, '?'), $user->id));
        $db->beginTransaction();
        try {
            $run('DELETE FROM customer_addresses WHERE user_id = ?');
            $run('DELETE FROM favorites WHERE user_id = ?');
            $run('DELETE FROM api_tokens WHERE user_id = ?');
            $run('DELETE FROM user_two_factor WHERE user_id = ?');
            $run('DELETE FROM user_recovery_codes WHERE user_id = ?');
            $run('DELETE FROM courier_documents WHERE courier_id IN (SELECT id FROM couriers WHERE user_id = ?)');
            $run('DELETE FROM store_couriers WHERE courier_id IN (SELECT id FROM couriers WHERE user_id = ?)');
            $run('DELETE FROM courier_positions WHERE courier_id IN (SELECT id FROM couriers WHERE user_id = ?)');
            $run('DELETE FROM customer_ratings WHERE user_id = ?');
            $run('DELETE FROM customer_talks WHERE user_id = ?');
            $run("UPDATE couriers SET status = 'blocked', is_online = 0, city = NULL, document = NULL, birth_date = NULL, plate = NULL, license_number = NULL, license_expires_on = NULL, pix_key = NULL, review_note = 'Conta excluída pelo entregador' WHERE user_id = ?");
            $run("UPDATE orders SET customer_name = 'Conta excluída', customer_phone = NULL, street = NULL, address_number = NULL, complement = NULL, zipcode = NULL, lat = NULL, lng = NULL, notes = NULL WHERE user_id = ?");
            $run("UPDATE users SET name = 'Conta excluída', email = CONCAT('excluida-', uuid, '@hunger.invalid'), phone = NULL, password = '', status = 'closed' WHERE id = ?");
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        foreach ($files as $file) {
            @unlink(CourierSignup::path($file));
        }
        (new SessionRevocation($db))->revokeAll($user->id);
        Audit::record('delete', 'users', $user->id);
    }
}
