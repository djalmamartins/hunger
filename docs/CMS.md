# CMS da equipe Hunger

Endereço: `cms.`. Só entra quem tem `users.is_platform_admin = 1`. Hoje todos da equipe podem tudo.

## Restaurante novo, passo a passo

1. **Nova loja** (ou **Cadastrar loja** em um contato do site): loja, empresa, plano e quem administra. A loja nasce em preparação (`stores.status = draft`) e não aparece para o cliente.
2. O CMS mostra uma vez o **link de acesso** da pessoa responsável, para copiar ou enviar pelo WhatsApp. Com ele a pessoa cria a própria senha (`/acesso/{token}`, 7 dias, uso único). Ninguém da equipe conhece a senha.
3. A equipe no CMS, ou a pessoa no painel, completa dados, horários, área de entrega e cardápio. As telas são as mesmas: `container/shared/store`.
4. **Colocar a loja no ar** só libera quando nada obrigatório falta (`Onboarding::checklist`). Tirar do ar pede motivo e recusa se houver pedido em andamento.

## Entregador

A inscrição vem do aplicativo (`CourierSignup`). O CMS confere dados e fotos, aprova, devolve com motivo ou bloqueia. Aprovar exige tudo de `Couriers::pending`. As fotos ficam em `storage/private/couriers` e cada abertura entra no histórico.

## Regras

- O CMS abre uma loja por `TenantContext::bootForPlatform`: vale só para a requisição e nada vai para a sessão.
- Comissão, mensalidade e preço avulso de módulo são registro. Nada é cobrado.
- Toda mudança grava em `system_audit_logs` e aparece em Histórico.

## Módulos

- `Platform\Modules::CATALOG` só tem o que funciona. O que falta fica em `PLANNED`: aparece em Módulos como planejado e não pode ser ligado.
- Vale o plano da empresa mais as exceções dela (`tenant_modules`). `pedidos` e `cardapio` nunca desligam.
- Desligar não apaga dados. O efeito é conferido no servidor: painel (`Painel::open`), vitrine e API (`Catalog\Stores`, com `Modules::sql`) e fechamento do pedido (`Orders\Checkout`).
- Sem Entrega, a loja precisa aceitar retirada. O CMS recusa a mudança que deixaria uma loja no ar sem forma de receber pedidos.

## Negócio

`Platform\Business` calcula tudo com pedidos concluídos. Venda = produtos menos desconto, sem a taxa de entrega. Pedido de balcão não paga comissão. O custo fixo informado na tela serve só para prever o empate. O ganho do Hunger é estimativa com as condições de hoje. Mensalidade só conta para empresa com loja no ar.

## Cidades atendidas

Não há lista à parte: a cidade abre quando a primeira loja dela vai ao ar com entrega (`Catalog\Cities`). Cliente de outra cidade não cadastra endereço nem pede. A cidade da loja vem do CEP, para o nome bater com o do endereço do cliente; sem resposta do serviço de CEP, vale o que foi digitado.

## Códigos de retirada e de entrega

- **Retirada:** ao aceitar a corrida, o entregador ganha um código de 4 números. O painel da loja mostra o mesmo número no pedido. O entregador fala, a loja compara e libera com um toque; ninguém digita. Se o entregador mudar com a tela aberta, o número antigo não libera.
- **Entrega:** o cliente vê o código dele quando o pedido sai. O entregador digita, informa como recebeu o pagamento e conclui.
- **Cliente que retira na loja** também tem código, conferido do mesmo jeito. Entrega que a loja faz sem o aplicativo não usa código.
- Na entrega, cinco erros do entregador bloqueiam o código do cliente. A loja nunca vê esse código. A loja ou a equipe Hunger libera sem código, sempre com motivo; nome, hora e motivo ficam no histórico do pedido.
- Os códigos ficam em `order_codes`, fora do pedido, e são apagados quando ele termina. Trocar o entregador cria outro código de retirada.

### Problema na entrega

Código em `source/Delivery/Issues.php` e `CustomerRatings.php`; tabelas `delivery_issues`, `customer_ratings` e `customer_talks`.

- **Portaria ou portão:** é a regra. Quem marca "Preciso receber na porta" é atendido sem custo, e o entregador vê isso antes de aceitar. O painel da loja não mostra, a não ser quando a própria loja entrega sem o aplicativo.
- **Chegada e espera:** o entregador toca em "Cheguei". A mais de 300 m do endereço, o sistema recusa (quando há os dois pontos). Ao avisar um problema, a espera é de 10 minutos; em "não aparece", "quer que eu suba" e "endereço errado", também são 2 ligações.
- **Encerrar:** o entregador encerra depois da espera; a loja, na hora se o erro for dela ou o cliente não pagar, e nos outros casos depois da espera; a equipe Hunger, quando precisar. "Não me sinto seguro" encerra na hora. "Pegou o pedido e não falou o código" só a loja ou a equipe resolve.
- **O pedido** fica `cancelled` e aparece como "Não entregue". Não entra em vendas nem comissão.
- **Dinheiro:** o entregador do Hunger recebe a taxa inteira. Falha do cliente ou risco: paga o Hunger. Falha da loja: paga a loja. Falha do entregador, que só a equipe marca depois de ouvi-lo: ele não recebe e o Hunger cobre os produtos da loja. Equipe da loja: sem valores aqui.
- **Volta do pedido:** a loja decide em 10 minutos; sem resposta, o entregador é liberado. A volta custa metade da taxa, paga pela loja, e vale quando ela confirma que recebeu.
- **Cliente:** depois de uma falha dele, o Hunger não aceita novo pedido da mesma conta ou telefone até a equipe liberar em CMS › Problemas. Quem paga antes por Pix pode pedir.
- **Nota do cliente:** estrelas e motivo pronto, só para a equipe. Não bloqueia ninguém. Relatos de 3 entregadores em 90 dias põem o cliente em "Clientes para conversar".

## Equipe de entrega da loja

A loja pode entregar com gente dela, e o entregador usa o aplicativo de graça, em qualquer plano (`Delivery\StoreTeam` no painel, `Delivery\Membership` no aplicativo).

- **Convite:** o painel gera um código de 8 caracteres, para uma pessoa, uma vez, por 7 dias. Ela cria a conta no aplicativo e digita o código. A loja responde por ela: não passa pela aprovação do Hunger.
- **Chamada:** com "a própria loja entrega" ligado (`stores.own_delivery`), o pedido de entrega que fica pronto chama a equipe toda sozinho; quem aceitar primeiro leva. Enquanto ninguém aceita, a loja pode passar o pedido para o Hunger, ou o contrário (`Orders::callCourier`). Quem pode levar fica em `orders.courier_pool`.
- **Saída e entrega:** ele marca a própria saída, sem código. Na entrega, vale o código do cliente, a posição ao vivo e a forma de pagamento.
- **Ganhos:** o Hunger não mostra nem soma valor; o pagamento dele é combinado com a loja.
- **Outras lojas:** ele faz a inscrição normal pelo aplicativo. Aprovado, recebe também corridas do Hunger, com um botão para ligar e desligar. O pedido da própria loja vem primeiro, e com um deles em mãos não chega corrida de fora.
- **Painel:** tela Entregadores (convite, equipe e a chave), e em cada pedido pronto "Chamar a equipe" ou "Chamar o Hunger".
- **CMS:** a ficha mostra de quais lojas ele é. Quem é só da loja aparece como "Só da loja" e pode ser bloqueado; o desbloqueio devolve só para a loja, ou aprova, se os documentos estiverem completos. Bloqueado não entra nem trabalha em equipe nenhuma.

## Comissão e taxa de entrega

- A comissão é só sobre os produtos, já com o desconto (`Platform\Commission`). Taxa de entrega e balcão ficam de fora. Cupom de entrega grátis não reduz a base.
- **Preço no cardápio:** ao digitar o preço de um produto ou adicional, a tela mostra quanto a loja recebe e sugere o preço que cobre a comissão: valor desejado ÷ (1 − comissão), arredondado para cima. Com 8%, R$ 30,00 pede R$ 32,61. É sugestão; a loja decide. Na promoção, mostra só quanto ela recebe.
- **Valores da entrega (por bairro):** a loja digita quanto paga ao entregador e quanto quer ganhar com a entrega. O cliente paga a soma (`delivery_areas.fee`; o ganho da loja fica em `store_gain`). O ganho começa em zero, porque a ideia do Hunger é o dinheiro ficar com quem entrega. Não há teto, e a loja não pode ganhar sem pagar o entregador. A comissão também não incide sobre esse ganho.
- **Parte do entregador** (`orders.courier_fee`): fica gravada no pedido e é a base de tudo que ele recebe: ganhos, entrega não concluída e metade na volta do pedido. É dele mesmo quando o cliente ganhou entrega grátis; nesse caso a loja paga e não tem ganho. Na entrega com a própria equipe, a taxa fica com a loja.
- **Financeiro da loja:** "O que fica para a loja" separa produtos, comissão e taxas dos entregadores, só de pedidos entregues. É conta para acompanhar: cobrança e repasse dependem do provedor de pagamento.

## Pix pelo aplicativo

Código em `Orders\PixCode` (monta o copia e cola) e `Orders\PixPayments` (tudo o que muda a situação); tabela `order_payments`.

- **Quem recebe:** a chave da própria loja (Configurações no painel ou Dados da loja no CMS). Sem chave, a opção não aparece. O Hunger não toca no dinheiro. Só o aplicativo oferece; o site mostra a situação.
- **Quem confirma:** só a loja, olhando a conta dela. "Já paguei" e comprovante não valem: "Já paguei" segura o pedido e chama a loja. O preparo só começa com o Pix confirmado (`Orders::transition` recusa).
- **Prazo:** 15 minutos sem pagamento confirmado nem aviso do cliente cancelam o pedido. Depois disso o cliente ainda pode dizer que tinha pago, por 7 dias.
- **Entrega:** o entregador vê "Já pago por Pix", não cobra e não informa recebimento. O código do cliente continua valendo.
- **Devolução:** pedido pago e cancelado deve o valor inteiro ao cliente. A loja devolve pelo banco e marca "Já devolvi". Se o cliente disse que pagou e a loja não tinha confirmado, ela responde primeiro se caiu.
- **Entrega não concluída:** falha da loja ou do entregador devolve tudo. Falha do cliente ou risco: a equipe decide no pedido, com motivo que o cliente lê, e pode rever uma negativa. Sem devolução, a loja paga a taxa do entregador com o dinheiro do pedido.
- **Falha do cliente com devolução** (Djalma, 28/12/2026): volta o valor menos a taxa de entrega que o cliente pagou, e a loja paga o entregador com ela; o ganho da loja na entrega, quando houver, fica com ela. Se a entrega era grátis, volta tudo e a loja paga o entregador. No risco, sem culpa definida, volta tudo e paga o Hunger. O valor fica em `order_payments.refund_amount`.
- **Culpa trocada depois de devolvido:** o valor já devolvido não muda. Se faltar a taxa de entrega para o cliente, a equipe acerta com a loja por fora.
- **Contas:** o valor inteiro cai para a loja, então ela deve ao Hunger a comissão e a taxa do entregador. Aparece em Financeiro (painel) e em Negócio (CMS). Nada é cobrado sozinho. Pedido pago, não entregue e sem devolução não entra na comissão.
- **Provedor no futuro:** grava o próprio código em `PixPayments::open()` e chama `confirm()` quando avisar que o dinheiro caiu. As telas continuam as mesmas.

## Para onde vai o dinheiro de cada pedido

`Platform\Commission::split` divide o total entre loja, entregador e Hunger. Aparece para o cliente (site e aplicativo), no painel e no CMS, desde a compra. Atende à [Portaria Senacon 61/2026](https://www.gov.br/mj/pt-br/assuntos/noticias/mjsp-publica-portaria-que-obriga-plataformas-de-transporte-e-delivery-a-detalhar-composicao-de-precos-ao-consumidor/Portaria061240326.pdf), art. 3º: preço total, parte da plataforma em valor bruto, do entregador e da loja. **Falta a conferência de um advogado.**

- As partes somam sempre o total. A da loja é o que sobra e pode ficar negativa em pedido pequeno com entrega grátis.
- Se a loja fica com parte da taxa de entrega, o quadro diz quanto.
- A comissão fica gravada no pedido (`orders.commission`) com a condição do dia da compra. Financeiro e Negócio continuam usando a condição de hoje; depois de uma mudança de comissão, os números podem diferir.
- Entrega feita pela própria loja: o quadro diz que ela paga o entregador, sem valor, porque o Hunger não conhece o combinado. Perguntar ao advogado se isso basta.
- Pedido de balcão ou cancelado não tem quadro. Mensalidade não entra. Se um dia houver gorjeta, ela soma na parte do entregador.

## Ponto da loja

Em Dados da loja (CMS) ou Configurações (painel), pela localização do aparelho ou pelo link completo do Google Maps (`Support\MapPoint`). Não trava a publicação. Sem ponto, a corrida vai para todos os entregadores da cidade.
