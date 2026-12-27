<?php

declare(strict_types=1);

namespace Source\Support;

use Source\Delivery\Tracking;

/** Ponto no mapa escrito por uma pessoa: "-20.66, -43.78" ou um link completo do Google Maps. */
final class MapPoint
{
    /** @return array{lat:?float,lng:?float} nulos quando o campo veio vazio */
    public static function parse(string $text): array
    {
        $text = trim(rawurldecode($text));
        if ($text === '') {
            return ['lat' => null, 'lng' => null];
        }
        if (preg_match('~^https?://(maps\.app\.)?goo\.gl/~i', $text)) {
            throw new ValidationError('Este é um link curto. Abra-o no navegador e copie o endereço completo que aparece, ou use o botão de localização.');
        }
        $n = '(-?\d{1,3}\.\d+)';
        // !3d!4d é o alfinete do lugar; @ é só o centro da tela, por isso vem por último.
        foreach (["~!3d{$n}!4d{$n}~", "~[?&](?:q|query|ll|destination)={$n},\s*\+?{$n}~", "~^{$n}\s*[,;]\s*{$n}$~", "~@{$n},{$n}~"] as $pattern) {
            if (preg_match($pattern, $text, $m) && ($point = Tracking::point($m[1], $m[2])) !== null) {
                return $point;
            }
        }
        throw new ValidationError('Não entendemos o ponto no mapa. Use o botão de localização, cole o link do Google Maps ou deixe em branco.');
    }

    public static function text(object $row): string
    {
        return isset($row->lat, $row->lng) ? (float)$row->lat . ', ' . (float)$row->lng : '';
    }
}
