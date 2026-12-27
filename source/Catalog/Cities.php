<?php

declare(strict_types=1);

namespace Source\Catalog;

use PDO;
use Source\Core\Connect;
use Source\Platform\Modules;
use Source\Support\ValidationError;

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

    /** @return list<object{city:string,state:string}> */
    public function served(): array
    {
        return $this->db->query("SELECT MIN(s.city) AS city, s.state FROM stores s JOIN tenants t ON t.id = s.tenant_id AND t.status IN ('trial', 'active')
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
