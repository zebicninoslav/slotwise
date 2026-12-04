<?php
/**
 * Public REST API (slotwise/v1): what guests need to book.
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Public REST.
 */
class SW_Rest {

	const NS = 'slotwise/v1';

	/**
	 * Routes.
	 */
	public static function register() {
		$open = '__return_true';
		foreach (
			array(
				array( '/catalog', 'GET', 'catalog' ),
				array( '/availability', 'GET', 'availability' ),
				array( '/slots', 'GET', 'slots' ),
				array( '/bookings', 'POST', 'book' ),
				array( '/bookings/view', 'GET', 'view' ),
				array( '/bookings/pay', 'POST', 'pay' ),
				array( '/quote', 'POST', 'quote' ),
			) as $r
		) {
			register_rest_route(
				self::NS,
				$r[0],
				array(
					'methods'             => $r[1],
					'callback'            => array( __CLASS__, $r[2] ),
					'permission_callback' => $open,
				)
			);
		}
	}

	/**
	 * GET /catalog: services, categories, staff and form fields for the widget.
	 *
	 * @return WP_REST_Response
	 */
	public static function catalog() {
		$services = array_map(
			function ( $s ) {
				$s['online'] = SW_Payments::online_for( $s );
				unset( $s['approval'], $s['status'], $s['position'], $s['imageId'], $s['payment'] );
				$s['staff'] = 'appointment' === $s['type'] ? $s['staff'] : array();
				return $s;
			},
			SW_Catalog::services( true )
		);
		$used_staff = array_unique( array_merge( array(), ...array_map( fn( $s ) => $s['staff'], $services ) ) );
		$staff      = array_values(
			array_map(
				fn( $s ) => array_intersect_key( $s, array_flip( array( 'id', 'name', 'color', 'image', 'bio' ) ) ),
				array_filter( SW_Catalog::staff( true ), fn( $s ) => in_array( $s['id'], $used_staff, true ) )
			)
		);
		$settings = SW_Settings::all();
		return rest_ensure_response(
			array(
				'services'   => $services,
				'categories' => SW_Catalog::terms( 'categories' ),
				'locations'  => SW_Catalog::terms( 'locations' ),
				'staff'      => $staff,
				'fields'     => array_map( fn( $f ) => $f, $settings['fields'] ),
				'settings'   => array(
					'currency'      => $settings['currency'],
					'chooseStaff'   => $settings['chooseStaff'],
					'phoneRequired' => $settings['phoneRequired'],
					'timeFormat'    => $settings['timeFormat'],
					'weekStart'     => $settings['weekStart'],
				),
				'today'      => SW_DB::today(),
			)
		);
	}

	/**
	 * Valid Y-m or this month.
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	public static function month( $v ) {
		return is_string( $v ) && preg_match( '/^20\d\d-(0[1-9]|1[0-2])$/', $v ) ? $v : substr( SW_DB::today(), 0, 7 );
	}

	/**
	 * Active service or 404.
	 *
	 * @param mixed $id ID.
	 * @return array|WP_Error
	 */
	private static function service( $id ) {
		$svc = SW_Catalog::service( (int) $id, true );
		return $svc ? $svc : new WP_Error( 'sw_service', __( 'This service is not available.', 'slotwise' ), array( 'status' => 404 ) );
	}

	/**
	 * GET /availability?service=&month=&staff=&quantity=.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function availability( $r ) {
		$svc = self::service( $r['service'] );
		if ( is_wp_error( $svc ) ) {
			return $svc;
		}
		$month = self::month( $r['month'] );
		$res   = rest_ensure_response(
			array(
				'month' => $month,
				'days'  => SW_Availability::month( $svc, $month, (int) $r['staff'], max( 1, (int) $r['quantity'] ) ),
			)
		);
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/**
	 * GET /slots?service=&date=&staff=&quantity=: start times for a day.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function slots( $r ) {
		$svc = self::service( $r['service'] );
		if ( is_wp_error( $svc ) ) {
			return $svc;
		}
		$date = SW_DB::date( (string) $r['date'] );
		if ( ! $date || 'appointment' !== $svc['type'] ) {
			return new WP_Error( 'sw_date', __( 'Please choose a date.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$slots = SW_Availability::slots( $svc, $date, (int) $r['staff'], max( 1, (int) $r['quantity'] ) );
		$res   = rest_ensure_response(
			array(
				'date'  => $date,
				'slots' => array_map(
					fn( $s ) => array(
						'time'  => $s['time'],
						'staff' => $s['staff'],
						'left'  => $s['left'],
					),
					$slots
				),
			)
		);
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}

	/**
	 * POST /bookings.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function book( $r ) {
		if ( '' !== (string) $r['website'] ) {
			return new WP_Error( 'sw_spam', __( 'Your booking could not be sent.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'sw_rl_' . md5( $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= (int) apply_filters( 'slotwise_rate_limit', 10 ) ) {
			return new WP_Error( 'sw_slow', __( 'Too many attempts. Please wait a few minutes and try again.', 'slotwise' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );

		$params = $r->get_params();
		unset( $params['status'], $params['internalNote'], $params['customerId'] );
		$row = SW_Bookings::create( $params );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$pay_url = null;
		if ( 'woocommerce' === $row['payment_method'] && 'unpaid' === $row['payment_status'] ) {
			$pay_url = SW_Payments::start( $row );
			if ( is_wp_error( $pay_url ) ) {
				SW_Bookings::set_status( (int) $row['id'], 'cancelled', 'payment_failed' );
				return $pay_url;
			}
		}
		$out = apply_filters(
			'slotwise_booking_response',
			array(
				'booking' => SW_Bookings::format( $row, false ),
				'token'   => $row['token'],
				'url'     => SW_Frontend::booking_url( $row ),
				'payUrl'  => $pay_url,
			),
			$row
		);
		return new WP_REST_Response( $out, 201 );
	}

	/**
	 * GET /bookings/view?ref=&key=.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function view( $r ) {
		$row = SW_Bookings::by_token( (string) $r['ref'], (string) $r['key'] );
		if ( ! $row ) {
			return new WP_Error( 'sw_not_found', __( 'We could not find this booking. Please use the link from your email.', 'slotwise' ), array( 'status' => 404 ) );
		}
		$out           = SW_Bookings::format( $row, false );
		$out['canPay'] = ! is_wp_error( SW_Payments::pay_url( $row ) );
		return rest_ensure_response( apply_filters( 'slotwise_booking_view', $out, $row ) );
	}

	/**
	 * POST /bookings/pay?ref=&key=: back to the payment page.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function pay( $r ) {
		$row = SW_Bookings::by_token( (string) $r['ref'], (string) $r['key'] );
		if ( ! $row ) {
			return new WP_Error( 'sw_not_found', __( 'We could not find this booking.', 'slotwise' ), array( 'status' => 404 ) );
		}
		$url = SW_Payments::pay_url( $row );
		return is_wp_error( $url ) ? $url : rest_ensure_response( array( 'payUrl' => $url ) );
	}

	/**
	 * POST /quote: the price breakdown for a choice, before booking.
	 * An invalid coupon does not fail the quote; it comes back as couponError.
	 *
	 * @param WP_REST_Request $r Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function quote( $r ) {
		$svc = self::service( $r['serviceId'] );
		if ( is_wp_error( $svc ) ) {
			return $svc;
		}
		$plan = SW_Bookings::resolve( $svc, $r->get_params() );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		return rest_ensure_response( SW_Pricing::quote( $svc, $plan, SW_Bookings::extras_input( $r['extras'] ?? array() ), (string) $r['coupon'] ) );
	}
}
