<?php

declare(strict_types=1);

namespace Source\Tenancy;

use PDO;
use Source\Core\Connect;
use Source\Models\User;

/**
 * Cliente (tenant) e loja da requisição, decididos no servidor a partir dos vínculos do usuário
 * (ADR 0002). Adaptação de CondominiumScope/CondominiumContext do Connect ERP: lá o escopo era o
 * condomínio; aqui são dois níveis, cliente e loja.
 *
 * Regras:
 * - O cliente vem da sessão só se o usuário tiver vínculo ativo com ele; senão, o primeiro vínculo.
 * - Vínculo com store_id NULL dá acesso a todas as lojas do cliente (mantenedora).
 * - A loja vem da sessão só se estiver entre as permitidas; senão, a primeira permitida.
 * - Nada que venha do navegador (corpo, query, cabeçalho) muda o escopo sem passar por switchTo().
 */
final class TenantContext
{
    private static ?int $tenantId = null;
    private static ?int $storeId = null;
    /** @var list<int> */
    private static array $storeIds = [];
    private static bool $allStores = false;
    private static ?PDO $pdo = null;

    public static function usePdo(?PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    private static function pdo(): PDO
    {
        return self::$pdo ?? Connect::getInstance();
    }

    /**
     * Vínculos ativos do usuário, com o cliente e a loja.
     * @return list<object{tenant_id:int, store_id:?int, role_slug:string, tenant_name:string}>
     */
    public static function membershipsFor(int $userId): array
    {
        $stmt = self::pdo()->prepare("SELECT m.tenant_id, m.store_id, r.slug AS role_slug, r.name AS role_name, t.trade_name AS tenant_name
            FROM memberships m
            JOIN access_roles r ON r.id = m.role_id
            JOIN tenants t ON t.id = m.tenant_id AND t.status IN ('trial', 'active')
            WHERE m.user_id = :user AND m.status = 'active'
              AND (m.starts_on IS NULL OR m.starts_on <= CURDATE())
              AND (m.ends_on IS NULL OR m.ends_on >= CURDATE())
            ORDER BY t.trade_name, m.store_id");
        $stmt->execute(['user' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /** Nome do papel do usuário na loja atual (vínculo da loja, senão o do cliente todo). */
    public static function roleName(User $user): string
    {
        $best = '';
        foreach (self::membershipsFor($user->id) as $membership) {
            if ((int)$membership->tenant_id !== self::$tenantId) {
                continue;
            }
            if ($membership->store_id !== null && (int)$membership->store_id === self::$storeId) {
                return (string)$membership->role_name;
            }
            $best = $best ?: (string)$membership->role_name;
        }
        return $best;
    }

    /** Resolve o escopo do usuário logado. Chamado no início de toda requisição autenticada. */
    public static function boot(User $user): void
    {
        self::reset();
        $memberships = self::membershipsFor($user->id);
        if ($memberships === []) {
            return;
        }
        $tenantIds = array_values(array_unique(array_map(static fn(object $m): int => (int)$m->tenant_id, $memberships)));
        $wanted = (int)($_SESSION['tenantId'] ?? 0);
        $tenantId = in_array($wanted, $tenantIds, true) ? $wanted : $tenantIds[0];

        $inTenant = array_filter($memberships, static fn(object $m): bool => (int)$m->tenant_id === $tenantId);
        $all = false;
        $storeIds = [];
        foreach ($inTenant as $membership) {
            if ($membership->store_id === null) {
                $all = true;
            } else {
                $storeIds[] = (int)$membership->store_id;
            }
        }
        if ($all) {
            $stmt = self::pdo()->prepare("SELECT id FROM stores WHERE tenant_id = :tenant AND status IN ('active', 'draft') ORDER BY name");
            $stmt->execute(['tenant' => $tenantId]);
            $storeIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        } else {
            // Loja inativa ou de outro cliente não entra, mesmo com vínculo antigo.
            $storeIds = self::activeStoresOf($tenantId, array_values(array_unique($storeIds)));
        }

        self::$tenantId = $tenantId;
        self::$allStores = $all;
        self::$storeIds = $storeIds;
        $wantedStore = (int)($_SESSION['storeId'] ?? 0);
        self::$storeId = in_array($wantedStore, $storeIds, true) ? $wantedStore : ($storeIds[0] ?? null);
        $_SESSION['tenantId'] = self::$tenantId;
        $_SESSION['storeId'] = self::$storeId;
    }

    /** @param list<int> $ids @return list<int> */
    private static function activeStoresOf(int $tenantId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = self::pdo()->prepare("SELECT id FROM stores WHERE tenant_id = ? AND status IN ('active', 'draft') AND id IN ({$marks}) ORDER BY name");
        $stmt->execute(array_merge([$tenantId], $ids));
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Troca de cliente/loja pedida pelo usuário (seletor no topo). Só aceita destinos permitidos. */
    public static function switchTo(User $user, ?string $tenantUuid, ?string $storeUuid): bool
    {
        if ($tenantUuid !== null && $tenantUuid !== '') {
            $stmt = self::pdo()->prepare('SELECT id FROM tenants WHERE uuid = :uuid');
            $stmt->execute(['uuid' => $tenantUuid]);
            $tenantId = (int)$stmt->fetchColumn();
            $allowed = array_map(static fn(object $m): int => (int)$m->tenant_id, self::membershipsFor($user->id));
            if ($tenantId <= 0 || !in_array($tenantId, $allowed, true)) {
                return false;
            }
            $_SESSION['tenantId'] = $tenantId;
            unset($_SESSION['storeId']);
            self::boot($user);
        }
        if ($storeUuid !== null && $storeUuid !== '') {
            $stmt = self::pdo()->prepare('SELECT id FROM stores WHERE uuid = :uuid AND tenant_id = :tenant');
            $stmt->execute(['uuid' => $storeUuid, 'tenant' => self::$tenantId ?? 0]);
            $storeId = (int)$stmt->fetchColumn();
            if ($storeId <= 0 || !in_array($storeId, self::$storeIds, true)) {
                return false;
            }
            self::$storeId = $storeId;
            $_SESSION['storeId'] = $storeId;
        }
        return true;
    }

    /**
     * Escopo da equipe Hunger no CMS: uma loja escolhida pelo endereço da página, sem vínculo com a empresa.
     * Vale só para esta requisição (nada vai para a sessão) e exige administrador da plataforma.
     */
    public static function bootForPlatform(User $user, string $storeUuid): bool
    {
        self::reset();
        if (!$user->isPlatformAdmin) {
            return false;
        }
        $stmt = self::pdo()->prepare('SELECT id, tenant_id FROM stores WHERE uuid = :uuid');
        $stmt->execute(['uuid' => $storeUuid]);
        $store = $stmt->fetch(PDO::FETCH_OBJ);
        if (!$store) {
            return false;
        }
        self::$tenantId = (int)$store->tenant_id;
        self::$storeId = (int)$store->id;
        self::$storeIds = [self::$storeId];
        return true;
    }

    public static function reset(): void
    {
        self::$tenantId = null;
        self::$storeId = null;
        self::$storeIds = [];
        self::$allStores = false;
    }

    public static function tenantId(): ?int
    {
        return self::$tenantId;
    }

    public static function storeId(): ?int
    {
        return self::$storeId;
    }

    /** @return list<int> */
    public static function storeIds(): array
    {
        return self::$storeIds;
    }

    public static function hasAllStores(): bool
    {
        return self::$allStores;
    }

    public static function isResolved(): bool
    {
        return self::$tenantId !== null;
    }

    /** Cliente obrigatório: sem escopo resolvido, nenhuma consulta de dado de cliente pode rodar. */
    public static function requireTenant(): int
    {
        if (self::$tenantId === null) {
            throw new TenantScopeMissing('Consulta de dado de cliente sem cliente resolvido.');
        }
        return self::$tenantId;
    }

    public static function requireStore(): int
    {
        self::requireTenant();
        if (self::$storeId === null) {
            throw new TenantScopeMissing('Consulta de dado de loja sem loja resolvida.');
        }
        return self::$storeId;
    }
}
