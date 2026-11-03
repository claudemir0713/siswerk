#!/bin/sh
# Dump diario dos 4 bancos do sistema D. Schmitt.
# Roda dentro do container do MariaDB, via Coolify > Scheduled Tasks.
# O arquivo gerado fica no volume `mariadb-dumps`, que por sua vez e enviado
# ao Cloudflare R2 pelo backup de volume do Coolify.
#
# --lock-all-tables e proposital: o schema mistura MyISAM e InnoDB, e so ele
# garante um dump consistente entre os dois. Roda as 2h, sem ninguem usando.
set -e
STAMP=$(date +%Y%m%d-%H%M)
ARQ="/dumps/schmitt-${STAMP}.sql"
mkdir -p /dumps
mysqldump -uroot -p"$MARIADB_ROOT_PASSWORD" \
  --databases schmitt_acesso schmitt dma dsz \
  --triggers --lock-all-tables > "$ARQ"
gzip -f "$ARQ"
find /dumps -name 'schmitt-*.sql.gz' -mtime +14 -delete
ls -la /dumps
