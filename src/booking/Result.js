import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { get, post, errorMessage } from '../shared/api';
import { setup, money, time, longDate, formatDate, nightsLabel } from '../shared/format';
import { Button, Field, Spinner, ErrorBox } from '../shared/ui';
import { WhenAppointment, WhenEvent, WhenRental } from './When';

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
	const [ notice, setNotice ] = useState( '' );
	useEffect( () => {
		// A fresh booking is shown at once; what the customer may change comes with the full view.
		get( '/bookings/view', { ref: reference, key: token } )
			.then( setB )
			.catch( ( e ) => ! initial && setError( errorMessage( e ) ) );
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
			{ notice && (
				<p className="sw-result__notice" role="status">
					{ notice }
				</p>
			) }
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
			{ b.canCancel !== undefined && (
				<Manage
					b={ b }
					reference={ reference }
					token={ token }
					onChange={ ( next, message ) => {
						setB( next );
						setNotice( message );
					} }
				/>
			) }
			{ ! fresh && b.accountUrl && (
				<a className="sw-link-button" href={ b.accountUrl }>
					{ __( 'All my bookings', 'slotwise' ) }
				</a>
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

const until = ( dt ) => `${ longDate( dt.slice( 0, 10 ) ) }, ${ time( dt.slice( 11, 16 ) ) }`;

/**
 * Cancel or move the booking, within the business's rules.
 */
function Manage( { b, reference, token, onChange } ) {
	const [ mode, setMode ] = useState( '' );
	const [ reason, setReason ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const active = b.status === 'approved' || b.status === 'pending';
	if ( ! active ) {
		return null;
	}
	const can = b.canCancel || b.canReschedule;
	let rule = '';
	if ( b.canCancel && b.canReschedule && b.cancelUntil === b.rescheduleUntil ) {
		rule = sprintf( __( 'You can change or cancel this booking online until %s.', 'slotwise' ), until( b.cancelUntil ) );
	} else if ( can ) {
		rule = [
			b.canReschedule ? sprintf( __( 'You can change it until %s.', 'slotwise' ), until( b.rescheduleUntil ) ) : '',
			b.canCancel ? sprintf( __( 'You can cancel it until %s.', 'slotwise' ), until( b.cancelUntil ) ) : '',
		]
			.filter( Boolean )
			.join( ' ' );
	} else if ( b.cancelUntil || b.rescheduleUntil ) {
		rule = __( 'It is too late to change this booking online. Please contact us.', 'slotwise' );
	}
	if ( ! rule ) {
		return null;
	}

	const run = ( path, data, message ) => {
		setBusy( true );
		setError( '' );
		return post( path, { ref: reference, key: token, ...data } )
			.then( ( next ) => {
				setMode( '' );
				onChange( next, message );
			} )
			.catch( ( e ) => setError( errorMessage( e ) ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<section className="sw-manage" aria-label={ __( 'Change your booking', 'slotwise' ) }>
			<p className="sw-manage__rule">{ rule }</p>
			{ ! mode && can && (
				<div className="sw-actions sw-actions--center">
					{ b.canReschedule && (
						<Button variant="secondary" onClick={ () => setMode( 'move' ) }>
							{ b.type === 'rental' ? __( 'Change dates', 'slotwise' ) : __( 'Change date or time', 'slotwise' ) }
						</Button>
					) }
					{ b.canCancel && (
						<Button variant="danger" onClick={ () => setMode( 'cancel' ) }>
							{ __( 'Cancel booking', 'slotwise' ) }
						</Button>
					) }
				</div>
			) }
			{ mode === 'cancel' && (
				<form
					className="sw-manage__box"
					onSubmit={ ( e ) => {
						e.preventDefault();
						run( '/bookings/cancel', { reason }, __( 'Your booking is cancelled. We sent you a confirmation.', 'slotwise' ) );
					} }
				>
					<strong>{ __( 'Cancel this booking?', 'slotwise' ) }</strong>
					{ b.paid > 0 && <p className="sw-muted">{ sprintf( __( 'You paid %s. We will be in touch about the refund.', 'slotwise' ), money( b.paid, b.currency ) ) }</p> }
					<Field label={ __( 'Reason (optional)', 'slotwise' ) }>{ ( id ) => <textarea id={ id } className="sw-input" rows="2" value={ reason } onChange={ ( e ) => setReason( e.target.value ) } /> }</Field>
					{ error && <ErrorBox message={ error } /> }
					<div className="sw-actions sw-actions--left">
						<Button type="submit" variant="danger" busy={ busy }>
							{ __( 'Yes, cancel it', 'slotwise' ) }
						</Button>
						<Button variant="secondary" onClick={ () => setMode( '' ) }>
							{ __( 'Keep my booking', 'slotwise' ) }
						</Button>
					</div>
				</form>
			) }
			{ mode === 'move' && <Move b={ b } reference={ reference } token={ token } busy={ busy } error={ error } onSave={ ( data ) => run( '/bookings/reschedule', data, __( 'Your booking was moved. We sent you the new details.', 'slotwise' ) ) } onClose={ () => setMode( '' ) } /> }
		</section>
	);
}

/**
 * Picks the new time with the same calendar as booking, leaving the
 * customer's own place out so a stay can shift by a day.
 */
function Move( { b, reference, token, busy, error, onSave, onClose } ) {
	const [ data, setData ] = useState( null );
	const [ loadError, setLoadError ] = useState( '' );
	const [ pick, setPick ] = useState( {} );
	const [ staffId, setStaffId ] = useState( b.staff ? b.staff.id : 0 );
	useEffect( () => {
		get( '/catalog' )
			.then( ( res ) => {
				setup( res.settings );
				setData( res );
			} )
			.catch( ( e ) => setLoadError( errorMessage( e ) ) );
	}, [] );
	if ( loadError ) {
		return <ErrorBox message={ loadError } />;
	}
	if ( ! data ) {
		return <Spinner />;
	}
	const svc = data.services.find( ( s ) => s.id === b.service.id );
	if ( ! svc ) {
		return <ErrorBox message={ __( 'This service can no longer be booked online. Please contact us.', 'slotwise' ) } />;
	}
	const people = data.staff.filter( ( p ) => svc.staff.includes( p.id ) );
	const extra = { ref: reference, key: token };
	const common = {
		svc,
		today: data.today,
		pick,
		setPick,
		qty: b.quantity,
		setQty: () => {},
		fixedQty: true,
		extra,
		nextLabel: busy ? __( 'Moving…', 'slotwise' ) : __( 'Move my booking', 'slotwise' ),
		onNext: () => onSave( { date: pick.date, time: pick.time, staffId, sessionId: pick.sessionId, from: pick.from, to: pick.to } ),
	};
	return (
		<div className="sw-manage__box sw-manage__move">
			<div className="sw-manage__move-head">
				<strong>{ __( 'Choose the new time', 'slotwise' ) }</strong>
				<button type="button" className="sw-link" onClick={ onClose }>
					{ __( 'Keep the current time', 'slotwise' ) }
				</button>
			</div>
			{ svc.type === 'appointment' && data.settings.chooseStaff && people.length > 1 && (
				<Field label={ __( 'With', 'slotwise' ) }>
					{ ( id ) => (
						<select
							id={ id }
							className="sw-input"
							value={ staffId }
							onChange={ ( e ) => {
								setStaffId( Number( e.target.value ) );
								setPick( {} );
							} }
						>
							<option value={ 0 }>{ __( 'Anyone available', 'slotwise' ) }</option>
							{ people.map( ( p ) => (
								<option key={ p.id } value={ p.id }>
									{ p.name }
								</option>
							) ) }
						</select>
					) }
				</Field>
			) }
			{ error && <ErrorBox message={ error } /> }
			{ svc.type === 'appointment' && <WhenAppointment { ...common } staffId={ staffId } /> }
			{ svc.type === 'event' && <WhenEvent { ...common } /> }
			{ svc.type === 'rental' && <WhenRental { ...common } /> }
		</div>
	);
}
