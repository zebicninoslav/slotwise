import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { get, post, errorMessage } from '../shared/api';
import { money, time, longDate, formatDate, nightsLabel } from '../shared/format';
import { Button, Spinner, ErrorBox } from '../shared/ui';

const pad = ( n ) => String( n ).padStart( 2, '0' );
const stamp = ( date, hm ) => date.replace( /-/g, '' ) + 'T' + ( hm || '00:00' ).replace( ':', '' ) + '00';

/** Google Calendar link and an .ics file for the booking. */
function calendarLinks( b ) {
	const allDay = b.type === 'rental' && b.start === '00:00';
	const start = allDay ? b.date.replace( /-/g, '' ) : stamp( b.date, b.start );
	const end = allDay ? b.endDate.replace( /-/g, '' ) : stamp( b.endDate, b.end );
	const title = b.service.name;
	const where = b.location ? [ b.location.name, b.location.address ].filter( Boolean ).join( ', ' ) : '';
	const details = sprintf( __( 'Booking %s', 'slotwise' ), b.ref ) + ( b.staff ? ' · ' + b.staff.name : '' );
	const google =
		'https://calendar.google.com/calendar/render?action=TEMPLATE&text=' +
		encodeURIComponent( title ) +
		'&dates=' +
		start +
		'/' +
		end +
		'&details=' +
		encodeURIComponent( details ) +
		( where ? '&location=' + encodeURIComponent( where ) : '' );
	const now = new Date();
	const dtstamp = `${ now.getUTCFullYear() }${ pad( now.getUTCMonth() + 1 ) }${ pad( now.getUTCDate() ) }T${ pad( now.getUTCHours() ) }${ pad( now.getUTCMinutes() ) }00Z`;
	const esc = ( s ) => s.replace( /([,;\\])/g, '\\$1' );
	const ics = [
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//Slotwise//EN',
		'BEGIN:VEVENT',
		`UID:${ b.ref }@slotwise`,
		`DTSTAMP:${ dtstamp }`,
		allDay ? `DTSTART;VALUE=DATE:${ start }` : `DTSTART:${ start }`,
		allDay ? `DTEND;VALUE=DATE:${ end }` : `DTEND:${ end }`,
		`SUMMARY:${ esc( title ) }`,
		`DESCRIPTION:${ esc( details ) }`,
		where ? `LOCATION:${ esc( where ) }` : '',
		'END:VEVENT',
		'END:VCALENDAR',
	]
		.filter( Boolean )
		.join( '\r\n' );
	return { google, ics: 'data:text/calendar;charset=utf-8,' + encodeURIComponent( ics ) };
}

/**
 * The confirmation screen and the page behind the private booking link.
 */
export default function Result( { initial, reference, token, fresh, url } ) {
	const [ b, setB ] = useState( initial || null );
	const [ error, setError ] = useState( '' );
	const [ paying, setPaying ] = useState( false );
	useEffect( () => {
		if ( ! initial ) {
			get( '/bookings/view', { ref: reference, key: token } )
				.then( setB )
				.catch( ( e ) => setError( errorMessage( e ) ) );
		}
	}, [] );

	if ( error ) {
		return <ErrorBox message={ error } />;
	}
	if ( ! b ) {
		return <Spinner />;
	}
	const states = {
		approved: [ '✓', __( 'You are booked!', 'slotwise' ), __( 'Your booking is confirmed. We sent the details to your email.', 'slotwise' ) ],
		pending: [ '…', __( 'Request received', 'slotwise' ), __( 'We will confirm your booking by email shortly.', 'slotwise' ) ],
		cancelled: [ '×', __( 'Booking cancelled', 'slotwise' ), __( 'This booking has been cancelled.', 'slotwise' ) ],
		rejected: [ '×', __( 'Booking not accepted', 'slotwise' ), __( 'Sorry, we could not accept this booking.', 'slotwise' ) ],
		no_show: [ '–', __( 'Missed booking', 'slotwise' ), '' ],
	};
	let [ icon, title, text ] = states[ b.status ] || states.pending;
	const awaitingPayment = b.status === 'pending' && b.payment.method === 'woocommerce' && b.payment.status === 'unpaid';
	if ( awaitingPayment ) {
		title = __( 'Waiting for payment', 'slotwise' );
		text = b.canPay ? __( 'Your place is held for a short time. Complete the payment to confirm it.', 'slotwise' ) : __( 'The payment was not completed and the place was released.', 'slotwise' );
	}
	const when =
		b.type === 'rental'
			? `${ formatDate( b.date ) } – ${ formatDate( b.endDate ) } · ${ nightsLabel( b.nights, b.start === '00:00' ? 'day' : 'night' ) }`
			: `${ longDate( b.date ) }, ${ time( b.start ) }–${ time( b.end ) }`;
	const rows = [
		[ __( 'Booking', 'slotwise' ), <code key="c">{ b.ref }</code> ],
		[ __( 'Service', 'slotwise' ), b.service.name ],
		[ __( 'When', 'slotwise' ), when ],
	];
	if ( b.staff ) {
		rows.push( [ __( 'With', 'slotwise' ), b.staff.name ] );
	}
	if ( b.location ) {
		rows.push( [ __( 'Where', 'slotwise' ), [ b.location.name, b.location.address ].filter( Boolean ).join( ', ' ) ] );
	}
	if ( b.quantity > 1 ) {
		rows.push( [ b.type === 'rental' ? __( 'Units', 'slotwise' ) : __( 'Guests', 'slotwise' ), b.quantity ] );
	}
	b.extras.forEach( ( e ) => rows.push( [ e.name, e.qty > 1 ? `× ${ e.qty }` : __( 'Included', 'slotwise' ) ] ) );
	if ( b.discount > 0 ) {
		rows.push( [ __( 'Discount', 'slotwise' ), '−' + money( b.discount, b.currency ) ] );
	}
	if ( b.price > 0 ) {
		rows.push( [ __( 'Total', 'slotwise' ), money( b.price, b.currency ) ] );
		if ( b.paid > 0 ) {
			rows.push( [ __( 'Paid', 'slotwise' ), money( b.paid, b.currency ) ] );
		}
		if ( b.paid > 0 && b.due > 0 ) {
			rows.push( [ __( 'To pay on the day', 'slotwise' ), money( b.due, b.currency ) ] );
		}
	}
	const active = b.status === 'approved' || b.status === 'pending';
	const cal = calendarLinks( b );

	return (
		<div className={ `sw-result sw-result--${ b.status }` }>
			<div className="sw-result__icon" aria-hidden="true">
				{ icon }
			</div>
			<h2 className="sw-result__title">{ title }</h2>
			{ text && <p className="sw-result__text">{ text }</p> }
			<dl className="sw-result__rows">
				{ rows.map( ( [ k, v ] ) => (
					<div key={ k }>
						<dt>{ k }</dt>
						<dd>{ v }</dd>
					</div>
				) ) }
			</dl>
			{ b.canPay && (
				<div className="sw-actions sw-actions--center">
					<Button
						busy={ paying }
						onClick={ () => {
							setPaying( true );
							post( '/bookings/pay', { ref: reference, key: token } )
								.then( ( r ) => window.location.assign( r.payUrl ) )
								.catch( ( e ) => {
									setPaying( false );
									setError( errorMessage( e ) );
								} );
						} }
					>
						{ __( 'Complete payment', 'slotwise' ) }
					</Button>
				</div>
			) }
			{ active && ! awaitingPayment && (
				<div className="sw-actions sw-actions--center">
					<a className="sw-button sw-button--secondary" href={ cal.google } target="_blank" rel="noreferrer">
						{ __( 'Add to Google Calendar', 'slotwise' ) }
					</a>
					<a className="sw-button sw-button--secondary" href={ cal.ics } download={ `${ b.ref }.ics` }>
						{ __( 'Download .ics', 'slotwise' ) }
					</a>
				</div>
			) }
			{ fresh && (
				<p className="sw-muted sw-center">
					{ __( 'Keep this link to see your booking any time:', 'slotwise' ) }{ ' ' }
					<a href={ url }>{ __( 'your booking page', 'slotwise' ) }</a>
				</p>
			) }
			{ fresh && (
				<a className="sw-link-button" href={ window.location.pathname }>
					{ __( 'Make another booking', 'slotwise' ) }
				</a>
			) }
		</div>
	);
}
