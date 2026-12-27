<?php $this->layout('default', $this->data()); $heading = 'Entrar'; ?>
<section class="page auth"><div class="auth-card"><?php require CONF_ROOT . '/container/shared/login-form.php'; ?><p class="center muted">Ainda não tem conta? <a class="link" href="<?= url('/cadastro') ?>">Criar minha conta</a></p></div></section>
