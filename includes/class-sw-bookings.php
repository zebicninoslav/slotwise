<?php
/**
 * Bookings and customers.
 *
 * Every booking goes through resolve(), which turns a request (service +
 * time, session or dates + guests) into the exact times, staff and price,
 * or explains why it can't be booked. The same check runs again right after
 * saving, counting only earlier bookings: if two people take the last place
 * at the same moment, the second one gets a clear "just taken" answer.
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bookings.
 */
class SW_Bookings {

	const STATUSES = array( 'pending', 'approved', 'cancelled', 'rejected', 'no_show' );
	const ACTIVE   = array( 'pending', 'approved' );

	/**
	 * Creates a booking.
	 *
	 * @param array $in         serviceId, staffId, date, time, sessionId, from, to, quantity,
	 *                          name, email, phone, fields, note (+ status, internalNote for staff).
	 * @param bool  $staff_mode Booked by staff: confirmed, ignores notice and booking window.
	 * @return array|WP_Error Raw row.
	 */
	public static function create( array $in, $staff_mode = false ) {
		$svc = SW_Catalog::service( (int) ( $in['serviceId'] ?? 0 ), ! $staff_mode );
		if ( ! $svc ) {
			return new WP_Error( 'sw_service', __( 'Please choose a service.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$customer = self::customer_input( $in, $staff_mode );
		if ( is_wp_error( $customer ) ) {
			return $customer;
		}
		$answers = SW_Settings::answers( $svc['id'], (array) ( $in['fields'] ?? array() ) );
		if ( is_wp_error( $answers ) && ! $staff_mode ) {
			return $answers;
		}
		$plan = self::resolve( $svc, $in, $staff_mode );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}

		$quote = SW_Pricing::quote( $svc, $plan, self::extras_input( $in['extras'] ?? array() ), (string) ( $in['coupon'] ?? '' ) );
		if ( '' !== $quote['couponError'] ) {
			return new WP_Error( 'sw_coupon', $quote['couponError'], array( 'status' => 400, 'field' => 'coupon' ) );
		}

		$approval = $svc['approval'] ? $svc['approval'] : SW_Settings::get( 'approval' );
		$status   = $staff_mode
			? ( in_array( $in['status'] ?? '', self::ACTIVE, true ) ? $in['status'] : 'approved' )
			: ( 'manual' === $approval ? 'pending' : 'approved' );

		// Paying online: the place is held while the customer pays.
		$pay_online = ! $staff_mode && $quote['online'] && $quote['payNow'] > 0;
		if ( $pay_online ) {
			$status = 'pending';
		}

		$id = SW_DB::insert(
			'bookings',
			$plan + array(
				'price'          => $quote['total'],
				'lines'          => wp_json_encode( $quote['lines'] ),
				'extras'         => wp_json_encode( $quote['extras'] ),
				'discount'       => $quote['discount'],
				'coupon_id'      => $quote['couponId'],
				'deposit'        => $quote['deposit'],
				'payment_status' => $quote['total'] > 0 ? 'unpaid' : 'none',
				'payment_method' => $pay_online ? 'woocommerce' : ( $quote['total'] > 0 ? 'on_site' : '' ),
				'hold_until'     => $pay_online ? SW_DB::now( '+' . SW_Settings::get( 'holdMinutes' ) . ' minutes' ) : null,
				'ref'           => self::new_ref(),
				'token'         => wp_generate_password( 32, false ),
				'service_id'    => $svc['id'],
				'type'          => $svc['type'],
				'customer_id'   => self::save_customer( $customer ),
				'status'        => $status,
				'currency'      => SW_Settings::get( 'currency' ),
				'fields'        => wp_json_encode( is_wp_error( $answers ) ? array() : $answers ),
				'note'          => mb_substr( sanitize_textarea_field( (string) ( $in['note'] ?? '' ) ), 0, 2000 ),
				'internal_note' => $staff_mode ? sanitize_textarea_field( (string) ( $in['internalNote'] ?? '' ) ) : '',
				'source'        => $staff_mode ? 'admin' : 'online',
				'created_at'    => SW_DB::now(),
				'updated_at'    => SW_DB::now(),
			)
		);
		if ( ! $id ) {
			return new WP_Error( 'sw_db', __( 'The booking could not be saved. Please try again.', 'slotwise' ), array( 'status' => 500 ) );
		}

		// Count again, now only against bookings that were saved before this one.
		SW_Availability::$before = $id;
		$again                   = self::resolve( $svc, self::request_from_plan( $svc, $plan, $in ), $staff_mode );
		SW_Availability::$before = 0;
		if ( is_wp_error( $again ) ) {
			SW_DB::delete( 'bookings', array( 'id' => $id ) );
			return self::just_taken( $svc );
		}

		$row = SW_DB::find( 'bookings', $id );
		do_action( 'slotwise_booking_created', $row );
		return $row;
	}

	/**
	 * Turns a request into concrete columns, or explains why it can't be booked.
	 *
	 * @param array $svc        Service.
	 * @param array $in         Request.
	 * @param bool  $staff_mode Staff booking.
	 * @param int   $ignore     Booking to leave out (when moving an existing one).
	 * @return array|WP_Error
	 */
	public static function resolve( array $svc, array $in, $staff_mode = false, $ignore = 0 ) {
		$qty = max( 1, (int) ( $in['quantity'] ?? 1 ) );
		$max = 'rental' === $svc['type'] ? $svc['capacity'] : ( $staff_mode ? $svc['capacity'] : $svc['maxPerBooking'] );
		if ( $qty > $max ) {
			/* translators: %d: maximum */
			return new WP_Error( 'sw_quantity', sprintf( __( 'You can book at most %d at once.', 'slotwise' ), $max ), array( 'status' => 400 ) );
		}
		$opts = array(
			'staff_mode' => $staff_mode,
			'ignore'     => $ignore,
		);

		if ( 'appointment' === $svc['type'] ) {
			$date = SW_DB::date( $in['date'] ?? '' );
			$time = SW_DB::time( $in['time'] ?? '' );
			if ( ! $date || ! $time ) {
				return new WP_Error( 'sw_time', __( 'Please choose a date and time.', 'slotwise' ), array( 'status' => 400 ) );
			}
			$staff = (int) ( $in['staffId'] ?? 0 );
			$slot  = current( array_filter( SW_Availability::slots( $svc, $date, $staff, $qty, $opts ), fn( $s ) => $s['time'] === $time ) );
			if ( ! $slot ) {
				return self::just_taken( $svc );
			}
			$staff = $staff ? $staff : SW_Availability::pick_staff( $slot['staff'], $date );
			$start = $date . ' ' . $time . ':00';
			$end   = ( new DateTimeImmutable( $start ) )->modify( '+' . $svc['duration'] . ' minutes' )->format( 'Y-m-d H:i:s' );
			return array(
				'staff_id'      => $staff,
				'location_id'   => $svc['locationId'],
				'session_id'    => 0,
				'start_at'      => $start,
				'end_at'        => $end,
				'buffer_before' => $svc['bufferBefore'],
				'buffer_after'  => $svc['bufferAfter'],
				'quantity'      => $qty,
			);
		}

		if ( 'event' === $svc['type'] ) {
			$session = SW_Availability::session_left( $svc, (int) ( $in['sessionId'] ?? 0 ), $staff_mode, $ignore );
			if ( is_wp_error( $session ) ) {
				return $session;
			}
			if ( $session['left'] < $qty ) {
				return $session['left'] > 0
					/* translators: %d: seats */
					? new WP_Error( 'sw_full', sprintf( _n( 'Only %d seat is left.', 'Only %d seats are left.', $session['left'], 'slotwise' ), $session['left'] ), array( 'status' => 409, 'left' => $session['left'] ) )
					: self::just_taken( $svc );
			}
			return array(
				'staff_id'      => $session['staffId'],
				'location_id'   => $session['locationId'] ? $session['locationId'] : $svc['locationId'],
				'session_id'    => $session['id'],
				'start_at'      => $session['date'] . ' ' . $session['start'] . ':00',
				'end_at'        => $session['endDate'] . ' ' . $session['end'] . ':00',
				'buffer_before' => 0,
				'buffer_after'  => 0,
				'quantity'      => $qty,
			);
		}

		// Rental.
		$r     = $svc['rental'];
		$from  = SW_DB::date( $in['from'] ?? '' );
		$to    = SW_DB::date( $in['to'] ?? '' );
		$until = $to && 'day' === $r['unit'] ? SW_DB::add_days( $to, 1 ) : $to;
		if ( ! $from || ! $until || $until <= $from ) {
			return new WP_Error( 'sw_dates', __( 'Please choose your dates.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$ok = SW_Availability::check_stay( $svc, $from, $until, $qty, $staff_mode, $ignore );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$days = 'day' === $r['unit'];
		return array(
			'staff_id'      => 0,
			'location_id'   => $svc['locationId'],
			'session_id'    => 0,
			'start_at'      => $from . ' ' . ( $days ? '00:00' : $r['checkIn'] ) . ':00',
			'end_at'        => $until . ' ' . ( $days ? '00:00' : $r['checkOut'] ) . ':00',
			'buffer_before' => 0,
			'buffer_after'  => 0,
			'quantity'      => $qty,
		);
	}

	/**
	 * Builds the request that reproduces a plan (for re-checks).
	 *
	 * @param array $svc  Service.
	 * @param array $plan Columns.
	 * @param array $in   Original request.
	 * @return array
	 */
	public static function request_from_plan( array $svc, array $plan, array $in = array() ) {
		$req = array(
			'quantity'  => $plan['quantity'],
			'staffId'   => $plan['staff_id'],
			'sessionId' => $plan['session_id'],
			'date'      => substr( $plan['start_at'], 0, 10 ),
			'time'      => substr( $plan['start_at'], 11, 5 ),
			'from'      => substr( $plan['start_at'], 0, 10 ),
			'to'        => substr( $plan['end_at'], 0, 10 ),
		);
		if ( 'rental' === $svc['type'] && 'day' === $svc['rental']['unit'] ) {
			$req['to'] = SW_DB::add_days( $req['to'], -1 );
		}
		return array_merge( $in, $req );
	}

	/**
	 * Chosen extras as [ id => qty ].
	 *
	 * @param mixed $v { id: qty } map or a list of ids.
	 * @return array
	 */
	public static function extras_input( $v ) {
		$out = array();
		foreach ( (array) $v as $k => $n ) {
			if ( is_int( $k ) && is_string( $n ) ) {
				$out[ sanitize_key( $n ) ] = 1;
			} else {
				$out[ sanitize_key( (string) $k ) ] = max( 0, (int) $n );
			}
		}
		return $out;
	}

	/**
	 * Stored extras back to [ id => qty ].
	 *
	 * @param array $row Booking row.
	 * @return array
	 */
	public static function stored_extras( array $row ) {
		$out = array();
		foreach ( SW_DB::json( $row['extras'] ) as $e ) {
			$out[ $e['id'] ] = (int) $e['qty'];
		}
		return $out;
	}

	/**
	 * "Just taken" error.
	 *
	 * @param array $svc Service.
	 * @return WP_Error
	 */
	private static function just_taken( array $svc ) {
		$msg = 'rental' === $svc['type']
			? __( 'Sorry, these dates were just booked. Please choose other dates.', 'slotwise' )
			: __( 'Sorry, that time was just taken. Please pick another one.', 'slotwise' );
		return new WP_Error( 'sw_taken', $msg, array( 'status' => 409 ) );
	}

	/**
	 * Unique reference, easy to read out over the phone.
	 *
	 * @return string
	 */
	private static function new_ref() {
		do {
			$ref = 'SW-' . strtoupper( substr( str_shuffle( str_repeat( 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789', 2 ) ), 0, 6 ) );
		} while ( SW_DB::value( 'SELECT id FROM {bookings} WHERE ref = %s', array( $ref ) ) );
		return $ref;
	}

	// ------------------------------------------------------------------
	// Changes
	// ------------------------------------------------------------------

	/**
	 * Changes the status. Re-opening a cancelled booking checks the place is
	 * still free.
	 *
	 * @param int    $id     Booking.
	 * @param string $status New status.
	 * @param string $by     staff | customer | system.
	 * @return array|WP_Error Row.
	 */
	public static function set_status( $id, $status, $by = 'staff' ) {
		$row = SW_DB::find( 'bookings', (int) $id );
		if ( ! $row ) {
			return SW_Catalog::not_found();
		}
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return new WP_Error( 'sw_status', __( 'Unknown status.', 'slotwise' ), array( 'status' => 400 ) );
		}
		if ( $row['status'] === $status ) {
			return $row;
		}
		if ( in_array( $status, self::ACTIVE, true ) && ! in_array( $row['status'], self::ACTIVE, true ) ) {
			$svc = SW_Catalog::service( (int) $row['service_id'] );
			$ok  = $svc ? self::resolve( $svc, self::request_from_plan( $svc, $row ), true, (int) $id ) : SW_Catalog::not_found();
			if ( is_wp_error( $ok ) ) {
				return new WP_Error( 'sw_taken', __( 'This place has been booked by someone else in the meantime.', 'slotwise' ), array( 'status' => 409 ) );
			}
		}
		SW_DB::update(
			'bookings',
			$id,
			array(
				'status'     => $status,
				'hold_until' => null,
				'updated_at' => SW_DB::now(),
			)
		);
		$new = SW_DB::find( 'bookings', $id );
		do_action( 'slotwise_booking_status', $new, $row['status'], $by );
		return $new;
	}

	/**
	 * Staff edit: move to another time/staff/session/dates, change guests,
	 * notes or status. Moves are checked like a new booking (without the
	 * notice and booking window).
	 *
	 * @param int   $id Booking.
	 * @param array $in Changes.
	 * @return array|WP_Error Row.
	 */
	public static function update( $id, array $in ) {
		$row = SW_DB::find( 'bookings', (int) $id );
		if ( ! $row ) {
			return SW_Catalog::not_found();
		}
		$svc = SW_Catalog::service( (int) $row['service_id'] );
		if ( ! $svc ) {
			return SW_Catalog::not_found();
		}
		$moving = array_intersect( array_keys( $in ), array( 'date', 'time', 'staffId', 'sessionId', 'from', 'to', 'quantity' ) );
		$data   = array();
		if ( $moving ) {
			$req  = array_merge( self::request_from_plan( $svc, $row ), $in );
			$plan = in_array( $row['status'], self::ACTIVE, true ) ? self::resolve( $svc, $req, true, (int) $id ) : null;
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			if ( null === $plan ) {
				return new WP_Error( 'sw_inactive', __( 'Restore the booking before moving it.', 'slotwise' ), array( 'status' => 400 ) );
			}
			$quote = SW_Pricing::quote( $svc, $plan, self::stored_extras( $row ), '', array( 'coupon_id' => (int) $row['coupon_id'] ) );
			$data  = $plan + array(
				'price'    => $quote['total'],
				'lines'    => wp_json_encode( $quote['lines'] ),
				'discount' => $quote['discount'],
				'deposit'  => $quote['deposit'],
			);
		}
		if ( isset( $in['price'] ) && is_numeric( $in['price'] ) ) {
			$data['price'] = round( max( 0, (float) $in['price'] ), 2 );
			$lines         = SW_DB::json( $row['lines'] );
			$lines[]       = array(
				'label'  => __( 'Price changed by staff', 'slotwise' ),
				'amount' => round( $data['price'] - (float) $row['price'], 2 ),
				'kind'   => 'manual',
			);
			$data['lines'] = wp_json_encode( $lines );
		}
		if ( isset( $in['internalNote'] ) ) {
			$data['internal_note'] = sanitize_textarea_field( (string) $in['internalNote'] );
		}
		if ( isset( $in['note'] ) ) {
			$data['note'] = sanitize_textarea_field( (string) $in['note'] );
		}
		if ( $data ) {
			$data['updated_at'] = SW_DB::now();
			SW_DB::update( 'bookings', $id, $data );
			if ( $moving ) {
				do_action( 'slotwise_booking_moved', SW_DB::find( 'bookings', $id ), $row );
			}
		}
		if ( isset( $in['status'] ) ) {
			return self::set_status( $id, (string) $in['status'], 'staff' );
		}
		return SW_DB::find( 'bookings', $id );
	}

	/**
	 * The customer moves their own booking. Checked like a new online booking
	 * (notice, booking window, opening hours), with the same guests and extras.
	 *
	 * @param int   $id Booking.
	 * @param array $in date + time (+ staffId) | sessionId | from + to.
	 * @return array|WP_Error New row.
	 */
	public static function reschedule( $id, array $in ) {
		$row = SW_DB::find( 'bookings', (int) $id );
		if ( ! $row ) {
			return SW_Catalog::not_found();
		}
		$svc = SW_Catalog::service( (int) $row['service_id'], true );
		if ( ! $svc ) {
			return new WP_Error( 'sw_service', __( 'This service can no longer be booked online. Please contact us.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$req             = array_merge( self::request_from_plan( $svc, $row ), array_intersect_key( $in, array_flip( array( 'date', 'time', 'staffId', 'sessionId', 'from', 'to' ) ) ) );
		$req['quantity'] = (int) $row['quantity'];
		$plan            = self::resolve( $svc, $req, false, (int) $id );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		if ( $plan['start_at'] === $row['start_at'] && $plan['end_at'] === $row['end_at'] && (int) $plan['staff_id'] === (int) $row['staff_id'] ) {
			return new WP_Error( 'sw_same', __( 'That is already your booking. Please choose a different time.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$quote = SW_Pricing::quote( $svc, $plan, self::stored_extras( $row ), '', array( 'coupon_id' => (int) $row['coupon_id'] ) );
		SW_DB::update(
			'bookings',
			$id,
			$plan + array(
				'price'       => $quote['total'],
				'lines'       => wp_json_encode( $quote['lines'] ),
				'discount'    => $quote['discount'],
				'deposit'     => $quote['deposit'],
				'reschedules' => (int) $row['reschedules'] + 1,
				'updated_at'  => SW_DB::now(),
			)
		);
		$new = SW_DB::find( 'bookings', $id );
		do_action( 'slotwise_booking_rescheduled', $new, $row );
		return $new;
	}

	// ------------------------------------------------------------------
	// Reading
	// ------------------------------------------------------------------

	/**
	 * By reference and secret token (the guest's link).
	 *
	 * @param string $ref   Reference.
	 * @param string $token Token.
	 * @return array|null
	 */
	public static function by_token( $ref, $token ) {
		$row = SW_DB::rows( 'SELECT * FROM {bookings} WHERE ref = %s', array( (string) $ref ) );
		$row = $row ? $row[0] : null;
		return $row && is_string( $token ) && '' !== $token && hash_equals( $row['token'], $token ) ? $row : null;
	}

	/**
	 * Admin list with filters and paging.
	 *
	 * @param array $q from, to, status, service, staff, customer, search, page, perPage, order.
	 * @return array { items, total }
	 */
	public static function query( array $q ) {
		$where = array( '1=1' );
		$args  = array();
		if ( SW_DB::date( $q['from'] ?? '' ) ) {
			$where[] = 'b.end_at >= %s';
			$args[]  = $q['from'] . ' 00:00:00';
		}
		if ( SW_DB::date( $q['to'] ?? '' ) ) {
			$where[] = 'b.start_at < %s';
			$args[]  = SW_DB::add_days( $q['to'], 1 ) . ' 00:00:00';
		}
		$statuses = array_values( array_intersect( self::STATUSES, explode( ',', (string) ( $q['status'] ?? '' ) ) ) );
		if ( $statuses ) {
			$where[] = 'b.status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$args    = array_merge( $args, $statuses );
		}
		foreach ( array( 'service' => 'b.service_id', 'staff' => 'b.staff_id', 'customer' => 'b.customer_id' ) as $key => $col ) {
			if ( ! empty( $q[ $key ] ) ) {
				$where[] = "$col = %d";
				$args[]  = (int) $q[ $key ];
			}
		}
		$search = trim( (string) ( $q['search'] ?? '' ) );
		if ( '' !== $search ) {
			global $wpdb;
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = '( b.ref LIKE %s OR c.name LIKE %s OR c.email LIKE %s OR c.phone LIKE %s )';
			array_push( $args, $like, $like, $like, $like );
		}
		$per   = max( 1, min( 200, (int) ( $q['perPage'] ?? 50 ) ) );
		$page  = max( 1, (int) ( $q['page'] ?? 1 ) );
		$order = 'desc' === ( $q['order'] ?? '' ) ? 'DESC' : 'ASC';
		$sql   = ' FROM {bookings} b LEFT JOIN {customers} c ON c.id = b.customer_id WHERE ' . implode( ' AND ', $where );
		$total = (int) SW_DB::value( 'SELECT COUNT(*)' . $sql, $args );
		$rows  = SW_DB::rows( 'SELECT b.*' . $sql . " ORDER BY b.start_at $order, b.id $order LIMIT %d OFFSET %d", array_merge( $args, array( $per, ( $page - 1 ) * $per ) ) );
		return array(
			'items' => self::format_many( $rows ),
			'total' => $total,
			'page'  => $page,
			'pages' => (int) ceil( $total / $per ),
		);
	}

	/**
	 * Formats rows with one lookup per related table.
	 *
	 * @param array $rows Rows.
	 * @param bool  $staff Include private details.
	 * @return array
	 */
	public static function format_many( array $rows, $staff = true ) {
		$svc = array();
		$ppl = array();
		$cus = array();
		$loc = array();
		foreach ( SW_DB::rows( 'SELECT id, name, type, color, price_unit FROM {services}' ) as $s ) {
			$svc[ (int) $s['id'] ] = $s;
		}
		foreach ( SW_DB::rows( 'SELECT id, name, color FROM {staff}' ) as $s ) {
			$ppl[ (int) $s['id'] ] = $s;
		}
		foreach ( SW_DB::rows( 'SELECT id, name, address FROM {locations}' ) as $s ) {
			$loc[ (int) $s['id'] ] = $s;
		}
		$ids = array_values( array_unique( array_filter( array_map( 'intval', array_column( $rows, 'customer_id' ) ) ) ) );
		if ( $ids ) {
			foreach ( SW_DB::rows( 'SELECT * FROM {customers} WHERE id IN (' . SW_DB::in( $ids ) . ')', $ids ) as $c ) {
				$cus[ (int) $c['id'] ] = $c;
			}
		}
		return array_map( fn( $r ) => self::format( $r, $staff, $svc, $ppl, $cus, $loc ), $rows );
	}

	/**
	 * One booking for the API.
	 *
	 * @param array $r     Row.
	 * @param bool  $staff Include private details.
	 * @param array $svc   Services by ID (optional cache).
	 * @param array $ppl   Staff by ID.
	 * @param array $cus   Customers by ID.
	 * @param array $loc   Locations by ID.
	 * @return array
	 */
	public static function format( array $r, $staff = true, $svc = null, $ppl = null, $cus = null, $loc = null ) {
		if ( null === $svc ) {
			return self::format_many( array( $r ), $staff )[0];
		}
		$s     = $svc[ (int) $r['service_id'] ] ?? null;
		$p     = $ppl[ (int) $r['staff_id'] ] ?? null;
		$c     = $cus[ (int) $r['customer_id'] ] ?? null;
		$l     = $loc[ (int) $r['location_id'] ] ?? null;
		$out   = array(
			'id'        => (int) $r['id'],
			'ref'       => $r['ref'],
			'type'      => $r['type'],
			'service'   => array(
				'id'    => (int) $r['service_id'],
				'name'  => $s ? $s['name'] : __( '(deleted service)', 'slotwise' ),
				'color' => $s ? $s['color'] : '#94a3b8',
			),
			'staff'     => $p ? array( 'id' => (int) $p['id'], 'name' => $p['name'], 'color' => $p['color'] ) : null,
			'location'  => $l ? array( 'id' => (int) $l['id'], 'name' => $l['name'], 'address' => $l['address'] ) : null,
			'sessionId' => (int) $r['session_id'],
			'date'      => substr( $r['start_at'], 0, 10 ),
			'start'     => substr( $r['start_at'], 11, 5 ),
			'endDate'   => substr( $r['end_at'], 0, 10 ),
			'end'       => substr( $r['end_at'], 11, 5 ),
			'quantity'  => (int) $r['quantity'],
			'status'    => $r['status'],
			'price'     => (float) $r['price'],
			'currency'  => $r['currency'],
			'fields'    => SW_DB::json( $r['fields'] ),
			'note'      => (string) $r['note'],
			'customer'  => array( 'name' => $c ? $c['name'] : '' ),
			'lines'     => SW_DB::json( $r['lines'] ),
			'extras'    => SW_DB::json( $r['extras'] ),
			'discount'  => (float) $r['discount'],
			'deposit'   => (float) $r['deposit'],
			'paid'      => (float) $r['paid'],
			'due'       => round( max( 0.0, (float) $r['price'] - (float) $r['paid'] ), 2 ),
			'payment'   => array(
				'status' => $r['payment_status'],
				'method' => $r['payment_method'],
			),
			'holdUntil' => $r['hold_until'],
			'reschedules'  => (int) $r['reschedules'],
			'cancelReason' => (string) $r['cancel_reason'],
		);
		if ( 'rental' === $r['type'] ) {
			$out['nights'] = SW_DB::nights( $out['date'], $out['endDate'] );
		}
		if ( $staff ) {
			$out['customer']     = $c ? array(
				'id'    => (int) $c['id'],
				'name'  => $c['name'],
				'email' => $c['email'],
				'phone' => $c['phone'],
			) : null;
			$out['internalNote'] = (string) $r['internal_note'];
			$out['source']       = $r['source'];
			$out['createdAt']    = $r['created_at'];
			$out['bufferBefore'] = (int) $r['buffer_before'];
			$out['bufferAfter']  = (int) $r['buffer_after'];
			$out['orderId']      = (int) $r['order_id'];
			$out['orderUrl']     = $r['order_id'] ? SW_Payments::order_admin_url( (int) $r['order_id'] ) : '';
		}
		return $out;
	}

	// ------------------------------------------------------------------
	// Customers
	// ------------------------------------------------------------------

	/**
	 * Cleans name, email and phone.
	 *
	 * @param array $in         Request.
	 * @param bool  $staff_mode Staff booking (email optional).
	 * @return array|WP_Error
	 */
	public static function customer_input( array $in, $staff_mode ) {
		if ( ! empty( $in['customerId'] ) && $staff_mode ) {
			$c = SW_DB::find( 'customers', (int) $in['customerId'] );
			if ( $c ) {
				return array( 'id' => (int) $c['id'] );
			}
		}
		$name  = sanitize_text_field( (string) ( $in['name'] ?? '' ) );
		$email = sanitize_email( (string) ( $in['email'] ?? '' ) );
		$phone = trim( preg_replace( '/[^0-9+()\-\s]/', '', (string) ( $in['phone'] ?? '' ) ) );
		if ( '' === $name ) {
			return new WP_Error( 'sw_name', __( 'Please enter your name.', 'slotwise' ), array( 'status' => 400, 'field' => 'name' ) );
		}
		if ( ! is_email( $email ) && ! ( $staff_mode && '' === $email ) ) {
			return new WP_Error( 'sw_email', __( 'Please enter a valid email address.', 'slotwise' ), array( 'status' => 400, 'field' => 'email' ) );
		}
		if ( ! $staff_mode && SW_Settings::get( 'phoneRequired' ) && strlen( preg_replace( '/\D/', '', $phone ) ) < 6 ) {
			return new WP_Error( 'sw_phone', __( 'Please enter your phone number.', 'slotwise' ), array( 'status' => 400, 'field' => 'phone' ) );
		}
		return compact( 'name', 'email', 'phone' );
	}

	/**
	 * Finds the customer by email (or creates one) and keeps details fresh.
	 *
	 * @param array $c Customer input.
	 * @return int
	 */
	public static function save_customer( array $c ) {
		if ( isset( $c['id'] ) ) {
			return $c['id'];
		}
		$existing = '' !== $c['email'] ? SW_DB::rows( 'SELECT id FROM {customers} WHERE email = %s ORDER BY id ASC LIMIT 1', array( $c['email'] ) ) : array();
		if ( $existing ) {
			$id     = (int) $existing[0]['id'];
			$update = array( 'name' => $c['name'] );
			if ( '' !== $c['phone'] ) {
				$update['phone'] = $c['phone'];
			}
			SW_DB::update( 'customers', $id, $update );
			return $id;
		}
		$user = '' !== $c['email'] ? get_user_by( 'email', $c['email'] ) : false;
		return SW_DB::insert(
			'customers',
			array(
				'user_id'    => $user ? (int) $user->ID : 0,
				'name'       => $c['name'],
				'email'      => $c['email'],
				'phone'      => $c['phone'],
				'created_at' => SW_DB::now(),
			)
		);
	}

	/**
	 * Customers for the admin, with booking counts.
	 *
	 * @param string $search Name, email or phone.
	 * @param int    $limit  Max rows.
	 * @return array
	 */
	public static function customers( $search = '', $limit = 50 ) {
		global $wpdb;
		$sql  = 'SELECT c.*, (SELECT COUNT(*) FROM {bookings} b WHERE b.customer_id = c.id) AS bookings, (SELECT MAX(start_at) FROM {bookings} b WHERE b.customer_id = c.id) AS last_visit FROM {customers} c';
		$args = array();
		if ( '' !== trim( $search ) ) {
			$like = '%' . $wpdb->esc_like( trim( $search ) ) . '%';
			$sql .= ' WHERE c.name LIKE %s OR c.email LIKE %s OR c.phone LIKE %s';
			$args = array( $like, $like, $like );
		}
		$sql   .= ' ORDER BY c.name ASC LIMIT %d';
		$args[] = max( 1, min( 500, (int) $limit ) );
		return array_map(
			fn( $c ) => array(
				'id'        => (int) $c['id'],
				'name'      => $c['name'],
				'email'     => $c['email'],
				'phone'     => $c['phone'],
				'note'      => (string) $c['note'],
				'bookings'  => (int) $c['bookings'],
				'lastVisit' => $c['last_visit'] ? substr( $c['last_visit'], 0, 10 ) : null,
				'createdAt' => $c['created_at'],
			),
			SW_DB::rows( $sql, $args )
		);
	}
}
