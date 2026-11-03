#!/usr/bin/env bash
# Uma rodada completa da rede de regressao contra uma versao do sistema.
#
# uso: tests/regressao/rede.sh <ref> <rotulo> [--so=varredura|fluxos]
#   <ref>    commit/branch (construido com `git archive`, so o que esta
#            commitado), "." para o diretorio de trabalho, ou uma imagem ja
#            construida no formato dschmitt:<tag>.
#   <rotulo> nome da rodada; a saida vai para tests/regressao/saida/<rotulo>/
#
# Pre-requisito: saida/snapshot.sql e saida/credenciais.env (preparar-snapshot.sh).
# Depois: php tests/regressao/comparar.php saida/<a> saida/<b>
set -euo pipefail

AQUI="$(cd "$(dirname "$0")" && pwd)"
source "$AQUI/lib/comum.sh"

REF="${1:?ref}"
ROTULO="${2:?rotulo}"
shift 2
EXTRA=("$@")

[ -f "$AQUI/saida/snapshot.sql" ] || { log "falta saida/snapshot.sql: rode preparar-snapshot.sh"; exit 1; }

if [[ "$REF" == dschmitt:* ]] && docker image inspect "$REF" >/dev/null 2>&1; then
    IMAGEM="$REF"
else
    log "construindo imagem de $REF"
    IMAGEM="$(construir_imagem "$REF" "$ROTULO")"
fi
IMAGEM_APP="$IMAGEM"
IMAGEM="$(imagem_relogio "$IMAGEM_APP")"
export IMAGEM

SAIDA="$AQUI/saida/$ROTULO"
rm -rf "$SAIDA"
mkdir -p "$SAIDA"

log "banco: restaurando snapshot"
dc down -v --remove-orphans >/dev/null 2>&1 || true
# Derruba o ambiente mesmo se a rede falhar no meio (o banco e tmpfs).
trap 'dc logs --no-color app > "$SAIDA/app.log" 2>&1 || true; dc down -v >/dev/null 2>&1 || true' EXIT
dc up -d --wait mariadb >/dev/null 2>&1
sql < "$AQUI/saida/snapshot.sql"
conceder_grants

log "app: $IMAGEM"
dc up -d app >/dev/null 2>&1
esperar_app

{
    echo "ref: $REF"
    [ "$REF" != "." ] && [[ "$REF" != dschmitt:* ]] && echo "commit: $(git -C "$AQUI/../.." rev-parse "$REF")"
    echo "imagem: $IMAGEM_APP ($(docker image inspect -f '{{.Id}}' "$IMAGEM_APP" | cut -c8-19), $(docker image inspect -f '{{.Architecture}}' "$IMAGEM_APP"))"
    echo "relogio: $(dc exec -T app php -r 'echo date("Y-m-d H:i:s T");')"
    echo "php: $(dc exec -T app php -r 'echo PHP_VERSION;')"
    echo "laravel: $(dc exec -T app php artisan --version)"
} > "$SAIDA/versao.txt"
dc exec -T app php artisan route:list --json > "$SAIDA/rotas.json"

log "rodando a rede"
php "$AQUI/rodar.php" --url="http://127.0.0.1:${PORTA_APP:-8088}" --saida="$SAIDA" --compose="$AQUI/docker-compose.yaml" "${EXTRA[@]+"${EXTRA[@]}"}"

log "pronto: $SAIDA"
