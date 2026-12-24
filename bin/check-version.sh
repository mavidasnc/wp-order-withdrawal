#!/usr/bin/env bash
# Se i file distribuiti cambiano rispetto a <base>, la versione deve salire e avere la sua sezione nel CHANGELOG.
set -euo pipefail
cd "$(dirname "$0")/.."
BASE="$1"
if git diff --quiet "$BASE...HEAD" -- wp-order-withdrawal.php uninstall.php src templates assets languages composer.json composer.lock docs/manuale.pdf; then
	echo "Il plugin non cambia: nessuna nuova versione richiesta."
	exit 0
fi
NEW="$(bash bin/version.sh)"
OLD="$(git show "$BASE:wp-order-withdrawal.php" 2>/dev/null | sed -nE 's/^ \* Version: +([0-9.]+)\r?$/\1/p' || true)"
if [ -n "$OLD" ] && { [ "$NEW" = "$OLD" ] || [ "$(printf '%s\n%s\n' "$OLD" "$NEW" | sort -V | tail -1)" != "$NEW" ]; }; then
	echo "Il plugin cambia ma la versione no (${OLD} -> ${NEW}): alzala nell'header di wp-order-withdrawal.php" >&2
	exit 1
fi
if git rev-parse -q --verify "refs/tags/v${NEW}" >/dev/null; then
	echo "La versione ${NEW} è già stata pubblicata" >&2
	exit 1
fi
bash bin/changelog.sh "$NEW" >/dev/null
echo "Versione ${NEW}: a posto."
