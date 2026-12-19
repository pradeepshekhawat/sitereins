<?php
/**
 * Removes SiteReins's tables and options.
 *
 * @package SiteReins
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

foreach ( array( 'agents', 'log', 'requests', 'updates' ) as $sitereins_table ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . esc_sql( $wpdb->prefix . 'sitereins_' . $sitereins_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
}

delete_option( 'sitereins_settings' );
delete_option( 'sitereins_db_version' );
delete_option( 'sitereins_oauth_clients' );
wp_clear_scheduled_hook( 'sitereins_daily_cleanup' );
