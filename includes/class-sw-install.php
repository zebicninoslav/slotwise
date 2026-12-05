<?php
/**
 * Tables, capability, default business hours and the booking page.
 *
 * Dates and times are stored in the site's time zone ("2027-05-01 09:30:00"),
 * which is how people think about opening hours and appointments.
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Install.
 */
class SW_Install {

	const CAP = 'manage_slotwise';

	/**
	 * Activation.
	 */
	public static function activate() {
		self::create_tables();
		$role = get_role( 'administrator' );
		if ( $role ) {
			$role->add_cap( self::CAP );
		}
		if ( ! SW_Schedule::week( 'business', 0 ) ) {
			// Monday to Friday 9–17 with a lunch break, Saturday 9–13.
			$week = array();
			foreach ( array( 1, 2, 3, 4, 5 ) as $d ) {
				$week[ $d ] = array( array( '09:00', '12:00' ), array( '13:00', '17:00' ) );
			}
			$week[6] = array( array( '09:00', '13:00' ) );
			SW_Schedule::save_week( 'business', 0, $week );
		}
		SW_Frontend::create_page();
		SW_Frontend::create_account_page();
		self::schedule();
	}

	/**
	 * Background jobs: releasing unpaid places, reminders and waiting lists.
	 */
	public static function schedule() {
		foreach ( array( 'slotwise_release_holds', 'slotwise_reminders' ) as $hook ) {
			if ( ! wp_next_scheduled( $hook ) ) {
				wp_schedule_event( time() + 300, 'slotwise_five_minutes', $hook );
			}
		}
	}

	/**
	 * Deactivation: stop the clean-up job.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'slotwise_release_holds' );
		wp_clear_scheduled_hook( 'slotwise_reminders' );
	}

	/**
	 * Five-minute schedule for the background jobs.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function schedules( $schedules ) {
		$schedules['slotwise_five_minutes'] = array(
			'interval' => 300,
			'display'  => __( 'Every five minutes', 'slotwise' ),
		);
		return $schedules;
	}

	/**
	 * Table changes after an update.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'slotwise_db_version' ) !== SLOTWISE_DB_VERSION ) {
			self::create_tables();
			SW_Frontend::create_account_page();
			if ( function_exists( 'wp_next_scheduled' ) ) {
				self::schedule();
			}
		}
	}

	/**
	 * Creates or updates all tables.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$t = array( 'SW_DB', 't' );

		$sql = array(
			'CREATE TABLE ' . $t( 'services' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				type varchar(20) NOT NULL DEFAULT 'appointment',
				name varchar(190) NOT NULL,
				description text NULL,
				category_id bigint(20) unsigned NOT NULL DEFAULT 0,
				location_id bigint(20) unsigned NOT NULL DEFAULT 0,
				color varchar(7) NOT NULL DEFAULT '#4f46e5',
				image_id bigint(20) unsigned NOT NULL DEFAULT 0,
				price decimal(12,2) NOT NULL DEFAULT 0,
				price_unit varchar(20) NOT NULL DEFAULT 'booking',
				duration smallint(5) unsigned NOT NULL DEFAULT 60,
				buffer_before smallint(5) unsigned NOT NULL DEFAULT 0,
				buffer_after smallint(5) unsigned NOT NULL DEFAULT 0,
				step smallint(5) unsigned NOT NULL DEFAULT 0,
				capacity smallint(5) unsigned NOT NULL DEFAULT 1,
				max_per_booking smallint(5) unsigned NOT NULL DEFAULT 1,
				min_notice smallint(5) unsigned NOT NULL DEFAULT 2,
				max_advance smallint(5) unsigned NOT NULL DEFAULT 90,
				approval varchar(10) NOT NULL DEFAULT '',
				status varchar(10) NOT NULL DEFAULT 'active',
				position int(11) NOT NULL DEFAULT 0,
				settings longtext NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY type (type)
			) $c;",
			'CREATE TABLE ' . $t( 'categories' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(190) NOT NULL,
				position int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY  (id)
			) $c;",
			'CREATE TABLE ' . $t( 'locations' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(190) NOT NULL,
				address varchar(255) NOT NULL DEFAULT '',
				position int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY  (id)
			) $c;",
			'CREATE TABLE ' . $t( 'staff' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				name varchar(190) NOT NULL,
				email varchar(190) NOT NULL DEFAULT '',
				phone varchar(40) NOT NULL DEFAULT '',
				color varchar(7) NOT NULL DEFAULT '#0ea5e9',
				image_id bigint(20) unsigned NOT NULL DEFAULT 0,
				bio text NULL,
				status varchar(10) NOT NULL DEFAULT 'active',
				position int(11) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id)
			) $c;",
			'CREATE TABLE ' . $t( 'service_staff' ) . " (
				service_id bigint(20) unsigned NOT NULL,
				staff_id bigint(20) unsigned NOT NULL,
				PRIMARY KEY  (service_id,staff_id),
				KEY staff_id (staff_id)
			) $c;",
			'CREATE TABLE ' . $t( 'schedules' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				owner_type varchar(10) NOT NULL,
				owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
				weekday tinyint(1) unsigned NOT NULL,
				start_time char(5) NOT NULL,
				end_time char(5) NOT NULL,
				PRIMARY KEY  (id),
				KEY owner (owner_type,owner_id)
			) $c;",
			'CREATE TABLE ' . $t( 'time_off' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
				service_id bigint(20) unsigned NOT NULL DEFAULT 0,
				date_from date NOT NULL,
				date_to date NOT NULL,
				start_time char(5) NULL,
				end_time char(5) NULL,
				note varchar(190) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY dates (date_from,date_to)
			) $c;",
			'CREATE TABLE ' . $t( 'sessions' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				service_id bigint(20) unsigned NOT NULL,
				staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
				location_id bigint(20) unsigned NOT NULL DEFAULT 0,
				start_at datetime NOT NULL,
				end_at datetime NOT NULL,
				capacity smallint(5) unsigned NOT NULL DEFAULT 10,
				status varchar(10) NOT NULL DEFAULT 'active',
				note varchar(190) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY service_start (service_id,start_at)
			) $c;",
			'CREATE TABLE ' . $t( 'customers' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				name varchar(190) NOT NULL,
				email varchar(190) NOT NULL DEFAULT '',
				phone varchar(40) NOT NULL DEFAULT '',
				note text NULL,
				access_token varchar(40) NOT NULL DEFAULT '',
				access_expires datetime NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY email (email)
			) $c;",
			'CREATE TABLE ' . $t( 'bookings' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				ref varchar(12) NOT NULL,
				token varchar(40) NOT NULL,
				service_id bigint(20) unsigned NOT NULL,
				type varchar(20) NOT NULL,
				staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
				location_id bigint(20) unsigned NOT NULL DEFAULT 0,
				session_id bigint(20) unsigned NOT NULL DEFAULT 0,
				customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
				start_at datetime NOT NULL,
				end_at datetime NOT NULL,
				buffer_before smallint(5) unsigned NOT NULL DEFAULT 0,
				buffer_after smallint(5) unsigned NOT NULL DEFAULT 0,
				quantity smallint(5) unsigned NOT NULL DEFAULT 1,
				status varchar(12) NOT NULL DEFAULT 'pending',
				price decimal(12,2) NOT NULL DEFAULT 0,
				currency char(3) NOT NULL DEFAULT 'EUR',
				fields longtext NULL,
				note text NULL,
				internal_note text NULL,
				source varchar(10) NOT NULL DEFAULT 'online',
				hold_until datetime NULL,
				lines longtext NULL,
				extras longtext NULL,
				discount decimal(12,2) NOT NULL DEFAULT 0,
				coupon_id bigint(20) unsigned NOT NULL DEFAULT 0,
				deposit decimal(12,2) NOT NULL DEFAULT 0,
				paid decimal(12,2) NOT NULL DEFAULT 0,
				payment_status varchar(12) NOT NULL DEFAULT 'none',
				payment_method varchar(20) NOT NULL DEFAULT '',
				order_id bigint(20) unsigned NOT NULL DEFAULT 0,
				reschedules smallint(5) unsigned NOT NULL DEFAULT 0,
				cancel_reason varchar(255) NOT NULL DEFAULT '',
				gcal_event varchar(255) NOT NULL DEFAULT '',
				gcal_key varchar(255) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY ref (ref),
				KEY staff_start (staff_id,start_at),
				KEY service_start (service_id,start_at),
				KEY session_id (session_id),
				KEY customer_id (customer_id),
				KEY status (status),
				KEY hold_until (hold_until)
			) $c;",
			'CREATE TABLE ' . $t( 'coupons' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				code varchar(40) NOT NULL,
				kind varchar(10) NOT NULL DEFAULT 'percent',
				amount decimal(12,2) NOT NULL DEFAULT 0,
				valid_from date NULL,
				valid_to date NULL,
				max_uses int(11) NOT NULL DEFAULT 0,
				min_total decimal(12,2) NOT NULL DEFAULT 0,
				service_ids varchar(255) NOT NULL DEFAULT '',
				active tinyint(1) NOT NULL DEFAULT 1,
				note varchar(190) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY code (code)
			) $c;",
			'CREATE TABLE ' . $t( 'price_rules' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(190) NOT NULL,
				service_ids varchar(255) NOT NULL DEFAULT '',
				date_from date NULL,
				date_to date NULL,
				weekdays varchar(20) NOT NULL DEFAULT '',
				min_qty smallint(5) unsigned NOT NULL DEFAULT 0,
				min_nights smallint(5) unsigned NOT NULL DEFAULT 0,
				adjust varchar(10) NOT NULL DEFAULT 'percent',
				amount decimal(12,2) NOT NULL DEFAULT 0,
				active tinyint(1) NOT NULL DEFAULT 1,
				position int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY  (id)
			) $c;",
			'CREATE TABLE ' . $t( 'messages' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				booking_id bigint(20) unsigned NOT NULL DEFAULT 0,
				kind varchar(40) NOT NULL,
				recipient varchar(190) NOT NULL DEFAULT '',
				subject varchar(255) NOT NULL DEFAULT '',
				status varchar(10) NOT NULL DEFAULT 'sent',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY booking_kind (booking_id,kind)
			) $c;",
			'CREATE TABLE ' . $t( 'waitlist' ) . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				token varchar(40) NOT NULL,
				service_id bigint(20) unsigned NOT NULL,
				session_id bigint(20) unsigned NOT NULL DEFAULT 0,
				staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
				date date NOT NULL,
				end_date date NULL,
				quantity smallint(5) unsigned NOT NULL DEFAULT 1,
				customer_id bigint(20) unsigned NOT NULL,
				status varchar(10) NOT NULL DEFAULT 'waiting',
				notified_at datetime NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY service_date (service_id,date),
				KEY status (status),
				KEY customer_id (customer_id)
			) $c;",
		);
		foreach ( $sql as $q ) {
			dbDelta( $q );
		}
		update_option( 'slotwise_db_version', SLOTWISE_DB_VERSION );
	}
}
