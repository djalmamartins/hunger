<?php

/**
 * Hunger — configuração de ambiente.
 * Adaptado de source/Boot/Config.php do Connect ERP (commit cc69327b): mesma leitura do .env
 * com lista de chaves permitidas, nomes de variáveis com prefixo HUNGER_.
 */

$environmentFile = dirname(__DIR__, 2) . "/.env";
if (is_file($environmentFile)) {
    $environment = parse_ini_string((string)preg_replace('/^\s*#.*$/m', '', (string)file_get_contents($environmentFile)), false, INI_SCANNER_RAW) ?: [];
    $allowedEnvironmentKeys = [
        "APP_ENV", "APP_DEBUG", "APP_URL", "APP_TIMEZONE", "HUNGER_ENV", "HUNGER_FORCE_HTTPS",
        "HUNGER_DB_HOST", "HUNGER_DB_PORT", "HUNGER_DB_USER", "HUNGER_DB_PASS", "HUNGER_DB_NAME",
        "HUNGER_TEST_DB_HOST", "HUNGER_TEST_DB_PORT", "HUNGER_TEST_DB", "HUNGER_TEST_DB_USER", "HUNGER_TEST_DB_PASS",
        "HUNGER_TEST_DB_DISABLED",
        // 2FA (cofre TOTP herdado do Connect) e data a partir da qual o 2FA é obrigatório para a gestão.
        "HUNGER_2FA_KEY", "HUNGER_2FA_ENFORCE_FROM", "HUNGER_TRUSTED_PROXIES",
        // Entrega de e-mail: log (padrão, não envia), sandbox ou production.
        "HUNGER_MAIL_DELIVERY",
        // Senha do servidor SMTP (o resto fica em CMS › Configurações › E-mail) e a caixa que recebe tudo no modo sandbox.
        "HUNGER_SMTP_PASSWORD", "HUNGER_MAIL_SANDBOX",
        // Programa de rotas próprio (docs/ROTAS.md).
        "HUNGER_ROUTES_URL",
        // Domínio base dos subdomínios das lojas ({slug}.hunger.lab). No lab: hunger.lab.
        "HUNGER_BASE_DOMAIN",
        // Endereço do Talk do Hunger (botão "Abrir o Talk" em /ambiente/talk). No lab: https://talk-moves.lab.
        "HUNGER_TALK_URL",
        // Segredo dos avisos de pagamento dos bancos (HMAC-SHA256 do corpo, cabeçalho X-Hunger-Signature).
        "HUNGER_BANK_WEBHOOK_SECRET",
        // Chave da API do Claude para o assistente de IA. Vazia: o assistente fica desligado.
        "ANTHROPIC_API_KEY",
        // Avisos no celular (Web Push): par de chaves VAPID (service/commands/vapid-keys.php) e contato do remetente.
        "HUNGER_VAPID_PUBLIC", "HUNGER_VAPID_PRIVATE", "HUNGER_VAPID_SUBJECT",
    ];
    foreach ($allowedEnvironmentKeys as $key) {
        if (getenv($key) === false && array_key_exists($key, $environment)) {
            putenv($key . "=" . (string)$environment[$key]);
        }
    }
}

$hungerEnvironment = getenv("HUNGER_ENV") ?: getenv("APP_ENV") ?: "production";
$requestHost = $_SERVER["HTTP_HOST"] ?? "";
$isLabHost = strpos($requestHost, "localhost") !== false || preg_match("/\.lab(?::\d+)?$/i", $requestHost);

if ($hungerEnvironment === "testing") {
    $testDatabase = getenv("HUNGER_TEST_DB") ?: "hunger_test";
    if (!preg_match("~_test$~", $testDatabase)) throw new RuntimeException("O banco de testes deve terminar com _test.");
    define("CONF_DB_HOST", getenv("HUNGER_TEST_DB_HOST") ?: getenv("HUNGER_DB_HOST") ?: "127.0.0.1");
    define("CONF_DB_PORT", (int)(getenv("HUNGER_TEST_DB_PORT") ?: getenv("HUNGER_DB_PORT") ?: 3306));
    define("CONF_DB_USER", getenv("HUNGER_TEST_DB_USER") ?: getenv("HUNGER_DB_USER") ?: "root");
    define("CONF_DB_PASS", getenv("HUNGER_TEST_DB_PASS") ?: getenv("HUNGER_DB_PASS") ?: "");
    define("CONF_DB_NAME", $testDatabase);
} elseif ($hungerEnvironment === "local" || $isLabHost) {
    define("CONF_DB_HOST", getenv("HUNGER_DB_HOST") ?: "127.0.0.1");
    define("CONF_DB_PORT", (int)(getenv("HUNGER_DB_PORT") ?: 3306));
    define("CONF_DB_USER", getenv("HUNGER_DB_USER") ?: "root");
    define("CONF_DB_PASS", getenv("HUNGER_DB_PASS") ?: "");
    define("CONF_DB_NAME", getenv("HUNGER_DB_NAME") ?: "hunger_db");
} else {
    $productionDatabase = ["host" => getenv("HUNGER_DB_HOST") ?: "", "user" => getenv("HUNGER_DB_USER") ?: "", "pass" => getenv("HUNGER_DB_PASS") ?: "", "name" => getenv("HUNGER_DB_NAME") ?: ""];
    if (in_array("", $productionDatabase, true)) throw new RuntimeException("Configure HUNGER_DB_HOST, HUNGER_DB_USER, HUNGER_DB_PASS e HUNGER_DB_NAME no ambiente de produção.");
    define("CONF_DB_HOST", $productionDatabase["host"]);
    define("CONF_DB_PORT", (int)(getenv("HUNGER_DB_PORT") ?: 3306));
    define("CONF_DB_USER", $productionDatabase["user"]);
    define("CONF_DB_PASS", $productionDatabase["pass"]);
    define("CONF_DB_NAME", $productionDatabase["name"]);
}

define("CONF_APP_ENV", $hungerEnvironment);
define("CONF_APP_DEBUG", filter_var(getenv("APP_DEBUG") ?: false, FILTER_VALIDATE_BOOL));
define("CONF_APP_URL", rtrim(getenv("APP_URL") ?: "", "/"));
// Programa de rotas próprio (docs/ROTAS.md). Vazio: o aplicativo do entregador fica sem o caminho.
define("CONF_ROUTES_URL", rtrim(getenv("HUNGER_ROUTES_URL") ?: "", "/"));
define("CONF_BASE_DOMAIN", strtolower(getenv("HUNGER_BASE_DOMAIN") ?: "hunger.lab"));

date_default_timezone_set(getenv("APP_TIMEZONE") ?: "America/Sao_Paulo");

const CONF_PRODUCT_NAME = "Hunger";
const CONF_PRODUCT_TAGLINE = "Delivery do seu jeito";
const CONF_PRODUCT_SLOGAN = "Mais do que comida. Momentos.";

const CONF_ROOT = __DIR__ . "/../..";
const CONF_VIEW_PATH = CONF_ROOT . "/container/site/hunger/v1";
const CONF_VIEW_EXT = "php";

const CONF_DATE = "d/m/Y";
const CONF_DATE_BR = "d/m/Y H:i:s";
const CONF_DATE_APP = "Y-m-d H:i:s";
const CONF_UPLOAD_DIR = "storage";
const CONF_PASSWD_MIN_LEN = 8;
const CONF_PASSWD_MAX_LEN = 72;
const CONF_PASSWD_ALGO = PASSWORD_DEFAULT;
const CONF_PASSWD_OPTION = ["cost" => 11];
