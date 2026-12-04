<?php
/**
 * Services, categories, locations and staff.
 *
 * Three service types share one table:
 * - appointment: a time with a staff member (duration, buffers, slot step,
 *   group capacity per slot).
 * - event: fixed sessions with seats (classes, tours, workshops).
 * - rental: whole nights or days of a resource with a number of units
 *   (rooms, boats, bikes).
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Catalog.
 */
class SW_Catalog {

	const TYPES = array( 'appointment', 'event', 'rental' );

	/**
	 * Price units allowed per type (first is the default).
	 */
	const PRICE_UNITS = array(
		'appointment' => array( 'booking', 'person' ),
		'event'       => array( 'person', 'booking' ),
		'rental'      => array( 'night', 'stay' ),
	);

	// ------------------------------------------------------------------
	// Services
	// ------------------------------------------------------------------

	/**
	 * Services, optionally only active ones.
	 *
	 * @param bool $active_only Only bookable services.
	 * @return array
	 */
	public static function services( $active_only = false ) {
		$rows = SW_DB::rows( 'SELECT * FROM {services}' . ( $active_only ? " WHERE status = 'active'" : '' ) . ' ORDER BY position ASC, name ASC' );
		$map  = self::service_staff_map();
		return array_map( fn( $r ) => self::format_service( $r, $map[ $r['id'] ] ?? array() ), $rows );
	}

	/**
	 * One service, formatted.
	 *
	 * @param int  $id          ID.
	 * @param bool $active_only Return null for hidden services.
	 * @return array|null
	 */
	public static function service( $id, $active_only = false ) {
		$row = SW_DB::find( 'services', (int) $id );
		if ( ! $row || ( $active_only && 'active' !== $row['status'] ) ) {
			return null;
		}
		return self::format_service( $row, self::staff_ids_for( (int) $id ) );
	}

	/**
	 * Staff IDs per service.
	 *
	 * @return array
	 */
	private static function service_staff_map() {
		$map = array();
		foreach ( SW_DB::rows( 'SELECT service_id, staff_id FROM {service_staff}' ) as $r ) {
			$map[ $r['service_id'] ][] = (int) $r['staff_id'];
		}
		return $map;
	}

	/**
	 * Staff IDs for a service.
	 *
	 * @param int $service_id Service.
	 * @return int[]
	 */
	public static function staff_ids_for( $service_id ) {
		return array_map( 'intval', array_column( SW_DB::rows( 'SELECT staff_id FROM {service_staff} WHERE service_id = %d', array( $service_id ) ), 'staff_id' ) );
	}

	/**
	 * Service for the API.
	 *
	 * @param array $r     Row.
	 * @param array $staff Staff IDs.
	 * @return array
	 */
	public static function format_service( array $r, array $staff ) {
		$settings = SW_DB::json( $r['settings'] );
		$out      = array(
			'id'            => (int) $r['id'],
			'type'          => $r['type'],
			'name'          => $r['name'],
			'description'   => (string) $r['description'],
			'categoryId'    => (int) $r['category_id'],
			'locationId'    => (int) $r['location_id'],
			'color'         => $r['color'],
			'imageId'       => (int) $r['image_id'],
			'image'         => $r['image_id'] ? (string) wp_get_attachment_image_url( (int) $r['image_id'], 'large' ) : '',
			'price'         => (float) $r['price'],
			'priceUnit'     => $r['price_unit'],
			'duration'      => (int) $r['duration'],
			'bufferBefore'  => (int) $r['buffer_before'],
			'bufferAfter'   => (int) $r['buffer_after'],
			'step'          => (int) $r['step'],
			'capacity'      => (int) $r['capacity'],
			'maxPerBooking' => (int) $r['max_per_booking'],
			'minNotice'     => (int) $r['min_notice'],
			'maxAdvance'    => (int) $r['max_advance'],
			'approval'      => $r['approval'],
			'status'        => $r['status'],
			'position'      => (int) $r['position'],
			'staff'         => array_values( array_unique( array_map( 'intval', $staff ) ) ),
		);
		if ( 'rental' === $r['type'] ) {
			$out['rental'] = self::rental_settings( $settings );
		}
		$out['extras']  = SW_Pricing::clean_extras( (array) ( $settings['extras'] ?? array() ), $r['type'] );
		$out['deposit'] = SW_Pricing::clean_deposit( (array) ( $settings['deposit'] ?? array() ) );
		$out['payment'] = in_array( $settings['payment'] ?? '', array( 'none', 'online' ), true ) ? $settings['payment'] : '';
		return $out;
	}

	/**
	 * Rental options with defaults.
	 *
	 * @param array $s Stored.
	 * @return array
	 */
	public static function rental_settings( array $s ) {
		$days = array_values( array_filter( array_map( 'intval', (array) ( $s['checkInDays'] ?? array() ) ), fn( $d ) => $d >= 1 && $d <= 7 ) );
		$min  = max( 1, min( 365, (int) ( $s['minNights'] ?? 1 ) ) );
		return array(
			'unit'        => 'day' === ( $s['unit'] ?? '' ) ? 'day' : 'night',
			'minNights'   => $min,
			'maxNights'   => max( $min, min( 365, (int) ( $s['maxNights'] ?? 30 ) ) ),
			'checkIn'     => SW_DB::time( $s['checkIn'] ?? '' ) ?? '14:00',
			'checkOut'    => SW_DB::time( $s['checkOut'] ?? '' ) ?? '10:00',
			'checkInDays' => $days ? $days : array( 1, 2, 3, 4, 5, 6, 7 ),
		);
	}

	/**
	 * Creates or updates a service.
	 *
	 * @param array $in Fields (camelCase, as the API sends them).
	 * @param int   $id 0 to create.
	 * @return array|WP_Error
	 */
	public static function save_service( array $in, $id = 0 ) {
		$current = $id ? self::service( $id ) : null;
		if ( $id && ! $current ) {
			return self::not_found();
		}
		$v    = array_merge( $current ? $current : array(), $in );
		$type = $current ? $current['type'] : ( $in['type'] ?? '' );
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return new WP_Error( 'sw_type', __( 'Choose what kind of service this is.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$name = sanitize_text_field( (string) ( $v['name'] ?? '' ) );
		if ( '' === $name ) {
			return new WP_Error( 'sw_name', __( 'Please give the service a name.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$units = self::PRICE_UNITS[ $type ];
		$color = sanitize_hex_color( (string) ( $v['color'] ?? '' ) );
		$step  = (int) ( $v['step'] ?? 0 );
		$cap   = max( 1, min( 500, (int) ( $v['capacity'] ?? 1 ) ) );

		$row = array(
			'type'            => $type,
			'name'            => $name,
			'description'     => wp_kses_post( (string) ( $v['description'] ?? '' ) ),
			'category_id'     => self::exists( 'categories', (int) ( $v['categoryId'] ?? 0 ) ),
			'location_id'     => self::exists( 'locations', (int) ( $v['locationId'] ?? 0 ) ),
			'color'           => $color ? $color : '#4f46e5',
			'image_id'        => max( 0, (int) ( $v['imageId'] ?? 0 ) ),
			'price'           => round( max( 0, (float) ( $v['price'] ?? 0 ) ), 2 ),
			'price_unit'      => in_array( $v['priceUnit'] ?? '', $units, true ) ? $v['priceUnit'] : $units[0],
			'duration'        => max( 5, min( 1440, (int) ( $v['duration'] ?? 60 ) ) ),
			'buffer_before'   => max( 0, min( 480, (int) ( $v['bufferBefore'] ?? 0 ) ) ),
			'buffer_after'    => max( 0, min( 480, (int) ( $v['bufferAfter'] ?? 0 ) ) ),
			'step'            => $step >= 5 && $step <= 240 ? $step : 0,
			'capacity'        => $cap,
			'max_per_booking' => max( 1, min( $cap, (int) ( $v['maxPerBooking'] ?? 1 ) ) ),
			'min_notice'      => max( 0, min( 8760, (int) ( $v['minNotice'] ?? 2 ) ) ),
			'max_advance'     => max( 1, min( 730, (int) ( $v['maxAdvance'] ?? 90 ) ) ),
			'approval'        => in_array( $v['approval'] ?? '', array( 'auto', 'manual' ), true ) ? $v['approval'] : '',
			'status'          => 'hidden' === ( $v['status'] ?? '' ) ? 'hidden' : 'active',
			'position'        => (int) ( $v['position'] ?? 0 ),
			'settings'        => wp_json_encode(
				array_merge(
					'rental' === $type ? self::rental_settings( (array) ( $v['rental'] ?? array() ) ) : array(),
					array(
						'extras'  => SW_Pricing::clean_extras( (array) ( $v['extras'] ?? array() ), $type ),
						'deposit' => SW_Pricing::clean_deposit( (array) ( $v['deposit'] ?? array() ) ),
						'payment' => in_array( $v['payment'] ?? '', array( 'none', 'online' ), true ) ? $v['payment'] : '',
					)
				)
			),
		);

		if ( $id ) {
			SW_DB::update( 'services', $id, $row );
		} else {
			$row['created_at'] = SW_DB::now();
			$id                = SW_DB::insert( 'services', $row );
		}
		if ( isset( $in['staff'] ) || ! $current ) {
			self::set_service_staff( $id, (array) ( $in['staff'] ?? array() ) );
		}
		return self::service( $id );
	}

	/**
	 * Which staff perform a service.
	 *
	 * @param int   $service_id Service.
	 * @param array $staff      Staff IDs.
	 */
	public static function set_service_staff( $service_id, array $staff ) {
		SW_DB::delete( 'service_staff', array( 'service_id' => $service_id ) );
		foreach ( array_unique( array_map( 'intval', $staff ) ) as $sid ) {
			if ( $sid && SW_DB::find( 'staff', $sid ) ) {
				SW_DB::insert( 'service_staff', array( 'service_id' => $service_id, 'staff_id' => $sid ) );
			}
		}
	}

	/**
	 * Deletes a service. Services with bookings are hidden instead, so past
	 * bookings keep their history.
	 *
	 * @param int $id Service.
	 * @return array|WP_Error { deleted: bool, hidden: bool }
	 */
	public static function delete_service( $id ) {
		if ( ! SW_DB::find( 'services', $id ) ) {
			return self::not_found();
		}
		if ( (int) SW_DB::value( 'SELECT COUNT(*) FROM {bookings} WHERE service_id = %d', array( $id ) ) ) {
			SW_DB::update( 'services', $id, array( 'status' => 'hidden' ) );
			return array( 'deleted' => false, 'hidden' => true );
		}
		SW_DB::delete( 'services', array( 'id' => $id ) );
		SW_DB::delete( 'service_staff', array( 'service_id' => $id ) );
		SW_DB::delete( 'sessions', array( 'service_id' => $id ) );
		SW_DB::delete( 'time_off', array( 'service_id' => $id ) );
		return array( 'deleted' => true, 'hidden' => false );
	}

	// ------------------------------------------------------------------
	// Categories and locations
	// ------------------------------------------------------------------

	/**
	 * Simple list (categories or locations).
	 *
	 * @param string $table categories | locations.
	 * @return array
	 */
	public static function terms( $table ) {
		return array_map(
			fn( $r ) => array_filter(
				array(
					'id'       => (int) $r['id'],
					'name'     => $r['name'],
					'address'  => $r['address'] ?? null,
					'position' => (int) $r['position'],
				),
				fn( $v ) => null !== $v
			),
			SW_DB::rows( 'SELECT * FROM {' . ( 'locations' === $table ? 'locations' : 'categories' ) . '} ORDER BY position ASC, name ASC' )
		);
	}

	/**
	 * Saves a category or location.
	 *
	 * @param string $table categories | locations.
	 * @param array  $in    name, address, position.
	 * @param int    $id    0 to create.
	 * @return array|WP_Error
	 */
	public static function save_term( $table, array $in, $id = 0 ) {
		$name = sanitize_text_field( (string) ( $in['name'] ?? '' ) );
		if ( '' === $name ) {
			return new WP_Error( 'sw_name', __( 'Please enter a name.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$row = array(
			'name'     => $name,
			'position' => (int) ( $in['position'] ?? 0 ),
		);
		if ( 'locations' === $table ) {
			$row['address'] = sanitize_text_field( (string) ( $in['address'] ?? '' ) );
		}
		if ( $id ) {
			if ( ! SW_DB::find( $table, $id ) ) {
				return self::not_found();
			}
			SW_DB::update( $table, $id, $row );
		} else {
			$id = SW_DB::insert( $table, $row );
		}
		$all = self::terms( $table );
		return current( array_filter( $all, fn( $t ) => $t['id'] === (int) $id ) );
	}

	/**
	 * Deletes a category or location; services using it fall back to none.
	 *
	 * @param string $table categories | locations.
	 * @param int    $id    ID.
	 * @return bool
	 */
	public static function delete_term( $table, $id ) {
		global $wpdb;
		$column = 'locations' === $table ? 'location_id' : 'category_id';
		$wpdb->update( SW_DB::t( 'services' ), array( $column => 0 ), array( $column => (int) $id ) );
		return (bool) SW_DB::delete( $table, array( 'id' => (int) $id ) );
	}

	/**
	 * ID if the row exists, else 0.
	 *
	 * @param string $table Table.
	 * @param int    $id    ID.
	 * @return int
	 */
	private static function exists( $table, $id ) {
		return $id && SW_DB::find( $table, $id ) ? $id : 0;
	}

	// ------------------------------------------------------------------
	// Staff
	// ------------------------------------------------------------------

	/**
	 * Staff members.
	 *
	 * @param bool $active_only Only active staff.
	 * @return array
	 */
	public static function staff( $active_only = false ) {
		$rows = SW_DB::rows( 'SELECT * FROM {staff}' . ( $active_only ? " WHERE status = 'active'" : '' ) . ' ORDER BY position ASC, name ASC' );
		$svc  = array();
		foreach ( SW_DB::rows( 'SELECT service_id, staff_id FROM {service_staff}' ) as $r ) {
			$svc[ $r['staff_id'] ][] = (int) $r['service_id'];
		}
		return array_map( fn( $r ) => self::format_staff( $r, $svc[ $r['id'] ] ?? array() ), $rows );
	}

	/**
	 * One staff member with schedule and time off.
	 *
	 * @param int $id ID.
	 * @return array|null
	 */
	public static function staff_member( $id ) {
		$row = SW_DB::find( 'staff', (int) $id );
		if ( ! $row ) {
			return null;
		}
		$services = array_map( 'intval', array_column( SW_DB::rows( 'SELECT service_id FROM {service_staff} WHERE staff_id = %d', array( $id ) ), 'service_id' ) );
		$out      = self::format_staff( $row, $services );
		$week     = SW_Schedule::week( 'staff', (int) $id );
		$out['ownHours'] = (bool) $week;
		$out['schedule'] = $week ? $week : SW_Schedule::week( 'business', 0 );
		$out['timeOff']  = SW_Schedule::time_off_list( (int) $id, 0, SW_DB::add_days( SW_DB::today(), -30 ) );
		return $out;
	}

	/**
	 * Staff for the API. Guests only see name, color, photo and bio.
	 *
	 * @param array $r        Row.
	 * @param array $services Service IDs.
	 * @param bool  $public   Public view.
	 * @return array
	 */
	public static function format_staff( array $r, array $services = array(), $public = false ) {
		$out = array(
			'id'       => (int) $r['id'],
			'name'     => $r['name'],
			'color'    => $r['color'],
			'image'    => $r['image_id'] ? (string) wp_get_attachment_image_url( (int) $r['image_id'], 'thumbnail' ) : '',
			'bio'      => (string) $r['bio'],
			'services' => $services,
		);
		if ( ! $public ) {
			$out += array(
				'userId'   => (int) $r['user_id'],
				'email'    => $r['email'],
				'phone'    => $r['phone'],
				'imageId'  => (int) $r['image_id'],
				'status'   => $r['status'],
				'position' => (int) $r['position'],
			);
		}
		return $out;
	}

	/**
	 * Creates or updates a staff member, with services and weekly hours.
	 *
	 * @param array $in Fields.
	 * @param int   $id 0 to create.
	 * @return array|WP_Error
	 */
	public static function save_staff( array $in, $id = 0 ) {
		$current = $id ? SW_DB::find( 'staff', $id ) : null;
		if ( $id && ! $current ) {
			return self::not_found();
		}
		$v = array_merge(
			$current ? array(
				'name'     => $current['name'],
				'email'    => $current['email'],
				'phone'    => $current['phone'],
				'color'    => $current['color'],
				'imageId'  => $current['image_id'],
				'bio'      => $current['bio'],
				'status'   => $current['status'],
				'position' => $current['position'],
				'userId'   => $current['user_id'],
			) : array(),
			$in
		);
		$name = sanitize_text_field( (string) ( $v['name'] ?? '' ) );
		if ( '' === $name ) {
			return new WP_Error( 'sw_name', __( 'Please enter a name.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$email = sanitize_email( (string) ( $v['email'] ?? '' ) );
		if ( '' !== $email && ! is_email( $email ) ) {
			return new WP_Error( 'sw_email', __( 'Please enter a valid email address.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$color = sanitize_hex_color( (string) ( $v['color'] ?? '' ) );
		$row   = array(
			'name'     => $name,
			'email'    => $email,
			'phone'    => preg_replace( '/[^0-9+()\-\s]/', '', (string) ( $v['phone'] ?? '' ) ),
			'color'    => $color ? $color : '#0ea5e9',
			'image_id' => max( 0, (int) ( $v['imageId'] ?? 0 ) ),
			'bio'      => sanitize_textarea_field( (string) ( $v['bio'] ?? '' ) ),
			'status'   => 'inactive' === ( $v['status'] ?? '' ) ? 'inactive' : 'active',
			'position' => (int) ( $v['position'] ?? 0 ),
			'user_id'  => max( 0, (int) ( $v['userId'] ?? 0 ) ),
		);
		if ( $id ) {
			SW_DB::update( 'staff', $id, $row );
		} else {
			$row['created_at'] = SW_DB::now();
			$id                = SW_DB::insert( 'staff', $row );
		}
		if ( isset( $in['services'] ) ) {
			SW_DB::delete( 'service_staff', array( 'staff_id' => $id ) );
			foreach ( array_unique( array_map( 'intval', (array) $in['services'] ) ) as $sid ) {
				if ( $sid && SW_DB::find( 'services', $sid ) ) {
					SW_DB::insert( 'service_staff', array( 'service_id' => $sid, 'staff_id' => $id ) );
				}
			}
		}
		if ( array_key_exists( 'ownHours', $in ) ) {
			if ( empty( $in['ownHours'] ) ) {
				SW_Schedule::save_week( 'staff', $id, array() );
			} elseif ( isset( $in['schedule'] ) ) {
				$saved = SW_Schedule::save_week( 'staff', $id, (array) $in['schedule'] );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
			}
		}
		return self::staff_member( $id );
	}

	/**
	 * Deletes a staff member. Anyone with bookings is set inactive instead.
	 *
	 * @param int $id Staff.
	 * @return array|WP_Error
	 */
	public static function delete_staff( $id ) {
		if ( ! SW_DB::find( 'staff', $id ) ) {
			return self::not_found();
		}
		if ( (int) SW_DB::value( 'SELECT COUNT(*) FROM {bookings} WHERE staff_id = %d', array( $id ) ) ) {
			SW_DB::update( 'staff', $id, array( 'status' => 'inactive' ) );
			return array( 'deleted' => false, 'inactive' => true );
		}
		SW_DB::delete( 'staff', array( 'id' => $id ) );
		SW_DB::delete( 'service_staff', array( 'staff_id' => $id ) );
		SW_DB::delete( 'schedules', array( 'owner_type' => 'staff', 'owner_id' => $id ) );
		SW_DB::delete( 'time_off', array( 'staff_id' => $id ) );
		return array( 'deleted' => true, 'inactive' => false );
	}

	/**
	 * 404 error.
	 *
	 * @return WP_Error
	 */
	public static function not_found() {
		return new WP_Error( 'sw_not_found', __( 'Not found.', 'slotwise' ), array( 'status' => 404 ) );
	}
}
