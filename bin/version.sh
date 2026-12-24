#!/usr/bin/env bash
# Stampa la versione: l'unica fonte è l'header del plugin.
set -euo pipefail
VERSION="$(sed -nE 's/^ \* Version: +([0-9]+\.[0-9]+\.[0-9]+)\r?$/\1/p' "$(dirname "$0")/../wp-order-withdrawal.php")"
[ -n "$VERSION" ] || { echo "Versione non trovata nell'header" >&2; exit 1; }
echo "$VERSION"
