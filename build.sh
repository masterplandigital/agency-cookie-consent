#!/usr/bin/env bash
# Builds dist/agency-cookie-consent-<version>.zip and its SHA-256 checksum.
# The build is reproducible: the same commit always gives byte-identical zips, so anyone can
# rebuild a release from its tag and check it matches what sites download.
set -euo pipefail
cd "$(dirname "$0")"
VERSION=$(grep -m1 "Version:" agency-cookie-consent/agency-cookie-consent.php | awk '{print $NF}')
EPOCH=$(git log -1 --format=%ct 2>/dev/null || echo 1700000000)
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
cp -R agency-cookie-consent "$TMP/"
find "$TMP/agency-cookie-consent" -name '.DS_Store' -delete
find "$TMP/agency-cookie-consent" -type d -exec chmod 755 {} +
find "$TMP/agency-cookie-consent" -type f -exec chmod 644 {} +
find "$TMP/agency-cookie-consent" -exec touch -h -d "@$EPOCH" {} +
mkdir -p dist
OUT="$PWD/dist/agency-cookie-consent-$VERSION.zip"
rm -f "$OUT"
(cd "$TMP" && find agency-cookie-consent -print | LC_ALL=C sort | TZ=UTC zip -qX -@ "$OUT")
(cd dist && sha256sum "agency-cookie-consent-$VERSION.zip" > "agency-cookie-consent-$VERSION.zip.sha256")
echo "Built dist/agency-cookie-consent-$VERSION.zip"
cat "dist/agency-cookie-consent-$VERSION.zip.sha256"
