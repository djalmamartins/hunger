<?php

declare(strict_types=1);

namespace Tests\integration;

use PDO;
use PHPUnit\Framework\TestCase;
use Source\Catalog\Stores;
use Source\Core\Connect;
use Source\Delivery\CourierDesk;
use Source\Delivery\Dispatch;
use Source\Delivery\Tracking;
use Source\Models\User;
use Source\Orders\Checkout;
use Source\Orders\OrderError;
use Source\Orders\Orders;
use Source\Tenancy\TenantContext;

/** Quem recebe a corrida: o disponível mais perto da loja, um de cada vez, e depois todos. */
final class DispatchTest extends TestCase
{
    private PDO $db;
    private string $uuid;
    private CourierDesk $near;
    private CourierDesk $far;

    protected function setUp(): void
    {
        $this->db = Connect::getInstance();
        $_SESSION = [];
        $this->db->exec('DELETE FROM orders');
        $this->db->exec('DELETE FROM courier_positions');
        $this->db->exec("UPDATE couriers SET is_online = 1, status = 'approved' WHERE id IN (1, 2)");
        $this->db->exec('UPDATE stores SET lat = -20.66, lng = -43.786 WHERE id = 1');
        $this->uuid = (new Checkout())->place((new Stores())->bySlug('loja-a'), ['type' => 'delivery', 'items' => [['id' => '00000001-0000-4000-8000-000000000000', 'qty' => 1]], 'customer_name' => 'Maria Real',
            'customer_phone' => '31900000000', 'street' => 'Rua A', 'address_number' => '1', 'district' => 'Centro', 'payment_method' => 'pix'], 6);
        $this->db->exec("UPDATE orders SET status = 'ready', courier_called_at = NOW()");
        // O mais perto é o de número maior, para a ordem do cadastro não acertar por acaso.
        [$this->far, $this->near] = [CourierDesk::forUser(4), CourierDesk::forUser(5)];
    }

    protected function tearDown(): void
    {
        $this->db->exec('UPDATE stores SET lat = NULL, lng = NULL');
        $this->db->exec('DELETE FROM courier_positions');
        $this->db->exec("UPDATE couriers SET is_online = 1, status = 'approved' WHERE id IN (1, 2)");
        $this->db->exec('DELETE FROM orders');
    }

    private function locate(): void
    {
        (new Tracking($this->db))->record(1, -20.70, -43.786, 10);
        (new Tracking($this->db))->record(2, -20.661, -43.786, 10);
    }

    private function wait(int $seconds): void
    {
        $this->db->exec("UPDATE courier_offers SET offered_at = offered_at - INTERVAL {$seconds} SECOND");
    }

    private function state(): array
    {
        return array_values((new Dispatch($this->db))->states($this->db->query('SELECT * FROM orders')->fetchAll()))[0];
    }

    public function testNearestIsCalledFirstThenTheNextThenEveryone(): void
    {
        $this->locate();
        self::assertSame([], $this->far->available(), 'a leitura do mais longe já oferece ao mais perto');
        self::assertCount(1, $this->near->available());
        self::assertEqualsWithDelta(Dispatch::OFFER_SECONDS, $this->near->available()[0]->offer_seconds, 2);
        self::assertSame(['offered', 2], [$this->state()['state'], $this->state()['courier_id']]);
        try {
            $this->far->accept($this->uuid);
            self::fail('Aceitou fora da vez.');
        } catch (OrderError) {
            self::assertNull($this->db->query('SELECT courier_id FROM orders')->fetchColumn());
        }

        $this->wait(Dispatch::OFFER_SECONDS);
        self::assertSame([], $this->near->available(), 'não respondeu: passou a vez');
        self::assertCount(1, $this->far->available());
        $this->wait(Dispatch::OFFER_SECONDS);
        self::assertSame('unanswered', $this->state()['state']);
        self::assertCount(1, $this->near->available(), 'aberta para todos, inclusive quem deixou passar');
        self::assertNull($this->far->available()[0]->offer_seconds);
        $this->near->accept($this->uuid);
        self::assertSame(2, (int)$this->db->query('SELECT courier_id FROM orders')->fetchColumn());
        self::assertSame(0, (int)$this->db->query('SELECT COUNT(*) FROM courier_offers')->fetchColumn());
    }

    public function testStoreBoardShowsWhoIsBeingCalledAndReloadsWhenTheTurnMoves(): void
    {
        $this->locate();
        TenantContext::reset();
        TenantContext::boot(User::findById(1));
        $orders = new Orders();
        $first = $orders->stamp();
        self::assertSame($first, $orders->stamp(), 'sem mudança, o painel não recarrega');
        self::assertSame(['offered', 2], [($c = $orders->board()[0]->call)['state'], $c['courier_id']]);
        $this->wait(Dispatch::OFFER_SECONDS);
        self::assertNotSame($first, $second = $orders->stamp());
        self::assertSame(1, $orders->board()[0]->call['courier_id']);
        $this->wait(Dispatch::OFFER_SECONDS);
        self::assertNotSame($second, $orders->stamp());
        self::assertSame('unanswered', $orders->board()[0]->call['state']);
        TenantContext::reset();
    }

    public function testRefusalAndGoingOfflinePassTheTurnAtOnce(): void
    {
        $this->locate();
        $this->near->available();
        $this->near->refuse($this->uuid);
        self::assertSame(1, $this->state()['courier_id']);
        $this->far->setOnline(false);
        self::assertSame('unanswered', $this->state()['state']);
        self::assertSame([], $this->near->available(), 'quem recusou não recebe de novo');
    }

    public function testWithoutPointsEveryoneInTheCitySeesTheRide(): void
    {
        self::assertSame('open', $this->state()['state'], 'ninguém com posição');
        self::assertCount(1, $this->near->available());
        // Aberta fica aberta: alguém que chega depois não tira a corrida dos outros.
        $this->locate();
        self::assertCount(1, $this->far->available());

        $this->db->exec('DELETE FROM courier_offers');
        $this->db->exec('UPDATE stores SET lat = NULL, lng = NULL');
        self::assertSame('open', $this->state()['state'], 'loja sem ponto');
        self::assertSame(0, (int)$this->db->query('SELECT COUNT(*) FROM courier_offers')->fetchColumn());
    }

    public function testPositionIsKeptOnlyWhileAvailable(): void
    {
        $this->locate();
        $count = fn(): int => (int)$this->db->query('SELECT COUNT(*) FROM courier_positions')->fetchColumn();
        self::assertSame(2, $count());
        $this->near->setOnline(false);
        self::assertSame(1, $count());
        try {
            (new Tracking($this->db))->record(2, -20.661, -43.786, 10);
            self::fail('Gravou a posição de quem está indisponível.');
        } catch (OrderError) {
            self::assertSame(1, $count());
        }
        // Aplicativo fechado sem ficar indisponível: a posição velha não vale para a escolha e é apagada.
        $this->db->exec('UPDATE courier_positions SET recorded_at = NOW() - INTERVAL 11 MINUTE');
        self::assertSame('open', $this->state()['state']);
        $this->near->setOnline(true);
        (new Tracking($this->db))->record(2, -20.661, -43.786, 10);
        self::assertSame(1, $count());
    }
}
