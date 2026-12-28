# Aplicativos do Hunger

Dois aplicativos para iOS e Android, em React Native (Expo SDK 58), usando a API `/api/v1` do próprio Hunger.

| Pasta | O que é |
|---|---|
| `cliente/` | Lojas, busca, carrinho, pedido, acompanhamento, avaliação, endereços e favoritos |
| `entregador/` | Inscrição com fotos, corridas, rota, ganhos |
| `shared/` | O que os dois usam: marca, componentes, login, conexão com a API |

## Abrir no celular (laboratório)

No Terminal do Mac, com o CodeLab ligado e o celular na mesma rede Wi-Fi:

```bash
cd apps                # dentro da pasta do projeto
npm install            # só na primeira vez
npm run cliente        # ou: npm run entregador
```

Instale o Expo Go no celular e leia o QR Code que aparece. Para abrir no simulador do Mac, tecle `i` (iPhone) ou `a` (Android).

O celular não conhece `www.hunger.lab`. Por isso o comando liga também um repassador na porta 8787, que entrega ao CodeLab somente a API e as fotos. O aplicativo acha o endereço sozinho.

## Conferir

```bash
npm run typecheck
npm test
npm run bundle         # gera o código final de iOS e Android
```

As regras da API são testadas no projeto principal, em `tests/integration/ApiTest.php`.

## Regras

- Preço, taxa e desconto vêm sempre do servidor. O total do carrinho é só uma prévia.
- O pedido leva uma chave própria: repetir o envio depois de uma queda de internet não cria outro.
- O login fica no cofre do aparelho (Keychain e Keystore) e vale 90 dias a partir do último uso.
- O entregador só vê nome, telefone e endereço do cliente entre o aceite e a entrega.
- Dependência nova: use `npx expo install <pacote>` dentro da pasta do aplicativo, para pegar a versão certa.

## Abertura animada

O hambúrguer leva uma mordida e vira o "u" da logo (`shared/src/opening.tsx`). Para mudar o desenho ou os tempos, edite `scripts/opening.mjs` e rode `node scripts/opening.mjs`. O fundo (#171717) e o primeiro quadro são iguais aos do `splash.png` dos dois aplicativos. A origem do som está em `shared/assets/CREDITS.md`.

## CEP e cidades atendidas

- O cadastro de endereço começa pelo CEP. Quem consulta é o servidor (`source/Support/Zipcode.php`): ViaCEP e, se ele não responder, BrasilAPI. Os dois são gratuitos, sem chave, e não aceitam consulta em massa.
- Cidade atendida é a que tem loja publicada com entrega ligada (`source/Catalog/Cities.php`). A API recusa endereço de outra cidade. O nome da cidade na loja precisa ser o mesmo do CEP.
- Se a busca não ajudar, a pessoa escolhe a cidade numa lista só com as atendidas.

## Mapa e posição do entregador

- O mapa é o do aparelho: Apple Maps no iPhone e Google Maps no Android. No Expo Go não precisa de chave. Na web não há mapa (`shared/src/map.web.tsx`).
- O cliente marca o ponto da casa ao salvar o endereço. Sem ponto marcado, o aparelho procura pelo endereço escrito.
- O entregador envia a posição a cada 8 segundos na entrega e a cada 25 enquanto está disponível, só com o aplicativo aberto (`entregador/src/sharing.tsx`). O cliente só vê durante a entrega. O servidor guarda só a última e apaga quando ela deixa de ser necessária.
- A distância do aviso "O entregador está perto!" fica em `NEAR_METERS`, em `source/Delivery/Tracking.php`. As distâncias são em linha reta.

## Códigos de retirada e de entrega

O entregador fala o código de retirada na loja, que libera o pedido no painel. Na entrega, o cliente fala o código dele, e o entregador digita e marca como recebeu o pagamento. Os códigos são texto (podem começar com zero) e só o servidor confere. Cada um vê somente o próprio.

## Pix pelo aplicativo

A loja com chave Pix cadastrada aparece com "Pagar agora" no fechamento. O pedido abre com o código copia e cola (`cliente/src/pix.tsx`), e "Já paguei" só chama a loja para conferir: quem confirma é ela, no painel. O entregador vê "Já pago por Pix" e não informa recebimento. Regras em `docs/CMS.md`.

## Quem recebe a corrida e ordem das paradas

- A corrida é oferecida por 40 segundos ao entregador disponível mais perto da loja, em linha reta, e depois ao próximo (`source/Delivery/Dispatch.php`). Sem resposta de ninguém, ou sem o ponto da loja marcado, ela aparece para todos os disponíveis da cidade.
- A aba Rota ordena as paradas da mais perto para a mais longe, sem ir a um cliente antes de retirar o pedido dele (`entregador/src/stops.ts`).
- **Equipe da loja:** quem entrega para uma loja entra com o código dela (`entregador/src/app/team.tsx`) e usa o aplicativo de graça, sem inscrição. Ele marca "Saí para entregar" e pede o código do cliente na entrega. `more-rides.tsx` convida para receber também corridas de outras lojas. Regras em `docs/CMS.md`.
- Entrega concluída abre os parabéns (`entregador/src/app/delivered.tsx`), que em 5 segundos segue para a próxima parada já aceita ou volta para a tela principal.
- Problema na entrega: no destino, o entregador toca em "Cheguei" e, se precisar, em "Tive um problema" (`problem.tsx`, `issue.tsx`). Motivos, tempo de espera, ligações exigidas, ganho e destino da comida vêm sempre do servidor; o aplicativo só mostra. O pedido que volta para a loja entra nas paradas. O cliente recebe o aviso de chegada (`arrivalAlert`) e responde "Estou descendo". Com um servidor sem esses campos, os botões não aparecem.
- Tocar em uma entrega concluída abre `receipt.tsx`, com o código que o cliente falou e a forma de pagamento (`receipt` em `/courier/rides/done`). O servidor guarda o código usado em `orders.used_code` e nunca o devolve ao cliente.
- "Iniciar caminho" abre o caminho pelas ruas dentro do aplicativo (`entregador/src/app/navigate.tsx`): mapa que acompanha, instruções, voz e troca sozinha da loja para o cliente. Saiu mais de 60 m da linha, o caminho é refeito. As contas ficam em `entregador/src/guide.ts`. O caminho vem do servidor (`POST /courier/directions`) e precisa do programa de rotas, ver `docs/ROTAS.md`; sem ele ficam os botões do Google Maps e do Waze.
- O caminho é o de carro e moto também para quem entrega de bicicleta, e não conhece o trânsito do momento.

## Sino de corrida nova

Com o entregador disponível, a corrida que chega toca um sino e a voz "Hunger", a cada 5 segundos, até ele aceitar, recusar ou tocar no aviso, por no máximo 1 minuto (`entregador/src/ride-bell.tsx`). Toca também no modo silencioso, por ser aviso de trabalho. A tela fica acesa enquanto ele está disponível, porque com ela apagada o aplicativo para.

## Falta para publicar nas lojas

1. Contas da Apple (Apple Developer) e do Google (Play Console), em nome da empresa.
2. Domínio do Hunger no ar, com HTTPS. O endereço entra na variável `EXPO_PUBLIC_API_URL` ao gerar a versão final.
3. Avisos com o aplicativo fechado (pedido a caminho, corrida nova): dependem das contas acima. Hoje cada tela se atualiza sozinha enquanto o aplicativo está aberto.
4. Posição do entregador com a tela apagada ou com o Google Maps aberto: só funciona no aplicativo próprio, não no Expo Go. No Android, o mapa do aplicativo próprio também pede uma chave do Google Maps (conferir limites e preço antes).
5. Confirmação automática do Pix e cartão no aplicativo: dependem do provedor de pagamento.
6. Textos finais dos termos de uso e da política de privacidade.
