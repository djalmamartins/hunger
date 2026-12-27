<?php

declare(strict_types=1);

namespace Source\Support;

/** CPF e CNPJ: limpeza, conferência dos dígitos e formato de tela. O CNPJ novo (desde julho de 2026) aceita letras. */
final class Documents
{
    public static function cpf(string $value): ?string
    {
        $cpf = digits($value);
        if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf) === 1) {
            return null;
        }
        foreach ([9, 10] as $length) {
            $sum = 0;
            for ($i = 0; $i < $length; $i++) {
                $sum += (int)$cpf[$i] * ($length + 1 - $i);
            }
            if ((int)$cpf[$length] !== $sum * 10 % 11 % 10) {
                return null;
            }
        }
        return $cpf;
    }

    public static function cnpj(string $value): ?string
    {
        $cnpj = strtoupper((string)preg_replace('/[^0-9A-Za-z]/', '', $value));
        if (preg_match('/^[0-9A-Z]{12}\d{2}$/', $cnpj) !== 1 || preg_match('/^(.)\1{13}$/', $cnpj) === 1) {
            return null;
        }
        foreach ([12, 13] as $length) {
            $sum = 0;
            // Pesos de 2 a 9, da direita para a esquerda. Letra vale o código ASCII menos 48.
            for ($i = $length - 1, $weight = 2; $i >= 0; $i--, $weight = $weight === 9 ? 2 : $weight + 1) {
                $sum += (ord($cnpj[$i]) - 48) * $weight;
            }
            if ((int)$cnpj[$length] !== ($sum % 11 < 2 ? 0 : 11 - $sum % 11)) {
                return null;
            }
        }
        return $cnpj;
    }

    public static function format(?string $value): string
    {
        return match (strlen((string)$value)) {
            11 => vsprintf('%s%s%s.%s%s%s.%s%s%s-%s%s', str_split((string)$value)),
            14 => vsprintf('%s%s.%s%s%s.%s%s%s/%s%s%s%s-%s%s', str_split((string)$value)),
            default => (string)$value,
        };
    }

    public static function phone(?string $value): string
    {
        return preg_match('/^(\d{2})(\d{4,5})(\d{4})$/', (string)$value, $m) === 1 ? "({$m[1]}) {$m[2]}-{$m[3]}" : (string)$value;
    }
}
