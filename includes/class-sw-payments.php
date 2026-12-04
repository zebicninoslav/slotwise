<?php
/**
 * Payments.
 *
 * Online payment goes through WooCommerce, so every gateway the shop has
 * works (cards, PayPal, bank transfer...). A booking becomes an order with one
 * fee line for the amount due now (the deposit or the full price). While the
 * customer pays, the place is held; when the order is paid the booking is
 * confirmed (or waits for approval, if the service needs it). Holds that
 * expire are released by a five-minute job, and availability ignores them
 * the moment they expire.
 *
 * Payments made on the spot are recorded by staff.
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Payments.
 */
class SW_Payments {

	const META = '_slotwise_booking_id';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'order_changed' ), 10, 4 );
		add_filter( 'woocommerce_get_return_url', array( __CLASS__, 'return_url' ), 10, 2 );
		add_action( 'slotwise_booking_status', array( __CLASS__, 'booking_changed' ), 5, 3 );
	}

	/**
	 * Whether WooCommerce is active.
	 *
	 * @return bool
	 */
	public static function has_woocommerce() {
		return function_exists( 'wc_create_order' );
	}

	/**
	 * Whether a service is paid online.
	 *
	 * @param array $svc Service.
	 * @return bool
	 */
	public static function online_for( array $svc ) {
		if ( ! self::has_woocommerce() ) {
			return false;
		}
		$mode = $svc['payment'] ?? '';
		return 'online' === $mode || ( '' === $mode && 'woocommerce' === SW_Settings::get( 'payment' ) );
	}

	/**
	 * Creates the order for an unpaid booking and returns where to pay.
	 *
	 * @param array $row Booking row.
	 * @return string|WP_Error Payment URL.
	 */
	public static function start( array $row ) {
		if ( ! self::has_woocommerce() ) {
			return new WP_Error( 'sw_no_payments', __( 'Online payment is not available.', 'slotwise' ), array( 'status' => 500 ) );
		}
		$b   = SW_Bookings::format( $row );
		$due = (float) $row['deposit'] > 0 ? (float) $row['deposit'] : (float) $row['price'];
		try {
			$order = wc_create_order( array( 'created_via' => 'slotwise' ) );
			$fee   = new WC_Order_Item_Fee();
			$when  = 'rental' === $b['type'] ? $b['date'] . ' – ' . $b['endDate'] : $b['date'] . ' ' . $b['start'];
			/* translators: 1: service, 2: date and time, 3: reference */
			$name  = sprintf( __( '%1$s, %2$s (%3$s)', 'slotwise' ), $b['service']['name'], $when, $b['ref'] );
			if ( (float) $row['deposit'] > 0 ) {
				/* translators: %s: booking description */
				$name = sprintf( __( 'Deposit: %s', 'slotwise' ), $name );
			}
			$fee->set_name( $name );
			$fee->set_amount( $due );
			$fee->set_total( $due );
			$fee->set_tax_status( 'none' );
			$order->add_item( $fee );
			$c     = $b['customer'];
			$parts = explode( ' ', (string) $c['name'], 2 );
			$order->set_billing_first_name( $parts[0] );
			$order->set_billing_last_name( $parts[1] ?? '' );
			$order->set_billing_email( (string) $c['email'] );
			$order->set_billing_phone( (string) $c['phone'] );
			$order->set_currency( $row['currency'] );
			$order->update_meta_data( self::META, (int) $row['id'] );
			$order->calculate_totals( false );
			$order->set_status( 'pending' );
			$order->save();
		} catch ( Exception $e ) {
			return new WP_Error( 'sw_order', __( 'We could not start the payment. Please try again.', 'slotwise' ), array( 'status' => 500 ) );
		}
		SW_DB::update( 'bookings', (int) $row['id'], array( 'order_id' => $order->get_id() ) );
		return $order->get_checkout_payment_url();
	}

	/**
	 * Payment page of an existing unpaid order.
	 *
	 * @param array $row Booking row.
	 * @return string|WP_Error
	 */
	public static function pay_url( array $row ) {
		if ( 'pending' !== $row['status'] || 'unpaid' !== $row['payment_status'] || ! $row['hold_until'] || $row['hold_until'] <= SW_DB::now() || ! $row['order_id'] || ! function_exists( 'wc_get_order' ) ) {
			return new WP_Error( 'sw_not_payable', __( 'This booking can no longer be paid online.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$order = wc_get_order( (int) $row['order_id'] );
		return $order ? $order->get_checkout_payment_url() : new WP_Error( 'sw_not_payable', __( 'This booking can no longer be paid online.', 'slotwise' ), array( 'status' => 400 ) );
	}

	/**
	 * Records money received and updates the booking.
	 *
	 * Paying ends the hold. If the hold had already run out and the place was
	 * released, the booking is restored only if the place is still free.
	 *
	 * @param int    $id     Booking.
	 * @param float  $amount Amount received.
	 * @param string $method woocommerce | on_site | manual.
	 * @return array|WP_Error Row.
	 */
	public static function record( $id, $amount, $method ) {
		$row = SW_DB::find( 'bookings', (int) $id );
		if ( ! $row ) {
			return SW_Catalog::not_found();
		}
		$amount = round( (float) $amount, 2 );
		if ( 0 === $amount ) {
			return new WP_Error( 'sw_amount', __( 'Enter an amount.', 'slotwise' ), array( 'status' => 400 ) );
		}
		$paid   = max( 0, round( (float) $row['paid'] + $amount, 2 ) );
		$status = $paid <= 0 ? 'unpaid' : ( $paid + 0.004 >= (float) $row['price'] ? 'paid' : 'partial' );
		SW_DB::update(
			'bookings',
			$id,
			array(
				'paid'           => $paid,
				'payment_status' => $status,
				'payment_method' => $method,
				'hold_until'     => null,
				'updated_at'     => SW_DB::now(),
			)
		);
		$after = SW_DB::find( 'bookings', $id );

		if ( 'woocommerce' === $method && $amount > 0 ) {
			$svc      = SW_Catalog::service( (int) $row['service_id'] );
			$approval = $svc && $svc['approval'] ? $svc['approval'] : SW_Settings::get( 'approval' );
			$target   = 'manual' === $approval ? 'pending' : 'approved';
			if ( 'pending' === $row['status'] && 'approved' === $target ) {
				$after = SW_Bookings::set_status( $id, 'approved', 'payment' );
			} elseif ( 'cancelled' === $row['status'] ) {
				// Paid after the hold ran out.
				$after = SW_Bookings::set_status( $id, $target, 'payment' );
				if ( is_wp_error( $after ) ) {
					return $after;
				}
			}
			do_action( 'slotwise_booking_paid', SW_DB::find( 'bookings', $id ), $amount );
		}
		return is_wp_error( $after ) ? $after : SW_DB::find( 'bookings', $id );
	}

	/**
	 * WooCommerce order changes.
	 *
	 * @param int      $order_id Order.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public static function order_changed( $order_id, $from, $to, $order ) {
		$id  = $order ? (int) $order->get_meta( self::META ) : 0;
		$row = $id ? SW_DB::find( 'bookings', $id ) : null;
		if ( ! $row ) {
			return;
		}
		if ( in_array( $to, array( 'processing', 'completed' ), true ) && ! in_array( $from, array( 'processing', 'completed' ), true ) ) {
			$res = self::record( $id, (float) $order->get_total(), 'woocommerce' );
			if ( is_wp_error( $res ) ) {
				$order->add_order_note( __( 'Paid after the place was released and it has been booked by someone else. Please refund or rebook this customer.', 'slotwise' ) );
				$order->update_status( 'on-hold' );
			}
		} elseif ( in_array( $to, array( 'cancelled', 'failed' ), true ) && 'unpaid' === $row['payment_status'] && in_array( $row['status'], SW_Bookings::ACTIVE, true ) ) {
			SW_Bookings::set_status( $id, 'cancelled', 'payment_failed' );
		} elseif ( 'refunded' === $to ) {
			SW_DB::update( 'bookings', $id, array( 'payment_status' => 'refunded', 'paid' => 0 ) );
			if ( in_array( $row['status'], SW_Bookings::ACTIVE, true ) ) {
				SW_Bookings::set_status( $id, 'cancelled', 'refund' );
			}
		}
	}

	/**
	 * A cancelled booking cancels its unpaid order.
	 *
	 * @param array  $row Booking row (new).
	 * @param string $old Old status.
	 * @param string $by  Who changed it.
	 */
	public static function booking_changed( $row, $old, $by ) {
		if ( 'cancelled' !== $row['status'] || ! $row['order_id'] || in_array( $by, array( 'payment_failed', 'refund' ), true ) || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( (int) $row['order_id'] );
		if ( $order && $order->has_status( array( 'pending', 'on-hold' ) ) ) {
			$order->update_status( 'cancelled', __( 'Booking cancelled.', 'slotwise' ) );
		}
	}

	/**
	 * Cancels bookings whose payment hold ran out (cron).
	 *
	 * @return int Released.
	 */
	public static function release_expired() {
		$ids = SW_DB::rows( "SELECT id FROM {bookings} WHERE status = 'pending' AND hold_until IS NOT NULL AND hold_until <= %s", array( SW_DB::now() ) );
		foreach ( $ids as $r ) {
			SW_Bookings::set_status( (int) $r['id'], 'cancelled', 'expired' );
		}
		return count( $ids );
	}

	/**
	 * After paying, customers come back to their booking, not the shop's page.
	 *
	 * @param string   $url   URL.
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function return_url( $url, $order ) {
		$id  = $order ? (int) $order->get_meta( self::META ) : 0;
		$row = $id ? SW_DB::find( 'bookings', $id ) : null;
		return $row ? SW_Frontend::booking_url( $row ) : $url;
	}

	/**
	 * Order edit link in wp-admin.
	 *
	 * @param int $order_id Order.
	 * @return string
	 */
	public static function order_admin_url( $order_id ) {
		if ( function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				return $order->get_edit_order_url();
			}
		}
		return '';
	}
}
