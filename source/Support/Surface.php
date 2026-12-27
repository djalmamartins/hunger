<?php

declare(strict_types=1);

namespace Source\Support;

/** Qual ambiente o endereço pediu. Um só código atende o site, o painel da loja, o app do entregador, o CMS e a API. */
final class Surface
{
    public const SITE = 'site';
    public const PAINEL = 'painel';
    public const ENTREGADOR = 'entregador';
    public const CMS = 'cms';
    public const API = 'api';

    private static ?string $forced = null;

    public static function current(): string
    {
        return self::$forced ?? self::fromHost((string)($_SERVER['HTTP_HOST'] ?? ''));
    }

    /** Só para testes e comandos. */
    public static function force(?string $surface): void
    {
        self::$forced = $surface;
    }

    public static function fromHost(string $host): string
    {
        $host = strtolower(rtrim((string)preg_replace('/:\d+$/', '', trim($host)), '.'));
        $label = explode('.', $host)[0];
        return in_array($label, [self::PAINEL, self::ENTREGADOR, self::CMS, self::API], true) && str_contains($host, '.') ? $label : self::SITE;
    }

    /** Endereço de outro ambiente, no mesmo esquema e porta do pedido atual. */
    public static function url(string $surface, string $path = '/'): string
    {
        $port = preg_match('/:(\d+)$/', (string)($_SERVER['HTTP_HOST'] ?? ''), $m) ? ':' . $m[1] : '';
        $scheme = (string)parse_url(request_origin(), PHP_URL_SCHEME) ?: 'https';
        return $scheme . '://' . ($surface === self::SITE ? 'www.' : $surface . '.') . CONF_BASE_DOMAIN . $port . $path;
    }
}
