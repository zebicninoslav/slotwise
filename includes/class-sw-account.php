<?php
/**
 * Customer self-service: cancelling and moving a booking online, and the
 * "My bookings" page reached with an emailed link or a WordPress login.
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Account.
 */
class SW_Account {

	const LINK_DAYS = 90;

	/**
	 * What the customer may still do with a booking, and until when.
	 *
	 * @param array $row Booking row.
	 * @return array canCancel, cancelUntil, canReschedule, rescheduleUntil, reschedulesLeft
	 */
	public static function rules( array $row ) {
		$s        = SW_Settings::all();
		$active   = in_array( $row['status'], SW_Bookings::ACTIVE, true );
		$awaiting = 'woocommerce' === $row['payment_method'] && 'unpaid' === $row['payment_status'];
		$now      = SW_DB::now();
		$until    = fn( $hours ) => ( new DateTimeImmutable( $row['start_at'] ) )->modify( '-' . (int) $hours . ' hours' )->format( 'Y-m-d H:i:s' );

		$cancel_until = $until( $s['cancelHours'] );
		$move_until   = $until( $s['rescheduleHours'] );
		$left         = $s['rescheduleLimit'] ? max( 0, $s['rescheduleLimit'] - (int) $row['reschedules'] ) : null;
		$can_move     = $s['customerReschedule'] && $active && ! $awaiting && $now < $move_until && ( null === $left || $left > 0 ) && SW_Catalog::service( (int) $row['service_id'], true );
		return array(
			'canCancel'       => $s['customerCancel'] && $active && $now < $cancel_until,
			'cancelUntil'     => $s['customerCancel'] && $active ? $cancel_until : null,
			'canReschedule'   => (bool) $can_move,
			'rescheduleUntil' => $s['customerReschedule'] && $active && ! $awaiting ? $move_until : null,
			'reschedulesLeft' => $left,
		);
	}

	/**
	 * The customer cancels.
	 *
	 * @param array  $row    Booking row.
	 * @param string $reason Optional reason.
	 * @return array|WP_Error New row.
	 */
	public static function cancel( array $row, $reason = '' ) {
		if ( ! self::rules( $row )['canCancel'] ) {
			return self::too_late( $row, __( 'This booking can no longer be cancelled online. Please contact us.', 'slotwise' ) );
		}
		SW_DB::update( 'bookings', $row['id'], array( 'cancel_reason' => mb_substr( sanitize_textarea_field( (string) $reason ), 0, 255 ) ) );
		return SW_Bookings::set_status( (int) $row['id'], 'cancelled', 'customer' );
	}

	/**
	 * The customer moves the booking.
	 *
	 * @param array $row Booking row.
	 * @param array $in  New time or dates.
	 * @return array|WP_Error New row.
	 */
	public static function reschedule( array $row, array $in ) {
		if ( ! self::rules( $row )['canReschedule'] ) {
			return self::too_late( $row, __( 'This booking can no longer be changed online. Please contact us.', 'slotwise' ) );
		}
		return SW_Bookings::reschedule( (int) $row['id'], $in );
	}

	/**
	 * Error for a change that is not allowed (any more).
	 *
	 * @param array  $row Booking row.
	 * @param string $msg Message.
	 * @return WP_Error
	 */
	private static function too_late( array $row, $msg ) {
		if ( ! in_array( $row['status'], SW_Bookings::ACTIVE, true ) ) {
			$msg = __( 'This booking is no longer active.', 'slotwise' );
		}
		return new WP_Error( 'sw_too_late', $msg, array( 'status' => 403 ) );
	}

	// ------------------------------------------------------------------
	// My bookings
	// ------------------------------------------------------------------

	/**
	 * The customer's private "My bookings" link. The key is reused while it
	 * is valid and lasts LINK_DAYS from the latest email.
	 *
	 * @param int $customer_id Customer.
	 * @return string
	 */
	public static function account_url( $customer_id ) {
		$c = SW_DB::find( 'customers', (int) $customer_id );
		if ( ! $c ) {
			return SW_Frontend::account_page_url();
		}
		$token = $c['access_token'];
		if ( '' === $token || ! $c['access_expires'] || $c['access_expires'] < SW_DB::now() ) {
			$token = wp_generate_password( 32, false );
		}
		SW_DB::update(
			'customers',
			$c['id'],
			array(
				'access_token'   => $token,
				'access_expires' => SW_DB::now( '+' . self::LINK_DAYS . ' days' ),
			)
		);
		return add_query_arg(
			array(
				'customer' => (int) $c['id'],
				'key'      => rawurlencode( $token ),
			),
			SW_Frontend::account_page_url()
		);
	}

	/**
	 * Emails the "My bookings" link to an address that has booked before.
	 * Says nothing about whether the address is known.
	 *
	 * @param string $email Email.
	 * @return true|WP_Error
	 */
	public static function send_link( $email ) {
		$email = sanitize_email( (string) $email );
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'sw_email', __( 'Please enter a valid email address.', 'slotwise' ), array( 'status' => 400, 'field' => 'email' ) );
		}
		$key = 'sw_link_' . md5( strtolower( $email ) );
		if ( get_transient( $key ) ) {
			return true; // One email per address every few minutes.
		}
		set_transient( $key, 1, 5 * MINUTE_IN_SECONDS );
		$rows = SW_DB::rows( 'SELECT * FROM {customers} WHERE email = %s ORDER BY id ASC LIMIT 1', array( $email ) );
		if ( ! $rows ) {
			return true;
		}
		$c    = $rows[0];
		$tpl  = SW_Templates::get( 'account_link' );
		$vars = array(
			'first_name'     => (string) strtok( $c['name'], ' ' ),
			'customer_name'  => $c['name'],
			'customer_email' => $c['email'],
			'business_name'  => SW_Notify::business_name(),
		);
		SW_Notify::send_template( $tpl, array( $c['email'] ), $vars, self::account_url( (int) $c['id'] ), 0 );
		return true;
	}

	/**
	 * Customer records the request may see: from a valid link, or the
	 * logged-in user's email.
	 *
	 * @param int    $customer_id From the link.
	 * @param string $key         From the link.
	 * @return array|null Customer IDs (first is the main record).
	 */
	public static function authorise( $customer_id, $key ) {
		$email = '';
		$main  = null;
		if ( $customer_id && is_string( $key ) && '' !== $key ) {
			$c = SW_DB::find( 'customers', (int) $customer_id );
			if ( $c && '' !== $c['access_token'] && hash_equals( $c['access_token'], $key ) && $c['access_expires'] && $c['access_expires'] > SW_DB::now() ) {
				$main  = $c;
				$email = $c['email'];
			}
		}
		if ( ! $main && function_exists( 'wp_get_current_user' ) && is_user_logged_in() && wp_get_current_user()->ID > 0 ) {
			$user  = wp_get_current_user();
			$email = $user && $user->user_email ? $user->user_email : '';
			$rows  = SW_DB::rows( 'SELECT * FROM {customers} WHERE user_id = %d OR ( email <> %s AND email = %s ) ORDER BY id ASC', array( (int) $user->ID, '', $email ) );
			$main  = $rows ? $rows[0] : null;
		}
		if ( ! $main ) {
			return null;
		}
		$ids = array( (int) $main['id'] );
		if ( '' !== $email ) {
			foreach ( SW_DB::rows( 'SELECT id FROM {customers} WHERE email = %s', array( $email ) ) as $r ) {
				$ids[] = (int) $r['id'];
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Everything for the "My bookings" page.
	 *
	 * @param array $ids Customer IDs.
	 * @return array
	 */
	public static function overview( array $ids ) {
		$c    = SW_DB::find( 'customers', $ids[0] );
		$rows = SW_DB::rows( 'SELECT * FROM {bookings} WHERE customer_id IN (' . SW_DB::in( $ids ) . ') ORDER BY start_at DESC LIMIT 200', $ids );
		$now  = SW_DB::now();
		$up   = array();
		$past = array();
		foreach ( $rows as $row ) {
			$b        = SW_Bookings::format( $row, false );
			$b['url'] = SW_Frontend::booking_url( $row );
			$b       += self::rules( $row );
			if ( $row['end_at'] > $now && in_array( $row['status'], SW_Bookings::ACTIVE, true ) ) {
				$up[] = $b;
			} else {
				$past[] = $b;
			}
		}
		return array(
			'customer' => array(
				'name'  => $c['name'],
				'email' => $c['email'],
			),
			'upcoming' => array_reverse( $up ),
			'past'     => $past,
			'waitlist' => SW_Waitlist::for_customers( $ids ),
			'bookUrl'  => SW_Frontend::page_url(),
		);
	}
}
