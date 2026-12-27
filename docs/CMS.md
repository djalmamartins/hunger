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
- Comissão e mensalidade são registro. Nada é cobrado.
- Toda mudança grava em `system_audit_logs` e aparece em Histórico.
