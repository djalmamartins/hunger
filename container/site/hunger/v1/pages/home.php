<?php $this->layout('default', $this->data()); use Source\Support\Icon; ?>
<section class="hero"><div class="hero-photo"><img src="<?= asset('img/hero.webp') ?>" alt="Cozinheiro sorrindo ao colocar o pedido em uma sacola do Hunger" width="1263" height="975" fetchpriority="high"></div>
    <div class="wrap hero-in">
        <p class="eyebrow">Delivery do seu jeito</p>
        <h1>Deu fome?<br>Vai de <em>Hunger.</em></h1>
        <p class="lead">Descubra restaurantes, mercados e sabores perto de você. Peça em poucos toques e acompanhe tudo em tempo real.</p>
        <form class="find" action="<?= url('/restaurantes') ?>" data-find><label class="sr" for="end">Seu endereço</label><?= Icon::svg('pin', 21) ?><input id="end" name="endereco" placeholder="Digite seu endereço" autocomplete="street-address"><button class="btn btn-yellow btn-pill"><?= Icon::svg('search', 21) ?><span>Encontrar comida</span></button></form>
        <button class="locate" type="button" data-locate><?= Icon::svg('target', 19) ?><span>Usar minha localização atual</span></button>
        <ul class="stats"><?php foreach ($stats as $i => [$value, $label]): ?><li><i><?= Icon::svg(['cutlery', 'star', 'clock'][$i], 23, '', $i === 1) ?></i><span><b><?= $this->e($value) ?><?php if ($i === 1): ?> <?= Icon::svg('star', 15, '', true) ?><?php endif; ?></b><?= $label ?></span></li><?php endforeach; ?></ul>
    </div>
    <p class="script hero-script" aria-hidden="true">Mais<br>do que comida.<br>Momentos.</p>
</section>
<section class="wrap cats" aria-label="Categorias"><?php foreach ($cuisines as $c): ?><a href="<?= url($c->slug === 'mercado' ? '/mercados' : '/restaurantes?categoria=' . $c->slug) ?>"><img src="<?= asset($c->image) ?>" alt="" width="84" height="84"><span><?= $this->e($c->name) ?></span></a><?php endforeach; ?><a href="<?= url('/restaurantes') ?>"><i><?= Icon::svg('more', 34, 'dots') ?></i><span>Ver mais</span></a></section>
<section class="wrap promos">
    <article class="promo promo-dark"><img src="<?= asset('img/banner-burger.webp') ?>" alt="" width="636" height="379" loading="lazy"><div><h2>Sabor em<br>dobro!</h2><p>Ofertas especiais<br>todos os dias.</p><a class="btn btn-yellow btn-pill" href="<?= url('/promocoes') ?>">Ver promoções <?= Icon::svg('arrow', 18) ?></a></div><?php if (!empty($maxOff)): ?><strong class="off">ATÉ<b><?= (int)$maxOff ?>%</b>OFF</strong><?php endif; ?></article>
    <article class="promo promo-yellow"><img src="<?= asset('img/banner-mercado.webp') ?>" alt="" width="446" height="422" loading="lazy"><div><h2>Mercado também é Hunger.</h2><p>Tudo o que você precisa, na sua casa, rapidinho.</p><a class="btn btn-dark btn-pill" href="<?= url('/mercados') ?>">Comprar agora <?= Icon::svg('arrow', 18) ?></a></div></article>
</section>
<section class="ask"><div class="wrap"><h2>Qual é a sua fome?</h2><?php $this->insert('components/wants'); ?></div></section>
<div class="how-app">
<section class="how"><div class="wrap"><p class="eyebrow">Como funciona</p><h2>É simples, do seu jeito.</h2>
    <ol><?php foreach ([['pin', 'Informe seu endereço'], ['bag', 'Escolha o que você quer'], ['moto', 'Acompanhe em tempo real'], ['smile', 'Receba e aproveite']] as $i => [$icon, $text]): ?><li><i><?= Icon::svg($icon, 29) ?></i><span><b><?= $i + 1 ?></b><?= $text ?></span></li><?php endforeach; ?></ol></div></section>
<section class="app"><div class="wrap"><p class="eyebrow">App Hunger</p><h2>Comida boa<br>aonde você estiver.</h2><p>Instale o Hunger direto do navegador e peça em poucos toques.</p>
    <div class="app-get"><button class="btn btn-store" type="button" data-install><?= Icon::svg('down', 20) ?><span><small>Instalar no</small>seu celular</span></button><span class="soon">App Store e Google Play em breve</span></div></div></section>
<?php $this->insert('components/fones'); ?>
<p class="script how-script" aria-hidden="true">Seu<br>momento<br>mais simples</p><p class="script app-script" aria-hidden="true">Acompanhe<br>tudo em<br>tempo real</p>
</div>
<?php if ($featured): ?><section class="wrap block"><div class="block-head"><div><p class="eyebrow">Restaurantes em destaque</p><h2>Grandes sabores perto de você.</h2></div><a class="more" href="<?= url('/restaurantes') ?>">Ver todos <?= Icon::svg('arrow', 19) ?></a></div>
    <div class="stores six"><?php foreach ($featured as $s) { $this->insert('components/card', ['s' => $s]); } ?></div></section><?php endif; ?>
<?php if ($testimonials): ?><section class="says"><div class="wrap"><div><p class="eyebrow">O que nossos clientes dizem</p><h2>Mais do que entregas, boas histórias.</h2></div>
    <?php foreach ($testimonials as $t): ?><figure><?php if ($t->photo): ?><img src="<?= asset($t->photo) ?>" alt="" width="72" height="72" loading="lazy"><?php endif; ?><blockquote>“<?= $this->e($t->text) ?>”<figcaption><?= $this->e($t->name) ?></figcaption><?= Icon::stars(5) ?></blockquote></figure><?php endforeach; ?></div></section><?php endif; ?>
