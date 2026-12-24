#!/usr/bin/env bash
# Esegue i test con archivio ordini nuovo (HPOS) e classico. Serve il sito avviato da up.sh.
set -uo pipefail
cd "$(dirname "$0")"
export MSYS_NO_PATHCONV=1
wp() { docker compose exec -T cli php -d memory_limit=512M /usr/local/bin/wp "$@"; }
FAIL=0
for HPOS in yes no; do
	wp wc hpos sync >/dev/null 2>&1
	wp option update woocommerce_custom_orders_table_enabled "$HPOS" >/dev/null
	[ "$(wp option get woocommerce_custom_orders_table_enabled)" = "$HPOS" ] || { echo "KO  archivio ordini non cambiato"; FAIL=1; }
	docker compose exec -T cli sh -c ': > wp-content/debug.log'
	echo "== Archivio ordini: $([ $HPOS = yes ] && echo 'nuovo (HPOS)' || echo classico)"
	wp eval-file /tests/verify.php || FAIL=1
	NOTICES="$(docker compose exec -T cli sh -c 'grep -c "wp-order-withdrawal" wp-content/debug.log || true')"
	if [ "${NOTICES:-0}" != "0" ]; then echo "KO  avvisi PHP del plugin nel log: $NOTICES"; docker compose exec -T cli sh -c 'grep "wp-order-withdrawal" wp-content/debug.log | cut -c1-300 | sort | uniq -c | head -5'; FAIL=1; fi
done
exit $FAIL
