<?php

declare(strict_types=1);

/**
 * Testes rodam sempre no banco *_test (Config recusa outro nome). A cada execução o banco é zerado,
 * as migrations são aplicadas e o seed fictício recria os dois clientes usados nos testes de isolamento.
 * HUNGER_TEST_DB_DISABLED=1 pula a preparação (só testes unitários).
 */
require dirname(__DIR__) . '/vendor/autoload.php';

// O PHPUnit carrega o autoload (e a Config) antes deste arquivo: o ambiente precisa vir de fora.
if (CONF_APP_ENV !== 'testing') {
    fwrite(STDERR, "Rode os testes com HUNGER_ENV=testing (composer test já faz isso).\n");
    exit(1);
}

if (getenv('HUNGER_TEST_DB_DISABLED') === '1') {
    return;
}

$pdo = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', CONF_DB_HOST, CONF_DB_PORT), CONF_DB_USER, CONF_DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$name = CONF_DB_NAME;
if (!str_ends_with($name, '_test')) {
    throw new RuntimeException('Banco de testes precisa terminar com _test.');
}
$pdo->exec("DROP DATABASE IF EXISTS `{$name}`");
$pdo->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

$php = escapeshellarg(PHP_BINARY);
$root = dirname(__DIR__);
foreach (['service/commands/database-migrate.php apply', 'service/commands/test-fixtures.php'] as $command) {
    exec("HUNGER_ENV=testing {$php} {$root}/{$command} 2>&1", $output, $status);
    if ($status !== 0) {
        throw new RuntimeException("Falha ao preparar o banco de testes ({$command}):\n" . implode("\n", $output));
    }
}
