#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html

log() { echo "[entrypoint] $*"; }

# ---------------------------------------------------------------------------
# 1. Sanidade de configuracao
# ---------------------------------------------------------------------------
if [ -z "${APP_KEY:-}" ]; then
    echo "[entrypoint] ERRO: APP_KEY nao definida." >&2
    echo "  Use a MESMA APP_KEY do servidor do escritorio, senao toda a sessao" >&2
    echo "  e qualquer dado cifrado pelo Laravel deixam de ser legiveis." >&2
    exit 1
fi

if [ "${APP_DEBUG:-false}" = "true" ]; then
    echo "[entrypoint] ERRO: APP_DEBUG=true em servidor publico." >&2
    echo "  Isso expoe .env, credenciais de banco e stack traces na tela de erro." >&2
    exit 1
fi

# ---------------------------------------------------------------------------
# 2. Permissoes (storage/ e volume persistente, remontado a cada deploy)
# ---------------------------------------------------------------------------
mkdir -p storage/framework/cache/data storage/framework/sessions \
         storage/framework/views storage/logs \
         storage/app/public/arquivos storage/app/public/xml \
         storage/app/public/reservas/anexo \
         storage/app/solicitacao_compra
chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

# ---------------------------------------------------------------------------
# 3. Espera o banco (o container do MariaDB sobe junto)
# ---------------------------------------------------------------------------
if [ -n "${DB_HOST:-}" ]; then
    log "aguardando ${DB_HOST}:${DB_PORT:-3306}..."
    for i in $(seq 1 60); do
        if mysqladmin ping -h"${DB_HOST}" -P"${DB_PORT:-3306}" --silent 2>/dev/null; then
            log "banco respondeu."
            break
        fi
        [ "$i" = "60" ] && log "AVISO: banco nao respondeu em 60s, seguindo assim mesmo."
        sleep 1
    done
fi

# ---------------------------------------------------------------------------
# 4. Link public/storage -> storage/app/public
#    E o que faz os anexos, XMLs e imagens serem servidos pela web.
# ---------------------------------------------------------------------------
# Sem --force: o link existente e mantido. (No Laravel 8 a flag nem existia e
# o comando falhava se o link ja existisse; o teste abaixo vem dai.)
if [ ! -e public/storage ]; then
    php artisan storage:link || log "AVISO: storage:link falhou."
else
    log "public/storage ja existe."
fi

# ---------------------------------------------------------------------------
# 5. Limpeza de cache de deploy anterior
#
#    ATENCAO: nao rodar 'config:cache' nem 'route:cache' neste projeto.
#    - config:cache quebra as ~170 blades que chamam env('VERSAO_JS') direto.
#    - route:cache falha porque routes/web.php tem rotas com closure.
# ---------------------------------------------------------------------------
php artisan cache:clear  2>/dev/null || true
php artisan config:clear 2>/dev/null || true
php artisan view:clear   2>/dev/null || true

# ---------------------------------------------------------------------------
# 6. Migrations: manuais, por decisao.
#
#    Este projeto tem migrations em duas pastas para bancos diferentes
#    (database/migrations -> bancos schmitt/dma/dsz, database/migrations/acesso
#    -> banco de acesso). Um 'artisan migrate' cru roda a pasta errada no banco
#    errado. Rode a mao, com --path e --database. Ver DEPLOY.md.
# ---------------------------------------------------------------------------
log "pronto. subindo apache."
exec "$@"
