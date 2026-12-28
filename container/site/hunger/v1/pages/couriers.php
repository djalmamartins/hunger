<?php $this->layout('default', $this->data()); use Source\Support\Icon;
$this->insert('components/pitch-hero', ['eyebrow' => 'Hunger para entregadores', 'lines' => ['A fome é deles.', 'O corre é seu.'],
    'lead' => 'Entregue pelo Hunger em Conselheiro Lafaiete, de moto, bike ou carro. O valor que aparece na corrida é seu, sem comissão do Hunger.',
    'action' => 'Quero entrar no corre', 'href' => '#inscricao', 'photo' => 'img/mochila.webp', 'alt' => 'Entregador de moto com capacete e mochila do Hunger']);
$steps = [['Você liga quando quer rodar', 'A corrida toca primeiro para quem está mais perto da loja. O valor aparece antes de você aceitar.'],
    ['Falou o código, pegou o pedido', 'Na loja, você diz o código da corrida e o balcão libera. Sem confusão de sacola.'],
    ['O caminho vai falando com você', 'O aplicativo mostra a rota e avisa cada curva por voz. Celular no suporte, olho na rua.'],
    ['Código do cliente, corrida fechada', 'O cliente fala o código dele, você digita e está provado que entregou.']];
$talks = [['Sobe aqui no 12?', 'A entrega é na portaria ou no portão. Quem precisa receber na porta marca no pedido, e você sabe antes de aceitar.'],
    ['Chamei, liguei e ninguém aparece.', 'Avise pelo aplicativo, ligue 2 vezes e espere 10 minutos. Não apareceu? Você encerra e recebe o valor inteiro da corrida.'],
    ['Não gostei do clima dessa rua.', 'Se não se sentir seguro, você encerra na hora. O valor da corrida continua seu.']];
?>
<section class="pitch-fee"><div class="wrap"><img src="<?= asset('brand/hunger-sorriso.svg') ?>" alt="" width="382" height="332" loading="lazy"><div><h2>A única mordida daqui é a do nosso “u”.</h2><p>No valor da sua corrida, o Hunger não morde. A nossa comissão sai do que a loja vende, não do seu corre.</p><p>O cliente ganhou entrega grátis? Quem paga a sua corrida é a loja.</p></div></div></section>
<section class="wrap pitch-steps"><h2>Do toque ao tchau</h2><ol><?php foreach ($steps as [$name, $text]): ?><li><h3><?= $name ?></h3><p><?= $text ?></p></li><?php endforeach; ?></ol></section>
<section class="pitch-talks"><div class="wrap"><div class="pitch-talks-head"><h2>Deu ruim na entrega? Não sobra pra você.</h2><p>Se a falha não foi sua, você recebe do mesmo jeito.</p></div><dl><?php foreach ($talks as [$say, $answer]): ?><div><dt><?= $say ?></dt><dd><?= $answer ?></dd></div><?php endforeach; ?></dl></div></section>
<section class="wrap pitch-home"><div><h2>Já é motoboy de uma loja? Fica com ela e pega mais.</h2></div><div><p>Nas entregas da sua loja, o aplicativo é de graça e o pagamento continua do jeito que vocês combinaram.</p><p>Quer rodar mais? Faça também a inscrição no Hunger. Aprovado, você recebe corridas de outras lojas e desliga quando quiser. O pedido da sua loja vem sempre primeiro.</p></div></section>
<section class="pitch-join" id="inscricao"><div class="wrap"><div><h2>Deixa seu contato que a gente te chama.</h2><p>O aplicativo do entregador ainda não chegou à App Store e ao Google Play. Deixe seus dados e a equipe do Hunger fala com você para fazer a inscrição.</p>
    <h3>O que vai precisar</h3><ul><li><?= Icon::svg('user', 22) ?><span><b>Todo mundo</b>18 anos ou mais, CPF e uma foto do rosto</span></li><li><?= Icon::svg('moto', 22) ?><span><b>Moto ou carro</b>CNH em dia, placa e foto do veículo</span></li><li><?= Icon::svg('check', 22) ?><span><b>Bike</b>Não precisa de CNH nem de placa</span></li></ul></div>
    <form class="form" method="post" action="<?= url('/contato') ?>"><?= csrf_input() ?><input type="hidden" name="kind" value="courier">
        <label>Nome<input name="name" required maxlength="160" autocomplete="name"></label>
        <label>Celular com DDD<input name="phone" type="tel" required minlength="10" maxlength="20" autocomplete="tel-national" placeholder="(31) 90000-0000"></label>
        <label>E-mail<input type="email" name="email" required maxlength="160" autocomplete="email"></label>
        <div class="row2"><label>Cidade<input name="detail[]" required maxlength="80" autocomplete="address-level2"></label><label>Vai rodar de<select name="detail[]" required><option value="">Escolha</option><option>Moto</option><option>Bicicleta</option><option>Carro</option></select></label></div>
        <label class="check"><input type="checkbox" name="detail[]" value="Já entrega para uma loja">Já entrego para uma loja</label>
        <button class="btn btn-dark">Quero entrar no corre</button><small>Usamos esses dados só para falar com você sobre entregas. <a class="link" href="<?= url('/privacidade') ?>">Privacidade</a></small></form></div></section>
<?php $this->insert('components/pitch-faq', ['heading' => 'Papo reto', 'questions' => [
    'Quanto dá pra tirar?' => 'Depende do valor de cada corrida e de quantas corridas você fizer. O valor aparece antes de aceitar, então você decide sabendo.',
    'Tem horário ou escala?' => 'Nas corridas do Hunger, não. Você fica disponível quando quiser e pode recusar uma corrida. Se você é da equipe de uma loja, vale o que combinou com ela.',
    'Quando o dinheiro cai?' => 'Os dias e a forma de repasse ainda estão sendo definidos. A equipe explica tudo antes da sua primeira corrida.',
    'Em quais cidades tem?' => 'O Hunger começa por Conselheiro Lafaiete, em Minas Gerais. É de outra cidade? Pode deixar o contato também.',
]]); ?>
