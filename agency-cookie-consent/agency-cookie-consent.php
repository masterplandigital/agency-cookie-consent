<?php
/**
 * Plugin Name:       Agency Cookie Consent
 * Description:       Lightweight, self-hosted cookie consent banner for UK GDPR / PECR. Blocks Google Analytics 4, Google Tag Manager and Meta Pixel until the visitor opts in, with Google Consent Mode v2.
 * Version:           1.7.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Masterplan Digital
 * Author URI:        https://www.masterplandigital.co.uk/
 * Plugin URI:        https://github.com/masterplandigital/agency-cookie-consent
 * Update URI:        https://github.com/masterplandigital/agency-cookie-consent
 * License:           GPL-2.0-or-later
 * Text Domain:       agency-cookie-consent
 *
 * @package AgencyCookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ACC_VERSION', '1.7.0' );
define( 'ACC_FILE', __FILE__ );
define( 'ACC_DIR', plugin_dir_path( __FILE__ ) );
define( 'ACC_URL', plugin_dir_url( __FILE__ ) );
define( 'ACC_OPTION', 'acc_settings' );

require_once ACC_DIR . 'includes/class-acc-settings.php';
require_once ACC_DIR . 'includes/class-acc-blocker.php';
require_once ACC_DIR . 'includes/class-acc-frontend.php';
require_once ACC_DIR . 'includes/class-acc-log.php';
require_once ACC_DIR . 'includes/class-acc-scanner.php';
require_once ACC_DIR . 'includes/class-acc-cookies.php';
require_once ACC_DIR . 'includes/class-acc-conflicts.php';
require_once ACC_DIR . 'includes/class-acc-updater.php';

ACC_Settings::init();
ACC_Frontend::init();
ACC_Log::init();
ACC_Scanner::init();
ACC_Cookies::init();
ACC_Conflicts::init();
ACC_Updater::init();

register_activation_hook( __FILE__, array( 'ACC_Log', 'maybe_install' ) );
register_deactivation_hook( __FILE__, array( 'ACC_Log', 'deactivate' ) );

/**
 * Settings link on the Plugins screen.
 */
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		$url = admin_url( 'options-general.php?page=agency-cookie-consent' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'agency-cookie-consent' ) . '</a>' );
		return $links;
	}
);
