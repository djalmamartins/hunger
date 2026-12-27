<?php /** Celulares da página inicial, desenhados em HTML e CSS (fones.css): inteiros e nítidos em qualquer tamanho. */
use Source\Support\Icon;
$bg = static fn(string $file): string => 'style="background-image:url(' . asset('img/' . $file . '.webp') . ')"'; ?>
<div class="fones" role="img" aria-label="Telas do Hunger no celular: página inicial e pedido a caminho"><div class="fone fone-b" aria-hidden="true"><div class="tela">
    <p class="fone-bar"><b>9:41</b><i></i></p><p class="fone-t"><?= Icon::svg('left', 16) ?>Pedido em andamento</p>
    <div class="mapa"><i class="rota"></i><i class="casa"><?= Icon::svg('home', 14) ?></i><i class="moto"><?= Icon::svg('moto', 18) ?></i><i class="loja"><?= Icon::svg('cutlery', 13) ?></i></div>
    <div class="folha"><h3>Seu pedido está a caminho</h3><p>Previsão de entrega</p><strong>12 min</strong><ol><?php foreach (['Confirmado', 'Em preparo', 'A caminho', 'Entregue'] as $i => $step): ?><li<?= $i < 3 ? ' class="ok"' : '' ?>><i></i><?= $step ?></li><?php endforeach; ?></ol>
    <div class="quem"><i <?= $bg('pessoas/entregador') ?>></i><span><b>Carlos Silva</b>Seu entregador</span><em><?= Icon::svg('phone', 14) ?></em></div></div></div></div>
<div class="fone fone-a" aria-hidden="true"><div class="tela">
    <p class="fone-bar"><b>9:41</b><i></i></p><div class="fone-l"><i class="marca" style="background-image:url(<?= asset('brand/hunger-logo.svg') ?>)"></i><?= Icon::svg('bell', 17) ?><?= Icon::svg('bag', 17) ?></div>
    <p class="fone-e"><?= Icon::svg('pin', 13) ?>Rua das Flores, 123</p><p class="fone-q"><?= Icon::svg('search', 13) ?>Buscar restaurantes</p>
    <div class="fone-d"><i <?= $bg('burger') ?>></i><b>Todo dia é<br>um bom dia<br>para pedir</b><em><?= Icon::svg('arrow', 13) ?></em></div>
    <div class="fone-c"><?php foreach (['hamburguer' => 'Hambúrguer', 'pizza' => 'Pizza', 'japonesa' => 'Japonesa', 'saudavel' => 'Saudável'] as $file => $name): ?><span><i <?= $bg('categorias/' . $file) ?>></i><?= $name ?></span><?php endforeach; ?></div>
    <h3>Restaurantes em destaque</h3><div class="fone-r"><?php foreach ([['burger-house', 'Burger House', '4,8', '30–40'], ['massa', 'Esobor da Massa', '4,7', '25–35']] as [$file, $name, $rate, $time]): ?><span><i <?= $bg('pratos/' . $file) ?>></i><b><?= $name ?></b><small><?= Icon::svg('star', 10, '', true) ?><?= $rate ?> · <?= $time ?> min</small></span><?php endforeach; ?></div>
    <p class="fone-n"><?php foreach (['home' => 'Início', 'orders' => 'Pedidos', 'heart' => 'Favoritos', 'user' => 'Perfil'] as $icon => $name): ?><span><?= Icon::svg($icon, 16) ?><?= $name ?></span><?php endforeach; ?></p></div></div></div>
