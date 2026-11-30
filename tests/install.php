<?php
// Test-only: install WordPress on SQLite and activate the plugin.
define( 'WP_INSTALLING', true );
$_SERVER['HTTP_HOST'] = '127.0.0.1:8899';
require ( getenv( 'WP_DIR' ) ? getenv( 'WP_DIR' ) : dirname( __DIR__ ) . '/wp' ) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
if ( ! is_blog_installed() ) {
	wp_install( 'Test Site', 'admin', 'admin@example.com', true, '', 'adminpass' );
}
update_option( 'active_plugins', array( 'sqlite-database-integration/load.php', 'agency-cookie-consent/agency-cookie-consent.php' ) );
update_option( 'permalink_structure', '' );
echo "installed\n";
