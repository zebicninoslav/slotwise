<?php
require __DIR__ . '/bootstrap.php';

// Monday 1 March 2027, 08:00 site time.
SW_DB::$clock = '2027-03-01 08:00:00';

$err  = fn( $v ) => $v instanceof WP_Error ? $v->data['status'] : 0;
$amt  = fn( $q, $kind ) => array_sum( array_column( array_filter( $q['lines'], fn( $l ) => $l['kind'] === $kind ), 'amount' ) );
$mail = function ( $to, $subject ) {
	foreach ( $GLOBALS['sw_mail'] as $m ) {
		if ( in_array( $to, $m['to'], true ) && false !== strpos( $m['s'], $subject ) ) {
			return true;
		}
	}
	return false;
};
$person = array( 'name' => 'Petar Petrović', 'email' => 'petar@example.com' );
$plan   = fn( $svc, $in ) => SW_Bookings::resolve( $svc, $in, true );

SW_Schedule::save_week( 'business', 0, array_fill_keys( array( 1, 2, 3, 4, 5, 6 ), array( array( '09:00', '17:00' ) ) ) );
$ana = SW_Catalog::save_staff( array( 'name' => 'Ana' ) );

echo "--- extras and rules ---\n";
$cut = SW_Catalog::save_service(
	array(
		'type'      => 'appointment',
		'name'      => 'Haircut',
		'price'     => 25,
		'minNotice' => 0,
		'staff'     => array( $ana['id'] ),
		'extras'    => array(
			array( 'name' => 'Hair wash', 'price' => 5 ),
			array( 'name' => 'Styling product', 'price' => 12, 'max' => 2 ),
			array( 'name' => '' ),
		),
	)
);
sw_check( 2 === count( $cut['extras'] ) && 2 === $cut['extras'][1]['max'] && 'booking' === $cut['extras'][0]['unit'], 'extras saved, empty one dropped' );
$wash = $cut['extras'][0]['id'];
$prod = $cut['extras'][1]['id'];
sw_check( 400 === $err( SW_Pricing::save_rule( array( 'name' => '' ) ) ), 'rule needs a name' );
sw_check( 400 === $err( SW_Pricing::save_rule( array( 'name' => 'X', 'from' => '2027-05-01', 'to' => '2027-04-01' ) ) ), 'rule dates checked' );
$sat = SW_Pricing::save_rule( array( 'name' => 'Saturday price', 'services' => array( $cut['id'] ), 'weekdays' => array( 6 ), 'adjust' => 'fixed', 'amount' => 5, 'position' => 1 ) );
$q   = SW_Pricing::quote( $cut, $plan( $cut, array( 'date' => '2027-03-06', 'time' => '10:00' ) ), array( $wash => 1, $prod => 5 ) );
sw_check( 25.0 === $amt( $q, 'base' ) && 5.0 === $amt( $q, 'rule' ) && 29.0 === $amt( $q, 'extra' ) && 59.0 === $q['total'], 'Saturday: 25 + 5 rule + wash 5 + product capped at 2 × 12 = 59' );
sw_check( 'Saturday price' === $q['lines'][1]['label'] && 'Styling product × 2' === $q['lines'][3]['label'], 'lines readable' );
$q = SW_Pricing::quote( $cut, $plan( $cut, array( 'date' => '2027-03-05', 'time' => '10:00' ) ) );
sw_check( 25.0 === $q['total'] && 1 === count( $q['lines'] ), 'Friday: no rule' );

$yoga = SW_Catalog::save_service( array( 'type' => 'appointment', 'name' => 'Yoga', 'price' => 10, 'priceUnit' => 'person', 'capacity' => 10, 'maxPerBooking' => 6, 'minNotice' => 0, 'staff' => array( $ana['id'] ) ) );
SW_Pricing::save_rule( array( 'name' => 'Group of 4+', 'services' => array( $yoga['id'] ), 'minQty' => 4, 'adjust' => 'percent', 'amount' => -10 ) );
$q3 = SW_Pricing::quote( $yoga, $plan( $yoga, array( 'date' => '2027-03-05', 'time' => '10:00', 'quantity' => 3 ) ) );
$q4 = SW_Pricing::quote( $yoga, $plan( $yoga, array( 'date' => '2027-03-05', 'time' => '10:00', 'quantity' => 4 ) ) );
sw_check( 30.0 === $q3['total'] && 36.0 === $q4['total'] && -4.0 === $amt( $q4, 'rule' ), 'group discount from 4 people (40 − 10%)' );

$cabin = SW_Catalog::save_service(
	array(
		'type'      => 'rental',
		'name'      => 'Cabin',
		'price'     => 100,
		'minNotice' => 0,
		'rental'    => array( 'minNights' => 1 ),
		'extras'    => array( array( 'name' => 'Breakfast', 'price' => 8, 'unit' => 'night' ), array( 'name' => 'Cleaning', 'price' => 30 ) ),
	)
);
SW_Pricing::save_rule( array( 'name' => 'Weekend', 'services' => array( $cabin['id'] ), 'weekdays' => array( 5, 6 ), 'adjust' => 'percent', 'amount' => 20, 'position' => 1 ) );
SW_Pricing::save_rule( array( 'name' => 'Week stay', 'services' => array( $cabin['id'] ), 'minNights' => 7, 'adjust' => 'percent', 'amount' => -15, 'position' => 2 ) );
SW_Pricing::save_rule( array( 'name' => 'Summer', 'services' => array( $cabin['id'] ), 'from' => '2027-06-01', 'to' => '2027-08-31', 'adjust' => 'set', 'amount' => 150, 'position' => 0 ) );
$q = SW_Pricing::quote( $cabin, $plan( $cabin, array( 'from' => '2027-03-04', 'to' => '2027-03-07' ) ), array( $cabin['extras'][0]['id'] => 1, $cabin['extras'][1]['id'] => 1 ) );
sw_check( 300.0 === $amt( $q, 'base' ) && 40.0 === $amt( $q, 'rule' ) && 24.0 + 30.0 === $amt( $q, 'extra' ) && 394.0 === $q['total'], 'Thu–Sun: 3 nights, Fri and Sat +20%, breakfast per night, cleaning once' );
sw_check( 'Cabin, 3 nights' === $q['lines'][0]['label'] && 3 === $q['nights'], 'stay label' );
$q = SW_Pricing::quote( $cabin, $plan( $cabin, array( 'from' => '2027-03-08', 'to' => '2027-03-15' ) ) );
sw_check( 629.0 === $q['total'] && 'Weekend' === $q['lines'][1]['label'] && 40.0 === $q['lines'][1]['amount'] && 'Week stay' === $q['lines'][2]['label'] && -111.0 === $q['lines'][2]['amount'], 'week stay: weekend +40, then −15% on every night = 629' );
$q = SW_Pricing::quote( $cabin, $plan( $cabin, array( 'from' => '2027-07-05', 'to' => '2027-07-07' ) ) );
sw_check( 300.0 === $q['total'] && 100.0 === $amt( $q, 'rule' ), 'summer price set to 150 a night' );

echo "--- coupons ---\n";
sw_check( 400 === $err( SW_Pricing::save_coupon( array( 'code' => 'ab', 'amount' => 10 ) ) ), 'code too short' );
sw_check( 400 === $err( SW_Pricing::save_coupon( array( 'code' => 'BIG', 'amount' => 120 ) ) ), 'percent above 100 refused' );
$spring = SW_Pricing::save_coupon( array( 'code' => ' spring 10 ', 'amount' => 10, 'to' => '2027-03-31', 'maxUses' => 2, 'minTotal' => 20, 'services' => array( $cut['id'] ) ) );
sw_check( 'SPRING10' === $spring['code'] && 0 === $spring['used'], 'code normalised' );
sw_check( 409 === $err( SW_Pricing::save_coupon( array( 'code' => 'Spring10', 'amount' => 5 ) ) ), 'duplicate code refused' );
$friday = $plan( $cut, array( 'date' => '2027-03-05', 'time' => '10:00' ) );
$q      = SW_Pricing::quote( $cut, $friday, array( $wash => 1 ), 'spring10' );
sw_check( 30.0 === $q['subtotal'] && 3.0 === $q['discount'] && 27.0 === $q['total'] && 'Code SPRING10' === end( $q['lines'] )['label'], '10% off 30 = 27' );
sw_check( 'This code is not valid.' === SW_Pricing::quote( $cut, $friday, array(), 'NOPE' )['couponError'], 'unknown code explained, quote still works' );
SW_Pricing::save_coupon( array( 'code' => 'MIN100', 'amount' => 10, 'minTotal' => 100 ) );
sw_check( false !== strpos( SW_Pricing::quote( $cut, $friday, array(), 'min100' )['couponError'], 'at least 100.00' ), 'minimum booking amount for a code' );
sw_check( 'This code does not apply to this service.' === SW_Pricing::quote( $yoga, $plan( $yoga, array( 'date' => '2027-03-05', 'time' => '10:00' ) ), array(), 'SPRING10' )['couponError'], 'coupon limited to haircuts' );
$fixed = SW_Pricing::save_coupon( array( 'code' => 'FIFTY', 'kind' => 'fixed', 'amount' => 50 ) );
sw_check( 0.0 === SW_Pricing::quote( $cut, $friday, array(), 'FIFTY' )['total'], 'fixed discount never below zero' );
$b1 = SW_Bookings::create( array( 'serviceId' => $cut['id'], 'date' => '2027-03-05', 'time' => '10:00', 'coupon' => 'spring10', 'extras' => array( $wash => 1 ) ) + $person );
sw_check( 27.0 === (float) $b1['price'] && (int) $b1['coupon_id'] === $spring['id'] && 3.0 === (float) $b1['discount'], 'booking stores the discounted price and coupon' );
sw_check( 'Hair wash' === SW_DB::json( $b1['extras'] )[0]['name'] && 3 === count( SW_DB::json( $b1['lines'] ) ), 'booking stores extras and lines' );
SW_Bookings::create( array( 'serviceId' => $cut['id'], 'date' => '2027-03-05', 'time' => '11:00', 'coupon' => 'SPRING10', 'extras' => array( $wash => 1 ) ) + $person );
$used = SW_Bookings::create( array( 'serviceId' => $cut['id'], 'date' => '2027-03-05', 'time' => '12:00', 'coupon' => 'SPRING10', 'extras' => array( $wash => 1 ) ) + $person );
sw_check( 400 === $err( $used ) && 'This code has been used up.' === $used->message, 'max 2 uses' );
SW_Bookings::set_status( $b1['id'], 'cancelled' );
sw_check( ! is_wp_error( SW_Bookings::create( array( 'serviceId' => $cut['id'], 'date' => '2027-03-05', 'time' => '12:00', 'coupon' => 'SPRING10', 'extras' => array( $wash => 1 ) ) + $person ) ), 'a cancelled booking gives the use back' );
SW_DB::$clock = '2027-04-01 08:00:00';
sw_check( 'This code has expired or is not active yet.' === SW_Pricing::quote( $cut, $plan( $cut, array( 'date' => '2027-04-02', 'time' => '10:00' ) ), array(), 'SPRING10' )['couponError'], 'expired after 31 March' );
SW_DB::$clock = '2027-03-01 08:00:00';

echo "--- deposits ---\n";
SW_Catalog::save_service( array( 'deposit' => array( 'type' => 'percent', 'value' => 30 ) ), $cabin['id'] );
$cabin = SW_Catalog::service( $cabin['id'] );
$q     = SW_Pricing::quote( $cabin, $plan( $cabin, array( 'from' => '2027-03-04', 'to' => '2027-03-07' ) ) );
sw_check( 34.0 === round( $q['total'] * 0.1, 2 ) && 102.0 === $q['deposit'], '30% deposit of 340' );
sw_check( 0 === $q['payNow'] && false === $q['online'], 'no online payment without WooCommerce' );
SW_Settings::update( array( 'deposit' => array( 'type' => 'fixed', 'value' => 10 ) ) );
sw_check( 10.0 === SW_Pricing::quote( $cut, $friday )['deposit'], 'default fixed deposit from settings' );
sw_check( 0.0 === SW_Pricing::quote( $yoga, $plan( $yoga, array( 'date' => '2027-03-05', 'time' => '10:00' ) ) )['deposit'], 'deposit equal to the total means pay in full' );

echo "--- online payment ---\n";
require __DIR__ . '/fake-woocommerce.php';
SW_Settings::update( array( 'payment' => 'woocommerce', 'holdMinutes' => 30, 'deposit' => array( 'type' => 'none' ) ) );
$GLOBALS['sw_mail'] = array();
$GLOBALS['sw_trans'] = array();
$res = SW_Rest::book( new WP_REST_Request( array( 'serviceId' => $cabin['id'], 'from' => '2027-03-04', 'to' => '2027-03-07' ) + $person ) );
$row = SW_DB::find( 'bookings', SW_Bookings::by_token( $res->data['booking']['ref'], $res->data['token'] )['id'] );
$order = wc_get_order( (int) $row['order_id'] );
sw_check( 201 === $res->status && false !== strpos( $res->data['payUrl'], 'order-pay' ), 'pay link returned' );
sw_check( 'pending' === $row['status'] && 'unpaid' === $row['payment_status'] && '2027-03-01 08:30:00' === $row['hold_until'], 'place held 30 minutes while paying' );
sw_check( 102.0 === $order->total && false !== strpos( $order->items[0]->props['name'], 'Deposit' ), 'order is for the deposit' );
sw_check( ! $GLOBALS['sw_mail'], 'no emails before payment' );
sw_check( true === SW_Rest::view( new WP_REST_Request( array( 'ref' => $row['ref'], 'key' => $row['token'] ) ) )->data['canPay'], 'unpaid booking can go back to payment' );
$order->update_status( 'processing' );
$row = SW_DB::find( 'bookings', $row['id'] );
sw_check( 'approved' === $row['status'] && 'partial' === $row['payment_status'] && 102.0 === (float) $row['paid'] && null === $row['hold_until'], 'deposit paid: confirmed, partly paid' );
sw_check( $mail( 'petar@example.com', 'is confirmed' ) && $mail( 'owner@example.com', 'New paid booking' ), 'confirmation and owner emails after payment' );
sw_check( false !== strpos( implode( '', array_column( $GLOBALS['sw_mail'], 'b' ) ), 'To pay on the day' ), 'email shows what is left to pay' );
$GLOBALS['sw_can'] = true;
$rp = SW_Rest_Admin::record_payment( new WP_REST_Request( array( 'id' => $row['id'], 'amount' => 238 ) ) );
sw_check( 'paid' === $rp->data['payment']['status'] && 0.0 === $rp->data['due'], 'rest paid on the spot, recorded by staff' );
$GLOBALS['sw_can'] = false;

$consult = SW_Catalog::save_service( array( 'type' => 'appointment', 'name' => 'Consultation', 'price' => 40, 'approval' => 'manual', 'minNotice' => 0, 'staff' => array( $ana['id'] ) ) );
$GLOBALS['sw_mail'] = array();
$res = SW_Rest::book( new WP_REST_Request( array( 'serviceId' => $consult['id'], 'date' => '2027-03-03', 'time' => '09:00' ) + $person ) );
$row = SW_Bookings::by_token( $res->data['booking']['ref'], $res->data['token'] );
wc_get_order( (int) $row['order_id'] )->update_status( 'completed' );
$row = SW_DB::find( 'bookings', $row['id'] );
sw_check( 'pending' === $row['status'] && 'paid' === $row['payment_status'] && null === $row['hold_until'], 'manual approval: paid but still waiting for the owner' );
sw_check( $mail( 'petar@example.com', 'received your booking request' ) && $mail( 'owner@example.com', 'please approve' ), 'request emails after payment' );

$res  = SW_Rest::book( new WP_REST_Request( array( 'serviceId' => $cut['id'], 'date' => '2027-03-03', 'time' => '14:00' ) + $person ) );
$slow = SW_Bookings::by_token( $res->data['booking']['ref'], $res->data['token'] );
sw_check( ! in_array( '14:00', array_column( SW_Availability::slots( $cut, '2027-03-03' ), 'time' ), true ), 'held time not offered to others' );
SW_DB::$clock = '2027-03-01 08:31:00';
sw_check( in_array( '14:00', array_column( SW_Availability::slots( $cut, '2027-03-03' ), 'time' ), true ), 'free again the moment the hold expires' );
$GLOBALS['sw_mail'] = array();
sw_check( 1 === SW_Payments::release_expired(), 'clean-up job releases it' );
sw_check( 'cancelled' === SW_DB::find( 'bookings', $slow['id'] )['status'] && 'cancelled' === wc_get_order( (int) $slow['order_id'] )->status && ! $GLOBALS['sw_mail'], 'booking and order cancelled, no emails' );
$late = wc_get_order( (int) $slow['order_id'] );
$late->status = 'pending';
$late->update_status( 'processing' );
sw_check( 'approved' === SW_DB::find( 'bookings', $slow['id'] )['status'], 'paid late but the time is still free: booking restored' );

$res   = SW_Rest::book( new WP_REST_Request( array( 'serviceId' => $cut['id'], 'date' => '2027-03-03', 'time' => '15:00' ) + $person ) );
$late2 = SW_Bookings::by_token( $res->data['booking']['ref'], $res->data['token'] );
SW_DB::$clock = '2027-03-01 09:05:00';
SW_Payments::release_expired();
SW_Bookings::create( array( 'serviceId' => $cut['id'], 'date' => '2027-03-03', 'time' => '15:00', 'name' => 'Walk-in' ), true );
$o2 = wc_get_order( (int) $late2['order_id'] );
$o2->status = 'pending';
$o2->update_status( 'processing' );
sw_check( 'cancelled' === SW_DB::find( 'bookings', $late2['id'] )['status'] && 'on-hold' === $o2->status && $o2->notes, 'paid late and taken: order on hold for a refund, no double booking' );

$res = SW_Rest::book( new WP_REST_Request( array( 'serviceId' => $cut['id'], 'date' => '2027-03-04', 'time' => '09:00' ) + $person ) );
$f   = SW_Bookings::by_token( $res->data['booking']['ref'], $res->data['token'] );
wc_get_order( (int) $f['order_id'] )->update_status( 'failed' );
sw_check( 'cancelled' === SW_DB::find( 'bookings', $f['id'] )['status'], 'failed payment cancels' );
$res = SW_Rest::book( new WP_REST_Request( array( 'serviceId' => $cut['id'], 'date' => '2027-03-04', 'time' => '10:00' ) + $person ) );
$f   = SW_Bookings::by_token( $res->data['booking']['ref'], $res->data['token'] );
$o   = wc_get_order( (int) $f['order_id'] );
$o->update_status( 'processing' );
$o->update_status( 'refunded' );
$f = SW_DB::find( 'bookings', $f['id'] );
sw_check( 'cancelled' === $f['status'] && 'refunded' === $f['payment_status'], 'refund cancels and marks refunded' );

SW_Catalog::save_service( array( 'payment' => 'none' ), $yoga['id'] );
$res = SW_Rest::book( new WP_REST_Request( array( 'serviceId' => $yoga['id'], 'date' => '2027-03-05', 'time' => '13:00' ) + $person ) );
sw_check( null === $res->data['payUrl'] && 'approved' === $res->data['booking']['status'] && 'on_site' === $res->data['booking']['payment']['method'], 'service set to pay on the spot' );

echo "--- moving re-prices ---\n";
$GLOBALS['sw_can'] = true;
$mv = SW_Bookings::create( array( 'serviceId' => $cut['id'], 'date' => '2027-03-05', 'time' => '15:00', 'extras' => array( $wash => 1 ) ) + $person, true );
sw_check( 30.0 === (float) $mv['price'], 'Friday 30' );
$mv = SW_Bookings::update( $mv['id'], array( 'date' => '2027-03-06', 'time' => '10:00' ) );
sw_check( 35.0 === (float) $mv['price'] && 'Saturday price' === SW_DB::json( $mv['lines'] )[1]['label'], 'moved to Saturday: 35 with the Saturday line' );
$mv = SW_Bookings::update( $mv['id'], array( 'price' => 32 ) );
$mv_lines = SW_DB::json( $mv['lines'] );
sw_check( 32.0 === (float) $mv['price'] && -3.0 === (float) end( $mv_lines )['amount'], 'staff price change shows as a line' );

echo "--- API ---\n";
$cat  = SW_Rest::catalog()->data;
$cutc = current( array_filter( $cat['services'], fn( $s ) => 'Haircut' === $s['name'] ) );
sw_check( 2 === count( $cutc['extras'] ) && true === $cutc['online'] && ! isset( $cutc['payment'] ), 'catalog: extras and online flag' );
$q = SW_Rest::quote( new WP_REST_Request( array( 'serviceId' => $cut['id'], 'date' => '2027-03-08', 'time' => '09:00', 'extras' => array( $wash => 1 ), 'coupon' => 'FIFTY' ) ) );
sw_check( 0.0 === $q->data['total'] && 2 <= count( $q->data['lines'] ), 'quote endpoint' );
sw_check( 409 === $err( SW_Rest::quote( new WP_REST_Request( array( 'serviceId' => $cut['id'], 'date' => '2027-03-05', 'time' => '11:00' ) ) ) ), 'quote for a taken time explains why' );
$del = SW_Rest_Admin::delete_coupon( new WP_REST_Request( array( 'id' => $spring['id'] ) ) );
sw_check( $del->data['disabled'] && ! current( array_filter( SW_Pricing::coupons(), fn( $c ) => 'SPRING10' === $c['code'] ) )['active'], 'used coupon is switched off, not deleted' );
sw_check( true === SW_Rest_Admin::delete_coupon( new WP_REST_Request( array( 'id' => SW_Pricing::save_coupon( array( 'code' => 'TEMP', 'amount' => 5 ) )['id'] ) ) )->data['deleted'], 'unused coupon deleted' );
sw_check( 5 === count( SW_Rest_Admin::rules()->data ), 'rules listed' );
$GLOBALS['sw_can'] = false;

echo empty( $GLOBALS['sw_failed'] ) ? "\nALL PASSED\n" : "\nFAILURES\n";
