<?php
/**
 * Uninstall handler.
 *
 * Removes all plugin data from the database when the plugin is deleted.
 *
 * @package ZarazBridge
 */

// Exit if not called by WordPress uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Remove plugin settings.
delete_option( 'zaraz_wc_bridge_settings' );

// Remove transients.
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_zaraz_evt_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_zaraz_evt_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_zaraz_wc_bridge_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_zaraz_wc_bridge_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// Note: Order meta (_zaraz_tracked) is intentionally NOT removed
// to prevent duplicate tracking if the plugin is reinstalled.
