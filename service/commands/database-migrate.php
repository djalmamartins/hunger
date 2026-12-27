<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$mode = $argv[1] ?? 'status';
if (!in_array($mode, ['status', 'apply', 'baseline', 'rollback'], true)) {
    fwrite(STDERR, "Uso: php service/commands/database-migrate.php [status|apply|baseline|rollback] [--until=AAAAMMDD_NNNN]\n");
    exit(2);
}

$envFile = $root . '/.env';
if (is_file($envFile)) {
    foreach (parse_ini_string((string)preg_replace('/^\s*#.*$/m', '', (string)file_get_contents($envFile)), false, INI_SCANNER_RAW) ?: [] as $key => $value) {
        if (getenv((string)$key) === false) putenv($key . '=' . (string)$value);
    }
}

$environment = getenv('HUNGER_ENV') ?: getenv('APP_ENV') ?: 'production';
$host = getenv('HUNGER_DB_HOST') ?: getenv('DB_HOST') ?: '';
$port = (int)(getenv('HUNGER_DB_PORT') ?: getenv('DB_PORT') ?: 3306);
$database = getenv('HUNGER_DB_NAME') ?: getenv('DB_NAME') ?: '';
$user = getenv('HUNGER_DB_USER') ?: getenv('DB_USER') ?: '';
$password = getenv('HUNGER_DB_PASS');
if ($password === false) $password = getenv('DB_PASS');
// Em testes o banco é sempre o *_test (mesma regra de source/Boot/Config.php).
if ($environment === 'testing') {
    $database = getenv('HUNGER_TEST_DB') ?: 'hunger_test';
    if (!str_ends_with($database, '_test')) {
        fwrite(STDERR, "O banco de testes deve terminar com _test.\n");
        exit(2);
    }
    $host = getenv('HUNGER_TEST_DB_HOST') ?: $host;
    $user = getenv('HUNGER_TEST_DB_USER') ?: $user;
    $testPassword = getenv('HUNGER_TEST_DB_PASS');
    if ($testPassword !== false && $testPassword !== '') $password = $testPassword;
}

if ($host === '' || $database === '' || $user === '' || $password === false) {
    fwrite(STDERR, "Banco não configurado. Defina DB_HOST, DB_PORT, DB_NAME, DB_USER e DB_PASS.\n");
    exit(2);
}
if ($mode === 'rollback' && $environment === 'production' && !in_array('--confirm-production', $argv, true)) {
    fwrite(STDERR, "Rollback em produção exige --confirm-production e backup prévio.\n");
    exit(2);
}
if ($mode === 'baseline' && $environment === 'production' && !in_array('--confirm-production', $argv, true)) {
    fwrite(STDERR, "Baseline em produção exige --confirm-production. Use somente se o schema já foi aplicado anteriormente.\n");
    exit(2);
}

try {
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $user,
        (string)$password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
        migration VARCHAR(190) NOT NULL PRIMARY KEY,
        checksum CHAR(64) NOT NULL,
        batch INT UNSIGNED NOT NULL,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $applied = [];
    foreach ($pdo->query('SELECT migration, checksum FROM schema_migrations') as $row) {
        $applied[$row['migration']] = $row['checksum'];
    }
    $directory = $root . '/database/migrations';
    $files = array_values(array_filter(glob($directory . '/*.sql') ?: [], static fn(string $file): bool => !str_ends_with($file, '.down.sql')));
    sort($files, SORT_STRING);
    // --until=20261108_0301 aplica só as migrations com nome menor ou igual ao prefixo
    // (para segurar uma fatia ainda em desenvolvimento sem bloquear as anteriores).
    $until = null;
    foreach ($argv as $arg) {
        if (str_starts_with($arg, '--until=')) $until = substr($arg, 8);
    }
    if ($until !== null && $until !== '') {
        $files = array_values(array_filter($files, static fn(string $file): bool => strncmp(basename($file), $until, strlen($until)) <= 0));
    }

    if ($mode === 'rollback') {
        $last = (int)$pdo->query('SELECT COALESCE(MAX(batch), 0) FROM schema_migrations')->fetchColumn();
        if ($last === 0) {
            echo "Nenhuma migration para reverter.\n";
            exit(0);
        }
        $rows = $pdo->prepare('SELECT migration FROM schema_migrations WHERE batch = :batch ORDER BY migration DESC');
        $rows->execute(['batch' => $last]);
        $delete = $pdo->prepare('DELETE FROM schema_migrations WHERE migration = :migration');
        foreach ($rows->fetchAll(PDO::FETCH_COLUMN) as $name) {
            $down = $directory . '/' . preg_replace('/\\.sql$/', '.down.sql', (string)$name);
            if (!is_file($down)) {
                throw new RuntimeException("Migration sem reversão: {$name}");
            }
            $sql = trim((string)file_get_contents($down));
            if ($sql !== '') $pdo->exec($sql);
            $delete->execute(['migration' => $name]);
            echo "[revertida] {$name}\n";
        }
        exit(0);
    }
    foreach ($files as $file) {
        $down = preg_replace('/\\.sql$/', '.down.sql', $file);
        if (!is_file((string)$down)) {
            throw new RuntimeException('Migration sem arquivo de reversão: ' . basename($file));
        }
    }
    $pending = [];
    $acceptedOld = is_file(__DIR__ . '/migration-checksums-aceitos.php') ? (array)require __DIR__ . '/migration-checksums-aceitos.php' : [];
    $labEnvironment = in_array(strtolower((string)$environment), ['local', 'lab', 'development', 'dev'], true);
    $fixChecksum = $pdo->prepare('UPDATE schema_migrations SET checksum = :checksum WHERE migration = :migration');
    foreach ($files as $file) {
        $name = basename($file);
        $checksum = hash_file('sha256', $file);
        if (isset($applied[$name])) {
            if (!hash_equals($applied[$name], $checksum)) {
                // Mudou só o comentário (lista em migration-checksums-aceitos.php): grava a soma atual e segue.
                if (in_array($applied[$name], (array)($acceptedOld[$name] ?? []), true)) {
                    $fixChecksum->execute(['checksum' => $checksum, 'migration' => $name]);
                    echo "[aplicada] {$name} (só o comentário mudou; soma atualizada)\n";
                    continue;
                }
                // No lab (APP_ENV local/lab/development), a migration costuma ter sido aplicada pelo branch ainda aberto e
                // mudado antes do merge (ADR 0802): avisa, grava a soma atual e segue. Em produção continua parando.
                if ($labEnvironment) {
                    $fixChecksum->execute(['checksum' => $checksum, 'migration' => $name]);
                    echo "[aviso] {$name} mudou depois de aplicada neste lab (aplicada pelo branch antes do merge). Soma atualizada; o SQL não foi rodado de novo.\n";
                    continue;
                }
                throw new RuntimeException("Migration alterada depois de aplicada: {$name}");
            }
            echo "[aplicada] {$name}\n";
        } else {
            echo "[pendente] {$name}\n";
            $pending[] = [$file, $name, $checksum];
        }
    }

    if ($mode === 'status') {
        echo count($pending) . " migration(s) pendente(s).\n";
        exit($pending ? 1 : 0);
    }

    $batch = (int)$pdo->query('SELECT COALESCE(MAX(batch), 0) + 1 FROM schema_migrations')->fetchColumn();
    $record = $pdo->prepare('INSERT INTO schema_migrations (migration, checksum, batch) VALUES (:migration, :checksum, :batch)');
    foreach ($pending as [$file, $name, $checksum]) {
        if ($mode === 'apply') {
            $sql = trim((string)file_get_contents($file));
            if ($sql !== '') $pdo->exec($sql);
        }
        $record->execute(['migration' => $name, 'checksum' => $checksum, 'batch' => $batch]);
        echo '[' . ($mode === 'apply' ? 'executada' : 'registrada') . "] {$name}\n";
    }
    echo $pending ? "Banco atualizado com sucesso.\n" : "Banco já está atualizado.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, "Falha na migration: {$exception->getMessage()}\n");
    exit(1);
}
