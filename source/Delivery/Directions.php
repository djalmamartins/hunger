<?php

declare(strict_types=1);

namespace Source\Delivery;

/**
 * Caminho pelas ruas, calculado pelo programa de rotas próprio (OSRM, com o mapa do OpenStreetMap; ver docs/ROTAS.md).
 * Não considera o trânsito do momento.
 */
final class Directions
{
    /** Só para testes: troca a rede. fn(string $url): ?string */
    public static ?\Closure $fetch = null;

    private const SIDE = ['left' => 'à esquerda', 'slight left' => 'levemente à esquerda', 'sharp left' => 'bem à esquerda', 'right' => 'à direita', 'slight right' => 'levemente à direita', 'sharp right' => 'bem à direita'];

    /**
     * @param array{lat:float,lng:float} $from
     * @param array{lat:float,lng:float} $to
     * @return array{meters:int,seconds:int,line:list<array{0:float,1:float}>,steps:list<array{text:string,icon:string,lat:float,lng:float}>}|null
     *   nulo quando não há serviço ou caminho; a linha vem em [lat, lng]
     */
    public static function between(array $from, array $to): ?array
    {
        if (CONF_ROUTES_URL === '' && self::$fetch === null) {
            return null;
        }
        $at = static fn(array $p): string => sprintf('%.6F,%.6F', $p['lng'], $p['lat']);
        $body = (self::$fetch ?? self::request(...))(CONF_ROUTES_URL . '/route/v1/driving/' . $at($from) . ';' . $at($to) . '?steps=true&geometries=geojson&overview=full');
        $data = json_decode((string)$body, true);
        $route = is_array($data) && ($data['code'] ?? '') === 'Ok' ? $data['routes'][0] ?? null : null;
        if ($route === null) {
            return null;
        }
        $steps = [];
        foreach ($route['legs'][0]['steps'] ?? [] as $s) {
            [$lng, $lat] = $s['maneuver']['location'];
            $steps[] = ['text' => self::text($s), 'icon' => self::icon($s['maneuver']), 'lat' => (float)$lat, 'lng' => (float)$lng];
        }
        return ['meters' => (int)round($route['distance']), 'seconds' => (int)round($route['duration']), 'steps' => $steps,
            'line' => array_map(static fn(array $p): array => [(float)$p[1], (float)$p[0]], $route['geometry']['coordinates'])];
    }

    /** Instrução em português, para ler e para falar. */
    public static function text(array $step): string
    {
        $m = $step['maneuver'];
        $side = self::SIDE[$m['modifier'] ?? ''] ?? null;
        $name = trim((string)($step['name'] ?? ''));
        $street = $name !== '' ? $name : trim((string)($step['ref'] ?? ''));
        // "na Rua", "no Viaduto"; nome sem tipo conhecido fica com "em".
        [$em, $por] = match (true) {
            preg_match('/^(rua|avenida|praça|travessa|alameda|rodovia|estrada|ladeira|ponte|via|vila|passarela)\b|^[A-Z]{2}-\d/iu', $street) === 1 => ['na', 'pela'],
            preg_match('/^(viaduto|beco|largo|trevo|túnel|anel|contorno|caminho|acesso)\b/iu', $street) === 1 => ['no', 'pelo'],
            default => ['em', 'por'],
        };
        $in = $street !== '' ? " {$em} {$street}" : '';
        $by = $street !== '' ? " {$por} {$street}" : '';
        $turn = ($m['modifier'] ?? '') === 'uturn' ? 'Faça o retorno' . $in : ($side === null ? 'Siga em frente' . $by : "Vire {$side}" . $in);
        return match ($m['type'] ?? '') {
            'depart' => 'Siga' . $by,
            'arrive' => 'Você chegou',
            'roundabout', 'rotary' => 'Na rotatória, pegue a ' . (int)($m['exit'] ?? 1) . 'ª saída' . $in,
            'exit roundabout', 'exit rotary' => 'Saia da rotatória' . $in,
            'fork', 'off ramp', 'on ramp', 'merge' => $side === null ? 'Siga em frente' . $by : "Mantenha-se {$side}" . $in,
            'new name' => 'Continue' . $by,
            default => $turn,
        };
    }

    private static function icon(array $m): string
    {
        return match (true) {
            ($m['type'] ?? '') === 'arrive' => 'pin',
            ($m['modifier'] ?? '') === 'uturn' => 'uturn',
            str_contains($m['modifier'] ?? '', 'left') => 'turnLeft',
            str_contains($m['modifier'] ?? '', 'right') => 'turnRight',
            default => 'up',
        };
    }

    private static function request(string $url): ?string
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 5]);
        $body = curl_exec($curl);
        return is_string($body) ? $body : null;
    }
}
