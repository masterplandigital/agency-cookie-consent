<?php
/**
 * Updates from GitHub releases, signed by Masterplan Digital.
 *
 * How it stays safe:
 * - The "Update URI" header stops WordPress.org ever offering a same-named plugin in its place.
 * - Each release has an update.json manifest and an Ed25519 signature, made by the release
 *   workflow only after Masterplan Digital approves the release. A manifest without a valid
 *   signature from a key built into this plugin is ignored.
 * - The manifest holds the SHA-256 of the release zip. The zip is checked against it before
 *   WordPress installs anything, so a swapped or corrupted download is refused.
 * - Automatic background updates are off for this plugin: an admin chooses when to update.
 *
 * @package AgencyCookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ACC_Updater {

	const SLUG         = 'agency-cookie-consent';
	const RELEASES     = 'https://github.com/masterplandigital/agency-cookie-consent/releases/latest/download/';
	const PACKAGE_PATH = '/masterplandigital/agency-cookie-consent/releases/download/';
	const CACHE        = 'acc_update_manifest';
	const CACHE_TTL    = 12 * HOUR_IN_SECONDS;
	const RETRY_TTL    = HOUR_IN_SECONDS;
	const MAX_MANIFEST = 65536;

	/**
	 * Ed25519 public keys (base64) whose signatures are trusted.
	 * The matching private key is held only as a locked GitHub secret in the "release"
	 * environment, used solely by the release workflow after Masterplan Digital approves it.
	 */
	const PUBLIC_KEYS = array(
		'h1eeTLu7YNnay/SqxJZX/g9WiaACEhMgcw09MG+tHLk=', // Masterplan Digital release key, created 2026-12-01.
	);

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 20, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'verify_download' ), 10, 4 );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'no_auto_update' ), 10, 2 );
		add_action( 'load-update-core.php', array( __CLASS__, 'maybe_force_check' ) );
	}

	public static function basename() {
		return plugin_basename( ACC_FILE );
	}

	/**
	 * Trusted keys. A test key can be added only on local / development sites (used by the test suite).
	 *
	 * @return string[] Raw 32-byte keys.
	 */
	public static function public_keys() {
		$keys = self::PUBLIC_KEYS;
		if ( defined( 'ACC_UPDATE_TEST_KEY' ) && in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) {
			$keys[] = ACC_UPDATE_TEST_KEY;
		}
		$raw = array();
		foreach ( $keys as $k ) {
			$b = base64_decode( (string) $k, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- public key, not code.
			if ( false !== $b && SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES === strlen( $b ) ) {
				$raw[] = $b;
			}
		}
		return $raw;
	}

	/**
	 * True if $sig_b64 is a valid signature of $body by one of $keys.
	 *
	 * @param string   $body    Exact manifest bytes.
	 * @param string   $sig_b64 Base64 signature.
	 * @param string[] $keys    Raw public keys.
	 * @return bool
	 */
	public static function signature_ok( $body, $sig_b64, $keys ) {
		$sig = base64_decode( trim( (string) $sig_b64 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- signature bytes, not code.
		if ( false === $sig || SODIUM_CRYPTO_SIGN_BYTES !== strlen( $sig ) || ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return false;
		}
		foreach ( $keys as $key ) {
			try {
				if ( sodium_crypto_sign_verify_detached( $sig, (string) $body, $key ) ) {
					return true;
				}
			} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- try the next key.
			}
		}
		return false;
	}

	/**
	 * Checks a decoded manifest has exactly what we expect, and nothing pointing elsewhere.
	 *
	 * @param mixed $m Decoded JSON.
	 * @return array|WP_Error
	 */
	public static function validate_manifest( $m ) {
		if ( ! is_array( $m ) || self::SLUG !== ( $m['slug'] ?? '' ) ) {
			return new WP_Error( 'acc_manifest', 'Manifest is not for this plugin.' );
		}
		if ( ! preg_match( '/^\d+\.\d+\.\d+$/', (string) ( $m['version'] ?? '' ) ) ) {
			return new WP_Error( 'acc_manifest', 'Manifest version is not valid.' );
		}
		if ( ! preg_match( '/^[0-9a-f]{64}$/', (string) ( $m['sha256'] ?? '' ) ) ) {
			return new WP_Error( 'acc_manifest', 'Manifest checksum is not valid.' );
		}
		$p        = wp_parse_url( (string) ( $m['package'] ?? '' ) );
		$expected = self::PACKAGE_PATH . 'v' . $m['version'] . '/' . self::SLUG . '-' . $m['version'] . '.zip';
		if ( ! $p || 'https' !== ( $p['scheme'] ?? '' ) || 'github.com' !== ( $p['host'] ?? '' ) || ( $p['path'] ?? '' ) !== $expected || isset( $p['query'] ) ) {
			return new WP_Error( 'acc_manifest', 'Manifest download address is not this plugin\'s GitHub release.' );
		}
		foreach ( array( 'requires', 'requires_php', 'tested' ) as $k ) {
			if ( isset( $m[ $k ] ) && ! preg_match( '/^\d+(\.\d+){0,2}$/', (string) $m[ $k ] ) ) {
				return new WP_Error( 'acc_manifest', 'Manifest requirement is not valid.' );
			}
		}
		$m['changelog'] = isset( $m['changelog'] ) ? substr( wp_strip_all_tags( (string) $m['changelog'] ), 0, 20000 ) : '';
		$m['released']  = isset( $m['released'] ) ? substr( sanitize_text_field( (string) $m['released'] ), 0, 30 ) : '';
		return $m;
	}

	/**
	 * The latest verified manifest, or null. Cached; failures are remembered briefly so a
	 * GitHub outage never slows the admin down.
	 *
	 * @param bool $force Ignore the cache.
	 * @return array|null
	 */
	public static function manifest( $force = false ) {
		$cached = get_site_transient( self::CACHE );
		if ( ! $force && is_array( $cached ) ) {
			return isset( $cached['manifest'] ) ? $cached['manifest'] : null;
		}
		$result = self::fetch();
		$store  = is_wp_error( $result )
			? array(
				'error'   => $result->get_error_message(),
				'checked' => time(),
			)
			: array(
				'manifest' => $result,
				'checked'  => time(),
			);
		set_site_transient( self::CACHE, $store, is_wp_error( $result ) ? self::RETRY_TTL : self::CACHE_TTL );
		return is_wp_error( $result ) ? null : $result;
	}

	/**
	 * Status for the settings screen.
	 *
	 * @return array
	 */
	public static function status() {
		$c = get_site_transient( self::CACHE );
		return is_array( $c ) ? $c : array();
	}

	/**
	 * @return array|WP_Error
	 */
	private static function fetch() {
		$keys = self::public_keys();
		if ( ! $keys ) {
			return new WP_Error( 'acc_no_keys', 'No signing key is built into this version, so updates are not checked.' );
		}
		$args = array(
			'timeout'             => 10,
			'redirection'         => 5,
			'limit_response_size' => self::MAX_MANIFEST,
			'user-agent'          => 'AgencyCookieConsent/' . ACC_VERSION . '; ' . home_url( '/' ),
		);
		$body = wp_safe_remote_get( self::RELEASES . 'update.json', $args );
		$sig  = wp_safe_remote_get( self::RELEASES . 'update.json.sig', $args );
		foreach ( array( $body, $sig ) as $r ) {
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			if ( 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
				return new WP_Error( 'acc_http', 'GitHub returned HTTP ' . (int) wp_remote_retrieve_response_code( $r ) . '.' );
			}
		}
		$raw = wp_remote_retrieve_body( $body );
		if ( ! self::signature_ok( $raw, wp_remote_retrieve_body( $sig ), $keys ) ) {
			return new WP_Error( 'acc_signature', 'The update was not signed by Masterplan Digital, so it was ignored.' );
		}
		return self::validate_manifest( json_decode( $raw, true ) );
	}

	/**
	 * Feeds WordPress's update check (WordPress 5.8+ "Update URI" hook).
	 *
	 * @param array|false $update      Existing update data.
	 * @param array       $plugin_data Plugin headers.
	 * @param string      $plugin_file Plugin basename.
	 * @return array|false
	 */
	public static function check( $update, $plugin_data, $plugin_file ) {
		if ( self::basename() !== $plugin_file ) {
			return $update;
		}
		$m = self::manifest();
		if ( ! $m ) {
			return $update;
		}
		return array(
			'id'           => 'github.com/masterplandigital/agency-cookie-consent',
			'slug'         => self::SLUG,
			'plugin'       => $plugin_file,
			'version'      => $m['version'],
			'url'          => 'https://github.com/masterplandigital/agency-cookie-consent',
			'package'      => $m['package'],
			'requires'     => $m['requires'] ?? '',
			'requires_php' => $m['requires_php'] ?? '',
			'tested'       => $m['tested'] ?? '',
			'autoupdate'   => false,
		);
	}

	/**
	 * "View details" popup on the Plugins and Updates screens.
	 *
	 * @param false|object|array $res    Result so far.
	 * @param string             $action API action.
	 * @param object             $args   Request.
	 * @return false|object|array
	 */
	public static function info( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $res;
		}
		$m = self::manifest();
		if ( ! $m ) {
			return $res;
		}
		return (object) array(
			'name'          => 'Agency Cookie Consent',
			'slug'          => self::SLUG,
			'version'       => $m['version'],
			'author'        => '<a href="https://www.masterplandigital.co.uk/">Masterplan Digital</a>',
			'homepage'      => 'https://github.com/masterplandigital/agency-cookie-consent',
			'requires'      => $m['requires'] ?? '',
			'requires_php'  => $m['requires_php'] ?? '',
			'tested'        => $m['tested'] ?? '',
			'last_updated'  => $m['released'],
			'download_link' => $m['package'],
			'sections'      => array(
				'changelog' => wpautop( esc_html( $m['changelog'] ) ),
			),
		);
	}

	/**
	 * Downloads our package itself and refuses it unless its SHA-256 matches the signed manifest.
	 *
	 * @param mixed       $reply      False to let WordPress download.
	 * @param string      $package    Package URL or path.
	 * @param WP_Upgrader $upgrader   Upgrader.
	 * @param array       $hook_extra Context.
	 * @return mixed
	 */
	public static function verify_download( $reply, $package, $upgrader, $hook_extra = array() ) {
		if ( false !== $reply ) {
			return $reply;
		}
		$ours_by_url = is_string( $package ) && 0 === strpos( $package, 'https://github.com' . self::PACKAGE_PATH );
		$ours_update = isset( $hook_extra['plugin'] ) && self::basename() === $hook_extra['plugin'];
		if ( ! $ours_by_url && ! $ours_update ) {
			return $reply; // Not this plugin.
		}
		if ( $ours_update && ! $ours_by_url && ! preg_match( '#^https?://#i', (string) $package ) ) {
			return $reply; // A zip on this server chosen by an admin (manual upload).
		}
		$m = self::manifest();
		if ( ! $m || $m['package'] !== $package ) {
			$m = self::manifest( true );
		}
		if ( ! $m || $m['package'] !== $package ) {
			return new WP_Error( 'acc_unverified', __( 'Agency Cookie Consent: this download is not a signed Masterplan Digital release, so it was not installed.', 'agency-cookie-consent' ) );
		}
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$file = download_url( $package, 300 );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( ! hash_equals( $m['sha256'], (string) hash_file( 'sha256', $file ) ) ) {
			wp_delete_file( $file );
			return new WP_Error( 'acc_checksum', __( 'Agency Cookie Consent: the downloaded update did not match its signed checksum, so it was not installed.', 'agency-cookie-consent' ) );
		}
		return $file;
	}

	/**
	 * No unattended updates for this plugin unless a site opts in with ACC_ALLOW_AUTO_UPDATES.
	 *
	 * @param bool|null $update Whether to update.
	 * @param object    $item   Update item.
	 * @return bool|null
	 */
	public static function no_auto_update( $update, $item ) {
		if ( isset( $item->plugin ) && self::basename() === $item->plugin && ! ( defined( 'ACC_ALLOW_AUTO_UPDATES' ) && ACC_ALLOW_AUTO_UPDATES ) ) {
			return false;
		}
		return $update;
	}

	/**
	 * Dashboard → Updates → "Check again" also refreshes our manifest.
	 */
	public static function maybe_force_check() {
		if ( isset( $_GET['force-check'] ) && current_user_can( 'update_plugins' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only refresh, same as core.
			delete_site_transient( self::CACHE );
		}
	}
}
