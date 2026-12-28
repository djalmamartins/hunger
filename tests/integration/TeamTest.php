<?php

declare(strict_types=1);

namespace Tests\integration;

use PDO;
use PHPUnit\Framework\TestCase;
use Source\Catalog\Stores;
use Source\Core\Connect;
use Source\Delivery\CourierDesk;
use Source\Delivery\Dispatch;
use Source\Delivery\Membership;
use Source\Delivery\StoreTeam;
use Source\Delivery\Tracking;
use Source\Models\User;
use Source\Orders\Checkout;
use Source\Orders\CustomerOrders;
use Source\Orders\Metrics;
use Source\Orders\OrderError;
use Source\Orders\Orders;
use Source\Support\ValidationError;
use Source\Tenancy\TenantContext;

/** Entregador da própria loja: entra por convite, leva só os pedidos dela e pode passar a aceitar os de fora. */
final class TeamTest extends TestCase
{
    /** Cliente sem inscrição de entregador, que a loja convida. */
    private const PERSON = 6;

    private PDO $db;

    protected function setUp(): void
    {
        $this->db = Connect::getInstance();
        $_SESSION = [];
        $this->clean();
        $this->db->exec('UPDATE stores SET lat = -20.66, lng = -43.786 WHERE id = 1');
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
        foreach (['orders', 'courier_positions', 'store_courier_invites', 'store_couriers'] as $table) {
            $this->db->exec('DELETE FROM ' . $table);
        }
        $this->db->exec('DELETE FROM couriers WHERE user_id = ' . self::PERSON);
        $this->db->exec("UPDATE couriers SET is_online = 1, status = 'approved', other_stores = 1");
        $this->db->exec('UPDATE stores SET own_delivery = 0, lat = NULL, lng = NULL');
    }

    private function hire(int $user = self::PERSON): CourierDesk
    {
        (new Membership($this->db))->join($user, (new StoreTeam())->invite('Zé', 1));
        CourierDesk::forUser($user)->setOnline(true);
        return CourierDesk::forUser($user);
    }

    private function order(string $store = 'loja-a', bool $ready = true): string
    {
        $uuid = (new Checkout())->place((new Stores())->bySlug($store), ['type' => 'delivery', 'items' => [['id' => '00000001-0000-4000-8000-000000000000', 'qty' => 1]], 'customer_name' => 'Maria Real',
            'customer_phone' => '31900000000', 'street' => 'Rua A', 'address_number' => '1', 'district' => 'Centro', 'payment_method' => 'pix'], self::PERSON);
        $this->db->exec("UPDATE orders SET status = 'preparing' WHERE uuid = '{$uuid}'");
        if ($ready) {
            (new Orders())->move($uuid, 'ready', 1);
        }
        return $uuid;
    }

    private function refused(callable $work, string $class = OrderError::class): void
    {
        try {
            $work();
        } catch (OrderError | ValidationError $e) {
            self::assertInstanceOf($class, $e);
            return;
        }
        self::fail('Devia ter recusado.');
    }

    public function testInviteWorksOnceAndOnlyForThatStore(): void
    {
        $team = new StoreTeam();
        $code = $team->invite('Zé', 1);
        self::assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $code);
        self::assertStringNotContainsString(str_replace('-', '', $code), json_encode($this->db->query('SELECT * FROM store_courier_invites')->fetchAll()));
        $member = new Membership($this->db);
        $member->join(self::PERSON, ' ' . strtolower($code) . ' ');
        self::assertCount(1, $team->members());
        self::assertSame([], $team->invites());
        $this->refused(fn() => $member->join(4, $code), ValidationError::class);
        $expired = $team->invite('Outro', 1);
        $this->db->exec('UPDATE store_courier_invites SET expires_at = NOW() - INTERVAL 1 MINUTE');
        $this->refused(fn() => $member->join(4, $expired), ValidationError::class);
        $this->db->exec("UPDATE couriers SET status = 'blocked' WHERE id = 1");
        $this->refused(fn() => $member->join(4, $team->invite('Bloqueado', 1)), ValidationError::class);
    }

    public function testOwnDeliveryCallsTheTeamAloneAndOnlyTheTeam(): void
    {
        $desk = $this->hire();
        self::assertFalse($desk->approved());
        (new StoreTeam())->setOwnDelivery(true);
        $uuid = $this->order();
        self::assertSame('team', (new Orders())->board()[0]->call['state']);
        self::assertSame([], CourierDesk::forUser(4)->available());
        self::assertSame($uuid, $desk->available()[0]->uuid);
        self::assertSame('Cliente em Centro', $desk->available()[0]->customer_name);
        $desk->accept($uuid);
        self::assertNull($desk->mine()[0]->pickup_code);

        self::assertSame('delivering', $desk->advance($uuid, ''));
        (new Tracking($this->db))->record((int)$desk->courier->id, -20.66, -43.786, 10);
        $this->refused(fn() => (new Orders())->move($uuid, 'completed', 1));
        $code = (string)(new CustomerOrders(self::PERSON, $this->db))->find($uuid)->delivery_code;
        self::assertSame('completed', $desk->advance($uuid, $code, 'cash'));
        $earned = $desk->earnings();
        self::assertSame([1, 0], [$earned['today'], $earned['today_cents']]);
        self::assertSame(1, (int)(new StoreTeam())->members()[0]->deliveries);
    }

    public function testStoreChoosesBetweenTheTeamAndHungerUntilSomeoneAccepts(): void
    {
        $orders = new Orders();
        $uuid = $this->order();
        $this->refused(fn() => $orders->callCourier($uuid, 'store'));
        $desk = $this->hire();
        $orders->callCourier($uuid);
        self::assertSame([], $desk->available(), 'sem aprovação do Hunger, só vê pedido da equipe');
        self::assertCount(1, CourierDesk::forUser(4)->available());
        $orders->callCourier($uuid, 'store');
        self::assertCount(1, $desk->available());
        self::assertSame([], CourierDesk::forUser(4)->available());
        $desk->accept($uuid);
        $this->refused(fn() => $orders->callCourier($uuid));
    }

    public function testApprovedMemberAlsoTakesOtherStoresWhenHeWants(): void
    {
        $desk = $this->hire(4);
        $orders = new Orders();
        $open = $this->order();
        $orders->callCourier($open);
        self::assertCount(1, $desk->available());
        $desk->setOtherStores(false);
        self::assertSame([], CourierDesk::forUser(4)->available());
        $desk->setOtherStores(true);
        $own = $this->order();
        $orders->callCourier($own, 'store');
        self::assertSame([$own, $open], array_column($desk->available(), 'uuid'));
        $desk->accept($own);
        self::assertSame([], $desk->available(), 'com pedido da loja em mãos não chega corrida de fora');
        (new Tracking($this->db))->record((int)$desk->courier->id, -20.66, -43.786, 10);
        self::assertNotSame((int)$desk->courier->id, array_values((new Dispatch($this->db))->states($this->db->query("SELECT * FROM orders WHERE uuid = '{$open}'")->fetchAll()))[0]['courier_id']);
    }

    public function testLeavingWaitsForTheDeliveryAndClosesTheAccess(): void
    {
        $desk = $this->hire();
        $uuid = $this->order();
        (new Orders())->callCourier($uuid, 'store');
        $desk->accept($uuid);
        $id = (int)$desk->courier->id;
        $this->refused(fn() => (new StoreTeam())->remove($id), ValidationError::class);
        $this->db->exec("UPDATE orders SET courier_id = NULL");
        (new StoreTeam())->remove($id);
        $this->refused(fn() => $desk->accept($uuid));
        $after = CourierDesk::forUser(self::PERSON);
        self::assertSame([false, 0, []], [$after->canWork(), (int)$after->courier->is_online, $after->available()]);
    }

    public function testCommissionSkipsDeliveryAndTheFeeGoesToWhoDelivered(): void
    {
        $this->order();
        $this->order();
        $this->order();
        $this->db->exec("INSERT INTO coupons (tenant_id, store_id, code, type, value) SELECT tenant_id, id, 'FRETEZERO', 'shipping', 0 FROM stores WHERE id = 1");
        $coupon = (int)$this->db->lastInsertId();
        $ids = $this->db->query('SELECT id FROM orders ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $courier = (int)$this->db->query('SELECT id FROM couriers ORDER BY id LIMIT 1')->fetchColumn();
        $this->db->exec("UPDATE orders SET status = 'completed', courier_id = {$courier}, subtotal = 100, delivery_fee = 6, courier_fee = 6, discount = 0, total = 106");
        $this->db->exec("UPDATE orders SET courier_pool = 'store' WHERE id = {$ids[1]}");
        $this->db->exec("UPDATE orders SET coupon_id = {$coupon}, discount = 6, total = 100 WHERE id = {$ids[2]}");
        $share = (new Metrics())->share(30, 800);
        $this->db->exec("UPDATE orders SET coupon_id = NULL");
        $this->db->exec("DELETE FROM coupons WHERE id = {$coupon}");
        // Três pedidos: entregador do Hunger, equipe da loja e entrega grátis levada pelo Hunger.
        self::assertSame(['n' => 3, 'products' => 30000, 'discount' => 600, 'fees' => 1800, 'rate' => 800, 'commission' => 2400, 'couriers' => 1200, 'failed' => 0, 'net' => 27600], $share);
    }
}
