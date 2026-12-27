<?php

declare(strict_types=1);

namespace Source\Support;

/**
 * Endereço de um CEP, em serviços públicos sem chave: ViaCEP e, se ele não responder, BrasilAPI.
 * Os dois pedem consulta de pessoa, não em massa: não use em rotina automática. Só o CEP sai daqui, nunca o cliente.
 */
final class Zipcode
{
    /** Só para testes: troca a rede. fn(string $url): ?array{0:int,1:string} */
    public static ?\Closure $fetch = null;

    /**
     * CEP de cidade inteira vem sem rua e sem bairro.
     *
     * @return array{found:bool,street?:string,district?:string,city?:string,state?:string}|null nulo quando nenhum serviço respondeu
     */
    public static function find(string $zipcode): ?array
    {
        if (!preg_match('/^\d{8}$/', $zipcode)) {
            return ['found' => false];
        }
        [$status, $data] = self::get("https://viacep.com.br/ws/{$zipcode}/json/");
        if ($status === 200 && !empty($data['localidade'])) {
            return self::address($data, 'logradouro', 'bairro', 'localidade', 'uf');
        }
        $missing = $status === 200 && isset($data['erro']);
        // CEP novo pode faltar em um e existir no outro.
        [$status, $data] = self::get("https://brasilapi.com.br/api/cep/v1/{$zipcode}");
        if ($status === 200 && !empty($data['city'])) {
            return self::address($data, 'street', 'neighborhood', 'city', 'state');
        }
        return $missing || $status === 404 ? ['found' => false] : null;
    }

    private static function address(array $data, string $street, string $district, string $city, string $state): array
    {
        $text = static fn(string $key, int $max): string => mb_substr(trim(is_string($data[$key] ?? null) ? $data[$key] : ''), 0, $max);
        return ['found' => true, 'street' => $text($street, 160), 'district' => $text($district, 80), 'city' => $text($city, 80), 'state' => strtoupper($text($state, 2))];
    }

    /** @return array{0:int,1:array} situação 0 quando não houve resposta */
    private static function get(string $url): array
    {
        [$status, $body] = (self::$fetch ?? self::request(...))($url) ?? [0, ''];
        $data = json_decode($body, true);
        return [$status, is_array($data) ? $data : []];
    }

    private static function request(string $url): ?array
    {
        if (!function_exists('curl_init')) {
            return null;
        }
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 4, CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: Hunger-cep']]);
        $body = curl_exec($curl);
        return is_string($body) ? [(int)curl_getinfo($curl, CURLINFO_HTTP_CODE), $body] : null;
    }
}
