<?php $this->layout('default', $this->data()); ?>
<section class="wrap page"><h1>Promoções</h1><?php if ($products): ?><div class="deals"><?php foreach ($products as $p): $off = (int)round((1 - $p->promo_price / $p->price) * 100); ?>
<a class="deal" href="<?= url('/loja/' . $p->store_slug) ?>#p-<?= $p->uuid ?>"><?php if ($p->image): ?><img src="<?= asset($p->image) ?>" alt="" loading="lazy"><?php endif; ?><span><small><?= $this->e($p->store) ?></small><b><?= $this->e($p->name) ?></b><span class="now"><?= money(cents($p->promo_price)) ?> <s><?= money(cents($p->price)) ?></s></span></span><em><?= $off ?>% OFF</em></a><?php endforeach; ?></div>
<?php else: ?><p class="empty">Nenhuma promoção no ar agora. Volte mais tarde.</p><?php endif; ?></section>
