# Ayudas comunes de las pruebas.
SITIO="${SITIO:-/tmp/opro-sitio}"; PUERTO="${PUERTO:-8100}"; B="http://localhost:$PUERTO"
DB_HOST="${DB_HOST:-127.0.0.1}"; DB_USER="${DB_USER:-root}"; DB_PASS="${DB_PASS:-root}"; DB_NAME="${DB_NAME:-opro_pruebas}"
AQUI="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"; FALLAS=0
WP="${WP_CLI:-wp}"
w() { $WP --allow-root --path="$SITIO" "$@" 2>/dev/null; }
ok() { if [ "$2" = "$3" ]; then echo "  bien  $1"; else echo "::error::$1: dio '$2' y se esperaba '$3'"; FALLAS=$((FALLAS+1)); fi; }
cod() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
sql() { mysql -h"$DB_HOST" -u"$DB_USER" -p"$DB_PASS" "$@" 2>/dev/null; }
servir() { pkill -f "localhost:$PUERTO" 2>/dev/null; sleep 1; PHP_CLI_SERVER_WORKERS=6 php -d opcache.enable=0 -S "localhost:$PUERTO" -t "$SITIO" "$AQUI/router.php" >/tmp/opro-servidor.log 2>&1 & sleep 2; }
fin() { if [ "$FALLAS" -gt 0 ]; then echo "$FALLAS prueba(s) fallaron"; exit 1; fi; echo "Todo bien"; }
