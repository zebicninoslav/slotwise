<?php
/**
 * Demo content for the WordPress Playground live demo. Not loaded by the plugin.
 *
 * A small studio by the river: hairdressers, a massage therapist with her own
 * hours, a yoga class, guided river tours on weekends, kayaks by the day and
 * a cabin by the night.
 *
 * @package Slotwise
 */

require_once '/wordpress/wp-load.php';

add_filter( 'pre_wp_mail', '__return_false' );
add_filter( 'wp_fatal_error_handler_enabled', '__return_false' );

update_option( 'blogname', 'Studio Drina' );
update_option( 'blogdescription', 'Book online' );
update_option( 'timezone_string', 'Europe/Belgrade' );

SW_Install::activate();
wp_set_current_user( 1 );

SW_Schedule::save_week( 'business', 0, array( 1 => array( array( '09:00', '12:00' ), array( '13:00', '18:00' ) ), 2 => array( array( '09:00', '18:00' ) ), 3 => array( array( '09:00', '18:00' ) ), 4 => array( array( '09:00', '18:00' ) ), 5 => array( array( '09:00', '18:00' ) ), 6 => array( array( '09:00', '14:00' ) ) ) );
$hair = SW_Catalog::save_term( 'categories', array( 'name' => 'Hair', 'position' => 1 ) );
$well = SW_Catalog::save_term( 'categories', array( 'name' => 'Wellness', 'position' => 2 ) );
$out  = SW_Catalog::save_term( 'categories', array( 'name' => 'Outdoors', 'position' => 3 ) );
$loc  = SW_Catalog::save_term( 'locations', array( 'name' => 'Studio Loznica', 'address' => 'Jovana Cvijića 12' ) );
$ana  = SW_Catalog::save_staff( array( 'name' => 'Ana Marić', 'email' => 'ana@studio.test', 'color' => '#db2777', 'bio' => 'Cuts and colour' ) );
$mar  = SW_Catalog::save_staff( array( 'name' => 'Marko Ilić', 'email' => 'marko@studio.test', 'color' => '#0891b2', 'bio' => 'Barber' ) );
$jel  = SW_Catalog::save_staff( array( 'name' => 'Jelena Savić', 'email' => 'jelena@studio.test', 'color' => '#16a34a', 'bio' => 'Massage and yoga', 'ownHours' => true, 'schedule' => array( 2 => array( array( '10:00', '19:00' ) ), 4 => array( array( '10:00', '19:00' ) ), 6 => array( array( '09:00', '13:00' ) ) ) ) );
$cut  = SW_Catalog::save_service( array( 'type' => 'appointment', 'name' => 'Haircut', 'description' => 'Wash, cut and style.', 'extras' => array( array( 'id' => 'wash', 'name' => 'Hair wash', 'price' => 5 ), array( 'id' => 'mask', 'name' => 'Nourishing mask', 'price' => 8, 'description' => 'Ten minutes, for dry hair' ) ), 'categoryId' => $hair['id'], 'locationId' => $loc['id'], 'duration' => 45, 'bufferAfter' => 15, 'step' => 15, 'price' => 25, 'minNotice' => 2, 'color' => '#db2777', 'staff' => array( $ana['id'], $mar['id'] ) ) );
SW_Catalog::save_service( array( 'type' => 'appointment', 'name' => 'Beard trim', 'categoryId' => $hair['id'], 'locationId' => $loc['id'], 'duration' => 30, 'step' => 30, 'price' => 12, 'color' => '#0891b2', 'staff' => array( $mar['id'] ) ) );
SW_Catalog::save_service( array( 'type' => 'appointment', 'name' => 'Massage', 'description' => 'Relaxing full-body massage.', 'categoryId' => $well['id'], 'duration' => 60, 'bufferAfter' => 15, 'price' => 40, 'color' => '#16a34a', 'approval' => 'manual', 'staff' => array( $jel['id'] ) ) );
$yoga = SW_Catalog::save_service( array( 'type' => 'appointment', 'name' => 'Yoga class', 'categoryId' => $well['id'], 'duration' => 60, 'step' => 60, 'capacity' => 8, 'maxPerBooking' => 4, 'price' => 8, 'priceUnit' => 'person', 'color' => '#65a30d', 'staff' => array( $jel['id'] ) ) );
$tour = SW_Catalog::save_service( array( 'type' => 'event', 'name' => 'Drina river tour', 'description' => 'Three hours on the river with a guide.', 'categoryId' => $out['id'], 'duration' => 180, 'capacity' => 6, 'maxPerBooking' => 6, 'price' => 35, 'minNotice' => 24, 'color' => '#ea580c' ) );
$now = SW_DB::today();
$sessions = new WP_REST_Request( 'POST', '/slotwise/v1/admin/services/' . $tour['id'] . '/sessions' );
$sessions->set_url_params( array( 'id' => $tour['id'] ) );
$sessions->set_body_params( array( 'date' => $now, 'until' => SW_DB::add_days( $now, 60 ), 'weekdays' => array( 6, 7 ), 'times' => array( '09:00', '15:00' ), 'capacity' => 6 ) );
SW_Rest_Admin::add_sessions( $sessions );
SW_Catalog::save_service( array( 'type' => 'rental', 'name' => 'Kayak', 'description' => 'Single kayak with paddle and vest.', 'categoryId' => $out['id'], 'capacity' => 4, 'price' => 20, 'minNotice' => 0, 'color' => '#2563eb', 'rental' => array( 'unit' => 'day', 'minNights' => 1, 'maxNights' => 7 ) ) );
$cabin = SW_Catalog::save_service( array( 'type' => 'rental', 'deposit' => array( 'type' => 'percent', 'value' => 30 ), 'extras' => array( array( 'id' => 'breakfast', 'name' => 'Breakfast', 'price' => 8, 'unit' => 'night' ), array( 'id' => 'boat', 'name' => 'Boat for the stay', 'price' => 40 ) ), 'name' => 'Riverside cabin', 'description' => 'Wooden cabin for four, right by the water.', 'categoryId' => $out['id'], 'capacity' => 1, 'price' => 70, 'minNotice' => 0, 'color' => '#7c3aed', 'rental' => array( 'minNights' => 2, 'maxNights' => 14, 'checkIn' => '14:00', 'checkOut' => '10:00' ) ) );
SW_Pricing::save_rule( array( 'name' => 'Weekend nights', 'services' => array( $cabin['id'] ), 'weekdays' => array( 5, 6 ), 'adjust' => 'percent', 'amount' => 20, 'position' => 1 ) );
SW_Pricing::save_rule( array( 'name' => 'Week stay', 'services' => array( $cabin['id'] ), 'minNights' => 7, 'adjust' => 'percent', 'amount' => -15, 'position' => 2 ) );
SW_Pricing::save_rule( array( 'name' => 'Group of 4+', 'services' => array( $yoga['id'] ), 'minQty' => 4, 'adjust' => 'percent', 'amount' => -10, 'position' => 3 ) );
SW_Pricing::save_coupon( array( 'code' => 'WELCOME10', 'amount' => 10, 'note' => 'Newsletter' ) );
SW_Pricing::save_coupon( array( 'code' => 'HAIR5', 'kind' => 'fixed', 'amount' => 5, 'services' => array( $cut['id'] ), 'maxUses' => 50 ) );
SW_Settings::update( array( 'businessName' => 'Studio Drina', 'fields' => array( array( 'id' => 'source', 'label' => 'How did you hear about us?', 'type' => 'select', 'options' => array( 'Friend', 'Instagram', 'Google' ) ), array( 'id' => 'first', 'label' => 'First visit', 'type' => 'checkbox', 'services' => array( $cut['id'] ) ) ) ) );
$p = array( 'name' => 'Iva Jović', 'email' => 'iva@example.com', 'phone' => '+381 64 111 222' );
SW_Bookings::create( array( 'serviceId' => $cut['id'], 'staffId' => $ana['id'], 'date' => SW_DB::add_days( $now, 1 ), 'time' => '10:00' ) + $p, true );
SW_Bookings::create( array( 'serviceId' => $cut['id'], 'staffId' => $mar['id'], 'date' => SW_DB::add_days( $now, 1 ), 'time' => '11:00', 'name' => 'Nikola P.', 'email' => 'nikola@example.com' ), true );
SW_Bookings::create( array( 'serviceId' => $yoga['id'], 'date' => SW_DB::add_days( $now, 1 ), 'time' => '17:00', 'quantity' => 3, 'name' => 'Sara N.', 'email' => 'sara@example.com' ), true );
SW_Bookings::create( array( 'serviceId' => $cabin['id'], 'from' => SW_DB::add_days( $now, 4 ), 'to' => SW_DB::add_days( $now, 7 ), 'name' => 'Thomas Weber', 'email' => 'thomas@example.com' ), true );
SW_Schedule::add_time_off( array( 'staffId' => $ana['id'], 'from' => SW_DB::add_days( $now, 2 ), 'to' => SW_DB::add_days( $now, 3 ), 'note' => 'Holiday' ) );

// A sold-out morning tour with someone on its waiting list.
$full = SW_Availability::sessions( $tour, SW_DB::add_days( $now, 2 ), SW_DB::add_days( $now, 14 ) );
if ( $full ) {
	SW_Bookings::create( array( 'serviceId' => $tour['id'], 'sessionId' => $full[0]['id'], 'quantity' => 6, 'name' => 'Petrović family', 'email' => 'petrovic@example.com' ), true );
	SW_Waitlist::join( array( 'serviceId' => $tour['id'], 'sessionId' => $full[0]['id'], 'quantity' => 2, 'name' => 'Zoran K.', 'email' => 'zoran@example.com' ) );
}
SW_Frontend::create_account_page();

// The WooCommerce demo takes payments online with a test method.
if ( defined( 'SLOTWISE_DEMO_WOO' ) && SLOTWISE_DEMO_WOO && function_exists( 'WC' ) ) {
	update_option( 'woocommerce_currency', 'EUR' );
	update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes', 'title' => 'Demo payment', 'description' => 'Test payment: the order is marked as paid straight away.', 'enable_for_virtual' => 'yes' ) );
	update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );
	update_option( 'woocommerce_coming_soon', 'no' );
	SW_Settings::update( array( 'payment' => 'woocommerce' ) );
}

update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', (int) get_option( SW_Frontend::PAGE_OPTION ) );
