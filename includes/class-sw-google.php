<?php
/**
 * Two-way Google Calendar sync with the site owner's own Google Cloud
 * OAuth client (no shared keys): bookings are written to the staff
 * member's (or the business) calendar, and busy times from their calendar
 * block online booking.
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Google Calendar.
 */
class SW_Google {

	const OPTION = 'slotwise_google';
	const BUSY   = 'slotwise_google_busy';
	const API    = 'https://www.googleapis.com/calendar/v3';
	const TOKEN  = 'https://oauth2.googleapis.com/token';
	const DAYS   = 120;

	/**
	 * Hooks.
	 */
	public static function init() {
		foreach ( array( 'slotwise_booking_created', 'slotwise_booking_moved', 'slotwise_booking_paid' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'queue' ), 40 );
		}
		add_action( 'slotwise_booking_status', array( __CLASS__, 'queue' ), 40 );
		add_action( 'slotwise_booking_rescheduled', array( __CLASS__, 'queue' ), 40 );
		add_action( 'slotwise_google_push', array( __CLASS__, 'push' ) );
		add_action( 'admin_post_slotwise_google', array( __CLASS__, 'callback' ) );
		add_filter( 'slotwise_staff_busy', array( __CLASS__, 'busy_minutes' ), 10, 3 );
	}

	// ------------------------------------------------------------------
	// Settings and connections
	// ------------------------------------------------------------------

	/**
	 * Stored settings.
	 *
	 * @return array clientId, clientSecret, connections
	 */
	private static function data() {
		$d = get_option( self::OPTION, array() );
		$d = is_array( $d ) ? $d : array();
		return $d + array(
			'clientId'     => '',
			'clientSecret' => '',
			'connections'  => array(),
		);
	}

	/**
	 * Saves settings.
	 *
	 * @param array $d Data.
	 */
	private static function store( array $d ) {
		update_option( self::OPTION, $d, false );
	}

	/**
	 * Whether the owner has entered their OAuth client.
	 *
	 * @return bool
	 */
	public static function configured() {
		$d = self::data();
		return '' !== $d['clientId'] && '' !== $d['clientSecret'];
	}

	/**
	 * The address Google sends people back to. It goes into the OAuth client
	 * in Google Cloud ("Authorised redirect URIs").
	 *
	 * @return string
	 */
	public static function redirect_uri() {
		return admin_url( 'admin-post.php?action=slotwise_google' );
	}

	/**
	 * Saves the owner's Client ID and Client Secret. An empty secret keeps
	 * the saved one (it is never sent back to the browser).
	 *
	 * @param array $in clientId, clientSecret.
	 * @return array|WP_Error Status for the admin.
	 */
	public static function save_client( array $in ) {
		$d  = self::data();
		$id = trim( sanitize_text_field( (string) ( $in['clientId'] ?? '' ) ) );
		if ( '' !== $id && ! preg_match( '/\.apps\.googleusercontent\.com$/', $id ) ) {
			return new WP_Error( 'sw_client', __( 'The Client ID ends with .apps.googleusercontent.com. Copy it from your OAuth client in Google Cloud.', 'slotwise' ), array( 'status' => 400, 'field' => 'clientId' ) );
		}
		$secret = trim( sanitize_text_field( (string) ( $in['clientSecret'] ?? '' ) ) );
		if ( $id !== $d['clientId'] && $d['connections'] ) {
			// Tokens belong to the old client.
			$d['connections'] = array();
			delete_option( self::BUSY );
		}
		$d['clientId'] = $id;
		if ( '' !== $secret || '' === $id ) {
			$d['clientSecret'] = '' === $id ? '' : $secret;
		}
		self::store( $d );
		return self::status();
	}

	/**
	 * What the admin shows: whether it is set up, and each calendar.
	 *
	 * @return array
	 */
	public static function status() {
		$d    = self::data();
		$rows = array( array( 'key' => 'business', 'label' => __( 'Business calendar', 'slotwise' ), 'hint' => __( 'Bookings without a staff member (events, rentals) and staff who have not connected their own.', 'slotwise' ) ) );
		foreach ( SW_DB::rows( 'SELECT id, name FROM {staff} ORDER BY position, name' ) as $s ) {
			$rows[] = array( 'key' => 'staff:' . $s['id'], 'label' => $s['name'], 'hint' => '' );
		}
		foreach ( $rows as &$r ) {
			$c          = $d['connections'][ $r['key'] ] ?? null;
			$r         += array(
				'connected'    => (bool) $c,
				'email'        => $c['email'] ?? '',
				'calendar'     => $c['calendar'] ?? 'primary',
				'calendarName' => $c['calendarName'] ?? '',
				'blockBusy'    => $c ? (bool) ( $c['blockBusy'] ?? true ) : false,
				'error'        => $c['error'] ?? '',
				'syncedAt'     => $c['syncedAt'] ?? null,
				'connectUrl'   => self::configured() ? self::auth_url( $r['key'] ) : '',
			);
		}
		unset( $r );
		return array(
			'clientId'    => $d['clientId'],
			'hasSecret'   => '' !== $d['clientSecret'],
			'configured'  => self::configured(),
			'redirectUri' => self::redirect_uri(),
			'calendars'   => $rows,
		);
	}

	/**
	 * Google's consent page for one calendar.
	 *
	 * @param string $key business | staff:ID.
	 * @return string
	 */
	public static function auth_url( $key ) {
		return add_query_arg(
			array(
				'client_id'              => rawurlencode( self::data()['clientId'] ),
				'redirect_uri'           => rawurlencode( self::redirect_uri() ),
				'response_type'          => 'code',
				'scope'                  => rawurlencode( 'openid email https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/calendar.calendarlist.readonly' ),
				'access_type'            => 'offline',
				'prompt'                 => 'consent',
				'include_granted_scopes' => 'true',
				'state'                  => rawurlencode( $key . '|' . wp_create_nonce( 'slotwise_google_' . $key ) ),
			),
			'https://accounts.google.com/o/oauth2/v2/auth'
		);
	}

	/**
	 * Google sends the owner back here after they allow access.
	 */
	public static function callback() {
		if ( ! current_user_can( 'manage_slotwise' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'slotwise' ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked in connect() through the state value.
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$error = isset( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : '';
		// phpcs:enable
		$res = $error ? new WP_Error( 'sw_google', $error ) : self::connect( $code, $state );
		wp_safe_redirect( SW_Admin::url( 'settings/integrations' ) . ( is_wp_error( $res ) ? '?google=' . rawurlencode( $res->get_error_message() ) : '?google=connected' ) );
		exit;
	}

	/**
	 * Swaps the code from Google for tokens and saves the connection.
	 *
	 * @param string $code  Code.
	 * @param string $state key|nonce.
	 * @return array|WP_Error Connection.
	 */
	public static function connect( $code, $state ) {
		$parts = explode( '|', (string) $state, 2 );
		$key   = $parts[0];
		if ( 2 !== count( $parts ) || ! wp_verify_nonce( $parts[1], 'slotwise_google_' . $key ) || ! self::valid_key( $key ) ) {
			return new WP_Error( 'sw_google_state', __( 'The link has expired. Please press Connect again.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$d   = self::data();
		$res = self::token_request(
			array(
				'code'          => $code,
				'client_id'     => $d['clientId'],
				'client_secret' => $d['clientSecret'],
				'redirect_uri'  => self::redirect_uri(),
				'grant_type'    => 'authorization_code',
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( empty( $res['refresh_token'] ) ) {
			return new WP_Error( 'sw_google_refresh', __( 'Google did not give long-term access. Remove Slotwise from your Google account’s third-party access and connect again.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$email = '';
		if ( ! empty( $res['id_token'] ) ) {
			$claims = json_decode( base64_decode( strtr( explode( '.', $res['id_token'] )[1] ?? '', '-_', '+/' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			$email  = is_array( $claims ) ? (string) ( $claims['email'] ?? '' ) : '';
		}
		$d                       = self::data();
		$d['connections'][ $key ] = array(
			'email'        => $email,
			'refresh'      => $res['refresh_token'],
			'access'       => $res['access_token'],
			'expires'      => time() + (int) $res['expires_in'],
			'calendar'     => 'primary',
			'calendarName' => $email,
			'blockBusy'    => 0 === strpos( $key, 'staff:' ),
			'error'        => '',
		);
		self::store( $d );
		self::refresh_busy( $key );
		self::backfill( $key );
		return self::data()['connections'][ $key ];
	}

	/**
	 * Whether a connection key names the business or an existing staff member.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	private static function valid_key( $key ) {
		return 'business' === $key || ( 0 === strpos( $key, 'staff:' ) && SW_DB::find( 'staff', (int) substr( $key, 6 ) ) );
	}

	/**
	 * Changes which calendar is used and whether its busy times block booking.
	 *
	 * @param string $key Key.
	 * @param array  $in  calendar, calendarName, blockBusy.
	 * @return array|WP_Error Status.
	 */
	public static function update( $key, array $in ) {
		$d = self::data();
		if ( empty( $d['connections'][ $key ] ) ) {
			return SW_Catalog::not_found();
		}
		$c = &$d['connections'][ $key ];
		if ( isset( $in['calendar'] ) && '' !== $in['calendar'] ) {
			$c['calendar']     = sanitize_text_field( (string) $in['calendar'] );
			$c['calendarName'] = sanitize_text_field( (string) ( $in['calendarName'] ?? $c['calendar'] ) );
		}
		if ( isset( $in['blockBusy'] ) ) {
			$c['blockBusy'] = (bool) $in['blockBusy'];
		}
		unset( $c );
		self::store( $d );
		self::refresh_busy( $key );
		return self::status();
	}

	/**
	 * Forgets a connection and tells Google to drop the access.
	 *
	 * @param string $key Key.
	 * @return array Status.
	 */
	public static function disconnect( $key ) {
		$d = self::data();
		if ( ! empty( $d['connections'][ $key ]['refresh'] ) ) {
			wp_remote_post( 'https://oauth2.googleapis.com/revoke', array( 'timeout' => 8, 'body' => array( 'token' => $d['connections'][ $key ]['refresh'] ) ) );
		}
		unset( $d['connections'][ $key ] );
		self::store( $d );
		$busy = get_option( self::BUSY, array() );
		unset( $busy[ $key ] );
		update_option( self::BUSY, $busy, false );
		return self::status();
	}

	// ------------------------------------------------------------------
	// Talking to Google
	// ------------------------------------------------------------------

	/**
	 * POST to the token endpoint.
	 *
	 * @param array $body Form fields.
	 * @return array|WP_Error
	 */
	private static function token_request( array $body ) {
		$res = wp_remote_post( self::TOKEN, array( 'timeout' => 12, 'body' => $body ) );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'sw_google_http', $res->get_error_message(), array( 'status' => 502 ) );
		}
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 300 || ! is_array( $json ) || empty( $json['access_token'] ) ) {
			$msg = is_array( $json ) ? ( $json['error_description'] ?? ( $json['error'] ?? '' ) ) : '';
			return new WP_Error( is_array( $json ) && 'invalid_grant' === ( $json['error'] ?? '' ) ? 'sw_google_revoked' : 'sw_google_token', $msg ? $msg : __( 'Google did not accept the request.', 'slotwise' ), array( 'status' => 400 ) );
		}
		return $json;
	}

	/**
	 * A working access token, refreshed when needed.
	 *
	 * @param string $key Connection.
	 * @return string|WP_Error
	 */
	private static function access( $key ) {
		$d = self::data();
		$c = $d['connections'][ $key ] ?? null;
		if ( ! $c ) {
			return new WP_Error( 'sw_google_none', __( 'This calendar is not connected.', 'slotwise' ) );
		}
		if ( ! empty( $c['access'] ) && (int) $c['expires'] > time() + 60 ) {
			return $c['access'];
		}
		$res = self::token_request(
			array(
				'client_id'     => $d['clientId'],
				'client_secret' => $d['clientSecret'],
				'refresh_token' => $c['refresh'],
				'grant_type'    => 'refresh_token',
			)
		);
		$d = self::data();
		if ( is_wp_error( $res ) ) {
			$d['connections'][ $key ]['error'] = 'sw_google_revoked' === $res->get_error_code() ? __( 'Access was removed in Google. Please connect again.', 'slotwise' ) : $res->get_error_message();
			self::store( $d );
			return $res;
		}
		$d['connections'][ $key ]['access']  = $res['access_token'];
		$d['connections'][ $key ]['expires'] = time() + (int) $res['expires_in'];
		$d['connections'][ $key ]['error']   = '';
		self::store( $d );
		return $res['access_token'];
	}

	/**
	 * Calls the Calendar API.
	 *
	 * @param string     $key    Connection.
	 * @param string     $method GET | POST | PUT | DELETE.
	 * @param string     $path   Path after /calendar/v3.
	 * @param array|null $body   JSON body.
	 * @param array      $query  Query string.
	 * @return array|WP_Error Decoded answer (empty array for 204).
	 */
	public static function api( $key, $method, $path, $body = null, array $query = array() ) {
		$token = self::access( $key );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$url = self::API . $path . ( $query ? '?' . http_build_query( $query ) : '' );
		$res = wp_remote_request(
			$url,
			array(
				'method'  => $method,
				'timeout' => 12,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => null === $body ? null : wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'sw_google_http', $res->get_error_message(), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code >= 300 ) {
			$msg = is_array( $json ) ? ( $json['error']['message'] ?? '' ) : '';
			return new WP_Error( 'sw_google_' . $code, $msg ? $msg : 'HTTP ' . $code, array( 'status' => $code ) );
		}
		return is_array( $json ) ? $json : array();
	}

	/**
	 * Calendars the connected account can write to.
	 *
	 * @param string $key Connection.
	 * @return array|WP_Error [ id, name, primary ]
	 */
	public static function calendars( $key ) {
		$res = self::api( $key, 'GET', '/users/me/calendarList', null, array( 'minAccessRole' => 'writer' ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array_map(
			fn( $c ) => array(
				'id'      => (string) $c['id'],
				'name'    => (string) ( $c['summaryOverride'] ?? $c['summary'] ?? $c['id'] ),
				'primary' => ! empty( $c['primary'] ),
			),
			$res['items'] ?? array()
		);
	}

	// ------------------------------------------------------------------
	// Bookings → Google
	// ------------------------------------------------------------------

	/**
	 * Which connection a booking goes to: its staff member's, else the business.
	 *
	 * @param array $row Booking row.
	 * @return string|null
	 */
	public static function key_for( array $row ) {
		$c = self::data()['connections'];
		if ( $row['staff_id'] && isset( $c[ 'staff:' . $row['staff_id'] ] ) ) {
			return 'staff:' . $row['staff_id'];
		}
		return isset( $c['business'] ) ? 'business' : null;
	}

	/**
	 * Sends the change in the background, so booking stays fast.
	 *
	 * @param array $row Booking row.
	 */
	public static function queue( $row ) {
		if ( self::data()['connections'] || ! empty( $row['gcal_event'] ) ) {
			wp_schedule_single_event( time(), 'slotwise_google_push', array( (int) $row['id'] ) );
		}
	}

	/**
	 * Makes the Google event match the booking: create, update, move to
	 * another calendar or delete.
	 *
	 * @param int $id Booking.
	 * @return true|WP_Error
	 */
	public static function push( $id ) {
		$row = SW_DB::find( 'bookings', (int) $id );
		if ( ! $row ) {
			return SW_Catalog::not_found();
		}
		$conns  = self::data()['connections'];
		$active = in_array( $row['status'], array( 'approved', 'pending', 'no_show' ), true ) && ! ( 'woocommerce' === $row['payment_method'] && 'unpaid' === $row['payment_status'] );
		$key    = $active ? self::key_for( $row ) : null;
		$target = $key ? $conns[ $key ]['calendar'] : '';
		list( $old_key, $old_cal ) = array_pad( explode( '|', (string) $row['gcal_key'], 2 ), 2, '' );

		// Remove it from the calendar it is in, when it no longer belongs there.
		if ( $row['gcal_event'] && ( ! $key || $old_key !== $key || $old_cal !== $target ) ) {
			if ( isset( $conns[ $old_key ] ) ) {
				$del = self::api( $old_key, 'DELETE', '/calendars/' . rawurlencode( $old_cal ) . '/events/' . rawurlencode( $row['gcal_event'] ) );
				if ( is_wp_error( $del ) && ! in_array( $del->get_error_code(), array( 'sw_google_404', 'sw_google_410' ), true ) ) {
					return $del;
				}
			}
			SW_DB::update( 'bookings', $row['id'], array( 'gcal_event' => '', 'gcal_key' => '' ) );
			$row['gcal_event'] = '';
		}
		if ( ! $key ) {
			return true;
		}
		$event = self::event( $row );
		$path  = '/calendars/' . rawurlencode( $target ) . '/events';
		$res   = $row['gcal_event']
			? self::api( $key, 'PUT', $path . '/' . rawurlencode( $row['gcal_event'] ), $event )
			: self::api( $key, 'POST', $path, $event );
		if ( is_wp_error( $res ) && $row['gcal_event'] && in_array( $res->get_error_code(), array( 'sw_google_404', 'sw_google_410' ), true ) ) {
			$res = self::api( $key, 'POST', $path, $event ); // Deleted in Google: add it again.
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		SW_DB::update(
			'bookings',
			$row['id'],
			array(
				'gcal_event' => (string) $res['id'],
				'gcal_key'   => $key . '|' . $target,
			)
		);
		return true;
	}

	/**
	 * Puts upcoming bookings into Google (or moves them to a newly chosen calendar).
	 *
	 * @param string $only Only bookings for this connection.
	 * @return int Bookings sent.
	 */
	public static function backfill( $only = '' ) {
		$n    = 0;
		$rows = SW_DB::rows( "SELECT * FROM {bookings} WHERE status IN ('pending','approved') AND end_at > %s ORDER BY start_at ASC LIMIT 300", array( SW_DB::now() ) );
		foreach ( $rows as $row ) {
			$key = self::key_for( $row );
			if ( ! $key || ( $only && $only !== $key ) ) {
				continue;
			}
			if ( true === self::push( (int) $row['id'] ) ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * The Google event for a booking.
	 *
	 * @param array $row Booking row.
	 * @return array
	 */
	public static function event( array $row ) {
		$b       = SW_Bookings::format( $row );
		$who     = $b['customer'] ? $b['customer']['name'] : '';
		$summary = $b['service']['name'] . ( $who ? ' – ' . $who : '' ) . ( $b['quantity'] > 1 ? ' (' . $b['quantity'] . ')' : '' );
		if ( 'pending' === $b['status'] ) {
			$summary = '[' . __( 'To approve', 'slotwise' ) . '] ' . $summary;
		}
		$lines = array_filter(
			array(
				__( 'Booking', 'slotwise' ) . ': ' . $b['ref'],
				$b['customer'] && $b['customer']['phone'] ? __( 'Phone', 'slotwise' ) . ': ' . $b['customer']['phone'] : '',
				$b['customer'] && $b['customer']['email'] ? __( 'Email', 'slotwise' ) . ': ' . $b['customer']['email'] : '',
				implode( ', ', array_map( fn( $e ) => $e['name'] . ( $e['qty'] > 1 ? ' × ' . $e['qty'] : '' ), $b['extras'] ) ),
				$b['note'],
				SW_Admin::url( 'bookings/' . $b['id'] ),
			)
		);
		$tz      = wp_timezone_string();
		$out     = array(
			'summary'            => $summary,
			'description'        => implode( "\n", $lines ),
			'start'              => array(
				'dateTime' => str_replace( ' ', 'T', $row['start_at'] ),
				'timeZone' => $tz,
			),
			'end'                => array(
				'dateTime' => str_replace( ' ', 'T', $row['end_at'] ),
				'timeZone' => $tz,
			),
			'status'             => 'pending' === $b['status'] ? 'tentative' : 'confirmed',
			'extendedProperties' => array( 'private' => array( 'slotwise_booking' => (string) $b['id'] ) ),
			'reminders'          => array( 'useDefault' => true ),
		);
		if ( $b['location'] ) {
			$out['location'] = trim( $b['location']['name'] . ', ' . $b['location']['address'], ', ' );
		}
		return apply_filters( 'slotwise_google_event', $out, $row );
	}

	// ------------------------------------------------------------------
	// Google → availability
	// ------------------------------------------------------------------

	/**
	 * Reads busy times from connected staff calendars (background job and
	 * after connecting). Events Slotwise made and "free" events are skipped.
	 *
	 * @param string $only One connection, or all.
	 * @return int Calendars read.
	 */
	public static function refresh_busy( $only = '' ) {
		$d    = self::data();
		$busy = get_option( self::BUSY, array() );
		$busy = is_array( $busy ) ? $busy : array();
		$n    = 0;
		$tz   = wp_timezone();
		foreach ( $d['connections'] as $key => $c ) {
			if ( ( $only && $only !== $key ) || 0 !== strpos( $key, 'staff:' ) ) {
				continue;
			}
			if ( empty( $c['blockBusy'] ) ) {
				unset( $busy[ $key ] );
				continue;
			}
			$from  = new DateTimeImmutable( SW_DB::today() . ' 00:00:00', $tz );
			$items = array();
			$page  = '';
			do {
				$res = self::api(
					$key,
					'GET',
					'/calendars/' . rawurlencode( $c['calendar'] ) . '/events',
					null,
					array_filter(
						array(
							'timeMin'      => $from->format( DATE_RFC3339 ),
							'timeMax'      => $from->modify( '+' . self::DAYS . ' days' )->format( DATE_RFC3339 ),
							'singleEvents' => 'true',
							'orderBy'      => 'startTime',
							'maxResults'   => 2500,
							'pageToken'    => $page,
						)
					)
				);
				if ( is_wp_error( $res ) ) {
					continue 2; // Keep the last good copy.
				}
				$items = array_merge( $items, $res['items'] ?? array() );
				$page  = (string) ( $res['nextPageToken'] ?? '' );
			} while ( $page && count( $items ) < 10000 );
			$list = array();
			foreach ( $items as $e ) {
				if ( 'cancelled' === ( $e['status'] ?? '' ) || 'transparent' === ( $e['transparency'] ?? '' ) || isset( $e['extendedProperties']['private']['slotwise_booking'] ) ) {
					continue;
				}
				$s = self::local( $e['start'] ?? array(), $tz );
				$t = self::local( $e['end'] ?? array(), $tz );
				if ( $s && $t && $t > $s ) {
					$list[] = array( $s, $t );
				}
			}
			$busy[ $key ] = $list;
			$d            = self::data();
			if ( isset( $d['connections'][ $key ] ) ) {
				$d['connections'][ $key ]['syncedAt'] = SW_DB::now();
				self::store( $d );
			}
			++$n;
		}
		update_option( self::BUSY, $busy, false );
		return $n;
	}

	/**
	 * A Google start or end as site time.
	 *
	 * @param array        $t  dateTime or date.
	 * @param DateTimeZone $tz Site zone.
	 * @return string|null Y-m-d H:i:s
	 */
	private static function local( array $t, DateTimeZone $tz ) {
		if ( ! empty( $t['dateTime'] ) ) {
			return ( new DateTimeImmutable( $t['dateTime'] ) )->setTimezone( $tz )->format( 'Y-m-d H:i:s' );
		}
		return ! empty( $t['date'] ) ? $t['date'] . ' 00:00:00' : null;
	}

	/**
	 * Busy minutes on a date for a staff member (filter for the schedule).
	 *
	 * @param array  $periods  Busy [ startMin, endMin ] so far.
	 * @param int    $staff_id Staff.
	 * @param string $date     Y-m-d.
	 * @return array
	 */
	public static function busy_minutes( $periods, $staff_id, $date ) {
		$busy = get_option( self::BUSY, array() );
		$list = is_array( $busy ) ? ( $busy[ 'staff:' . $staff_id ] ?? array() ) : array();
		$day0 = $date . ' 00:00:00';
		$day1 = SW_DB::add_days( $date, 1 ) . ' 00:00:00';
		foreach ( $list as $p ) {
			if ( $p[0] < $day1 && $p[1] > $day0 ) {
				$periods[] = array(
					$p[0] <= $day0 ? 0 : SW_DB::minutes( substr( $p[0], 11, 5 ) ),
					$p[1] >= $day1 ? 1440 : SW_DB::minutes( substr( $p[1], 11, 5 ) ),
				);
			}
		}
		return $periods;
	}
}
