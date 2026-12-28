<?php

declare(strict_types=1);

namespace Tests\unit;

use PHPUnit\Framework\TestCase;
use Source\Catalog\Stores;
use Source\Orders\Status;
use Source\Platform\Commission;
use Source\Support\Surface;

/** Regras puras: situação do pedido, horário, dinheiro e ambiente pelo endereço. */
final class RulesTest extends TestCase
{
    public function testOrderFlow(): void
    {
        self::assertTrue(Status::allows('new', 'confirmed', 'delivery'));
        self::assertTrue(Status::allows('ready', 'delivering', 'delivery'));
        self::assertTrue(Status::allows('ready', 'completed', 'pickup'));
        self::assertFalse(Status::allows('ready', 'delivering', 'pickup'));
        self::assertFalse(Status::allows('new', 'completed', 'delivery'));
        self::assertFalse(Status::allows('delivering', 'cancelled', 'delivery'));
        self::assertFalse(Status::allows('completed', 'new', 'delivery'));
    }

    public function testSuggestedPriceNeverLeavesTheStoreShort(): void
    {
        self::assertSame(3261, Commission::priceFor(3000, 800));
        self::assertSame(3410, Commission::priceFor(3000, 1200));
        self::assertSame([3000, null], [Commission::priceFor(3000, 0), Commission::priceFor(3000, 10000)]);
        foreach ([800, 1200, 1250, 1999] as $rate) {
            for ($net = 1; $net < 6000; $net += 7) {
                $price = Commission::priceFor($net, $rate);
                self::assertGreaterThanOrEqual($net, $price - Commission::of($price, $rate));
            }
        }
        self::assertSame(['8', '12,5', '0'], [Commission::label(800), Commission::label(1250), Commission::label(0)]);
    }

    public function testOpeningHoursPastMidnight(): void
    {
        $friday = [(object)['weekday' => 5, 'opens' => '18:00:00', 'closes' => '02:00:00']];
        $at = static fn(string $when): bool => Stores::openAt($friday, new \DateTimeImmutable($when));
        self::assertFalse($at('2026-12-25 17:59')); // sexta
        self::assertTrue($at('2026-12-25 23:30'));
        self::assertTrue($at('2026-12-26 01:59')); // madrugada de sábado
        self::assertFalse($at('2026-12-26 02:00'));
        self::assertFalse($at('2026-12-25 01:00'));
    }

    public function testMoneyNeverUsesFloatRounding(): void
    {
        self::assertSame(1999, cents('19.99'));
        self::assertSame('0.05', decimal(5));
        self::assertSame(123456, parse_money('1.234,56'));
        self::assertSame(3290, parse_money('R$ 32,90'));
        self::assertNull(parse_money('abc'));
        self::assertNull(parse_money('-5'));
    }

    public function testSurfaceByHost(): void
    {
        self::assertSame('painel', Surface::fromHost('painel.hunger.lab:8080'));
        self::assertSame('entregador', Surface::fromHost('entregador.hunger.lab'));
        self::assertSame(Surface::SITE, Surface::fromHost('www.hunger.lab'));
        self::assertSame(Surface::SITE, Surface::fromHost('localhost:8080'));
    }

    /** Variável fora da lista do Config é ignorada em silêncio. */
    public function testEveryExampleVariableIsReadFromTheEnvironmentFile(): void
    {
        $root = dirname(__DIR__, 2);
        preg_match_all('/^([A-Z][A-Z0-9_]*)=/m', (string)file_get_contents("{$root}/.env.example"), $names);
        preg_match('/\$allowedEnvironmentKeys = \[(.*?)\n    \];/s', (string)file_get_contents("{$root}/source/Boot/Config.php"), $list);
        self::assertNotEmpty($names[1]);
        foreach ($names[1] as $name) {
            self::assertStringContainsString("\"{$name}\"", $list[1] ?? '', $name);
        }
    }

    /** Exemplo do manual do Banco Central. */
    public function testPixCodeMatchesTheOfficialExample(): void
    {
        self::assertSame('00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-4266554400005204000053039865802BR5913Fulano de Tal6008BRASILIA62070503***63041D3D',
            \Source\Orders\PixCode::build('123e4567-e12b-12d1-a456-426655440000', 'Fulano de Tal', 'BRASILIA', null));
    }

    public function testPixKeyHasToMatchItsType(): void
    {
        $key = [\Source\Orders\PixCode::class, 'key'];
        self::assertSame('+5531999990000', $key('phone', '(31) 99999-0000'));
        self::assertSame('+5531999990000', $key('phone', '+55 31 99999-0000'));
        self::assertSame('loja@teste.lab', $key('email', ' Loja@teste.lab '));
        self::assertNull($key('phone', '3133330000'));
        self::assertNull($key('random', '123'));
        self::assertNull($key('', '52998224725'));
    }
}
