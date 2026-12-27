<?php

declare(strict_types=1);

namespace Source\Catalog;

use PDO;
use Source\Core\Connect;
use Source\Platform\Modules;
use Source\Support\ValidationError;
use Source\Support\Zipcode;

/**
 * Cidades atendidas: as que têm pelo menos uma loja publicada com entrega ligada.
 * Não há lista à parte: publicar no CMS a primeira loja de uma cidade já abre a cidade.
 */
final class Cities
{
    private PDO $db;

    public function __construct(?PDO $pdo = null)
    {
        $this->db = $pdo ?? Connect::getInstance();
    }

    /** @return list<object{city:string,state:string,stores:int}> */
    public function served(): array
    {
        return $this->db->query("SELECT MIN(s.city) AS city, s.state, COUNT(*) AS stores FROM stores s JOIN tenants t ON t.id = s.tenant_id AND t.status IN ('trial', 'active')
            WHERE s.status = 'active' AND " . Modules::sql('entrega', 's.tenant_id') . ' = 1 GROUP BY s.city, s.state ORDER BY city')->fetchAll();
    }

    /** Nome da cidade como está nas lojas, ou nulo se o Hunger não atende. Maiúsculas e acentos não contam. */
    public function match(string $city, string $state): ?object
    {
        foreach ($this->served() as $served) {
            if (self::same($served->city, $city) && self::same($served->state, $state)) {
                return $served;
            }
        }
        return null;
    }

    public function require(string $city, string $state): object
    {
        return $this->match($city, $state) ?? throw new ValidationError('O Hunger ainda não chegou em ' . trim($city) . '/' . strtoupper(trim($state)) . '. Por enquanto, não dá para cadastrar um endereço nesta cidade.');
    }

    /** Endereço do CEP e se a cidade é atendida; o nome da cidade vem como está nas lojas. Mesmo retorno de Zipcode::find. */
    public function address(string $zipcode): ?array
    {
        $found = Zipcode::find(digits($zipcode));
        if ($found === null || !$found['found']) {
            return $found;
        }
        $served = $this->match($found['city'], $found['state']);
        return ['city' => $served->city ?? $found['city'], 'served' => $served !== null] + $found;
    }

    /** Bairro de mesmo nome existe em várias cidades ("Centro"): endereço de outra cidade não vale para a loja. */
    public static function requireDelivery(object $store, string $city, string $state): void
    {
        if (!self::same($city, $store->city) || !self::same($state, $store->state)) {
            throw new ValidationError('Esta loja fica em ' . $store->city . ' e não entrega em ' . mb_substr(trim($city), 0, 60) . '.');
        }
    }

    /**
     * Cidade de uma loja, com o nome oficial do CEP: escrita de outro jeito, ninguém da cidade conseguiria cadastrar endereço.
     * Sem resposta do serviço de CEP, vale o que foi digitado.
     *
     * @return array{city:string,state:string,zipcode:?string}
     */
    public static function ofStore(array $d, ?object $before = null): array
    {
        $city = mb_substr(trim((string)($d['city'] ?? '')), 0, 80);
        $state = strtoupper(trim((string)($d['state'] ?? '')));
        $zipcode = digits($d['zipcode'] ?? '');
        if ($zipcode !== '' && strlen($zipcode) !== 8) {
            throw new ValidationError('Confira o CEP: são 8 números.');
        }
        $moved = $before === null || $city !== $before->city || $state !== $before->state;
        if ($zipcode === '' && $moved) {
            throw new ValidationError($before === null ? 'Informe o CEP da loja.' : 'Para mudar a cidade, informe o CEP da loja.');
        }
        if ($zipcode !== '' && ($moved || $zipcode !== (string)$before->zipcode)) {
            $found = Zipcode::find($zipcode);
            if ($found !== null && !$found['found']) {
                throw new ValidationError('Não encontramos este CEP. Confira os números.');
            }
            [$city, $state] = [$found['city'] ?? $city, $found['state'] ?? $state];
        }
        if ($city === '') {
            throw new ValidationError('Informe a cidade.');
        }
        if (preg_match('/^[A-Z]{2}$/', $state) !== 1) {
            throw new ValidationError('Informe o estado com duas letras, por exemplo MG.');
        }
        return ['city' => $city, 'state' => $state, 'zipcode' => $zipcode ?: null];
    }

    public static function same(string $a, string $b): bool
    {
        return self::plain($a) === self::plain($b);
    }

    private static function plain(string $text): string
    {
        $text = strtr(mb_strtolower(trim($text)), ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'è' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c', '’' => "'"]);
        return (string)preg_replace('/[\s-]+/', ' ', $text);
    }
}
