# 0001: base do Cartilha e um sistema com quatro ambientes

Data: 27/12/2026. Situação: aceita, a revisar com o Djalma.

**Contexto.** O projeto original se perdeu. O pedido é refazer na mesma base do Realizze, do Connect ERP e do Cartilha, com o núcleo Organic Code.

**Decisão.** Partir do Cartilha, que já é a versão multiempresa do Connect ERP. Copiar só o que o delivery usa: núcleo, login, 2FA, permissões, auditoria e módulos por empresa. Um código, um banco, e o endereço decide o ambiente (site, painel, entregador, CMS e API).

**Consequências.** Os módulos de escola não vieram. Cada opcional entra quando for a vez dele, copiado do projeto de origem e adaptado, conforme `docs/MODULOS.md`. O painel e o entregador consultam o servidor a cada 5 segundos; se o volume crescer, trocamos por SSE, como na base.
