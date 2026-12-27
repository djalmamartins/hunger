<?php
/** Moldura do painel da loja, conforme o desenho original. */
use Source\Support\Icon;
$initials = mb_strtoupper(mb_substr($user->name, 0, 1) . mb_substr((string)strrchr(' ' . $user->name, ' '), 1, 1));
$openText = $open ? 'Loja aberta' : ((int)$store->is_paused ? 'Loja pausada' : 'Loja fechada');
$openNote = (int)$store->is_paused ? 'Pausada pela equipe' : ($within ? 'Dentro do horário programado' : 'Fora do horário programado');
$new = $counts['new'];
?>
<!doctype html>
<html lang="pt-BR">
<head><title><?= $this->e($title) ?> · <?= $this->e($store->name) ?> · Hunger</title><?php require CONF_ROOT . '/container/shared/head.php'; ?><link rel="stylesheet" href="<?= asset('painel/painel.css') ?>"></head>
<body class="<?= $current === 'pedidos' ? 'is-orders' : '' ?>">
<input type="checkbox" id="side" class="sr" aria-label="Abrir menu">
<aside class="side">
    <a class="side-logo" href="<?= url('/') ?>"><img src="<?= asset('brand/hunger-logo.svg') ?>" alt="Hunger" width="128" height="38"></a>
    <div class="shop-card"><div><?php if ($store->logo): ?><img src="<?= asset($store->logo) ?>" alt="" width="47" height="47"><?php else: ?><i><?= Icon::svg('store', 24) ?></i><?php endif; ?><span><b><?= $this->e($store->name) ?></b><small><?= $this->e($store->cuisine ?? 'Loja') ?></small></span></div>
        <<?= $canSettings ? 'a href="' . url('/horarios') . '"' : 'p' ?> class="shop-open <?= $open ? 'on' : '' ?>"><i><?= Icon::svg($open ? 'check' : 'pause', 11) ?></i><span><b><?= $openText ?></b><small><?= $openNote ?></small></span><?= $canSettings ? Icon::svg('right', 15) : '' ?></<?= $canSettings ? 'a' : 'p' ?>></div>
    <nav aria-label="Menu do painel"><?php foreach ($menu as $id => [$label, $icon, $href]): ?><a href="<?= url($href) ?>"<?= $current === $id ? ' aria-current="page"' : '' ?>><?= Icon::svg($icon, 20, '', $current === $id && $id === 'inicio') ?><span><?= $label ?></span><?php if ($id === 'pedidos' && $new): ?><b class="badge" data-new><?= $new ?></b><?php endif; ?></a><?php endforeach; ?></nav>
    <div class="side-end"><a href="<?= url('/ajuda') ?>"<?= $current === 'ajuda' ? ' aria-current="page"' : '' ?>><?= Icon::svg('help', 20) ?><span>Ajuda e suporte</span></a>
        <?php if ($current === 'pedidos'): ?><div class="side-ad"><img src="<?= asset('brand/hunger-logo-negativa.svg') ?>" alt="Hunger" width="66" height="20"><p>Juntos alimentamos<br>mais momentos.</p></div><?php endif; ?>
        <details class="me"><summary><i><?= $this->e($initials) ?></i><span><b><?= $this->e($user->name) ?></b><small><?= $this->e($role) ?></small></span><?= Icon::svg('chevron', 16) ?></summary><form method="post" action="<?= url('/sair') ?>"><?= csrf_input() ?><button><?= Icon::svg('logout', 18) ?>Sair</button></form></details></div>
</aside>
<label for="side" class="veil" aria-hidden="true"></label>
<div class="main">
<header class="bar"><label for="side" class="burger" aria-hidden="true"><?= Icon::svg('menu', 24) ?></label>
    <form class="search" action="<?= url('/pedidos') ?>"><?= Icon::svg('search', 17) ?><label class="sr" for="top-q">Buscar pedidos</label><input id="top-q" type="search" name="q" placeholder="Buscar pedidos, clientes ou produtos..."></form>
    <div class="bar-end">
    <?php if (count($stores) > 1): ?><form method="post" action="<?= url('/loja/trocar') ?>"><?= csrf_input() ?><label class="sr" for="loja">Loja</label><select id="loja" name="store" data-auto><?php foreach ($stores as $s): ?><option value="<?= $s->uuid ?>"<?= $s->uuid === $store->uuid ? ' selected' : '' ?>><?= $this->e($s->name) ?></option><?php endforeach; ?></select></form><?php endif; ?>
    <a class="bell" href="<?= url('/pedidos') ?>" aria-label="<?= $new ?> pedidos novos"><?= Icon::svg('bell', 23) ?><?php if ($new): ?><b><?= $new ?></b><?php endif; ?></a>
    <details class="state"><summary><i class="<?= $open ? 'on' : '' ?>"></i><?= $openText ?><?= Icon::svg('chevron', 15) ?></summary><div><p><?= $openNote ?></p><?php if ($canSettings): ?><form method="post" action="<?= url('/loja/pausar') ?>"><?= csrf_input() ?><input type="hidden" name="paused" value="<?= (int)$store->is_paused ? '' : 1 ?>"><button class="btn btn-sm <?= (int)$store->is_paused ? 'btn-yellow' : 'btn-gray' ?> btn-block"><?= (int)$store->is_paused ? 'Voltar a receber pedidos' : 'Pausar a loja agora' ?></button></form><?php endif; ?></div></details></div>
</header>
<main><?= flash() ?><?php if ($store->status === 'draft'): ?><p class="message warning">Sua loja está em preparação e ainda não aparece para os clientes. Complete os dados, os horários, a área de entrega e o cardápio. A equipe Hunger confere e coloca no ar.</p><?php endif; ?><?= $this->section('content') ?></main>
</div>
<script src="<?= asset('painel/painel.js') ?>" defer></script>
</body></html>
