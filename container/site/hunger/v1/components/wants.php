<?php /** As três fomes: quem quer comer, vender ou entregar. Usado no menu e, com textos maiores, na página Sobre. @var list<array>|null $wants nome, texto, endereço, foto e enquadramento */
use Source\Support\Icon;

$wants ??= [
    ['Fome de comer', 'Restaurantes e mercados perto de você.', '/restaurantes', 'img/burger.webp', '50% 45%'],
    ['Fome de vender', 'Sua loja recebendo pedidos por aqui.', '/parceiros', 'img/cozinha.webp', '50% 34%'],
    ['Fome de rodar', 'A fome é deles. O corre é seu.', '/entregadores', 'img/mochila.webp', '60% 40%'],
]; ?>
<div class="wants"><?php foreach ($wants as [$name, $text, $href, $photo, $focus]): ?><a class="want" href="<?= url($href) ?>"><span class="want-pic"><img src="<?= asset($photo) ?>" alt="" loading="lazy" style="object-position:<?= $focus ?>"></span><b><?= $name ?> <?= Icon::svg('arrow', 22) ?></b><small><?= $text ?></small></a><?php endforeach; ?></div>
