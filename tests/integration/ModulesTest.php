<?php

declare(strict_types=1);

namespace Tests\integration;

use PHPUnit\Framework\TestCase;
use Source\Catalog\Stores;
use Source\Core\Connect;
use Source\Orders\Checkout;
use Source\Orders\OrderError;
use Source\Platform\Business;
use Source\Platform\Modules;
use Source\Support\ValidationError;

/** Desligar um módulo vale na vitrine, na API e no fechamento do pedido, só para aquela empresa e sem apagar nada. */
final class ModulesTest extends TestCase
{
    private \PDO $db;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->db = Connect::getInstance();
        $this->db->beginTransaction();
        Modules::clear();
        $this->db->exec("UPDATE stores SET status = 'active', accepts_pickup = 1, min_order = 0 WHERE id IN (1, 2)");
        foreach ([1, 2] as $id) {
            $this->db->exec("INSERT INTO menu_categories (tenant_id, store_id, name, position) VALUES ({$id}, {$id}, 'Teste', 99)");
            $category = (int)$this->db->lastInsertId();
            $this->db->exec("INSERT INTO products (uuid, tenant_id, store_id, category_id, name, price, promo_price, available) VALUES ('00000000-0000-4000-8000-00000000000{$id}', {$id}, {$id}, {$category}, 'Prato', 30.00, 20.00, 1)");
            $this->db->exec("INSERT INTO coupons (tenant_id, store_id, code, type, value, min_order, active) VALUES ({$id}, {$id}, 'MODTESTE', 'fixed', 5.00, 0, 1)");
            $this->db->exec("INSERT INTO delivery_areas (tenant_id, store_id, district, district_key, fee, eta_min, eta_max, active) VALUES ({$id}, {$id}, 'Bairro Módulo', 'bairro-modulo', 6.00, 30, 40, 1)");
        }
    }

    protected function tearDown(): void
    {
        $this->db->rollBack();
        Modules::clear();
    }

    private function store(string $k): object
    {
        return (new Stores())->bySlug("loja-{$k}");
    }

    private function quote(string $k, string $type = 'pickup', string $coupon = ''): array
    {
        return (new Checkout())->quote($this->store($k), [['id' => '00000000-0000-4000-8000-00000000000' . ($k === 'a' ? 1 : 2), 'qty' => 1]], $type, 'Bairro Módulo', $coupon);
    }

    private function without(string ...$off): void
    {
        (new Modules())->save(1, array_diff(array_keys(Modules::CATALOG), $off));
    }

    private function refused(callable $do, string $text): void
    {
        try {
            $do();
            self::fail('deveria recusar');
        } catch (OrderError | ValidationError $e) {
            self::assertStringContainsString($text, $e->getMessage());
        }
    }

    public function testPromotionsOffChargesNormalPriceAndKeepsData(): void
    {
        self::assertSame(2000, $this->quote('a')['total']);
        $this->without('promocoes');
        self::assertSame(3000, $this->quote('a')['total']);
        self::assertSame(0, (int)$this->store('a')->promos);
        self::assertNotContains('loja-a', array_column((new Stores())->promotions(100), 'store_slug'));
        $products = array_merge(...array_column((new Stores())->menu(1), 'products'));
        self::assertSame([], array_filter(array_column($products, 'promo_price')));
        self::assertSame(2000, $this->quote('b')['total'], 'a outra empresa não muda');
        $this->without();
        self::assertSame(2000, $this->quote('a')['total'], 'religar traz o preço promocional de volta');
    }

    public function testCouponsOffRefusesCoupon(): void
    {
        self::assertSame(1500, $this->quote('a', 'pickup', 'MODTESTE')['total']);
        $this->without('cupons');
        $this->refused(fn() => $this->quote('a', 'pickup', 'MODTESTE'), 'não aceita cupons');
        self::assertSame(1500, $this->quote('b', 'pickup', 'MODTESTE')['total']);
    }

    public function testDeliveryOffLeavesOnlyPickup(): void
    {
        self::assertSame(2600, $this->quote('a', 'delivery')['total']);
        $this->without('entrega');
        $this->refused(fn() => $this->quote('a', 'delivery'), 'não faz entrega');
        self::assertSame(2000, $this->quote('a')['total']);
        self::assertSame([0, null], [(int)$this->store('a')->delivers, $this->store('a')->fee_from]);
        self::assertSame([], (new Stores())->areas(1));
        (new Modules())->assertStoresCanSell();
        $this->db->exec('UPDATE stores SET accepts_pickup = 0 WHERE id = 1');
        $this->refused(fn() => (new Modules())->assertStoresCanSell(), 'Loja a');
    }

    public function testEssentialNeverTurnsOffAndSqlFollowsTheSameRule(): void
    {
        (new Modules())->save(1, ['cupons', 'inventado']);
        self::assertSame(['pedidos', 'cardapio', 'cupons'], (new Modules())->forTenant(1));
        foreach (array_diff(array_keys(Modules::CATALOG), Modules::ESSENTIAL) as $module) {
            foreach ([1, 2] as $tenant) {
                self::assertSame((new Modules())->enabled($module, $tenant), (int)$this->db->query('SELECT ' . Modules::sql($module, 't.id') . " FROM tenants t WHERE t.id = {$tenant}")->fetchColumn() === 1, "{$module} {$tenant}");
            }
        }
    }

    public function testBusinessUsesCompanyTermsAndExtras(): void
    {
        $this->db->exec("INSERT INTO plans (code, name, commission_percent, monthly_price, modules_json) VALUES ('teste', 'Teste', 10.00, 50.00, '[\"pedidos\",\"cardapio\"]')");
        $this->db->exec('UPDATE tenants SET plan_id = ' . (int)$this->db->lastInsertId() . ' WHERE id = 1');
        $modules = new Modules();
        Modules::clear();
        $modules->savePrices(['cupons' => '19.90', 'pedidos' => '99.00']);
        self::assertSame(['cupons' => 1990], $modules->prices(), 'essencial não tem preço avulso');
        $modules->save(1, ['cupons']);
        $before = (new Business())->report()['months'][date('Y-m')];
        $order = "INSERT INTO orders (uuid, tenant_id, store_id, number, type, channel, customer_name, subtotal, delivery_fee, courier_fee, discount, total, payment_method, status, eta_min, eta_max) VALUES (UUID(), 1, 1, %d, 'delivery', 'site', 'Cliente', 100.00, 8.00, 8.00, 20.00, 88.00, 'pix', '%s', 30, 40)";
        $this->db->exec(sprintf($order, 9001, 'completed'));
        $this->db->exec(sprintf($order, 9002, 'cancelled'));
        $this->db->exec(str_replace("'delivery', 'site'", "'counter', 'painel'", sprintf($order, 9003, 'completed')));
        $report = (new Business())->report();
        $now = $report['months'][date('Y-m')];
        self::assertSame([16000, 2, 1], [$now['sales'] - $before['sales'], $now['orders'] - $before['orders'], $now['cancelled'] - $before['cancelled']], 'cancelado e taxa de entrega não contam');
        $a = $report['companies'][1];
        self::assertSame([5000, 1990], [$a->monthly, $a->extras]);
        self::assertSame((int)round(($a->sales - 8000) * 0.1), $a->commission, 'balcão não paga comissão');
        $this->db->exec('UPDATE tenants SET commission_percent = 5.00, monthly_price = 0.00 WHERE id = 1');
        $a = (new Business())->report()['companies'][1];
        self::assertSame([(int)round(($a->sales - 8000) * 0.05), 0], [$a->commission, $a->monthly], 'o combinado com a empresa vale mais que o plano');
        $this->db->exec("UPDATE stores SET status = 'inactive' WHERE tenant_id = 1");
        self::assertSame([null, 0, 250], [Business::breakEven(100000, 0, 0, 0), Business::breakEven(5000, 5000, 0, 0), Business::breakEven(100000, 0, 4000, 10)]);
        self::assertSame(0, (new Business())->companies()[1]->extras, 'sem loja no ar não há mensalidade');
    }
}
