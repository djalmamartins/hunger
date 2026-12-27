<?php

declare(strict_types=1);

namespace Source\Services;

use Source\Core\Connect;
use Source\Models\User;
use Source\Support\ClientIp;
use Source\Support\Audit;
use Source\Support\PasswordPolicy;
use Source\Support\Surface;
use Source\Support\ValidationError;

/**
 * Link de acesso: a própria pessoa cria a senha, sem a equipe conhecer. Serve para convite e para senha esquecida.
 * O banco guarda só o hash; o link vale 7 dias, uma vez, e um link novo cancela o anterior.
 */
final class AccessLinks
{
    public const DAYS = 7;

    public static function create(int $userId, string $surface): string
    {
        $db = Connect::getInstance();
        $db->prepare('UPDATE user_password_resets SET used_at = NOW() WHERE user_id = :u AND used_at IS NULL')->execute(['u' => $userId]);
        $token = bin2hex(random_bytes(32));
        $db->prepare('INSERT INTO user_password_resets (user_id, token_hash, expires_at, requested_ip) VALUES (:u, :h, NOW() + INTERVAL ' . self::DAYS . ' DAY, :ip)')
            ->execute(['u' => $userId, 'h' => hash('sha256', $token), 'ip' => ClientIp::resolve()]);
        Audit::record('access link', 'users', $userId);
        return Surface::url($surface, '/acesso/' . $token);
    }

    public static function user(string $token): ?User
    {
        if (preg_match('/^[0-9a-f]{64}$/', $token) !== 1) {
            return null;
        }
        $stmt = Connect::getInstance()->prepare("SELECT r.user_id FROM user_password_resets r JOIN users u ON u.id = r.user_id AND u.status = 'active'
            WHERE r.token_hash = :h AND r.used_at IS NULL AND r.expires_at > NOW()");
        $stmt->execute(['h' => hash('sha256', $token)]);
        $id = (int)$stmt->fetchColumn();
        return $id > 0 ? User::findById($id) : null;
    }

    public static function setPassword(string $token, string $password, string $again): User
    {
        $user = self::user($token) ?? throw new ValidationError('Este link venceu ou já foi usado. Peça um novo.');
        if ($password !== $again) {
            throw new ValidationError('As duas senhas estão diferentes.');
        }
        Accounts::checkPassword($password);
        $db = Connect::getInstance();
        // A marca de uso é condicional: dois envios ao mesmo tempo não usam o mesmo link.
        $stmt = $db->prepare('UPDATE user_password_resets SET used_at = NOW() WHERE token_hash = :h AND used_at IS NULL AND expires_at > NOW()');
        $stmt->execute(['h' => hash('sha256', $token)]);
        if ($stmt->rowCount() !== 1) {
            throw new ValidationError('Este link venceu ou já foi usado. Peça um novo.');
        }
        $db->prepare('UPDATE users SET password = :p WHERE id = :id')->execute(['p' => passwd($password), 'id' => $user->id]);
        (new SessionRevocation())->revokeAll($user->id);
        Audit::record('password set by link', 'users', $user->id);
        return $user;
    }
}
