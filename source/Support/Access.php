<?php

declare(strict_types=1);

namespace Source\Support;

use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Tenancy\TenantContext;

/**
 * Autorização server-side. Mesmo modelo do Access do Connect ERP (papéis, permissões cadastradas,
 * exceções allow/deny por usuário, permissão não cadastrada = negada, falha de banco = negada), com
 * duas diferenças (ADR 0002):
 * - o papel vale dentro de um vínculo (cliente + loja), não no usuário inteiro;
 * - não existe fallback por nível legado: sem vínculo que conceda, nega.
 *
 * Administrador da plataforma só passa em permissões saas.*; dados de loja exigem vínculo.
 */
final class Access
{
    private static array $cache = [];
    /** @var list<string> */
    private static array $denied = [];
    private static ?PDO $pdo = null;

    public static function usePdo(?PDO $pdo): void
    {
        self::$pdo = $pdo;
        self::$cache = [];
    }

    public static function can(string $permission, ?User $user = null, ?int $tenantId = null, ?int $storeId = null): bool
    {
        $user ??= \Source\Models\Auth::user();
        if ($user === null) {
            return false;
        }
        if (str_starts_with($permission, 'saas.')) {
            return $user->isPlatformAdmin;
        }
        $tenantId ??= TenantContext::tenantId();
        $storeId ??= TenantContext::storeId();
        if ($tenantId === null) {
            return false;
        }
        $key = "{$user->id}:{$tenantId}:" . ($storeId ?? 0) . ":{$permission}";
        if (!array_key_exists($key, self::$cache)) {
            $decision = self::decide($permission, $user->id, $tenantId, $storeId);
            if ($decision === null) {
                return false;
            }
            self::$cache[$key] = $decision;
        }
        if (self::$cache[$key] === false) {
            self::$denied[] = $permission;
        }
        return self::$cache[$key];
    }

    private static function decide(string $permission, int $userId, int $tenantId, ?int $storeId): ?bool
    {
        try {
            $pdo = self::$pdo ?? Connect::getInstance();
            $stmt = $pdo->prepare('SELECT id FROM access_permissions WHERE slug = :slug');
            $stmt->execute(['slug' => $permission]);
            $permissionId = (int)$stmt->fetchColumn();
            if ($permissionId <= 0) {
                AppLogger::log('warning', 'Permissão não cadastrada negada', ['event_type' => 'permission_unregistered', 'permission' => $permission, 'users_id' => $userId], 'authorization');
                return false;
            }

            $override = $pdo->prepare('SELECT effect FROM access_user_overrides WHERE user_id = :user AND tenant_id = :tenant AND permission_id = :permission');
            $override->execute(['user' => $userId, 'tenant' => $tenantId, 'permission' => $permissionId]);
            $effect = $override->fetchColumn();
            if ($effect === 'deny') {
                return false;
            }
            if ($effect === 'allow') {
                return true;
            }

            // Vínculo de loja vale só nela; vínculo de cliente (store_id NULL) vale em todas as lojas do cliente.
            $grant = $pdo->prepare("SELECT 1 FROM memberships m
                JOIN access_role_permissions rp ON rp.role_id = m.role_id AND rp.permission_id = :permission
                WHERE m.user_id = :user AND m.tenant_id = :tenant AND m.status = 'active'
                  AND (m.store_id IS NULL OR m.store_id = :store)
                  AND (m.starts_on IS NULL OR m.starts_on <= CURDATE())
                  AND (m.ends_on IS NULL OR m.ends_on >= CURDATE())
                LIMIT 1");
            $grant->execute(['permission' => $permissionId, 'user' => $userId, 'tenant' => $tenantId, 'store' => $storeId ?? 0]);
            return (bool)$grant->fetchColumn();
        } catch (\Throwable $exception) {
            AppLogger::exception($exception, 'authorization', ['event_type' => 'permission_check_failed', 'permission' => $permission, 'users_id' => $userId]);
            return null;
        }
    }

    public static function deniedMark(): int
    {
        return count(self::$denied);
    }

    /** @return list<string> */
    public static function deniedSince(int $mark): array
    {
        return array_values(array_unique(array_slice(self::$denied, $mark)));
    }

    public static function clear(): void
    {
        self::$cache = [];
        self::$denied = [];
    }
}
