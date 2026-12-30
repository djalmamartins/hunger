<?php $this->layout('default', $this->data()); use Source\Platform\Commission; use Source\Platform\Modules; use Source\Support\Icon;
$this->insert('components/pitch-hero', ['eyebrow' => 'Hunger para lojas', 'lines' => ['A cidade tem fome.', 'Você tem a faca e o queijo.'],
    'lead' => 'Venda pelo Hunger em Conselheiro Lafaiete. A comissão é só sobre os produtos, e você faz a conta aqui mesmo, antes de entrar.',
    'action' => 'Quero vender', 'href' => '#cadastro', 'photo' => 'img/cozinha.webp', 'alt' => 'Cozinheiro colocando a comida em uma sacola do Hunger']);
[$low, $high] = [$plans[0] ?? null, $plans[1] ?? null];
// Venda mensal em que a mensalidade do segundo plano se paga com a comissão menor.
$even = count($plans) === 2 && $low['rate'] > $high['rate'] ? (int)ceil(($high['monthly'] - $low['monthly']) * 10000 / ($low['rate'] - $high['rate'])) : null;
$steps = [['O pedido cai no painel', 'Você vê os itens, a observação do cliente e a forma de pagamento. Aceita ou recusa.'],
    ['A cozinha faz a mágica', 'Um toque avisa que o preparo começou. Outro avisa que está pronto.'],
    ['A sacola sai com a pessoa certa', 'O entregador do Hunger fala um código, você compara com o do painel e libera.'],
    ['O cliente confirma que chegou', 'Ele diz o código dele na entrega. Fica registrado que o pedido foi entregue.']];
?>
<?php if ($plans !== []): ?>
<section class="wrap pitch-plans" id="planos"><h2>Você escolhe o tamanho da mordida.</h2><div><?php foreach ($plans as $i => $plan): $more = $i > 0 && array_diff($plans[$i - 1]['modules'], $plan['modules']) === []; ?>
    <article><h3><?= $this->e($plan['name']) ?></h3><p><?= $this->e($plan['description']) ?></p>
        <p class="pitch-price"><b><?= Commission::label($plan['rate']) ?>%</b><span>sobre os produtos<br><?= $plan['monthly'] > 0 ? '+ ' . money($plan['monthly']) . ' por mês' : 'sem mensalidade' ?></span></p>
        <?php if ($more): ?><p class="pitch-more">Tudo do <?= $this->e($plans[$i - 1]['name']) ?>, mais:</p><?php endif; ?>
        <ul><?php foreach ($more ? array_diff($plan['modules'], $plans[$i - 1]['modules']) : $plan['modules'] as $module): ?><li><?= Icon::svg('check', 20) ?><span><b><?= Modules::CATALOG[$module][0] ?></b><?= Modules::CATALOG[$module][1] ?></span></li><?php endforeach; ?></ul></article><?php endforeach; ?></div>
    <?php if ($even): ?><p class="pitch-even">Vende mais de <?= money($even) ?> em produtos por mês pelo Hunger? O <?= $this->e($high['name']) ?> já sai mais barato.</p><?php endif; ?>
    <p class="pitch-even">Não gostou do tempero? Saia quando quiser, sem multa.</p></section>
<section class="pitch-sum" id="conta" data-sum="<?= $this->e(json_encode(array_map(static fn(array $p): array => ['name' => $p['name'], 'rate' => $p['rate'], 'monthly' => $p['monthly']], $plans))) ?>"><div class="wrap"><div><h2>A conta chega antes do prato.</h2><p>Troque os números pelos da sua loja.</p>
    <form class="form"><?php if (count($plans) > 1): ?><fieldset><legend>Plano</legend><?php foreach ($plans as $i => $plan): ?><label><input type="radio" name="plan" value="<?= $i ?>"<?= $i === 0 ? ' checked' : '' ?>><span><?= $this->e($plan['name']) ?></span></label><?php endforeach; ?></fieldset><?php endif; ?>
        <div class="row2"><label>Produtos em um pedido (R$)<input name="products" inputmode="decimal" value="45,00" maxlength="10" autocomplete="off"></label><label>Pedidos por mês<input name="orders" inputmode="numeric" value="100" maxlength="5" autocomplete="off"></label></div>
        <div class="row2"><label>Você paga ao entregador (R$)<input name="courier" inputmode="decimal" value="7,00" maxlength="8" autocomplete="off"></label><label>Você quer ganhar com a entrega (R$)<input name="gain" inputmode="decimal" value="0,00" maxlength="8" autocomplete="off"></label></div>
        <p class="pitch-idea">No Hunger, a ideia é o dinheiro da entrega ficar com quem entrega. Por isso o ganho da loja começa em zero.</p></form></div>
    <div><div class="pitch-bill" aria-live="polite"><h3>Um pedido</h3><dl>
        <div><dt>Produtos</dt><dd data-out="products"></dd></div><div><dt>Entrega</dt><dd data-out="fee"></dd></div><div class="is-sum"><dt>O cliente paga</dt><dd data-out="paid"></dd></div>
        <div><dt>Entregador</dt><dd data-out="courier"></dd></div><div><dt>Comissão do Hunger<span data-out="rate"></span></dt><dd data-out="commission"></dd></div><div class="is-total"><dt>Fica para a loja</dt><dd data-out="net"></dd></div></dl>
        <h3 data-out="month"></h3><dl><?php foreach ($plans as $i => $plan): ?><div data-month="<?= $i ?>"><dt><?= $this->e($plan['name']) ?></dt><dd></dd></div><?php endforeach; ?></dl><p data-out="hint"></p></div>
        <small>Valores de exemplo. A conta não inclui ingredientes, impostos nem a taxa da sua maquininha. No mês, a mensalidade já está descontada.</small></div></div></section>
<?php endif; ?>
<section class="pitch-fee pitch-ride"><div class="wrap"><img src="<?= asset('brand/hunger-sorriso.svg') ?>" alt="" width="382" height="332" loading="lazy"><div><h2>A entrega é de quem corre.</h2><p>O Hunger não cobra comissão sobre a entrega. Você define, por bairro, quanto paga ao entregador e se quer ganhar algo com ela. O cliente vê no pedido a parte de cada um.</p>
    <dl><div><dt>Com o seu motoboy</dt><dd>Ele usa o aplicativo do Hunger de graça. O valor da entrega fica com a loja e vocês acertam entre vocês.</dd></div><div><dt>Com entregador do Hunger</dt><dd>Pedido pronto, a corrida toca para quem está mais perto da loja. Depende de haver entregador disponível na hora.</dd></div></dl></div></div></section>
<section class="wrap pitch-steps"><h2>Do pedido ao bom apetite</h2><ol><?php foreach ($steps as [$name, $text]): ?><li><h3><?= $name ?></h3><p><?= $text ?></p></li><?php endforeach; ?></ol></section>
<section class="pitch-join" id="cadastro"><div class="wrap"><div><h2>Bora pôr a mesa?</h2><p>Deixe seu contato. A equipe do Hunger fala com você, cadastra a loja e envia o acesso ao painel.</p>
    <h3>Para a loja entrar no ar</h3><ul><li><?= Icon::svg('store', 22) ?><span><b>Dados da loja</b>Endereço, telefone e horário de funcionamento</span></li><li><?= Icon::svg('menu-book', 22) ?><span><b>Cardápio</b>Pelo menos um produto com preço. Foto ajuda a dar fome</span></li><li><?= Icon::svg('moto', 22) ?><span><b>Entrega ou retirada</b>Os bairros que você atende e o valor de cada um, ou só retirada na loja</span></li></ul></div>
    <form class="form" method="post" action="<?= url('/contato') ?>"><?= csrf_input() ?><input type="hidden" name="kind" value="store">
        <label>Seu nome<input name="name" required maxlength="160" autocomplete="name"></label>
        <label>Celular com DDD<input name="phone" type="tel" required minlength="10" maxlength="20" autocomplete="tel-national" placeholder="(31) 90000-0000"></label>
        <label>E-mail<input type="email" name="email" required maxlength="160" autocomplete="email"></label>
        <div class="row2"><label>Nome da loja<input name="detail[]" required maxlength="80" autocomplete="organization"></label><label>Cidade<input name="detail[]" required maxlength="60" autocomplete="address-level2"></label></div>
        <label>Como você entrega hoje?<select name="detail[]" required><option value="">Escolha</option><option>Tem entregador próprio</option><option>Precisa de entregador</option><option>Só retirada</option></select></label>
        <button class="btn btn-dark">Quero vender</button><small>Usamos esses dados só para falar com você sobre a sua loja. <a class="link" href="<?= url('/privacidade') ?>">Privacidade</a></small></form></div></section>
<?php $this->insert('components/pitch-faq', ['heading' => 'Tira-gosto de dúvidas', 'questions' => array_filter([
    'A comissão é cobrada sobre o quê?' => 'Só sobre os produtos, já com o desconto que você der. A entrega fica de fora, inclusive o que a loja ganhar com ela.',
    'Preciso aumentar meus preços?' => $low ? 'Você decide. No cardápio, o painel sugere o preço que cobre a comissão. Para ficar com ' . money(3000) . ' no ' . $low['name'] . ', por exemplo, ele sugere ' . money((int)Commission::priceFor(3000, $low['rate'])) . '.' : null,
    'Como o cliente paga?' => 'Na entrega ou na retirada, com Pix, cartão ou dinheiro. O pagamento antecipado com cartão ainda não está disponível.',
    'Como eu acerto a comissão com o Hunger?' => 'A forma e a data da cobrança ainda estão sendo definidas. A equipe explica tudo antes de a loja entrar no ar.',
    'E se eu quiser sair?' => 'Você sai quando quiser, sem multa. É só terminar os pedidos em andamento e acertar o que já foi vendido.',
    'E se o cliente ganhar entrega grátis?' => 'Você escolhe se oferece e a partir de qual valor. Nesse pedido, quem paga o entregador é a loja.',
    'Só restaurante pode vender?' => 'Não. Mercados também têm espaço no Hunger.',
    'Em quais cidades tem?' => 'O Hunger começa por Conselheiro Lafaiete, em Minas Gerais. É de outra cidade? Pode deixar o contato também.',
])]); ?>
<script src="<?= asset('site/pitch-sum.js') ?>" defer></script>
