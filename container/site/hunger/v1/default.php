<?php
/** Moldura do site: cabeçalho, conteúdo, rodapé e barra do celular. */
use Source\Support\Icon;

$overlay = !empty($overlay);
$nav = ['inicio' => ['Início', '/'], 'restaurantes' => ['Restaurantes', '/restaurantes'], 'mercados' => ['Mercados', '/mercados'], 'promocoes' => ['Promoções', '/promocoes']];
$more = ['mercados' => $nav['mercados'], 'promocoes' => $nav['promocoes'], 'hunger-mais' => ['Hunger+', '/hunger-mais'], 'sobre' => ['Sobre', '/sobre'], 'entregadores' => ['Entregadores', '/entregadores'], 'ajuda' => ['Ajuda', '/ajuda'], 'perfil' => $user ? ['Meu perfil', '/perfil'] : ['Entrar', '/entrar']];
$tabs = ['inicio' => ['Início', 'home', '/'], 'pedidos' => ['Pedidos', 'orders', '/pedidos'], 'favoritos' => ['Favoritos', 'heart', '/favoritos'], 'perfil' => ['Perfil', 'user', '/perfil']];
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <title><?= $this->e($title) ?> · Hunger</title>
    <?php require CONF_ROOT . '/container/shared/head.php'; ?>
    <meta name="description" content="<?= $this->e($description ?? 'Restaurantes, mercados e sabores perto de você. Peça em poucos toques e acompanhe tudo em tempo real.') ?>">
    <meta name="theme-color" content="#FFC400">
    <link rel="manifest" href="<?= asset('site/app.webmanifest') ?>">
    <link rel="stylesheet" href="<?= asset('site/site.css') ?>">
    <?php if ($current === 'inicio'): ?><link rel="stylesheet" href="<?= asset('site/fones.css') ?>"><?php endif; ?>
    <?php if (!empty($pitch)): ?><link rel="stylesheet" href="<?= asset('site/pitch.css') ?>"><?php endif; ?>
    <?php foreach ($styles ?? [] as $style): ?><link rel="stylesheet" href="<?= asset('site/' . $style . '.css') ?>"><?php endforeach; ?>
</head>
<body data-csrf="<?php csrf_input(); echo $this->e($_SESSION['csrf_token'] ?? ''); ?>" data-user="<?= $user ? 1 : 0 ?>">
<a class="sr" href="#conteudo">Ir para o conteúdo</a>
<header class="top<?= $overlay ? ' top-over' : '' ?>">
    <div class="wrap top-in">
        <a href="<?= url('/') ?>" class="logo"><img src="<?= asset('brand/hunger-logo.svg') ?>" alt="Hunger, página inicial" width="150" height="45"></a>
        <nav class="nav" aria-label="Principal"><?php foreach ($nav as $id => [$label, $href]): ?><a href="<?= url($href) ?>"<?= $current === $id ? ' aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach; ?></nav>
        <div class="top-tools">
            <a class="tool" href="<?= url('/restaurantes') ?>#busca" aria-label="Buscar"><?= Icon::svg('search', 25) ?></a>
            <button class="tool cart-open" type="button" aria-label="Abrir carrinho" data-cart-open><?= Icon::svg('bag', 25) ?><b data-cart-count hidden></b></button>
            <?php if ($user): ?>
            <a class="btn btn-ghost hide-m" href="<?= url('/pedidos') ?>">Pedidos</a><a class="btn btn-yellow btn-pill hide-m" href="<?= url('/perfil') ?>"><?= $this->e($user->firstName()) ?></a>
            <?php else: ?>
            <a class="btn btn-ghost" href="<?= url('/entrar') ?>">Entrar</a><a class="btn btn-yellow btn-pill hide-m" href="<?= url('/cadastro') ?>">Cadastre-se</a>
            <?php endif; ?>
            <button class="menu-open" type="button" aria-label="Abrir menu" aria-haspopup="dialog" data-menu-open><i></i><span>Menu</span></button>
        </div>
    </div>
</header>
<main id="conteudo">
    <?php if ($note = flash()): ?><div class="wrap note"><?= $note ?></div><?php endif; ?>
    <?= $this->section('content') ?>
</main>
<footer class="foot">
    <div class="wrap foot-in">
        <div class="foot-brand"><img src="<?= asset('brand/hunger-logo-negativa.svg') ?>" alt="Hunger" width="170" height="51"><p>Mais do que comida. Momentos.</p></div>
        <div><h2>Institucional</h2><a href="<?= url('/sobre') ?>">Sobre</a><a href="<?= url('/parceiros') ?>">Venda pelo Hunger</a><a href="<?= url('/entregadores') ?>">Seja entregador</a><a href="<?= url('/hunger-mais') ?>">Hunger+</a></div>
        <div><h2>Ajuda</h2><a href="<?= url('/ajuda') ?>">Central de ajuda</a><a href="<?= url('/termos') ?>">Termos de uso</a><a href="<?= url('/privacidade') ?>">Política de privacidade</a></div>
        <div class="foot-social"><h2>Siga a gente</h2><p><?php foreach (['instagram', 'facebook', 'tiktok', 'youtube', 'linkedin'] as $n) { echo Icon::svg($n, 24); } ?></p></div>
        <form class="foot-news" method="post" action="<?= url('/contato') ?>"><?= csrf_input() ?><input type="hidden" name="kind" value="newsletter">
            <label for="news"><h2>Receba novidades e promoções</h2></label>
            <div><input id="news" type="email" name="email" required placeholder="Seu e-mail"><button aria-label="Enviar"><?= Icon::svg('arrow', 18) ?></button></div></form>
    </div>
    <div class="wrap foot-end"><span>© <?= date('Y') ?> Hunger. Todos os direitos reservados.</span><span>Feito com <?= Icon::svg('heart', 15, '', true) ?> para bons momentos.</span></div>
</footer>
<nav class="tabs" aria-label="Atalhos"><?php foreach ($tabs as $id => [$label, $icon, $href]): ?><a href="<?= url($href) ?>"<?= $current === $id ? ' aria-current="page"' : '' ?>><?= Icon::svg($icon, 23) ?><?= $label ?></a><?php endforeach; ?></nav>
<dialog class="cart" data-cart aria-label="Meu pedido"><div class="cart-in">
    <header><h2>Meu pedido</h2><button type="button" data-cart-clear class="link">Limpar</button><button type="button" data-cart-close class="tool" aria-label="Fechar"><?= Icon::svg('close', 22) ?></button></header>
    <p class="cart-store" data-cart-store></p><div class="cart-items" data-cart-items></div>
    <footer><p><span>Subtotal</span><b data-cart-subtotal></b></p><a class="btn btn-yellow btn-block" href="<?= url('/finalizar') ?>" data-cart-go>Continuar <?= Icon::svg('arrow', 18) ?></a></footer>
</div></dialog>
<dialog class="fullmenu" data-menu aria-label="Menu"><div class="wrap menu-in">
    <div class="menu-top"><a href="<?= url('/') ?>"><img src="<?= asset('brand/hunger-logo-negativa.svg') ?>" alt="Hunger, página inicial" width="150" height="45"></a><button class="tool" type="button" aria-label="Fechar menu" data-menu-close><?= Icon::svg('close', 24) ?></button></div>
    <h2>Qual é a sua fome?</h2><?php $this->insert('components/wants'); ?>
    <nav class="menu-more" aria-label="Mais páginas"><?php foreach ($more as $id => [$label, $href]): ?><a href="<?= url($href) ?>"<?= $current === $id ? ' aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach; ?></nav>
</div></dialog>
<script src="<?= asset('shared/cep.js') ?>" defer></script><script src="<?= asset('shared/choices.js') ?>" defer></script><script src="<?= asset('site/site.js') ?>" defer></script>
</body>
</html>
