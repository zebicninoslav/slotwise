<?php
/**
 * Webhooks: booking events sent as signed JSON to Zapier, Make, n8n or
 * your own server. Deliveries run in the background and are retried.
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Webhooks.
 */
class SW_Webhooks {

	const OPTION = 'slotwise_webhooks';
	const LOG    = 'slotwise_webhook_log';

	/**
	 * Retry delays in seconds after a failed delivery.
	 */
	const RETRY = array( 60, 600, 3600 );

	/**
	 * Events you can subscribe to.
	 *
	 * @return array name => description
	 */
	public static function events() {
		return array(
			'booking.created'   => __( 'New booking', 'slotwise' ),
			'booking.confirmed' => __( 'Booking confirmed', 'slotwise' ),
			'booking.cancelled' => __( 'Booking cancelled or declined', 'slotwise' ),
			'booking.moved'     => __( 'Booking moved to another time', 'slotwise' ),
			'booking.paid'      => __( 'Payment received', 'slotwise' ),
			'waitlist.joined'   => __( 'Someone joined a waiting list', 'slotwise' ),
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'slotwise_booking_created', fn( $row ) => self::booking( 'booking.created', $row ), 30 );
		add_action(
			'slotwise_booking_status',
			function ( $row, $old ) {
				if ( 'approved' === $row['status'] && 'approved' !== $old ) {
					self::booking( 'booking.confirmed', $row );
				} elseif ( in_array( $row['status'], array( 'cancelled', 'rejected' ), true ) && in_array( $old, SW_Bookings::ACTIVE, true ) ) {
					self::booking( 'booking.cancelled', $row );
				}
			},
			30,
			2
		);
		add_action( 'slotwise_booking_moved', fn( $row ) => self::booking( 'booking.moved', $row ), 30 );
		add_action( 'slotwise_booking_rescheduled', fn( $row ) => self::booking( 'booking.moved', $row ), 30 );
		add_action( 'slotwise_booking_paid', fn( $row ) => self::booking( 'booking.paid', $row ), 30 );
		add_action( 'slotwise_waitlist_joined', fn( $row ) => self::dispatch( 'waitlist.joined', array( 'waitlist' => SW_Waitlist::format( $row ) ) ), 30 );
		add_action( 'slotwise_webhook_send', array( __CLASS__, 'deliver' ), 10, 4 );
	}

	/**
	 * Saved webhooks.
	 *
	 * @return array
	 */
	public static function all() {
		$list = get_option( self::OPTION, array() );
		return is_array( $list ) ? array_values( $list ) : array();
	}

	/**
	 * Saves the list.
	 *
	 * @param array $in Webhooks: url, events, active, (id, secret).
	 * @return array|WP_Error
	 */
	public static function save( array $in ) {
		$old  = array_column( self::all(), null, 'id' );
		$out  = array();
		$keys = array_keys( self::events() );
		foreach ( array_values( $in ) as $i => $h ) {
			$url = esc_url_raw( trim( (string) ( $h['url'] ?? '' ) ) );
			if ( ! preg_match( '~^https?://[^/\s]+~i', $url ) ) {
				return new WP_Error( 'sw_url', __( 'Each webhook needs a full address starting with https://', 'slotwise' ), array( 'status' => 400, 'field' => 'url', 'index' => $i ) );
			}
			$events = array_values( array_intersect( $keys, (array) ( $h['events'] ?? array() ) ) );
			if ( ! $events ) {
				return new WP_Error( 'sw_events', __( 'Choose at least one event for each webhook.', 'slotwise' ), array( 'status' => 400, 'field' => 'events', 'index' => $i ) );
			}
			$id    = isset( $h['id'], $old[ $h['id'] ] ) ? $h['id'] : 'wh_' . strtolower( wp_generate_password( 10, false ) );
			$prev  = $old[ $id ] ?? array();
			$out[] = array(
				'id'         => $id,
				'url'        => $url,
				'events'     => $events,
				'active'     => ! isset( $h['active'] ) || (bool) $h['active'],
				'secret'     => $prev['secret'] ?? wp_generate_password( 32, false ),
				'lastStatus' => $prev['lastStatus'] ?? null,
				'lastAt'     => $prev['lastAt'] ?? null,
			);
		}
		update_option( self::OPTION, $out );
		return $out;
	}

	/**
	 * Sends a booking event.
	 *
	 * @param string $event Event.
	 * @param array  $row   Booking row.
	 */
	public static function booking( $event, array $row ) {
		if ( ! self::all() ) {
			return;
		}
		self::dispatch( $event, array( 'booking' => SW_Bookings::format( SW_DB::find( 'bookings', $row['id'] ) ?? $row ) ) );
	}

	/**
	 * Queues an event for every webhook that wants it.
	 *
	 * @param string $event Event.
	 * @param array  $data  Data.
	 * @return int Webhooks queued.
	 */
	public static function dispatch( $event, array $data ) {
		$payload = array(
			'event'  => $event,
			'sentAt' => gmdate( 'c' ),
			'site'   => home_url( '/' ),
		) + $data;
		$n       = 0;
		foreach ( self::all() as $h ) {
			if ( $h['active'] && in_array( $event, $h['events'], true ) ) {
				wp_schedule_single_event( time(), 'slotwise_webhook_send', array( $h['id'], $event, $payload, 1 ) );
				++$n;
			}
		}
		return $n;
	}

	/**
	 * Sends one delivery; schedules a retry when it fails.
	 *
	 * @param string $id      Webhook.
	 * @param string $event   Event.
	 * @param array  $payload Payload.
	 * @param int    $attempt Attempt (1…4).
	 * @return array status, ok, error
	 */
	public static function deliver( $id, $event, $payload, $attempt = 1 ) {
		$hook = array_column( self::all(), null, 'id' )[ $id ] ?? null;
		if ( ! $hook ) {
			return array( 'ok' => false, 'status' => 0, 'error' => 'gone' );
		}
		$body = wp_json_encode( $payload );
		$res  = wp_remote_post(
			$hook['url'],
			array(
				'timeout'     => 8,
				'redirection' => 2,
				'headers'     => array(
					'Content-Type'        => 'application/json',
					'User-Agent'          => 'Slotwise/' . SLOTWISE_VERSION,
					'X-Slotwise-Event'    => $event,
					'X-Slotwise-Delivery' => $id . '-' . substr( md5( $body ), 0, 12 ),
					'X-Slotwise-Signature' => 'sha256=' . hash_hmac( 'sha256', $body, $hook['secret'] ),
				),
				'body'        => $body,
			)
		);
		$status = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		$ok     = $status >= 200 && $status < 300;
		$error  = is_wp_error( $res ) ? $res->get_error_message() : ( $ok ? '' : 'HTTP ' . $status );
		if ( ! $ok && 'ping' !== $event && $attempt <= count( self::RETRY ) ) {
			wp_schedule_single_event( time() + self::RETRY[ $attempt - 1 ], 'slotwise_webhook_send', array( $id, $event, $payload, $attempt + 1 ) );
		}
		self::record( $id, $event, $status, $ok, $error, $attempt );
		return array(
			'ok'     => $ok,
			'status' => $status,
			'error'  => $error,
		);
	}

	/**
	 * Sends a test event straight away.
	 *
	 * @param string $id Webhook.
	 * @return array|WP_Error
	 */
	public static function test( $id ) {
		$hook = array_column( self::all(), null, 'id' )[ $id ] ?? null;
		if ( ! $hook ) {
			return SW_Catalog::not_found();
		}
		$latest = SW_DB::rows( 'SELECT * FROM {bookings} ORDER BY id DESC LIMIT 1' );
		return self::deliver(
			$id,
			'ping',
			array(
				'event'   => 'ping',
				'sentAt'  => gmdate( 'c' ),
				'site'    => home_url( '/' ),
				'test'    => true,
				'booking' => $latest ? SW_Bookings::format( $latest[0] ) : null,
			)
		);
	}

	/**
	 * Remembers the latest result per webhook and a short log.
	 *
	 * @param string $id      Webhook.
	 * @param string $event   Event.
	 * @param int    $status  HTTP status (0 = no answer).
	 * @param bool   $ok      Success.
	 * @param string $error   Error.
	 * @param int    $attempt Attempt.
	 */
	private static function record( $id, $event, $status, $ok, $error, $attempt ) {
		$list = self::all();
		foreach ( $list as &$h ) {
			if ( $h['id'] === $id ) {
				$h['lastStatus'] = $ok ? 'ok' : ( $error ? $error : 'failed' );
				$h['lastAt']     = SW_DB::now();
			}
		}
		unset( $h );
		update_option( self::OPTION, $list );
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'id'      => $id,
				'event'   => $event,
				'status'  => $status,
				'ok'      => $ok,
				'error'   => $error,
				'attempt' => $attempt,
				'at'      => SW_DB::now(),
			)
		);
		update_option( self::LOG, array_slice( $log, 0, 50 ), false );
	}

	/**
	 * Recent deliveries.
	 *
	 * @return array
	 */
	public static function log() {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? $log : array();
	}
}
