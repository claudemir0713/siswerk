#!/usr/bin/env bash
# Libera o MariaDB (porta 3306) para UM IP externo.
# Roda na VPS, como root. E idempotente: pode rodar de novo para mudar os
# privilegios ou acrescentar outro IP. A senha so e gerada na criacao do
# usuario; para trocar, RESET_SENHA=1.
#
#   Somente leitura (padrao):
#   ssh vps-catedral 'sudo bash -s -- 187.108.210.180' < docker/liberar-ip-dev.sh
#
#   Leitura e escrita nos dados (corrigir lancamentos direto no banco):
#   ssh vps-catedral 'sudo env PRIVS="SELECT,INSERT,UPDATE,DELETE" bash -s -- 187.108.210.180' < docker/liberar-ip-dev.sh
#
#   Incluindo o schmitt_acesso (usuarios, hashes de senha, menu e permissoes):
#   ssh vps-catedral 'sudo env PRIVS="SELECT,INSERT,UPDATE,DELETE" BANCOS="schmitt dma dsz schmitt_acesso" bash -s -- 187.108.210.180' < docker/liberar-ip-dev.sh
#
#   Voltar para somente leitura:
#   docker exec -it <mariadb> mysql -uroot -p -e "REVOKE INSERT,UPDATE,DELETE ON schmitt.* FROM 'schmitt_dev'@'<IP>'"  (idem dma, dsz)
#
# O que faz:
#   1. Cria/atualiza o usuario `schmitt_dev`@<IP> com os privilegios de PRIVS
#      nos bancos de BANCOS (padrao: schmitt dma dsz; schmitt_acesso so se
#      pedido, pois tem o hash de senha dos usuarios). Nunca concede DDL (CREATE/ALTER/DROP): mudanca de schema
#      continua por migration.
#   2. Firewall: cadeia propria DSCHMITT-DB, chamada pela DOCKER-USER so para
#      trafego que ENTRA por eth0 na porta 3306. ACCEPT dos IPs liberados,
#      DROP do resto. Trafego interno (app -> banco, pela bridge) nao passa
#      por aqui. ufw sozinho nao filtra porta publicada pelo Docker.
#   3. Persiste a regra num servico systemd (sobrevive a reboot).
set -euo pipefail

IP="${1:?uso: liberar-ip-dev.sh <IP>}"
[[ "$IP" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]] || { echo "IP invalido: $IP" >&2; exit 1; }
IFACE="${IFACE:-eth0}"
DBUSER="${DBUSER:-schmitt_dev}"
BANCOS="${BANCOS:-schmitt dma dsz}"
[[ "$BANCOS" =~ ^(schmitt|dma|dsz|schmitt_acesso)( (schmitt|dma|dsz|schmitt_acesso))*$ ]] || { echo "BANCOS invalido: $BANCOS" >&2; exit 1; }
PRIVS="${PRIVS:-SELECT}"
[[ "$PRIVS" =~ ^(SELECT|INSERT|UPDATE|DELETE)(,(SELECT|INSERT|UPDATE|DELETE))*$ ]] || { echo "PRIVS invalido: $PRIVS (use SELECT,INSERT,UPDATE,DELETE)" >&2; exit 1; }
ARQ_IPS=/etc/dschmitt/db-ips-liberados

[ "$(id -u)" -eq 0 ] || { echo "rode como root (sudo)" >&2; exit 1; }
ip link show "$IFACE" >/dev/null 2>&1 || { echo "interface $IFACE nao existe" >&2; exit 1; }

CONT="$(docker ps --format '{{.Names}}' | grep -E '^mariadb-' | head -1 || true)"
[ -n "$CONT" ] || { echo "container do mariadb nao encontrado" >&2; exit 1; }

# --- 1. usuario no MariaDB --------------------------------------------------
mysql_root() { docker exec -i "$CONT" sh -c 'mysql -uroot -p"$MARIADB_ROOT_PASSWORD" "$@"' _ "$@"; }
EXISTE="$(mysql_root -N -e "SELECT COUNT(*) FROM mysql.user WHERE user='${DBUSER}' AND host='${IP}'" </dev/null)"
SENHA=""
if [ "$EXISTE" = "0" ] || [ "${RESET_SENHA:-0}" = "1" ]; then
  SENHA="$(openssl rand -hex 16)"
fi
{
  if [ -n "$SENHA" ]; then
    echo "CREATE USER IF NOT EXISTS '${DBUSER}'@'${IP}' IDENTIFIED BY '${SENHA}';"
    echo "ALTER USER '${DBUSER}'@'${IP}' IDENTIFIED BY '${SENHA}';"
  fi
  for banco in $BANCOS; do
    echo "GRANT ${PRIVS} ON ${banco}.* TO '${DBUSER}'@'${IP}';"
  done
  echo "FLUSH PRIVILEGES;"
} | mysql_root

# --- 2. firewall ------------------------------------------------------------
mkdir -p /etc/dschmitt
touch "$ARQ_IPS"
grep -qxF "$IP" "$ARQ_IPS" || echo "$IP" >> "$ARQ_IPS"

cat > /usr/local/sbin/dschmitt-db-firewall <<EOF
#!/usr/bin/env bash
# Gerado por docker/liberar-ip-dev.sh. Reaplica a regra da 3306 a partir de $ARQ_IPS.
set -euo pipefail
iptables -N DSCHMITT-DB 2>/dev/null || iptables -F DSCHMITT-DB
while read -r ip; do
  [ -n "\$ip" ] && iptables -A DSCHMITT-DB -s "\$ip" -j ACCEPT
done < $ARQ_IPS
iptables -A DSCHMITT-DB -j DROP
iptables -C DOCKER-USER -i $IFACE -p tcp --dport 3306 -j DSCHMITT-DB 2>/dev/null \
  || iptables -I DOCKER-USER 1 -i $IFACE -p tcp --dport 3306 -j DSCHMITT-DB
EOF
chmod 750 /usr/local/sbin/dschmitt-db-firewall

# --- 3. persistencia --------------------------------------------------------
cat > /etc/systemd/system/dschmitt-db-firewall.service <<'EOF'
[Unit]
Description=Firewall da porta 3306 do MariaDB (D. Schmitt)
After=docker.service network-online.target
Wants=docker.service

[Service]
Type=oneshot
RemainAfterExit=yes
ExecStart=/usr/local/sbin/dschmitt-db-firewall

[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload
systemctl enable dschmitt-db-firewall.service >/dev/null 2>&1
systemctl restart dschmitt-db-firewall.service

echo
echo "== Regras ativas =="
iptables -S DOCKER-USER
iptables -S DSCHMITT-DB
echo
echo "== Pronto =="
echo "Host:    179.197.234.77   (sistema.dschmitt.com.br)"
echo "Porta:   3306"
echo "Usuario: ${DBUSER}"
echo "Senha:   ${SENHA:-(inalterada: a mesma de antes)}"
echo "Bancos:  ${BANCOS}  | privilegios: ${PRIVS}"
echo "Vale so a partir do IP ${IP}. Mande a senha por canal seguro."
echo "A porta so passa a existir depois do deploy do compose com 'ports: 3306:3306'."
