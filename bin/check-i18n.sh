#!/usr/bin/env bash
# Il .pot deve essere aggiornato e ogni stringa tradotta in italiano, senza voci fuzzy.
set -euo pipefail
cd "$(dirname "$0")/.."
TMP="$(mktemp -d)"
wp i18n make-pot . "$TMP/new.pot" --slug=wp-order-withdrawal --domain=wp-order-withdrawal --exclude=tests,build,vendor,node_modules --skip-js >/dev/null
ids() { php bin/po-ids.php "$1"; }
diff <(ids languages/wp-order-withdrawal.pot) <(ids "$TMP/new.pot") || { echo "languages/wp-order-withdrawal.pot non è aggiornato" >&2; exit 1; }
diff <(ids "$TMP/new.pot") <(php bin/po-ids.php languages/wp-order-withdrawal-it_IT.po translated) || { echo "Mancano traduzioni in it_IT.po" >&2; exit 1; }
echo "Traduzioni a posto."
