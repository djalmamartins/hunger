<?php

declare(strict_types=1);

namespace Tests\integration;

use PDO;
use PHPUnit\Framework\TestCase;
use Source\Catalog\StoreAdmin;
use Source\Catalog\Stores;
use Source\Core\Connect;
use Source\Models\User;
use Source\Orders\Checkout;
use Source\Orders\Metrics;
use Source\Platform\Commission;
use Source\Support\ValidationError;
use Source\Tenancy\TenantContext;

/** Quanto a loja paga ao entregador, quanto quer ganhar com a entrega e para onde vai o dinheiro do pedido. */
final class DeliveryValuesTest extends TestCase
{
    private PDO $db;

    protected function setUp(): void
    {
        $this->db = Connect::getInstance();
        $_SESSION = [];
        $this->clean();
        $this->db->exec('UPDATE tenants SET commission_percent = 8 WHERE id = 1');
        TenantContext::reset();
        TenantContext::boot(User::findById(1));
    }

    protected function tearDown(): void
    {
        $this->clean();
        TenantContext::reset();
    }

    private function clean(): void
    {
        $this->db->exec('DELETE FROM orders');
        $this->db->exec('DELETE FROM store_couriers');
        $this->db->exec("DELETE FROM coupons WHERE code = 'FRETEZERO'");
        $this->db->exec('UPDATE stores SET own_delivery = 0');
        $this->db->exec('UPDATE tenants SET commission_percent = NULL');
        $this->db->exec("UPDATE delivery_areas SET fee = 6, store_gain = 0, free_over = NULL WHERE store_id = 1");
    }

    private function area(string $pay, string $gain, string $freeOver = ''): void
    {
        (new StoreAdmin())->saveArea(['district' => 'Centro', 'courier_pay' => $pay, 'store_gain' => $gain, 'free_over' => $freeOver, 'eta_min' => 30, 'eta_max' => 40]);
    }

    /** Dois lanches de R$ 25,00. */
    private function order(array $extra = []): object
    {
        $store = (new Stores())->bySlug('loja-a');
        $uuid = (new Checkout())->place($store, $extra + ['type' => 'delivery', 'items' => [['id' => '00000001-0000-4000-8000-000000000000', 'qty' => 2]], 'customer_name' => 'Cliente',
            'customer_phone' => '31999990000', 'street' => 'Rua A', 'address_number' => '1', 'district' => 'Centro', 'payment_method' => 'cash'], null);
        return $this->db->query("SELECT * FROM orders WHERE uuid = '{$uuid}'")->fetch();
    }

    private function split(object $order): array
    {
        $s = Commission::split($order);
        self::assertSame($s['total'], $s['store'] + (int)$s['courier'] + $s['hunger']);
        return [$s['total'], $s['store'], $s['courier'], $s['hunger'], $s['gain'], $s['free']];
    }

    public function testCustomerPaysTheSumAndEachOneGetsTheirPart(): void
    {
        $this->area('6,00', '');
        self::assertSame([5600, 4600, 600, 400, 0, false], $this->split($this->order()));

        $this->area('6,00', '2,00');
        $order = $this->order();
        self::assertSame(['8.00', '6.00', '4.00'], [$order->delivery_fee, $order->courier_fee, $order->commission]);
        self::assertSame([5800, 4800, 600, 400, 200, false], $this->split($order));
        self::assertStringContainsString('2,00', (string)Commission::splitLines($order, 'Loja a')[0]['note']);

        $this->db->exec("UPDATE orders SET status = 'completed', courier_id = 1 WHERE id = {$order->id}");
        $share = (new Metrics())->share(30, 800);
        self::assertSame([800, 600, 4800], [$share['fees'], $share['couriers'], $share['net']]);
    }

    public function testStoreCannotEarnWithoutPayingTheCourier(): void
    {
        foreach ([['0', '2,00'], ['', '2,00'], ['6,00', '-1'], ['-6,00', '']] as [$pay, $gain]) {
            try {
                $this->area($pay, $gain);
                self::fail("Aceitou {$pay} e {$gain}");
            } catch (ValidationError) {
                self::assertSame('6.00', $this->db->query('SELECT fee FROM delivery_areas WHERE store_id = 1')->fetchColumn());
            }
        }
    }

    public function testFreeDeliveryStillPaysTheCourierAndGivesNoGain(): void
    {
        $this->area('6,00', '2,00', '50,00');
        self::assertSame([5000, 4000, 600, 400, 0, true], $this->split($this->order()));

        $this->area('6,00', '2,00');
        $this->db->exec("INSERT INTO coupons (tenant_id, store_id, code, type, value) VALUES (1, 1, 'FRETEZERO', 'shipping', 0)");
        // O cupom desconta a entrega, não os produtos: a comissão não muda.
        self::assertSame([5000, 4000, 600, 400, 0, true], $this->split($this->order(['coupon' => 'FRETEZERO'])));
    }

    public function testOwnTeamAndPickupHaveNoCourierValue(): void
    {
        $this->area('6,00', '2,00');
        $this->db->exec('INSERT INTO store_couriers (tenant_id, store_id, courier_id) VALUES (1, 1, 1)');
        $this->db->exec('UPDATE stores SET own_delivery = 1 WHERE id = 1');
        self::assertSame([5800, 5400, null, 400, 0, false], $this->split($this->order()));
        self::assertCount(2, Commission::splitLines($this->order(['type' => 'pickup']), 'Loja a'));

        // Chamou o Hunger, mas a loja acabou levando sem o aplicativo.
        $this->db->exec('UPDATE stores SET own_delivery = 0');
        $order = $this->order();
        $order->status = 'completed';
        self::assertNull(Commission::split($order)['courier']);
        $order->status = 'cancelled';
        self::assertSame([], Commission::splitLines($order, 'Loja a'));
    }

    public function testCommissionIsTheOneFromTheDayOfTheOrder(): void
    {
        $order = $this->order();
        $this->db->exec('UPDATE tenants SET commission_percent = 20 WHERE id = 1');
        $again = $this->db->query("SELECT * FROM orders WHERE id = {$order->id}")->fetch();
        self::assertSame(400, Commission::split($again)['hunger']);
    }
}
