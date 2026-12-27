<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;
use Source\Core\Connect;
use Source\Support\Audit;
use Source\Support\ValidationError;

/**
 * Módulos contratáveis por empresa. O que vale = módulos do plano + exceções em tenant_modules (1 inclui, 0 tira).
 * Só entra em CATALOG o que já funciona; o que está planejado fica em PLANNED e não pode ser ligado.
 */
final class Modules
{
    /** chave => [nome, o que faz, o que acontece quando está desligado] */
    public const CATALOG = [
        'pedidos' => ['Pedidos em tempo real', 'Quadro com as etapas, histórico, impressão e recusa com motivo.', ''],
        'cardapio' => ['Cardápio digital', 'Categorias, produtos, fotos, adicionais e pausa de itens.', ''],
        'entrega' => ['Entrega e entregadores', 'Bairros, taxas, frete grátis e chamada de entregador.', 'A loja só aceita retirada e balcão. Entregas já pedidas terminam normalmente.'],
        'balcao' => ['Pedidos de balcão', 'Registrar no painel o pedido feito na loja.', 'O botão de novo pedido some do painel.'],
        'cupons' => ['Cupons', 'Desconto por valor, porcentagem ou frete.', 'Os cupons ficam guardados, mas param de valer no pedido.'],
        'promocoes' => ['Promoções', 'Preço promocional e destaque na página de promoções.', 'Os produtos voltam ao preço normal. O preço promocional fica guardado.'],
        'avaliacoes' => ['Avaliações', 'Ler e responder as avaliações dos clientes.', 'O cliente continua avaliando, mas a loja não vê a lista nem responde.'],
        'clientes' => ['Clientes', 'Quem comprou, quantas vezes e quanto gastou.', 'A lista de clientes some do painel.'],
        'relatorios' => ['Relatórios', 'Vendas por dia, produto, pagamento e tipo de pedido.', 'A tela de relatórios some do painel.'],
        'financeiro' => ['Financeiro de vendas', 'Vendas, taxas e descontos por período.', 'A tela financeira some. O resumo do dia continua no Início.'],
    ];

    /** Sem estes a loja receberia pedidos que ninguém vê: nunca desligam. */
    public const ESSENTIAL = ['pedidos', 'cardapio'];

    /** Ainda não existe no sistema: [nome, o que vai fazer, do que depende]. Ao ficar pronto, passa para CATALOG. */
    public const PLANNED = [
        ['Pagamento pelo site', 'Pix e cartão no pedido, estorno e repasse para a loja.', 'Contrato com o provedor de pagamento'],
        ['Cobrança das lojas', 'Cobrar comissão e mensalidade automaticamente.', 'Provedor de pagamento e modelo de cobrança'],
        ['Avisos no celular', 'Pedido novo, pedido a caminho e corrida nova.', 'Desenvolvimento'],
        ['Mapa', 'Busca por distância, área desenhada e posição do entregador.', 'Provedor de mapa'],
        ['Nota fiscal', 'NFC-e da venda e NFS-e da comissão.', 'Provedor fiscal e certificado de cada loja'],
        ['WhatsApp', 'Pedido e avisos pelo WhatsApp.', 'Integração com o Talk'],
        ['Financeiro completo', 'Contas a pagar e receber, caixa e conciliação.', 'Desenvolvimento'],
        ['Fidelidade', 'Pontos, crédito e indicação.', 'Regra do programa'],
        ['Estoque', 'Ficha técnica, baixa por pedido e lista de compras.', 'Desenvolvimento'],
        ['Mesas e comandas', 'QR Code na mesa e conta dividida.', 'Desenvolvimento'],
        ['Tela da cozinha', 'Monitor de preparo por estação.', 'Desenvolvimento'],
        ['Pedido agendado', 'O cliente escolhe dia e horário.', 'Desenvolvimento'],
        ['Atendimento', 'Chamados de cliente, loja e entregador.', 'Desenvolvimento'],
        ['Marketing', 'Campanhas e banners.', 'Desenvolvimento'],
        ['Assistente de IA', 'Descrição de produto, resposta de avaliação e resumo do dia.', 'Desenvolvimento'],
        ['Integrações', 'API aberta para outros sistemas.', 'Desenvolvimento'],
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

    /**
     * A mesma regra de forTenant() como expressão SQL (1 ou 0), para listas públicas não consultarem loja por loja.
     * Só recebe nomes escritos no código, nunca dados de fora.
     */
    public static function sql(string $module, string $tenantColumn): string
    {
        return "COALESCE((SELECT tm.enabled FROM tenant_modules tm WHERE tm.tenant_id = {$tenantColumn} AND tm.module = '{$module}'),
            (SELECT JSON_CONTAINS(mp.modules_json, '\"{$module}\"') FROM tenants mt JOIN plans mp ON mp.id = mt.plan_id WHERE mt.id = {$tenantColumn}), 0)";
    }

    /** Lista gravada no plano, só com o que existe e sempre com os essenciais. @return list<string> */
    public static function fromJson(?string $json): array
    {
        $list = json_decode((string)$json, true);
        return self::clean(is_array($list) ? $list : []);
    }

    /** @param array<mixed> $wanted @return list<string> na ordem do catálogo */
    public static function clean(array $wanted): array
    {
        return array_values(array_filter(array_keys(self::CATALOG), static fn(string $k): bool => in_array($k, self::ESSENTIAL, true) || in_array($k, $wanted, true)));
    }

    /** @return list<string> módulos do plano do cliente */
    public function planModules(int $tenantId): array
    {
        $stmt = $this->db()->prepare('SELECT p.modules_json FROM tenants t LEFT JOIN plans p ON p.id = t.plan_id WHERE t.id = :t');
        $stmt->execute(['t' => $tenantId]);
        return self::fromJson($stmt->fetchColumn() ?: null);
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
        return self::$cache[$tenantId] = self::clean(array_keys(array_filter($on)));
    }

    public function enabled(string $module, int $tenantId): bool
    {
        return in_array($module, $this->forTenant($tenantId), true);
    }

    /** Preço por mês de cada módulo incluído fora do plano. @return array<string,int> em centavos */
    public function prices(): array
    {
        return array_map(static fn($v): int => cents($v), $this->db()->query('SELECT module, monthly_price FROM module_prices')->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /** @param array<string,?string> $prices módulo => decimal; nulo apaga */
    public function savePrices(array $prices): void
    {
        $before = $this->prices();
        foreach (array_diff_key(array_intersect_key($prices, self::CATALOG), array_flip(self::ESSENTIAL)) as $module => $price) {
            $price === null ? $this->db()->prepare('DELETE FROM module_prices WHERE module = :m')->execute(['m' => $module])
                : $this->db()->prepare('INSERT INTO module_prices (module, monthly_price) VALUES (:m, :p) ON DUPLICATE KEY UPDATE monthly_price = VALUES(monthly_price)')->execute(['m' => $module, 'p' => $price]);
        }
        Audit::record('update', 'module_prices', null, $before, $this->prices());
    }

    /** Salva a escolha do CMS guardando só o que difere do plano. Nenhum dado da loja é apagado. @param list<string> $wanted */
    public function save(int $tenantId, array $wanted): void
    {
        $before = $this->forTenant($tenantId);
        $wanted = self::clean($wanted);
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

    /** Loja no ar precisa ter como entregar o pedido: sem o módulo Entrega, só com retirada. Chamar antes de confirmar a transação. */
    public function assertStoresCanSell(): void
    {
        self::clear();
        $names = $this->db()->query("SELECT s.name FROM stores s WHERE s.status = 'active' AND s.accepts_pickup = 0 AND " . self::sql('entrega', 's.tenant_id') . ' = 0 ORDER BY s.name LIMIT 5')->fetchAll(PDO::FETCH_COLUMN);
        if ($names !== []) {
            throw new ValidationError('Sem o módulo Entrega, estas lojas ficariam sem receber pedidos: ' . implode(', ', $names) . '. Ligue a retirada em Dados da loja antes.');
        }
    }
}
