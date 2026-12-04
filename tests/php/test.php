<?php
require __DIR__ . '/bootstrap.php';

// Monday 1 March 2027, 08:00 site time.
SW_DB::$clock = '2027-03-01 08:00:00';

$times = fn( $slots ) => array_column( $slots, 'time' );
$err   = fn( $v ) => $v instanceof WP_Error ? $v->data['status'] : 0;
$mail  = function ( $to, $subject ) {
	foreach ( $GLOBALS['sw_mail'] as $m ) {
		if ( in_array( $to, $m['to'], true ) && false !== strpos( $m['s'], $subject ) ) {
			return true;
		}
	}
	return false;
};
$person = array( 'name' => 'Petar Petrović', 'email' => 'petar@example.com', 'phone' => '+381 64 123 456' );

echo "--- hours and setup ---\n";
SW_Schedule::save_week( 'business', 0, array( 1 => array( array( '09:00', '12:00' ), array( '13:00', '17:00' ) ), 2 => array( array( '09:00', '17:00' ) ), 3 => array( array( '09:00', '17:00' ) ), 4 => array( array( '09:00', '17:00' ) ), 5 => array( array( '09:00', '17:00' ) ), 6 => array( array( '09:00', '13:00' ) ) ) );
sw_check( 400 === $err( SW_Schedule::save_week( 'business', 0, array( 1 => array( array( '09:00', '12:00' ), array( '11:00', '13:00' ) ) ) ) ), 'overlapping periods refused' );
sw_check( 400 === $err( SW_Schedule::save_week( 'business', 0, array( 1 => array( array( '12:00', '09:00' ) ) ) ) ), 'period ending before it starts refused' );
sw_check( 2 === count( SW_Schedule::week( 'business', 0 )[1] ), 'business week kept after bad saves' );

$ana   = SW_Catalog::save_staff( array( 'name' => 'Ana', 'email' => 'ana@studio.test', 'ownHours' => true, 'schedule' => array( 1 => array( array( '10:00', '14:00' ) ) ) ) );
$marko = SW_Catalog::save_staff( array( 'name' => 'Marko', 'email' => 'marko@studio.test' ) );
sw_check( $ana['ownHours'] && array( 1 => array( array( '10:00', '14:00' ) ) ) === $ana['schedule'], 'Ana has her own hours (Mondays 10–14)' );
sw_check( ! $marko['ownHours'] && 2 === count( $marko['schedule'][1] ), 'Marko follows business hours' );
sw_check( 400 === $err( SW_Catalog::save_staff( array( 'name' => 'X', 'email' => 'nope' ) ) ), 'staff email validated' );

$cut = SW_Catalog::save_service( array( 'type' => 'appointment', 'name' => 'Haircut', 'duration' => 60, 'bufferAfter' => 15, 'step' => 30, 'price' => 25, 'minNotice' => 2, 'maxAdvance' => 60, 'staff' => array( $ana['id'], $marko['id'] ) ) );
sw_check( 'booking' === $cut['priceUnit'] && array( $ana['id'], $marko['id'] ) === $cut['staff'], 'service saved with staff' );
sw_check( 400 === $err( SW_Catalog::save_service( array( 'type' => 'party', 'name' => 'X' ) ) ) && 400 === $err( SW_Catalog::save_service( array( 'type' => 'event', 'name' => ' ' ) ) ), 'type and name required' );

echo "--- appointment slots ---\n";
$mon = SW_Availability::slots( $cut, '2027-03-01' );
sw_check( array( '10:00', '10:30', '11:00', '11:30', '12:00', '12:30', '13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00' ) === $times( $mon ), 'Monday: notice hides 09:xx, lunch break respected, Ana covers lunch' );
$by = array_column( $mon, 'staff', 'time' );
sw_check( array( $ana['id'], $marko['id'] ) === $by['10:00'] && array( $ana['id'] ) === $by['12:00'] && array( $marko['id'] ) === $by['15:00'], 'each time lists who is free' );
sw_check( array( '10:00', '10:30', '11:00', '11:30', '12:00', '12:30', '13:00' ) === $times( SW_Availability::slots( $cut, '2027-03-01', $ana['id'] ) ), 'only Ana: her 10–14 hours' );
sw_check( array() === SW_Availability::slots( $cut, '2027-02-26' ) && array() === SW_Availability::slots( $cut, '2027-05-10' ), 'past dates and dates beyond 60 days give nothing' );
sw_check( array() === SW_Availability::slots( $cut, '2027-03-07' ), 'Sunday: nobody works' );

$b1 = SW_Bookings::create( array( 'serviceId' => $cut['id'], 'date' => '2027-03-01', 'time' => '10:00' ) + $person );
$b2 = SW_Bookings::create( array( 'serviceId' => $cut['id'], 'date' => '2027-03-01', 'time' => '10:00', 'name' => 'Iva', 'email' => 'iva@example.com' ) );
sw_check( (int) $b1['staff_id'] === $ana['id'] && (int) $b2['staff_id'] === $marko['id'], '"anyone" spreads bookings: Ana, then Marko' );
sw_check( 409 === $err( SW_Bookings::create( array( 'serviceId' => $cut['id'], 'date' => '2027-03-01', 'time' => '10:00' ) + $person ) ), 'third booking at 10:00 refused' );
$ana_after = $times( SW_Availability::slots( $cut, '2027-03-01', $ana['id'] ) );
sw_check( ! in_array( '10:30', $ana_after, true ) && ! in_array( '11:00', $ana_after, true ) && in_array( '11:30', $ana_after, true ), '15 min clean-up after 10:00–11:00 blocks 11:00, frees 11:30' );
sw_check( '2027-03-01 11:00:00' === $b1['end_at'] && 15 === (int) $b1['buffer_after'] && 25.0 === (float) $b1['price'], 'end time, buffer and price stored' );

echo "--- time off and closures ---\n";
SW_Schedule::add_time_off( array( 'staffId' => $marko['id'], 'from' => '2027-03-02', 'to' => '2027-03-02', 'note' => 'Doctor' ) );
sw_check( array() === SW_Availability::slots( $cut, '2027-03-02' ), 'Tuesday: Marko off, Ana not working' );
SW_Schedule::add_time_off( array( 'staffId' => $ana['id'], 'from' => '2027-03-08', 'start' => '12:00', 'end' => '14:00' ) );
sw_check( array( '10:00', '10:30', '11:00' ) === $times( SW_Availability::slots( $cut, '2027-03-08', $ana['id'] ) ), 'partial time off cuts Ana at 12:00' );
SW_Schedule::add_time_off( array( 'from' => '2027-03-03', 'note' => 'Holiday' ) );
$march = array_column( SW_Availability::month( $cut, '2027-03' ), 'status', 'date' );
sw_check( 'closed' === $march['2027-03-03'] && 'unavailable' === $march['2027-03-02'] && 'unavailable' === $march['2027-03-07'] && 'open' === $march['2027-03-04'], 'month view: holiday closed, days off unavailable, workdays open' );
sw_check( 400 === $err( SW_Schedule::add_time_off( array( 'from' => '2027-03-05', 'to' => '2027-03-04' ) ) ) && 400 === $err( SW_Schedule::add_time_off( array( 'from' => '2027-03-05', 'start' => '12:00' ) ) ), 'time off dates and hours validated' );

echo "--- group class ---\n";
$yoga = SW_Catalog::save_service( array( 'type' => 'appointment', 'name' => 'Yoga', 'duration' => 60, 'step' => 60, 'capacity' => 5, 'maxPerBooking' => 3, 'price' => 10, 'priceUnit' => 'person', 'minNotice' => 0, 'staff' => array( $ana['id'] ) ) );
$g1   = SW_Bookings::create( array( 'serviceId' => $yoga['id'], 'date' => '2027-03-08', 'time' => '10:00', 'quantity' => 3 ) + $person );
sw_check( 30.0 === (float) $g1['price'], 'price per person × 3' );
$left = array_column( SW_Availability::slots( $yoga, '2027-03-08' ), 'left', 'time' );
sw_check( 2 === $left['10:00'], 'class shows 2 places left' );
sw_check( 400 === $err( SW_Bookings::create( array( 'serviceId' => $yoga['id'], 'date' => '2027-03-08', 'time' => '10:00', 'quantity' => 4 ) + $person ) ), 'max 3 per booking' );
sw_check( ! is_wp_error( SW_Bookings::create( array( 'serviceId' => $yoga['id'], 'date' => '2027-03-08', 'time' => '10:00', 'quantity' => 2 ) + $person ) ), 'second group booking joins the same class' );
sw_check( 409 === $err( SW_Bookings::create( array( 'serviceId' => $yoga['id'], 'date' => '2027-03-08', 'time' => '10:00', 'quantity' => 1 ) + $person ) ), 'class full at 5' );
sw_check( ! in_array( '10:00', $times( SW_Availability::slots( $cut, '2027-03-08', $ana['id'] ) ), true ), "Ana's class blocks her haircuts at 10:00" );

echo "--- simultaneous bookings ---\n";
$GLOBALS['sw_race'] = function () use ( $cut, $marko ) {
	// Someone else saves the same time while this request is being checked.
	SW_DB::insert( 'bookings', array( 'ref' => 'SW-RACE01', 'token' => 'x', 'service_id' => $cut['id'], 'type' => 'appointment', 'staff_id' => $marko['id'], 'start_at' => '2027-03-04 15:00:00', 'end_at' => '2027-03-04 16:00:00', 'status' => 'approved', 'created_at' => SW_DB::now(), 'updated_at' => SW_DB::now() ) );
};
function apply_filters_race( $v ) {
	if ( isset( $GLOBALS['sw_race'] ) ) {
		$f = $GLOBALS['sw_race'];
		unset( $GLOBALS['sw_race'] );
		$f();
	}
	return $v;
}
$GLOBALS['sw_price_filter'] = 'apply_filters_race';
$race = SW_Bookings::create( array( 'serviceId' => $cut['id'], 'staffId' => $marko['id'], 'date' => '2027-03-04', 'time' => '15:00' ) + $person );
sw_check( 409 === $err( $race ) && 1 === (int) SW_DB::value( "SELECT COUNT(*) FROM {bookings} WHERE start_at = '2027-03-04 15:00:00' AND staff_id = %d", array( $marko['id'] ) ), 'the earlier booking keeps the slot, the later one is removed' );

echo "--- events ---\n";
$GLOBALS['sw_can'] = true;
$tour = SW_Catalog::save_service( array( 'type' => 'event', 'name' => 'River tour', 'duration' => 180, 'capacity' => 4, 'maxPerBooking' => 4, 'price' => 40, 'minNotice' => 24, 'staff' => array( $marko['id'] ) ) );
$made = SW_Rest_Admin::add_sessions( new WP_REST_Request( array( 'id' => $tour['id'], 'date' => '2027-03-06', 'until' => '2027-03-28', 'weekdays' => array( 6, 7 ), 'times' => array( '08:00' ), 'staffId' => $marko['id'] ) ) );
sw_check( 201 === $made->status && 8 === $made->data['created'], 'series: every Sat and Sun 6–28 March at 08:00 = 8 sessions' );
sw_check( 0 === SW_Rest_Admin::add_sessions( new WP_REST_Request( array( 'id' => $tour['id'], 'date' => '2027-03-06', 'times' => array( '08:00' ) ) ) )->data['created'], 'no duplicate sessions' );
$sess = SW_Availability::sessions( $tour, '2027-03-01', '2027-03-31' );
sw_check( 8 === count( $sess ) && 4 === $sess[0]['left'] && '11:00' === $sess[0]['end'], 'sessions listed with seats and end time' );
$e1 = SW_Bookings::create( array( 'serviceId' => $tour['id'], 'sessionId' => $sess[0]['id'], 'quantity' => 3 ) + $person );
sw_check( 120.0 === (float) $e1['price'] && (int) $e1['staff_id'] === $marko['id'], 'event booking: 3 × 40, guide from the session' );
$over = SW_Bookings::create( array( 'serviceId' => $tour['id'], 'sessionId' => $sess[0]['id'], 'quantity' => 2 ) + $person );
sw_check( 409 === $err( $over ) && 'Only 1 seat is left.' === $over->message, 'only 1 seat left' );
sw_check( ! in_array( '08:00', $times( SW_Availability::slots( $cut, '2027-03-06', $marko['id'] ) ), true ) && ! in_array( '10:30', $times( SW_Availability::slots( $cut, '2027-03-06', $marko['id'] ) ), true ), "the tour blocks the guide's haircuts" );
SW_Rest_Admin::update_session( new WP_REST_Request( array( 'id' => $sess[1]['id'], 'status' => 'cancelled' ) ) );
sw_check( 7 === count( SW_Availability::sessions( $tour, '2027-03-01', '2027-03-31' ) ), 'cancelled session hidden from guests' );
sw_check( 400 === $err( SW_Rest_Admin::delete_session( new WP_REST_Request( array( 'id' => $sess[0]['id'] ) ) ) ), "can't delete a session with bookings" );
sw_check( 400 === $err( SW_Rest_Admin::update_session( new WP_REST_Request( array( 'id' => $sess[0]['id'], 'capacity' => 2 ) ) ) ), "capacity can't drop below seats booked" );
SW_DB::$clock = '2027-03-05 09:00:00';
sw_check( 400 === $err( SW_Bookings::create( array( 'serviceId' => $tour['id'], 'sessionId' => $sess[0]['id'] ) + $person ) ), '24 h notice: Saturday 08:00 closed on Friday 09:00' );
SW_DB::$clock = '2027-03-01 08:00:00';
$GLOBALS['sw_can'] = false;

echo "--- rentals ---\n";
$boat = SW_Catalog::save_service( array( 'type' => 'rental', 'name' => 'Boat', 'capacity' => 2, 'price' => 50, 'minNotice' => 0, 'rental' => array( 'minNights' => 2, 'maxNights' => 7, 'checkIn' => '15:00', 'checkOut' => '10:00' ) ) );
sw_check( 'night' === $boat['priceUnit'] && 2 === $boat['rental']['minNights'], 'rental defaults: priced per night' );
$r1 = SW_Bookings::create( array( 'serviceId' => $boat['id'], 'from' => '2027-03-10', 'to' => '2027-03-12', 'quantity' => 2 ) + $person );
sw_check( '2027-03-10 15:00:00' === $r1['start_at'] && '2027-03-12 10:00:00' === $r1['end_at'] && 200.0 === (float) $r1['price'], '2 boats × 2 nights × 50, check-in/out times' );
$clash = SW_Bookings::create( array( 'serviceId' => $boat['id'], 'from' => '2027-03-11', 'to' => '2027-03-13' ) + $person );
sw_check( 409 === $err( $clash ) && false !== strpos( $clash->message, '2027-03-11' ), 'overlapping stay refused, says which date' );
sw_check( ! is_wp_error( SW_Bookings::create( array( 'serviceId' => $boat['id'], 'from' => '2027-03-12', 'to' => '2027-03-14' ) + $person ) ), 'check-out day is free for the next guest' );
sw_check( 400 === $err( SW_Bookings::create( array( 'serviceId' => $boat['id'], 'from' => '2027-03-20', 'to' => '2027-03-21' ) + $person ) ), 'minimum 2 nights' );
sw_check( 400 === $err( SW_Bookings::create( array( 'serviceId' => $boat['id'], 'from' => '2027-03-20', 'to' => '2027-03-30' ) + $person ) ), 'maximum 7 nights' );
sw_check( 400 === $err( SW_Bookings::create( array( 'serviceId' => $boat['id'], 'from' => '2027-03-20', 'to' => '2027-03-22', 'quantity' => 3 ) + $person ) ), "can't rent more units than exist" );
$days = array_column( SW_Availability::month( $boat, '2027-03' ), null, 'date' );
sw_check( 'full' === $days['2027-03-10']['status'] && 1 === $days['2027-03-12']['left'] && 'open' === $days['2027-03-14']['status'], 'month view: full, partly booked and free nights' );
SW_Schedule::add_time_off( array( 'serviceId' => $boat['id'], 'from' => '2027-03-25', 'to' => '2027-03-26', 'note' => 'Service' ) );
sw_check( 'closed' === $days = array_column( SW_Availability::month( $boat, '2027-03' ), 'status', 'date' )['2027-03-25'], 'maintenance closes the boat only' );
sw_check( 409 === $err( SW_Bookings::create( array( 'serviceId' => $boat['id'], 'from' => '2027-03-24', 'to' => '2027-03-27' ) + $person ) ), 'stay over maintenance refused' );

$bike = SW_Catalog::save_service( array( 'type' => 'rental', 'name' => 'Bike', 'capacity' => 1, 'price' => 15, 'minNotice' => 0, 'rental' => array( 'unit' => 'day', 'minNights' => 1, 'checkInDays' => array( 1, 2, 3, 4, 5 ) ) ) );
$k1   = SW_Bookings::create( array( 'serviceId' => $bike['id'], 'from' => '2027-03-10', 'to' => '2027-03-10' ) + $person );
sw_check( '2027-03-11 00:00:00' === $k1['end_at'] && 15.0 === (float) $k1['price'], 'day rental: one day, ends at midnight' );
sw_check( ! is_wp_error( SW_Bookings::create( array( 'serviceId' => $bike['id'], 'from' => '2027-03-11', 'to' => '2027-03-12' ) + $person ) ), 'next day free' );
sw_check( 400 === $err( SW_Bookings::create( array( 'serviceId' => $bike['id'], 'from' => '2027-03-13', 'to' => '2027-03-14' ) + $person ) ), 'pick-up only on weekdays (13 March is Saturday)' );
sw_check( 1 === (int) SW_DB::value( 'SELECT COUNT(*) FROM {services} WHERE id = %d', array( $bike['id'] ) ), 'still there' );

echo "--- approval, status and moving ---\n";
$GLOBALS['sw_mail'] = array();
$consult = SW_Catalog::save_service( array( 'type' => 'appointment', 'name' => 'Consultation', 'duration' => 30, 'approval' => 'manual', 'minNotice' => 0, 'staff' => array( $marko['id'] ) ) );
$p       = SW_Bookings::create( array( 'serviceId' => $consult['id'], 'date' => '2027-03-04', 'time' => '09:00' ) + $person );
sw_check( 'pending' === $p['status'] && $mail( 'petar@example.com', 'received your booking request' ) && $mail( 'owner@example.com', 'please approve' ) && $mail( 'marko@studio.test', 'please approve' ), 'manual approval: request emails to customer, business and staff' );
$ok = SW_Bookings::set_status( $p['id'], 'approved' );
sw_check( 'approved' === $ok['status'] && $mail( 'petar@example.com', 'is confirmed' ), 'approved: customer told' );
$moved = SW_Bookings::update( $p['id'], array( 'time' => '09:30' ) );
sw_check( '2027-03-04 09:30:00' === $moved['start_at'] && $mail( 'petar@example.com', 'was changed' ), 'moved to 09:30, customer told' );
sw_check( 409 === $err( SW_Bookings::update( $p['id'], array( 'date' => '2027-03-04', 'time' => '15:00' ) ) ), "can't move onto Marko's 15:00 haircut" );
SW_Bookings::set_status( $p['id'], 'cancelled' );
sw_check( in_array( '09:30', $times( SW_Availability::slots( $consult, '2027-03-04' ) ), true ) && $mail( 'petar@example.com', 'was cancelled' ), 'cancel frees the time and tells the customer' );
SW_Bookings::create( array( 'serviceId' => $consult['id'], 'date' => '2027-03-04', 'time' => '09:30', 'name' => 'Other', 'email' => 'o@example.com' ) );
sw_check( 409 === $err( SW_Bookings::set_status( $p['id'], 'approved' ) ), "restoring can't double-book" );
sw_check( 400 === $err( SW_Bookings::set_status( $p['id'], 'lost' ) ) && 404 === $err( SW_Bookings::set_status( 9999, 'approved' ) ), 'bad status 400, missing 404' );

$staff_b = SW_Bookings::create( array( 'serviceId' => $cut['id'], 'staffId' => $marko['id'], 'date' => '2027-02-26', 'time' => '16:00', 'name' => 'Walk-in' ), true );
sw_check( ! is_wp_error( $staff_b ) && 'approved' === $staff_b['status'] && 'admin' === $staff_b['source'], 'staff can log a past walk-in without email' );

echo "--- customers and form fields ---\n";
sw_check( 1 === count( SW_Bookings::customers( 'petar' ) ) && SW_Bookings::customers( 'petar' )[0]['bookings'] >= 8, 'one customer record per email, with all bookings' );
SW_Settings::update( array( 'fields' => array( array( 'label' => 'Hair length', 'type' => 'select', 'options' => "Short\nLong", 'required' => true, 'services' => array( $cut['id'] ) ), array( 'label' => 'Allergies', 'type' => 'textarea' ) ) ) );
sw_check( 2 === count( SW_Settings::fields_for( $cut['id'] ) ) && 1 === count( SW_Settings::fields_for( $yoga['id'] ) ), 'fields can target services' );
$need = SW_Bookings::create( array( 'serviceId' => $cut['id'], 'date' => '2027-03-04', 'time' => '13:00', 'fields' => array( 'f' => 'x' ) ) + $person );
sw_check( 400 === $err( $need ) && false !== strpos( $need->message, 'Hair length' ), 'required field enforced' );
$fid = SW_Settings::fields_for( $cut['id'] )[0]['id'];
sw_check( 400 === $err( SW_Bookings::create( array( 'serviceId' => $cut['id'], 'date' => '2027-03-04', 'time' => '13:00', 'fields' => array( $fid => 'Purple' ) ) + $person ) ), 'unknown option rejected' );
$with = SW_Bookings::create( array( 'serviceId' => $cut['id'], 'date' => '2027-03-04', 'time' => '13:00', 'fields' => array( $fid => 'Long' ) ) + $person );
sw_check( array( array( 'id' => $fid, 'label' => 'Hair length', 'value' => 'Long' ) ) === SW_DB::json( $with['fields'] ), 'answers stored with their labels' );
SW_Settings::update( array( 'fields' => array(), 'phoneRequired' => true ) );
sw_check( 400 === $err( SW_Bookings::create( array( 'serviceId' => $yoga['id'], 'date' => '2027-03-08', 'time' => '11:00', 'name' => 'No Phone', 'email' => 'np@example.com' ) ) ), 'phone required when set' );
SW_Settings::update( array( 'phoneRequired' => false ) );
sw_check( 400 === $err( SW_Settings::update( array( 'notifyEmail' => 'bad' ) ) ), 'settings email validated' );

echo "--- public API ---\n";
SW_Catalog::save_service( array( 'status' => 'hidden' ), $bike['id'] );
$cat = SW_Rest::catalog()->data;
sw_check( ! in_array( 'Bike', array_column( $cat['services'], 'name' ), true ) && 5 === count( $cat['services'] ), 'hidden services not offered' );
sw_check( ! isset( $cat['staff'][0]['email'] ) && ! isset( $cat['services'][0]['approval'] ), 'no private staff or service fields' );
$sl = SW_Rest::slots( new WP_REST_Request( array( 'service' => $cut['id'], 'date' => '2027-03-04' ) ) );
sw_check( 'no-store' === $sl->headers['Cache-Control'] && 5 === count( $sl->data['slots'] ), 'slots endpoint, not cached' );
sw_check( 404 === $err( SW_Rest::availability( new WP_REST_Request( array( 'service' => $bike['id'] ) ) ) ), 'hidden service has no availability' );
$GLOBALS['sw_trans'] = array();
sw_check( 400 === $err( SW_Rest::book( new WP_REST_Request( array( 'serviceId' => $cut['id'], 'website' => 'spam' ) ) ) ), 'honeypot' );
$res = SW_Rest::book( new WP_REST_Request( array( 'serviceId' => $cut['id'], 'date' => '2027-03-05', 'time' => '10:00', 'status' => 'approved', 'internalNote' => 'hack' ) + $person ) );
sw_check( 201 === $res->status && ! isset( $res->data['booking']['customer']['email'] ) && false !== strpos( $res->data['url'], 'key=' ), 'public booking: no private fields, private link returned' );
$view = SW_Rest::view( new WP_REST_Request( array( 'ref' => $res->data['booking']['ref'], 'key' => $res->data['token'] ) ) );
sw_check( 'Haircut' === $view->data['service']['name'] && 404 === $err( SW_Rest::view( new WP_REST_Request( array( 'ref' => $res->data['booking']['ref'], 'key' => 'nope' ) ) ) ), 'private link works, wrong key 404' );
for ( $i = 0; $i < 9; $i++ ) {
	SW_Rest::book( new WP_REST_Request( array( 'serviceId' => 999 ) ) );
}
sw_check( 429 === $err( SW_Rest::book( new WP_REST_Request( array( 'serviceId' => 999 ) ) ) ), 'rate limited after 10 attempts' );

echo "--- admin API ---\n";
sw_check( 401 === $err( SW_Rest_Admin::can_manage() ), 'admin needs login' );
$GLOBALS['sw_can'] = true;
$q = SW_Bookings::query( array( 'search' => 'Iva' ) );
sw_check( 1 === $q['total'] && 'Iva' === $q['items'][0]['customer']['name'], 'search by customer name' );
$q = SW_Bookings::query( array( 'from' => '2027-03-01', 'to' => '2027-03-31', 'status' => 'approved', 'perPage' => 3, 'page' => 2 ) );
sw_check( 3 === count( $q['items'] ) && $q['pages'] >= 3, 'filters and paging' );
$cal = SW_Rest_Admin::calendar( new WP_REST_Request( array( 'from' => '2027-03-01', 'to' => '2027-03-07' ) ) )->data;
sw_check( count( $cal['bookings'] ) >= 5 && 2 === count( $cal['sessions'] ) && array( array( '10:00', '14:00' ) ) === $cal['hours']->{$ana['id']}['2027-03-01'], 'calendar: bookings, sessions and working hours per person' );
$del = SW_Catalog::delete_service( $cut['id'] );
sw_check( ! $del['deleted'] && $del['hidden'], 'service with bookings is hidden, not deleted' );
$GLOBALS['sw_can'] = false;

echo empty( $GLOBALS['sw_failed'] ) ? "\nALL PASSED\n" : "\nFAILURES\n";
