<?php

declare(strict_types=1);

namespace Tests\integration;

use PHPUnit\Framework\TestCase;
use Source\Catalog\StoreAdmin;
use Source\Catalog\Stores;
use Source\Core\Connect;
use Source\Models\User;
use Source\Platform\Onboarding;
use Source\Services\AccessLinks;
use Source\Support\ValidationError;
use Source\Tenancy\TenantContext;

/** Restaurante novo de ponta a ponta: cadastro, link de acesso, o que falta, publicação e saída do ar. */
final class OnboardingTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        TenantContext::reset();
    }

    private function input(string $n): array
    {
        return ['name' => 'Cantina ' . $n, 'city' => 'Lafaiete', 'state' => 'mg', 'phone' => '3132211000', 'street' => 'Rua A', 'number' => '1', 'district' => 'Centro', 'cuisine_id' => 1, 'plan_id' => 1,
            'owner_name' => 'Rita Teste', 'owner_email' => "rita{$n}@teste.lab", 'owner_phone' => '31999990000'];
    }

    private function row(string $uuid): object
    {
        $stmt = Connect::getInstance()->prepare('SELECT s.*, c.name AS cuisine FROM stores s LEFT JOIN cuisines c ON c.id = s.cuisine_id WHERE s.uuid = ?');
        $stmt->execute([$uuid]);
        return $stmt->fetch();
    }

    private function token(array $made): string
    {
        return basename((string)$made['access']['url']);
    }

    public function testStoreGoesLiveOnlyWhenComplete(): void
    {
        $on = new Onboarding();
        $made = $on->create($this->input('um'));
        $store = $this->row($made['store']);
        self::assertSame('draft', $store->status);
        self::assertNull((new Stores())->bySlug($store->slug), 'em preparação não aparece para o cliente');
        try {
            $on->publish($store);
            self::fail('publicou sem horário e cardápio');
        } catch (ValidationError $e) {
            self::assertStringContainsString('horário', $e->getMessage());
        }
        // A dona cria a senha e completa a loja pelo painel, antes de ela ir ao ar.
        $owner = AccessLinks::setPassword($this->token($made), 'Cantina-9471x', 'Cantina-9471x');
        TenantContext::boot($owner);
        self::assertSame((int)$store->id, TenantContext::storeId());
        $admin = new StoreAdmin();
        $admin->saveHours(['on' => [1 => 1], 'opens' => [1 => '18:00'], 'closes' => [1 => '23:00']]);
        $admin->addCategory(['name' => 'Massas']);
        $admin->saveProduct(null, ['name' => 'Lasanha', 'price' => '39,90', 'category_id' => $admin->menu()[0]->id, 'available' => 1], null);
        $on->publish($this->row($made['store']));
        self::assertNotNull((new Stores())->bySlug($store->slug));
        $on->unpublish($this->row($made['store']), 'Reforma');
        self::assertNull((new Stores())->bySlug($store->slug));
    }

    public function testAccessLinkWorksOnce(): void
    {
        $token = $this->token((new Onboarding())->create($this->input('dois')));
        AccessLinks::setPassword($token, 'Cantina-9471x', 'Cantina-9471x');
        self::assertTrue(User::findByEmail('ritadois@teste.lab')->passwordMatches('Cantina-9471x'));
        $this->expectException(ValidationError::class);
        AccessLinks::setPassword($token, 'Outra-88213y', 'Outra-88213y');
    }

    public function testFailedCreationLeavesNothingBehind(): void
    {
        $count = static fn(): int => (int)Connect::getInstance()->query('SELECT COUNT(*) FROM tenants')->fetchColumn();
        $before = $count();
        try {
            (new Onboarding())->create(['owner_email' => 'errado'] + $this->input('tres'));
            self::fail('aceitou e-mail errado');
        } catch (ValidationError) {
            self::assertSame($before, $count());
        }
    }

    public function testOnlyPlatformAdminOpensAnyStore(): void
    {
        $uuid = (string)Connect::getInstance()->query('SELECT uuid FROM stores WHERE id = 1')->fetchColumn();
        self::assertFalse(TenantContext::bootForPlatform(User::findById(2), $uuid));
        self::assertNull(TenantContext::storeId());
    }
}
