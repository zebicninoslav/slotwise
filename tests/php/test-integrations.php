<?php
require __DIR__ . '/bootstrap.php';

// Monday 1 March 2027, 08:00 site time (Europe/Belgrade, UTC+1).
SW_DB::$clock = '2027-03-01 08:00:00';

$err  = fn( $v ) => $v instanceof WP_Error ? ( $v->data['status'] ?? 1 ) : 0;
$req  = fn( $p ) => new WP_REST_Request( $p );
$GLOBALS['sw_can'] = true;

SW_Schedule::save_week( 'business', 0, array_fill_keys( array( 1, 2, 3, 4, 5, 6 ), array( array( '09:00', '17:00' ) ) ) );
$ana  = SW_Catalog::save_staff( array( 'name' => 'Ana', 'email' => 'ana@studio.test' ) );
$mark = SW_Catalog::save_staff( array( 'name' => 'Marko' ) );
$loc  = SW_Catalog::save_term( 'locations', array( 'name' => 'Studio', 'address' => 'Main street 1, Loznica' ) );
$cut  = SW_Catalog::save_service( array( 'type' => 'appointment', 'name' => 'Haircut', 'price' => 25, 'duration' => 60, 'minNotice' => 0, 'locationId' => $loc['id'], 'staff' => array( $ana['id'], $mark['id'] ) ) );
$cabin = SW_Catalog::save_service( array( 'type' => 'rental', 'name' => 'Cabin', 'capacity' => 1, 'price' => 70, 'minNotice' => 0, 'rental' => array( 'minNights' => 1 ) ) );
SW_Settings::update( array( 'fields' => array( array( 'id' => 'src', 'label' => 'Heard from', 'type' => 'text' ) ) ) );
$b1 = SW_Bookings::create( array( 'serviceId' => $cut['id'], 'staffId' => $ana['id'], 'date' => '2027-03-02', 'time' => '10:00', 'name' => 'Petar, "Pera" Perić', 'email' => 'petar@example.com', 'phone' => '+381 64 1', 'note' => "Short; please\nthanks", 'fields' => array( 'src' => '=HYPERLINK("x")' ) ) );
$b2 = SW_Bookings::create( array( 'serviceId' => $cut['id'], 'staffId' => $mark['id'], 'date' => '2027-03-02', 'time' => '10:00', 'name' => 'Iva', 'email' => 'iva@example.com' ) );
$b3 = SW_Bookings::create( array( 'serviceId' => $cabin['id'], 'from' => '2027-03-05', 'to' => '2027-03-07', 'name' => 'Ölaf Ünal', 'email' => 'olaf@example.com' ) );
$GLOBALS['sw_cron'] = array();

echo "--- calendar feeds ---\n";
$feeds = SW_Rest_Admin::integrations()->data['feeds'];
sw_check( 3 === count( $feeds ) && 'all' === $feeds[0]['scope'] && 'staff:' . $ana['id'] === $feeds[1]['scope'], 'one feed for everything and one per staff member' );
preg_match( '/slotwise_feed=(\w+)/', $feeds[0]['url'], $m );
sw_check( 'all' === SW_Feeds::scope_for( $m[1] ) && null === SW_Feeds::scope_for( 'nope' ) && null === SW_Feeds::scope_for( '' ), 'secret link opens only its feed' );
$ics = SW_Feeds::ics( 'all' );
sw_check( 0 === strpos( $ics, "BEGIN:VCALENDAR\r\n" ) && 3 === substr_count( $ics, 'BEGIN:VEVENT' ), 'calendar with three bookings' );
sw_check( false !== strpos( $ics, 'DTSTART:20270302T090000Z' ) && false !== strpos( $ics, 'DTEND:20270302T100000Z' ), '10:00 in Belgrade is 09:00 UTC' );
sw_check( false !== strpos( $ics, 'SUMMARY:Haircut – Petar\, "Pera" Perić' ) && false !== strpos( $ics, 'Short\; please\nthanks' ), 'text escaped for calendars' );
sw_check( false !== strpos( $ics, 'LOCATION:Studio\, Main street 1\, Loznica' ), 'location included' );
$long = max( array_map( 'strlen', explode( "\r\n", $ics ) ) );
sw_check( $long <= 75 && mb_check_encoding( str_replace( "\r\n ", '', $ics ), 'UTF-8' ), 'long lines folded without breaking letters' );
$ana_ics = SW_Feeds::ics( 'staff:' . $ana['id'] );
sw_check( 1 === substr_count( $ana_ics, 'BEGIN:VEVENT' ) && false !== strpos( $ana_ics, 'Petar' ), 'Ana’s feed has only her booking' );
SW_Bookings::set_status( (int) $b2['id'], 'cancelled', 'staff' );
sw_check( 2 === substr_count( SW_Feeds::ics( 'all' ), 'BEGIN:VEVENT' ), 'cancelled bookings leave the feed' );
$new = SW_Rest_Admin::reset_feed( $req( array( 'scope' => 'all' ) ) )->data;
sw_check( $new[0]['url'] !== $feeds[0]['url'] && null === SW_Feeds::scope_for( $m[1] ), 'new link, old one stops working' );
sw_check( 404 === $err( SW_Rest_Admin::reset_feed( $req( array( 'scope' => 'staff:999' ) ) ) ), 'unknown feed' );

echo "--- CSV ---\n";
$csv = SW_Rest_Admin::export( $req( array( 'what' => 'bookings' ) ) )->data;
$parse = function ( $text ) {
	$h = fopen( 'php://temp', 'r+' );
	fwrite( $h, substr( $text, 3 ) );
	rewind( $h );
	$rows = array();
	while ( ( $r = fgetcsv( $h, 0, ',', '"', '' ) ) !== false ) {
		$rows[] = $r;
	}
	return $rows;
};
$lines = $parse( $csv['csv'] );
sw_check( "\xEF\xBB\xBF" === substr( $csv['csv'], 0, 3 ) && 'slotwise-bookings-2027-03-01.csv' === $csv['filename'], 'UTF-8 for Excel, dated file name' );
sw_check( 'Reference' === $lines[0][0] && 'Heard from' === end( $lines[0] ) && 4 === count( $lines ), 'header with custom questions, three bookings' );
$petar = $lines[1];
sw_check( 'Petar, "Pera" Perić' === $petar[8] && '+381 64 1' === $petar[10] && "Short; please\nthanks" === $petar[18] && '25.00' === $petar[12] && "'=HYPERLINK(\"x\")" === end( $petar ), 'commas and quotes kept, formulas made harmless' );
$active = SW_Feeds::bookings_csv( array( 'status' => 'active' ) );
sw_check( 3 === count( $parse( $active ) ), 'only active bookings' );
$range = SW_Feeds::bookings_csv( array( 'from' => '2027-03-05', 'to' => '2027-03-31' ) );
sw_check( 2 === count( $parse( $range ) ) && false !== strpos( $range, 'Ölaf' ), 'date range' );
$cust = SW_Rest_Admin::export( $req( array( 'what' => 'customers' ) ) )->data['csv'];
sw_check( 4 === count( $parse( $cust ) ) && false !== strpos( $cust, 'petar@example.com,"+381 64 1",1,25.00,2027-03-02' ), 'customers with bookings and total' );

echo "--- webhooks ---\n";
$GLOBALS['sw_requests'] = array();
$GLOBALS['sw_http']     = fn( $m, $url ) => false !== strpos( $url, '/down' ) ? array( 500, 'oops' ) : array( 200, 'ok' );
sw_check( 400 === $err( SW_Webhooks::save( array( array( 'url' => 'not a url', 'events' => array( 'booking.created' ) ) ) ) ), 'address checked' );
sw_check( 400 === $err( SW_Webhooks::save( array( array( 'url' => 'https://hooks.example/ok', 'events' => array( 'nope' ) ) ) ) ), 'at least one known event' );
$hooks = SW_Rest_Admin::save_webhooks( $req( array( 'webhooks' => array( array( 'url' => 'https://hooks.example/ok', 'events' => array( 'booking.created', 'booking.cancelled' ) ), array( 'url' => 'https://hooks.example/down', 'events' => array( 'booking.created' ) ) ) ) ) )->data;
sw_check( 2 === count( $hooks ) && 32 === strlen( $hooks[0]['secret'] ) && 0 === strpos( $hooks[0]['id'], 'wh_' ), 'saved with their own signing secret' );
$again = SW_Webhooks::save( array( array( 'id' => $hooks[0]['id'], 'url' => 'https://hooks.example/ok', 'events' => array( 'booking.created', 'booking.cancelled', 'booking.moved' ) ), $hooks[1] ) );
sw_check( $again[0]['secret'] === $hooks[0]['secret'], 'secret kept when edited' );
$b4 = SW_Bookings::create( array( 'serviceId' => $cut['id'], 'staffId' => $mark['id'], 'date' => '2027-03-03', 'time' => '11:00', 'name' => 'Zoran', 'email' => 'zoran@example.com' ) );
sw_check( 2 === count( array_filter( $GLOBALS['sw_cron'], fn( $e ) => 'slotwise_webhook_send' === $e[1] ) ) && ! $GLOBALS['sw_requests'], 'new booking queued for both, nothing sent during the booking' );
sw_run_cron();
$sent = $GLOBALS['sw_requests'][0];
$body = json_decode( $sent['args']['body'], true );
sw_check( 'https://hooks.example/ok' === $sent['url'] && 'booking.created' === $body['event'] && $b4['ref'] === $body['booking']['ref'] && 'zoran@example.com' === $body['booking']['customer']['email'], 'JSON with the booking' );
sw_check( 'sha256=' . hash_hmac( 'sha256', $sent['args']['body'], $hooks[0]['secret'] ) === $sent['args']['headers']['X-Slotwise-Signature'] && 'booking.created' === $sent['args']['headers']['X-Slotwise-Event'], 'signed so the receiver can check it' );
$later = array_values( array_filter( $GLOBALS['sw_later'] ?? array(), fn( $e ) => 'slotwise_webhook_send' === $e[1] ) );
sw_check( 1 === count( $later ) && 2 === $later[0][2][3] && $later[0][0] >= time() + 59, 'failed delivery retried a minute later' );
$st = array_column( SW_Webhooks::all(), 'lastStatus', 'url' );
sw_check( 'ok' === $st['https://hooks.example/ok'] && 'HTTP 500' === $st['https://hooks.example/down'], 'last result shown per webhook' );
for ( $i = 2; $i <= 4; $i++ ) {
	SW_Webhooks::deliver( $hooks[1]['id'], 'booking.created', $body, $i );
}
sw_check( 3 === count( array_filter( array_merge( $GLOBALS['sw_later'], $GLOBALS['sw_cron'] ), fn( $e ) => 'slotwise_webhook_send' === $e[1] ) ), 'three retries, then it stops' );
$GLOBALS['sw_cron'] = array();
$GLOBALS['sw_requests'] = array();
SW_Bookings::set_status( (int) $b4['id'], 'cancelled', 'staff' );
SW_Bookings::update( (int) $b1['id'], array( 'date' => '2027-03-02', 'time' => '12:00' ) );
sw_run_cron();
sw_check( array( 'booking.cancelled', 'booking.moved' ) === array_map( fn( $r ) => json_decode( $r['args']['body'], true )['event'], $GLOBALS['sw_requests'] ), 'cancel and move sent only to the hook that wants them' );
$t = SW_Rest_Admin::test_webhook( $req( array( 'id' => $hooks[0]['id'] ) ) )->data;
sw_check( $t['ok'] && 200 === $t['status'], 'test delivery' );
sw_check( count( SW_Webhooks::log() ) >= 5 && 'ping' === SW_Webhooks::log()[0]['event'], 'delivery log' );
SW_Webhooks::save( array() );
$GLOBALS['sw_cron'] = array();
SW_Bookings::create( array( 'serviceId' => $cut['id'], 'staffId' => $ana['id'], 'date' => '2027-03-04', 'time' => '09:00', 'name' => 'No hooks', 'email' => 'x@example.com' ) );
sw_check( ! array_filter( $GLOBALS['sw_cron'], fn( $e ) => 'slotwise_webhook_send' === $e[1] ), 'no webhooks, nothing queued' );

echo "--- Google Calendar: setup ---\n";
sw_check( ! SW_Google::status()['configured'] && '' === SW_Google::status()['calendars'][0]['connectUrl'], 'nothing to connect before the owner adds their OAuth client' );
sw_check( 400 === $err( SW_Rest_Admin::save_google( $req( array( 'clientId' => 'abc', 'clientSecret' => 's' ) ) ) ), 'Client ID format checked' );
$g = SW_Rest_Admin::save_google( $req( array( 'clientId' => '123-abc.apps.googleusercontent.com', 'clientSecret' => 'GOCSPX-secret' ) ) )->data;
sw_check( $g['configured'] && $g['hasSecret'] && ! isset( $g['clientSecret'] ) && 'https://example.test/wp-admin/admin-post.php?action=slotwise_google' === $g['redirectUri'], 'owner’s own client saved; secret never sent back' );
SW_Google::save_client( array( 'clientId' => '123-abc.apps.googleusercontent.com', 'clientSecret' => '' ) );
sw_check( SW_Google::status()['hasSecret'], 'saving without retyping the secret keeps it' );
$url = $g['calendars'][1]['connectUrl'];
sw_check( 0 === strpos( $url, 'https://accounts.google.com/o/oauth2/v2/auth?' ) && false !== strpos( $url, 'client_id=123-abc.apps.googleusercontent.com' ) && false !== strpos( $url, 'access_type=offline' ) && false !== strpos( $url, 'calendar.events' ), 'connect link uses the owner’s client' );
parse_str( parse_url( $url, PHP_URL_QUERY ), $qs );

// A small fake Google.
$GLOBALS['g_events'] = array();
$GLOBALS['g_seq']    = 0;
$GLOBALS['g_revoked'] = false;
$jwt = 'x.' . rtrim( strtr( base64_encode( json_encode( array( 'email' => 'ana.salon@gmail.com' ) ) ), '+/', '-_' ), '=' ) . '.y';
$GLOBALS['sw_http'] = function ( $method, $url, $args ) use ( $jwt ) {
	if ( 0 === strpos( $url, 'https://oauth2.googleapis.com/token' ) ) {
		$b = $args['body'];
		if ( 'authorization_code' === $b['grant_type'] ) {
			return 'good' === $b['code'] ? array( 200, json_encode( array( 'access_token' => 'AT1', 'refresh_token' => 'RT1', 'expires_in' => 3600, 'id_token' => $jwt ) ) ) : array( 400, json_encode( array( 'error' => 'invalid_grant', 'error_description' => 'Bad Request' ) ) );
		}
		return $GLOBALS['g_revoked'] ? array( 400, '{"error":"invalid_grant"}' ) : array( 200, json_encode( array( 'access_token' => 'AT2', 'expires_in' => 3600 ) ) );
	}
	if ( false !== strpos( $url, '/revoke' ) ) {
		return array( 200, '' );
	}
	$path = substr( parse_url( $url, PHP_URL_PATH ), strlen( '/calendar/v3' ) );
	if ( '/users/me/calendarList' === $path ) {
		return array( 200, json_encode( array( 'items' => array( array( 'id' => 'ana.salon@gmail.com', 'summary' => 'ana.salon@gmail.com', 'primary' => true ), array( 'id' => 'work123@group.calendar.google.com', 'summary' => 'Salon' ) ) ) ) );
	}
	if ( preg_match( '~^/calendars/([^/]+)/events(?:/([^/]+))?$~', $path, $m ) ) {
		$cal = rawurldecode( $m[1] );
		$id  = $m[2] ?? '';
		if ( 'GET' === $method && ! $id ) {
			return array( 200, json_encode( array( 'items' => array(
				array( 'id' => 'dentist', 'start' => array( 'dateTime' => '2027-03-03T13:00:00+01:00' ), 'end' => array( 'dateTime' => '2027-03-03T14:30:00+01:00' ) ),
				array( 'id' => 'utc', 'start' => array( 'dateTime' => '2027-03-04T08:00:00Z' ), 'end' => array( 'dateTime' => '2027-03-04T09:00:00Z' ) ),
				array( 'id' => 'free', 'transparency' => 'transparent', 'start' => array( 'dateTime' => '2027-03-03T10:00:00+01:00' ), 'end' => array( 'dateTime' => '2027-03-03T11:00:00+01:00' ) ),
				array( 'id' => 'ours', 'extendedProperties' => array( 'private' => array( 'slotwise_booking' => '1' ) ), 'start' => array( 'dateTime' => '2027-03-03T15:00:00+01:00' ), 'end' => array( 'dateTime' => '2027-03-03T16:00:00+01:00' ) ),
				array( 'id' => 'trip', 'start' => array( 'date' => '2027-03-05' ), 'end' => array( 'date' => '2027-03-06' ) ),
			) ) ) );
		}
		if ( 'POST' === $method ) {
			$new = 'ev' . ( ++$GLOBALS['g_seq'] );
			$GLOBALS['g_events'][ $cal ][ $new ] = json_decode( $args['body'], true );
			return array( 200, json_encode( array( 'id' => $new ) ) );
		}
		if ( ! isset( $GLOBALS['g_events'][ $cal ][ $id ] ) ) {
			return array( 404, '{"error":{"message":"Not Found"}}' );
		}
		if ( 'PUT' === $method ) {
			$GLOBALS['g_events'][ $cal ][ $id ] = json_decode( $args['body'], true );
			return array( 200, json_encode( array( 'id' => $id ) ) );
		}
		if ( 'DELETE' === $method ) {
			unset( $GLOBALS['g_events'][ $cal ][ $id ] );
			return array( 204, '' );
		}
	}
	return array( 404, '{}' );
};

echo "--- Google Calendar: connecting ---\n";
sw_check( 400 === $err( SW_Google::connect( 'good', 'staff:' . $ana['id'] . '|forged' ) ), 'forged state refused' );
sw_check( 400 === $err( SW_Google::connect( 'bad', $qs['state'] ) ), 'code Google refuses' );
$c = SW_Google::connect( 'good', $qs['state'] );
sw_check( ! is_wp_error( $c ) && 'ana.salon@gmail.com' === $c['email'] && 'primary' === $c['calendar'] && $c['blockBusy'], 'Ana connected with her Google account' );
$ev = $GLOBALS['g_events']['primary'] ?? array();
sw_check( 2 === count( $ev ), 'her upcoming bookings sent to Google straight away' );
$first = reset( $ev );
sw_check( '2027-03-02T12:00:00' === $first['start']['dateTime'] && 'Europe/Belgrade' === $first['start']['timeZone'] && 0 === strpos( $first['summary'], 'Haircut – Petar' ) && (string) $b1['id'] === $first['extendedProperties']['private']['slotwise_booking'], 'event with time zone, title and booking link' );
sw_check( false !== strpos( $first['description'], '+381 64 1' ) && 'Studio, Main street 1, Loznica' === $first['location'], 'phone and place in the event' );

echo "--- Google Calendar: busy times block booking ---\n";
$times = array_column( SW_Availability::slots( $cut, '2027-03-03', $ana['id'] ), 'time' );
sw_check( ! in_array( '13:00', $times, true ) && ! in_array( '14:00', $times, true ) && in_array( '14:30', $times, true ) && in_array( '12:00', $times, true ), 'dentist 13:00–14:30 blocks Ana' );
sw_check( in_array( '10:00', $times, true ) && in_array( '15:00', $times, true ), '"free" events and Slotwise’s own events do not block' );
sw_check( ! in_array( '09:00', array_column( SW_Availability::slots( $cut, '2027-03-04', $ana['id'] ), 'time' ), true ), 'UTC event converted to local time (09:00)' );
sw_check( ! SW_Availability::slots( $cut, '2027-03-05', $ana['id'] ) && SW_Availability::slots( $cut, '2027-03-05', $mark['id'] ), 'all-day event blocks only Ana' );
sw_check( 409 === $err( SW_Bookings::create( array( 'serviceId' => $cut['id'], 'staffId' => $ana['id'], 'date' => '2027-03-03', 'time' => '13:00', 'name' => 'X', 'email' => 'x2@example.com' ) ) ), 'booking a busy time refused' );
$any = SW_Bookings::create( array( 'serviceId' => $cut['id'], 'date' => '2027-03-03', 'time' => '13:00', 'name' => 'Y', 'email' => 'y@example.com' ) );
sw_check( ! is_wp_error( $any ) && (int) $mark['id'] === (int) $any['staff_id'], '"Anyone" goes to Marko instead' );
SW_Rest_Admin::update_google( $req( array( 'key' => 'staff-' . $ana['id'], 'blockBusy' => false ) ) );
sw_check( in_array( '13:00', array_column( SW_Availability::slots( $cut, '2027-03-03', $ana['id'] ), 'time' ), true ), 'blocking can be switched off' );
SW_Rest_Admin::update_google( $req( array( 'key' => 'staff-' . $ana['id'], 'blockBusy' => true ) ) );

echo "--- Google Calendar: changes follow the booking ---\n";
$GLOBALS['sw_cron'] = array();
$b5 = SW_Bookings::create( array( 'serviceId' => $cut['id'], 'staffId' => $ana['id'], 'date' => '2027-03-08', 'time' => '09:00', 'name' => 'Mila', 'email' => 'mila@example.com' ) );
sw_check( 2 === count( $GLOBALS['g_events']['primary'] ), 'not sent during the booking itself' );
sw_run_cron();
$row = SW_DB::find( 'bookings', $b5['id'] );
sw_check( 3 === count( $GLOBALS['g_events']['primary'] ) && 'staff:' . $ana['id'] . '|primary' === $row['gcal_key'], 'added by the background job' );
SW_Bookings::update( (int) $b5['id'], array( 'date' => '2027-03-08', 'time' => '11:00' ) );
sw_run_cron();
sw_check( '2027-03-08T11:00:00' === $GLOBALS['g_events']['primary'][ $row['gcal_event'] ]['start']['dateTime'], 'moved in Google too' );
SW_Bookings::update( (int) $b5['id'], array( 'staffId' => $mark['id'] ) );
sw_run_cron();
sw_check( ! isset( $GLOBALS['g_events']['primary'][ $row['gcal_event'] ] ) && '' === SW_DB::find( 'bookings', $b5['id'] )['gcal_event'], 'given to Marko (not connected): removed from Ana’s calendar' );
SW_Bookings::update( (int) $b5['id'], array( 'staffId' => $ana['id'] ) );
sw_run_cron();
$row = SW_DB::find( 'bookings', $b5['id'] );
unset( $GLOBALS['g_events']['primary'][ $row['gcal_event'] ] ); // Ana deletes it in Google by hand.
SW_Bookings::update( (int) $b5['id'], array( 'date' => '2027-03-08', 'time' => '12:00' ) );
sw_run_cron();
$row2 = SW_DB::find( 'bookings', $b5['id'] );
sw_check( $row2['gcal_event'] !== $row['gcal_event'] && isset( $GLOBALS['g_events']['primary'][ $row2['gcal_event'] ] ), 'deleted in Google by hand: added again on the next change' );
SW_Bookings::set_status( (int) $b5['id'], 'cancelled', 'staff' );
sw_run_cron();
sw_check( ! isset( $GLOBALS['g_events']['primary'][ $row2['gcal_event'] ] ) && '' === SW_DB::find( 'bookings', $b5['id'] )['gcal_event'], 'cancelled: removed from Google' );

echo "--- Google Calendar: calendars, business, errors ---\n";
$cals = SW_Rest_Admin::google_calendars( $req( array( 'key' => 'staff-' . $ana['id'] ) ) )->data;
sw_check( 2 === count( $cals ) && $cals[0]['primary'] && 'Salon' === $cals[1]['name'], 'her calendars listed' );
SW_Rest_Admin::update_google( $req( array( 'key' => 'staff-' . $ana['id'], 'calendar' => 'work123@group.calendar.google.com', 'calendarName' => 'Salon' ) ) );
sw_check( 2 === count( $GLOBALS['g_events']['work123@group.calendar.google.com'] ?? array() ) && 0 === count( $GLOBALS['g_events']['primary'] ), 'switching calendars moves her upcoming bookings' );
// Business calendar for the cabin.
parse_str( parse_url( SW_Google::status()['calendars'][0]['connectUrl'], PHP_URL_QUERY ), $qb );
SW_Google::connect( 'good', $qb['state'] );
sw_check( 2 === count( $GLOBALS['g_events']['primary'] ) && false !== strpos( wp_json_encode( $GLOBALS['g_events']['primary'] ), 'Cabin' ), 'business calendar gets the cabin and Marko’s booking' );
sw_check( ! SW_Google::status()['calendars'][0]['blockBusy'], 'business calendar does not block times by default' );
$GLOBALS['g_revoked'] = true;
$d = get_option( 'slotwise_google' );
$d['connections'][ 'staff:' . $ana['id'] ]['expires'] = 0;
update_option( 'slotwise_google', $d );
$res = SW_Google::push( (int) $b1['id'] );
$st  = SW_Google::status()['calendars'][1];
sw_check( is_wp_error( $res ) && false !== strpos( $st['error'], 'connect again' ), 'access removed in Google: shown so the owner can reconnect' );
$GLOBALS['g_revoked'] = false;
$sync = SW_Rest_Admin::sync_google()->data;
sw_check( 1 === $sync['calendars'] && '' === $sync['google']['calendars'][1]['error'] && $sync['google']['calendars'][1]['syncedAt'], 'Sync now reads busy times and clears the error' );
$GLOBALS['sw_requests'] = array();
SW_Rest_Admin::disconnect_google( $req( array( 'key' => 'staff-' . $ana['id'] ) ) );
sw_check( false !== strpos( $GLOBALS['sw_requests'][0]['url'], '/revoke' ) && ! SW_Google::status()['calendars'][1]['connected'], 'disconnect tells Google to drop the access' );
sw_check( in_array( '13:00', array_column( SW_Availability::slots( $cut, '2027-03-10', $ana['id'] ), 'time' ), true ) && ! isset( get_option( 'slotwise_google_busy' )[ 'staff:' . $ana['id'] ] ), 'her busy times are forgotten' );
SW_Google::save_client( array( 'clientId' => '999-new.apps.googleusercontent.com', 'clientSecret' => 'x' ) );
sw_check( ! SW_Google::status()['calendars'][0]['connected'], 'a different OAuth client drops old connections' );

echo "\n" . ( empty( $GLOBALS['sw_failed'] ) ? 'ALL PASSED' : 'SOME FAILED' ) . "\n";
exit( empty( $GLOBALS['sw_failed'] ) ? 0 : 1 );
