<?php
/**
 * Calendar feeds (.ics links to subscribe to in Google, Apple or Outlook
 * Calendar) and CSV exports.
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Feeds.
 */
class SW_Feeds {

	const OPTION = 'slotwise_feeds';

	/**
	 * Serves a feed when its secret link is opened.
	 */
	public static function serve() {
		if ( empty( $_GET['slotwise_feed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$scope = self::scope_for( sanitize_text_field( wp_unslash( $_GET['slotwise_feed'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( null === $scope ) {
			status_header( 404 );
			exit;
		}
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: inline; filename="slotwise.ics"' );
		echo self::ics( $scope ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- calendar text, escaped per the iCalendar rules.
		exit;
	}

	/**
	 * The secret key of a feed, made on first use.
	 *
	 * @param string $scope all | staff:ID.
	 * @return string
	 */
	public static function key( $scope ) {
		$keys = get_option( self::OPTION, array() );
		$keys = is_array( $keys ) ? $keys : array();
		if ( empty( $keys[ $scope ] ) ) {
			$keys[ $scope ] = wp_generate_password( 32, false );
			update_option( self::OPTION, $keys );
		}
		return $keys[ $scope ];
	}

	/**
	 * A new key: the old link stops working.
	 *
	 * @param string $scope Scope.
	 * @return string New key.
	 */
	public static function reset( $scope ) {
		$keys = get_option( self::OPTION, array() );
		$keys = is_array( $keys ) ? $keys : array();
		unset( $keys[ $scope ] );
		update_option( self::OPTION, $keys );
		return self::key( $scope );
	}

	/**
	 * Which feed a key opens.
	 *
	 * @param string $key Key.
	 * @return string|null
	 */
	public static function scope_for( $key ) {
		$keys = get_option( self::OPTION, array() );
		foreach ( is_array( $keys ) ? $keys : array() as $scope => $k ) {
			if ( '' !== $key && hash_equals( (string) $k, $key ) ) {
				return (string) $scope;
			}
		}
		return null;
	}

	/**
	 * Feed URL.
	 *
	 * @param string $scope Scope.
	 * @return string
	 */
	public static function url( $scope ) {
		return add_query_arg( 'slotwise_feed', self::key( $scope ), home_url( '/' ) );
	}

	/**
	 * Feeds for the admin: the whole business and each staff member.
	 *
	 * @return array
	 */
	public static function all() {
		$out = array(
			array(
				'scope' => 'all',
				'label' => __( 'All bookings', 'slotwise' ),
				'url'   => self::url( 'all' ),
			),
		);
		foreach ( SW_DB::rows( 'SELECT id, name FROM {staff} ORDER BY position, name' ) as $s ) {
			$out[] = array(
				'scope' => 'staff:' . $s['id'],
				'label' => $s['name'],
				'url'   => self::url( 'staff:' . $s['id'] ),
			);
		}
		return $out;
	}

	/**
	 * The calendar: active bookings from a month ago to a year ahead.
	 *
	 * @param string $scope all | staff:ID.
	 * @return string
	 */
	public static function ics( $scope ) {
		$sql  = "SELECT * FROM {bookings} WHERE status IN ('pending','approved','no_show') AND end_at > %s AND start_at < %s AND ( hold_until IS NULL OR hold_until > %s )";
		$args = array( SW_DB::now( '-30 days' ), SW_DB::now( '+365 days' ), SW_DB::now() );
		if ( 0 === strpos( $scope, 'staff:' ) ) {
			$sql   .= ' AND staff_id = %d';
			$args[] = (int) substr( $scope, 6 );
		}
		$host  = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$name  = SW_Notify::business_name();
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Slotwise//Bookings//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::text( $name ),
			'X-PUBLISHED-TTL:PT15M',
		);
		foreach ( SW_DB::rows( $sql . ' ORDER BY start_at ASC LIMIT 5000', $args ) as $row ) {
			$b       = SW_Bookings::format( $row );
			$who     = $b['customer'] ? $b['customer']['name'] : '';
			$summary = $b['service']['name'] . ( $who ? ' – ' . $who : '' ) . ( $b['quantity'] > 1 ? ' (' . $b['quantity'] . ')' : '' );
			if ( 'pending' === $b['status'] ) {
				$summary = '[' . __( 'To approve', 'slotwise' ) . '] ' . $summary;
			}
			$about = array_filter(
				array(
					__( 'Booking', 'slotwise' ) . ': ' . $b['ref'],
					$b['staff'] ? __( 'With', 'slotwise' ) . ': ' . $b['staff']['name'] : '',
					$b['customer'] && $b['customer']['phone'] ? __( 'Phone', 'slotwise' ) . ': ' . $b['customer']['phone'] : '',
					$b['customer'] && $b['customer']['email'] ? __( 'Email', 'slotwise' ) . ': ' . $b['customer']['email'] : '',
					implode( ', ', array_map( fn( $e ) => $e['name'] . ( $e['qty'] > 1 ? ' × ' . $e['qty'] : '' ), $b['extras'] ) ),
					$b['note'],
					SW_Admin::url( 'bookings/' . $b['id'] ),
				)
			);
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:' . strtolower( $b['ref'] ) . '@' . $host;
			$lines[] = 'DTSTAMP:' . self::utc( $row['updated_at'] ? $row['updated_at'] : $row['created_at'] );
			$lines[] = 'DTSTART:' . self::utc( $row['start_at'] );
			$lines[] = 'DTEND:' . self::utc( $row['end_at'] );
			$lines[] = 'SUMMARY:' . self::text( $summary );
			$lines[] = 'DESCRIPTION:' . self::text( implode( "\n", $about ) );
			if ( $b['location'] ) {
				$lines[] = 'LOCATION:' . self::text( trim( $b['location']['name'] . ', ' . $b['location']['address'], ', ' ) );
			}
			$lines[] = 'STATUS:' . ( 'pending' === $b['status'] ? 'TENTATIVE' : 'CONFIRMED' );
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';
		return implode( "\r\n", array_map( array( __CLASS__, 'fold' ), $lines ) ) . "\r\n";
	}

	/**
	 * Site time to UTC in iCalendar form.
	 *
	 * @param string $dt Y-m-d H:i:s site time.
	 * @return string
	 */
	public static function utc( $dt ) {
		return ( new DateTimeImmutable( $dt, wp_timezone() ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
	}

	/**
	 * Escapes text for iCalendar.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function text( $s ) {
		return str_replace( array( '\\', ';', ',', "\r\n", "\n" ), array( '\\\\', '\;', '\,', '\n', '\n' ), (string) $s );
	}

	/**
	 * Folds lines longer than 75 bytes without splitting a character.
	 *
	 * @param string $line Line.
	 * @return string
	 */
	private static function fold( $line ) {
		$out = '';
		$max = 75; // The first line; continuation lines start with a space.
		while ( strlen( $line ) > $max ) {
			$cut = $max;
			while ( $cut > 0 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
				--$cut;
			}
			$out .= substr( $line, 0, $cut ) . "\r\n ";
			$line  = substr( $line, $cut );
			$max   = 74;
		}
		return $out . $line;
	}

	// ------------------------------------------------------------------
	// CSV
	// ------------------------------------------------------------------

	/**
	 * Bookings as CSV.
	 *
	 * @param array $q from, to (Y-m-d), status (all | active | one status), service.
	 * @return string
	 */
	public static function bookings_csv( array $q ) {
		$from  = SW_DB::date( $q['from'] ?? '' ) ? $q['from'] : SW_DB::add_days( SW_DB::today(), -365 );
		$to    = SW_DB::date( $q['to'] ?? '' ) ? $q['to'] : SW_DB::add_days( SW_DB::today(), 365 );
		$where = array( 'start_at >= %s', 'start_at < %s' );
		$args  = array( $from . ' 00:00:00', SW_DB::add_days( $to, 1 ) . ' 00:00:00' );
		$st    = (string) ( $q['status'] ?? 'all' );
		if ( 'active' === $st ) {
			$where[] = "status IN ('pending','approved')";
		} elseif ( in_array( $st, array( 'pending', 'approved', 'cancelled', 'rejected', 'no_show' ), true ) ) {
			$where[] = 'status = %s';
			$args[]  = $st;
		}
		if ( ! empty( $q['service'] ) ) {
			$where[] = 'service_id = %d';
			$args[]  = (int) $q['service'];
		}
		$rows = SW_DB::rows( 'SELECT * FROM {bookings} WHERE ' . implode( ' AND ', $where ) . ' ORDER BY start_at ASC LIMIT 20000', $args );
		$out  = array(
			array( 'Reference', 'Status', 'Service', 'Type', 'Staff', 'Start', 'End', 'Quantity', 'Customer', 'Email', 'Phone', 'Extras', 'Total', 'Discount', 'Paid', 'Due', 'Payment', 'Source', 'Note', 'Internal note', 'Booked at' ),
		);
		$fields = SW_Settings::get( 'fields' );
		foreach ( $fields as $f ) {
			$out[0][] = $f['label'];
		}
		foreach ( $rows as $row ) {
			$b       = SW_Bookings::format( $row );
			$c       = $b['customer'] ? $b['customer'] : array( 'name' => '', 'email' => '', 'phone' => '' );
			$answers = array_column( $b['fields'], 'value', 'label' );
			$line    = array(
				$b['ref'],
				$b['status'],
				$b['service']['name'],
				$b['type'],
				$b['staff'] ? $b['staff']['name'] : '',
				substr( $row['start_at'], 0, 16 ),
				substr( $row['end_at'], 0, 16 ),
				$b['quantity'],
				$c['name'],
				$c['email'],
				$c['phone'],
				implode( ', ', array_map( fn( $e ) => $e['name'] . ( $e['qty'] > 1 ? ' x' . $e['qty'] : '' ), $b['extras'] ) ),
				number_format( $b['price'], 2, '.', '' ),
				number_format( $b['discount'], 2, '.', '' ),
				number_format( $b['paid'], 2, '.', '' ),
				number_format( $b['due'], 2, '.', '' ),
				$b['payment']['status'],
				$b['source'],
				$b['note'],
				$b['internalNote'],
				substr( $row['created_at'], 0, 16 ),
			);
			foreach ( $fields as $f ) {
				$line[] = $answers[ $f['label'] ] ?? '';
			}
			$out[] = $line;
		}
		return self::csv( $out );
	}

	/**
	 * Customers as CSV.
	 *
	 * @return string
	 */
	public static function customers_csv() {
		$rows = SW_DB::rows(
			"SELECT c.*, COUNT(b.id) AS bookings, SUM(CASE WHEN b.status IN ('approved','pending') THEN b.price ELSE 0 END) AS spent, MAX(b.start_at) AS last_visit
			FROM {customers} c LEFT JOIN {bookings} b ON b.customer_id = c.id GROUP BY c.id ORDER BY c.name ASC LIMIT 50000"
		);
		$out  = array( array( 'Name', 'Email', 'Phone', 'Bookings', 'Total booked', 'Last booking', 'Note', 'Customer since' ) );
		foreach ( $rows as $r ) {
			$out[] = array( $r['name'], $r['email'], $r['phone'], (int) $r['bookings'], number_format( (float) $r['spent'], 2, '.', '' ), $r['last_visit'] ? substr( $r['last_visit'], 0, 10 ) : '', (string) $r['note'], substr( $r['created_at'], 0, 10 ) );
		}
		return self::csv( $out );
	}

	/**
	 * Rows to CSV that opens cleanly in Excel (UTF-8 mark) and cannot run
	 * formulas from customer text.
	 *
	 * @param array $rows Rows.
	 * @return string
	 */
	public static function csv( array $rows ) {
		$h = fopen( 'php://temp', 'r+' );
		foreach ( $rows as $row ) {
			$row = array_map(
				function ( $v ) {
					$v = (string) $v;
					// Text starting with = + - @ could run as a formula in a spreadsheet.
					// Numbers and phone numbers (+381 64 …) are left alone.
					$risky = preg_match( '/^[=+\-@\t\r]/', $v ) && ! is_numeric( $v ) && ! preg_match( '/^\+?[\d\s().\/-]+$/', $v );
					return $risky ? "'" . $v : $v;
				},
				$row
			);
			fputcsv( $h, $row, ',', '"', '' );
		}
		rewind( $h );
		$csv = stream_get_contents( $h );
		fclose( $h );
		return "\xEF\xBB\xBF" . $csv;
	}
}
