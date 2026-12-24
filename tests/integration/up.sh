#!/usr/bin/env bash
# Avvia il sito di prova. Uso: up.sh  (PHP_VERSION=8.3|8.4, PLUGIN_DIR=cartella del plugin da provare)
set -euo pipefail
cd "$(dirname "$0")"
export MSYS_NO_PATHCONV=1
WC_VERSION="${WC_VERSION:-11.4.1}"
docker compose up -d --quiet-pull --wait db wp 2>&1 | tail -3
docker compose up -d cli 2>&1 | tail -1
wp() { docker compose exec -T cli php -d memory_limit=512M /usr/local/bin/wp "$@"; }
until docker compose exec -T cli test -f wp-config.php; do sleep 1; done
# La cartella montata dei plugin nasce di root: la si rende scrivibile solo dentro il contenitore.
docker compose exec -T -u root wp chown www-data:www-data wp-content wp-content/plugins wp-content/themes
wp core is-installed 2>/dev/null || wp core install --url=http://localhost:8897 --title="Negozio di prova" --admin_user=admin --admin_password=admin --admin_email=negozio@example.com --skip-email
if [ -n "${WP_VERSION:-}" ]; then wp core update --version="$WP_VERSION" --force; fi
wp language core install it_IT --activate || true
wp option update timezone_string Europe/Rome
wp plugin is-installed woocommerce || wp plugin install woocommerce --version="$WC_VERSION"
wp plugin activate woocommerce
wp theme is-installed blocksy || wp theme install blocksy
wp theme activate "${THEME:-blocksy}"
wp language plugin install woocommerce it_IT || true
wp db query "CREATE TABLE IF NOT EXISTS wp_mvow_test_mail (id INT AUTO_INCREMENT PRIMARY KEY, data LONGTEXT)"
wp plugin activate wp-order-withdrawal
wp rewrite structure '/%postname%/' --hard
wp core version; wp plugin list --fields=name,version,status
