#!/usr/bin/env bash
# Prepara o programa de rotas (OSRM) com as ruas de uma região e liga o contêiner "hunger-rotas" na porta 5005 deste computador.
# Uso: service/routes/setup.sh SUL OESTE NORTE LESTE
# Conselheiro Lafaiete e cidades vizinhas: service/routes/setup.sh -20.95 -44.10 -20.40 -43.45
# HUNGER_ROUTES_DATA muda a pasta dos dados (padrão: storage/rotas). Rodar de novo atualiza as ruas. O mapa é do OpenStreetMap (licença ODbL).
set -euo pipefail
[ $# -eq 4 ] || { sed -n '2,5p' "$0"; exit 1; }
for n in "$@"; do [[ $n =~ ^-?[0-9]+(\.[0-9]+)?$ ]] || { echo "Coordenada inválida: $n"; exit 1; }; done
BOX="$1,$2,$3,$4"
IMAGE="ghcr.io/project-osrm/osrm-backend:latest"
cd "$(dirname "$0")/../.."
DATA="${HUNGER_ROUTES_DATA:-$PWD/storage/rotas}"
mkdir -p "$DATA/nova"

echo "Baixando as ruas de $BOX"
QUERY="[out:xml][timeout:180];way[highway]($BOX)->.w;rel[type=restriction](bw.w)->.r;(.w;.w>;.r;);out body;"
curl -fsS --retry 2 --max-time 240 -A 'osrm-setup-script' --data-urlencode "data=$QUERY" https://overpass-api.de/api/interpreter -o "$DATA/nova/ruas.osm"
grep -q '<way ' "$DATA/nova/ruas.osm" || { echo "O download veio sem ruas."; exit 1; }

osrm() { docker run --rm -v "$DATA/nova:/data" "$IMAGE" "$@"; }
osrm osrm-extract -p /opt/car.lua /data/ruas.osm
osrm osrm-partition /data/ruas.osrm
osrm osrm-customize /data/ruas.osrm

# Só troca depois que tudo deu certo: a versão anterior continua valendo se algo falhar acima.
docker rm -f hunger-rotas >/dev/null 2>&1 || true
rm -rf "$DATA/atual"
mv "$DATA/nova" "$DATA/atual"
docker run -d --name hunger-rotas --restart unless-stopped -p 127.0.0.1:5005:5000 -v "$DATA/atual:/data:ro" "$IMAGE" osrm-routed --algorithm mld /data/ruas.osrm
echo "Pronto. No .env: HUNGER_ROUTES_URL=http://host.docker.internal:5005"
