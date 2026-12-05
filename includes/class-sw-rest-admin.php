<?php
/**
 * Admin REST API (slotwise/v1/admin/*). Everything needs manage_slotwise.
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin REST.
 */
class SW_Rest_Admin {

	/**
	 * Routes.
	 */
	public static function register() {
		$routes = array(
			'/admin/overview'                       => array( 'GET' => 'overview' ),
			'/admin/calendar'                       => array( 'GET' => 'calendar' ),
			'/admin/bookings'                       => array( 'GET' => 'bookings', 'POST' => 'add_booking' ),
			'/admin/bookings/(?P<id>\d+)'           => array( 'GET' => 'booking', 'PUT' => 'update_booking' ),
			'/admin/slots'                          => array( 'GET' => 'slots' ),
			'/admin/services'                       => array( 'GET' => 'services', 'POST' => 'save_service' ),
			'/admin/services/(?P<id>\d+)'           => array( 'PUT' => 'save_service', 'DELETE' => 'delete_service' ),
			'/admin/services/(?P<id>\d+)/sessions'  => array( 'GET' => 'sessions', 'POST' => 'add_sessions' ),
			'/admin/sessions/(?P<id>\d+)'           => array( 'PUT' => 'update_session', 'DELETE' => 'delete_session' ),
			'/admin/staff'                          => array( 'GET' => 'staff', 'POST' => 'save_staff' ),
			'/admin/staff/(?P<id>\d+)'              => array( 'GET' => 'staff_member', 'PUT' => 'save_staff', 'DELETE' => 'delete_staff' ),
			'/admin/time-off'                       => array( 'GET' => 'time_off', 'POST' => 'add_time_off' ),
			'/admin/time-off/(?P<id>\d+)'           => array( 'DELETE' => 'delete_time_off' ),
			'/admin/(?P<table>categories|locations)' => array( 'GET' => 'terms', 'POST' => 'save_term' ),
			'/admin/(?P<table>categories|locations)/(?P<id>\d+)' => array( 'PUT' => 'save_term', 'DELETE' => 'delete_term' ),
			'/admin/customers'                      => array( 'GET' => 'customers' ),
			'/admin/bookings/(?P<id>\d+)/payment'   => array( 'POST' => 'record_payment' ),
			'/admin/coupons'                        => array( 'GET' => 'coupons', 'POST' => 'save_coupon' ),
			'/admin/coupons/(?P<id>\d+)'            => array( 'PUT' => 'save_coupon', 'DELETE' => 'delete_coupon' ),
			'/admin/price-rules'                    => array( 'GET' => 'rules', 'POST' => 'save_rule' ),
			'/admin/price-rules/(?P<id>\d+)'        => array( 'PUT' => 'save_rule', 'DELETE' => 'delete_rule' ),
			'/admin/quote'                          => array( 'POST' => 'quote' ),
			'/admin/settings'                       => array( 'GET' => 'settings', 'PUT' => 'save_settings' ),
			'/admin/emails'                         => array( 'GET' => 'emails' ),
			'/admin/emails/(?P<key>[a-z_]+)'        => array( 'PUT' => 'save_email', 'DELETE' => 'reset_email' ),
			'/admin/emails/(?P<key>[a-z_]+)/preview' => array( 'POST' => 'preview_email' ),
			'/admin/emails/(?P<key>[a-z_]+)/test'   => array( 'POST' => 'test_email' ),
			'/admin/messages'                       => array( 'GET' => 'messages' ),
			'/admin/waitlist'                       => array( 'GET' => 'waitlist' ),
			'/admin/integrations'                   => array( 'GET' => 'integrations' ),
			'/admin/feeds/reset'                    => array( 'POST' => 'reset_feed' ),
			'/admin/webhooks'                       => array( 'PUT' => 'save_webhooks' ),
			'/admin/webhooks/(?P<id>wh_[a-z0-9]+)/test' => array( 'POST' => 'test_webhook' ),
			'/admin/google'                         => array( 'PUT' => 'save_google' ),
			'/admin/google/sync'                    => array( 'POST' => 'sync_google' ),
			'/admin/google/(?P<key>business|staff-\d+)' => array( 'PUT' => 'update_google', 'DELETE' => 'disconnect_google' ),
			'/admin/google/(?P<key>business|staff-\d+)/calendars' => array( 'GET' => 'google_calendars' ),
			'/admin/export/(?P<what>bookings|customers)' => array( 'GET' => 'export' ),
			'/admin/waitlist/(?P<id>\d+)'          => array( 'DELETE' => 'remove_waitlist' ),
			'/admin/waitlist/(?P<id>\d+)/notify'   => array( 'POST' => 'notify_waitlist' ),
			'/admin/business-hours'                 => array( 'GET' => 'business_hours', 'PUT' => 'save_business_hours' ),
		);
		foreach ( $routes as $path => $methods ) {
			$handlers = array();
			foreach ( $methods as $method => $cb ) {
				$handlers[] = array(
					'methods'             => $method,
					'callback'            => array( __CLASS__, $cb ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				);
			}
			register_rest_route( SW_Rest::NS, $path, $handlers );
		}
	}

	/**
	 * Permission check.
	 *
	 * @return true|WP_Error
	 */
	public static function can_manage() {
		return current_user_can( SW_Install::CAP )
			? true
			: new WP_Error( 'rest_forbidden', __( 'You are not allowed to manage bookings.', 'slotwise' ), array( 'status' => is_user_logged_in() ? 403 : 401 ) );
	}

	/**
	 * Wraps a result: errors pass through, arrays become responses.
	 *
	 * @param mixed $v      Value.
	 * @param int   $status Status on success.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function out( $v, $status = 200 ) {
		if ( is_wp_error( $v ) ) {
			return $v;
		}
		if ( null === $v ) {
			return SW_Catalog::not_found();
		}
		return new WP_REST_Response( $v, $status );
	}

	/**
	 * Date range from the request (defaults to this week).
	 *
	 * @param WP_REST_Request $r Request.
	 * @return array [ from, to ]
	 */
	private static function range( $r ) {
		$from = SW_DB::date( (string) $r['from'] ) ?? SW_DB::today();
		$to   = SW_DB::date( (string) $r['to'] ) ?? SW_DB::add_days( $from, 6 );
		if ( $to < $from || SW_DB::nights( $from, $to ) > 62 ) {
			$to = SW_DB::add_days( $from, 6 );
		}
		return array( $from, $to );
	}

	// ---- Overview, calendar, bookings ---------------------------------

	/**
	 * GET /admin/overview: today, upcoming, numbers for the dashboard.
	 *
	 * @return WP_REST_Response
	 */
	public static function overview() {
		$today = SW_DB::today();
		$month = substr( $today, 0, 7 );
		$m_end = gmdate( 'Y-m-t', strtotime( $month . '-01 12:00:00 UTC' ) );
		$stats = SW_DB::rows(
			"SELECT COUNT(*) AS n, COALESCE(SUM(price),0) AS revenue, COALESCE(SUM(quantity),0) AS people FROM {bookings} WHERE status = 'approved' AND start_at >= %s AND start_at < %s",
			array( $month . '-01 00:00:00', SW_DB::add_days( $m_end, 1 ) . ' 00:00:00' )
		)[0];
		$pending = SW_Bookings::query( array( 'status' => 'pending', 'from' => $today, 'perPage' => 20 ) );
		return rest_ensure_response(
			array(
				'today'    => $today,
				'todayList' => SW_Bookings::query( array( 'from' => $today, 'to' => $today, 'status' => 'pending,approved', 'perPage' => 100 ) )['items'],
				'pending'  => $pending['items'],
				'upcoming' => SW_Bookings::query( array( 'from' => SW_DB::add_days( $today, 1 ), 'to' => SW_DB::add_days( $today, 7 ), 'status' => 'pending,approved', 'perPage' => 10 ) )['items'],
				'stats'    => array(
					'bookings' => (int) $stats['n'],
					'revenue'  => round( (float) $stats['revenue'], 2 ),
					'people'   => (int) $stats['people'],
					'pending'  => $pending['total'],
					'currency' => SW_Settings::get( 'currency' ),
				),
				'counts'   => array(
					'services' => (int) SW_DB::value( 'SELECT COUNT(*) FROM {services}' ),
					'staff'    => (int) SW_DB::value( 'SELECT COUNT(*) FROM {staff}' ),
				),
			)
		);
	}

	/**
	 * GET /admin/calendar?from=&to=&staff=&service=: everything in a range.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response
	 */
	public static function calendar( $r ) {
		list( $from, $to ) = self::range( $r );
		$bookings          = SW_Bookings::query(
			array(
				'from'    => $from,
				'to'      => $to,
				'staff'   => (int) $r['staff'],
				'service' => (int) $r['service'],
				'status'  => 'pending,approved,no_show',
				'perPage' => 200,
			)
		)['items'];
		$sessions = array();
		foreach ( SW_Catalog::services() as $svc ) {
			if ( 'event' === $svc['type'] && ( ! (int) $r['service'] || (int) $r['service'] === $svc['id'] ) ) {
				foreach ( SW_Availability::sessions( $svc, $from, $to, true ) as $s ) {
					if ( ! (int) $r['staff'] || (int) $r['staff'] === $s['staffId'] ) {
						$sessions[] = $s + array( 'serviceName' => $svc['name'], 'color' => $svc['color'] );
					}
				}
			}
		}
		$hours = array();
		foreach ( SW_Catalog::staff( true ) as $p ) {
			for ( $d = $from; $d <= $to; $d = SW_DB::add_days( $d, 1 ) ) {
				$hours[ $p['id'] ][ $d ] = array_map( fn( $x ) => array( SW_DB::hm( $x[0] ), SW_DB::hm( $x[1] ) ), SW_Schedule::working( $p['id'], $d ) );
			}
		}
		return rest_ensure_response(
			array(
				'from'     => $from,
				'to'       => $to,
				'today'    => SW_DB::today(),
				'now'      => substr( SW_DB::now(), 11, 5 ),
				'bookings' => $bookings,
				'sessions' => $sessions,
				'timeOff'  => SW_Schedule::time_off_between( $from, $to ),
				'hours'    => (object) $hours,
				'staff'    => SW_Catalog::staff( true ),
				'services' => SW_Catalog::services(),
			)
		);
	}

	/**
	 * GET /admin/bookings.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response
	 */
	public static function bookings( $r ) {
		return rest_ensure_response( SW_Bookings::query( $r->get_params() ) );
	}

	/**
	 * GET /admin/bookings/{id}.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function booking( $r ) {
		$row = SW_DB::find( 'bookings', (int) $r['id'] );
		if ( ! $row ) {
			return self::out( null );
		}
		return self::out( self::full( $row ) );
	}

	/**
	 * A booking for the drawer: details, email history and the customer's link.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private static function full( array $row ) {
		$out             = SW_Bookings::format( $row );
		$out['messages'] = SW_Notify::history( (int) $row['id'], 50 );
		$out['link']     = SW_Frontend::booking_url( $row );
		return $out;
	}

	/**
	 * POST /admin/bookings.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function add_booking( $r ) {
		$row = SW_Bookings::create( $r->get_params(), true );
		return self::out( is_wp_error( $row ) ? $row : self::full( $row ), 201 );
	}

	/**
	 * PUT /admin/bookings/{id}.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_booking( $r ) {
		$in = $r->get_params();
		unset( $in['id'] );
		$row = SW_Bookings::update( (int) $r['id'], $in );
		return self::out( is_wp_error( $row ) ? $row : self::full( $row ) );
	}

	/**
	 * GET /admin/slots?service=&date=&staff=&quantity=&ignore=: free times for staff,
	 * without the notice and booking window.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function slots( $r ) {
		$svc  = SW_Catalog::service( (int) $r['service'] );
		$date = SW_DB::date( (string) $r['date'] );
		if ( ! $svc || ! $date ) {
			return SW_Catalog::not_found();
		}
		if ( 'event' === $svc['type'] ) {
			return rest_ensure_response( array( 'sessions' => SW_Availability::sessions( $svc, $date, SW_DB::add_days( $date, 60 ), true ) ) );
		}
		if ( 'rental' === $svc['type'] ) {
			$units = SW_Availability::units( $svc, $date, SW_DB::add_days( $date, 60 ), (int) $r['ignore'] );
			return rest_ensure_response( array( 'units' => array_map( fn( $u ) => array( 'left' => $u[0], 'closed' => $u[1] ), $units ) ) );
		}
		return rest_ensure_response(
			array(
				'slots' => SW_Availability::slots(
					$svc,
					$date,
					(int) $r['staff'],
					max( 1, (int) $r['quantity'] ),
					array(
						'staff_mode' => true,
						'ignore'     => (int) $r['ignore'],
					)
				),
			)
		);
	}

	// ---- Services and sessions ----------------------------------------

	/**
	 * GET /admin/services.
	 *
	 * @return WP_REST_Response
	 */
	public static function services() {
		return rest_ensure_response(
			array(
				'services'   => SW_Catalog::services(),
				'categories' => SW_Catalog::terms( 'categories' ),
				'locations'  => SW_Catalog::terms( 'locations' ),
				'staff'      => SW_Catalog::staff(),
			)
		);
	}

	/**
	 * POST /admin/services or PUT /admin/services/{id}.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_service( $r ) {
		$in = $r->get_params();
		unset( $in['id'] );
		return self::out( SW_Catalog::save_service( $in, (int) $r['id'] ), $r['id'] ? 200 : 201 );
	}

	/**
	 * DELETE /admin/services/{id}.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_service( $r ) {
		return self::out( SW_Catalog::delete_service( (int) $r['id'] ) );
	}

	/**
	 * GET /admin/services/{id}/sessions?from=&to=.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function sessions( $r ) {
		$svc = SW_Catalog::service( (int) $r['id'] );
		if ( ! $svc || 'event' !== $svc['type'] ) {
			return SW_Catalog::not_found();
		}
		$from = SW_DB::date( (string) $r['from'] ) ?? SW_DB::add_days( SW_DB::today(), -7 );
		$to   = SW_DB::date( (string) $r['to'] ) ?? SW_DB::add_days( SW_DB::today(), 120 );
		return rest_ensure_response( SW_Availability::sessions( $svc, $from, $to, true ) );
	}

	/**
	 * POST /admin/services/{id}/sessions: one session, or a repeating series
	 * (weekdays between two dates, at one or more start times).
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function add_sessions( $r ) {
		$svc = SW_Catalog::service( (int) $r['id'] );
		if ( ! $svc || 'event' !== $svc['type'] ) {
			return SW_Catalog::not_found();
		}
		$from  = SW_DB::date( (string) $r['date'] );
		$until = SW_DB::date( (string) $r['until'] ) ?? $from;
		$times = array_values( array_filter( array_map( array( 'SW_DB', 'time' ), (array) $r['times'] ) ) );
		$days  = array_values( array_filter( array_map( 'intval', (array) $r['weekdays'] ), fn( $d ) => $d >= 1 && $d <= 7 ) );
		if ( ! $from || ! $times || $until < $from || SW_DB::nights( $from, $until ) > 366 ) {
			return new WP_Error( 'sw_session', __( 'Choose a date and at least one start time.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$dur      = max( 5, (int) ( $r['duration'] ?? $svc['duration'] ) );
		$capacity = max( 1, min( 1000, (int) ( $r['capacity'] ?? $svc['capacity'] ) ) );
		$staff    = (int) $r['staffId'];
		$made     = 0;
		for ( $d = $from; $d <= $until; $d = SW_DB::add_days( $d, 1 ) ) {
			if ( $from !== $until && $days && ! in_array( SW_DB::weekday( $d ), $days, true ) ) {
				continue;
			}
			foreach ( $times as $t ) {
				$start = $d . ' ' . $t . ':00';
				if ( SW_DB::value( 'SELECT id FROM {sessions} WHERE service_id = %d AND start_at = %s', array( $svc['id'], $start ) ) ) {
					continue;
				}
				SW_DB::insert(
					'sessions',
					array(
						'service_id'  => $svc['id'],
						'staff_id'    => $staff && SW_DB::find( 'staff', $staff ) ? $staff : 0,
						'location_id' => (int) $r['locationId'],
						'start_at'    => $start,
						'end_at'      => ( new DateTimeImmutable( $start ) )->modify( "+$dur minutes" )->format( 'Y-m-d H:i:s' ),
						'capacity'    => $capacity,
						'status'      => 'active',
						'note'        => mb_substr( sanitize_text_field( (string) $r['note'] ), 0, 190 ),
					)
				);
				++$made;
			}
		}
		return new WP_REST_Response( array( 'created' => $made ), 201 );
	}

	/**
	 * PUT /admin/sessions/{id}: capacity, status, staff, note. Capacity can't
	 * go below seats already booked.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_session( $r ) {
		$row = SW_DB::find( 'sessions', (int) $r['id'] );
		if ( ! $row ) {
			return SW_Catalog::not_found();
		}
		$data = array();
		if ( isset( $r['capacity'] ) ) {
			$booked = (int) SW_DB::value( 'SELECT COALESCE(SUM(quantity),0) FROM {bookings} WHERE session_id = %d AND ' . SW_Availability::active_sql(), array( $row['id'] ) );
			$cap    = max( 1, (int) $r['capacity'] );
			if ( $cap < $booked ) {
				/* translators: %d: seats booked */
				return new WP_Error( 'sw_capacity', sprintf( __( '%d seats are already booked.', 'slotwise' ), $booked ), array( 'status' => 400 ) );
			}
			$data['capacity'] = $cap;
		}
		if ( isset( $r['status'] ) ) {
			$data['status'] = 'cancelled' === $r['status'] ? 'cancelled' : 'active';
		}
		if ( isset( $r['staffId'] ) ) {
			$data['staff_id'] = (int) $r['staffId'];
		}
		if ( isset( $r['note'] ) ) {
			$data['note'] = mb_substr( sanitize_text_field( (string) $r['note'] ), 0, 190 );
		}
		if ( $data ) {
			SW_DB::update( 'sessions', $row['id'], $data );
		}
		$svc = SW_Catalog::service( (int) $row['service_id'] );
		return self::out( SW_Availability::session_left( $svc, (int) $row['id'], true ) );
	}

	/**
	 * DELETE /admin/sessions/{id}: only sessions without bookings.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_session( $r ) {
		if ( (int) SW_DB::value( 'SELECT COUNT(*) FROM {bookings} WHERE session_id = %d AND ' . SW_Availability::active_sql(), array( (int) $r['id'] ) ) ) {
			return new WP_Error( 'sw_has_bookings', __( 'This date has bookings. Cancel it instead, so guests can be told.', 'slotwise' ), array( 'status' => 400 ) );
		}
		return self::out( SW_DB::delete( 'sessions', array( 'id' => (int) $r['id'] ) ) ? array( 'deleted' => true ) : null );
	}

	// ---- Staff and time off -------------------------------------------

	/**
	 * GET /admin/staff.
	 *
	 * @return WP_REST_Response
	 */
	public static function staff() {
		return rest_ensure_response( SW_Catalog::staff() );
	}

	/**
	 * GET /admin/staff/{id}.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function staff_member( $r ) {
		return self::out( SW_Catalog::staff_member( (int) $r['id'] ) );
	}

	/**
	 * POST /admin/staff or PUT /admin/staff/{id}.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_staff( $r ) {
		$in = $r->get_params();
		unset( $in['id'] );
		return self::out( SW_Catalog::save_staff( $in, (int) $r['id'] ), $r['id'] ? 200 : 201 );
	}

	/**
	 * DELETE /admin/staff/{id}.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_staff( $r ) {
		return self::out( SW_Catalog::delete_staff( (int) $r['id'] ) );
	}

	/**
	 * GET /admin/time-off?staffId=&serviceId=: business closures by default.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response
	 */
	public static function time_off( $r ) {
		return rest_ensure_response( SW_Schedule::time_off_list( (int) $r['staffId'], (int) $r['serviceId'], SW_DB::add_days( SW_DB::today(), -30 ) ) );
	}

	/**
	 * POST /admin/time-off.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function add_time_off( $r ) {
		return self::out( SW_Schedule::add_time_off( $r->get_params() ), 201 );
	}

	/**
	 * DELETE /admin/time-off/{id}.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_time_off( $r ) {
		return self::out( SW_Schedule::delete_time_off( (int) $r['id'] ) ? array( 'deleted' => true ) : null );
	}

	// ---- Categories, locations, customers -----------------------------

	/**
	 * GET /admin/categories|locations.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response
	 */
	public static function terms( $r ) {
		return rest_ensure_response( SW_Catalog::terms( (string) $r['table'] ) );
	}

	/**
	 * POST|PUT /admin/categories|locations.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_term( $r ) {
		return self::out( SW_Catalog::save_term( (string) $r['table'], $r->get_params(), (int) $r['id'] ), $r['id'] ? 200 : 201 );
	}

	/**
	 * DELETE /admin/categories|locations/{id}.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_term( $r ) {
		return self::out( SW_Catalog::delete_term( (string) $r['table'], (int) $r['id'] ) ? array( 'deleted' => true ) : null );
	}

	/**
	 * GET /admin/customers?search=.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response
	 */
	public static function customers( $r ) {
		return rest_ensure_response( SW_Bookings::customers( (string) $r['search'], (int) ( $r['limit'] ? $r['limit'] : 50 ) ) );
	}

	// ---- Pricing and payments -----------------------------------------

	/**
	 * POST /admin/bookings/{id}/payment: money received on the spot (or a correction).
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function record_payment( $r ) {
		$method = in_array( $r['method'], array( 'on_site', 'manual' ), true ) ? $r['method'] : 'on_site';
		$row    = SW_Payments::record( (int) $r['id'], (float) $r['amount'], $method );
		return self::out( is_wp_error( $row ) ? $row : self::full( $row ) );
	}

	/**
	 * GET /admin/coupons.
	 *
	 * @return WP_REST_Response
	 */
	public static function coupons() {
		return rest_ensure_response( SW_Pricing::coupons() );
	}

	/**
	 * POST|PUT /admin/coupons.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_coupon( $r ) {
		return self::out( SW_Pricing::save_coupon( $r->get_params(), (int) $r['id'] ), $r['id'] ? 200 : 201 );
	}

	/**
	 * DELETE /admin/coupons/{id}. Used coupons are switched off instead.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_coupon( $r ) {
		$id = (int) $r['id'];
		if ( ! SW_DB::find( 'coupons', $id ) ) {
			return SW_Catalog::not_found();
		}
		if ( (int) SW_DB::value( 'SELECT COUNT(*) FROM {bookings} WHERE coupon_id = %d', array( $id ) ) ) {
			SW_DB::update( 'coupons', $id, array( 'active' => 0 ) );
			return rest_ensure_response( array( 'deleted' => false, 'disabled' => true ) );
		}
		SW_DB::delete( 'coupons', array( 'id' => $id ) );
		return rest_ensure_response( array( 'deleted' => true, 'disabled' => false ) );
	}

	/**
	 * GET /admin/price-rules.
	 *
	 * @return WP_REST_Response
	 */
	public static function rules() {
		return rest_ensure_response( SW_Pricing::rules() );
	}

	/**
	 * POST|PUT /admin/price-rules.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_rule( $r ) {
		return self::out( SW_Pricing::save_rule( $r->get_params(), (int) $r['id'] ), $r['id'] ? 200 : 201 );
	}

	/**
	 * DELETE /admin/price-rules/{id}.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_rule( $r ) {
		return self::out( SW_DB::delete( 'price_rules', array( 'id' => (int) $r['id'] ) ) ? array( 'deleted' => true ) : null );
	}

	/**
	 * POST /admin/quote: price for a staff booking (no notice or window).
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function quote( $r ) {
		$svc = SW_Catalog::service( (int) $r['serviceId'] );
		if ( ! $svc ) {
			return SW_Catalog::not_found();
		}
		$plan = SW_Bookings::resolve( $svc, $r->get_params(), true, (int) $r['ignore'] );
		return is_wp_error( $plan ) ? $plan : rest_ensure_response( SW_Pricing::quote( $svc, $plan, SW_Bookings::extras_input( $r['extras'] ?? array() ), (string) $r['coupon'] ) );
	}

	// ---- Settings ------------------------------------------------------

	/**
	 * GET /admin/settings.
	 *
	 * @return WP_REST_Response
	 */
	public static function settings() {
		return rest_ensure_response(
			array(
				'settings'    => SW_Settings::all(),
				'bookingPage'    => SW_Frontend::page_url(),
				'siteName'       => get_bloginfo( 'name' ),
				'hasWooCommerce' => SW_Payments::has_woocommerce(),
				'accountPage'    => SW_Frontend::account_page_url(),
			)
		);
	}

	/**
	 * PUT /admin/settings.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_settings( $r ) {
		$saved = SW_Settings::update( $r->get_params() );
		return is_wp_error( $saved ) ? $saved : self::settings();
	}

	/**
	 * GET /admin/business-hours: weekly hours and closures.
	 *
	 * @return WP_REST_Response
	 */
	public static function business_hours() {
		return rest_ensure_response(
			array(
				'week'     => (object) SW_Schedule::week( 'business', 0 ),
				'closures' => SW_Schedule::time_off_list( 0, 0, SW_DB::add_days( SW_DB::today(), -30 ) ),
			)
		);
	}

	/**
	 * PUT /admin/business-hours.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_business_hours( $r ) {
		$saved = SW_Schedule::save_week( 'business', 0, (array) $r['week'] );
		return is_wp_error( $saved ) ? $saved : self::business_hours();
	}

	// ------------------------------------------------------------------
	// Emails
	// ------------------------------------------------------------------

	/**
	 * GET /admin/emails: templates and the placeholders they can use.
	 *
	 * @return WP_REST_Response
	 */
	public static function emails() {
		return rest_ensure_response(
			array(
				'templates'    => array_values( SW_Templates::all() ),
				'placeholders' => SW_Templates::placeholders(),
				'sendTo'       => SW_Notify::business_email(),
			)
		);
	}

	/**
	 * PUT /admin/emails/{key}.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_email( $r ) {
		return self::out( SW_Templates::save( str_replace( '-', ':', (string) $r['key'] ), array_intersect_key( $r->get_params(), array_flip( array( 'subject', 'body', 'enabled' ) ) ) ) );
	}

	/**
	 * DELETE /admin/emails/{key}: back to the default wording.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function reset_email( $r ) {
		return self::out( SW_Templates::reset( str_replace( '-', ':', (string) $r['key'] ) ) );
	}

	/**
	 * Subject and HTML of a (possibly unsaved) template, filled with the
	 * latest booking or sample values.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return array|WP_Error [ subject, html ]
	 */
	private static function render_email( $r ) {
		$tpl = SW_Templates::get( str_replace( '-', ':', (string) $r['key'] ) );
		if ( ! $tpl ) {
			return SW_Catalog::not_found();
		}
		$subject = isset( $r['subject'] ) && '' !== trim( (string) $r['subject'] ) ? sanitize_text_field( (string) $r['subject'] ) : $tpl['subject'];
		$body    = isset( $r['body'] ) && '' !== trim( (string) $r['body'] ) ? sanitize_textarea_field( (string) $r['body'] ) : $tpl['body'];
		$latest  = SW_DB::rows( "SELECT * FROM {bookings} WHERE customer_id > 0 ORDER BY id DESC LIMIT 1" );
		$link    = SW_Frontend::page_url();
		if ( $latest ) {
			$row  = $latest[0];
			$vars = SW_Notify::vars( SW_Bookings::format( $row ), $row, $tpl['audience'] );
			$link = 'team' === $tpl['audience'] ? SW_Admin::url( 'bookings/' . $row['id'] ) : SW_Frontend::booking_url( $row );
		} else {
			$vars = array(
				'first_name'    => 'Ana',
				'customer_name' => 'Ana Jović',
				'service'       => __( 'Haircut', 'slotwise' ),
				'date'          => date_i18n( get_option( 'date_format' ), strtotime( SW_DB::add_days( SW_DB::today(), 3 ) ) ),
				'time'          => '10:00',
				'ref'           => 'SW-ABC234',
				'business_name' => SW_Notify::business_name(),
				'details'       => '',
			);
			$vars['when'] = $vars['date'] . ', 10:00–11:00';
		}
		$vars += array(
			'old_when'     => $vars['when'] ?? '',
			'account_link' => SW_Frontend::account_page_url(),
		);
		if ( '' === ( $vars['reason_line'] ?? '' ) ) {
			$vars['reason_line'] = __( 'Reason:', 'slotwise' ) . ' ' . __( 'Something came up at work.', 'slotwise' );
		}
		list( $subject, $html ) = SW_Templates::render( $subject, $body, $vars );
		return array( $subject, SW_Notify::wrap( $html, $link, $tpl['button'] ) );
	}

	/**
	 * POST /admin/emails/{key}/preview { subject, body }.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function preview_email( $r ) {
		$out = self::render_email( $r );
		return is_wp_error( $out ) ? $out : rest_ensure_response(
			array(
				'subject' => $out[0],
				'html'    => $out[1],
			)
		);
	}

	/**
	 * POST /admin/emails/{key}/test: sends the preview to the business email.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function test_email( $r ) {
		$out = self::render_email( $r );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		$to   = SW_Notify::business_email();
		$sent = (bool) wp_mail( $to, '[' . __( 'Test', 'slotwise' ) . '] ' . $out[0], $out[1], array( 'Content-Type: text/html; charset=UTF-8' ) );
		return $sent
			? rest_ensure_response( array( 'sent' => true, 'to' => $to ) )
			: new WP_Error( 'sw_mail', __( 'WordPress could not send the email. Check your site’s email settings or an SMTP plugin.', 'slotwise' ), array( 'status' => 500 ) );
	}

	/**
	 * GET /admin/messages: recently sent emails.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response
	 */
	public static function messages( $r ) {
		return rest_ensure_response( SW_Notify::history( (int) $r['booking'], 200 ) );
	}

	// ------------------------------------------------------------------
	// Waiting list
	// ------------------------------------------------------------------

	/**
	 * GET /admin/waitlist?status=&service=.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response
	 */
	public static function waitlist( $r ) {
		return rest_ensure_response(
			SW_Waitlist::query(
				array(
					'status'  => (string) ( $r['status'] ?? 'open' ),
					'service' => (int) $r['service'],
				)
			)
		);
	}

	/**
	 * DELETE /admin/waitlist/{id}.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function remove_waitlist( $r ) {
		return self::out( SW_Waitlist::remove( (int) $r['id'] ) );
	}

	/**
	 * POST /admin/waitlist/{id}/notify: tell this person now.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function notify_waitlist( $r ) {
		$row = SW_DB::find( 'waitlist', (int) $r['id'] );
		return self::out( $row ? SW_Waitlist::format( SW_Waitlist::notify( $row ) ) : null );
	}

	// ------------------------------------------------------------------
	// Integrations
	// ------------------------------------------------------------------

	/**
	 * GET /admin/integrations: feeds, webhooks and Google Calendar.
	 *
	 * @return WP_REST_Response
	 */
	public static function integrations() {
		return rest_ensure_response(
			array(
				'feeds'    => SW_Feeds::all(),
				'webhooks' => SW_Webhooks::all(),
				'events'   => SW_Webhooks::events(),
				'log'      => array_slice( SW_Webhooks::log(), 0, 20 ),
				'google'   => SW_Google::status(),
			)
		);
	}

	/**
	 * POST /admin/feeds/reset { scope }: a new secret link.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function reset_feed( $r ) {
		$scope = (string) $r['scope'];
		if ( ! in_array( $scope, array_column( SW_Feeds::all(), 'scope' ), true ) ) {
			return SW_Catalog::not_found();
		}
		SW_Feeds::reset( $scope );
		return rest_ensure_response( SW_Feeds::all() );
	}

	/**
	 * PUT /admin/webhooks { webhooks }.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_webhooks( $r ) {
		return self::out( SW_Webhooks::save( (array) $r['webhooks'] ) );
	}

	/**
	 * POST /admin/webhooks/{id}/test.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function test_webhook( $r ) {
		return self::out( SW_Webhooks::test( (string) $r['id'] ) );
	}

	/**
	 * PUT /admin/google { clientId, clientSecret }.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_google( $r ) {
		return self::out( SW_Google::save_client( $r->get_params() ) );
	}

	/**
	 * PUT /admin/google/{key} { calendar, calendarName, blockBusy }.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_google( $r ) {
		$out = SW_Google::update( str_replace( '-', ':', (string) $r['key'] ), $r->get_params() );
		if ( ! is_wp_error( $out ) ) {
			SW_Google::backfill( str_replace( '-', ':', (string) $r['key'] ) );
		}
		return self::out( $out );
	}

	/**
	 * DELETE /admin/google/{key}.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response
	 */
	public static function disconnect_google( $r ) {
		return rest_ensure_response( SW_Google::disconnect( str_replace( '-', ':', (string) $r['key'] ) ) );
	}

	/**
	 * GET /admin/google/{key}/calendars.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function google_calendars( $r ) {
		return self::out( SW_Google::calendars( str_replace( '-', ':', (string) $r['key'] ) ) );
	}

	/**
	 * POST /admin/google/sync: read busy times now and add upcoming bookings
	 * that are not in Google yet.
	 *
	 * @return WP_REST_Response
	 */
	public static function sync_google() {
		$read   = SW_Google::refresh_busy();
		$pushed = SW_Google::backfill();
		return rest_ensure_response(
			array(
				'calendars' => $read,
				'pushed'    => $pushed,
				'google'    => SW_Google::status(),
			)
		);
	}

	/**
	 * GET /admin/export/bookings?from&to&status&service | /admin/export/customers.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response
	 */
	public static function export( $r ) {
		$what = (string) $r['what'];
		$csv  = 'customers' === $what ? SW_Feeds::customers_csv() : SW_Feeds::bookings_csv( $r->get_params() );
		return rest_ensure_response(
			array(
				'filename' => 'slotwise-' . $what . '-' . SW_DB::today() . '.csv',
				'csv'      => $csv,
			)
		);
	}
}
