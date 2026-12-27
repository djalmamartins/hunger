<?php

declare(strict_types=1);

namespace Tests\integration;

use PHPUnit\Framework\TestCase;
use Source\Catalog\StoreAdmin;
use Source\Core\Connect;
use Source\Delivery\CourierDesk;
use Source\Models\User;
use Source\Orders\Checkout;
use Source\Orders\OrderError;
use Source\Orders\Orders;
use Source\Support\Access;
use Source\Tenancy\TenantContext;

/** Pedido de ponta a ponta no banco de testes: preço do servidor, repetição, isolamento entre empresas e entregador. */
final class OrdersTest extends TestCase
{
    private const LANCHE_A = '00000001-0000-4000-8000-000000000000';
    private const LANCHE_B = '00000002-0000-4000-8000-000000000000';

    protected function setUp(): void
    {
        Connect::getInstance()->exec('DELETE FROM orders');
        $_SESSION = [];
        TenantContext::reset();
    }

    private function store(string $letter = 'a'): object
    {
        return (new \Source\Catalog\Stores())->bySlug('loja-' . $letter);
    }

    private function input(array $over = []): array
    {
        return $over + ['type' => 'delivery', 'items' => [['id' => self::LANCHE_A, 'qty' => 2, 'options' => [1]]], 'customer_name' => 'Maria Real', 'customer_phone' => '31900000000',
            'street' => 'Rua A', 'address_number' => '1', 'district' => 'centro', 'payment_method' => 'pix'];
    }

    private function actAs(int $userId): void
    {
        $_SESSION = [];
        TenantContext::boot(User::findById($userId));
    }

    private function row(string $uuid): object
    {
        $stmt = Connect::getInstance()->prepare('SELECT * FROM orders WHERE uuid = ?');
        $stmt->execute([$uuid]);
        return $stmt->fetch();
    }

    public function testPriceComesFromTheServer(): void
    {
        $items = [['id' => self::LANCHE_A, 'qty' => 2, 'options' => [1], 'price' => 1]];
        $uuid = (new Checkout())->place($this->store(), $this->input(['items' => $items, 'total' => 1]), 6);
        self::assertSame('66.00', $this->row($uuid)->total); // 2 x (promoção 25 + bacon 5) + entrega 6
    }

    public function testOptionOfAnotherStoreIsRefused(): void
    {
        $this->expectException(OrderError::class);
        (new Checkout())->quote($this->store(), [['id' => self::LANCHE_A, 'qty' => 1, 'options' => [2]]], 'pickup');
    }

    public function testProductOfAnotherStoreIsRefused(): void
    {
        $this->expectException(OrderError::class);
        (new Checkout())->quote($this->store(), [['id' => self::LANCHE_B, 'qty' => 1]], 'pickup');
    }

    public function testDistrictOutsideTheAreaIsRefused(): void
    {
        $this->expectException(OrderError::class);
        (new Checkout())->place($this->store(), $this->input(['district' => 'Longe']), 6);
    }

    public function testSendingTwiceCreatesOneOrder(): void
    {
        $input = $this->input(['request_key' => '11111111-1111-4111-8111-111111111111']);
        $first = (new Checkout())->place($this->store(), $input, 6);
        self::assertSame($first, (new Checkout())->place($this->store(), $input, 6));
        self::assertSame(1, (int)Connect::getInstance()->query('SELECT COUNT(*) FROM orders')->fetchColumn());
    }

    public function testCouponLimitIsRespected(): void
    {
        $uuid = (new Checkout())->place($this->store(), $this->input(['coupon' => 'dez']), 6);
        self::assertSame('60.00', $this->row($uuid)->total); // 60 - 10% + 6
        $this->expectException(OrderError::class);
        (new Checkout())->place($this->store(), $this->input(['coupon' => 'dez']), 6);
    }

    public function testOneCompanyNeverSeesTheOther(): void
    {
        $uuid = (new Checkout())->place($this->store(), $this->input(), 6);
        $this->actAs(2);
        $orders = new Orders();
        self::assertNull($orders->find($uuid));
        self::assertSame([], $orders->board());
        self::assertNull((new StoreAdmin())->product(self::LANCHE_A));
        self::assertFalse(TenantContext::switchTo(User::findById(2), null, (string)$this->store()->uuid));
        try {
            $orders->move($uuid, 'confirmed', 2);
            self::fail('A empresa B mudou um pedido da empresa A.');
        } catch (OrderError) {
            self::assertSame('new', $this->row($uuid)->status);
        }
    }

    public function testKitchenHasNoAccessToMoneyOrMenu(): void
    {
        $this->actAs(3);
        $cook = User::findById(3);
        self::assertTrue(Access::can('store.orders.manage', $cook));
        foreach (['store.finance.view', 'store.menu.manage', 'security.team.manage', 'store.customers.view'] as $permission) {
            self::assertFalse(Access::can($permission, $cook), $permission);
        }
    }

    public function testOnlyOneCourierGetsTheOrderAndAddressAppearsAfterAccepting(): void
    {
        $uuid = (new Checkout())->place($this->store(), $this->input(), 6);
        $this->actAs(1);
        $orders = new Orders();
        foreach (['confirmed', 'preparing', 'ready'] as $to) {
            $orders->move($uuid, $to, 1);
        }
        $one = CourierDesk::forUser(4);
        $two = CourierDesk::forUser(5);
        self::assertSame([], $one->available(), 'só aparece depois que a loja chama');
        $orders->callCourier($uuid);
        $offer = $one->available()[0];
        self::assertNull($offer->street);
        self::assertNull($offer->customer_phone);
        self::assertStringNotContainsString('Maria', $offer->customer_name);
        $one->accept($uuid);
        self::assertSame('Rua A', $one->mine()[0]->street);
        self::assertSame([], $two->available());
        try {
            $two->accept($uuid);
            self::fail('Dois entregadores aceitaram a mesma corrida.');
        } catch (OrderError) {
            self::assertSame(1, (int)$this->row($uuid)->courier_id);
        }
        self::assertSame('delivering', $one->advance($uuid));
        self::assertSame('completed', $one->advance($uuid));
        self::assertSame(600, $one->earnings()['today_cents']);
        self::assertSame('paid', $this->row($uuid)->payment_status);
    }

    public function testStaleScreenCannotOverwriteAnOrder(): void
    {
        $uuid = (new Checkout())->place($this->store(), $this->input(), 6);
        $this->actAs(1);
        $stale = (new Orders())->find($uuid);
        (new Orders())->move($uuid, 'cancelled', 1, 'Sem estoque');
        $this->expectException(OrderError::class);
        Orders::transition(Connect::getInstance(), $stale, 'confirmed', 1);
    }
}
