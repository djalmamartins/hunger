<?php

/**
 * Hunger — funções globais.
 * Mesmas funções do Cartilha (que vieram do Connect ERP), mais as de dinheiro: cents(), money() e decimal().
 */

function is_email(string $email): bool
{
    return (bool)filter_var($email, FILTER_VALIDATE_EMAIL);
}

if (!function_exists('esc')) {
    /** Texto do banco na tela: escapa sem escapar de novo o que já foi gravado como entidade (ADR 0799 do Connect). */
    function esc(mixed $value): string
    {
        if ($value === null || is_array($value) || is_object($value) && !method_exists($value, '__toString')) {
            return '';
        }
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false);
    }
}

function str_slug(string $string): string
{
    $string = (string)iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', mb_strtolower(trim($string)));
    $string = (string)preg_replace('/[^a-z0-9]+/', '-', $string);
    return trim($string, '-');
}

function is_local_host(): bool
{
    $host = $_SERVER['HTTP_HOST'] ?? '';
    return strpos($host, 'localhost') !== false || (bool)preg_match('/\.lab(?::\d+)?$/i', $host);
}

/** Origem do pedido atual (esquema + host). No lab e em produção os links ficam no próprio host. */
function request_origin(): string
{
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($host === '') {
        return CONF_APP_URL !== '' ? CONF_APP_URL : 'https://' . CONF_BASE_DOMAIN;
    }
    $forwardedProto = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    $https = (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off') || $forwardedProto === 'https';
    return ($https ? 'https' : 'http') . '://' . $host;
}

function url(?string $path = null): string
{
    $base = rtrim(request_origin(), '/');
    if ($path === null || $path === '') {
        return $base;
    }
    return $base . '/' . ltrim($path, '/');
}

/** Arquivo estático do painel de gestão (public/assets/...). */
function asset(string $path): string
{
    $file = CONF_ROOT . '/public/assets/' . ltrim($path, '/');
    $version = is_file($file) ? (string)filemtime($file) : '0';
    return url('/assets/' . ltrim($path, '/')) . '?v=' . $version;
}

function redirect(string $url): void
{
    $location = filter_var($url, FILTER_VALIDATE_URL) ? $url : url($url);
    if (getenv('HUNGER_ENV') === 'testing') {
        throw new \Source\Support\RedirectIntercepted($location);
    }
    header("Location: {$location}", true, 302);
    exit;
}

function session(): \Source\Core\Session
{
    return new \Source\Core\Session();
}

function user(): ?\Source\Models\User
{
    return \Source\Models\Auth::user();
}

function passwd(string $password): string
{
    if (!empty(password_get_info($password)['algo'])) {
        return $password;
    }
    return password_hash($password, CONF_PASSWD_ALGO, CONF_PASSWD_OPTION);
}

function passwd_verify(string $password, string $hash): bool
{
    return password_verify($password, $hash);
}

function passwd_rehash(string $hash): bool
{
    return password_needs_rehash($hash, CONF_PASSWD_ALGO, CONF_PASSWD_OPTION);
}

function csrf_input(): string
{
    $session = new \Source\Core\Session();
    $session->csrf();
    return "<input type='hidden' name='csrf' value='" . esc($_SESSION['csrf_token'] ?? '') . "'/>";
}

function csrf_verify($request): bool
{
    $token = $request['csrf'] ?? null;
    $expected = $_SESSION['csrf_token'] ?? null;
    return is_string($token) && $token !== '' && is_string($expected) && $expected !== '' && hash_equals($expected, $token);
}

function flash(): ?string
{
    $session = new \Source\Core\Session();
    $flash = $session->flash();
    return $flash ? $flash->render() : null;
}

/** Limite por sessão + segunda trava por IP (ADR 0326 do Connect). true = bloqueado. */
function request_limit(string $key, int $limit = 5, int $seconds = 60, bool $reset = false): bool
{
    $session = new \Source\Core\Session();
    if ($reset && $session->has($key)) {
        $session->unset($key);
        return false;
    }
    if ($session->has($key) && $session->$key->time >= time() && $session->$key->requests < $limit) {
        $session->set($key, ["time" => time() + $seconds, "requests" => $session->$key->requests + 1]);
        return request_limit_ip($key, $limit, $seconds);
    }
    if ($session->has($key) && $session->$key->time >= time() && $session->$key->requests >= $limit) {
        return true;
    }
    $session->set($key, ["time" => time() + $seconds, "requests" => 1]);
    return request_limit_ip($key, $limit, $seconds);
}

function request_limit_ip(string $key, int $limit, int $seconds): bool
{
    $ip = \Source\Support\ClientIp::resolve();
    if ($ip === null || PHP_SAPI === 'cli') {
        return false;
    }
    return (new \Source\Support\IpRateLimit())->hit($key, $ip, \Source\Support\IpRateLimit::ipLimitFor($limit), $seconds);
}

function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function date_br(?string $date, string $format = CONF_DATE): string
{
    return $date ? (new DateTimeImmutable($date))->format($format) : '—';
}

/** Versão do Hunger (arquivo VERSION na raiz; sobe a cada entrega, a partir de 0.0.1). */
function app_version(): string
{
    static $version = null;
    return $version ??= trim((string)@file_get_contents(CONF_ROOT . '/VERSION')) ?: '0.0.0';
}

/** Valor do banco (DECIMAL como texto) em centavos. Conta de dinheiro é sempre com inteiros. */
function cents(string|int|float|null $decimal): int
{
    return (int)round((float)$decimal * 100);
}

function decimal(int $cents): string
{
    return sprintf('%s%d.%02d', $cents < 0 ? '-' : '', intdiv(abs($cents), 100), abs($cents) % 100);
}

/** Centavos no formato brasileiro: 5290 vira "R$ 52,90". */
function money(int $cents): string
{
    return ($cents < 0 ? '-' : '') . 'R$ ' . number_format(abs($cents) / 100, 2, ',', '.');
}

/** "52,90" ou "1.234,56" digitado na tela para centavos; null quando não é um valor. */
function parse_money(mixed $value): ?int
{
    $value = trim(str_replace(['R$', ' ', "\u{a0}"], '', (string)$value));
    if (str_contains($value, ',')) {
        $value = str_replace(['.', ','], ['', '.'], $value);
    }
    return preg_match('/^\d{1,7}(\.\d{1,2})?$/', $value) === 1 ? cents($value) : null;
}

function digits(mixed $value): string
{
    return (string)preg_replace('/\D+/', '', (string)$value);
}

/** "há 5 min", "há 3 horas", "há 2 dias". */
function time_ago(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $s = max(0, time() - strtotime($date));
    return match (true) {
        $s < 60 => 'agora há pouco',
        $s < 3600 => 'há ' . intdiv($s, 60) . ' min',
        $s < 86400 => 'há ' . intdiv($s, 3600) . (intdiv($s, 3600) === 1 ? ' hora' : ' horas'),
        default => 'há ' . intdiv($s, 86400) . (intdiv($s, 86400) === 1 ? ' dia' : ' dias'),
    };
}
