<?php $this->layout('default', $this->data()); ?>
<section class="wrap page"><h1><?= $this->e($q !== '' ? 'Resultados para "' . $q . '"' : $title) ?></h1>
    <form class="search" id="busca" action="<?= url('/' . $current) ?>"><?= \Source\Support\Icon::svg('search', 21) ?><label class="sr" for="q">Buscar</label><input id="q" type="search" name="q" value="<?= $this->e($q) ?>" placeholder="Buscar pratos, restaurantes ou mercados"><button class="btn btn-yellow btn-sm">Buscar</button></form>
    <div class="chips"><a href="<?= url('/' . $current) ?>"<?= $cuisine === '' ? ' aria-current="true"' : '' ?>>Tudo</a><?php foreach ($cuisines as $c): ?><a href="<?= url('/' . $current . '?categoria=' . $c->slug) ?>"<?= $cuisine === $c->slug ? ' aria-current="true"' : '' ?>><?= $this->e($c->name) ?></a><?php endforeach; ?></div>
    <?php if (isset($_GET['endereco'])): ?><p class="message warning">A loja confirma se entrega no seu bairro, com a taxa e o tempo, quando você finaliza o pedido.</p><?php endif; ?>
    <?php if ($stores): ?><div class="stores"><?php foreach ($stores as $s) { $this->insert('components/card', ['s' => $s]); } ?></div>
    <?php else: ?><p class="empty">Nenhuma loja encontrada. Tente outra busca ou categoria.</p><?php endif; ?></section>
