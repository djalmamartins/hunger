<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;
use Source\Core\Connect;
use Source\Support\Audit;

/**
 * Módulos contratáveis por empresa. O que vale = módulos do plano + exceções em tenant_modules (1 inclui, 0 tira).
 * A lista completa, com a origem de cada um, está em docs/MODULOS.md.
 */
final class Modules
{
    /** chave => [nome, fase do roadmap] */
    public const CATALOG = [
        'pedidos' => ['Pedidos em tempo real', 1], 'cardapio' => ['Cardápio digital', 1], 'entrega' => ['Entrega e entregadores', 1],
        'balcao' => ['Pedidos de balcão', 1], 'cupons' => ['Cupons', 1], 'promocoes' => ['Promoções', 1], 'avaliacoes' => ['Avaliações', 1],
        'clientes' => ['Clientes', 1], 'relatorios' => ['Relatórios', 1], 'financeiro' => ['Financeiro de vendas', 1],
    ];

    /** @var array<int, list<string>> */
    private static array $cache = [];

    public function __construct(private ?PDO $pdo = null)
    {
    }

    private function db(): PDO
    {
        return $this->pdo ?? Connect::getInstance();
    }

    public static function clear(): void
    {
        self::$cache = [];
    }

    /** @return list<string> módulos do plano do cliente */
    public function planModules(int $tenantId): array
    {
        $stmt = $this->db()->prepare('SELECT p.modules_json FROM tenants t LEFT JOIN plans p ON p.id = t.plan_id WHERE t.id = :t');
        $stmt->execute(['t' => $tenantId]);
        $list = json_decode((string)$stmt->fetchColumn(), true);
        return array_values(array_intersect(is_array($list) ? $list : [], array_keys(self::CATALOG)));
    }

    /** @return array<string,bool> exceções do cliente ao plano */
    public function overrides(int $tenantId): array
    {
        $stmt = $this->db()->prepare('SELECT module, enabled FROM tenant_modules WHERE tenant_id = :t');
        $stmt->execute(['t' => $tenantId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[(string)$row['module']] = (int)$row['enabled'] === 1;
        }
        return $out;
    }

    /** @return list<string> módulos ativos do cliente, na ordem do catálogo */
    public function forTenant(int $tenantId): array
    {
        if (isset(self::$cache[$tenantId])) {
            return self::$cache[$tenantId];
        }
        $on = array_fill_keys($this->planModules($tenantId), true);
        foreach ($this->overrides($tenantId) as $module => $enabled) {
            $on[$module] = $enabled;
        }
        return self::$cache[$tenantId] = array_values(array_filter(array_keys(self::CATALOG), static fn(string $k): bool => !empty($on[$k])));
    }

    public function enabled(string $module, int $tenantId): bool
    {
        return in_array($module, $this->forTenant($tenantId), true);
    }

    /** Salva a escolha do painel SaaS guardando só o que difere do plano. @param list<string> $wanted */
    public function save(int $tenantId, array $wanted): void
    {
        $before = $this->forTenant($tenantId);
        $wanted = array_values(array_intersect(array_keys(self::CATALOG), $wanted));
        $plan = $this->planModules($tenantId);
        $pdo = $this->db();
        $pdo->prepare('DELETE FROM tenant_modules WHERE tenant_id = :t')->execute(['t' => $tenantId]);
        $insert = $pdo->prepare('INSERT INTO tenant_modules (tenant_id, module, enabled) VALUES (:t, :m, :e)');
        foreach (array_keys(self::CATALOG) as $module) {
            $want = in_array($module, $wanted, true);
            if ($want !== in_array($module, $plan, true)) {
                $insert->execute(['t' => $tenantId, 'm' => $module, 'e' => $want ? 1 : 0]);
            }
        }
        unset(self::$cache[$tenantId]);
        Audit::record('update', 'tenant_modules', $tenantId, ['modules' => $before], ['modules' => $this->forTenant($tenantId)]);
    }
}
