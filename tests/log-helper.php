<?php
// Test-only helper for the consent log: php log-helper.php <command> [arg]
$_SERVER['HTTP_HOST'] = '127.0.0.1:8899';
require ( getenv( 'WP_DIR' ) ? getenv( 'WP_DIR' ) : dirname( __DIR__ ) . '/wp' ) . '/wp-load.php';
global $wpdb;
$table = $wpdb->prefix . 'acc_consent_log';
ACC_Log::maybe_install();
$cmd = $argv[1] ?? '';
$arg = $argv[2] ?? '';
switch ( $cmd ) {
	case 'clear':
		$wpdb->query( "DELETE FROM {$table}" );
		foreach ( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\\_transient%acc\\_rl\\_%'" ) as $o ) {
			delete_option( $o );
		}
		echo "ok\n";
		break;
	case 'rows':
		echo wp_json_encode( $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id ASC", ARRAY_A ) ) . "\n";
		break;
	case 'texts':
		echo wp_json_encode( get_option( 'acc_banner_texts' ) ) . "\n";
		break;
	case 'insert-old': // Insert one record dated N days ago.
		$wpdb->insert( $table, array( 'consent_id' => 'aaaaaaaaaaaaaaaa', 'created_at' => gmdate( 'Y-m-d H:i:s', time() - (int) $arg * DAY_IN_SECONDS ), 'analytics' => 1, 'marketing' => 0, 'version' => 1, 'method' => 'accept_all', 'text_hash' => '' ) );
		echo "ok\n";
		break;
	case 'prune':
		ACC_Log::prune();
		echo (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) . "\n";
		break;
	case 'scan':
		update_option( 'acc_scan_results', ACC_Scanner::scan(), false );
		echo wp_json_encode( get_option( 'acc_scan_results' ) ) . "\n";
		break;
	case 'clear-scan':
		delete_option( 'acc_scan_results' );
		echo "ok\n";
		break;
	case 'policy-page': // Create (once) a page holding [cookie_list] and print its URL.
		$id = (int) get_option( 'acc_test_policy_page' );
		if ( ! $id || ! get_post( $id ) ) {
			$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Cookie policy', 'post_content' => '[cookie_list]' ) );
			update_option( 'acc_test_policy_page', $id );
		}
		echo get_permalink( $id ) . "\n";
		break;
	case 'stub-conflict': // on|off: a fake "Cookie Notice" plugin.
		$dir = WP_PLUGIN_DIR . '/cookie-notice';
		if ( 'on' === $arg ) {
			wp_mkdir_p( $dir );
			file_put_contents( $dir . '/cookie-notice.php', "<?php\n/*\nPlugin Name: Cookie Notice & Compliance (test stub)\n*/\n" );
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			activate_plugin( 'cookie-notice/cookie-notice.php' );
		} else {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			deactivate_plugins( 'cookie-notice/cookie-notice.php' );
			@unlink( $dir . '/cookie-notice.php' );
			@rmdir( $dir );
		}
		echo "ok\n";
		break;
	case 'kill-switch': // on|off: define ACC_DISABLE via a must-use plugin.
		$f = WPMU_PLUGIN_DIR . '/acc-disable-test.php';
		if ( 'on' === $arg ) {
			file_put_contents( $f, "<?php define( 'ACC_DISABLE', true );\n" );
		} else {
			@unlink( $f );
		}
		echo "ok\n";
		break;
	case 'table-exists':
		echo $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ? "yes\n" : "no\n";
		break;
}
