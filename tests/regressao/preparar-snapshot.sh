#!/usr/bin/env bash
# Prepara o snapshot do banco que TODAS as rodadas da rede restauram antes de
# comecar. Roda uma vez, com a imagem da versao de referencia (a main atual).
#
# uso: tests/regressao/preparar-snapshot.sh <imagem> <dump-empresas.sql> <dump-acesso.sql>
#   ex.: tests/regressao/preparar-snapshot.sh dschmitt:l8 \
#          ~/dev/sistema-dschmitt/dschmitt-20260826-1101.sql \
#          ~/dev/sistema-dschmitt/schmitt_acesso-20260908.sql
#
# Os dumps sao dados reais: ficam fora do Git, e o snapshot gerado vai para
# saida/ (ignorada pelo Git).
set -euo pipefail

AQUI="$(cd "$(dirname "$0")" && pwd)"
cd "$AQUI"

IMAGEM="${1:?imagem}"
DUMP_EMPRESAS="${2:?dump das empresas (schmitt, dma, dsz)}"
DUMP_ACESSO="${3:?dump do schmitt_acesso}"
export IMAGEM

mkdir -p saida
source "$AQUI/lib/comum.sh"

dc down -v --remove-orphans >/dev/null 2>&1 || true
log "subindo MariaDB descartavel"
dc up -d --wait mariadb

log "importando dumps"
sql < "$DUMP_ACESSO"
sql < "$DUMP_EMPRESAS"

log "usuario de aplicacao com os mesmos grants da producao (DEPLOY.md 3.3)"
conceder_grants

log "migrations (as mesmas que a producao ja rodou), com a imagem $IMAGEM"
artisan() { dc run --rm --no-deps -T --entrypoint php app artisan "$@"; }
artisan migrate --path=database/migrations/acesso --database=mysql --force
for base in schmitt dma dsz; do
    artisan migrate --database="$base" --force
done

log "usuarios de teste sinteticos"
SENHA="$(openssl rand -hex 12)"
HASH="$(dc run --rm --no-deps -T --entrypoint php app -r 'echo password_hash($argv[1], PASSWORD_BCRYPT, ["cost" => 10]);' "$SENHA")"
sql schmitt_acesso <<SQL
INSERT INTO users (name, email, password, ativo, created_at, updated_at)
  VALUES ('Regressao Teste', 'regressao@teste.local', '$HASH', 'S', '2026-01-01 00:00:00', '2026-01-01 00:00:00');
SET @u := LAST_INSERT_ID();
INSERT INTO usuario_base (usuario_id, base_id, created_at, updated_at)
  SELECT @u, id, '2026-01-01 00:00:00', '2026-01-01 00:00:00' FROM bases;
INSERT INTO menu_usuario (usuarioId, menuId, created_at, updated_at)
  SELECT @u, id, '2026-01-01 00:00:00', '2026-01-01 00:00:00' FROM menu WHERE deleted_at IS NULL;

-- So com acesso a DMA: prova que o login barra as outras bases.
INSERT INTO users (name, email, password, ativo, created_at, updated_at)
  VALUES ('Regressao So DMA', 'regressao-dma@teste.local', '$HASH', 'S', '2026-01-01 00:00:00', '2026-01-01 00:00:00');
INSERT INTO usuario_base (usuario_id, base_id, created_at, updated_at)
  SELECT LAST_INSERT_ID(), id, '2026-01-01 00:00:00', '2026-01-01 00:00:00' FROM bases WHERE base = 'dma';
SQL
printf 'REGRESSAO_EMAIL=regressao@teste.local\nREGRESSAO_EMAIL_DMA=regressao-dma@teste.local\nREGRESSAO_SENHA=%s\n' "$SENHA" > saida/credenciais.env

log "gerando saida/snapshot.sql"
dc exec -T mariadb mariadb-dump -uroot -pregressao --databases schmitt_acesso schmitt dma dsz \
    --skip-dump-date --lock-all-tables > saida/snapshot.sql

dc down -v >/dev/null
log "pronto: $(wc -c < saida/snapshot.sql) bytes em saida/snapshot.sql"
