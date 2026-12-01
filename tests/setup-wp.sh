#!/usr/bin/env bash
# Sets up a throwaway WordPress (SQLite, no MySQL needed) with the plugin and fake
# trackers, then starts it on http://127.0.0.1:8899. Used by CI and for local testing.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
WP="${WP_DIR:-$ROOT/wp}"

if [ ! -f "$WP/wp-settings.php" ]; then
	mkdir -p "$WP"
	curl -fsSL https://wordpress.org/latest.tar.gz | tar -xz -C "$WP" --strip-components=1
fi
if [ ! -d "$WP/wp-content/plugins/sqlite-database-integration" ]; then
	curl -fsSL -o /tmp/sqlite.zip https://downloads.wordpress.org/plugin/sqlite-database-integration.zip
	unzip -q /tmp/sqlite.zip -d "$WP/wp-content/plugins/"
fi
cp "$WP/wp-content/plugins/sqlite-database-integration/db.copy" "$WP/wp-content/db.php"
sed -i "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$WP/wp-content/plugins/sqlite-database-integration#; s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" "$WP/wp-content/db.php"

cat > "$WP/wp-config.php" <<'PHP'
<?php
define( 'DB_NAME', 'wp' ); define( 'DB_USER', '' ); define( 'DB_PASSWORD', '' ); define( 'DB_HOST', 'localhost' );
define( 'DB_CHARSET', 'utf8' ); define( 'DB_COLLATE', '' );
define( 'DB_DIR', __DIR__ . '/wp-content/database/' ); define( 'DB_FILE', '.ht.sqlite' );
foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $k ) { define( $k, 'test-only-' . $k ); }
$table_prefix = 'wp_';
define( 'WP_DEBUG', true ); define( 'WP_DEBUG_LOG', true ); define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_HOME', 'http://127.0.0.1:8899' ); define( 'WP_SITEURL', 'http://127.0.0.1:8899' );
define( 'WP_ENVIRONMENT_TYPE', 'local' ); define( 'ACC_UPDATE_TEST_KEY', 'n0lDnp2wlbxBEe0l01eV2DG8VaBH9LHX9q7jd3u0EiA=' ); // test-only key, trusted on local sites only
define( 'AUTOMATIC_UPDATER_DISABLED', true ); define( 'DISABLE_WP_CRON', true ); define( 'WP_HTTP_BLOCK_EXTERNAL', true );
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/' ); }
require_once ABSPATH . 'wp-settings.php';
PHP

mkdir -p "$WP/wp-content/database" "$WP/wp-content/mu-plugins"
rm -rf "$WP/wp-content/plugins/agency-cookie-consent"
cp -r "$ROOT/agency-cookie-consent" "$WP/wp-content/plugins/"
cp "$ROOT/tests/fixtures/fake-trackers.php" "$WP/wp-content/mu-plugins/"

WP_DIR="$WP" php "$ROOT/tests/install.php"
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8899 -t "$WP" > /tmp/wp-server.log 2>&1 &
sleep 2
curl -fsS -o /dev/null http://127.0.0.1:8899/ && echo "WordPress running on http://127.0.0.1:8899"
