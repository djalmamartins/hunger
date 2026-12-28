<?php

declare(strict_types=1);

namespace Source\Orders;

use Source\Support\Documents;

/** Pix copia e cola (BR Code do Banco Central) com a chave de quem recebe. Só monta o texto: não sabe se foi pago. */
final class PixCode
{
    public const TYPES = ['cnpj' => 'CNPJ', 'cpf' => 'CPF', 'phone' => 'Celular', 'email' => 'E-mail', 'random' => 'Chave aleatória'];

    /** Chave no formato que o banco espera, ou nulo quando não confere com o tipo. */
    public static function key(string $type, string $value): ?string
    {
        $value = trim($value);
        $phone = preg_replace('/^55(?=\d{11}$)/', '', digits($value));
        return match ($type) {
            'cpf' => Documents::cpf($value),
            'cnpj' => Documents::cnpj($value),
            'phone' => preg_match('/^[1-9]\d9\d{8}$/', $phone) === 1 ? '+55' . $phone : null,
            'email' => strlen($value) <= 77 && filter_var($value, FILTER_VALIDATE_EMAIL) ? strtolower($value) : null,
            'random' => preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $value) === 1 ? strtolower($value) : null,
            default => null,
        };
    }

    /** Nome e cidade vão sem acento e no tamanho que o padrão aceita. */
    public static function plain(string $text, int $max): string
    {
        $text = strtoupper(str_replace('-', ' ', str_slug($text)));
        return trim(substr($text, 0, $max));
    }

    /** @param int|null $cents nulo deixa o valor para quem paga; $reference só letras e números, até 25 */
    public static function build(string $key, string $name, string $city, ?int $cents, string $reference = '***'): string
    {
        $code = self::field('00', '01') . self::field('26', self::field('00', 'br.gov.bcb.pix') . self::field('01', $key)) . self::field('52', '0000') . self::field('53', '986')
            . ($cents !== null ? self::field('54', number_format($cents / 100, 2, '.', '')) : '')
            . self::field('58', 'BR') . self::field('59', $name) . self::field('60', $city) . self::field('62', self::field('05', $reference)) . '6304';
        return $code . self::crc($code);
    }

    private static function field(string $id, string $value): string
    {
        return $id . str_pad((string)strlen($value), 2, '0', STR_PAD_LEFT) . $value;
    }

    /** CRC16-CCITT, do jeito que o padrão pede: começa em FFFF, polinômio 1021. */
    private static function crc(string $text): string
    {
        $crc = 0xFFFF;
        foreach (str_split($text) as $char) {
            $crc ^= ord($char) << 8;
            for ($i = 0; $i < 8; $i++) {
                $crc = ($crc & 0x8000 ? $crc << 1 ^ 0x1021 : $crc << 1) & 0xFFFF;
            }
        }
        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
