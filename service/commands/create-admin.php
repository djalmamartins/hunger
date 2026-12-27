<?php

/**
 * Cria (ou promove) uma pessoa da equipe Hunger com acesso ao CMS. Usado na instalação, quando ainda não há ninguém:
 *   php service/commands/create-admin.php voce@exemplo.com "Seu Nome"
 * A senha é pedida no terminal, sem aparecer na tela. Conta que já existe mantém a senha que tem.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$email = mb_strtolower(trim((string)($argv[1] ?? '')));
$name = trim((string)($argv[2] ?? ''));
if (!is_email($email) || mb_strlen($name) < 3) {
    fwrite(STDERR, "Uso: php service/commands/create-admin.php email \"Nome completo\"\n");
    exit(2);
}
$pdo = Source\Core\Connect::getInstance();
$stmt = $pdo->prepare('SELECT id FROM users WHERE email = :e');
$stmt->execute(['e' => $email]);
$id = (int)$stmt->fetchColumn();
if ($id === 0) {
    fwrite(STDOUT, 'Senha (8 caracteres ou mais): ');
    $tty = stream_isatty(STDIN);
    $tty && shell_exec('stty -echo');
    $password = rtrim((string)fgets(STDIN), "\r\n");
    $tty && shell_exec('stty echo');
    fwrite(STDOUT, "\n");
    try {
        $id = Source\Services\Accounts::create($name, $email, '', $password)->id;
    } catch (Source\Support\ValidationError $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    }
}
$pdo->prepare('UPDATE users SET is_platform_admin = 1 WHERE id = :id')->execute(['id' => $id]);
Source\Support\Audit::record('platform admin (cli)', 'users', $id, null, ['email' => $email]);
echo 'Pronto. Entre em ' . Source\Support\Surface::url('cms', '/entrar') . "\n";
