<?php

declare(strict_types=1);

namespace Tests\integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Catalog\Choices;
use Source\Catalog\StoreAdmin;
use Source\Catalog\Stores;
use Source\Controllers\Api\V1\Api;
use Source\Controllers\Api\V1\Endpoint;
use Source\Core\Connect;
use Source\Models\User;
use Source\Orders\Checkout;
use Source\Orders\OrderError;
use Source\Support\ValidationError;
use Source\Tenancy\TenantContext;

/** Escolhas com regra: tamanho obrigatório, limite e meio a meio, do cadastro ao pedido. */
final class ChoicesTest extends TestCase
{
    private const OLD = '00000001-0000-4000-8000-000000000000';

    protected function setUp(): void
    {
        $db = Connect::getInstance();
        $db->exec('DELETE FROM orders');
        $db->exec('DELETE FROM products WHERE id > 2');
        $_SESSION = [];
        TenantContext::reset();
        TenantContext::boot(User::findById(1));
    }

    protected function tearDown(): void
    {
        Connect::getInstance()->exec('DELETE FROM products WHERE id > 2');
        Endpoint::$body = null;
    }

    private static function group(string $name, string $min, string $max, string $pricing, array $options): array
    {
        return ['name' => $name, 'min' => $min, 'max' => $max, 'pricing' => $pricing, 'options' => array_map(static fn(string $n, string $p): array => ['name' => $n, 'price' => $p, 'available' => '1'], array_keys($options), $options)];
    }

    private function save(array $groups, string $price = '0', ?string $uuid = null, array $over = ['groups_end' => '1']): object
    {
        $admin = new StoreAdmin();
        $admin->saveProduct($uuid, ['name' => 'Montado', 'price' => $price, 'category_id' => 1, 'available' => 1, 'groups' => $groups] + $over, null);
        $id = $uuid ?? Connect::getInstance()->query('SELECT uuid FROM products ORDER BY id DESC LIMIT 1')->fetchColumn();
        return $admin->product($id);
    }

    private function pizza(string $pricing): object
    {
        return $this->save([self::group('Sabores', '1', '2', $pricing, ['Margherita' => '49,90', 'Calabresa' => '52,91', 'Camarão' => '80'])]);
    }

    private function acai(): object
    {
        return $this->save([self::group('Tamanho', '1', '1', 'sum', ['300 ml' => '15', '500 ml' => '20']), self::group('Frutas', '0', '3', 'sum', ['Banana' => '', 'Morango' => '2', 'Uva' => '2', 'Kiwi' => '3'])]);
    }

    /** @param list<string> $names */
    private function quote(object $product, array $names, int $qty = 1): array
    {
        $ids = [];
        foreach ($product->groups as $g) {
            foreach ($g->options as $o) {
                if (in_array($o->name, $names, true)) {
                    $ids[] = (int)$o->id;
                }
            }
        }
        return (new Checkout())->quote((new Stores())->bySlug('loja-a'), [['id' => $product->uuid, 'qty' => $qty, 'options' => $ids]], 'counter');
    }

    private function refused(string $message, callable $do, string $class = OrderError::class): void
    {
        try {
            $do();
        } catch (OrderError | ValidationError $e) {
            self::assertInstanceOf($class, $e);
            self::assertStringContainsString($message, $e->getMessage());
            return;
        }
        self::fail('Deveria recusar: ' . $message);
    }

    /** @return array<string,array{0:string,1:int}> */
    public static function halves(): array
    {
        return ['média, para o centavo mais próximo' => ['average', 6646], 'mais caro' => ['highest', 8000]];
    }

    #[DataProvider('halves')]
    public function testHalfAndHalf(string $pricing, int $price): void
    {
        $pizza = $this->pizza($pricing);
        $q = $this->quote($pizza, ['Calabresa', 'Camarão'], 2);
        self::assertSame($price * 2, $q['subtotal']);
        self::assertSame('Sabores: 1/2 Calabresa + 1/2 Camarão', $q['items'][0]['options_text']);
        $whole = $this->quote($pizza, ['Margherita']);
        self::assertSame([4990, 'Sabores: Margherita'], [$whole['subtotal'], $whole['items'][0]['options_text']]);
        $this->refused('no máximo 2 em Sabores', fn() => $this->quote($pizza, ['Margherita', 'Calabresa', 'Camarão']));
    }

    public function testSizeIsRequiredAndLimitIsEnforced(): void
    {
        $acai = $this->acai();
        $this->refused('falta escolher: Tamanho', fn() => $this->quote($acai, ['Banana']));
        $this->refused('no máximo 1 em Tamanho', fn() => $this->quote($acai, ['300 ml', '500 ml']));
        $this->refused('no máximo 3 em Frutas', fn() => $this->quote($acai, ['300 ml', 'Banana', 'Morango', 'Uva', 'Kiwi']));
        $q = $this->quote($acai, ['500 ml', 'Banana', 'Morango', 'Kiwi']);
        self::assertSame(2500, $q['subtotal']);
        self::assertSame("Tamanho: 500 ml\nFrutas: Banana, Morango, Kiwi", $q['items'][0]['options_text']);
    }

    public function testRepeatedOrForeignChoiceDoesNotCheat(): void
    {
        $acai = $this->acai();
        $size = (int)$acai->groups[0]->options[0]->id;
        $store = (new Stores())->bySlug('loja-a');
        $q = (new Checkout())->quote($store, [['id' => $acai->uuid, 'qty' => 1, 'options' => [$size, (string)$size]]], 'counter');
        self::assertSame(1500, $q['subtotal']);
        // 2 é a opção da outra loja; 1 é de outro produto da mesma loja.
        foreach ([1, 2, 0] as $foreign) {
            $this->refused('não está mais disponível', fn() => (new Checkout())->quote($store, [['id' => $acai->uuid, 'qty' => 1, 'options' => [$size, $foreign]]], 'counter'));
        }
    }

    public function testMenuShowsTheLowestPriceAndHidesWhatIsOut(): void
    {
        $pizza = $this->pizza('average');
        $id = (int)$pizza->groups[0]->options[0]->id;
        $groups = json_decode(json_encode($pizza->groups), true);
        $form = [['id' => $groups[0]['id'], 'name' => 'Sabores', 'min' => '1', 'max' => '2', 'pricing' => 'average', 'options' => $groups[0]['options']]];
        $form[0]['options'][0]['available'] = '';
        $this->save($form, '0', $pizza->uuid);
        Endpoint::$body = [];
        ob_start();
        (new Api())->store(['slug' => 'loja-a']);
        $menu = json_decode((string)ob_get_clean(), true)['data']['menu'][0]['products'];
        $shown = array_values(array_filter($menu, static fn(array $p): bool => $p['id'] === $pizza->uuid))[0];
        self::assertSame([5291, true, ['Calabresa', 'Camarão']], [$shown['extra'], $shown['varies'], array_column($shown['groups'][0]['options'], 'name')]);
        self::assertStringContainsString('média', $shown['groups'][0]['note']);
        $this->refused('não está mais disponível', fn() => (new Checkout())->quote((new Stores())->bySlug('loja-a'), [['id' => $pizza->uuid, 'qty' => 1, 'options' => [$id, $id + 1]]], 'counter'));
        // O adicional simples de antes virou grupo livre, com o mesmo id.
        $old = array_values(array_filter($menu, static fn(array $p): bool => $p['id'] === self::OLD))[0];
        self::assertSame([0, false, 1, 0, null], [$old['extra'], $old['varies'], $old['options'][0]['id'], $old['groups'][0]['min'], $old['groups'][0]['max']]);
    }

    public function testSavingKeepsIdsAndNeverTakesAnotherStoresOption(): void
    {
        $acai = $this->acai();
        $ids = array_map(static fn(object $o): int => (int)$o->id, $acai->groups[1]->options);
        $form = [['id' => $acai->groups[1]->id] + self::group('Frutas da casa', '0', '3', 'sum', ['Kiwi' => '4', 'Alheia' => '1', 'Nova' => '1'])];
        $form[0]['options'][0]['id'] = $ids[3];
        $form[0]['options'][1]['id'] = 2;
        $after = $this->save($form, '10', $acai->uuid);
        self::assertSame(['Frutas da casa'], array_map(static fn(object $g): string => $g->name, $after->groups));
        self::assertSame(['Kiwi', 'Alheia', 'Nova'], array_map(static fn(object $o): string => $o->name, $after->groups[0]->options));
        self::assertSame($ids[3], (int)$after->groups[0]->options[0]->id);
        self::assertSame('Bacon', Connect::getInstance()->query('SELECT name FROM product_options WHERE id = 2')->fetchColumn());
        // Salvar sem mexer nas escolhas, ou com formulário cortado no meio, não apaga nada.
        (new StoreAdmin())->saveProduct($acai->uuid, ['name' => 'Outro nome', 'price' => '10', 'category_id' => 1], null);
        $this->refused('não chegou completo', fn() => $this->save($form, '10', $acai->uuid, []), ValidationError::class);
        self::assertCount(3, (new StoreAdmin())->product($acai->uuid)->groups[0]->options);
    }

    public function testWrongRulesAreRefusedOnSave(): void
    {
        $two = ['P' => '1', 'G' => '2'];
        $out = self::group('Tamanho', '1', '1', 'sum', $two);
        $out['options'] = array_map(static fn(array $o): array => ['available' => ''] + $o, $out['options']);
        foreach ([
            'não pode ser menor' => self::group('Tamanho', '2', '1', 'sum', $two), 'em até quantas partes' => self::group('Sabores', '1', '', 'average', $two),
            'opções à venda' => $out, 'são números' => self::group('Tamanho', '-1', '1', 'sum', $two), 'Confira o preço de P' => self::group('Tamanho', '1', '1', 'sum', ['P' => 'x']),
            'nome para o grupo' => self::group('', '1', '1', 'sum', $two), 'como cobrar' => self::group('Tamanho', '1', '1', 'gratis', $two),
        ] as $message => $group) {
            $this->refused($message, fn() => $this->save([$group]), ValidationError::class);
        }
    }

    public function testRuleText(): void
    {
        self::assertSame(['Opcional', 'Opcional, escolha até 3', 'Obrigatório, escolha 1', 'Obrigatório, escolha de 1 a 2', 'Obrigatório, escolha pelo menos 2'],
            [Choices::rule(0, null), Choices::rule(0, 3), Choices::rule(1, 1), Choices::rule(1, 2), Choices::rule(2, null)]);
    }
}
