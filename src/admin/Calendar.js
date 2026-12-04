import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useResource, go } from '../shared/hooks';
import { time, formatDate, longDate, addDays, parse, ymd, monthLabel, addMonths, weekdays, leadingBlanks, daysInMonth, config } from '../shared/format';
import { Button, Spinner, ErrorBox, Dialog } from '../shared/ui';
import { Avatar, StatusBadge } from './common';

const HOUR = 60; // px per hour
const toMin = ( hm ) => Number( hm.slice( 0, 2 ) ) * 60 + Number( hm.slice( 3, 5 ) );

/** Week start for a date, honouring the site's first day of the week. */
function weekStart( date ) {
	const d = parse( date );
	const dow = d.getUTCDay();
	const back = Number( config().weekStart ) === 0 ? dow : ( dow + 6 ) % 7;
	return addDays( date, -back );
}

function range( view, date ) {
	if ( view === 'day' ) {
		return [ date, date ];
	}
	if ( view === 'week' ) {
		const s = weekStart( date );
		return [ s, addDays( s, 6 ) ];
	}
	const m = date.slice( 0, 7 );
	return [ m + '-01', `${ m }-${ String( daysInMonth( m ) ).padStart( 2, '0' ) }` ];
}

/** Places overlapping items side by side. */
function lanes( items ) {
	const sorted = [ ...items ].sort( ( a, b ) => a.s - b.s || b.e - a.e );
	const ends = [];
	sorted.forEach( ( it ) => {
		let lane = ends.findIndex( ( e ) => e <= it.s );
		if ( lane < 0 ) {
			lane = ends.length;
			ends.push( 0 );
		}
		ends[ lane ] = it.e;
		it.lane = lane;
	} );
	sorted.forEach( ( it ) => {
		it.of = ends.length;
	} );
	return sorted;
}

function Block( { it, top0, onOpen } ) {
	const height = Math.max( 22, ( ( it.e - it.s ) * HOUR ) / 60 - 2 );
	return (
		<button
			type="button"
			className={ `sw-block sw-block--${ it.status || 'session' } ${ height < 58 ? 'is-short' : '' }` }
			style={ {
				top: ( ( it.s - top0 ) * HOUR ) / 60,
				height,
				left: `calc(${ ( 100 / it.of ) * it.lane }% + 2px)`,
				width: `calc(${ 100 / it.of }% - 4px)`,
				'--sw-c': it.color,
			} }
			onClick={ ( e ) => {
				e.stopPropagation();
				onOpen( it );
			} }
			title={ it.title }
		>
			<span className="sw-block__time">
				{ time( it.start ) }–{ time( it.end ) }
			</span>
			<span className="sw-block__title">{ it.title }</span>
			{ it.sub && <span className="sw-block__sub">{ it.sub }</span> }
		</button>
	);
}

/**
 * Calendar: day (one column per staff member), week and month.
 */
export default function Calendar( { view: v, date: d, ctx, query, setQuery } ) {
	const view = [ 'day', 'week', 'month' ].includes( v ) ? v : 'week';
	const date = d && /^\d{4}-\d{2}-\d{2}$/.test( d ) ? d : ctx.today;
	const [ from, to ] = range( view, date );
	const staffFilter = Number( query.staff || 0 );
	const serviceFilter = Number( query.service || 0 );
	const { data, error, loading, reload } = useResource( '/admin/calendar', { from, to, staff: staffFilter, service: serviceFilter } );
	const [ session, setSession ] = useState( null );
	ctx.onBookingsChanged.current = () => reload( true );

	const nav = ( n ) => {
		const next = view === 'day' ? addDays( date, n ) : view === 'week' ? addDays( date, 7 * n ) : addMonths( date.slice( 0, 7 ), n ) + '-01';
		go( `calendar/${ view }/${ next }${ location.hash.includes( '?' ) ? location.hash.slice( location.hash.indexOf( '?' ) ) : '' }` );
	};
	const setView = ( nv ) => go( `calendar/${ nv }/${ date }` );
	const title = view === 'day' ? longDate( date ) : view === 'week' ? `${ formatDate( from, { day: 'numeric', month: 'short' } ) } – ${ formatDate( to, { day: 'numeric', month: 'short', year: 'numeric' } ) }` : monthLabel( date.slice( 0, 7 ) );

	const openItem = ( it ) => ( it.kind === 'session' ? setSession( it.ref ) : ctx.openBooking( it.ref.id ) );

	let body = null;
	if ( data ) {
		const sessionsById = {};
		data.sessions.forEach( ( s ) => {
			sessionsById[ s.id ] = s;
		} );
		const timed = data.bookings.filter( ( b ) => b.type === 'appointment' );
		const allDay = data.bookings.filter( ( b ) => b.type === 'rental' );
		const itemFromBooking = ( b ) => ( {
			kind: 'booking',
			ref: b,
			s: toMin( b.start ),
			e: b.endDate > b.date ? 24 * 60 : toMin( b.end ),
			start: b.start,
			end: b.end,
			color: b.service.color,
			status: b.status,
			title: b.customer ? b.customer.name : b.service.name,
			sub: b.service.name + ( b.quantity > 1 ? ` × ${ b.quantity }` : '' ),
		} );
		const itemFromSession = ( s ) => ( {
			kind: 'session',
			ref: s,
			s: toMin( s.start ),
			e: s.endDate > s.date ? 24 * 60 : toMin( s.end ),
			start: s.start,
			end: s.end,
			color: s.color,
			status: s.status === 'active' ? 'session' : 'cancelled',
			title: s.serviceName,
			sub: sprintf( __( '%1$d of %2$d seats', 'slotwise' ), s.booked, s.capacity ),
		} );

		// Visible hours: working hours and anything booked, at least 08–18.
		let min = 8 * 60;
		let max = 18 * 60;
		Object.values( data.hours ).forEach( ( days ) =>
			Object.values( days ).forEach( ( list ) =>
				list.forEach( ( [ a, b ] ) => {
					min = Math.min( min, toMin( a ) );
					max = Math.max( max, b === '24:00' ? 1440 : toMin( b ) );
				} )
			)
		);
		[ ...timed.map( itemFromBooking ), ...data.sessions.map( itemFromSession ) ].forEach( ( it ) => {
			min = Math.min( min, it.s );
			max = Math.max( max, it.e );
		} );
		min = Math.floor( min / 60 ) * 60;
		max = Math.min( 1440, Math.ceil( max / 60 ) * 60 );
		const hours = [];
		for ( let h = min; h < max; h += 60 ) {
			hours.push( h );
		}
		const gridHeight = ( ( max - min ) * HOUR ) / 60;
		const clickTime = ( e ) => {
			const rect = e.currentTarget.getBoundingClientRect();
			const m = min + Math.floor( ( ( e.clientY - rect.top ) / HOUR ) * 4 ) * 15;
			return `${ String( Math.floor( m / 60 ) ).padStart( 2, '0' ) }:${ String( m % 60 ).padStart( 2, '0' ) }`;
		};
		const nowLine = ( day ) =>
			day === data.today && toMin( data.now ) >= min && toMin( data.now ) <= max ? <div className="sw-now" style={ { top: ( ( toMin( data.now ) - min ) * HOUR ) / 60 } } /> : null;

		if ( view === 'month' ) {
			const m = date.slice( 0, 7 );
			const byDay = {};
			const add = ( day, entry ) => {
				( byDay[ day ] = byDay[ day ] || [] ).push( entry );
			};
			timed.forEach( ( b ) => add( b.date, { key: 'b' + b.id, time: b.start, label: b.customer ? b.customer.name : b.service.name, color: b.service.color, status: b.status, open: () => ctx.openBooking( b.id ) } ) );
			data.sessions.forEach( ( s ) => add( s.date, { key: 's' + s.id, time: s.start, label: `${ s.serviceName } ${ s.booked }/${ s.capacity }`, color: s.color, status: s.status === 'active' ? 'session' : 'cancelled', open: () => setSession( s ) } ) );
			allDay.forEach( ( b ) => {
				for ( let x = b.date; x < ( b.start === '00:00' ? b.endDate : b.endDate ); x = addDays( x, 1 ) ) {
					add( x, { key: 'r' + b.id + x, time: '', label: `${ b.service.name} · ${ b.customer ? b.customer.name : '' }`, color: b.service.color, status: b.status, open: () => ctx.openBooking( b.id ) } );
				}
			} );
			const n = daysInMonth( m );
			body = (
				<div className="sw-mgrid" role="grid">
					{ weekdays().map( ( w ) => (
						<div key={ w } className="sw-mgrid__wd" role="columnheader">
							{ w }
						</div>
					) ) }
					{ Array.from( { length: leadingBlanks( m ) } ).map( ( _, i ) => (
						<div key={ 'b' + i } className="sw-mgrid__blank" />
					) ) }
					{ Array.from( { length: n } ).map( ( _, i ) => {
						const day = `${ m }-${ String( i + 1 ).padStart( 2, '0' ) }`;
						const list = ( byDay[ day ] || [] ).sort( ( a, b ) => a.time.localeCompare( b.time ) );
						const closed = data.timeOff.some( ( o ) => ! o.staffId && ! o.serviceId && ! o.start && o.from <= day && o.to >= day );
						return (
							<div key={ day } className={ `sw-mgrid__day ${ day === data.today ? 'is-today' : '' } ${ day < data.today ? 'is-past' : '' } ${ closed ? 'is-closed' : '' }` } role="gridcell">
								<button type="button" className="sw-mgrid__n" onClick={ () => go( 'calendar/day/' + day ) } aria-label={ longDate( day ) }>
									{ i + 1 }
								</button>
								{ list.slice( 0, 4 ).map( ( x ) => (
									<button key={ x.key } type="button" className={ `sw-chip sw-chip--${ x.status }` } style={ { '--sw-c': x.color } } onClick={ x.open }>
										{ x.time && <strong>{ time( x.time ) }</strong> } { x.label }
									</button>
								) ) }
								{ list.length > 4 && (
									<button type="button" className="sw-link sw-mgrid__more" onClick={ () => go( 'calendar/day/' + day ) }>
										{ sprintf( __( '+%d more', 'slotwise' ), list.length - 4 ) }
									</button>
								) }
							</div>
						);
					} ) }
					{ Array.from( { length: ( 7 - ( ( leadingBlanks( m ) + n ) % 7 ) ) % 7 } ).map( ( _, i ) => (
						<div key={ 'e' + i } className="sw-mgrid__blank" />
					) ) }
				</div>
			);
		} else {
			// Columns: staff members on a day, or the days of a week.
			const people = data.staff.filter( ( p ) => ! staffFilter || p.id === staffFilter );
			const cols =
				view === 'day'
					? [
							...people.map( ( p ) => ( { key: 'p' + p.id, label: p.name, person: p, day: date, staffId: p.id } ) ),
							...( timed.some( ( b ) => ! b.staff ) || data.sessions.some( ( s ) => ! s.staffId ) ? [ { key: 'none', label: __( 'No staff', 'slotwise' ), day: date, staffId: 0 } ] : [] ),
					  ]
					: Array.from( { length: 7 } ).map( ( _, i ) => {
							const day = addDays( from, i );
							return { key: day, label: formatDate( day, { weekday: 'short', day: 'numeric' } ), day, staffId: null };
					  } );
			const itemsFor = ( c ) =>
				lanes( [
					...timed.filter( ( b ) => b.date === c.day && ( c.staffId === null || ( b.staff ? b.staff.id : 0 ) === c.staffId ) ).map( itemFromBooking ),
					...data.sessions.filter( ( s ) => s.date === c.day && ( c.staffId === null || s.staffId === c.staffId ) ).map( itemFromSession ),
				] );
			const allDayFor = ( c ) => allDay.filter( ( b ) => b.date <= c.day && c.day < ( b.endDate > b.date ? b.endDate : addDays( b.date, 1 ) ) );
			const showAllDay = cols.some( ( c ) => allDayFor( c ).length ) && view === 'week';
			const dayAllDay = view === 'day' ? allDay.filter( ( b ) => b.date <= date && date < b.endDate ) : [];

			body = (
				<div className="sw-tgrid-wrap">
					{ dayAllDay.length > 0 && (
						<div className="sw-allday-strip">
							<span className="sw-muted">{ __( 'Rentals', 'slotwise' ) }</span>
							{ dayAllDay.map( ( b ) => (
								<button key={ b.id } type="button" className={ `sw-chip sw-chip--${ b.status }` } style={ { '--sw-c': b.service.color } } onClick={ () => ctx.openBooking( b.id ) }>
									{ b.service.name } · { b.customer && b.customer.name } { b.quantity > 1 && `× ${ b.quantity }` }
								</button>
							) ) }
						</div>
					) }
					<div className="sw-tgrid" style={ { '--sw-cols': cols.length } }>
						<div className="sw-tgrid__corner" />
						{ cols.map( ( c ) => (
							<div key={ c.key } className={ `sw-tgrid__head ${ c.day === data.today && view === 'week' ? 'is-today' : '' }` }>
								{ c.person && <Avatar person={ c.person } size={ 26 } /> }
								{ view === 'week' ? (
									<button type="button" className="sw-link" onClick={ () => go( 'calendar/day/' + c.day ) }>
										{ c.label }
									</button>
								) : (
									<span>{ c.label }</span>
								) }
							</div>
						) ) }
						{ showAllDay && (
							<>
								<div className="sw-tgrid__allday-label">{ __( 'All day', 'slotwise' ) }</div>
								{ cols.map( ( c ) => (
									<div key={ 'ad' + c.key } className="sw-tgrid__allday">
										{ allDayFor( c ).map( ( b ) => (
											<button key={ b.id } type="button" className={ `sw-chip sw-chip--${ b.status }` } style={ { '--sw-c': b.service.color } } onClick={ () => ctx.openBooking( b.id ) }>
												{ b.service.name }
											</button>
										) ) }
									</div>
								) ) }
							</>
						) }
						<div className="sw-tgrid__hours" style={ { height: gridHeight } }>
							{ hours.map( ( h ) => (
								<span key={ h } style={ { top: ( ( h - min ) * HOUR ) / 60 } }>
									{ time( `${ String( h / 60 ).padStart( 2, '0' ) }:00` ) }
								</span>
							) ) }
						</div>
						{ cols.map( ( c ) => {
							const working = c.staffId ? ( data.hours[ c.staffId ] || {} )[ c.day ] || [] : null;
							const off = data.timeOff.filter( ( o ) => o.from <= c.day && o.to >= c.day && ( ( ! o.staffId && ! o.serviceId ) || ( c.staffId && o.staffId === c.staffId ) ) );
							return (
								<div
									key={ 'col' + c.key }
									className={ `sw-tgrid__col ${ working ? 'has-hours' : '' }` }
									style={ { height: gridHeight } }
									onClick={ ( e ) => ctx.newBooking( { date: c.day, time: clickTime( e ), staffId: c.staffId || 0 } ) }
									role="presentation"
								>
									{ working &&
										working.map( ( [ a, b ] ) => (
											<div key={ a } className="sw-work" style={ { top: ( ( toMin( a ) - min ) * HOUR ) / 60, height: ( ( ( b === '24:00' ? 1440 : toMin( b ) ) - toMin( a ) ) * HOUR ) / 60 } } />
										) ) }
									{ hours.map( ( h ) => (
										<div key={ h } className="sw-tgrid__line" style={ { top: ( ( h - min ) * HOUR ) / 60 } } />
									) ) }
									{ off.filter( ( o ) => ! o.start ).length > 0 && <div className="sw-offday">{ off[ 0 ].note || __( 'Time off', 'slotwise' ) }</div> }
									{ itemsFor( c ).map( ( it ) => (
										<Block key={ it.kind + it.ref.id } it={ it } top0={ min } onOpen={ openItem } />
									) ) }
									{ nowLine( c.day ) }
								</div>
							);
						} ) }
					</div>
				</div>
			);
		}
	}

	return (
		<div className="sw-stack">
			<div className="sw-cal-toolbar">
				<div className="sw-cal-nav">
					<Button variant="secondary" className="sw-button--small" onClick={ () => go( `calendar/${ view }/${ ctx.today }` ) }>
						{ __( 'Today', 'slotwise' ) }
					</Button>
					<button type="button" className="sw-icon-button" onClick={ () => nav( -1 ) } aria-label={ __( 'Previous', 'slotwise' ) }>
						‹
					</button>
					<button type="button" className="sw-icon-button" onClick={ () => nav( 1 ) } aria-label={ __( 'Next', 'slotwise' ) }>
						›
					</button>
					<h2 className="sw-cal-title">{ title }</h2>
				</div>
				<div className="sw-cal-tools">
					{ ctx.staff.length > 1 && (
						<select className="sw-input sw-input--auto" aria-label={ __( 'Staff', 'slotwise' ) } value={ staffFilter } onChange={ ( e ) => setQuery( { ...query, staff: e.target.value } ) }>
							<option value={ 0 }>{ __( 'All staff', 'slotwise' ) }</option>
							{ ctx.staff.map( ( p ) => (
								<option key={ p.id } value={ p.id }>
									{ p.name }
								</option>
							) ) }
						</select>
					) }
					<select className="sw-input sw-input--auto" aria-label={ __( 'Service', 'slotwise' ) } value={ serviceFilter } onChange={ ( e ) => setQuery( { ...query, service: e.target.value } ) }>
						<option value={ 0 }>{ __( 'All services', 'slotwise' ) }</option>
						{ ctx.services.map( ( s ) => (
							<option key={ s.id } value={ s.id }>
								{ s.name }
							</option>
						) ) }
					</select>
					<div className="sw-segment" role="group" aria-label={ __( 'View', 'slotwise' ) }>
						{ [
							[ 'day', __( 'Day', 'slotwise' ) ],
							[ 'week', __( 'Week', 'slotwise' ) ],
							[ 'month', __( 'Month', 'slotwise' ) ],
						].map( ( [ k, l ] ) => (
							<button key={ k } type="button" aria-pressed={ view === k } onClick={ () => setView( k ) }>
								{ l }
							</button>
						) ) }
					</div>
					<Button onClick={ () => ctx.newBooking( { date: view === 'day' ? date : ctx.today } ) }>+ { __( 'New booking', 'slotwise' ) }</Button>
				</div>
			</div>
			{ error && <ErrorBox message={ error } onRetry={ () => reload() } /> }
			{ ! data && ! error && <Spinner /> }
			{ data && <div className={ `sw-card sw-card--cal ${ loading ? 'is-loading' : '' }` }>{ body }</div> }
			{ data && view === 'day' && ! data.staff.length && <p className="sw-muted">{ __( 'Add staff to see a column per person.', 'slotwise' ) }</p> }
			{ session && (
				<Dialog title={ session.serviceName } subtitle={ `${ longDate( session.date ) }, ${ time( session.start ) }–${ time( session.end ) }` } onClose={ () => setSession( null ) }>
					<p>
						<strong>{ sprintf( __( '%1$d of %2$d seats booked', 'slotwise' ), session.booked, session.capacity ) }</strong>
						{ session.status !== 'active' && <span className="sw-badge sw-badge--cancelled"> { __( 'Cancelled', 'slotwise' ) }</span> }
					</p>
					<ul className="sw-list">
						{ data.bookings
							.filter( ( b ) => b.sessionId === session.id )
							.map( ( b ) => (
								<li key={ b.id }>
									<button type="button" className="sw-list__row" onClick={ () => { setSession( null ); ctx.openBooking( b.id ); } }>
										<span>
											<strong>{ b.customer ? b.customer.name : '—' }</strong> <span className="sw-muted">× { b.quantity }</span>
										</span>
										<StatusBadge status={ b.status } />
									</button>
								</li>
							) ) }
					</ul>
					{ ! data.bookings.some( ( b ) => b.sessionId === session.id ) && <p className="sw-muted">{ __( 'No bookings yet.', 'slotwise' ) }</p> }
				</Dialog>
			) }
		</div>
	);
}
