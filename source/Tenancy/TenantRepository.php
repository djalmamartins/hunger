<?php

declare(strict_types=1);

namespace Source\Tenancy;

use PDO;
use Source\Core\Connect;

/**
 * Base dos repositórios de dados de cliente. Toda consulta passa por scope(), que acrescenta
 * tenant_id e store_id da requisição (TenantContext). Não existe caminho para consultar sem escopo:
 * SQL que precise cruzar clientes fica fora daqui (SaaS), com revisão.
 */
abstract class TenantRepository
{
    public function __construct(protected ?PDO $pdo = null)
    {
    }

    protected function db(): PDO
    {
        return $this->pdo ?? Connect::getInstance();
    }

    /**
     * Fragmento WHERE do escopo da loja atual.
     * @return array{0: string, 1: array<string, int>}
     */
    protected function storeScope(string $alias = ''): array
    {
        $prefix = $alias !== '' ? $alias . '.' : '';
        return [
            "{$prefix}tenant_id = :scope_tenant AND {$prefix}store_id = :scope_store",
            ['scope_tenant' => TenantContext::requireTenant(), 'scope_store' => TenantContext::requireStore()],
        ];
    }

    /** @return array{0: string, 1: array<string, int>} */
    protected function tenantScope(string $alias = ''): array
    {
        $prefix = $alias !== '' ? $alias . '.' : '';
        return ["{$prefix}tenant_id = :scope_tenant", ['scope_tenant' => TenantContext::requireTenant()]];
    }

    /** Valores de escopo para INSERT: sempre os da requisição, nunca os do formulário. */
    protected function scopeValues(): array
    {
        return ['tenant_id' => TenantContext::requireTenant(), 'store_id' => TenantContext::requireStore()];
    }

    protected static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
