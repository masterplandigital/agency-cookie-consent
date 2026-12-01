<?php
// Test-only: signed updates. Fakes GitHub with pre_http_request and signs with a throwaway test key
// (trusted only because the test site is WP_ENVIRONMENT_TYPE=local), then runs WordPress's real upgrader.
$_SERVER['HTTP_HOST'] = '127.0.0.1:8899';
require ( getenv( 'WP_DIR' ) ? getenv( 'WP_DIR' ) : dirname( __DIR__ ) . '/wp' ) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/misc.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
wp_set_current_user( 1 );
$fail = 0;
function check( $c, $m ) { global $fail; echo ( $c ? 'PASS ' : 'FAIL ' ) . $m . "\n"; if ( ! $c ) { $fail++; } }

$kp     = sodium_crypto_sign_seed_keypair( str_repeat( 'T', 32 ) ); // Matches ACC_UPDATE_TEST_KEY in the test wp-config.
$secret = sodium_crypto_sign_secretkey( $kp );
$other  = sodium_crypto_sign_secretkey( sodium_crypto_sign_seed_keypair( str_repeat( 'X', 32 ) ) );
$base   = ACC_Updater::basename();
$src    = dirname( __DIR__ ) . '/agency-cookie-consent';

// A "new release": this plugin with its version set to 9.9.9.
$zip_path = sys_get_temp_dir() . '/acc-test-9.9.9.zip';
@unlink( $zip_path );
$z = new ZipArchive();
$z->open( $zip_path, ZipArchive::CREATE );
$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $src, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	$rel  = 'agency-cookie-consent/' . substr( $f->getPathname(), strlen( $src ) + 1 );
	$data = file_get_contents( $f->getPathname() );
	if ( 'agency-cookie-consent/agency-cookie-consent.php' === $rel ) {
		$data = preg_replace( '/Version:(\s+)[\d.]+/', 'Version:${1}9.9.9', $data, 1 );
	}
	$z->addFromString( $rel, $data );
}
$z->close();
$zip = file_get_contents( $zip_path );

$GLOBALS['fake'] = array();
function make_release( $over = array(), $key = null ) {
	global $secret, $zip;
	$m = array_merge(
		array(
			'slug'         => 'agency-cookie-consent',
			'version'      => '9.9.9',
			'package'      => 'https://github.com/masterplandigital/agency-cookie-consent/releases/download/v9.9.9/agency-cookie-consent-9.9.9.zip',
			'sha256'       => hash( 'sha256', $zip ),
			'requires'     => '6.3',
			'requires_php' => '7.4',
			'tested'       => '7.1',
			'released'     => '2026-12-01',
			'changelog'    => "* Test release\n<script>alert(1)</script>",
		),
		$over
	);
	$body = json_encode( $m, JSON_UNESCAPED_SLASHES );
	$GLOBALS['fake'] = array(
		'manifest' => $body,
		'sig'      => base64_encode( sodium_crypto_sign_detached( $body, $key ? $key : $secret ) ),
		'zip'      => $zip,
	);
	delete_site_transient( ACC_Updater::CACHE );
	delete_site_transient( 'update_plugins' );
}
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		$ok = function ( $body ) { return array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'body' => $body, 'headers' => array(), 'cookies' => array() ); };
		if ( 0 === strpos( $url, 'https://api.wordpress.org/plugins/update-check/' ) ) {
			return $ok( '{"plugins":[],"translations":[],"no_update":[]}' );
		}
		if ( ACC_Updater::RELEASES . 'update.json' === $url ) {
			return $ok( $GLOBALS['fake']['manifest'] );
		}
		if ( ACC_Updater::RELEASES . 'update.json.sig' === $url ) {
			return $ok( $GLOBALS['fake']['sig'] );
		}
		if ( 0 === strpos( $url, 'https://github.com/masterplandigital/agency-cookie-consent/releases/download/' ) ) {
			$GLOBALS['downloads'] = ( $GLOBALS['downloads'] ?? 0 ) + 1;
			if ( ! empty( $args['stream'] ) ) {
				file_put_contents( $args['filename'], $GLOBALS['fake']['zip'] );
				return $ok( '' );
			}
			return $ok( $GLOBALS['fake']['zip'] );
		}
		return $pre;
	},
	10,
	3
);
function offered() {
	delete_site_transient( 'update_plugins' );
	wp_update_plugins();
	$t = get_site_transient( 'update_plugins' );
	return isset( $t->response[ ACC_Updater::basename() ] ) ? $t->response[ ACC_Updater::basename() ] : null;
}

// Header protects against a same-named plugin on WordPress.org.
$data = get_plugin_data( ACC_FILE, false, false );
check( 'https://github.com/masterplandigital/agency-cookie-consent' === $data['UpdateURI'], 'Update URI header points at the GitHub repo' );

// A correctly signed release is offered.
make_release();
$u = offered();
check( $u && '9.9.9' === $u->new_version && false !== strpos( $u->package, '/releases/download/v9.9.9/' ), 'signed release is offered as an update' );
check( false !== strpos( wp_json_encode( ACC_Updater::status() ), '9.9.9' ), 'status remembers the verified release' );

// Anything not signed by a trusted key is ignored.
make_release( array(), $other );
check( null === offered(), 'release signed with an unknown key is ignored' );
check( false !== strpos( ACC_Updater::status()['error'] ?? '', 'not signed' ), 'status explains the signature failure' );
make_release();
$GLOBALS['fake']['manifest'] = str_replace( '9.9.9', '9.9.8', $GLOBALS['fake']['manifest'] );
check( null === offered(), 'manifest edited after signing is ignored' );
make_release();
$GLOBALS['fake']['sig'] = 'not-base64!!';
check( null === offered(), 'garbage signature is ignored' );

// Signed manifests must still point only at this repo's own release.
make_release( array( 'package' => 'https://evil.example/agency-cookie-consent-9.9.9.zip' ) );
check( null === offered(), 'signed manifest pointing at another host is rejected' );
make_release( array( 'package' => 'https://github.com/someone-else/agency-cookie-consent/releases/download/v9.9.9/agency-cookie-consent-9.9.9.zip' ) );
check( null === offered(), 'signed manifest pointing at another GitHub repo is rejected' );
make_release( array( 'slug' => 'other-plugin' ) );
check( null === offered(), 'manifest for another plugin is rejected' );
make_release( array( 'sha256' => 'xyz' ) );
check( null === offered(), 'manifest with a malformed checksum is rejected' );

// Details popup: changelog is shown as text, never HTML.
make_release();
$info = ACC_Updater::info( false, 'plugin_information', (object) array( 'slug' => 'agency-cookie-consent' ) );
check( $info && '9.9.9' === $info->version && false === strpos( $info->sections['changelog'], '<script' ), 'details popup shows the signed changelog safely' );
check( false === ACC_Updater::info( false, 'plugin_information', (object) array( 'slug' => 'akismet' ) ), 'other plugins\' details untouched' );

// Downloads: checksum enforced, other plugins untouched.
check( false === ACC_Updater::verify_download( false, 'https://downloads.wordpress.org/plugin/akismet.zip', null, array( 'plugin' => 'akismet/akismet.php' ) ), 'other plugins\' downloads untouched' );
check( false === ACC_Updater::verify_download( false, '/tmp/manual-upload.zip', null, array( 'type' => 'plugin', 'action' => 'install' ) ), 'manual zip uploads by an admin still work' );
$bad = ACC_Updater::verify_download( false, 'https://example.com/other.zip', null, array( 'plugin' => $base ) );
check( is_wp_error( $bad ) && 'acc_unverified' === $bad->get_error_code(), 'update of this plugin from an unsigned address is refused' );
$GLOBALS['fake']['zip'] = $zip . 'tampered';
$bad = ACC_Updater::verify_download( false, json_decode( $GLOBALS['fake']['manifest'], true )['package'], null, array( 'plugin' => $base ) );
check( is_wp_error( $bad ) && 'acc_checksum' === $bad->get_error_code(), 'tampered zip refused (checksum mismatch)' );
$GLOBALS['fake']['zip'] = $zip;

// No unattended updates unless a site opts in.
check( false === ACC_Updater::no_auto_update( true, (object) array( 'plugin' => $base ) ), 'automatic background updates are off for this plugin' );
check( true === ACC_Updater::no_auto_update( true, (object) array( 'plugin' => 'akismet/akismet.php' ) ), 'other plugins\' auto-update settings untouched' );

// Settings screen shows the status line.
require_once ABSPATH . 'wp-admin/includes/template.php';
ob_start();
ACC_Settings::render();
$html = ob_get_clean();
check( false !== strpos( $html, 'Signed update 9.9.9 is available' ), 'settings screen shows the signed update' );

// End to end: WordPress's own upgrader installs the signed release.
make_release();
offered();
$GLOBALS['downloads'] = 0;
$up     = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
$result = $up->upgrade( $base );
$after  = get_plugin_data( WP_PLUGIN_DIR . '/' . $base, false, false );
check( true === $result && '9.9.9' === $after['Version'] && 1 === $GLOBALS['downloads'], 'WordPress upgrader installs the verified release (' . wp_json_encode( $result ) . ')' );
// A tampered zip is refused by the real upgrader too, and the installed plugin is left alone.
make_release( array( 'version' => '9.9.10', 'package' => 'https://github.com/masterplandigital/agency-cookie-consent/releases/download/v9.9.10/agency-cookie-consent-9.9.10.zip' ) );
offered();
$GLOBALS['fake']['zip'] = $zip . 'tampered';
$up     = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
$result = $up->upgrade( $base );
$after  = get_plugin_data( WP_PLUGIN_DIR . '/' . $base, false, false );
$msgs = wp_json_encode( $up->skin->get_upgrade_messages() );
check( true !== $result && '9.9.9' === $after['Version'] && false !== strpos( $msgs, 'did not match its signed checksum' ), 'real upgrader refuses a tampered zip and keeps the installed version' );

// Put the plugin under test back.
if ( ! is_plugin_active( $base ) ) { activate_plugin( $base ); }
$dest = WP_PLUGIN_DIR . '/agency-cookie-consent';
$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $src, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
foreach ( $it as $f ) {
	$to = $dest . '/' . substr( $f->getPathname(), strlen( $src ) + 1 );
	$f->isDir() ? wp_mkdir_p( $to ) : copy( $f->getPathname(), $to );
}
delete_site_transient( ACC_Updater::CACHE );
delete_site_transient( 'update_plugins' );
@unlink( $zip_path );

echo $fail ? "$fail FAILURE(S)\n" : "ALL PASSED\n";
exit( $fail ? 1 : 0 );
