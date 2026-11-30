#!/usr/bin/env bash
# Builds dist/agency-cookie-consent-<version>.zip and its SHA-256 checksum.
set -euo pipefail
cd "$(dirname "$0")"
VERSION=$(grep -m1 "Version:" agency-cookie-consent/agency-cookie-consent.php | awk '{print $NF}')
mkdir -p dist
rm -f "dist/agency-cookie-consent-$VERSION.zip"
zip -rqX "dist/agency-cookie-consent-$VERSION.zip" agency-cookie-consent -x '*.DS_Store'
(cd dist && sha256sum "agency-cookie-consent-$VERSION.zip" > "agency-cookie-consent-$VERSION.zip.sha256")
echo "Built dist/agency-cookie-consent-$VERSION.zip"
cat "dist/agency-cookie-consent-$VERSION.zip.sha256"
