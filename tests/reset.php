<?php
// Test-only: reset plugin settings, optionally applying JSON overrides from argv[1].
$_SERVER['HTTP_HOST'] = '127.0.0.1:8899';
require ( getenv( 'WP_DIR' ) ? getenv( 'WP_DIR' ) : dirname( __DIR__ ) . '/wp' ) . '/wp-load.php';
$o = isset( $argv[1] ) ? json_decode( $argv[1], true ) : array();
update_option( 'acc_settings', array_merge( ACC_Settings::defaults(), (array) $o ) );
echo "reset\n";
