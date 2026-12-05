<?php
/**
 * Removes Slotwise data. Define SLOTWISE_KEEP_DATA to keep it.
 *
 * @package Slotwise
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( defined( 'SLOTWISE_KEEP_DATA' ) && SLOTWISE_KEEP_DATA ) {
	return;
}

global $wpdb;
foreach ( array( 'services', 'categories', 'locations', 'staff', 'service_staff', 'schedules', 'time_off', 'sessions', 'customers', 'bookings', 'coupons', 'price_rules', 'messages', 'waitlist' ) as $slotwise_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sw_{$slotwise_table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

foreach ( array( 'slotwise_page_id', 'slotwise_account_page_id' ) as $slotwise_option ) {
	$slotwise_page = (int) get_option( $slotwise_option );
	if ( $slotwise_page ) {
		wp_delete_post( $slotwise_page, true );
	}
}
foreach ( array( 'slotwise_settings', 'slotwise_db_version', 'slotwise_page_id', 'slotwise_account_page_id', 'slotwise_emails', 'slotwise_feeds', 'slotwise_webhooks', 'slotwise_webhook_log', 'slotwise_google', 'slotwise_google_busy' ) as $slotwise_option ) {
	delete_option( $slotwise_option );
}
wp_clear_scheduled_hook( 'slotwise_release_holds' );
wp_clear_scheduled_hook( 'slotwise_reminders' );
$slotwise_role = get_role( 'administrator' );
if ( $slotwise_role ) {
	$slotwise_role->remove_cap( 'manage_slotwise' );
}
