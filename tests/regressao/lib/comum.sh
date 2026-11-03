# Funcoes compartilhadas pelos scripts da rede (source, nao executar).

dc() { docker compose -f "$AQUI/docker-compose.yaml" "$@"; }
sql() { dc exec -T mariadb mariadb -uroot -pregressao "$@"; }
log() { echo "[$(basename "$0" .sh)] $*" >&2; }

# Os grants moram no banco `mysql`, que o snapshot nao leva.
conceder_grants() {
    sql <<'SQL'
GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,ALTER,INDEX,DROP,REFERENCES ON schmitt_acesso.* TO 'schmitt_app'@'%';
GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,ALTER,INDEX,DROP,REFERENCES ON schmitt.* TO 'schmitt_app'@'%';
GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,ALTER,INDEX,DROP,REFERENCES ON dma.* TO 'schmitt_app'@'%';
GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,ALTER,INDEX,DROP,REFERENCES ON dsz.* TO 'schmitt_app'@'%';
FLUSH PRIVILEGES;
SQL
}

# Constroi a imagem de um commit (git archive), ou do diretorio de trabalho
# quando REF=".". Saida: o nome da imagem.
construir_imagem() {
    local ref="$1" rotulo="$2" raiz
    raiz="$(cd "$AQUI/../.." && pwd)"
    if [ "$ref" = "." ]; then
        docker build --platform linux/amd64 -q -t "dschmitt:$rotulo" "$raiz" >/dev/null
    else
        git -C "$raiz" archive --format=tar "$ref" | docker build --platform linux/amd64 -q -t "dschmitt:$rotulo" - >/dev/null
    fi
    echo "dschmitt:$rotulo"
}

# Imagem de teste com o relogio congelado (Dockerfile.relogio).
imagem_relogio() {
    local base="$1"
    docker build --platform linux/amd64 -q --build-arg IMAGEM="$base" \
        -t "$base-relogio" -f "$AQUI/Dockerfile.relogio" "$AQUI" >/dev/null
    echo "$base-relogio"
}

esperar_app() {
    local url="http://127.0.0.1:${PORTA_APP:-8088}/login"
    for _ in $(seq 1 120); do
        if [ "$(curl -s -o /dev/null -w '%{http_code}' "$url")" = "200" ]; then
            return 0
        fi
        sleep 1
    done
    log "app nao respondeu em $url"
    dc logs app | tail -40 >&2
    return 1
}
