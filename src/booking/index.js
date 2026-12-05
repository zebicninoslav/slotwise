/**
 * Slotwise booking widget: service → staff → when → details → done.
 * With ?booking=REF&key=TOKEN in the URL it shows that booking instead.
 */
import { createRoot, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { get, post, errorMessage } from '../shared/api';
import { setup, money, duration, priceLabel, time, longDate, formatDate, nights, nightsLabel, initials } from '../shared/format';
import { Button, Spinner, ErrorBox } from '../shared/ui';
import { WhenAppointment, WhenEvent, WhenRental } from './When';
import Details from './Details';
import Result from './Result';
import Account from './Account';
import './style.css';

export function priceFor( svc, qty, pick ) {
	let n = 1;
	if ( svc.type === 'rental' && pick.from && pick.to ) {
		n = nights( pick.from, pick.to ) + ( svc.rental.unit === 'day' ? 1 : 0 );
	}
	switch ( svc.priceUnit ) {
		case 'person':
		case 'stay':
			return svc.price * qty;
		case 'night':
			return svc.price * qty * n;
		default:
			return svc.price;
	}
}

const TYPE_LABEL = {
	appointment: () => __( 'Appointment', 'slotwise' ),
	event: () => __( 'Event', 'slotwise' ),
	rental: () => __( 'Rental', 'slotwise' ),
};

function ServiceCard( { svc, onPick } ) {
	const facts = [];
	if ( svc.type !== 'rental' ) {
		facts.push( duration( svc.duration ) );
	}
	if ( svc.type === 'event' ) {
		facts.push( __( 'Set dates', 'slotwise' ) );
	}
	if ( svc.type === 'appointment' && svc.capacity > 1 ) {
		facts.push( sprintf( __( 'Group up to %d', 'slotwise' ), svc.capacity ) );
	}
	if ( svc.type === 'rental' && svc.rental.minNights > 1 ) {
		facts.push( nightsLabel( svc.rental.minNights, svc.rental.unit ) + ' ' + __( 'min.', 'slotwise' ) );
	}
	return (
		<button type="button" className="sw-service" onClick={ () => onPick( svc ) } style={ { '--sw-svc': svc.color } }>
			{ svc.image ? <span className="sw-service__image" style={ { backgroundImage: `url("${ svc.image }")` } } aria-hidden="true" /> : <span className="sw-service__band" aria-hidden="true" /> }
			<span className="sw-service__body">
				<span className="sw-service__type">{ TYPE_LABEL[ svc.type ]() }</span>
				<span className="sw-service__name">{ svc.name }</span>
				{ svc.description && <span className="sw-service__desc">{ svc.description.replace( /<[^>]+>/g, '' ) }</span> }
				<span className="sw-service__foot">
					<span className="sw-service__facts">{ facts.join( ' · ' ) }</span>
					<strong className="sw-service__price">{ svc.price > 0 ? priceLabel( svc ) : __( 'Free', 'slotwise' ) }</strong>
				</span>
			</span>
		</button>
	);
}

function StaffPick( { svc, staff, onPick } ) {
	const people = staff.filter( ( p ) => svc.staff.includes( p.id ) );
	return (
		<div className="sw-staff-list">
			<button type="button" className="sw-person" onClick={ () => onPick( 0 ) }>
				<span className="sw-avatar sw-avatar--any" aria-hidden="true">
					★
				</span>
				<span>
					<strong>{ __( 'Anyone available', 'slotwise' ) }</strong>
					<small>{ __( 'Most free times', 'slotwise' ) }</small>
				</span>
			</button>
			{ people.map( ( p ) => (
				<button key={ p.id } type="button" className="sw-person" onClick={ () => onPick( p.id ) }>
					{ p.image ? (
						<img className="sw-avatar" src={ p.image } alt="" />
					) : (
						<span className="sw-avatar" style={ { background: p.color } } aria-hidden="true">
							{ initials( p.name ) }
						</span>
					) }
					<span>
						<strong>{ p.name }</strong>
						{ p.bio && <small>{ p.bio }</small> }
					</span>
				</button>
			) ) }
		</div>
	);
}

export function whenText( svc, pick, sessions ) {
	if ( svc.type === 'appointment' && pick.time ) {
		return `${ longDate( pick.date ) }, ${ time( pick.time ) }`;
	}
	if ( svc.type === 'event' && pick.sessionId && sessions ) {
		const s = sessions.find( ( x ) => x.id === pick.sessionId );
		return s ? `${ longDate( s.date ) }, ${ time( s.start ) }–${ time( s.end ) }` : '';
	}
	if ( svc.type === 'rental' && pick.from && pick.to ) {
		return `${ formatDate( pick.from, { day: 'numeric', month: 'short' } ) } – ${ formatDate( pick.to, { day: 'numeric', month: 'short', year: 'numeric' } ) }`;
	}
	return '';
}

function Summary( { svc, staff, staffId, pick, qty, sessions, quote } ) {
	if ( ! svc ) {
		return null;
	}
	const person = staff.find( ( p ) => p.id === staffId );
	const when = whenText( svc, pick, sessions );
	const total = priceFor( svc, qty, pick );
	const rows = [];
	if ( svc.type === 'appointment' && svc.staff.length ) {
		rows.push( [ __( 'With', 'slotwise' ), person ? person.name : __( 'Anyone available', 'slotwise' ) ] );
	}
	rows.push( [ __( 'When', 'slotwise' ), when || '—' ] );
	if ( svc.type === 'rental' && pick.from && pick.to ) {
		rows.push( [ __( 'Length', 'slotwise' ), nightsLabel( nights( pick.from, pick.to ) + ( svc.rental.unit === 'day' ? 1 : 0 ), svc.rental.unit ) ] );
	}
	if ( qty > 1 ) {
		rows.push( [ svc.type === 'rental' ? __( 'Units', 'slotwise' ) : __( 'Guests', 'slotwise' ), qty ] );
	}
	return (
		<aside className="sw-summary" aria-label={ __( 'Your booking', 'slotwise' ) }>
			<div className="sw-summary__head" style={ { '--sw-svc': svc.color } }>
				<span className="sw-summary__type">{ TYPE_LABEL[ svc.type ]() }</span>
				<strong>{ svc.name }</strong>
				{ svc.type !== 'rental' && <span>{ duration( svc.duration ) }</span> }
			</div>
			<dl className="sw-summary__rows">
				{ rows.map( ( [ k, v ] ) => (
					<div key={ k }>
						<dt>{ k }</dt>
						<dd>{ v }</dd>
					</div>
				) ) }
			</dl>
			{ quote && quote.lines.length > 0 && (
				<dl className="sw-summary__lines">
					{ quote.lines.map( ( l, i ) => (
						<div key={ i } className={ `is-${ l.kind } ${ l.amount < 0 ? "is-minus" : "" }` }>
							<dt>{ l.label }</dt>
							<dd>{ l.amount < 0 ? '−' + money( -l.amount ) : ( l.kind === 'base' ? '' : '+' ) + money( l.amount ) }</dd>
						</div>
					) ) }
				</dl>
			) }
			{ ( quote ? quote.total > 0 : svc.price > 0 ) && (
				<div className="sw-summary__total">
					<span>{ __( 'Total', 'slotwise' ) }</span>
					<strong>{ money( quote ? quote.total : total ) }</strong>
				</div>
			) }
			{ quote && quote.online && quote.deposit > 0 && (
				<div className="sw-summary__due">
					<div>
						<span>{ __( 'Deposit now', 'slotwise' ) }</span>
						<strong>{ money( quote.payNow ) }</strong>
					</div>
					<div>
						<span>{ __( 'On the day', 'slotwise' ) }</span>
						<span>{ money( quote.total - quote.payNow ) }</span>
					</div>
				</div>
			) }
		</aside>
	);
}

function App( { config } ) {
	const params = new URLSearchParams( window.location.search );
	const viewing = params.get( 'booking' ) && params.get( 'key' );
	const account = config.mode === 'account' || params.get( 'account' ) || ( params.get( 'customer' ) && params.get( 'key' ) );
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ step, setStep ] = useState( 'service' );
	const [ svc, setSvc ] = useState( null );
	const [ staffId, setStaffId ] = useState( config.staff || 0 );
	const [ pick, setPick ] = useState( {} );
	const [ qty, setQty ] = useState( 1 );
	const [ category, setCategory ] = useState( config.category || 0 );
	const [ done, setDone ] = useState( null );
	const [ sessions, setSessions ] = useState( [] );
	const [ quote, setQuote ] = useState( null );
	const top = useRef();

	const load = () => {
		setError( '' );
		get( '/catalog' )
			.then( ( res ) => {
				setup( { ...res.settings, locale: config.locale } );
				setData( res );
				// A link from a waiting-list email: ?service=3&date=…|session=…|from=…&to=…
				const linked = Number( params.get( 'service' ) ) || 0;
				const preset = res.services.find( ( s ) => s.id === ( linked || config.service ) ) || ( res.services.length === 1 ? res.services[ 0 ] : null );
				if ( preset ) {
					choose( preset, res );
					if ( linked === preset.id ) {
						const q = Math.max( 1, Number( params.get( 'quantity' ) ) || 1 );
						if ( params.get( 'date' ) || params.get( 'session' ) || params.get( 'from' ) ) {
							setPick( { date: params.get( 'date' ) || undefined, sessionId: Number( params.get( 'session' ) ) || 0, from: params.get( 'from' ) || undefined, to: params.get( 'to' ) || undefined } );
							setStaffId( Number( params.get( 'staff' ) ) || 0 );
							setQty( q );
							setStep( 'when' );
						}
					}
				}
			} )
			.catch( ( e ) => setError( errorMessage( e ) ) );
	};
	useEffect( () => {
		if ( ! viewing && ! account ) {
			load();
		}
	}, [] );

	useEffect( () => {
		if ( top.current && top.current.getBoundingClientRect().top < 0 ) {
			top.current.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		}
	}, [ step ] );

	function choose( s, d = data ) {
		setSvc( s );
		setPick( {} );
		setQty( 1 );
		const people = d.staff.filter( ( p ) => s.staff.includes( p.id ) );
		const presetStaff = config.staff && s.staff.includes( config.staff ) ? config.staff : 0;
		setStaffId( presetStaff );
		setStep( s.type === 'appointment' && d.settings.chooseStaff && people.length > 1 && ! presetStaff ? 'staff' : 'when' );
	}

	// Event sessions for the summary (the "when" step keeps its own copy).
	useEffect( () => {
		if ( svc && svc.type === 'event' && pick.date ) {
			get( '/availability', { service: svc.id, month: pick.date.slice( 0, 7 ) } ).then( ( r ) => setSessions( r.days.flatMap( ( d ) => d.sessions ) ) );
		}
	}, [ svc && svc.id, pick.date ] );

	const steps = useMemo( () => {
		if ( ! svc || ! data ) {
			return [ 'service', 'when', 'details' ];
		}
		const list = [];
		if ( ! ( config.service && data.services.some( ( s ) => s.id === config.service ) ) && data.services.length > 1 ) {
			list.push( 'service' );
		}
		if ( svc.type === 'appointment' && data.settings.chooseStaff && data.staff.filter( ( p ) => svc.staff.includes( p.id ) ).length > 1 && ! config.staff ) {
			list.push( 'staff' );
		}
		return [ ...list, 'when', 'details' ];
	}, [ svc, data ] );

	if ( account && ! viewing ) {
		return <Account config={ config } />;
	}
	if ( viewing ) {
		return <Result reference={ params.get( 'booking' ) } token={ params.get( 'key' ) } config={ config } />;
	}
	if ( done ) {
		return <Result initial={ done.booking } reference={ done.booking.ref } token={ done.token } url={ done.url } config={ config } fresh />;
	}
	if ( error ) {
		return <ErrorBox message={ error } onRetry={ load } />;
	}
	if ( ! data ) {
		return <Spinner />;
	}
	if ( ! data.services.length ) {
		return <p className="sw-empty">{ __( 'Online booking is not open yet.', 'slotwise' ) }</p>;
	}

	const labels = {
		service: __( 'Service', 'slotwise' ),
		staff: __( 'Staff', 'slotwise' ),
		when: svc && svc.type === 'rental' ? __( 'Dates', 'slotwise' ) : __( 'Date & time', 'slotwise' ),
		details: __( 'Your details', 'slotwise' ),
	};
	const index = steps.indexOf( step );
	const back = index > 0 ? () => setStep( steps[ index - 1 ] ) : null;
	const cats = data.categories.filter( ( c ) => data.services.some( ( s ) => s.categoryId === c.id ) );
	const shown = data.services.filter( ( s ) => ! category || s.categoryId === category );

	return (
		<div className="sw-booking" ref={ top }>
			<ol className="sw-steps" aria-label={ __( 'Booking steps', 'slotwise' ) }>
				{ steps.map( ( s, i ) => (
					<li key={ s } className={ i < index ? 'is-done' : i === index ? 'is-current' : '' } aria-current={ i === index ? 'step' : undefined }>
						<span className="sw-steps__n">{ i < index ? '✓' : i + 1 }</span>
						<span className="sw-steps__label">{ labels[ s ] }</span>
					</li>
				) ) }
			</ol>
			{ back && (
				<button type="button" className="sw-back" onClick={ back }>
					← { __( 'Back', 'slotwise' ) }
				</button>
			) }

			{ step === 'service' && (
				<div className="sw-panel">
					<div className="sw-panel__top">
						<h2 className="sw-panel__title">{ __( 'What would you like to book?', 'slotwise' ) }</h2>
						{ data.accountUrl && (
							<a className="sw-link sw-my-link" href={ data.accountUrl }>
								{ __( 'My bookings', 'slotwise' ) }
							</a>
						) }
					</div>
					{ cats.length > 1 && (
						<div className="sw-tabs" role="tablist">
							<button type="button" role="tab" aria-selected={ ! category } onClick={ () => setCategory( 0 ) }>
								{ __( 'All', 'slotwise' ) }
							</button>
							{ cats.map( ( c ) => (
								<button key={ c.id } type="button" role="tab" aria-selected={ category === c.id } onClick={ () => setCategory( c.id ) }>
									{ c.name }
								</button>
							) ) }
						</div>
					) }
					<div className="sw-services">
						{ shown.map( ( s ) => (
							<ServiceCard key={ s.id } svc={ s } onPick={ ( x ) => choose( x ) } />
						) ) }
					</div>
				</div>
			) }

			{ step !== 'service' && svc && (
				<div className="sw-layout">
					<div className="sw-panel">
						{ step === 'staff' && (
							<>
								<h2 className="sw-panel__title">{ __( 'Who would you like?', 'slotwise' ) }</h2>
								<StaffPick
									svc={ svc }
									staff={ data.staff }
									onPick={ ( id ) => {
										setStaffId( id );
										setPick( {} );
										setStep( 'when' );
									} }
								/>
							</>
						) }
						{ step === 'when' && (
							<>
								<h2 className="sw-panel__title">{ svc.type === 'rental' ? __( 'Choose your dates', 'slotwise' ) : __( 'Choose a time', 'slotwise' ) }</h2>
								{ svc.type === 'appointment' && <WhenAppointment svc={ svc } staffId={ staffId } today={ data.today } pick={ pick } setPick={ setPick } qty={ qty } setQty={ setQty } waitlist={ data.settings.waitlist } onNext={ () => setStep( 'details' ) } /> }
								{ svc.type === 'event' && <WhenEvent svc={ svc } today={ data.today } pick={ pick } setPick={ setPick } qty={ qty } setQty={ setQty } waitlist={ data.settings.waitlist } onNext={ () => setStep( 'details' ) } /> }
								{ svc.type === 'rental' && <WhenRental svc={ svc } today={ data.today } pick={ pick } setPick={ setPick } qty={ qty } setQty={ setQty } waitlist={ data.settings.waitlist } onNext={ () => setStep( 'details' ) } /> }
							</>
						) }
						{ step === 'details' && (
							<Details
								svc={ svc }
								request={ { serviceId: svc.id, staffId, quantity: qty, date: pick.date, time: pick.time, sessionId: pick.sessionId, from: pick.from, to: pick.to } }
								fields={ data.fields.filter( ( f ) => ! f.services.length || f.services.includes( svc.id ) ) }
								phoneRequired={ data.settings.phoneRequired }
								onQuote={ setQuote }
								onSubmit={ ( contact ) =>
									post( '/bookings', {
										serviceId: svc.id,
										staffId,
										quantity: qty,
										date: pick.date,
										time: pick.time,
										sessionId: pick.sessionId,
										from: pick.from,
										to: pick.to,
										...contact,
									} ).then( ( res ) => {
										if ( res.payUrl ) {
											window.location.assign( res.payUrl );
											return { redirect: true };
										}
										setDone( res );
									} )
								}
								onTaken={ () => {
									setQuote( null );
									setPick( svc.type === 'appointment' ? { date: pick.date } : {} );
									setStep( 'when' );
								} }
							/>
						) }
					</div>
					<Summary svc={ svc } staff={ data.staff } staffId={ staffId } pick={ pick } qty={ qty } sessions={ sessions } quote={ step === 'details' ? quote : null } />
				</div>
			) }
		</div>
	);
}

document.querySelectorAll( '.sw-booking-root' ).forEach( ( el ) => {
	const config = JSON.parse( el.dataset.config || '{}' );
	setup( config );
	createRoot( el ).render( <App config={ config } /> );
} );
