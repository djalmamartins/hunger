# Caminho dentro do aplicativo do entregador

O caminho pelas ruas é calculado por um programa livre, o OSRM (licença BSD), com o mapa do OpenStreetMap (licença ODbL: o aplicativo mostra "© OpenStreetMap"). Não há conta, chave nem cobrança por uso. Ele não conhece o trânsito do momento.

## Ligar no laboratório

```bash
service/routes/setup.sh -20.95 -44.10 -20.40 -43.45   # Conselheiro Lafaiete e vizinhas
```

O comando baixa as ruas da região, prepara os dados em `storage/rotas` e liga o contêiner `hunger-rotas` na porta 5005, só para este computador. Depois, no `.env`:

```
HUNGER_ROUTES_URL=http://host.docker.internal:5005
```

Sem essa linha, ou com o contêiner parado, o aplicativo mostra só os pontos e os botões do Google Maps e do Waze.

- Cidade nova: rode de novo com uma área que inclua todas as cidades atendidas.
- Rua nova ou errada: corrija em openstreetmap.org e rode de novo.
- Desligar: `docker rm -f hunger-rotas`.

## Em produção

Precisa de um servidor que rode Docker. Hospedagem comum de PHP não serve. A porta do OSRM fica fechada para a internet: só o Hunger fala com ele, em `POST /api/v1/courier/directions`.
