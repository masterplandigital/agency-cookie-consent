<?php
/**
 * Remove all plugin data on uninstall: settings, wording history and the consent log table.
 *
 * @package AgencyCookieConsent
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;
// nosemgrep -- reviewed: prepared statement, table name passed as an %i placeholder.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'acc_consent_log' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own table.

delete_option( 'acc_settings' );
delete_option( 'acc_banner_texts' );
delete_option( 'acc_log_db' );
delete_option( 'acc_scan_results' );
delete_site_transient( 'acc_update_manifest' );
wp_clear_scheduled_hook( 'acc_log_prune' );
