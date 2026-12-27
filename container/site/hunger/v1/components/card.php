<?php /** Cartão de loja. @var object $s @var list<int> $favorites */ use Source\Support\Icon; $fav = in_array((int)$s->id, $favorites, true); ?>
<article class="store<?= $s->open ? '' : ' is-closed' ?>">
    <a href="<?= url('/loja/' . $s->slug) ?>">
        <span class="store-img"><?php if ($s->cover): ?><img src="<?= asset($s->cover) ?>" alt="" loading="lazy" width="490" height="235"><?php endif; ?><?php if (!$s->open): ?><em>Fechada agora</em><?php endif; ?></span>
        <h3><?= $this->e($s->name) ?></h3>
        <p><span class="rate"><?= Icon::svg('star', 16, 'on', true) ?><?= $s->rating !== null ? str_replace('.', ',', $s->rating) : 'Nova' ?></span><?php if ($s->eta_min): ?><span><?= (int)$s->eta_min ?>–<?= (int)$s->eta_max ?> min</span><?php endif; ?><span class="price" aria-label="Faixa de preço <?= (int)$s->price_level ?> de 3"><?= str_repeat('$', (int)$s->price_level) ?></span></p>
    </a>
    <button class="fav<?= $fav ? ' on' : '' ?>" type="button" data-fav="<?= (int)$s->id ?>" aria-pressed="<?= $fav ? 'true' : 'false' ?>" aria-label="Favoritar <?= $this->e($s->name) ?>"><?= Icon::svg('heart', 21) ?></button>
</article>
