<?php
/**
 * Booking emails to customers, staff and the business.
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
		$b = SW_Bookings::format( $row );
		self::to_customer( $b, $row, __( 'We received your booking request', 'slotwise' ), __( 'Thank you, your payment was received. We will confirm your booking shortly.', 'slotwise' ) );
		self::to_team( $b, __( 'New paid booking request – please approve', 'slotwise' ) . ' – ' . $b['ref'] );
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
		$b = SW_Bookings::format( $row );
		if ( 'approved' === $b['status'] ) {
			self::to_customer( $b, $row, __( 'Your booking is confirmed', 'slotwise' ), __( 'Thank you! Your booking is confirmed. Here are the details:', 'slotwise' ) );
		} else {
			self::to_customer( $b, $row, __( 'We received your booking request', 'slotwise' ), __( 'Thank you! We received your request and will confirm it shortly.', 'slotwise' ) );
		}
		if ( 'online' === $row['source'] ) {
			$subject = 'pending' === $b['status'] ? __( 'New booking request – please approve', 'slotwise' ) : __( 'New booking', 'slotwise' );
			self::to_team( $b, $subject . ' – ' . $b['ref'] );
		}
	}

	/**
	 * Status changes.
	 *
	 * @param array  $row Booking row.
	 * @param string $old Old status.
	 * @param string $by  staff | customer | system.
	 */
	public static function status( $row, $old, $by ) {
		$b = SW_Bookings::format( $row );
		if ( 'approved' === $b['status'] && 'pending' === $old ) {
			$intro = 'payment' === $by ? __( 'Thank you, your payment was received and your booking is confirmed.', 'slotwise' ) : __( 'Good news: your booking is confirmed.', 'slotwise' );
			self::to_customer( $b, $row, __( 'Your booking is confirmed', 'slotwise' ), $intro );
			if ( 'payment' === $by ) {
				self::to_team( $b, __( 'New paid booking', 'slotwise' ) . ' – ' . $b['ref'] );
			}
		} elseif ( in_array( $b['status'], array( 'cancelled', 'rejected' ), true ) && 'staff' === $by && in_array( $old, SW_Bookings::ACTIVE, true ) ) {
			self::to_customer(
				$b,
				$row,
				__( 'Your booking was cancelled', 'slotwise' ),
				'rejected' === $b['status']
					? __( 'Unfortunately we cannot accept this booking. Please choose another time.', 'slotwise' )
					: __( 'Your booking has been cancelled. Get in touch if you would like to book another time.', 'slotwise' )
			);
		}
		if ( 'customer' === $by && 'cancelled' === $b['status'] ) {
			self::to_team( $b, __( 'Booking cancelled by the customer', 'slotwise' ) . ' – ' . $b['ref'] );
		}
	}

	/**
	 * Booking moved by staff.
	 *
	 * @param array $row New row.
	 */
	public static function moved( $row ) {
		$b = SW_Bookings::format( $row );
		self::to_customer( $b, $row, __( 'Your booking was changed', 'slotwise' ), __( 'Your booking has been changed. Here are the new details:', 'slotwise' ) );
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
	 * Email to the customer.
	 *
	 * @param array  $b       Formatted booking.
	 * @param array  $row     Row (for the private link).
	 * @param string $subject Subject.
	 * @param string $intro   First line.
	 */
	private static function to_customer( array $b, array $row, $subject, $intro ) {
		if ( empty( $b['customer']['email'] ) ) {
			return;
		}
		/* translators: %s: first name */
		$hello = sprintf( __( 'Hi %s,', 'slotwise' ), strtok( $b['customer']['name'], ' ' ) );
		self::send( $b['customer']['email'], $subject, '<p>' . esc_html( $hello ) . '</p><p>' . esc_html( $intro ) . '</p>' . self::details( $b ), SW_Frontend::booking_url( $row ), __( 'View your booking', 'slotwise' ) );
	}

	/**
	 * Email to the business and the staff member.
	 *
	 * @param array  $b       Formatted booking.
	 * @param string $subject Subject.
	 */
	private static function to_team( array $b, $subject ) {
		$to = array( self::business_email() );
		if ( $b['staff'] ) {
			$staff = SW_DB::find( 'staff', $b['staff']['id'] );
			if ( $staff && is_email( $staff['email'] ) ) {
				$to[] = $staff['email'];
			}
		}
		$c       = $b['customer'];
		$contact = '<p><strong>' . esc_html( $c['name'] ) . '</strong>' . ( $c['email'] ? '<br>' . esc_html( $c['email'] ) : '' ) . ( $c['phone'] ? '<br>' . esc_html( $c['phone'] ) : '' ) . '</p>';
		foreach ( $b['fields'] as $f ) {
			$contact .= '<p>' . esc_html( $f['label'] ) . ': <strong>' . esc_html( $f['value'] ) . '</strong></p>';
		}
		if ( '' !== $b['note'] ) {
			$contact .= '<p><em>' . nl2br( esc_html( $b['note'] ) ) . '</em></p>';
		}
		self::send( array_unique( $to ), $subject, $contact . self::details( $b ), SW_Admin::url( 'bookings/' . $b['id'] ), __( 'Open in Slotwise', 'slotwise' ) );
	}

	/**
	 * When, what, who and how much.
	 *
	 * @param array $b Formatted booking.
	 * @return string
	 */
	public static function details( array $b ) {
		$df   = get_option( 'date_format' );
		$when = date_i18n( $df, strtotime( $b['date'] ) );
		if ( 'rental' === $b['type'] ) {
			/* translators: 1: start date, 2: end date */
			$when = sprintf( __( '%1$s – %2$s', 'slotwise' ), $when, date_i18n( $df, strtotime( $b['endDate'] ) ) );
		} else {
			$when .= ', ' . $b['start'] . '–' . $b['end'];
		}
		$rows = array(
			__( 'Booking', 'slotwise' ) => $b['ref'],
			__( 'Service', 'slotwise' ) => $b['service']['name'],
			__( 'When', 'slotwise' )    => $when,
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
	 * Sends a simple branded HTML email.
	 *
	 * @param string|array $to      Recipients.
	 * @param string       $subject Subject.
	 * @param string       $body    Escaped HTML.
	 * @param string       $link    Button URL.
	 * @param string       $label   Button text.
	 */
	private static function send( $to, $subject, $body, $link, $label ) {
		if ( ! SW_Settings::get( 'emailsEnabled' ) || ! apply_filters( 'slotwise_send_email', true, $to, $subject ) ) {
			return;
		}
		$name   = SW_Settings::get( 'businessName' );
		$name   = $name ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$accent = SW_Settings::get( 'accent' );
		$html   = '<div style="max-width:560px;margin:0 auto;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;font-size:15px;line-height:1.55;color:#0f172a">'
			. '<p style="font-size:13px;color:#64748b;text-transform:uppercase;letter-spacing:.06em"><strong>' . esc_html( $name ) . '</strong></p>'
			. $body
			. '<p><a href="' . esc_url( $link ) . '" style="display:inline-block;padding:10px 18px;border-radius:8px;background:' . esc_attr( $accent ) . ';color:#fff;text-decoration:none;font-weight:600">' . esc_html( $label ) . '</a></p></div>';
		wp_mail( $to, '[' . $name . '] ' . $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}
