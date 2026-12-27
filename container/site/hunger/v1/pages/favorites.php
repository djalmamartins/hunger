<?php $this->layout('default', $this->data()); ?>
<section class="wrap page"><h1>Favoritos</h1><?php if ($stores): ?><div class="stores"><?php foreach ($stores as $s) { $this->insert('components/card', ['s' => $s]); } ?></div><?php else: ?><p class="empty">Toque no coração de uma loja para guardar aqui.</p><?php endif; ?></section>
