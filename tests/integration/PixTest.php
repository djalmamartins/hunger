<?php

declare(strict_types=1);

namespace Tests\integration;

use PDO;
use PHPUnit\Framework\TestCase;
use Source\Api\TokenAuth;
use Source\Catalog\StoreAdmin;
use Source\Catalog\Stores;
use Source\Controllers\Api\V1\Api;
use Source\Controllers\Api\V1\Customer;
use Source\Controllers\Api\V1\Endpoint;
use Source\Core\Connect;
use Source\Delivery\CourierDesk;
use Source\Delivery\Issues;
use Source\Models\User;
use Source\Orders\Checkout;
use Source\Orders\Metrics;
use Source\Orders\OrderError;
use Source\Orders\Orders;
use Source\Orders\PixPayments;
use Source\Orders\Status;
use Source\Platform\Business;
use Source\Services\SessionRevocation;
use Source\Support\ValidationError;
use Source\Tenancy\TenantContext;

/** Pix pago no aplicativo: só a loja diz que o dinheiro caiu, ninguém cobra duas vezes e dinheiro de pedido cancelado volta. */
final class PixTest extends TestCase
{
    private const KEY = '123e4567-e12b-12d1-a456-426655440000';
    private PDO $db;

    protected function setUp(): void
    {
        $this->db = Connect::getInstance();
        $_SESSION = [];
        $this->clean();
        $this->db->exec("UPDATE stores SET pix_key_type = 'random', pix_key = '" . self::KEY . "', pix_name = 'LOJA A' WHERE id = 1");
        $this->db->exec('UPDATE couriers SET is_online = 1');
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
        foreach (['orders', 'api_tokens', 'user_session_revocations'] as $table) {
            $this->db->exec('DELETE FROM ' . $table);
        }
        SessionRevocation::clearCache();
        $this->db->exec('UPDATE stores SET pix_key_type = NULL, pix_key = NULL, pix_name = NULL');
        $this->db->exec('UPDATE tenants SET commission_percent = NULL');
    }

    private function place(array $over = [], string $channel = 'app', string $store = 'loja-a'): string
    {
        return (new Checkout())->place((new Stores())->bySlug($store), $over + ['type' => 'delivery', 'items' => [['id' => '00000001-0000-4000-8000-000000000000', 'qty' => 1]], 'customer_name' => 'Cliente',
            'customer_phone' => '31999990000', 'street' => 'Rua A', 'address_number' => '1', 'district' => 'Centro', 'payment_method' => 'pix_online'], 6, $channel);
    }

    private function find(string $uuid): object
    {
        return (new Orders())->find($uuid);
    }

    private function pix(): PixPayments
    {
        return new PixPayments($this->db);
    }

    private function refused(callable $do): string
    {
        try {
            $do();
        } catch (OrderError | ValidationError $e) {
            return $e->getMessage();
        }
        self::fail('Era para recusar.');
    }

    /** Pago e já na rua com o entregador 1. */
    private function delivering(string $pool = 'hunger'): string
    {
        $uuid = $this->place();
        (new Orders())->pix($uuid, 'confirm', 1);
        $this->db->prepare("UPDATE orders SET status = 'delivering', courier_id = 1, courier_pool = :p, delivering_at = NOW() WHERE uuid = :u")->execute(['p' => $pool, 'u' => $uuid]);
        return $uuid;
    }

    private function noShow(): string
    {
        $uuid = $this->delivering();
        $desk = CourierDesk::forUser(4);
        $desk->act($uuid, 'issue', 'no_show');
        $this->db->exec('UPDATE delivery_issues SET wait_until = NOW() - INTERVAL 1 SECOND');
        $desk->act($uuid, 'call');
        $desk->act($uuid, 'call');
        $desk->act($uuid, 'close');
        return $uuid;
    }

    private function issue(string $uuid): object
    {
        return (new Issues($this->db))->failed([$this->find($uuid)])[(int)$this->find($uuid)->id];
    }

    /** @return array{0:int,1:array} */
    private function api(string $action, array $body = [], array $path = [], string $class = Customer::class): array
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . (new TokenAuth())->issue(User::findById(6), 'teste');
        Endpoint::$body = $body;
        ob_start();
        (new $class())->{$action}($path);
        return [http_response_code(), json_decode((string)ob_get_clean(), true)];
    }

    public function testOnlyTheAppOffersItAndOnlyWithAKey(): void
    {
        self::assertStringContainsString('não recebe Pix', $this->refused(fn() => $this->place([], 'site')));
        self::assertContains('pix_online', array_column($this->api('store', [], ['slug' => 'loja-a'], Api::class)[1]['data']['payments'], 'key'));
        self::assertNotContains('pix_online', array_column($this->api('store', [], ['slug' => 'loja-b'], Api::class)[1]['data']['payments'], 'key'));
        $this->db->exec('UPDATE stores SET pix_key = NULL');
        self::assertStringContainsString('não recebe Pix', $this->refused(fn() => $this->place()));
    }

    public function testCodeCarriesTheOrderTotalAndDisappearsWhenPaid(): void
    {
        $uuid = $this->place();
        [$status, $r] = $this->api('show', [], ['id' => $uuid]);
        self::assertSame(200, $status);
        self::assertSame('waiting', $r['data']['pix']['state']);
        self::assertStringContainsString('540531.00', $r['data']['pix']['code']); // 25 + entrega 6
        self::assertStringContainsString(self::KEY, $r['data']['pix']['code']);
        (new Orders())->pix($uuid, 'confirm', 1);
        $r = $this->api('show', [], ['id' => $uuid])[1];
        self::assertSame(['paid', null, 'confirmed'], [$r['data']['pix']['state'], $r['data']['pix']['code'], $r['data']['status']]);
    }

    public function testCustomerWordIsNotPayment(): void
    {
        $uuid = $this->place();
        $r = $this->api('paid', [], ['id' => $uuid])[1];
        self::assertSame(['checking', 'new'], [$r['data']['pix']['state'], $r['data']['status']]);
        self::assertSame('pending', $this->find($uuid)->payment_status);
        self::assertStringContainsString('Pix caiu', $this->refused(fn() => (new Orders())->move($uuid, 'confirmed', 1)));
        (new Orders())->pix($uuid, 'confirm', 1);
        $order = $this->find($uuid);
        self::assertSame(['confirmed', 'paid', 'pix_online'], [$order->status, $order->payment_status, $order->received_method]);
        self::assertStringContainsString('já foi resolvido', $this->refused(fn() => (new Orders())->pix($uuid, 'confirm', 1)));
    }

    public function testAnotherStoreCannotConfirm(): void
    {
        $uuid = $this->place();
        TenantContext::reset();
        $_SESSION = [];
        TenantContext::boot(User::findById(2));
        self::assertSame('Pedido não encontrado.', $this->refused(fn() => (new Orders())->pix($uuid, 'confirm', 2)));
    }

    public function testUnpaidOrderExpiresButNotAfterTheCustomerSpeaks(): void
    {
        [$quiet, $spoke] = [$this->place(), $this->place()];
        $this->pix()->claim($this->find($spoke));
        $this->db->exec('UPDATE order_payments SET expires_at = NOW() - INTERVAL 1 SECOND');
        (new Orders())->board();
        self::assertSame(['cancelled', 'lapsed'], [$this->find($quiet)->status, $this->find($quiet)->pix->state]);
        self::assertSame(['new', 'checking'], [$this->find($spoke)->status, $this->find($spoke)->pix->state]);
        // Pagou e só avisou depois: a loja confere, e o dinheiro volta.
        $this->pix()->claim($this->find($quiet));
        self::assertSame([$quiet], array_column((new Orders())->refunds(), 'uuid'));
        (new Orders())->pix($quiet, 'confirm', 1);
        self::assertSame(['cancelled', 'due'], [$this->find($quiet)->status, $this->find($quiet)->pix->state]);
        (new Orders())->pix($quiet, 'refunded', 1);
        self::assertSame('done', $this->find($quiet)->pix->state);
        self::assertSame([], (new Orders())->refunds());
    }

    public function testCancelledAfterPaidOwesTheMoneyBack(): void
    {
        $uuid = $this->place();
        (new Orders())->pix($uuid, 'confirm', 1);
        (new Orders())->move($uuid, 'cancelled', 1, 'Acabou o pão');
        self::assertSame('due', $this->find($uuid)->pix->state);
        self::assertSame([3100, 1], [(new Metrics())->pix(30, 800)['refunds'], (new Metrics())->pix(30, 800)['refunds_n']]);
        self::assertSame('0.00', (string)(new Metrics())->period(7)['sum']->received);
    }

    public function testCustomerCancelsAfterSayingItWasPaid(): void
    {
        $uuid = $this->place();
        $this->api('paid', [], ['id' => $uuid]);
        self::assertSame('check', $this->api('cancel', [], ['id' => $uuid])[1]['data']['pix']['state']);
        (new Orders())->pix($uuid, 'missing', 1);
        self::assertSame('not_found', $this->find($uuid)->pix->state);
    }

    public function testCourierNeverChargesAPaidOrder(): void
    {
        $uuid = $this->delivering();
        $desk = CourierDesk::forUser(4);
        self::assertNotContains('no_payment', array_column($desk->mine()[0]->issue_reasons, 'key'));
        self::assertStringContainsString('já está pago', $this->refused(fn() => $desk->act($uuid, 'issue', 'no_payment')));
        $code = (new \Source\Orders\Handoff($this->db))->customerCode($this->find($uuid));
        self::assertStringContainsString('Código incorreto', $this->refused(fn() => $desk->advance($uuid, $code === '0000' ? '1111' : '0000', 'cash')));
        $desk->advance($uuid, $code, 'cash');
        self::assertSame(['completed', 'pix_online'], [$this->find($uuid)->status, $this->find($uuid)->received_method]);
    }

    public function testInPersonOrderIsNeverMarkedAsOnline(): void
    {
        $uuid = $this->place(['payment_method' => 'cash', 'type' => 'pickup']);
        $this->db->prepare("UPDATE orders SET status = 'ready' WHERE uuid = :u")->execute(['u' => $uuid]);
        $order = $this->find($uuid);
        $handoff = new \Source\Orders\Handoff($this->db);
        self::assertStringContainsString('como o pagamento', $this->refused(fn() => $handoff->confirm($order, $handoff->customerCode($order), 1, 'pix_online')));
    }

    public function testStoreOwesCommissionAndCourierFee(): void
    {
        $this->db->exec('UPDATE tenants SET commission_percent = 8 WHERE id = 1');
        $uuid = $this->delivering();
        CourierDesk::forUser(4)->advance($uuid, (new \Source\Orders\Handoff($this->db))->customerCode($this->find($uuid)));
        $pix = (new Metrics())->pix(30, 800);
        self::assertSame([3100, 200, 600, 800], [$pix['total'], $pix['commission'], $pix['couriers'], $pix['owed']]);
        self::assertSame(800, (new Business())->report()['companies'][1]->pix);
    }

    public function testPersonDecidesTheRefundWhenTheCustomerFails(): void
    {
        $uuid = $this->noShow();
        self::assertSame(['review', 'store', 0], [$this->find($uuid)->pix->state, $this->issue($uuid)->paid_by, (int)$this->issue($uuid)->customer_hold]);
        self::assertSame([], (new Orders())->refunds());
        self::assertStringContainsString('motivo', $this->refused(fn() => $this->pix()->decide($this->find($uuid), false, ' ', 1)));
        $this->pix()->decide($this->find($uuid), false, 'Esperamos 10 minutos.', 1);
        self::assertStringContainsString('Esperamos 10 minutos.', PixPayments::message($this->find($uuid), 'Loja A'));
        // O cliente contestou.
        $this->pix()->decide($this->find($uuid), true, 'O interfone estava quebrado.', 1);
        // Volta sem a taxa de entrega, que paga o entregador: a loja não ganha nem perde.
        self::assertSame(['due', '25.00', 'store'], [$this->find($uuid)->pix->state, $this->find($uuid)->pix->refund_amount, $this->issue($uuid)->paid_by]);
        self::assertStringContainsString('taxa de entrega de ' . money(600), PixPayments::message($this->find($uuid), 'Loja A'));
        self::assertSame([2500, 0], [(new Metrics())->pix(30, 800)['refunds'], (new Metrics())->share(30, 800)['failed']]);
        (new Issues($this->db))->review($this->find($uuid), 'store', false, 'A loja mandou o endereço errado.', 1);
        self::assertSame(['due', '31.00'], [$this->find($uuid)->pix->state, $this->find($uuid)->pix->refund_amount]);
    }

    public function testUnsafeDeliveryRefundsEverything(): void
    {
        $uuid = $this->delivering();
        CourierDesk::forUser(4)->act($uuid, 'issue', 'unsafe');
        $this->pix()->decide($this->find($uuid), true, 'Sem culpa do cliente.', 1);
        self::assertSame(['31.00', 'hunger'], [$this->find($uuid)->pix->refund_amount, $this->issue($uuid)->paid_by]);
    }

    public function testFreeDeliveryHasNoFeeToKeep(): void
    {
        $uuid = $this->noShow();
        // Cupom de entrega grátis: a taxa continua no pedido, com desconto do mesmo valor.
        $this->db->exec('UPDATE orders SET free_delivery = 1, discount = delivery_fee, total = 25');
        $this->db->exec('UPDATE order_payments SET amount = 25');
        $this->pix()->decide($this->find($uuid), true, 'O interfone estava quebrado.', 1);
        self::assertSame(['25.00', 'store'], [$this->find($uuid)->pix->refund_amount, $this->issue($uuid)->paid_by]);
        self::assertStringNotContainsString('taxa de entrega', PixPayments::message($this->find($uuid), 'Loja A'));
    }

    public function testRefundFollowsTheFault(): void
    {
        $uuid = $this->noShow();
        $issues = new Issues($this->db);
        $issues->review($this->find($uuid), 'courier', false, 'O entregador contou que errou a rua.', 1);
        self::assertSame(['due', '25.00'], [$this->find($uuid)->pix->state, $this->issue($uuid)->store_cover]);
        $issues->review($this->find($uuid), 'customer', false, 'Vimos de novo.', 1);
        self::assertSame(['review', 'store'], [$this->find($uuid)->pix->state, $this->issue($uuid)->paid_by]);
        $issues->review($this->find($uuid), 'store', false, 'A loja errou o endereço.', 1);
        self::assertSame(['due', 'store'], [$this->find($uuid)->pix->state, $this->issue($uuid)->paid_by]);
        (new Orders())->pix($uuid, 'refunded', 1);
        $issues->review($this->find($uuid), 'customer', false, 'Mudou depois de devolvido.', 1);
        self::assertSame('done', $this->find($uuid)->pix->state);
    }

    public function testHeldCustomerCanStillPayBefore(): void
    {
        $uuid = $this->place(['payment_method' => 'pix']);
        $this->db->prepare("INSERT INTO delivery_issues (tenant_id, store_id, order_id, reason, status, customer_hold) SELECT 1, 1, id, 'no_show', 'failed', 1 FROM orders WHERE uuid = :u")->execute(['u' => $uuid]);
        self::assertStringContainsString('pague por Pix no aplicativo', $this->refused(fn() => $this->place(['payment_method' => 'cash'])));
        self::assertSame(Status::NEW, $this->find($this->place())->status);
    }

    public function testStoreKeyIsCheckedAndMaskedInTheLog(): void
    {
        $admin = new StoreAdmin();
        $data = (array)$admin->store() + ['price_level' => 2];
        self::assertStringContainsString('não confere', $this->refused(fn() => $admin->saveStore(['pix_key_type' => 'cpf', 'pix_key' => '111.111.111-11', 'pix_name' => 'X'] + $data)));
        self::assertStringContainsString('nome de quem recebe', $this->refused(fn() => $admin->saveStore(['pix_key_type' => 'cpf', 'pix_key' => '529.982.247-25', 'pix_name' => ''] + $data)));
        $admin->saveStore(['pix_key_type' => 'cpf', 'pix_key' => '529.982.247-25', 'pix_name' => 'José da Padaria'] + $data);
        self::assertSame(['52998224725', 'JOSE DA PADARIA'], [$admin->store()->pix_key, $admin->store()->pix_name]);
        self::assertGreaterThan(0, (int)$this->db->query("SELECT COUNT(*) FROM system_audit_logs WHERE context_json LIKE '%4725%'")->fetchColumn());
        self::assertSame(0, (int)$this->db->query("SELECT COUNT(*) FROM system_audit_logs WHERE context_json LIKE '%52998224725%'")->fetchColumn());
        $admin->saveStore(['pix_key' => ''] + $data);
        self::assertNull($admin->store()->pix_key);
    }
}
