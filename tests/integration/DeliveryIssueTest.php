<?php

declare(strict_types=1);

namespace Tests\integration;

use PDO;
use PHPUnit\Framework\TestCase;
use Source\Api\TokenAuth;
use Source\Catalog\Stores;
use Source\Controllers\Api\V1\Courier;
use Source\Controllers\Api\V1\Customer;
use Source\Controllers\Api\V1\Endpoint;
use Source\Core\Connect;
use Source\Delivery\CourierDesk;
use Source\Delivery\CustomerRatings;
use Source\Delivery\Issues;
use Source\Delivery\Tracking;
use Source\Models\User;
use Source\Orders\Checkout;
use Source\Orders\CustomerOrders;
use Source\Orders\Metrics;
use Source\Orders\OrderError;
use Source\Orders\Orders;
use Source\Orders\Status;
use Source\Platform\Business;
use Source\Services\SessionRevocation;
use Source\Tenancy\TenantContext;

/** Problema na entrega: o entregador não perde por culpa do cliente, e a loja e o cliente sabem o que aconteceu. */
final class DeliveryIssueTest extends TestCase
{
    private PDO $db;

    protected function setUp(): void
    {
        $this->db = Connect::getInstance();
        $_SESSION = [];
        $this->clean();
        TenantContext::reset();
        TenantContext::boot(User::findById(1));
    }

    protected function tearDown(): void
    {
        $this->clean();
        TenantContext::reset();
        Endpoint::$body = null;
        unset($_SERVER['HTTP_AUTHORIZATION']);
    }

    private function clean(): void
    {
        foreach (['orders', 'courier_positions', 'customer_talks', 'customer_addresses', 'store_couriers', 'api_tokens', 'user_session_revocations'] as $table) {
            $this->db->exec('DELETE FROM ' . $table);
        }
        SessionRevocation::clearCache();
        $this->db->exec("DELETE FROM site_settings WHERE name = 'courier_support_phone'");
        $this->db->exec("UPDATE couriers SET is_online = 1, status = 'approved', other_stores = 1");
    }

    private function place(array $over = []): string
    {
        return (new Checkout())->place((new Stores())->bySlug('loja-a'), $over + ['type' => 'delivery', 'items' => [['id' => '00000001-0000-4000-8000-000000000000', 'qty' => 1]], 'customer_name' => 'Cliente', 'customer_phone' => '31999990000',
            'street' => 'Rua A', 'address_number' => '1', 'district' => 'Centro', 'payment_method' => 'pix'], 6);
    }

    private function courier(int $n = 1): CourierDesk
    {
        return CourierDesk::forUser($n + 3);
    }

    /** Pedido já na rua com o entregador. */
    private function delivering(array $over = [], int $courier = 1, string $pool = 'hunger'): string
    {
        $uuid = $this->place($over);
        $this->db->prepare("UPDATE orders SET status = 'delivering', courier_id = :c, courier_pool = :p, courier_called_at = NOW(), delivering_at = NOW() WHERE uuid = :u")->execute(['c' => $courier, 'p' => $pool, 'u' => $uuid]);
        return $uuid;
    }

    private function order(string $uuid): object
    {
        $stmt = $this->db->prepare('SELECT * FROM orders WHERE uuid = :u');
        $stmt->execute(['u' => $uuid]);
        return $stmt->fetch();
    }

    private function issue(string $uuid): object
    {
        $stmt = $this->db->prepare('SELECT i.* FROM delivery_issues i JOIN orders o ON o.id = i.order_id WHERE o.uuid = :u ORDER BY i.id DESC LIMIT 1');
        $stmt->execute(['u' => $uuid]);
        return $stmt->fetch();
    }

    private function waitOver(): void
    {
        $this->db->exec('UPDATE delivery_issues SET wait_until = NOW() - INTERVAL 1 SECOND');
    }

    /** Cliente não apareceu: espera, duas ligações e encerramento. */
    private function noShow(int $courier = 1, array $over = []): string
    {
        $uuid = $this->delivering($over, $courier);
        $desk = $this->courier($courier);
        $desk->act($uuid, 'issue', 'no_show');
        $this->waitOver();
        $desk->act($uuid, 'call');
        $desk->act($uuid, 'call');
        $desk->act($uuid, 'close');
        return $uuid;
    }

    private function refused(string $slug, callable $do): void
    {
        try {
            $do();
        } catch (OrderError $e) {
            self::assertSame($slug, $e->slug, $e->getMessage());
            return;
        }
        self::fail('Deveria recusar com ' . $slug);
    }

    /** @return array{0:int,1:array} */
    private function api(int $user, string $class, string $action, array $body = [], array $path = []): array
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . (new TokenAuth())->issue(User::findById($user), 'teste');
        Endpoint::$body = $body;
        ob_start();
        (new $class())->{$action}($path);
        return [http_response_code(), json_decode((string)ob_get_clean(), true)];
    }

    public function testCourierCanOnlyCloseAfterTheWaitAndTheCalls(): void
    {
        $uuid = $this->delivering();
        $desk = $this->courier();
        $desk->act($uuid, 'issue', 'no_show');
        self::assertNotNull($this->order($uuid)->arrived_at);
        $this->refused('cannot_close', fn() => $desk->act($uuid, 'close'));
        $this->waitOver();
        $this->refused('cannot_close', fn() => $desk->act($uuid, 'close'));
        $desk->act($uuid, 'call');
        $this->refused('cannot_close', fn() => $desk->act($uuid, 'close'));
        $desk->act($uuid, 'call');
        $desk->act($uuid, 'close');

        $order = $this->order($uuid);
        $issue = $this->issue($uuid);
        self::assertSame('cancelled', $order->status);
        self::assertSame('Não entregue', Status::label($order));
        self::assertSame(['failed', 'customer', 'hunger', 'pending', 1], [$issue->status, $issue->fault, $issue->paid_by, $issue->goods, (int)$issue->customer_hold]);
        self::assertSame(cents($order->courier_fee), cents($issue->earning));
        $earned = $desk->earnings();
        self::assertSame([0, 0, cents($order->courier_fee)], [$earned['today'], $earned['total'], $earned['today_cents']]);
        self::assertSame(cents($order->courier_fee), (new Business())->failedDeliveries()['cents']);
        $this->refused('invalid', fn() => $desk->act($uuid, 'close'));
    }

    public function testOrdinaryCancelStillCannotTouchAnOrderOnTheWay(): void
    {
        $uuid = $this->delivering();
        $this->refused('invalid', fn() => (new Orders())->move($uuid, 'cancelled', 1, 'x'));
        self::assertSame('delivering', $this->order($uuid)->status);
    }

    public function testOnlyTheCourierOfTheRideAndTheStoreOfTheOrderAct(): void
    {
        $uuid = $this->delivering();
        $this->refused('invalid', fn() => $this->courier(2)->act($uuid, 'issue', 'no_show'));
        $this->courier()->act($uuid, 'issue', 'wrong_order');
        TenantContext::reset();
        TenantContext::boot(User::findById(2));
        self::assertSame([], (new Orders())->returning());
        $this->refused('invalid', fn() => (new Orders())->issue($uuid, 'close', 2));
        self::assertSame('delivering', $this->order($uuid)->status);
    }

    public function testStoreClosesItsOwnMistakeAtOnceAndPaysTheCourier(): void
    {
        $uuid = $this->delivering();
        $before = (new Metrics())->share(7, 800)['net'];
        $this->courier()->act($uuid, 'issue', 'wrong_order');
        (new Orders())->issue($uuid, 'close', 1);
        $issue = $this->issue($uuid);
        self::assertSame(['store', 'store', 0], [$issue->fault, $issue->paid_by, (int)$issue->customer_hold]);
        $fee = cents($this->order($uuid)->courier_fee);
        self::assertSame($before - $fee, (new Metrics())->share(7, 800)['net']);

        // A volta só conta depois que a loja confirma que recebeu.
        (new Orders())->issue($uuid, 'return', 1);
        self::assertSame($fee, $this->courier()->earnings()['today_cents']);
        self::assertSame('return', $this->courier()->closed()[0]->failure->goods);
        (new Orders())->issue($uuid, 'received', 1);
        self::assertSame($fee + intdiv($fee, 2), $this->courier()->earnings()['today_cents']);
        self::assertSame([], $this->courier()->closed());
        self::assertSame($before - $fee - intdiv($fee, 2), (new Metrics())->share(7, 800)['net']);
    }

    public function testStoreWaitsLikeTheCourierWhenTheProblemIsTheCustomer(): void
    {
        $uuid = $this->delivering();
        $this->courier()->act($uuid, 'issue', 'go_up');
        $this->refused('cannot_close', fn() => (new Orders())->issue($uuid, 'close', 1));
        $stamp = (new Orders())->stamp();
        $this->waitOver();
        self::assertNotSame($stamp, (new Orders())->stamp());
        (new Orders())->issue($uuid, 'close', 1);
        self::assertSame('failed', $this->issue($uuid)->status);
    }

    public function testStoreSilenceReleasesTheCourier(): void
    {
        $uuid = $this->noShow();
        self::assertSame('pending', $this->courier()->closed()[0]->failure->goods);
        $this->refused('invalid', fn() => $this->courier()->act($uuid, 'dismiss'));
        $this->db->exec('UPDATE delivery_issues SET closed_at = NOW() - INTERVAL 11 MINUTE');
        self::assertSame([], (new Orders())->returning());
        self::assertSame('discard', $this->courier()->closed()[0]->failure->goods);
        $this->refused('invalid', fn() => (new Orders())->issue($uuid, 'return', 1));
        $this->courier()->act($uuid, 'dismiss');
        self::assertSame([], $this->courier()->closed());
    }

    public function testUnsafeClosesAtOnceWithoutBlamingTheCustomer(): void
    {
        $uuid = $this->delivering();
        $this->courier()->act($uuid, 'issue', 'unsafe');
        $issue = $this->issue($uuid);
        self::assertSame(['failed', null, 'hunger', 0], [$issue->status, $issue->fault, $issue->paid_by, (int)$issue->customer_hold]);
        self::assertGreaterThan(0, cents($issue->earning));
        self::assertNull($this->order($uuid)->arrived_at);
    }

    public function testRightCodeStillDeliversAndClosesTheProblem(): void
    {
        $uuid = $this->delivering();
        $this->courier()->act($uuid, 'issue', 'no_code');
        $code = (new CustomerOrders(6))->find($uuid)->delivery_code;
        self::assertSame('completed', $this->courier()->advance($uuid, $code));
        self::assertSame('resolved', $this->issue($uuid)->status);
        self::assertSame(1, $this->courier()->earnings()['today']);
    }

    public function testTakenOrderWaitsForTheTeam(): void
    {
        $uuid = $this->delivering();
        $this->courier()->act($uuid, 'issue', 'took_order');
        $this->refused('cannot_close', fn() => $this->courier()->act($uuid, 'close'));
        $this->refused('cannot_close', fn() => (new Orders())->issue($uuid, 'close', 1));
        (new Orders())->handoff($uuid, 1, '', 'O cliente confirmou por telefone');
        self::assertSame(['completed', 'resolved'], [$this->order($uuid)->status, $this->issue($uuid)->status]);
    }

    public function testOnlyTheTeamCanBlameTheCourierAndThenHungerCoversTheStore(): void
    {
        $uuid = $this->noShow();
        $order = $this->order($uuid);
        $issues = new Issues($this->db);
        $this->refused('invalid', fn() => $issues->review($order, 'courier', false, '', 1));
        $issues->review($order, 'courier', false, 'Ele contou que foi ao endereço errado', 1);
        $issue = $this->issue($uuid);
        self::assertSame([0, null, cents($order->subtotal), 0], [cents($issue->earning), $issue->paid_by, cents($issue->store_cover), (int)$issue->customer_hold]);
        self::assertSame(0, $this->courier()->earnings()['today_cents']);
    }

    public function testCustomerFaultHoldsNewOrdersUntilTheTeamReleases(): void
    {
        $uuid = $this->noShow();
        $this->refused('delivery_hold', fn() => $this->place());
        $this->refused('delivery_hold', fn() => $this->place(['customer_phone' => '31988887777']));
        (new Issues($this->db))->review($this->order($uuid), 'customer', true, 'Conversamos por telefone', 1);
        self::assertNotSame('', $this->place());
    }

    public function testStoreTeamRideHasNoMoneyFromHunger(): void
    {
        $this->db->exec('INSERT INTO store_couriers (tenant_id, store_id, courier_id) SELECT tenant_id, id, 1 FROM stores WHERE id = 1');
        $uuid = $this->delivering([], 1, 'store');
        $this->courier()->act($uuid, 'issue', 'unsafe');
        self::assertSame([0, null], [cents($this->issue($uuid)->earning), $this->issue($uuid)->paid_by]);
        (new Orders())->issue($uuid, 'return', 1);
        self::assertSame(0, cents($this->issue($uuid)->return_fee));
        $ride = $this->api(4, Courier::class, 'rides')[1]['data']['closed'][0];
        self::assertNull($ride['result']['earning']);
        self::assertNull($ride['result']['return_fee']);
    }

    public function testFarFromTheAddressIsNotAnArrival(): void
    {
        $uuid = $this->delivering(['lat' => '-20.660000', 'lng' => '-43.786000']);
        $tracking = new Tracking($this->db);
        $tracking->record(1, -20.700000, -43.786000, 10);
        $this->refused('too_far', fn() => $this->courier()->act($uuid, 'arrive'));
        $this->refused('too_far', fn() => $this->courier()->act($uuid, 'issue', 'no_show'));
        $this->db->exec('DELETE FROM courier_positions');
        $tracking->record(1, -20.660500, -43.786000, 10);
        $this->courier()->act($uuid, 'arrive');
        self::assertNotNull($this->order($uuid)->arrived_at);
    }

    public function testWhoAcceptedADoorDeliveryKnewItAndCannotReportGoingUp(): void
    {
        $uuid = $this->place(['at_door' => '1']);
        $this->db->prepare("UPDATE orders SET status = 'ready', courier_called_at = NOW() - INTERVAL 1 HOUR WHERE uuid = :u")->execute(['u' => $uuid]);
        [, $r] = $this->api(4, Courier::class, 'rides');
        self::assertTrue($r['data']['available'][0]['at_door']);
        $this->db->exec("UPDATE orders SET status = 'delivering', courier_id = 1, delivering_at = NOW()");
        [, $r] = $this->api(4, Courier::class, 'rides');
        self::assertNotContains('go_up', array_column($r['data']['mine'][0]['issue_reasons'], 'key'));
        $this->refused('invalid', fn() => $this->courier()->act($uuid, 'issue', 'go_up'));
    }

    public function testApiShowsBothSidesWithoutLeakingPersonalData(): void
    {
        $uuid = $this->delivering();
        self::assertSame(422, $this->api(6, Customer::class, 'coming', [], ['id' => $uuid])[0]);
        [$status, $r] = $this->api(4, Courier::class, 'act', ['reason' => 'go_up'], ['id' => $uuid, 'action' => 'issue']);
        self::assertSame(200, $status, json_encode($r));
        self::assertSame(['go_up', 2, false], [$r['data']['ride']['issue']['reason'], $r['data']['ride']['issue']['calls_needed'], $r['data']['ride']['issue']['can_close']]);

        [, $r] = $this->api(6, Customer::class, 'coming', [], ['id' => $uuid]);
        self::assertNotNull($r['data']['arrival']['coming_at']);
        self::assertSame('A entrega é na portaria ou no portão. Pode descer?', $r['data']['arrival']['message']);
        self::assertArrayNotHasKey('courier_phone', $r['data']);

        $this->waitOver();
        $this->api(4, Courier::class, 'act', [], ['id' => $uuid, 'action' => 'call']);
        $this->api(4, Courier::class, 'act', [], ['id' => $uuid, 'action' => 'call']);
        [$status, $r] = $this->api(4, Courier::class, 'act', [], ['id' => $uuid, 'action' => 'close']);
        self::assertSame(200, $status);
        self::assertSame(['cancelled', 'pending'], [$r['data']['status'], $r['data']['ride']['result']['goods']]);
        self::assertSame([null, null, 'Cliente em Centro'], [$r['data']['ride']['customer']['phone'], $r['data']['ride']['customer']['address'], $r['data']['ride']['customer']['name']]);

        [, $r] = $this->api(6, Customer::class, 'show', [], ['id' => $uuid]);
        self::assertSame([true, 'Não entregue', null], [$r['data']['failed'], $r['data']['label'], $r['data']['arrival']]);
        [$status, $r] = $this->api(6, Customer::class, 'place', ['store' => 'loja-a', 'type' => 'pickup', 'items' => [['id' => '00000001-0000-4000-8000-000000000000', 'qty' => 1]], 'customer_name' => 'Cliente', 'customer_phone' => '31999990000', 'payment_method' => 'pix']);
        self::assertSame([422, 'delivery_hold'], [$status, $r['error']['code']]);
    }

    public function testCustomerSaysComingEvenWithoutAProblem(): void
    {
        $uuid = $this->delivering();
        $this->courier()->act($uuid, 'arrive');
        [$status, $r] = $this->api(6, Customer::class, 'coming', [], ['id' => $uuid]);
        self::assertSame(200, $status);
        self::assertNotNull($r['data']['arrival']['coming_at']);
        $ride = $this->api(4, Courier::class, 'rides')[1]['data']['mine'][0];
        self::assertNotNull($ride['customer_coming_at']);
        self::assertNull($ride['issue']);
        $this->courier()->act($uuid, 'issue', 'no_code');
        self::assertNotNull($this->api(4, Courier::class, 'rides')[1]['data']['mine'][0]['issue']['customer_coming_at']);
    }

    public function testRatingIsOnceAndNeverReachesTheCustomer(): void
    {
        $uuid = $this->delivering();
        $this->refused('invalid', fn() => $this->courier()->act($uuid, 'rate', 'rude', 1));
        $this->courier()->advance($uuid, (new CustomerOrders(6))->find($uuid)->delivery_code);
        [, $r] = $this->api(4, Courier::class, 'done');
        self::assertNotEmpty($r['data'][0]['rate']['reasons']);
        [, $r] = $this->api(4, Courier::class, 'act', ['rating' => 1, 'reason' => 'rude'], ['id' => $uuid, 'action' => 'rate']);
        self::assertNull($r['data']['ride']['rate']);
        $this->refused('invalid', fn() => $this->courier()->act($uuid, 'rate', '', 5));
        self::assertNull($this->api(6, Customer::class, 'show', [], ['id' => $uuid])[1]['data']['rating']);
    }

    public function testReportsOfThreeCouriersAskForATalkAndNothingElse(): void
    {
        $ratings = new CustomerRatings($this->db);
        $this->db->exec("INSERT INTO users (uuid, name, email, password) VALUES (UUID(), 'Terceiro', 'terceiro@teste.lab', '')");
        $this->db->exec("INSERT INTO couriers (user_id, status) VALUES (LAST_INSERT_ID(), 'approved')");
        $third = (int)$this->db->lastInsertId();
        try {
            foreach ([1, 1, 2, $third] as $i => $courier) {
                self::assertSame([], $ratings->toTalk(), 'relato ' . $i);
                $uuid = $this->delivering([], $courier);
                $this->db->prepare("UPDATE orders SET status = 'completed', completed_at = NOW() WHERE uuid = :u")->execute(['u' => $uuid]);
                $ratings->rate($this->order($uuid), $courier, 1, 'rude');
            }
            self::assertSame(3, (int)$ratings->toTalk()[0]->couriers);
            self::assertSame('active', User::findById(6)->status);
            $ratings->talked(6, 'Conversamos', 1);
            self::assertSame([], $ratings->toTalk());
        } finally {
            $this->db->exec('DELETE FROM orders');
            $this->db->exec("DELETE FROM users WHERE email = 'terceiro@teste.lab'");
        }
    }

    public function testAddressKeepsTheDoorChoice(): void
    {
        $address = ['label' => 'Casa', 'street' => 'Rua A', 'number' => '1', 'district' => 'Centro', 'city' => 'Lafaiete', 'state' => 'MG', 'at_door' => true];
        [, $r] = $this->api(6, Customer::class, 'addAddress', $address);
        self::assertTrue($r['data'][0]['at_door'], json_encode($r));
        [, $r] = $this->api(6, Customer::class, 'editAddress', ['at_door' => '0'] + $address, ['id' => (string)$r['data'][0]['id']]);
        self::assertFalse($r['data'][0]['at_door']);
    }
}
