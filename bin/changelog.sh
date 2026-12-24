#!/usr/bin/env bash
# Stampa la sezione del CHANGELOG di una versione. Fallisce se manca o è vuota.
set -euo pipefail
NOTES="$(awk -v v="$1" '/^## \[/ { if (found) exit; if (index($0, "[" v "]")) found = 1; next } found' "$(dirname "$0")/../CHANGELOG.md")"
[ -n "${NOTES//[[:space:]]/}" ] || { echo "Manca la sezione [$1] in CHANGELOG.md" >&2; exit 1; }
echo "$NOTES"
