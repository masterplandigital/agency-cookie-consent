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
echo "== Embeds, scan, cookie list";  reset; node "$ROOT/tests/e2e/embeds-scan.test.js"
echo "== Compact phone layout";       reset; node "$ROOT/tests/e2e/compact.test.js"
# Runs last: it really reinstalls the plugin through WordPress's upgrader.
echo "== Signed updates";             reset; php "$ROOT/tests/update.php"
reset
# Fail only on PHP errors raised inside the plugin's own files.
PLUGIN_ERRORS=$(grep -E "PHP (Warning|Notice|Deprecated|Fatal error|Parse error).* in [^ ]*plugins/agency-cookie-consent/" "$WP_DIR/wp-content/debug.log" 2>/dev/null || true)
if [ -n "$PLUGIN_ERRORS" ]; then
	echo "PHP errors from the plugin:"; echo "$PLUGIN_ERRORS"; exit 1
fi
echo "All test suites passed."
