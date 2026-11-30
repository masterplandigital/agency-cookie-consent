<?php
/**
 * Remove plugin data on uninstall.
 *
 * @package AgencyCookieConsent
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'acc_settings' );
