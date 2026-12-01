<?php
// Checks a signed release exactly as client sites will: php tools/verify-release.php <dir with update.json, update.json.sig and the zip>
// Uses the public keys built into the plugin. Exit code 0 = good.
define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
function wp_parse_url( $u ) { return parse_url( $u ); }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); }
class WP_Error { public $m; function __construct( $c, $m ) { $this->m = $m; } function get_error_message() { return $this->m; } }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function wp_get_environment_type() { return 'production'; }
require dirname( __DIR__ ) . '/agency-cookie-consent/includes/class-acc-updater.php';
$dir  = rtrim( $argv[1] ?? 'dist', '/' );
$body = file_get_contents( "$dir/update.json" );
$sig  = file_get_contents( "$dir/update.json.sig" );
if ( ! ACC_Updater::public_keys() ) { fwrite( STDERR, "No public key built into the plugin.\n" ); exit( 1 ); }
if ( ! ACC_Updater::signature_ok( $body, $sig, ACC_Updater::public_keys() ) ) { fwrite( STDERR, "BAD SIGNATURE\n" ); exit( 1 ); }
$m = ACC_Updater::validate_manifest( json_decode( $body, true ) );
if ( is_wp_error( $m ) ) { fwrite( STDERR, $m->get_error_message() . "\n" ); exit( 1 ); }
$zip = "$dir/agency-cookie-consent-{$m['version']}.zip";
if ( ! is_file( $zip ) || ! hash_equals( $m['sha256'], hash_file( 'sha256', $zip ) ) ) { fwrite( STDERR, "ZIP CHECKSUM MISMATCH\n" ); exit( 1 ); }
echo "OK: {$m['version']} signed and checksum matches\n";
