<?php

declare(strict_types=1);

namespace Tests\integration;

use PHPUnit\Framework\TestCase;
use Source\Api\TokenAuth;
use Source\Catalog\Cities;
use Source\Controllers\Api\V1\Account;
use Source\Controllers\Api\V1\Api;
use Source\Controllers\Api\V1\Courier;
use Source\Controllers\Api\V1\Customer;
use Source\Controllers\Api\V1\Endpoint;
use Source\Core\Connect;
use Source\Delivery\CourierSignup;
use Source\Delivery\Directions;
use Source\Delivery\Membership;
use Source\Models\User;
use Source\Orders\Handoff;
use Source\Services\SessionRevocation;
use Source\Support\ValidationError;
use Source\Support\Zipcode;

/** API dos aplicativos: token, pedido do próprio cliente, inscrição do entregador e exclusão de conta. */
final class ApiTest extends TestCase
{
    private const CPF = '52998224725';

    protected function setUp(): void
    {
        $db = Connect::getInstance();
        $db->exec('DELETE FROM orders');
        $db->exec('DELETE FROM api_tokens');
        $db->exec('DELETE FROM auth_throttle_events');
        $db->exec('DELETE FROM user_session_revocations');
        $db->exec('DELETE FROM users WHERE id > 6');
        $db->exec('DELETE FROM courier_positions');
        $db->exec('UPDATE couriers SET is_online = 1 WHERE id IN (1, 2)');
        SessionRevocation::clearCache();
        $_SESSION = [];
        $_SERVER['HTTP_AUTHORIZATION'] = '';
    }

    protected function tearDown(): void
    {
        Endpoint::$body = null;
        Zipcode::$fetch = null;
        Directions::$fetch = null;
        unset($_SERVER['HTTP_AUTHORIZATION']);
    }

    /** @return array{0:int,1:array} */
    private function call(string $class, string $action, array $body = [], array $path = []): array
    {
        Endpoint::$body = $body;
        ob_start();
        (new $class())->{$action}($path);
        return [http_response_code(), json_decode((string)ob_get_clean(), true)];
    }

    private function signIn(int $userId): void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . (new TokenAuth())->issue(User::findById($userId), 'teste');
    }

    private function register(): array
    {
        [$status, $r] = $this->call(Account::class, 'register', ['name' => 'Nova Pessoa', 'email' => 'nova@teste.lab', 'phone' => '31999990000', 'password' => 'Girafa-azul-93', 'terms' => true]);
        self::assertSame(201, $status, json_encode($r));
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $r['data']['token'];
        return $r['data'];
    }

    private function order(array $over = []): array
    {
        return $over + ['store' => 'loja-a', 'type' => 'delivery', 'items' => [['id' => '00000001-0000-4000-8000-000000000000', 'qty' => 1]], 'customer_name' => 'Nova Pessoa', 'customer_phone' => '31999990000',
            'street' => 'Rua A', 'address_number' => '1', 'district' => 'Centro', 'payment_method' => 'pix', 'total' => 1];
    }

    public function testTokenIsStoredOnlyAsHashAndLogoutKillsIt(): void
    {
        $token = $this->register()['token'];
        $stored = Connect::getInstance()->query('SELECT token_hash FROM api_tokens')->fetchColumn();
        self::assertSame(hash('sha256', $token), $stored);
        self::assertSame(200, $this->call(Account::class, 'show')[0]);
        $this->call(Account::class, 'logout');
        self::assertSame(401, $this->call(Account::class, 'show')[0]);
    }

    public function testGlobalLogoutAndExpiryInvalidateTheToken(): void
    {
        $this->signIn(6);
        self::assertSame(200, $this->call(Account::class, 'show')[0]);
        Connect::getInstance()->exec('UPDATE api_tokens SET expires_at = NOW() - INTERVAL 1 MINUTE');
        self::assertSame(401, $this->call(Account::class, 'show')[0]);
        $this->signIn(6);
        (new SessionRevocation())->revokeAll(6, SessionRevocation::nowMs() + 5);
        self::assertSame(401, $this->call(Account::class, 'show')[0]);
    }

    public function testWrongPasswordIsBlockedAfterSixTries(): void
    {
        $this->register();
        for ($i = 0; $i < 6; $i++) {
            self::assertSame(401, $this->call(Account::class, 'login', ['email' => 'nova@teste.lab', 'password' => 'errada'])[0]);
        }
        self::assertSame(429, $this->call(Account::class, 'login', ['email' => 'nova@teste.lab', 'password' => 'Girafa-azul-93'])[0]);
    }

    public function testChallengeTokenDoesNotOpenTheAccount(): void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . (new TokenAuth())->issue(User::findById(6), 'teste', 'challenge');
        self::assertSame(401, $this->call(Account::class, 'show')[0]);
    }

    public function testCustomerOrdersSeesOnlyOwnAndCancelsOnlyWhileNew(): void
    {
        $this->register();
        [$status, $r] = $this->call(Customer::class, 'place', $this->order());
        self::assertSame(201, $status, json_encode($r));
        self::assertSame(3100, $r['data']['total']); // promoção 25 + entrega 6, nunca o total enviado
        $id = $r['data']['id'];
        self::assertSame('app', Connect::getInstance()->query('SELECT channel FROM orders')->fetchColumn());

        $mine = $_SERVER['HTTP_AUTHORIZATION'];
        $this->signIn(6);
        self::assertSame(404, $this->call(Customer::class, 'show', [], ['id' => $id])[0]);
        self::assertSame(404, $this->call(Customer::class, 'cancel', [], ['id' => $id])[0]);

        $_SERVER['HTTP_AUTHORIZATION'] = $mine;
        Connect::getInstance()->exec("UPDATE orders SET status = 'confirmed'");
        self::assertSame(422, $this->call(Customer::class, 'cancel', [], ['id' => $id])[0]);
        Connect::getInstance()->exec("UPDATE orders SET status = 'new'");
        self::assertSame('cancelled', $this->call(Customer::class, 'cancel', [], ['id' => $id])[1]['data']['status']);
    }

    public function testAddressIsEditedOnlyByItsOwnerAndDoesNotTouchOldOrders(): void
    {
        $address = ['street' => 'Rua A', 'number' => '1', 'district' => 'Centro', 'city' => 'LAFAIETE', 'state' => 'mg', 'lat' => -20.660123, 'lng' => -43.786];
        $this->register();
        [$status, $r] = $this->call(Customer::class, 'addAddress', $address);
        self::assertSame(201, $status, json_encode($r));
        self::assertSame(['lat' => -20.660123, 'lng' => -43.786], $r['data'][0]['point']);
        $id = $r['data'][0]['id'];
        $this->call(Customer::class, 'place', $this->order());

        $edited = $this->call(Customer::class, 'editAddress', ['number' => '20', 'label' => 'Trabalho', 'lat' => 95, 'lng' => 0] + $address, ['id' => $id]);
        self::assertSame(200, $edited[0]);
        self::assertCount(1, $edited[1]['data']);
        self::assertSame(['20', 'Trabalho', 'MG', null], [$edited[1]['data'][0]['number'], $edited[1]['data'][0]['label'], $edited[1]['data'][0]['state'], $edited[1]['data'][0]['point']]);
        self::assertSame(422, $this->call(Customer::class, 'editAddress', ['street' => ''] + $address, ['id' => $id])[0]);
        self::assertSame('1', Connect::getInstance()->query('SELECT address_number FROM orders')->fetchColumn());

        $this->signIn(6);
        self::assertSame(404, $this->call(Customer::class, 'editAddress', $address, ['id' => $id])[0]);
    }

    public function testZipcodeFillsTheAddressAndTellsWhetherTheCityIsServed(): void
    {
        $answers = [];
        Zipcode::$fetch = static function (string $url) use (&$answers): ?array {
            return str_contains($url, 'viacep') ? $answers[0] : $answers[1];
        };
        $look = fn(string $zip = '36400-000'): array => $this->call(Api::class, 'zipcode', [], ['zipcode' => $zip]);

        $answers = [[200, '{"logradouro":"Rua Tiradentes","bairro":"Centro","localidade":"Lafaiete","uf":"MG"}'], null];
        self::assertSame([200, ['street' => 'Rua Tiradentes', 'district' => 'Centro', 'city' => 'Lafaiete', 'state' => 'MG', 'served' => true]], [($r = $look())[0], $r[1]['data']]);
        // ViaCEP fora do ar: a BrasilAPI responde. Cidade sem loja publicada não é atendida.
        $answers = [null, [200, '{"street":null,"neighborhood":null,"city":"Ouro Preto","state":"MG"}']];
        self::assertSame(['street' => '', 'district' => '', 'city' => 'Ouro Preto', 'state' => 'MG', 'served' => false], $look()[1]['data']);
        $answers = [[200, '{"erro":"true"}'], [404, '{}']];
        self::assertSame(404, $look()[0]);
        $answers = [null, null];
        self::assertSame([503, 'zipcode_unavailable'], [($r = $look())[0], $r[1]['error']['code']]);
        self::assertSame(404, $look('123')[0]);
    }

    public function testAddressAndOrderAreRefusedOutsideServedCities(): void
    {
        $address = ['street' => 'Rua A', 'number' => '1', 'district' => 'Centro', 'city' => 'Lafaiete', 'state' => 'MG'];
        $this->register();
        self::assertContains(['city' => 'Lafaiete', 'state' => 'MG'], $this->call(Api::class, 'cities')[1]['data']);
        [$status, $r] = $this->call(Customer::class, 'addAddress', ['city' => 'Ouro Preto'] + $address);
        self::assertSame(422, $status);
        self::assertStringContainsString('ainda não chegou em Ouro Preto/MG', $r['error']['message']);
        // Mesmo nome de cidade em outro estado não vale.
        self::assertSame(422, $this->call(Customer::class, 'addAddress', ['state' => 'SP'] + $address)[0]);
        $id = $this->call(Customer::class, 'addAddress', $address)[1]['data'][0]['id'];
        self::assertSame(422, $this->call(Customer::class, 'editAddress', ['city' => 'Ouro Preto'] + $address, ['id' => $id])[0]);

        self::assertSame(422, $this->call(Customer::class, 'place', ['city' => 'Ouro Preto', 'state' => 'MG'] + $this->order())[0]);
        self::assertSame(201, $this->call(Customer::class, 'place', ['city' => 'Lafaiete', 'state' => 'MG'] + $this->order())[0]);

        // A cidade fecha quando a última loja sai do ar.
        Connect::getInstance()->beginTransaction();
        Connect::getInstance()->exec("UPDATE stores SET status = 'inactive'");
        self::assertSame([], (new Cities())->served());
        Connect::getInstance()->rollBack();
    }

    public function testCourierPositionExistsOnlyDuringTheDeliveryAndOnlyForThatCustomer(): void
    {
        $db = Connect::getInstance();
        $here = ['lat' => -20.661, 'lng' => -43.787, 'accuracy' => 12.4];
        $this->register();
        $id = $this->call(Customer::class, 'place', $this->order(['lat' => '-20.660123', 'lng' => '-43.786']))[1]['data']['id'];
        $customer = $_SERVER['HTTP_AUTHORIZATION'];
        $db->exec("UPDATE orders SET status = 'ready', courier_called_at = NOW()");

        $this->signIn(4);
        $courier = $_SERVER['HTTP_AUTHORIZATION'];
        self::assertNull($this->call(Courier::class, 'rides')[1]['data']['available'][0]['customer']['point'], 'antes do aceite o ponto não aparece');
        $this->call(Courier::class, 'act', [], ['id' => $id, 'action' => 'accept']);
        self::assertSame(['lat' => -20.660123, 'lng' => -43.786], $this->call(Courier::class, 'rides')[1]['data']['mine'][0]['customer']['point']);
        self::assertSame(200, $this->call(Courier::class, 'position', $here)[0], 'disponível: serve para achar o mais perto da loja');
        $_SERVER['HTTP_AUTHORIZATION'] = $customer;
        self::assertNull($this->call(Customer::class, 'show', [], ['id' => $id])[1]['data']['tracking'], 'indo para a loja o cliente não vê');
        $_SERVER['HTTP_AUTHORIZATION'] = $courier;
        $this->call(Courier::class, 'online', ['online' => false]);
        self::assertSame(422, $this->call(Courier::class, 'position', $here)[0], 'indisponível e sem pedido a caminho não envia');
        self::assertSame([422, 'store_release'], [($r = $this->call(Courier::class, 'act', [], ['id' => $id, 'action' => 'advance']))[0], $r[1]['error']['code']]);
        $said = $this->call(Courier::class, 'rides')[1]['data']['mine'][0]['pickup_code'];
        (new Handoff($db))->confirm($db->query('SELECT * FROM orders')->fetch(), $said, 1);
        self::assertSame(422, $this->call(Courier::class, 'position', ['lat' => 'x', 'lng' => 1])[0]);
        self::assertSame(200, $this->call(Courier::class, 'position', $here)[0]);
        self::assertSame(200, $this->call(Courier::class, 'position', $here)[0], 'parado no mesmo lugar também vale');

        $_SERVER['HTTP_AUTHORIZATION'] = $customer;
        ['tracking' => $tracking, 'delivery_code' => $code] = $this->call(Customer::class, 'show', [], ['id' => $id])[1]['data'];
        self::assertSame([-20.661, -43.787, 12], [$tracking['courier']['lat'], $tracking['courier']['lng'], $tracking['courier']['accuracy']]);
        self::assertSame(500, $tracking['near_meters']);
        self::assertSame(-20.660123, $tracking['destination']['lat']);
        $db->exec('UPDATE courier_positions SET recorded_at = NOW() - INTERVAL 10 MINUTE');
        self::assertNull($this->call(Customer::class, 'show', [], ['id' => $id])[1]['data']['tracking']['courier'], 'posição velha não aparece');

        $this->signIn(6);
        self::assertSame(404, $this->call(Customer::class, 'show', [], ['id' => $id])[0]);

        $_SERVER['HTTP_AUTHORIZATION'] = $courier;
        $this->call(Courier::class, 'position', $here);
        self::assertArrayNotHasKey('delivery_code', $this->call(Courier::class, 'rides')[1]['data']['mine'][0]);
        self::assertSame([422, 'wrong_code'], [($r = $this->call(Courier::class, 'act', ['code' => ''], ['id' => $id, 'action' => 'advance']))[0], $r[1]['error']['code']]);
        self::assertSame(200, $this->call(Courier::class, 'act', ['code' => $code, 'payment_method' => 'card'], ['id' => $id, 'action' => 'advance'])[0]);
        self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM courier_positions')->fetchColumn(), 'some depois da entrega');
        self::assertSame(422, $this->call(Courier::class, 'position', $here)[0]);
        $done = $this->call(Courier::class, 'done')[1]['data'][0];
        self::assertNull($done['customer']['point']);
        self::assertSame([$code, false, 'Cartão'], [$done['receipt']['code'], $done['receipt']['released'], $done['receipt']['payment']]);
        $db->exec("UPDATE orders SET used_code = NULL");
        $db->exec("UPDATE order_events SET note = 'Sem código: cliente sem bateria' WHERE status = 'completed'");
        $receipt = $this->call(Courier::class, 'done')[1]['data'][0]['receipt'];
        self::assertSame([null, true], [$receipt['code'], $receipt['released']], 'liberada sem código');
        $_SERVER['HTTP_AUTHORIZATION'] = $customer;
        $order = $this->call(Customer::class, 'show', [], ['id' => $id])[1]['data'];
        self::assertNull($order['tracking']);
        self::assertNull($order['delivery_code']);
        self::assertArrayNotHasKey('receipt', $order);
    }

    public function testDirectionsComeInPortugueseAndOnlyForCouriers(): void
    {
        $ask = ['from' => ['lat' => -20.66, 'lng' => -43.786], 'to' => ['lat' => -20.67, 'lng' => -43.79]];
        $step = static fn(string $type, ?string $modifier, string $name, array $more = []): array => ['name' => $name, 'maneuver' => ['type' => $type, 'modifier' => $modifier, 'location' => [-43.786, -20.66]] + $more];
        $url = '';
        Directions::$fetch = static function (string $asked) use (&$url, $step): string {
            $url = $asked;
            return json_encode(['code' => 'Ok', 'routes' => [['distance' => 1234.4, 'duration' => 180.6, 'geometry' => ['coordinates' => [[-43.786, -20.66], [-43.79, -20.67]]], 'legs' => [['steps' => [
                $step('depart', 'left', 'Rua das Flores'), $step('turn', 'right', 'Viaduto Padre Arnould'), $step('roundabout', 'right', '', ['exit' => 2]), $step('arrive', null, 'Rua A')]]]]]]);
        };
        $this->register();
        self::assertSame(403, $this->call(Courier::class, 'directions', $ask)[0]);
        $this->signIn(4);
        [$status, $r] = $this->call(Courier::class, 'directions', $ask);
        self::assertSame(200, $status, json_encode($r));
        self::assertStringContainsString('/driving/-43.786000,-20.660000;-43.790000,-20.670000?', $url);
        self::assertSame([1234, 181, [[-20.66, -43.786], [-20.67, -43.79]]], [$r['data']['meters'], $r['data']['seconds'], $r['data']['line']]);
        self::assertSame(['Siga pela Rua das Flores', 'Vire à direita no Viaduto Padre Arnould', 'Na rotatória, pegue a 2ª saída', 'Você chegou'], array_column($r['data']['steps'], 'text'));
        self::assertSame(422, $this->call(Courier::class, 'directions', ['to' => 'x'] + $ask)[0]);
        Directions::$fetch = static fn(): ?string => null;
        self::assertSame([503, 'directions_unavailable'], [($r = $this->call(Courier::class, 'directions', $ask))[0], $r[1]['error']['code']]);
    }

    public function testJoiningAStoreTeamDoesNotStartTheHungerSignup(): void
    {
        $this->register();
        $db = Connect::getInstance();
        $db->exec("INSERT INTO store_courier_invites (tenant_id, store_id, name, code_hash, expires_at) SELECT tenant_id, id, 'Zé', '" . Membership::hash('ABCD-2345') . "', NOW() + INTERVAL 1 DAY FROM stores WHERE id = 1");
        [$status, $r] = $this->call(Courier::class, 'join', ['code' => 'abcd2345']);
        self::assertSame(200, $status, json_encode($r));
        $profile = $r['data']['profile'];
        self::assertSame(['none', true, 1], [$profile['status'], $profile['can_work'], count($profile['teams'])]);
        self::assertSame(422, $this->call(Courier::class, 'join', ['code' => 'abcd2345'])[0]);
        [$status, $r] = $this->call(Courier::class, 'leave', [], ['id' => $profile['teams'][0]['id']]);
        self::assertSame([200, 'none', false], [$status, $r['data']['status'], $r['data']['can_work']]);
        $db->exec('DELETE FROM store_courier_invites');
    }

    private function photo(): array
    {
        $file = (string)tempnam(sys_get_temp_dir(), 'foto');
        imagejpeg(imagecreatetruecolor(2000, 1000), $file);
        return ['tmp_name' => $file, 'error' => UPLOAD_ERR_OK];
    }

    private function data(array $over = []): array
    {
        return $over + ['vehicle' => 'moto', 'city' => 'Lafaiete', 'document' => '529.982.247-25', 'birth_date' => '1990-05-10', 'plate' => 'abc-1d23', 'license_number' => '12345678901', 'license_expires_on' => date('Y-m-d', strtotime('+1 year'))];
    }

    public function testCourierSignupGoesFromDraftToReviewAndWorksOnlyWhenApproved(): void
    {
        $this->register();
        self::assertSame('none', $this->call(Courier::class, 'show')[1]['data']['status']);
        [$status, $r] = $this->call(Courier::class, 'signup', $this->data());
        self::assertSame(200, $status, json_encode($r));
        self::assertSame('draft', $r['data']['status']);
        self::assertSame(422, $this->call(Courier::class, 'submit')[0], 'sem as fotos não envia');

        $userId = (int)Connect::getInstance()->query("SELECT id FROM users WHERE email = 'nova@teste.lab'")->fetchColumn();
        $signup = new CourierSignup($userId);
        foreach (['selfie', 'license', 'vehicle'] as $kind) {
            $signup->addDocument($kind, $this->photo());
        }
        $file = CourierSignup::path($signup->documents((int)$signup->courier()->id)['selfie']);
        self::assertSame(1600, getimagesize($file)[0]);
        self::assertSame('pending', $this->call(Courier::class, 'submit')[1]['data']['status']);
        self::assertSame(422, $this->call(Courier::class, 'signup', $this->data())[0], 'em análise não muda');
        self::assertSame(403, $this->call(Courier::class, 'rides')[0]);

        Connect::getInstance()->exec("UPDATE couriers SET status = 'rejected', review_note = 'CNH ilegível' WHERE user_id = {$userId}");
        self::assertSame('CNH ilegível', $this->call(Courier::class, 'show')[1]['data']['note']);
        self::assertSame('pending', $this->call(Courier::class, 'submit')[1]['data']['status']);
        Connect::getInstance()->exec("UPDATE couriers SET status = 'approved' WHERE user_id = {$userId}");
        self::assertSame(200, $this->call(Courier::class, 'rides')[0]);

        // Excluir a conta apaga os dados e as fotos.
        self::assertSame(422, $this->call(Account::class, 'close', ['password' => 'errada'])[0]);
        self::assertSame(200, $this->call(Account::class, 'close', ['password' => 'Girafa-azul-93'])[0]);
        self::assertFileDoesNotExist($file);
        self::assertSame(401, $this->call(Account::class, 'show')[0]);
        self::assertNull(User::findByEmail('nova@teste.lab'));
        self::assertNull($signup->courier()->document);
    }

    public function testBicycleNeedsNoLicenseAndSameCpfIsRefused(): void
    {
        $this->register();
        $r = $this->call(Courier::class, 'signup', $this->data(['vehicle' => 'bicicleta', 'plate' => '', 'license_number' => '', 'license_expires_on' => '']))[1];
        self::assertSame(['selfie'], array_column($r['data']['missing'], 'key'));
        Connect::getInstance()->exec("INSERT INTO users (id, uuid, name, email, password) VALUES (50, UUID(), 'Outro', 'outro@teste.lab', 'x')");
        $this->expectException(ValidationError::class);
        (new CourierSignup(50))->save($this->data());
    }

    public function testAccountWithOpenOrderOrStoreAccessCannotBeClosed(): void
    {
        $this->register();
        $this->call(Customer::class, 'place', $this->order());
        self::assertSame(422, $this->call(Account::class, 'close', ['password' => 'Girafa-azul-93'])[0]);
        self::assertTrue(CourierSignup::validCpf(self::CPF));
        self::assertFalse(CourierSignup::validCpf('52998224724'));
        self::assertFalse(CourierSignup::validCpf('11111111111'));
    }
}
