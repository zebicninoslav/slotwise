<?php
/**
 * The availability engine.
 *
 * Appointments: for each staff member who performs the service, take their
 * working periods for the day, remove time off, then remove what is already
 * booked (with each booking's buffers) and sessions they lead. Slots are laid
 * on a grid (the service's step) and must fit with this service's buffers.
 * Group services (capacity > 1) let several bookings share the same start.
 *
 * Events: sessions with seats; seats left = capacity - booked.
 *
 * Rentals: each date is a night (or a day) of a resource with N units; a stay
 * needs enough free units on every date it covers.
 *
 * "Active" bookings are pending or approved ones that are not an expired
 * payment hold.
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Availability.
 */
class SW_Availability {

	/**
	 * When set, only bookings created before this ID count. Used for the
	 * re-check right after saving, so the earlier of two simultaneous
	 * bookings keeps the place.
	 *
	 * @var int
	 */
	public static $before = 0;

	/**
	 * SQL condition for bookings that take capacity.
	 *
	 * @return string
	 */
	public static function active_sql() {
		$sql = "status IN ('pending','approved') AND ( hold_until IS NULL OR hold_until > '" . esc_sql( SW_DB::now() ) . "' )";
		return self::$before ? $sql . ' AND id < ' . (int) self::$before : $sql;
	}

	/**
	 * Earliest bookable moment for guests.
	 *
	 * @param array $svc Service.
	 * @return string Y-m-d H:i:s.
	 */
	public static function earliest( array $svc ) {
		return SW_DB::now( '+' . (int) $svc['minNotice'] . ' hours' );
	}

	/**
	 * Last bookable date for guests.
	 *
	 * @param array $svc Service.
	 * @return string Y-m-d.
	 */
	public static function latest( array $svc ) {
		return SW_DB::add_days( SW_DB::today(), (int) $svc['maxAdvance'] );
	}

	/**
	 * Staff who can take this service (0 = the business itself when the
	 * service has no staff assigned).
	 *
	 * @param array $svc Service.
	 * @return int[]
	 */
	public static function staff_for( array $svc ) {
		if ( ! $svc['staff'] ) {
			return array( 0 );
		}
		$active = array_map( 'intval', array_column( SW_DB::rows( "SELECT id FROM {staff} WHERE status = 'active' AND id IN (" . SW_DB::in( $svc['staff'] ) . ')', $svc['staff'] ), 'id' ) );
		return array_values( array_intersect( $svc['staff'], $active ) );
	}

	// ------------------------------------------------------------------
	// Appointments
	// ------------------------------------------------------------------

	/**
	 * Free start times on a date.
	 *
	 * @param array  $svc    Service.
	 * @param string $date   Y-m-d.
	 * @param int    $staff  Only this staff member (0 = anyone).
	 * @param int    $qty    Seats needed (group services).
	 * @param array  $opts   ignore: booking ID to leave out (rescheduling); staff_mode: ignore notice and booking window.
	 * @return array [ [ 'time' => 'H:i', 'staff' => [ids], 'left' => int ], ... ]
	 */
	public static function slots( array $svc, $date, $staff = 0, $qty = 1, array $opts = array() ) {
		$staff_mode = ! empty( $opts['staff_mode'] );
		$ignore     = (int) ( $opts['ignore'] ?? 0 );
		if ( ! $staff_mode && ( $date < SW_DB::today() || $date > self::latest( $svc ) ) ) {
			return array();
		}
		$people = self::staff_for( $svc );
		if ( $staff ) {
			$people = in_array( (int) $staff, $people, true ) ? array( (int) $staff ) : array();
		}
		$earliest = $staff_mode ? '' : self::earliest( $svc );
		$step     = $svc['step'] ? $svc['step'] : (int) SW_Settings::get( 'step' );
		$dur      = $svc['duration'];
		$by_time  = array();

		foreach ( $people as $sid ) {
			$working = SW_Schedule::working( $sid, $date, $svc['id'] );
			if ( ! $working ) {
				continue;
			}
			list( $busy, $groups ) = self::busy( $svc, $sid, $date, $ignore );
			foreach ( $working as $period ) {
				for ( $t = $period[0]; $t + $dur <= $period[1]; $t += $step ) {
					$start = $date . ' ' . SW_DB::hm( $t ) . ':00';
					if ( $earliest && $start < $earliest ) {
						continue;
					}
					$a = $t - $svc['bufferBefore'];
					$b = $t + $dur + $svc['bufferAfter'];
					$clash = false;
					foreach ( $busy as $blk ) {
						if ( $blk[0] < $b && $blk[1] > $a && ! ( $svc['capacity'] > 1 && isset( $groups[ $t ] ) && $blk[2] === $svc['id'] && $blk[3] === $t ) ) {
							$clash = true;
							break;
						}
					}
					if ( $clash ) {
						continue;
					}
					$left = $svc['capacity'] - ( $groups[ $t ] ?? 0 );
					if ( $left < $qty ) {
						continue;
					}
					$key = SW_DB::hm( $t );
					if ( ! isset( $by_time[ $key ] ) ) {
						$by_time[ $key ] = array(
							'time'  => $key,
							'staff' => array(),
							'left'  => 0,
						);
					}
					$by_time[ $key ]['staff'][] = $sid;
					$by_time[ $key ]['left']    = max( $by_time[ $key ]['left'], $left );
				}
			}
		}
		ksort( $by_time );
		return array_values( $by_time );
	}

	/**
	 * Busy blocks for one staff member on a date, in minutes, with the
	 * buffers of each booking. Also returns seats already taken per start
	 * time for this (group) service.
	 *
	 * @param array  $svc    Service.
	 * @param int    $sid    Staff (0 = this service as its own resource).
	 * @param string $date   Y-m-d.
	 * @param int    $ignore Booking ID to leave out.
	 * @return array [ blocks [ [a, b, serviceId, startMin] ], groups [ startMin => seats ] ]
	 */
	private static function busy( array $svc, $sid, $date, $ignore ) {
		$day_start = $date . ' 00:00:00';
		$day_end   = SW_DB::add_days( $date, 1 ) . ' 00:00:00';
		$where     = $sid ? 'staff_id = %d' : 'staff_id = 0 AND service_id = %d';
		$rows      = SW_DB::rows(
			"SELECT id, service_id, start_at, end_at, buffer_before, buffer_after, quantity FROM {bookings}
			WHERE $where AND start_at < %s AND end_at > %s AND id <> %d AND type = 'appointment' AND " . self::active_sql(),
			array( $sid ? $sid : $svc['id'], $day_end, $day_start, $ignore )
		);
		$blocks = array();
		$groups = array();
		$base   = strtotime( $day_start . ' UTC' );
		$min    = static fn( $dt ) => (int) round( ( strtotime( $dt . ' UTC' ) - $base ) / 60 );
		foreach ( $rows as $r ) {
			$s        = $min( $r['start_at'] );
			$blocks[] = array( $s - (int) $r['buffer_before'], $min( $r['end_at'] ) + (int) $r['buffer_after'], (int) $r['service_id'], $s );
			if ( (int) $r['service_id'] === $svc['id'] ) {
				$groups[ $s ] = ( $groups[ $s ] ?? 0 ) + (int) $r['quantity'];
			}
		}
		if ( $sid ) {
			// Sessions this person leads (classes, tours) block their time too.
			$sessions = SW_DB::rows( "SELECT start_at, end_at FROM {sessions} WHERE staff_id = %d AND status = 'active' AND start_at < %s AND end_at > %s", array( $sid, $day_end, $day_start ) );
			foreach ( $sessions as $s ) {
				$blocks[] = array( $min( $s['start_at'] ), $min( $s['end_at'] ), 0, -1 );
			}
		}
		return array( $blocks, $groups );
	}

	/**
	 * Picks who takes an "anyone" booking: the least busy person that day.
	 *
	 * @param array  $candidates Staff IDs free at that time.
	 * @param string $date       Y-m-d.
	 * @return int
	 */
	public static function pick_staff( array $candidates, $date ) {
		if ( count( $candidates ) < 2 ) {
			return (int) ( $candidates[0] ?? 0 );
		}
		$counts = array();
		foreach ( SW_DB::rows( "SELECT staff_id, COUNT(*) AS n FROM {bookings} WHERE staff_id IN (" . SW_DB::in( $candidates ) . ") AND start_at >= %s AND start_at < %s AND " . self::active_sql() . ' GROUP BY staff_id', array_merge( $candidates, array( $date . ' 00:00:00', SW_DB::add_days( $date, 1 ) . ' 00:00:00' ) ) ) as $r ) {
			$counts[ (int) $r['staff_id'] ] = (int) $r['n'];
		}
		usort( $candidates, fn( $a, $b ) => ( ( $counts[ $a ] ?? 0 ) <=> ( $counts[ $b ] ?? 0 ) ) ?: $a <=> $b );
		return (int) $candidates[0];
	}

	// ------------------------------------------------------------------
	// Events
	// ------------------------------------------------------------------

	/**
	 * Sessions in a date range with seats left.
	 *
	 * @param array  $svc        Service.
	 * @param string $from       Y-m-d.
	 * @param string $to         Y-m-d (inclusive).
	 * @param bool   $staff_mode Include past and closed sessions.
	 * @param int    $ignore     Booking to leave out of the seat counts.
	 * @return array
	 */
	public static function sessions( array $svc, $from, $to, $staff_mode = false, $ignore = 0 ) {
		$rows = SW_DB::rows(
			"SELECT * FROM {sessions} WHERE service_id = %d AND start_at >= %s AND start_at < %s" . ( $staff_mode ? '' : " AND status = 'active'" ) . ' ORDER BY start_at ASC',
			array( $svc['id'], $from . ' 00:00:00', SW_DB::add_days( $to, 1 ) . ' 00:00:00' )
		);
		if ( ! $rows ) {
			return array();
		}
		$ids  = array_map( 'intval', array_column( $rows, 'id' ) );
		$used = array();
		foreach ( SW_DB::rows( 'SELECT session_id, SUM(quantity) AS seats FROM {bookings} WHERE session_id IN (' . SW_DB::in( $ids ) . ') AND id <> %d AND ' . self::active_sql() . ' GROUP BY session_id', array_merge( $ids, array( (int) $ignore ) ) ) as $r ) {
			$used[ (int) $r['session_id'] ] = (int) $r['seats'];
		}
		$earliest = self::earliest( $svc );
		$latest   = self::latest( $svc );
		$out      = array();
		foreach ( $rows as $r ) {
			$date = substr( $r['start_at'], 0, 10 );
			if ( ! $staff_mode && ( $r['start_at'] < $earliest || $date > $latest || SW_Schedule::closed_all_day( $svc['id'], $date ) ) ) {
				continue;
			}
			$out[] = self::format_session( $r, $used[ (int) $r['id'] ] ?? 0 );
		}
		return $out;
	}

	/**
	 * Session for the API.
	 *
	 * @param array $r    Row.
	 * @param int   $used Seats booked.
	 * @return array
	 */
	public static function format_session( array $r, $used ) {
		return array(
			'id'         => (int) $r['id'],
			'serviceId'  => (int) $r['service_id'],
			'staffId'    => (int) $r['staff_id'],
			'locationId' => (int) $r['location_id'],
			'date'       => substr( $r['start_at'], 0, 10 ),
			'start'      => substr( $r['start_at'], 11, 5 ),
			'end'        => substr( $r['end_at'], 11, 5 ),
			'endDate'    => substr( $r['end_at'], 0, 10 ),
			'capacity'   => (int) $r['capacity'],
			'booked'     => (int) $used,
			'left'       => max( 0, (int) $r['capacity'] - (int) $used ),
			'status'     => $r['status'],
			'note'       => $r['note'],
		);
	}

	/**
	 * Seats left in one session, or why it can't be booked.
	 *
	 * @param array $svc        Service.
	 * @param int   $session_id Session.
	 * @param bool  $staff_mode Staff booking.
	 * @param int   $ignore     Booking to leave out.
	 * @return array|WP_Error Session with "left".
	 */
	public static function session_left( array $svc, $session_id, $staff_mode = false, $ignore = 0 ) {
		$r = SW_DB::find( 'sessions', (int) $session_id );
		if ( ! $r || (int) $r['service_id'] !== $svc['id'] || ( 'active' !== $r['status'] && ! $staff_mode ) ) {
			return new WP_Error( 'sw_session', __( 'Please choose a date for this event.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$date = substr( $r['start_at'], 0, 10 );
		if ( ! $staff_mode && ( $r['start_at'] < self::earliest( $svc ) || $date > self::latest( $svc ) || SW_Schedule::closed_all_day( $svc['id'], $date ) ) ) {
			return new WP_Error( 'sw_late', __( 'This date can no longer be booked online.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$used = (int) SW_DB::value( 'SELECT COALESCE(SUM(quantity),0) FROM {bookings} WHERE session_id = %d AND id <> %d AND ' . self::active_sql(), array( $r['id'], $ignore ) );
		return self::format_session( $r, $used );
	}

	// ------------------------------------------------------------------
	// Rentals
	// ------------------------------------------------------------------

	/**
	 * Units left per date.
	 *
	 * @param array  $svc    Service.
	 * @param string $from   Y-m-d.
	 * @param string $to     Y-m-d (inclusive).
	 * @param int    $ignore Booking to leave out.
	 * @return array [ 'Y-m-d' => [ left, closed ] ]
	 */
	public static function units( array $svc, $from, $to, $ignore = 0 ) {
		$rows = SW_DB::rows(
			'SELECT start_at, end_at, quantity FROM {bookings} WHERE service_id = %d AND id <> %d AND start_at < %s AND end_at > %s AND ' . self::active_sql(),
			array( $svc['id'], $ignore, SW_DB::add_days( $to, 1 ) . ' 00:00:00', $from . ' 00:00:00' )
		);
		$out = array();
		for ( $d = $from; $d <= $to; $d = SW_DB::add_days( $d, 1 ) ) {
			$used = 0;
			foreach ( $rows as $r ) {
				if ( substr( $r['start_at'], 0, 10 ) <= $d && $d < self::rental_end_date( $r['end_at'] ) ) {
					$used += (int) $r['quantity'];
				}
			}
			$out[ $d ] = array( max( 0, $svc['capacity'] - $used ), SW_Schedule::closed_all_day( $svc['id'], $d ) );
		}
		return $out;
	}

	/**
	 * First date a stay no longer occupies (check-out date for nights, the
	 * day after the last day for day rentals stored at midnight).
	 *
	 * @param string $end_at End datetime.
	 * @return string Y-m-d.
	 */
	public static function rental_end_date( $end_at ) {
		return substr( $end_at, 0, 10 );
	}

	/**
	 * Checks a stay: [from, until) where until is the check-out date (nights)
	 * or the day after the last day (days).
	 *
	 * @param array  $svc        Service.
	 * @param string $from       Y-m-d.
	 * @param string $until      Y-m-d (exclusive).
	 * @param int    $qty        Units.
	 * @param bool   $staff_mode Staff booking.
	 * @param int    $ignore     Booking to leave out.
	 * @return true|WP_Error
	 */
	public static function check_stay( array $svc, $from, $until, $qty, $staff_mode = false, $ignore = 0 ) {
		$r      = $svc['rental'];
		$nights = SW_DB::nights( $from, $until );
		if ( $nights < 1 ) {
			return new WP_Error( 'sw_dates', __( 'Please choose your dates.', 'slotwise' ), array( 'status' => 400 ) );
		}
		if ( ! $staff_mode ) {
			$unit = 'day' === $r['unit'];
			if ( $nights < $r['minNights'] ) {
				/* translators: %d: number */
				return new WP_Error( 'sw_min', sprintf( $unit ? _n( 'The minimum is %d day.', 'The minimum is %d days.', $r['minNights'], 'slotwise' ) : _n( 'The minimum stay is %d night.', 'The minimum stay is %d nights.', $r['minNights'], 'slotwise' ), $r['minNights'] ), array( 'status' => 400 ) );
			}
			if ( $nights > $r['maxNights'] ) {
				/* translators: %d: number */
				return new WP_Error( 'sw_max', sprintf( $unit ? __( 'The maximum is %d days.', 'slotwise' ) : __( 'The maximum stay is %d nights.', 'slotwise' ), $r['maxNights'] ), array( 'status' => 400 ) );
			}
			$earliest = self::earliest( $svc );
			$too_soon = $unit ? $from < substr( $earliest, 0, 10 ) : $from . ' ' . $r['checkIn'] . ':00' < $earliest;
			if ( $from < SW_DB::today() || $too_soon || $from > self::latest( $svc ) ) {
				return new WP_Error( 'sw_late', __( 'These dates can no longer be booked online.', 'slotwise' ), array( 'status' => 400 ) );
			}
			if ( ! in_array( SW_DB::weekday( $from ), $r['checkInDays'], true ) ) {
				return new WP_Error( 'sw_checkin', __( 'Arrival is not possible on that day of the week.', 'slotwise' ), array( 'status' => 400 ) );
			}
		}
		foreach ( self::units( $svc, $from, SW_DB::add_days( $until, -1 ), $ignore ) as $d => $u ) {
			if ( $u[1] && ! $staff_mode ) {
				return new WP_Error( 'sw_closed', __( 'Some of these dates are not available.', 'slotwise' ), array( 'status' => 409 ) );
			}
			if ( $u[0] < $qty ) {
				return new WP_Error(
					'sw_full',
					$u[0] > 0
						/* translators: 1: units left, 2: date */
						? sprintf( _n( 'Only %1$d left on %2$s.', 'Only %1$d left on %2$s.', $u[0], 'slotwise' ), $u[0], $d )
						/* translators: %s: date */
						: sprintf( __( 'Fully booked on %s. Please choose other dates.', 'slotwise' ), $d ),
					array( 'status' => 409, 'date' => $d, 'left' => $u[0] )
				);
			}
		}
		return true;
	}

	// ------------------------------------------------------------------
	// Month view for the booking calendar
	// ------------------------------------------------------------------

	/**
	 * Every day of a month with its state for the guest calendar.
	 *
	 * @param array  $svc   Service.
	 * @param string $month Y-m.
	 * @param int    $staff Staff filter (appointments).
	 * @param int    $qty    Seats/units needed.
	 * @param int    $ignore Booking to leave out (the customer moving it).
	 * @return array
	 */
	public static function month( array $svc, $month, $staff = 0, $qty = 1, $ignore = 0 ) {
		$first = $month . '-01';
		$last  = gmdate( 'Y-m-t', strtotime( $first . ' 12:00:00 UTC' ) );
		$today = SW_DB::today();
		$max   = self::latest( $svc );
		$days  = array();

		if ( 'event' === $svc['type'] ) {
			$by_day = array();
			foreach ( self::sessions( $svc, $first, $last, false, $ignore ) as $s ) {
				$by_day[ $s['date'] ][] = $s;
			}
			for ( $d = $first; $d <= $last; $d = SW_DB::add_days( $d, 1 ) ) {
				$list   = $by_day[ $d ] ?? array();
				$open   = array_filter( $list, fn( $s ) => $s['left'] >= $qty );
				$days[] = array(
					'date'     => $d,
					'status'   => $open ? 'open' : ( $list ? 'full' : 'unavailable' ),
					'sessions' => $list,
				);
			}
			return $days;
		}

		if ( 'rental' === $svc['type'] ) {
			$r     = $svc['rental'];
			$units = self::units( $svc, $first, $last, $ignore );
			foreach ( $units as $d => $u ) {
				$bookable = $d >= $today && $d <= $max;
				$days[]   = array(
					'date'     => $d,
					'status'   => ! $bookable ? 'unavailable' : ( $u[1] ? 'closed' : ( $u[0] >= $qty ? 'open' : 'full' ) ),
					'left'     => $u[0],
					'checkIn'  => $bookable && ! $u[1] && $u[0] >= $qty && in_array( SW_DB::weekday( $d ), $r['checkInDays'], true ),
				);
			}
			return $days;
		}

		for ( $d = $first; $d <= $last; $d = SW_DB::add_days( $d, 1 ) ) {
			$status = 'unavailable';
			if ( $d >= $today && $d <= $max ) {
				if ( SW_Schedule::closed_all_day( $svc['id'], $d ) ) {
					$status = 'closed';
				} else {
					$slots  = self::slots( $svc, $d, $staff, $qty, array( 'ignore' => $ignore ) );
					$status = $slots ? 'open' : ( self::has_hours( $svc, $d, $staff ) ? 'full' : 'unavailable' );
				}
			}
			$days[] = array(
				'date'   => $d,
				'status' => $status,
			);
		}
		return $days;
	}

	/**
	 * Whether anyone works that day (to tell "full" from "not working").
	 *
	 * @param array  $svc   Service.
	 * @param string $date  Y-m-d.
	 * @param int    $staff Staff filter.
	 * @return bool
	 */
	private static function has_hours( array $svc, $date, $staff ) {
		foreach ( $staff ? array( $staff ) : self::staff_for( $svc ) as $sid ) {
			if ( SW_Schedule::working( $sid, $date, $svc['id'] ) ) {
				return true;
			}
		}
		return false;
	}
}
