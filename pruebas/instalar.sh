#!/bin/bash
# Arma un WordPress limpio con el plugin. WP_ORIGEN=carpeta usa un WordPress ya bajado; WOO=0 no instala WooCommerce.
set -e
. "$(dirname "$0")/lib.sh"
rm -rf "$SITIO"; mkdir -p "$SITIO"
if [ -n "$WP_ORIGEN" ]; then cp -r "$WP_ORIGEN/." "$SITIO/"; else $WP --allow-root core download --path="$SITIO" --version="${WP_VERSION:-latest}" --quiet; fi
sql -e "DROP DATABASE IF EXISTS $DB_NAME; CREATE DATABASE $DB_NAME"
$WP --allow-root --path="$SITIO" config create --dbname="$DB_NAME" --dbuser="$DB_USER" --dbpass="$DB_PASS" --dbhost="$DB_HOST" --quiet --extra-php <<'P'
define( 'WP_DEBUG', true ); define( 'WP_DEBUG_LOG', true ); define( 'WP_DEBUG_DISPLAY', false ); define( 'DISABLE_WP_CRON', true );
P
$WP --allow-root --path="$SITIO" core install --url="$B" --title="Tienda de prueba" --admin_user=admin --admin_password=admin123x --admin_email=a@example.com --skip-email --quiet
cp -r "$AQUI/../optimizador-pro" "$SITIO/wp-content/plugins/"
$WP --allow-root --path="$SITIO" plugin activate optimizador-pro --quiet
if [ "$WOO" != "0" ]; then
  if [ -n "$WOO_ZIP" ]; then unzip -q "$WOO_ZIP" -d "$SITIO/wp-content/plugins"; else $WP --allow-root --path="$SITIO" plugin install woocommerce --quiet; fi
  # WooCommerce, recién activado, puede cancelar la primera orden de consola: se insiste.
  for i in 1 2 3 4; do w plugin is-active woocommerce && break; w plugin activate woocommerce --quiet || true; done
  w plugin is-active woocommerce || { echo "::error::WooCommerce no quedó activo"; exit 1; }
fi
$WP --allow-root --path="$SITIO" rewrite structure '/%postname%/' --quiet
echo "WordPress $(w core version) con PHP $(php -r 'echo PHP_VERSION;')"
[ "$(w eval 'echo OPRO_VERSION;')" ] || { echo "::error::El plugin no quedó activo"; exit 1; }
