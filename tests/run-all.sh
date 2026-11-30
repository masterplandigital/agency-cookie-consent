#!/usr/bin/env bash
# Runs unit and browser tests against the WordPress started by setup-wp.sh.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
export WP_DIR="${WP_DIR:-$ROOT/wp}"

reset() { php "$ROOT/tests/reset.php" > /dev/null; }

echo "== Unit / security tests";      reset; php "$ROOT/tests/unit.php"
echo "== Consent flow";                reset; node "$ROOT/tests/e2e/consent.test.js"
echo "== Admin save + re-consent";     reset; node "$ROOT/tests/e2e/admin.test.js"
echo "== Overlay, branding, preview";  reset; node "$ROOT/tests/e2e/overlay-branding.test.js"
echo "== Opt-out mode + consent log"; reset; node "$ROOT/tests/e2e/optout-log.test.js"
reset
if grep -q "agency-cookie-consent" "$WP_DIR/wp-content/debug.log" 2>/dev/null; then
	echo "PHP notices from the plugin:"; grep "agency-cookie-consent" "$WP_DIR/wp-content/debug.log"; exit 1
fi
echo "All test suites passed."
