/**
 * The "when" step for each booking type.
 */
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { get, errorMessage } from '../shared/api';
import { time, longDate, formatDate, addDays, nights, nightsLabel, money } from '../shared/format';
import { Button, Spinner, ErrorBox } from '../shared/ui';
import MonthGrid from './MonthGrid';
import useMonths from './useMonths';
import JoinWaitlist from './Waitlist';

export function Quantity( { label, value, min = 1, max, onChange, hint } ) {
	return (
		<div className="sw-qty">
			<span className="sw-qty__label">{ label }</span>
			<div className="sw-stepper">
				<button type="button" onClick={ () => onChange( value - 1 ) } disabled={ value <= min } aria-label={ __( 'Fewer', 'slotwise' ) }>
					−
				</button>
				<output aria-live="polite">{ value }</output>
				<button type="button" onClick={ () => onChange( value + 1 ) } disabled={ value >= max } aria-label={ __( 'More', 'slotwise' ) }>
					+
				</button>
			</div>
			{ hint && <span className="sw-muted">{ hint }</span> }
		</div>
	);
}

const statusLabel = ( d ) =>
	( {
		open: __( 'available', 'slotwise' ),
		full: __( 'fully booked', 'slotwise' ),
		closed: __( 'closed', 'slotwise' ),
		unavailable: __( 'not available', 'slotwise' ),
	} )[ d.status ];

function Legend() {
	return (
		<div className="sw-legend" aria-hidden="true">
			<span>
				<i className="sw-legend__open" /> { __( 'Available', 'slotwise' ) }
			</span>
			<span>
				<i className="sw-legend__full" /> { __( 'Booked or closed', 'slotwise' ) }
			</span>
		</div>
	);
}

/** Splits start times into parts of the day. */
function groupTimes( slots ) {
	const parts = [
		[ __( 'Morning', 'slotwise' ), ( t ) => t < '12:00' ],
		[ __( 'Afternoon', 'slotwise' ), ( t ) => t >= '12:00' && t < '17:00' ],
		[ __( 'Evening', 'slotwise' ), ( t ) => t >= '17:00' ],
	];
	return parts.map( ( [ label, test ] ) => [ label, slots.filter( ( s ) => test( s.time ) ) ] ).filter( ( [ , list ] ) => list.length );
}

// ---------------------------------------------------------------------------
// Appointments
// ---------------------------------------------------------------------------

export function WhenAppointment( { svc, staffId, today, pick, setPick, qty, setQty, onNext, extra = {}, fixedQty, waitlist, nextLabel } ) {
	const [ month, setMonth ] = useState( ( pick.date || today ).slice( 0, 7 ) );
	const months = useMonths( { service: svc.id, staff: staffId, quantity: qty, ...extra }, month );
	const [ slots, setSlots ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ waiting, setWaiting ] = useState( false );

	useEffect( () => {
		if ( ! pick.date ) {
			return;
		}
		setSlots( null );
		setError( '' );
		setWaiting( false );
		get( '/slots', { service: svc.id, date: pick.date, staff: staffId, quantity: qty, ...extra } )
			.then( ( res ) => setSlots( res.slots ) )
			.catch( ( e ) => setError( errorMessage( e ) ) );
	}, [ pick.date, staffId, qty ] );

	const group = svc.capacity > 1;
	return (
		<div className="sw-when">
			{ group && ! fixedQty && (
				<Quantity
					label={ __( 'Guests', 'slotwise' ) }
					value={ qty }
					max={ svc.maxPerBooking }
					onChange={ ( n ) => {
						setQty( n );
						setPick( { date: pick.date } );
					} }
				/>
			) }
			<div className="sw-when__grid">
				<MonthGrid
					month={ month }
					setMonth={ setMonth }
					first={ today.slice( 0, 7 ) }
					days={ months.days }
					error={ months.error }
					onRetry={ months.retry }
					today={ today }
					legend={ <Legend /> }
					cell={ ( d ) => ( {
						disabled: d.status !== 'open' && ! ( waitlist && d.status === 'full' ),
						selected: pick.date === d.date,
						className: d.status === 'full' && waitlist ? 'is-waitable' : '',
						label: `${ longDate( d.date ) }, ${ statusLabel( d ) }`,
					} ) }
					onPick={ ( d ) => setPick( { date: d.date } ) }
				/>
				<div className="sw-times" aria-live="polite">
					{ ! pick.date && <p className="sw-times__hint">{ __( 'Pick a day to see free times.', 'slotwise' ) }</p> }
					{ pick.date && (
						<>
							<h3 className="sw-times__day">{ longDate( pick.date ) }</h3>
							{ error && <ErrorBox message={ error } /> }
							{ ! slots && ! error && <Spinner /> }
							{ slots && ! slots.length && ! waiting && (
								<div className="sw-full-day">
									<p className="sw-muted">{ __( 'No free times left on this day.', 'slotwise' ) }</p>
									{ waitlist && (
										<Button variant="secondary" onClick={ () => setWaiting( true ) }>
											{ __( 'Join the waiting list', 'slotwise' ) }
										</Button>
									) }
								</div>
							) }
							{ waiting && <JoinWaitlist request={ { serviceId: svc.id, date: pick.date, staffId, quantity: qty } } what={ longDate( pick.date ) } onClose={ () => setWaiting( false ) } /> }
							{ slots &&
								groupTimes( slots ).map( ( [ label, list ] ) => (
									<div key={ label } className="sw-times__group">
										<span className="sw-times__label">{ label }</span>
										<div className="sw-times__list">
											{ list.map( ( s ) => (
												<button
													key={ s.time }
													type="button"
													className="sw-time"
													aria-pressed={ pick.time === s.time }
													onClick={ () => setPick( { date: pick.date, time: s.time } ) }
												>
													{ time( s.time ) }
													{ group && <small>{ sprintf( _n( '%d left', '%d left', s.left, 'slotwise' ), s.left ) }</small> }
												</button>
											) ) }
										</div>
									</div>
								) ) }
						</>
					) }
				</div>
			</div>
			<div className="sw-actions">
				<Button onClick={ onNext } disabled={ ! pick.time }>
					{ nextLabel || __( 'Continue', 'slotwise' ) }
				</Button>
			</div>
		</div>
	);
}

// ---------------------------------------------------------------------------
// Events
// ---------------------------------------------------------------------------

export function WhenEvent( { svc, today, pick, setPick, qty, setQty, onNext, extra = {}, fixedQty, waitlist, nextLabel } ) {
	const [ month, setMonth ] = useState( ( pick.date || today ).slice( 0, 7 ) );
	const months = useMonths( { service: svc.id, quantity: 1, ...extra }, month );
	const [ waitFor, setWaitFor ] = useState( null );
	const day = pick.date && months.all[ pick.date ];
	const session = day && day.sessions.find( ( s ) => s.id === pick.sessionId );
	const maxQty = Math.min( svc.maxPerBooking, session ? session.left : svc.maxPerBooking );

	return (
		<div className="sw-when">
			<div className="sw-when__grid">
				<MonthGrid
					month={ month }
					setMonth={ setMonth }
					first={ today.slice( 0, 7 ) }
					days={ months.days }
					error={ months.error }
					onRetry={ months.retry }
					today={ today }
					legend={ <Legend /> }
					cell={ ( d ) => ( {
						disabled: d.status !== 'open' && ! ( waitlist && d.status === 'full' ),
						selected: pick.date === d.date,
						className: d.status === 'full' && waitlist ? 'is-waitable' : '',
						label: `${ longDate( d.date ) }, ${ d.sessions.length ? sprintf( _n( '%d date', '%d dates', d.sessions.length, 'slotwise' ), d.sessions.length ) : statusLabel( d ) }`,
					} ) }
					onPick={ ( d ) => {
						setWaitFor( null );
						const open = d.sessions.filter( ( s ) => s.left > 0 );
						setPick( { date: d.date, sessionId: open.length === 1 ? open[ 0 ].id : 0 } );
					} }
				/>
				<div className="sw-times" aria-live="polite">
					{ ! day && <p className="sw-times__hint">{ __( 'Pick a highlighted day to see the times.', 'slotwise' ) }</p> }
					{ day && (
						<>
							<h3 className="sw-times__day">{ longDate( day.date ) }</h3>
							<div className="sw-sessions">
								{ day.sessions.map( ( s ) => (
									<button
										key={ s.id }
										type="button"
										className="sw-session"
										aria-pressed={ pick.sessionId === s.id }
										disabled={ s.left < 1 }
										onClick={ () => {
											setPick( { date: day.date, sessionId: s.id } );
											setQty( Math.min( qty, s.left ) );
										} }
									>
										<strong>
											{ time( s.start ) } – { time( s.end ) }
										</strong>
										<span>
											{ s.left < 1
												? __( 'Sold out', 'slotwise' )
												: sprintf( _n( '%d seat left', '%d seats left', s.left, 'slotwise' ), s.left ) }
										</span>
										{ s.note && <em>{ s.note }</em> }
									</button>
								) ) }
							</div>
							{ session && maxQty > 1 && ! fixedQty && (
								<Quantity label={ __( 'Seats', 'slotwise' ) } value={ qty } max={ maxQty } onChange={ setQty } />
							) }
							{ waitlist &&
								! waitFor &&
								day.sessions
									.filter( ( s ) => s.left < 1 )
									.map( ( s ) => (
										<button key={ s.id } type="button" className="sw-link sw-wait-link" onClick={ () => setWaitFor( s ) }>
											{ sprintf( __( 'Sold out at %s? Join the waiting list', 'slotwise' ), time( s.start ) ) }
										</button>
									) ) }
							{ waitFor && (
								<JoinWaitlist
									request={ { serviceId: svc.id, sessionId: waitFor.id, quantity: qty } }
									what={ `${ longDate( waitFor.date ) }, ${ time( waitFor.start ) }` }
									onClose={ () => setWaitFor( null ) }
								/>
							) }
						</>
					) }
				</div>
			</div>
			<div className="sw-actions">
				<Button onClick={ onNext } disabled={ ! session || qty > session.left }>
					{ nextLabel || __( 'Continue', 'slotwise' ) }
				</Button>
			</div>
		</div>
	);
}

// ---------------------------------------------------------------------------
// Rentals
// ---------------------------------------------------------------------------

export function WhenRental( { svc, today, pick, setPick, qty, setQty, onNext, extra = {}, fixedQty, waitlist, nextLabel } ) {
	const r = svc.rental;
	const dayMode = r.unit === 'day';
	const [ month, setMonth ] = useState( ( pick.from || today ).slice( 0, 7 ) );
	const months = useMonths( { service: svc.id, quantity: qty, ...extra }, month );
	const [ hint, setHint ] = useState( '' );
	const [ waiting, setWaiting ] = useState( false );
	const all = months.all;

	// Days a stay starting on "from" can reach, stopping at the first unavailable one.
	const reachable = ( from ) => {
		const out = new Set();
		for ( let i = 1; i <= r.maxNights; i++ ) {
			const occupied = addDays( from, i - 1 );
			const d = all[ occupied ];
			if ( ! d || d.status !== 'open' ) {
				break;
			}
			const end = dayMode ? occupied : addDays( from, i );
			if ( i >= r.minNights ) {
				out.add( end );
			}
		}
		return out;
	};

	const choosingEnd = pick.from && ! pick.to;
	const ends = choosingEnd ? reachable( pick.from ) : new Set();
	const lastEnd = [ ...ends ].sort().pop() || pick.from;
	const count = pick.from && pick.to ? nights( pick.from, pick.to ) + ( dayMode ? 1 : 0 ) : 0;

	const onPick = ( d ) => {
		setHint( '' );
		if ( choosingEnd && ends.has( d.date ) ) {
			setPick( { from: pick.from, to: d.date } );
			return;
		}
		if ( d.checkIn ) {
			setPick( { from: d.date, to: '' } );
			return;
		}
		setHint( __( 'Arrival is not possible on that day.', 'slotwise' ) );
	};

	const inRange = ( date ) => pick.from && pick.to && date >= pick.from && date <= pick.to;

	return (
		<div className="sw-when">
			{ svc.capacity > 1 && ! fixedQty && (
				<Quantity
					label={ __( 'How many', 'slotwise' ) }
					value={ qty }
					max={ svc.capacity }
					onChange={ ( n ) => {
						setQty( n );
						setPick( {} );
					} }
				/>
			) }
			<div className="sw-when__grid sw-when__grid--rental">
				<MonthGrid
					month={ month }
					setMonth={ setMonth }
					first={ today.slice( 0, 7 ) }
					days={ months.days }
					error={ months.error }
					onRetry={ months.retry }
					today={ today }
					legend={ <Legend /> }
					cell={ ( d ) => {
						const isEnd = choosingEnd && ends.has( d.date );
						// While picking the end, days inside the reachable span that are not a valid end are off.
						const insideSpan = choosingEnd && d.date > pick.from && d.date <= lastEnd;
						const enabled = isEnd || ( d.checkIn && ! insideSpan );
						return {
							disabled: ! enabled,
							selected: d.date === pick.from || d.date === pick.to,
							className: `${ inRange( d.date ) ? 'is-in-range' : '' } ${ isEnd ? 'is-end-option' : '' } ${ d.date === pick.from ? 'is-start' : '' } ${ d.date === pick.to ? 'is-end' : '' }`,
							label: `${ longDate( d.date ) }, ${ statusLabel( d ) }`,
						};
					} }
					onPick={ onPick }
				/>
				<div className="sw-times sw-stay">
					<div className="sw-stay__row">
						<span>{ dayMode ? __( 'From', 'slotwise' ) : __( 'Check-in', 'slotwise' ) }</span>
						<strong>{ pick.from ? formatDate( pick.from ) : '—' }</strong>
						{ ! dayMode && <small className="sw-muted">{ sprintf( __( 'from %s', 'slotwise' ), time( r.checkIn ) ) }</small> }
					</div>
					<div className="sw-stay__row">
						<span>{ dayMode ? __( 'To', 'slotwise' ) : __( 'Check-out', 'slotwise' ) }</span>
						<strong>{ pick.to ? formatDate( pick.to ) : '—' }</strong>
						{ ! dayMode && <small className="sw-muted">{ sprintf( __( 'until %s', 'slotwise' ), time( r.checkOut ) ) }</small> }
					</div>
					<p className="sw-stay__hint" aria-live="polite">
						{ hint ||
							( ! pick.from
								? dayMode
									? __( 'Pick your first day.', 'slotwise' )
									: __( 'Pick your arrival date.', 'slotwise' )
								: choosingEnd
								? ends.size
									? dayMode
										? __( 'Now pick your last day (the same day for one day).', 'slotwise' )
										: __( 'Now pick your departure date.', 'slotwise' )
									: __( 'No stay is possible from this date. Try another one.', 'slotwise' )
								: nightsLabel( count, r.unit ) ) }
					</p>
					{ r.minNights > 1 && (
						<p className="sw-muted">
							{ dayMode
								? sprintf( __( 'Minimum %d days.', 'slotwise' ), r.minNights )
								: sprintf( __( 'Minimum stay %d nights.', 'slotwise' ), r.minNights ) }
						</p>
					) }
					{ count > 0 && svc.priceUnit === 'night' && (
						<p className="sw-stay__price">
							{ money( svc.price ) } × { nightsLabel( count, r.unit ) }
							{ qty > 1 && ` × ${ qty }` }
						</p>
					) }
					{ waitlist && ! waiting && (
						<button type="button" className="sw-link sw-wait-link" onClick={ () => setWaiting( true ) }>
							{ __( 'Your dates are booked? Join the waiting list', 'slotwise' ) }
						</button>
					) }
				</div>
			</div>
			{ waiting && <JoinWaitlist dates request={ { serviceId: svc.id, from: pick.from, to: pick.to, quantity: qty } } what={ svc.name } onClose={ () => setWaiting( false ) } /> }
			<div className="sw-actions">
				<Button onClick={ onNext } disabled={ ! ( pick.from && pick.to ) }>
					{ nextLabel || __( 'Continue', 'slotwise' ) }
				</Button>
			</div>
		</div>
	);
}
