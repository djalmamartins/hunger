<!doctype html>
<html lang="pt-BR"><head><title><?= esc($title) ?> · Hunger</title><?php require __DIR__ . '/head.php'; ?></head>
<body class="auth"><main class="auth-card center"><img src="<?= asset('brand/hunger-logo.svg') ?>" alt="Hunger" width="150"><h1><?= esc($title) ?></h1><p class="muted"><?= esc($text) ?></p><a class="btn btn-yellow" href="<?= url($home) ?>">Voltar ao início</a></main></body></html>
