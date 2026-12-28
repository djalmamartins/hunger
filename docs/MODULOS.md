# Hunger: tudo que vamos precisar

Situação em 27/12/2026. "Base" diz de onde o módulo pode ser aproveitado.

## Fase 1: pedido de ponta a ponta (pronta para revisão)

| Módulo | O que faz | Origem |
|---|---|---|
| Plataforma | Várias empresas e lojas, login, 2FA, limite de tentativas, permissões por função, auditoria, módulos por empresa | Cartilha |
| Site | Início, busca, categorias, loja, promoções, favoritos, páginas de parceiros | novo, conforme o desenho |
| Carrinho e pedido | Adicionais, cupom, taxa por bairro, entrega ou retirada, acompanhamento, avaliação | novo |
| Pedidos em tempo real | Quadro com 5 etapas, detalhes, histórico, impressão, recusa com motivo | novo, conforme o desenho |
| Balcão | Pedido feito na loja | novo |
| Cardápio | Categorias, produtos, fotos, escolhas com regra (tamanho, limite, meio a meio), pausar item | novo |
| Clientes, avaliações, promoções, cupons | Telas do menu do painel | novo |
| Horários e área de entrega | Abertura por dia, bairros, taxa, frete grátis | novo |
| Vendas e relatórios | Por dia, produto, pagamento e tipo | novo |
| Equipe | Administrador, gerente, atendente e cozinha | Cartilha |
| Entregador | Corridas, aceite único, rota, ganhos | novo, conforme o desenho |
| CMS Hunger | Restaurantes do cadastro à publicação, empresas, planos e módulos, aprovação de entregadores, pedidos de todas as lojas, clientes, contatos, categorias, site, equipe e histórico | novo |

## Fase 2: abrir para o público

| Módulo | O que falta | Base | Depende de |
|---|---|---|---|
| Pagamento pelo site | Pix e cartão, estorno, repasse para a loja | cobrança do Cartilha e do Connect | escolher o provedor |
| E-mail | Confirmação, recuperar senha, convite de equipe | fila de e-mail do Cartilha | conta de envio e domínio |
| Avisos no celular | Pedido novo, pedido a caminho, corrida nova | avisos (Web Push) do Cartilha | nada |
| Contrato e documentos da loja | Alvará, documento do responsável, conta para repasse e aceite do contrato | matrícula e documentos do Cartilha | regra de aprovação |
| Mapa | Busca por distância, área desenhada, posição do entregador, km e tempo | novo | provedor de mapa |
| Termos, privacidade e LGPD | Textos finais, exportar e excluir conta | Connect | revisão jurídica |
| Hospedagem | Domínio, HTTPS, backup, monitoramento | rotina do Connect | domínio definido |

## Fase 3: opcionais da base

| Módulo | Uso no Hunger | Base |
|---|---|---|
| Comissão e mensalidade | Quanto cada loja paga ao Hunger, por plano | planos do Cartilha |
| Financeiro completo | Contas a pagar e receber, caixa, conciliação | Connect e Cartilha |
| Nota fiscal | NFC-e da venda e NFS-e da comissão | NFS-e do Cartilha e do Connect; NFC-e é nova |
| WhatsApp (Talk) | Pedido e avisos pelo WhatsApp | Talk, já integrado ao Cartilha |
| Atendimento | Chamados de cliente, loja e entregador | Cartilha e Connect |
| Marketing | Campanhas, banners, CMS completo do site | CMS do Cartilha |
| Assistente de IA | Descrição de produto, resposta de avaliação, resumo do dia | Cartilha |
| Relatórios avançados | Exportar, comparar lojas | Cartilha |
| RH e patrimônio | Para redes maiores | Cartilha |
| Integrações | API aberta e webhooks | Cartilha |

## Fase 4: crescer

| Módulo | O que faz |
|---|---|
| Publicar os aplicativos | Cliente e entregador já existem em `apps/` (Expo, React Native). Faltam contas da Apple e do Google, domínio com HTTPS, avisos com o app fechado, posição do entregador com a tela apagada e pagamento no app |
| Hunger+ | Assinatura com vantagens |
| Fidelidade e carteira | Pontos, crédito, indicação |
| Estoque | Ficha técnica, baixa por pedido, lista de compras |
| Mesas e comandas | QR Code na mesa, conta dividida |
| Tela da cozinha | Monitor de preparo por estação |
| Mercado completo | Código de barras, peso variável, substituição de item |
| Pedido agendado e recorrente | Escolher dia e horário |

Não fazem sentido no delivery e ficaram de fora: boletins, matrícula escolar, portaria, assembleia, rateio e os demais módulos próprios de escola ou condomínio.

## Decisões que são do Djalma

1. Provedor de pagamento e modelo de repasse.
2. Como o Hunger ganha dinheiro: comissão por pedido, mensalidade ou os dois.
3. Domínio de produção.
4. Se o entregador recebe a taxa inteira do bairro, como está hoje, ou outra regra.
