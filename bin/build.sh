#!/usr/bin/env bash
# Costruisce build/wp-order-withdrawal-X.Y.Z.zip. Richiede composer, npm e wp-cli.
set -euo pipefail
cd "$(dirname "$0")/.."
SLUG=wp-order-withdrawal
VERSION="$(bash bin/version.sh)"
bash bin/changelog.sh "$VERSION" >/dev/null
rm -rf build && mkdir -p "build/${SLUG}"
npm ci --ignore-scripts --no-audit --no-fund
npm run build
bash bin/check-i18n.sh
wp i18n make-mo languages
cp -r wp-order-withdrawal.php uninstall.php LICENSE README.md CHANGELOG.md composer.json composer.lock src templates languages "build/${SLUG}/"
mkdir -p "build/${SLUG}/assets" "build/${SLUG}/docs"
cp -r assets/css "build/${SLUG}/assets/"
[ -f docs/manuale.pdf ] && cp docs/manuale.pdf "build/${SLUG}/docs/"
composer install --no-dev --optimize-autoloader --no-interaction --working-dir="build/${SLUG}"
rm "build/${SLUG}/composer.json" "build/${SLUG}/composer.lock"
for f in vendor/autoload.php assets/css/withdrawal.css languages/${SLUG}-it_IT.mo; do
	[ -s "build/${SLUG}/$f" ] || { echo "Manca $f nello zip" >&2; exit 1; }
done
(cd build && zip -rq "${SLUG}-${VERSION}.zip" "${SLUG}")
rm -rf "build/${SLUG}"
ls -la build
