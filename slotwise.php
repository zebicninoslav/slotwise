<?php
/**
 * Plugin Name:       Slotwise
 * Plugin URI:        https://github.com/zebicninoslav/slotwise
 * Description:       One booking system for appointments with staff, events with seats and rentals by the night or day. Schedules, breaks, time off, buffers, custom booking forms and a full admin calendar.
 * Version:           0.4.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Ninoslav Zebic
 * Author URI:        https://github.com/zebicninoslav
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       slotwise
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

define( 'SLOTWISE_VERSION', '0.4.0' );
define( 'SLOTWISE_DB_VERSION', '4' );
define( 'SLOTWISE_FILE', __FILE__ );
define( 'SLOTWISE_DIR', plugin_dir_path( __FILE__ ) );
define( 'SLOTWISE_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'db', 'install', 'settings', 'catalog', 'schedule', 'availability', 'pricing', 'bookings', 'payments', 'templates', 'notify', 'account', 'waitlist', 'reminders', 'feeds', 'webhooks', 'google', 'rest', 'rest-admin', 'frontend', 'admin' ) as $slotwise_part ) {
	require_once SLOTWISE_DIR . 'includes/class-sw-' . $slotwise_part . '.php';
}

register_activation_hook( __FILE__, array( 'SW_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SW_Install', 'deactivate' ) );
add_filter( 'cron_schedules', array( 'SW_Install', 'schedules' ) );
add_action( 'slotwise_release_holds', array( 'SW_Payments', 'release_expired' ) );
add_action( 'slotwise_reminders', array( 'SW_Reminders', 'run' ) );
add_action( 'plugins_loaded', array( 'SW_Install', 'maybe_upgrade' ) );
add_action( 'init', array( 'SW_Frontend', 'init' ) );
add_action( 'rest_api_init', array( 'SW_Rest', 'register' ) );
add_action( 'rest_api_init', array( 'SW_Rest_Admin', 'register' ) );

SW_Notify::init();
SW_Payments::init();
SW_Waitlist::init();
SW_Webhooks::init();
SW_Google::init();
add_action( 'template_redirect', array( 'SW_Feeds', 'serve' ) );

if ( is_admin() ) {
	SW_Admin::init();
}
