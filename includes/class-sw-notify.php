<?php
/**
 * Booking emails to customers, staff and the business, built from the
 * editable templates and logged per booking.
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Notify.
 */
class SW_Notify {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'slotwise_booking_created', array( __CLASS__, 'created' ) );
		add_action( 'slotwise_booking_status', array( __CLASS__, 'status' ), 10, 3 );
		add_action( 'slotwise_booking_moved', array( __CLASS__, 'moved' ) );
		add_action( 'slotwise_booking_paid', array( __CLASS__, 'paid' ) );
		add_action( 'slotwise_booking_rescheduled', array( __CLASS__, 'rescheduled' ), 10, 2 );
	}

	/**
	 * Whether a booking is still waiting for its online payment.
	 *
	 * @param array $row Row.
	 * @return bool
	 */
	private static function awaiting_payment( array $row ) {
		return 'woocommerce' === $row['payment_method'] && 'unpaid' === $row['payment_status'];
	}

	/**
	 * Online payment received while the booking still needs approval.
	 *
	 * @param array $row Row.
	 */
	public static function paid( $row ) {
		if ( 'pending' !== $row['status'] ) {
			return;
		}
		self::booking( 'booking_received', $row );
		self::booking( 'team_request', $row );
	}

	/**
	 * New booking.
	 *
	 * @param array $row Booking row.
	 */
	public static function created( $row ) {
		if ( self::awaiting_payment( $row ) ) {
			return; // Emails go out once it is paid.
		}
		self::booking( 'approved' === $row['status'] ? 'booking_confirmed' : 'booking_received', $row );
		if ( 'online' === $row['source'] ) {
			self::booking( 'pending' === $row['status'] ? 'team_request' : 'team_new', $row );
		}
	}

	/**
	 * Status changes.
	 *
	 * @param array  $row Booking row.
	 * @param string $old Old status.
	 * @param string $by  staff | customer | payment | system.
	 */
	public static function status( $row, $old, $by ) {
		if ( 'approved' === $row['status'] && 'pending' === $old ) {
			self::booking( 'booking_confirmed', $row );
			if ( 'payment' === $by ) {
				self::booking( 'team_new', $row );
			}
		} elseif ( in_array( $row['status'], array( 'cancelled', 'rejected' ), true ) && 'staff' === $by && in_array( $old, SW_Bookings::ACTIVE, true ) ) {
			self::booking( 'rejected' === $row['status'] ? 'booking_rejected' : 'booking_cancelled', $row );
		} elseif ( 'cancelled' === $row['status'] && 'customer' === $by ) {
			self::booking( 'customer_cancelled', $row );
			self::booking( 'team_cancelled', $row );
		}
	}

	/**
	 * Booking moved by staff.
	 *
	 * @param array $row New row.
	 */
	public static function moved( $row ) {
		self::booking( 'booking_changed', $row );
	}

	/**
	 * Booking moved by the customer.
	 *
	 * @param array $row New row.
	 * @param array $old Row before.
	 */
	public static function rescheduled( $row, $old ) {
		$extra = array( 'old_when' => self::when( SW_Bookings::format( $old ) ) );
		self::booking( 'customer_rescheduled', $row, $extra );
		self::booking( 'team_rescheduled', $row, $extra );
	}

	/**
	 * Sends one booking template to whoever it is for.
	 *
	 * @param string $key   Template.
	 * @param array  $row   Booking row.
	 * @param array  $extra More placeholder values.
	 * @param string $kind  Log name (defaults to the key).
	 * @return bool Whether anything was sent.
	 */
	public static function booking( $key, array $row, array $extra = array(), $kind = '' ) {
		$tpl = SW_Templates::get( $key );
		if ( ! $tpl ) {
			return false;
		}
		$b    = SW_Bookings::format( $row );
		$vars = array_merge( self::vars( $b, $row, $tpl['audience'] ), $extra );
		if ( 'team' === $tpl['audience'] ) {
			return self::send_template( $tpl, self::team( $b ), $vars, SW_Admin::url( 'bookings/' . $b['id'] ), (int) $row['id'], $kind );
		}
		if ( empty( $b['customer']['email'] ) ) {
			return false;
		}
		$link = in_array( $key, array( 'booking_cancelled', 'booking_rejected', 'customer_cancelled', 'follow_up' ), true )
			? SW_Frontend::page_url()
			: SW_Frontend::booking_url( $row );
		return self::send_template( $tpl, array( $b['customer']['email'] ), $vars, $link, (int) $row['id'], $kind );
	}

	/**
	 * Placeholder values for a booking.
	 *
	 * @param array  $b        Formatted booking (staff view).
	 * @param array  $row      Row.
	 * @param string $audience customer | team.
	 * @return array
	 */
	public static function vars( array $b, array $row, $audience = 'customer' ) {
		$c     = $b['customer'] ? $b['customer'] : array( 'name' => '', 'email' => '', 'phone' => '' );
		$money = fn( $n ) => number_format_i18n( $n, 2 ) . ' ' . $b['currency'];
		$paid  = $b['paid'] > 0;
		$vars  = array(
			'first_name'     => (string) strtok( $c['name'], ' ' ),
			'customer_name'  => $c['name'],
			'customer_email' => $c['email'],
			'customer_phone' => $c['phone'],
			'service'        => $b['service']['name'],
			'date'           => date_i18n( get_option( 'date_format' ), strtotime( $b['date'] ) ),
			'time'           => 'rental' === $b['type'] && '00:00' === $b['start'] ? '' : $b['start'],
			'when'           => self::when( $b ),
			'staff'          => $b['staff'] ? $b['staff']['name'] : '',
			'location'       => $b['location'] ? trim( $b['location']['name'] . ', ' . $b['location']['address'], ', ' ) : '',
			'ref'            => $b['ref'],
			'quantity'       => (string) $b['quantity'],
			'total'          => $money( $b['price'] ),
			'paid'           => $money( $b['paid'] ),
			'due'            => $money( $b['due'] ),
			'business_name'  => self::business_name(),
			'booking_link'   => SW_Frontend::booking_url( $row ),
			/* translators: %s: amount */
			'payment_line'   => $paid ? sprintf( __( 'We received your payment of %s.', 'slotwise' ), $money( $b['paid'] ) ) : '',
			'manage_line'    => 'customer' === $audience ? self::manage_line( $row ) : '',
			'refund_line'    => '',
			'reason_line'    => '' !== (string) ( $row['cancel_reason'] ?? '' ) ? __( 'Reason:', 'slotwise' ) . ' ' . $row['cancel_reason'] : '',
			'review_line'    => '',
			'new_label'      => $paid && 'woocommerce' === $row['payment_method'] ? __( 'New paid booking', 'slotwise' ) : __( 'New booking', 'slotwise' ),
			'old_when'       => '',
			'details'        => self::details( $b ),
			'contact'        => 'team' === $audience ? self::contact( $b ) : '',
			'_customer_id'   => (int) $row['customer_id'],
		);
		if ( $paid && in_array( $b['status'], array( 'cancelled', 'rejected' ), true ) ) {
			$vars['refund_line'] = 'team' === $audience
				/* translators: %s: amount */
				? sprintf( __( 'The customer paid %s. Refund it if your terms allow.', 'slotwise' ), $money( $b['paid'] ) )
				/* translators: %s: amount */
				: sprintf( __( 'You paid %s. We will be in touch about the refund.', 'slotwise' ), $money( $b['paid'] ) );
		}
		$review = (string) SW_Settings::get( 'reviewUrl' );
		if ( '' !== $review ) {
			/* translators: %s: link */
			$vars['review_line'] = sprintf( __( 'We would love to hear what you think: %s', 'slotwise' ), $review );
		}
		return $vars;
	}

	/**
	 * "You can cancel or change it online until …", when that is allowed.
	 *
	 * @param array $row Row.
	 * @return string
	 */
	public static function manage_line( array $row ) {
		$r      = SW_Account::rules( $row );
		$format = fn( $dt ) => date_i18n( get_option( 'date_format' ), strtotime( $dt ) ) . ' ' . substr( $dt, 11, 5 );
		if ( $r['canCancel'] && $r['canReschedule'] && $r['cancelUntil'] === $r['rescheduleUntil'] ) {
			/* translators: %s: date and time */
			return sprintf( __( 'You can change or cancel this booking online until %s.', 'slotwise' ), $format( $r['cancelUntil'] ) );
		}
		$parts = array();
		if ( $r['canReschedule'] ) {
			/* translators: %s: date and time */
			$parts[] = sprintf( __( 'You can change this booking online until %s.', 'slotwise' ), $format( $r['rescheduleUntil'] ) );
		}
		if ( $r['canCancel'] ) {
			/* translators: %s: date and time */
			$parts[] = sprintf( __( 'You can cancel it online until %s.', 'slotwise' ), $format( $r['cancelUntil'] ) );
		}
		return implode( ' ', $parts );
	}

	/**
	 * Staff and business recipients.
	 *
	 * @param array $b Formatted booking.
	 * @return array
	 */
	private static function team( array $b ) {
		$to = array( self::business_email() );
		if ( $b['staff'] ) {
			$staff = SW_DB::find( 'staff', $b['staff']['id'] );
			if ( $staff && is_email( $staff['email'] ) ) {
				$to[] = $staff['email'];
			}
		}
		return array_values( array_unique( $to ) );
	}

	/**
	 * Fills and sends a template, and logs it.
	 *
	 * @param array  $tpl        Template.
	 * @param array  $to         Recipients.
	 * @param array  $vars       Placeholder values.
	 * @param string $link       Button URL.
	 * @param int    $booking_id Booking for the log (0 for none).
	 * @param string $kind       Log name.
	 * @return bool Whether it went out.
	 */
	public static function send_template( array $tpl, array $to, array $vars, $link, $booking_id = 0, $kind = '' ) {
		$kind = '' !== $kind ? $kind : $tpl['key'];
		if ( ! empty( $vars['_customer_id'] ) && false !== strpos( $tpl['subject'] . $tpl['body'], '{account_link}' ) ) {
			$vars['account_link'] = SW_Account::account_url( (int) $vars['_customer_id'] );
		}
		list( $subject, $html ) = SW_Templates::render( $tpl['subject'], $tpl['body'], $vars );
		$on = $tpl['enabled'] && SW_Settings::get( 'emailsEnabled' );
		foreach ( $to as $email ) {
			$ok = $on && self::send( $email, $subject, $html, $link, $tpl['button'] );
			self::log( $booking_id, $kind, $email, $subject, $on ? ( $ok ? 'sent' : 'failed' ) : 'off' );
		}
		return $on;
	}

	/**
	 * Remembers an email in the booking's history.
	 *
	 * @param int    $booking_id Booking.
	 * @param string $kind       Template or reminder name.
	 * @param string $to         Recipient.
	 * @param string $subject    Subject.
	 * @param string $status     sent | failed | off.
	 */
	public static function log( $booking_id, $kind, $to, $subject, $status ) {
		SW_DB::insert(
			'messages',
			array(
				'booking_id' => (int) $booking_id,
				'kind'       => substr( $kind, 0, 40 ),
				'recipient'  => substr( (string) $to, 0, 190 ),
				'subject'    => mb_substr( (string) $subject, 0, 255 ),
				'status'     => $status,
				'created_at' => SW_DB::now(),
			)
		);
	}

	/**
	 * Whether a kind of email is already in a booking's history.
	 *
	 * @param int    $booking_id Booking.
	 * @param string $kind       Kind.
	 * @return bool
	 */
	public static function logged( $booking_id, $kind ) {
		return (bool) SW_DB::value( 'SELECT id FROM {messages} WHERE booking_id = %d AND kind = %s LIMIT 1', array( $booking_id, $kind ) );
	}

	/**
	 * Email history.
	 *
	 * @param int $booking_id Only this booking (0 = all).
	 * @param int $limit      Max rows.
	 * @return array
	 */
	public static function history( $booking_id = 0, $limit = 100 ) {
		$labels = array_map( fn( $t ) => $t['label'], SW_Templates::defaults() );
		$rows   = $booking_id
			? SW_DB::rows( 'SELECT * FROM {messages} WHERE booking_id = %d ORDER BY id DESC LIMIT %d', array( $booking_id, $limit ) )
			: SW_DB::rows( 'SELECT m.*, b.ref FROM {messages} m LEFT JOIN {bookings} b ON b.id = m.booking_id ORDER BY m.id DESC LIMIT %d', array( $limit ) );
		return array_map(
			function ( $m ) use ( $labels ) {
				$key = strtok( $m['kind'], ':' );
				return array(
					'id'        => (int) $m['id'],
					'bookingId' => (int) $m['booking_id'],
					'ref'       => $m['ref'] ?? '',
					'kind'      => $m['kind'],
					'label'     => $labels[ $key ] ?? $m['kind'],
					'to'        => $m['recipient'],
					'subject'   => $m['subject'],
					'status'    => $m['status'],
					'sentAt'    => $m['created_at'],
				);
			},
			$rows
		);
	}

	/**
	 * Where business emails go.
	 *
	 * @return string
	 */
	public static function business_email() {
		$email = SW_Settings::get( 'notifyEmail' );
		return $email ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * Business name for emails.
	 *
	 * @return string
	 */
	public static function business_name() {
		$name = SW_Settings::get( 'businessName' );
		return $name ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Date and time, or the dates of a stay.
	 *
	 * @param array $b Formatted booking.
	 * @return string
	 */
	public static function when( array $b ) {
		$df   = get_option( 'date_format' );
		$when = date_i18n( $df, strtotime( $b['date'] ) );
		if ( 'rental' === $b['type'] ) {
			/* translators: 1: start date, 2: end date */
			return sprintf( __( '%1$s – %2$s', 'slotwise' ), $when, date_i18n( $df, strtotime( $b['endDate'] ) ) );
		}
		return $when . ', ' . $b['start'] . '–' . $b['end'];
	}

	/**
	 * Customer contact block for team emails.
	 *
	 * @param array $b Formatted booking.
	 * @return string
	 */
	private static function contact( array $b ) {
		$c = $b['customer'];
		if ( ! $c ) {
			return '';
		}
		$html = '<p><strong>' . esc_html( $c['name'] ) . '</strong>' . ( $c['email'] ? '<br>' . esc_html( $c['email'] ) : '' ) . ( $c['phone'] ? '<br>' . esc_html( $c['phone'] ) : '' ) . '</p>';
		foreach ( $b['fields'] as $f ) {
			$html .= '<p>' . esc_html( $f['label'] ) . ': <strong>' . esc_html( $f['value'] ) . '</strong></p>';
		}
		if ( '' !== $b['note'] ) {
			$html .= '<p><em>' . nl2br( esc_html( $b['note'] ) ) . '</em></p>';
		}
		return $html;
	}

	/**
	 * When, what, who and how much.
	 *
	 * @param array $b Formatted booking.
	 * @return string
	 */
	public static function details( array $b ) {
		$rows = array(
			__( 'Booking', 'slotwise' ) => $b['ref'],
			__( 'Service', 'slotwise' ) => $b['service']['name'],
			__( 'When', 'slotwise' )    => self::when( $b ),
		);
		if ( $b['staff'] ) {
			$rows[ __( 'With', 'slotwise' ) ] = $b['staff']['name'];
		}
		if ( $b['location'] ) {
			$rows[ __( 'Where', 'slotwise' ) ] = trim( $b['location']['name'] . ', ' . $b['location']['address'], ', ' );
		}
		if ( $b['quantity'] > 1 ) {
			$rows[ 'rental' === $b['type'] ? __( 'Units', 'slotwise' ) : __( 'Guests', 'slotwise' ) ] = (string) $b['quantity'];
		}
		foreach ( $b['extras'] as $e ) {
			$rows[ $e['name'] ] = $e['qty'] > 1 ? '× ' . $e['qty'] : __( 'Yes', 'slotwise' );
		}
		if ( $b['price'] > 0 ) {
			$rows[ __( 'Total', 'slotwise' ) ] = number_format_i18n( $b['price'], 2 ) . ' ' . $b['currency'];
			if ( $b['paid'] > 0 ) {
				$rows[ __( 'Paid', 'slotwise' ) ] = number_format_i18n( $b['paid'], 2 ) . ' ' . $b['currency'];
			}
			if ( $b['paid'] > 0 && $b['due'] > 0 ) {
				$rows[ __( 'To pay on the day', 'slotwise' ) ] = number_format_i18n( $b['due'], 2 ) . ' ' . $b['currency'];
			}
		}
		$html = '<table style="border-collapse:collapse;margin:16px 0">';
		foreach ( $rows as $label => $value ) {
			$html .= '<tr><td style="padding:4px 18px 4px 0;color:#64748b">' . esc_html( $label ) . '</td><td style="padding:4px 0"><strong>' . esc_html( $value ) . '</strong></td></tr>';
		}
		return $html . '</table>';
	}

	/**
	 * The full HTML of an email.
	 *
	 * @param string $body  Body HTML.
	 * @param string $link  Button URL.
	 * @param string $label Button text.
	 * @return string
	 */
	public static function wrap( $body, $link, $label ) {
		$accent = SW_Settings::get( 'accent' );
		return '<div style="max-width:560px;margin:0 auto;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;font-size:15px;line-height:1.55;color:#0f172a">'
			. '<p style="font-size:13px;color:#64748b;text-transform:uppercase;letter-spacing:.06em"><strong>' . esc_html( self::business_name() ) . '</strong></p>'
			. $body
			. ( $link ? '<p><a href="' . esc_url( $link ) . '" style="display:inline-block;padding:10px 18px;border-radius:8px;background:' . esc_attr( $accent ) . ';color:#fff;text-decoration:none;font-weight:600">' . esc_html( $label ) . '</a></p>' : '' )
			. '</div>';
	}

	/**
	 * Sends a simple branded HTML email.
	 *
	 * @param string $to      Recipient.
	 * @param string $subject Subject.
	 * @param string $body    Escaped HTML.
	 * @param string $link    Button URL.
	 * @param string $label   Button text.
	 * @return bool
	 */
	public static function send( $to, $subject, $body, $link, $label ) {
		if ( ! apply_filters( 'slotwise_send_email', true, $to, $subject ) ) {
			return false;
		}
		return (bool) wp_mail( $to, '[' . self::business_name() . '] ' . $subject, self::wrap( $body, $link, $label ), array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}
