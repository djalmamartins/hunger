<?php

/**
 * Prepara o laboratório do zero, dentro do contêiner do CodeLab: cria o .env se faltar, aplica as migrations e grava a demonstração.
 *   php service/commands/lab-setup.php
 * Pode rodar de novo: o .env existente fica como está, e a demonstração só entra em banco sem empresas.
 */

declare(strict_types=1);

$root = dirname(__DIR__, 2);
if (!is_file($root . '/.env')) {
    $password = getenv('CODELAB_DB_ROOT_PASSWORD') ?: 'root';
    $env = strtr((string)file_get_contents($root . '/.env.example'), [
        "HUNGER_DB_USER=\n" => "HUNGER_DB_USER=root\n",
        "HUNGER_DB_PASS=\n" => 'HUNGER_DB_PASS="' . addcslashes($password, '"\\') . "\"\n",
        "HUNGER_2FA_KEY=\n" => 'HUNGER_2FA_KEY="' . base64_encode(random_bytes(32)) . "\"\n",
    ]);
    file_put_contents($root . '/.env', $env);
    chmod($root . '/.env', 0600);
    echo ".env criado com o banco do CodeLab.\n";
}
foreach (['logs', 'private', 'temp', 'uploads'] as $dir) {
    is_dir("{$root}/storage/{$dir}") || mkdir("{$root}/storage/{$dir}", 0775, true);
}
foreach (['database-migrate.php apply', 'lab-seed.php'] as $command) {
    passthru(escapeshellarg(PHP_BINARY) . " {$root}/service/commands/{$command}", $status);
    if ($status !== 0) {
        exit($status);
    }
}
