# Regras de desenvolvimento do Hunger

Herdadas do Cartilha e do Connect ERP. Valem para pessoas e agentes de IA.

1. **Isolamento:** toda tabela de loja tem `tenant_id` e `store_id`. Consulta do painel passa por `TenantRepository`; nunca aceite loja vinda do navegador.
2. **Permissão no servidor:** esconder botão não basta. Toda tela e ação do painel passa por `open()`/`act()`, que conferem vínculo, permissão e módulo.
3. **Dinheiro:** centavos inteiros no PHP, `DECIMAL(10,2)` no banco. Preço, taxa e desconto são sempre calculados no servidor (`Checkout`). Pix pelo aplicativo só vira pago por `PixPayments::confirm()`; aviso ou comprovante do cliente não vale. Nenhuma chave Pix real no Git.
4. **Situação do pedido:** só muda por `Orders::transition()`, que trava alterações simultâneas e grava o histórico. Passar o pedido ao entregador ou ao cliente exige o código deles e só entra por `Handoff` (o entregador da equipe da própria loja sai sem código, mas entrega com o do cliente); sem código, com motivo no histórico. Pedido que já saiu para entrega só é cancelado por `Delivery\Issues` (entrega não concluída), que também define quem paga o entregador.
5. **Nada inventado na tela:** sem dado, mostre o estado vazio. Sem ontem para comparar, não mostre porcentagem.
6. **LGPD:** o entregador vê nome, telefone e endereço só entre o aceite e a entrega.
7. **Banco:** mudança só por migration nova, com o `.down.sql` correspondente. Não edite migration já aplicada em outro ambiente.
8. **Código em inglês, tela em português simples.** Sem segredo no Git.
9. **Pronto** significa: funciona no celular, tem teste da regra nova e `vendor/bin/phpunit` passa.
