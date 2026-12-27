# Hunger

Plataforma de delivery: site do cliente, painel do restaurante, aplicativo do entregador e CMS da equipe, em um sistema só.
**Mais do que comida. Momentos.**

| Endereço no laboratório | Quem usa |
|---|---|
| `www.hunger.lab` (ou `hunger.lab`) | Cliente: busca, cardápio, carrinho, pedido, acompanhamento |
| `painel.hunger.lab` | Restaurante: pedidos em tempo real, cardápio, vendas, equipe |
| `entregador.hunger.lab` | Entregador: corridas, rota, ganhos (instalável no celular) |
| `cms.hunger.lab` | Equipe Hunger: lojas, módulos, entregadores, contatos, site |
| `/api/v1` | Aplicativos de iOS e Android (pasta `apps/`) e integrações |

## Rodar no CodeLab

Dentro do contêiner `hunger` (`docker exec -it -w <pasta do projeto> hunger bash`):

```bash
composer install                          # só se a pasta vendor não existir
php service/commands/lab-setup.php        # cria .env, banco e lojas de demonstração
cat storage/private/lab-credentials.txt   # contas de cada ambiente
HUNGER_ENV=testing vendor/bin/phpunit     # testes, no banco hunger_test (recriado a cada execução)
```

A raiz pública é `public/`. Os quatro endereços precisam apontar para o mesmo contêiner.

## Onde está cada coisa

- `source/Core`: núcleo Organic Code (rotas, sessão, tela, banco), o mesmo do Connect ERP e do Cartilha.
- `source/Orders`, `source/Catalog`, `source/Delivery`: regras do delivery.
- `source/Controllers`: um por ambiente. `container/`: telas. `public/assets/shared/hunger.css`: cores e fontes da marca.
- [docs/MODULOS.md](docs/MODULOS.md): tudo que o Hunger vai ter, de onde vem e em que fase.
- [docs/DESIGN.md](docs/DESIGN.md): marca e telas. [docs/decisions](docs/decisions): decisões. [AGENTS.md](AGENTS.md): regras de desenvolvimento.
