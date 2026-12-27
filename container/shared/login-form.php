<?php /** Formulário de entrada usado por todos os ambientes. @var string $heading */ ?>
<h1><?= empty($code) ? esc($heading) : 'Código de verificação' ?></h1>
<?= flash() ?>
<?php if (!empty($error)): ?><p class="alert" role="alert"><?= esc($error) ?></p><?php endif; ?>
<?php if (empty($code)): ?>
<form method="post" action="<?= url('/entrar') ?>" class="form">
    <?= csrf_input() ?>
    <label>E-mail<input type="email" name="email" autocomplete="username" required value="<?= esc($email ?? '') ?>"></label>
    <label>Senha<input type="password" name="password" autocomplete="current-password" required></label>
    <button class="btn btn-yellow btn-block">Entrar</button>
</form>
<?php else: ?>
<form method="post" action="<?= url('/entrar/codigo') ?>" class="form">
    <?= csrf_input() ?>
    <label>Código do aplicativo autenticador<input name="code" inputmode="numeric" autocomplete="one-time-code" required></label>
    <button class="btn btn-yellow btn-block">Confirmar</button>
</form>
<?php endif; ?>
