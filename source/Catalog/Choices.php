<?php

declare(strict_types=1);

namespace Source\Catalog;

use PDO;
use Source\Orders\OrderError;
use Source\Support\ValidationError;

/**
 * Escolhas de um produto: grupos com mínimo, máximo e jeito de cobrar.
 * Site, balcão e aplicativo mostram a mesma conta, mas quem confere as regras e o preço é resolve().
 */
final class Choices
{
    /** 'sum' soma cada escolha. Os outros dividem o item em partes iguais (meio a meio). */
    public const PRICING = ['sum' => 'Somar cada escolha', 'average' => 'Meio a meio: média dos sabores', 'highest' => 'Meio a meio: sabor mais caro'];

    /** Põe em cada produto groups, extra (o mínimo que as escolhas obrigatórias somam) e varies (o preço depende da escolha). @param list<object> $products */
    public static function attach(PDO $db, array $products, bool $paused = false): void
    {
        $groups = self::load($db, array_map(static fn(object $p): int => (int)$p->id, $products), $paused);
        foreach ($products as $p) {
            $p->groups = $groups[(int)$p->id] ?? [];
            $p->extra = self::least($p->groups);
            $p->varies = self::varies($p->groups);
        }
    }

    /** @param list<int> $productIds @return array<int,list<object>> grupos por produto, com options; $paused inclui as opções em falta */
    public static function load(PDO $db, array $productIds, bool $paused = false): array
    {
        if ($productIds === []) {
            return [];
        }
        $in = implode(',', array_map('intval', $productIds));
        $options = [];
        foreach ($db->query("SELECT * FROM product_options WHERE product_id IN ({$in})" . ($paused ? '' : ' AND available = 1') . ' ORDER BY position, id')->fetchAll() as $o) {
            $options[(int)$o->group_id][] = $o;
        }
        $out = [];
        foreach ($db->query("SELECT * FROM option_groups WHERE product_id IN ({$in}) ORDER BY position, id")->fetchAll() as $g) {
            $g->options = $options[(int)$g->id] ?? [];
            // Grupo opcional com tudo em falta some; o obrigatório fica, e o produto não pode ser pedido sem ele.
            if ($g->options !== [] || (int)$g->min_choices > 0) {
                $out[(int)$g->product_id][] = $g;
            }
        }
        return $out;
    }

    /**
     * Confere as regras e calcula o que as escolhas somam ao preço, em centavos.
     * O texto sai com um grupo por linha, na ordem da loja: é o que a cozinha lê.
     * @param list<object> $groups @param list<int> $ids
     * @return array{extra:int,text:?string}
     */
    public static function resolve(string $product, array $groups, array $ids): array
    {
        $left = array_fill_keys($ids, true);
        $extra = 0;
        $lines = [];
        foreach ($groups as $g) {
            $picked = array_values(array_filter($g->options, static fn(object $o): bool => isset($left[(int)$o->id])));
            foreach ($picked as $o) {
                unset($left[(int)$o->id]);
            }
            $n = count($picked);
            if ($n < (int)$g->min_choices) {
                throw new OrderError("Em {$product}, falta escolher: {$g->name}" . ((int)$g->min_choices > 1 ? " (pelo menos {$g->min_choices})" : '') . '.');
            }
            if ($g->max_choices !== null && $n > (int)$g->max_choices) {
                throw new OrderError("Em {$product}, escolha no máximo {$g->max_choices} em {$g->name}.");
            }
            if ($n > 0) {
                $extra += self::price($g->pricing, array_map(static fn(object $o): int => cents($o->price), $picked));
                $part = $g->pricing !== 'sum' && $n > 1 ? "1/{$n} " : '';
                $lines[] = $g->name . ': ' . implode($part === '' ? ', ' : ' + ', array_map(static fn(object $o): string => $part . $o->name, $picked));
            }
        }
        if ($left !== []) {
            throw new OrderError("Uma escolha de {$product} não está mais disponível. Remova o item e escolha de novo.");
        }
        return ['extra' => $extra, 'text' => $lines ? implode("\n", $lines) : null];
    }

    /** @param non-empty-list<int> $prices em centavos; a média arredonda para o centavo mais próximo */
    public static function price(string $pricing, array $prices): int
    {
        return match ($pricing) {
            'highest' => max($prices),
            'average' => intdiv(2 * array_sum($prices) + count($prices), 2 * count($prices)),
            default => array_sum($prices),
        };
    }

    /** O que site, balcão e aplicativo recebem. @param list<object> $groups @return list<array> */
    public static function present(array $groups): array
    {
        return array_map(static fn(object $g): array => [
            'id' => (int)$g->id, 'name' => $g->name, 'min' => (int)$g->min_choices, 'max' => $g->max_choices !== null ? (int)$g->max_choices : null, 'pricing' => $g->pricing,
            'rule' => self::rule((int)$g->min_choices, $g->max_choices !== null ? (int)$g->max_choices : null),
            // O consumidor precisa saber antes como o meio a meio é cobrado (CDC, art. 6º, III).
            'note' => match ($g->pricing) {
                'average' => 'Ao dividir, o preço é a média dos escolhidos.',
                'highest' => 'Ao dividir, vale o preço do mais caro.',
                default => null,
            },
            'options' => array_map(static fn(object $o): array => ['id' => (int)$o->id, 'name' => $o->name, 'price' => cents($o->price)], $g->options),
        ], $groups);
    }

    public static function rule(int $min, ?int $max): string
    {
        if ($min === 0) {
            return $max === null ? 'Opcional' : "Opcional, escolha até {$max}";
        }
        return 'Obrigatório, escolha ' . match (true) {
            $max === null => "pelo menos {$min}",
            $max === $min => (string)$min,
            default => "de {$min} a {$max}",
        };
    }

    /** @param list<object> $groups */
    private static function least(array $groups): int
    {
        $sum = 0;
        foreach ($groups as $g) {
            $prices = array_map(static fn(object $o): int => cents($o->price), $g->options);
            sort($prices);
            $prices = array_slice($prices, 0, (int)$g->min_choices);
            $sum += $prices === [] ? 0 : self::price($g->pricing, $prices);
        }
        return $sum;
    }

    /** @param list<object> $groups */
    private static function varies(array $groups): bool
    {
        foreach ($groups as $g) {
            if ((int)$g->min_choices > 0 && count(array_unique(array_map(static fn(object $o): int => cents($o->price), $g->options))) > 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * Lê os grupos do formulário do produto. Linha sem nome e sem preço é ignorada.
     * @return list<array{id:int,row:array,options:list<array{id:int,row:array}>}>
     */
    public static function fromForm(array $input): array
    {
        $groups = [];
        $total = 0;
        foreach ($input as $g) {
            $name = self::name($g['name'] ?? '');
            $options = [];
            foreach ((array)($g['options'] ?? []) as $o) {
                $label = self::name($o['name'] ?? '');
                $typed = trim((string)($o['price'] ?? ''));
                if ($label === '') {
                    if ($typed !== '') {
                        throw new ValidationError('Dê um nome para a opção de ' . $typed . '.');
                    }
                    continue;
                }
                $price = $typed === '' ? 0 : parse_money($typed);
                if ($price === null) {
                    throw new ValidationError("Confira o preço de {$label}.");
                }
                $options[] = ['id' => (int)($o['id'] ?? 0), 'row' => ['name' => $label, 'price' => decimal($price), 'available' => empty($o['available']) ? 0 : 1, 'position' => count($options)]];
            }
            if ($options === []) {
                continue;
            }
            if ($name === '') {
                throw new ValidationError('Dê um nome para o grupo de ' . $options[0]['row']['name'] . '.');
            }
            $min = self::count($g['min'] ?? '') ?? 0;
            $max = self::count($g['max'] ?? '') ?: null;
            $pricing = (string)($g['pricing'] ?? 'sum');
            if (!isset(self::PRICING[$pricing])) {
                throw new ValidationError("Escolha como cobrar {$name}.");
            }
            if ($pricing !== 'sum' && $max === null) {
                throw new ValidationError("Informe em até quantas partes dá para dividir {$name}.");
            }
            if ($max !== null && $max < $min) {
                throw new ValidationError("Em {$name}, o máximo não pode ser menor que o mínimo.");
            }
            if (count(array_filter($options, static fn(array $o): bool => $o['row']['available'] === 1)) < $min) {
                throw new ValidationError("{$name} é obrigatório e não tem opções à venda suficientes. Ative uma opção ou pause o produto.");
            }
            $total += count($options);
            $groups[] = ['id' => (int)($g['id'] ?? 0), 'row' => ['name' => $name, 'min_choices' => $min, 'max_choices' => $max, 'pricing' => $pricing, 'position' => count($groups)], 'options' => $options];
        }
        if (count($groups) > 15 || $total > 150) {
            throw new ValidationError('Um produto pode ter até 15 grupos e 150 opções.');
        }
        return $groups;
    }

    private static function name(mixed $value): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', is_string($value) ? $value : '') ?? ''), 0, 80);
    }

    private static function count(mixed $value): ?int
    {
        $value = trim((string)$value);
        if ($value === '') {
            return null;
        }
        if (!preg_match('/^\d{1,2}$/', $value)) {
            throw new ValidationError('O mínimo e o máximo de escolhas são números de 0 a 99.');
        }
        return (int)$value;
    }
}
