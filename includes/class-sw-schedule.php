<?php
/**
 * Weekly working hours and time off.
 *
 * A week is stored as rows of (weekday, start, end); a day with a lunch break
 * simply has two rows. Staff without their own rows follow the business
 * hours. Time off can belong to one staff member, to one service (a rental
 * in maintenance), or to everyone (a public holiday: staff 0, service 0).
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Schedule.
 */
class SW_Schedule {

	/**
	 * Weekly hours: [ weekday => [ [ 'H:i', 'H:i' ], ... ] ], only working days.
	 *
	 * @param string $owner business | staff.
	 * @param int    $id    Owner ID (0 for business).
	 * @return array
	 */
	public static function week( $owner, $id ) {
		$rows = SW_DB::rows( 'SELECT weekday, start_time, end_time FROM {schedules} WHERE owner_type = %s AND owner_id = %d ORDER BY weekday ASC, start_time ASC', array( $owner, $id ) );
		$week = array();
		foreach ( $rows as $r ) {
			$week[ (int) $r['weekday'] ][] = array( $r['start_time'], $r['end_time'] );
		}
		return $week;
	}

	/**
	 * Replaces weekly hours after checking them.
	 *
	 * @param string $owner business | staff.
	 * @param int    $id    Owner ID.
	 * @param array  $week  [ weekday => [ [start, end], ... ] ] (or a list of { start, end } objects).
	 * @return array|WP_Error Saved week.
	 */
	public static function save_week( $owner, $id, array $week ) {
		$clean = array();
		foreach ( $week as $day => $ranges ) {
			$day = (int) $day;
			if ( $day < 1 || $day > 7 || ! is_array( $ranges ) ) {
				continue;
			}
			$list = array();
			foreach ( $ranges as $r ) {
				$start = SW_DB::time( is_array( $r ) ? ( $r[0] ?? $r['start'] ?? '' ) : '' );
				$end   = is_array( $r ) ? ( $r[1] ?? $r['end'] ?? '' ) : '';
				$end   = '24:00' === $end ? '24:00' : SW_DB::time( $end );
				if ( ! $start || ! $end ) {
					return new WP_Error( 'sw_hours', __( 'Use times like 09:00 for working hours.', 'slotwise' ), array( 'status' => 400 ) );
				}
				if ( $start >= $end ) {
					return new WP_Error( 'sw_hours', __( 'Each working period must end after it starts.', 'slotwise' ), array( 'status' => 400 ) );
				}
				$list[] = array( $start, $end );
			}
			usort( $list, fn( $a, $b ) => strcmp( $a[0], $b[0] ) );
			for ( $i = 1; $i < count( $list ); $i++ ) {
				if ( $list[ $i ][0] < $list[ $i - 1 ][1] ) {
					return new WP_Error( 'sw_hours', __( 'Working periods on the same day must not overlap.', 'slotwise' ), array( 'status' => 400 ) );
				}
			}
			if ( $list ) {
				$clean[ $day ] = $list;
			}
		}
		SW_DB::delete( 'schedules', array( 'owner_type' => $owner, 'owner_id' => (int) $id ) );
		foreach ( $clean as $day => $list ) {
			foreach ( $list as $r ) {
				SW_DB::insert(
					'schedules',
					array(
						'owner_type' => $owner,
						'owner_id'   => (int) $id,
						'weekday'    => $day,
						'start_time' => $r[0],
						'end_time'   => $r[1],
					)
				);
			}
		}
		return $clean;
	}

	/**
	 * Working periods in minutes for a staff member on a date, after time off.
	 * Staff 0 means "the business itself" (used for services without staff).
	 *
	 * @param int    $staff_id   Staff or 0.
	 * @param string $date       Y-m-d.
	 * @param int    $service_id Service (for service closures).
	 * @return array [ [ startMin, endMin ], ... ]
	 */
	public static function working( $staff_id, $date, $service_id = 0 ) {
		$week = $staff_id ? self::week( 'staff', $staff_id ) : array();
		if ( ! $week ) {
			$week = self::week( 'business', 0 );
		}
		$day = array_map(
			fn( $r ) => array( SW_DB::minutes( $r[0] ), '24:00' === $r[1] ? 1440 : SW_DB::minutes( $r[1] ) ),
			$week[ SW_DB::weekday( $date ) ] ?? array()
		);
		$off = self::off_on( $staff_id, $service_id, $date );
		if ( $staff_id ) {
			// Busy times from outside, such as the person's Google Calendar.
			$off = (array) apply_filters( 'slotwise_staff_busy', $off, (int) $staff_id, $date );
		}
		foreach ( $off as $p ) {
			$day = self::subtract( $day, $p[0], $p[1] );
		}
		return $day;
	}

	/**
	 * Time off that touches a date for this staff/service (or everyone), in minutes.
	 *
	 * @param int    $staff_id   Staff.
	 * @param int    $service_id Service.
	 * @param string $date       Y-m-d.
	 * @return array
	 */
	public static function off_on( $staff_id, $service_id, $date ) {
		$rows = SW_DB::rows(
			'SELECT start_time, end_time FROM {time_off}
			WHERE date_from <= %s AND date_to >= %s
			AND ( ( staff_id = 0 AND service_id = 0 ) OR ( %d > 0 AND staff_id = %d ) OR ( %d > 0 AND service_id = %d ) )',
			array( $date, $date, $staff_id, $staff_id, $service_id, $service_id )
		);
		return array_map(
			fn( $r ) => $r['start_time'] ? array( SW_DB::minutes( $r['start_time'] ), SW_DB::minutes( $r['end_time'] ) ) : array( 0, 1440 ),
			$rows
		);
	}

	/**
	 * Whether a whole date is closed (everyone or this service).
	 *
	 * @param int    $service_id Service.
	 * @param string $date       Y-m-d.
	 * @return bool
	 */
	public static function closed_all_day( $service_id, $date ) {
		return (bool) SW_DB::value(
			'SELECT COUNT(*) FROM {time_off} WHERE date_from <= %s AND date_to >= %s AND start_time IS NULL AND staff_id = 0 AND ( service_id = 0 OR service_id = %d )',
			array( $date, $date, $service_id )
		);
	}

	/**
	 * Removes [a, b) from a list of periods.
	 *
	 * @param array $periods Periods.
	 * @param int   $a       Start.
	 * @param int   $b       End.
	 * @return array
	 */
	public static function subtract( array $periods, $a, $b ) {
		$out = array();
		foreach ( $periods as $p ) {
			if ( $b <= $p[0] || $a >= $p[1] ) {
				$out[] = $p;
				continue;
			}
			if ( $a > $p[0] ) {
				$out[] = array( $p[0], $a );
			}
			if ( $b < $p[1] ) {
				$out[] = array( $b, $p[1] );
			}
		}
		return $out;
	}

	/**
	 * Time off list for admin screens.
	 *
	 * @param int    $staff_id   Staff (0 with service 0 = business closures).
	 * @param int    $service_id Service.
	 * @param string $from       Only entries ending on or after this date.
	 * @return array
	 */
	public static function time_off_list( $staff_id, $service_id, $from ) {
		$rows = SW_DB::rows( 'SELECT * FROM {time_off} WHERE staff_id = %d AND service_id = %d AND date_to >= %s ORDER BY date_from ASC', array( $staff_id, $service_id, $from ) );
		return array_map( array( __CLASS__, 'format_off' ), $rows );
	}

	/**
	 * Time off in a date range, for the calendar.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return array
	 */
	public static function time_off_between( $from, $to ) {
		$rows = SW_DB::rows( 'SELECT * FROM {time_off} WHERE date_from <= %s AND date_to >= %s ORDER BY date_from ASC', array( $to, $from ) );
		return array_map( array( __CLASS__, 'format_off' ), $rows );
	}

	/**
	 * Time off for the API.
	 *
	 * @param array $r Row.
	 * @return array
	 */
	public static function format_off( array $r ) {
		return array(
			'id'        => (int) $r['id'],
			'staffId'   => (int) $r['staff_id'],
			'serviceId' => (int) $r['service_id'],
			'from'      => $r['date_from'],
			'to'        => $r['date_to'],
			'start'     => $r['start_time'],
			'end'       => $r['end_time'],
			'note'      => $r['note'],
		);
	}

	/**
	 * Adds time off.
	 *
	 * @param array $in staffId, serviceId, from, to, start, end, note.
	 * @return array|WP_Error
	 */
	public static function add_time_off( array $in ) {
		$from = SW_DB::date( $in['from'] ?? '' );
		$to   = SW_DB::date( $in['to'] ?? '' ) ?? $from;
		if ( ! $from || $to < $from ) {
			return new WP_Error( 'sw_dates', __( 'Please choose valid dates.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$start = SW_DB::time( $in['start'] ?? '' );
		$end   = SW_DB::time( $in['end'] ?? '' );
		if ( ( $start xor $end ) || ( $start && $start >= $end ) ) {
			return new WP_Error( 'sw_hours', __( 'Leave both times empty for whole days, or give a start before the end.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$staff   = (int) ( $in['staffId'] ?? 0 );
		$service = (int) ( $in['serviceId'] ?? 0 );
		if ( ( $staff && ! SW_DB::find( 'staff', $staff ) ) || ( $service && ! SW_DB::find( 'services', $service ) ) ) {
			return SW_Catalog::not_found();
		}
		$id = SW_DB::insert(
			'time_off',
			array(
				'staff_id'   => $staff,
				'service_id' => $service,
				'date_from'  => $from,
				'date_to'    => $to,
				'start_time' => $start,
				'end_time'   => $end,
				'note'       => mb_substr( sanitize_text_field( (string) ( $in['note'] ?? '' ) ), 0, 190 ),
			)
		);
		return self::format_off( SW_DB::find( 'time_off', $id ) );
	}

	/**
	 * Removes time off.
	 *
	 * @param int $id ID.
	 * @return bool
	 */
	public static function delete_time_off( $id ) {
		return (bool) SW_DB::delete( 'time_off', array( 'id' => (int) $id ) );
	}
}
