<?php
/**
 * Pricing: extras, price rules, coupons, deposits and the quote.
 *
 * A quote turns a planned booking into lines a customer can read:
 *
 *   Haircut                     25.00
 *   Saturday price              +5.00
 *   Hair wash × 1                5.00
 *   Coupon SPRING10             -3.50
 *   Total                       31.50
 *   Pay now (deposit 30%)        9.45
 *
 * Rules change the unit price per date, so a stay over a weekend in high
 * season is priced night by night. Group and long-stay rules use the same
 * mechanism with a minimum number of guests or nights.
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pricing.
 */
class SW_Pricing {

	const ADJUST = array( 'percent', 'fixed', 'set' );

	// ------------------------------------------------------------------
	// Service options: extras and deposit
	// ------------------------------------------------------------------

	/**
	 * Cleans a service's extras.
	 *
	 * @param array  $list Raw extras.
	 * @param string $type Service type.
	 * @return array
	 */
	public static function clean_extras( array $list, $type = 'appointment' ) {
		$units = 'rental' === $type ? array( 'booking', 'person', 'night' ) : array( 'booking', 'person' );
		$out   = array();
		$ids   = array();
		foreach ( array_slice( $list, 0, 30 ) as $e ) {
			if ( ! is_array( $e ) ) {
				continue;
			}
			$name = sanitize_text_field( (string) ( $e['name'] ?? '' ) );
			if ( '' === $name ) {
				continue;
			}
			$id = sanitize_key( (string) ( $e['id'] ?? '' ) );
			if ( '' === $id || isset( $ids[ $id ] ) ) {
				$id = 'x' . substr( md5( $name . count( $out ) . microtime() ), 0, 7 );
			}
			$ids[ $id ] = true;
			$out[]      = array(
				'id'          => $id,
				'name'        => $name,
				'description' => mb_substr( sanitize_text_field( (string) ( $e['description'] ?? '' ) ), 0, 190 ),
				'price'       => round( max( 0, (float) ( $e['price'] ?? 0 ) ), 2 ),
				'unit'        => in_array( $e['unit'] ?? '', $units, true ) ? $e['unit'] : 'booking',
				'max'         => max( 1, min( 99, (int) ( $e['max'] ?? 1 ) ) ),
			);
		}
		return $out;
	}

	/**
	 * Cleans a deposit setting. On a service, an empty type means "as in settings".
	 *
	 * @param array $d       Raw.
	 * @param bool  $inherit Allow the "inherit" (empty) type.
	 * @return array
	 */
	public static function clean_deposit( array $d, $inherit = true ) {
		$types = $inherit ? array( '', 'none', 'percent', 'fixed' ) : array( 'none', 'percent', 'fixed' );
		$type  = (string) ( $d['type'] ?? '' );
		$type  = in_array( $type, $types, true ) ? $type : $types[0];
		$value = max( 0, (float) ( $d['value'] ?? 0 ) );
		if ( 'percent' === $type ) {
			$value = min( 100, $value );
		}
		return array(
			'type'  => $type,
			'value' => round( $value, 2 ),
		);
	}

	// ------------------------------------------------------------------
	// Price rules
	// ------------------------------------------------------------------

	/**
	 * All rules, in the order they apply.
	 *
	 * @param bool $active_only Only active rules.
	 * @return array
	 */
	public static function rules( $active_only = false ) {
		$rows = SW_DB::rows( 'SELECT * FROM {price_rules}' . ( $active_only ? ' WHERE active = 1' : '' ) . ' ORDER BY position ASC, id ASC' );
		return array_map( array( __CLASS__, 'format_rule' ), $rows );
	}

	/**
	 * Rule for the API.
	 *
	 * @param array $r Row.
	 * @return array
	 */
	public static function format_rule( array $r ) {
		return array(
			'id'        => (int) $r['id'],
			'name'      => $r['name'],
			'services'  => self::ids( $r['service_ids'] ),
			'from'      => $r['date_from'],
			'to'        => $r['date_to'],
			'weekdays'  => self::ids( $r['weekdays'] ),
			'minQty'    => (int) $r['min_qty'],
			'minNights' => (int) $r['min_nights'],
			'adjust'    => $r['adjust'],
			'amount'    => (float) $r['amount'],
			'active'    => (bool) (int) $r['active'],
			'position'  => (int) $r['position'],
		);
	}

	/**
	 * Saves a rule.
	 *
	 * @param array $in Fields.
	 * @param int   $id 0 to create.
	 * @return array|WP_Error
	 */
	public static function save_rule( array $in, $id = 0 ) {
		$name = sanitize_text_field( (string) ( $in['name'] ?? '' ) );
		if ( '' === $name ) {
			return new WP_Error( 'sw_name', __( 'Give the rule a name customers will understand, like "Weekend price".', 'slotwise' ), array( 'status' => 400 ) );
		}
		$from = SW_DB::date( $in['from'] ?? '' );
		$to   = SW_DB::date( $in['to'] ?? '' );
		if ( $from && $to && $to < $from ) {
			return new WP_Error( 'sw_dates', __( 'The end date is before the start date.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$adjust = in_array( $in['adjust'] ?? '', self::ADJUST, true ) ? $in['adjust'] : 'percent';
		$amount = round( (float) ( $in['amount'] ?? 0 ), 2 );
		if ( 'percent' === $adjust && $amount < -100 ) {
			$amount = -100;
		}
		if ( 'set' === $adjust && $amount < 0 ) {
			return new WP_Error( 'sw_amount', __( 'A price can not be negative.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$row = array(
			'name'        => $name,
			'service_ids' => implode( ',', self::ids( $in['services'] ?? array() ) ),
			'date_from'   => $from,
			'date_to'     => $to,
			'weekdays'    => implode( ',', array_filter( self::ids( $in['weekdays'] ?? array() ), fn( $d ) => $d >= 1 && $d <= 7 ) ),
			'min_qty'     => max( 0, min( 999, (int) ( $in['minQty'] ?? 0 ) ) ),
			'min_nights'  => max( 0, min( 365, (int) ( $in['minNights'] ?? 0 ) ) ),
			'adjust'      => $adjust,
			'amount'      => $amount,
			'active'      => isset( $in['active'] ) ? ( rest_sanitize_boolean( $in['active'] ) ? 1 : 0 ) : 1,
			'position'    => (int) ( $in['position'] ?? 0 ),
		);
		if ( $id ) {
			if ( ! SW_DB::find( 'price_rules', $id ) ) {
				return SW_Catalog::not_found();
			}
			SW_DB::update( 'price_rules', $id, $row );
		} else {
			$id = SW_DB::insert( 'price_rules', $row );
		}
		return self::format_rule( SW_DB::find( 'price_rules', $id ) );
	}

	/**
	 * Rules that apply to one date of a booking.
	 *
	 * @param array  $rules  Active rules.
	 * @param int    $svc_id Service.
	 * @param string $date   Y-m-d.
	 * @param int    $qty    Guests or units.
	 * @param int    $nights Nights (rentals).
	 * @return array
	 */
	private static function matching( array $rules, $svc_id, $date, $qty, $nights ) {
		return array_values(
			array_filter(
				$rules,
				fn( $r ) => ( ! $r['services'] || in_array( $svc_id, $r['services'], true ) )
					&& ( ! $r['from'] || $date >= $r['from'] )
					&& ( ! $r['to'] || $date <= $r['to'] )
					&& ( ! $r['weekdays'] || in_array( SW_DB::weekday( $date ), $r['weekdays'], true ) )
					&& $qty >= $r['minQty']
					&& $nights >= $r['minNights']
			)
		);
	}

	// ------------------------------------------------------------------
	// Coupons
	// ------------------------------------------------------------------

	/**
	 * All coupons with how often they were used.
	 *
	 * @return array
	 */
	public static function coupons() {
		$used = array();
		foreach ( SW_DB::rows( "SELECT coupon_id, COUNT(*) AS n FROM {bookings} WHERE coupon_id > 0 AND status IN ('pending','approved','no_show') GROUP BY coupon_id" ) as $r ) {
			$used[ (int) $r['coupon_id'] ] = (int) $r['n'];
		}
		return array_map( fn( $r ) => self::format_coupon( $r, $used[ (int) $r['id'] ] ?? 0 ), SW_DB::rows( 'SELECT * FROM {coupons} ORDER BY created_at DESC, id DESC' ) );
	}

	/**
	 * Coupon for the API.
	 *
	 * @param array $r    Row.
	 * @param int   $used Times used.
	 * @return array
	 */
	public static function format_coupon( array $r, $used = 0 ) {
		return array(
			'id'       => (int) $r['id'],
			'code'     => $r['code'],
			'kind'     => $r['kind'],
			'amount'   => (float) $r['amount'],
			'from'     => $r['valid_from'],
			'to'       => $r['valid_to'],
			'maxUses'  => (int) $r['max_uses'],
			'used'     => (int) $used,
			'minTotal' => (float) $r['min_total'],
			'services' => self::ids( $r['service_ids'] ),
			'active'   => (bool) (int) $r['active'],
			'note'     => $r['note'],
		);
	}

	/**
	 * Normalises a code: upper case, letters, digits and dashes.
	 *
	 * @param string $code Raw.
	 * @return string
	 */
	public static function normalize_code( $code ) {
		return substr( preg_replace( '/[^A-Z0-9_-]/', '', strtoupper( trim( (string) $code ) ) ), 0, 40 );
	}

	/**
	 * Saves a coupon.
	 *
	 * @param array $in Fields.
	 * @param int   $id 0 to create.
	 * @return array|WP_Error
	 */
	public static function save_coupon( array $in, $id = 0 ) {
		$code = self::normalize_code( $in['code'] ?? '' );
		if ( strlen( $code ) < 3 ) {
			return new WP_Error( 'sw_code', __( 'Use a code of at least 3 letters or digits.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$other = SW_DB::value( 'SELECT id FROM {coupons} WHERE code = %s AND id <> %d', array( $code, $id ) );
		if ( $other ) {
			return new WP_Error( 'sw_code_taken', __( 'Another coupon already uses this code.', 'slotwise' ), array( 'status' => 409 ) );
		}
		$kind   = 'fixed' === ( $in['kind'] ?? '' ) ? 'fixed' : 'percent';
		$amount = round( max( 0, (float) ( $in['amount'] ?? 0 ) ), 2 );
		if ( $amount <= 0 || ( 'percent' === $kind && $amount > 100 ) ) {
			return new WP_Error( 'sw_amount', __( 'Enter a discount above 0 (at most 100%).', 'slotwise' ), array( 'status' => 400 ) );
		}
		$from = SW_DB::date( $in['from'] ?? '' );
		$to   = SW_DB::date( $in['to'] ?? '' );
		if ( $from && $to && $to < $from ) {
			return new WP_Error( 'sw_dates', __( 'The end date is before the start date.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$row = array(
			'code'        => $code,
			'kind'        => $kind,
			'amount'      => $amount,
			'valid_from'  => $from,
			'valid_to'    => $to,
			'max_uses'    => max( 0, (int) ( $in['maxUses'] ?? 0 ) ),
			'min_total'   => round( max( 0, (float) ( $in['minTotal'] ?? 0 ) ), 2 ),
			'service_ids' => implode( ',', self::ids( $in['services'] ?? array() ) ),
			'active'      => isset( $in['active'] ) ? ( rest_sanitize_boolean( $in['active'] ) ? 1 : 0 ) : 1,
			'note'        => mb_substr( sanitize_text_field( (string) ( $in['note'] ?? '' ) ), 0, 190 ),
		);
		if ( $id ) {
			if ( ! SW_DB::find( 'coupons', $id ) ) {
				return SW_Catalog::not_found();
			}
			SW_DB::update( 'coupons', $id, $row );
		} else {
			$row['created_at'] = SW_DB::now();
			$id                = SW_DB::insert( 'coupons', $row );
		}
		return current( array_filter( self::coupons(), fn( $c ) => $c['id'] === (int) $id ) );
	}

	/**
	 * Finds a usable coupon for a booking, or explains why not.
	 *
	 * @param string $code     Code.
	 * @param array  $svc      Service.
	 * @param string $date     Booking date.
	 * @param float  $subtotal Amount before the coupon.
	 * @return array|WP_Error Formatted coupon.
	 */
	public static function find_coupon( $code, array $svc, $date, $subtotal ) {
		$code = self::normalize_code( $code );
		$rows = '' !== $code ? SW_DB::rows( 'SELECT * FROM {coupons} WHERE code = %s', array( $code ) ) : array();
		if ( ! $rows || ! (int) $rows[0]['active'] ) {
			return new WP_Error( 'sw_coupon', __( 'This code is not valid.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$c     = self::format_coupon( $rows[0], (int) SW_DB::value( "SELECT COUNT(*) FROM {bookings} WHERE coupon_id = %d AND status IN ('pending','approved','no_show')", array( $rows[0]['id'] ) ) );
		$today = SW_DB::today();
		if ( ( $c['from'] && $today < $c['from'] ) || ( $c['to'] && $today > $c['to'] ) ) {
			return new WP_Error( 'sw_coupon', __( 'This code has expired or is not active yet.', 'slotwise' ), array( 'status' => 400 ) );
		}
		if ( $c['maxUses'] && $c['used'] >= $c['maxUses'] ) {
			return new WP_Error( 'sw_coupon', __( 'This code has been used up.', 'slotwise' ), array( 'status' => 400 ) );
		}
		if ( $c['services'] && ! in_array( $svc['id'], $c['services'], true ) ) {
			return new WP_Error( 'sw_coupon', __( 'This code does not apply to this service.', 'slotwise' ), array( 'status' => 400 ) );
		}
		if ( $c['minTotal'] > 0 && $subtotal < $c['minTotal'] ) {
			/* translators: %s: amount */
			return new WP_Error( 'sw_coupon', sprintf( __( 'This code needs a booking of at least %s.', 'slotwise' ), self::money( $c['minTotal'] ) ), array( 'status' => 400 ) );
		}
		return $c;
	}

	// ------------------------------------------------------------------
	// Quote
	// ------------------------------------------------------------------

	/**
	 * Price breakdown for a planned booking.
	 *
	 * @param array  $svc    Service.
	 * @param array  $plan   start_at, end_at, quantity (from SW_Bookings::resolve).
	 * @param array  $extras Chosen extras: [ extraId => qty ].
	 * @param string $code   Coupon code ('' for none).
	 * @param array  $opts   coupon_id: re-use a stored coupon without checking it again.
	 * @return array
	 */
	public static function quote( array $svc, array $plan, array $extras = array(), $code = '', array $opts = array() ) {
		$qty    = max( 1, (int) $plan['quantity'] );
		$start  = substr( $plan['start_at'], 0, 10 );
		$rental = 'rental' === $svc['type'];
		$nights = $rental ? max( 1, SW_DB::nights( $start, substr( $plan['end_at'], 0, 10 ) ) ) : 1;
		$unit   = $svc['priceUnit'];
		$rules  = self::rules( true );
		$lines  = array();

		// Which dates carry a price, and how many times each counts.
		$dates = 'night' === $unit ? array_map( fn( $i ) => SW_DB::add_days( $start, $i ), range( 0, $nights - 1 ) ) : array( $start );
		$mult  = in_array( $unit, array( 'person', 'night', 'stay' ), true ) ? $qty : 1;

		$base   = 0.0;
		$deltas = array();
		foreach ( $dates as $d ) {
			$p     = (float) $svc['price'];
			$base += $p * $mult;
			foreach ( self::matching( $rules, $svc['id'], $d, $qty, $nights ) as $rule ) {
				$before = $p;
				if ( 'set' === $rule['adjust'] ) {
					$p = $rule['amount'];
				} elseif ( 'fixed' === $rule['adjust'] ) {
					$p += $rule['amount'];
				} else {
					$p += $p * $rule['amount'] / 100;
				}
				$p = max( 0, $p );
				if ( abs( $p - $before ) > 0.0001 ) {
					$key            = $rule['id'];
					$deltas[ $key ] = array(
						'label'  => $rule['name'],
						'amount' => ( $deltas[ $key ]['amount'] ?? 0 ) + ( $p - $before ) * $mult,
						'count'  => ( $deltas[ $key ]['count'] ?? 0 ) + 1,
					);
				}
			}
		}
		$label = $svc['name'];
		if ( 'person' === $unit && $qty > 1 ) {
			/* translators: 1: service, 2: guests */
			$label = sprintf( __( '%1$s × %2$d', 'slotwise' ), $svc['name'], $qty );
		} elseif ( 'night' === $unit ) {
			/* translators: 1: service, 2: nights/days, 3: units */
			$label = sprintf( __( '%1$s, %2$s', 'slotwise' ), $svc['name'], self::nights_label( $nights, $svc ) ) . ( $qty > 1 ? ' × ' . $qty : '' );
		} elseif ( 'stay' === $unit && $qty > 1 ) {
			$label = sprintf( __( '%1$s × %2$d', 'slotwise' ), $svc['name'], $qty );
		}
		$lines[] = self::line( $label, $base, 'base' );
		// Rule lines in the order the rules apply.
		$order = array_flip( array_column( $rules, 'id' ) );
		uksort( $deltas, fn( $a, $b ) => $order[ $a ] <=> $order[ $b ] );
		foreach ( $deltas as $d ) {
			$lines[] = self::line( $d['label'], $d['amount'], 'rule' );
		}

		// Extras.
		$chosen = array();
		$extra_total = 0.0;
		foreach ( $svc['extras'] ?? array() as $e ) {
			$n = max( 0, min( $e['max'], (int) ( $extras[ $e['id'] ] ?? 0 ) ) );
			if ( ! $n ) {
				continue;
			}
			$amount = $e['price'] * $n * ( 'person' === $e['unit'] ? $qty : 1 ) * ( 'night' === $e['unit'] && $rental ? $nights : 1 );
			$amount = round( $amount, 2 );
			$chosen[] = array(
				'id'     => $e['id'],
				'name'   => $e['name'],
				'qty'    => $n,
				'amount' => $amount,
			);
			$extra_total += $amount;
			$lines[]      = self::line( $n > 1 ? sprintf( __( '%1$s × %2$d', 'slotwise' ), $e['name'], $n ) : $e['name'], $amount, 'extra' );
		}

		$subtotal = round( array_sum( array_column( $lines, 'amount' ) ), 2 );
		$discount = 0.0;
		$coupon   = null;
		$error    = '';
		if ( ! empty( $opts['coupon_id'] ) ) {
			$row    = SW_DB::find( 'coupons', (int) $opts['coupon_id'] );
			$coupon = $row ? self::format_coupon( $row ) : null;
		} elseif ( '' !== trim( (string) $code ) ) {
			$found = self::find_coupon( $code, $svc, $start, $subtotal );
			if ( is_wp_error( $found ) ) {
				$error = $found->message;
			} else {
				$coupon = $found;
			}
		}
		if ( $coupon ) {
			$discount = 'percent' === $coupon['kind'] ? $subtotal * $coupon['amount'] / 100 : min( $subtotal, $coupon['amount'] );
			$discount = round( $discount, 2 );
			/* translators: %s: coupon code */
			$lines[] = self::line( sprintf( __( 'Code %s', 'slotwise' ), $coupon['code'] ), -$discount, 'coupon' );
		}
		$total = round( max( 0.0, $subtotal - $discount ), 2 );

		$deposit = self::deposit( $svc, $total );
		$online  = SW_Payments::online_for( $svc ) && $total > 0;
		$out     = array(
			'lines'       => $lines,
			'subtotal'    => $subtotal,
			'discount'    => $discount,
			'total'       => $total,
			'deposit'     => $deposit,
			'payNow'      => $online ? ( $deposit > 0 ? $deposit : $total ) : 0,
			'online'      => $online,
			'extras'      => $chosen,
			'couponId'    => $coupon ? $coupon['id'] : 0,
			'coupon'      => $coupon ? $coupon['code'] : '',
			'couponError' => $error,
			'currency'    => SW_Settings::get( 'currency' ),
			'nights'      => $rental ? $nights : 0,
		);
		return apply_filters( 'slotwise_quote', $out, $svc, $plan );
	}

	/**
	 * Deposit for a total: the service's own setting, or the default one.
	 *
	 * @param array $svc   Service.
	 * @param float $total Total.
	 * @return float 0 when the full amount is due.
	 */
	public static function deposit( array $svc, $total ) {
		$d = ( $svc['deposit']['type'] ?? '' ) ? $svc['deposit'] : SW_Settings::get( 'deposit' );
		if ( 'percent' === $d['type'] ) {
			$amount = $total * $d['value'] / 100;
		} elseif ( 'fixed' === $d['type'] ) {
			$amount = $d['value'];
		} else {
			return 0.0;
		}
		$amount = round( min( $total, max( 0, $amount ) ), 2 );
		return $amount >= $total ? 0.0 : $amount;
	}

	/**
	 * One line of a quote.
	 *
	 * @param string $label  Text.
	 * @param float  $amount Amount (negative for discounts).
	 * @param string $kind   base | rule | extra | coupon.
	 * @return array
	 */
	private static function line( $label, $amount, $kind ) {
		return array(
			'label'  => $label,
			'amount' => round( (float) $amount, 2 ),
			'kind'   => $kind,
		);
	}

	/**
	 * "3 nights" / "2 days".
	 *
	 * @param int   $n   Number.
	 * @param array $svc Service.
	 * @return string
	 */
	private static function nights_label( $n, array $svc ) {
		/* translators: %d: number */
		return 'day' === ( $svc['rental']['unit'] ?? 'night' ) ? sprintf( _n( '%d day', '%d days', $n, 'slotwise' ), $n ) : sprintf( _n( '%d night', '%d nights', $n, 'slotwise' ), $n );
	}

	/**
	 * Amount with currency for messages.
	 *
	 * @param float $n Amount.
	 * @return string
	 */
	public static function money( $n ) {
		return number_format_i18n( (float) $n, 2 ) . ' ' . SW_Settings::get( 'currency' );
	}

	/**
	 * "1,3,5" or [1,3,5] to a list of positive integers.
	 *
	 * @param mixed $v Value.
	 * @return int[]
	 */
	public static function ids( $v ) {
		$list = is_array( $v ) ? $v : explode( ',', (string) $v );
		return array_values( array_unique( array_filter( array_map( 'intval', $list ), fn( $x ) => $x > 0 ) ) );
	}
}
