<?php
/**
 * Small database helpers shared by every class. All values go through
 * $wpdb->prepare or $wpdb's insert/update/delete.
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * DB helpers.
 */
class SW_DB {

	const TABLES = array( 'services', 'categories', 'locations', 'staff', 'service_staff', 'schedules', 'time_off', 'sessions', 'customers', 'bookings', 'coupons', 'price_rules', 'messages', 'waitlist' );

	/**
	 * Fixed "now" (Y-m-d H:i:s, site time) for tests; empty for the real clock.
	 *
	 * @var string
	 */
	public static $clock = '';

	/**
	 * Full table name.
	 *
	 * @param string $name Short name.
	 * @return string
	 */
	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'sw_' . $name;
	}

	/**
	 * One row by ID.
	 *
	 * @param string $table Short name.
	 * @param int    $id    ID.
	 * @return array|null
	 */
	public static function find( $table, $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( $table ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Rows for a prepared query.
	 *
	 * @param string $sql  SQL with placeholders; {table} is replaced with full names.
	 * @param array  $args Values.
	 * @return array
	 */
	public static function rows( $sql, array $args = array() ) {
		global $wpdb;
		$sql = self::expand( $sql );
		return $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * First column of the first row.
	 *
	 * @param string $sql  SQL.
	 * @param array  $args Values.
	 * @return string|null
	 */
	public static function value( $sql, array $args = array() ) {
		global $wpdb;
		$sql = self::expand( $sql );
		return $wpdb->get_var( $args ? $wpdb->prepare( $sql, $args ) : $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Runs a change (UPDATE, DELETE) and returns the rows affected.
	 *
	 * @param string $sql  SQL.
	 * @param array  $args Values.
	 * @return int
	 */
	public static function exec( $sql, array $args = array() ) {
		global $wpdb;
		$sql = self::expand( $sql );
		return (int) $wpdb->query( $args ? $wpdb->prepare( $sql, $args ) : $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Replaces {services} style markers with real table names.
	 *
	 * @param string $sql SQL.
	 * @return string
	 */
	private static function expand( $sql ) {
		return preg_replace_callback( '/\{([a-z_]+)\}/', fn( $m ) => self::t( $m[1] ), $sql );
	}

	/**
	 * Insert and return the new ID.
	 *
	 * @param string $table Short name.
	 * @param array  $data  Columns.
	 * @return int
	 */
	public static function insert( $table, array $data ) {
		global $wpdb;
		$wpdb->insert( self::t( $table ), $data );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Update by ID.
	 *
	 * @param string $table Short name.
	 * @param int    $id    ID.
	 * @param array  $data  Columns.
	 */
	public static function update( $table, $id, array $data ) {
		global $wpdb;
		$wpdb->update( self::t( $table ), $data, array( 'id' => (int) $id ) );
	}

	/**
	 * Delete matching rows.
	 *
	 * @param string $table Short name.
	 * @param array  $where Conditions.
	 * @return int
	 */
	public static function delete( $table, array $where ) {
		global $wpdb;
		return (int) $wpdb->delete( self::t( $table ), $where );
	}

	/**
	 * "IN (%d,%d)" placeholder list for integer IDs.
	 *
	 * @param array $ids IDs.
	 * @return string
	 */
	public static function in( array $ids ) {
		return implode( ',', array_fill( 0, max( 1, count( $ids ) ), '%d' ) );
	}

	/**
	 * Decodes a JSON column.
	 *
	 * @param string|null $json JSON.
	 * @return array
	 */
	public static function json( $json ) {
		$v = $json ? json_decode( $json, true ) : null;
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Current local time in the site's time zone.
	 *
	 * @param string $modify Optional modifier, e.g. "+2 hours".
	 * @return string Y-m-d H:i:s.
	 */
	public static function now( $modify = '' ) {
		$d = new DateTimeImmutable( self::$clock ? self::$clock : 'now', wp_timezone() );
		return ( $modify ? $d->modify( $modify ) : $d )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Today in the site's time zone.
	 *
	 * @return string Y-m-d.
	 */
	public static function today() {
		return substr( self::now(), 0, 10 );
	}

	/**
	 * Valid Y-m-d or null.
	 *
	 * @param mixed $value Value.
	 * @return string|null
	 */
	public static function date( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		$d     = DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
		return $d && $d->format( 'Y-m-d' ) === $value ? $value : null;
	}

	/**
	 * Valid H:i or null.
	 *
	 * @param mixed $value Value.
	 * @return string|null
	 */
	public static function time( $value ) {
		return is_string( $value ) && preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $value ) ? $value : null;
	}

	/**
	 * Minutes since midnight for H:i.
	 *
	 * @param string $hm H:i.
	 * @return int
	 */
	public static function minutes( $hm ) {
		return (int) substr( $hm, 0, 2 ) * 60 + (int) substr( $hm, 3, 2 );
	}

	/**
	 * H:i for minutes since midnight (1440 stays "24:00").
	 *
	 * @param int $m Minutes.
	 * @return string
	 */
	public static function hm( $m ) {
		return sprintf( '%02d:%02d', intdiv( $m, 60 ), $m % 60 );
	}

	/**
	 * Adds days to Y-m-d.
	 *
	 * @param string $date Y-m-d.
	 * @param int    $days Days.
	 * @return string
	 */
	public static function add_days( $date, $days ) {
		return gmdate( 'Y-m-d', strtotime( $date . ' 12:00:00 UTC' ) + $days * DAY_IN_SECONDS );
	}

	/**
	 * ISO weekday 1 (Mon) to 7 (Sun).
	 *
	 * @param string $date Y-m-d.
	 * @return int
	 */
	public static function weekday( $date ) {
		return (int) gmdate( 'N', strtotime( $date . ' 12:00:00 UTC' ) );
	}

	/**
	 * Nights between two dates.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return int
	 */
	public static function nights( $from, $to ) {
		return (int) round( ( strtotime( $to . ' 12:00:00 UTC' ) - strtotime( $from . ' 12:00:00 UTC' ) ) / DAY_IN_SECONDS );
	}
}
