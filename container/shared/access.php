<?php /** Criar a senha pelo link de acesso, em qualquer ambiente. @var ?\Source\Models\User $person @var string $token @var ?string $error */ ?>
<!doctype html>
<html lang="pt-BR"><head><title>Criar senha · Hunger</title><?php require __DIR__ . '/head.php'; ?><meta name="robots" content="noindex"></head>
<body class="auth"><main class="auth-card"><img src="<?= asset('brand/hunger-logo.svg') ?>" alt="Hunger" width="150">
<?php if ($person === null): ?><h1>Este link não vale mais</h1><p class="muted center">Ele venceu ou já foi usado. Peça um novo a quem enviou.</p><a class="btn btn-yellow" href="<?= url('/entrar') ?>">Ir para a entrada</a>
<?php else: ?><h1>Olá, <?= esc($person->firstName()) ?>!</h1><p class="muted center">Crie a sua senha para entrar com <b><?= esc($person->email) ?></b>.</p>
<?php if ($error !== null): ?><p class="alert" role="alert"><?= esc($error) ?></p><?php endif; ?>
<form method="post" action="<?= url('/acesso/' . $token) ?>" class="form"><?= csrf_input() ?>
    <input type="email" class="sr" tabindex="-1" aria-hidden="true" autocomplete="username" readonly value="<?= esc($person->email) ?>">
    <label>Nova senha (8 caracteres ou mais)<input type="password" name="password" minlength="<?= CONF_PASSWD_MIN_LEN ?>" autocomplete="new-password" required></label>
    <label>Repita a senha<input type="password" name="again" autocomplete="new-password" required></label>
    <button class="btn btn-yellow btn-block">Criar senha</button></form><?php endif; ?></main></body></html>
