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
- **Cliente que retira na loja** também tem código, conferido do mesmo jeito. Entrega feita pela própria loja, sem entregador do Hunger, não usa código.
- Na entrega, cinco erros do entregador bloqueiam o código do cliente. A loja nunca vê esse código. A loja ou a equipe Hunger libera sem código, sempre com motivo; nome, hora e motivo ficam no histórico do pedido.
- Os códigos ficam em `order_codes`, fora do pedido, e são apagados quando ele termina. Trocar o entregador cria outro código de retirada.

## Ponto da loja

Em Dados da loja (CMS) ou Configurações (painel), pela localização do aparelho ou pelo link completo do Google Maps (`Support\MapPoint`). Não trava a publicação. Sem ponto, a corrida vai para todos os entregadores da cidade.
