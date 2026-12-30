<?php /** Sobre o Hunger: só fala do que o sistema já faz; o que falta fica em "Vem aí". */
$this->layout('default', $this->data()); use Source\Support\Icon;
$people = [
    ['burger.webp', 'Fome de comer', 'Quem pede', 'Escolhe entre restaurantes e mercados da cidade, monta o pedido do seu jeito e acompanha cada etapa pelo celular.', '/restaurantes', 'Ver restaurantes'],
    ['pratos/bowl.webp', 'Fome de vender', 'Quem prepara', 'Recebe os pedidos em um painel só, cuida do cardápio, dos horários e dos bairros que atende.', '/parceiros', 'Vender pelo Hunger'],
    ['mochila.webp', 'Fome de rodar', 'Quem entrega', 'Vai de moto, bike ou carro, vê o valor da corrida antes de aceitar e decide quando quer rodar.', '/entregadores', 'Ser entregador'],
];
$steps = [
    ['Deu fome', 'Você escolhe a loja, monta o pedido e diz se quer receber ou retirar.'],
    ['Foi para o fogo', 'A loja confirma e começa o preparo. Você acompanha cada etapa na sua tela.'],
    ['Saiu na mão certa', 'O entregador do Hunger fala um código na loja, e ela confere antes de entregar a sacola.'],
    ['Bom apetite', 'Você fala o seu código com o pedido na sua frente. Pronto, chegou a quem tinha que chegar.'],
];
$bill = [
    ['store', 'A loja', 'Fica com o valor dos produtos, menos a comissão. Se ela ganhar algo com a entrega, o quadro mostra quanto.'],
    ['moto', 'O entregador', 'Recebe o valor da corrida, sem comissão do Hunger. Quando a entrega é da equipe da loja, é ela quem paga.'],
    ['smile', 'O Hunger', 'Recebe uma comissão sobre os produtos, paga pela loja.'],
];
$promises = [
    ['Conta aberta', 'Preço, entrega e desconto aparecem antes de você confirmar. Sem surpresa depois do cafezinho.'],
    ['Respeito com quem entrega', 'A entrega é na portaria ou no portão, e ninguém é obrigado a subir. Se a falha não foi do entregador, ele recebe pela corrida.'],
    ['Porta aberta para quem precisa', 'Quem tem dificuldade de ir até a portaria marca “Preciso receber na porta”. Não custa nada a mais.'],
    ['Seu endereço não vira cardápio', 'O entregador vê seu nome, telefone e endereço completo só depois de aceitar a corrida. Terminou a entrega, perde o acesso.'],
    ['Opinião de quem comeu', 'Só avalia quem pediu e recebeu. E a loja pode responder.'],
];
// Sem o logo da Apple e do Google: os selos oficiais só entram quando o aplicativo estiver na loja, com o link (docs/DESIGN.md).
$apps = [
    ['Para pedir', 'Escolha, peça e acompanhe tudo pelo celular.'],
    ['Para entregar', 'Receba corridas, siga a rota e veja os seus ganhos.'],
];
$now = ['Pedidos em restaurantes e mercados', 'Entrega ou retirada na loja', 'Pagamento na hora de receber, com Pix, cartão ou dinheiro', 'Acompanhamento do pedido, etapa por etapa'];
$next = ['Aplicativos na App Store e no Google Play', 'Hunger+, o clube de vantagens', 'Novas cidades, uma de cada vez'];
?>
<section class="ab-hero"><div class="ab-hero-text"><p class="eyebrow">Sobre o Hunger</p><h1>Comida conecta pessoas.</h1><p>O Hunger é o delivery que junta quem pede, quem prepara e quem entrega. Começa em Conselheiro Lafaiete, Minas Gerais, com uma ideia simples: a comida boa da cidade merece chegar bem, e todo mundo no caminho merece sair ganhando.</p>
    <p class="ab-acts"><a class="btn btn-yellow btn-pill" href="<?= url('/restaurantes') ?>">Matar a fome <?= Icon::svg('arrow', 20) ?></a><a class="btn btn-pill ab-line" href="#caminho">Ver como funciona</a></p></div>
    <div class="ab-hero-photo"><img src="<?= asset('img/cozinha.webp') ?>" alt="Cozinheiro sorrindo ao colocar a comida em uma sacola do Hunger" width="941" height="1292" fetchpriority="high"></div></section>
<section class="wrap ab-people"><h2>Três fomes, uma mesa só.</h2><div><?php foreach ($people as [$photo, $hunger, $who, $text, $href, $action]): ?>
    <article><img src="<?= asset('img/' . $photo) ?>" alt="" loading="lazy"><h3><?= $hunger ?></h3><p><b><?= $who ?>.</b> <?= $text ?></p><a class="link" href="<?= url($href) ?>"><?= $action ?></a></article><?php endforeach; ?></div></section>
<section class="ab-path" id="caminho"><div class="wrap pitch-steps"><h2>Do “deu fome” ao “bom apetite”</h2><ol><?php foreach ($steps as [$name, $text]): ?><li><h3><?= $name ?></h3><p><?= $text ?></p></li><?php endforeach; ?></ol></div></section>
<section class="ab-money"><div class="wrap"><div><h2>A gente divide a conta na sua frente.</h2><p>Todo pedido de entrega ou retirada mostra para onde vai o seu dinheiro: a parte da loja, a de quem entregou e a do Hunger.</p><p>Na entrega, a ideia é o dinheiro ficar com quem entrega. Por isso o ganho da loja com ela começa em zero.</p></div>
    <div class="ab-bill"><h3>Para onde vai o seu dinheiro</h3><dl><?php foreach ($bill as [$icon, $name, $text]): ?><div><dt><?= Icon::svg($icon, 24) ?><?= $name ?></dt><dd><?= $text ?></dd></div><?php endforeach; ?></dl></div></div></section>
<section class="ab-ride" id="entregadores"><img src="<?= asset('img/mochila.webp') ?>" alt="Entregador de moto com capacete e mochila do Hunger" width="1254" height="1254" loading="lazy"><div><p class="eyebrow">Para motoboys e entregadores</p><h2><span>A fome é deles.</span> <span>O corre é seu.</span></h2><p>Rode pelo Hunger de moto, bike ou carro. O valor que aparece na corrida é seu, sem comissão do Hunger.</p>
    <ul><?php foreach (['Você vê o valor antes de aceitar', 'Fica disponível quando quiser', 'Já é motoboy de uma loja? Continua com ela e pega mais'] as $item): ?><li><?= Icon::svg('check', 22) ?><?= $item ?></li><?php endforeach; ?></ul>
    <a class="btn btn-yellow btn-pill" href="<?= url('/entregadores') ?>">Quero entrar no corre <?= Icon::svg('arrow', 20) ?></a></div></section>
<section class="wrap ab-promises"><h2>Do que a gente não abre mão</h2><dl><?php foreach ($promises as [$name, $text]): ?><div><dt><?= $name ?></dt><dd><?= $text ?></dd></div><?php endforeach; ?></dl></section>
<section class="pitch-fee ab-bite"><div class="wrap"><img src="<?= asset('brand/hunger-sorriso.svg') ?>" alt="A letra u do logo do Hunger, amarela e com uma mordida no topo" width="382" height="332" loading="lazy"><div><h2>Repara no nosso “u”.</h2><p>Hunger é fome, em inglês. E o “u” do nosso nome não resistiu: levou uma mordida.</p><p>Olhe de novo e ele vira um sorriso. É esse o caminho que a gente quer fazer todo dia, da fome ao sorriso.</p><p class="script" aria-hidden="true">Mais do que comida. Momentos.</p></div></div></section>
<section class="wrap ab-apps" id="aplicativos"><h2>O Hunger no seu bolso.</h2><div><?php foreach ($apps as [$name, $text]): ?>
    <div><h3><?= $name ?></h3><p><?= $text ?></p><ul class="app-stores"><?php foreach ([['phone-app', 'na', 'App Store'], ['play', 'no', 'Google Play']] as [$icon, $in, $store]): ?><li class="btn btn-store"><?= Icon::svg($icon, 26) ?><span><small>Em breve <?= $in ?></small><?= $store ?></span></li><?php endforeach; ?></ul></div><?php endforeach; ?></div>
    <p class="ab-install">Não quer esperar? <button class="link" type="button" data-install>Instale o site do Hunger no celular</button> <span role="status"></span></p></section>
<section class="wrap ab-place"><div><h2>De Lafaiete, uma mordida por vez.</h2><p>Preferimos fazer bem feito em uma cidade antes de chegar à próxima. Tem fome de Hunger na sua? <a class="link" href="<?= url('/parceiros') ?>">Cadastre a sua loja</a> ou <a class="link" href="<?= url('/entregadores') ?>">deixe seu contato para entregar</a>.</p></div>
    <div class="ab-lists"><div><h3>No cardápio</h3><ul><?php foreach ($now as $item): ?><li><?= Icon::svg('check', 22) ?><?= $item ?></li><?php endforeach; ?></ul></div><div><h3>No forno</h3><ul><?php foreach ($next as $item): ?><li><?= Icon::svg('clock', 22) ?><?= $item ?></li><?php endforeach; ?></ul></div></div></section>
<div class="ab-faq"><?php $this->insert('components/pitch-faq', ['heading' => 'Ficou com fome de saber?', 'questions' => [
    'Preciso criar conta para pedir?' => 'Para olhar as lojas e os cardápios, não. Para fechar o pedido, sim: é com a conta que você acompanha a entrega e guarda seus endereços.',
    'Como eu pago?' => 'Na entrega ou na retirada, com Pix, cartão ou dinheiro. Se for em dinheiro, avise para quanto precisa de troco.',
    'Quem define o preço da comida e da entrega?' => 'A loja. Ela cuida dos preços do cardápio e do valor da entrega em cada bairro. Você vê o total antes de confirmar.',
    'O Hunger tem aplicativo?' => 'Está a caminho da App Store e do Google Play. Enquanto isso, dá para instalar o Hunger no celular direto do navegador.',
    'Preciso de ajuda com um pedido. E agora?' => 'Acompanhe em Meus pedidos. Se precisar mudar algo, fale com a loja: o telefone aparece na página dela. A Central de ajuda explica o resto.',
]]); ?></div>
<section class="ab-end"><div class="wrap"><h2>E aí, deu fome?</h2><a class="btn btn-dark btn-pill" href="<?= url('/restaurantes') ?>">Encontrar comida <?= Icon::svg('arrow', 20) ?></a></div></section>
