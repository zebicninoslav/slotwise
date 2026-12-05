/**
 * Booking dialogs for staff: the details drawer (approve, cancel, move,
 * notes) and the "new booking" form used for phone and walk-in bookings.
 */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf, _n } from '@wordpress/i18n';
import { get, post, put, errorMessage } from '../shared/api';
import { money, time, longDate, formatDate, addDays, nightsLabel } from '../shared/format';
import { Button, Dialog, Field, Spinner, ErrorBox } from '../shared/ui';
import { StatusBadge, TypeBadge, Avatar } from './common';
import { MailStatus } from './Emails';

/**
 * Picks the "when" for a service, the way staff need it: any date, any free
 * time (ignoring notice and booking window), with seats and units shown.
 */
export function WhenPicker( { svc, staffList, value, onChange, ignore = 0, today } ) {
	const [ options, setOptions ] = useState( null );
	const [ error, setError ] = useState( '' );
	const v = value;
	const set = ( patch ) => onChange( { ...v, ...patch } );

	useEffect( () => {
		if ( ! svc || svc.type === 'rental' || ! v.date ) {
			setOptions( null );
			return;
		}
		setOptions( null );
		setError( '' );
		get( '/admin/slots', { service: svc.id, date: v.date, staff: v.staffId || 0, quantity: v.quantity || 1, ignore } )
			.then( setOptions )
			.catch( ( e ) => setError( errorMessage( e ) ) );
	}, [ svc && svc.id, v.date, v.staffId, v.quantity ] );

	if ( ! svc ) {
		return null;
	}
	const people = staffList.filter( ( p ) => svc.staff.includes( p.id ) );
	const qtyMax = svc.type === 'rental' ? svc.capacity : svc.capacity;

	return (
		<div className="sw-when-admin">
			<div className="sw-form-grid">
				{ svc.type === 'appointment' && people.length > 0 && (
					<Field label={ __( 'Staff', 'slotwise' ) }>
						{ ( id ) => (
							<select id={ id } className="sw-input" value={ v.staffId || 0 } onChange={ ( e ) => set( { staffId: Number( e.target.value ), time: '' } ) }>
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
				{ svc.type !== 'rental' && (
					<Field label={ svc.type === 'event' ? __( 'From date', 'slotwise' ) : __( 'Date', 'slotwise' ) }>
						{ ( id ) => <input id={ id } className="sw-input" type="date" required value={ v.date || '' } onChange={ ( e ) => set( { date: e.target.value, time: '', sessionId: 0 } ) } /> }
					</Field>
				) }
				{ svc.type === 'rental' && (
					<>
						<Field label={ svc.rental.unit === 'day' ? __( 'First day', 'slotwise' ) : __( 'Check-in', 'slotwise' ) }>
							{ ( id ) => <input id={ id } className="sw-input" type="date" required value={ v.from || '' } onChange={ ( e ) => set( { from: e.target.value, to: v.to && v.to > e.target.value ? v.to : addDays( e.target.value, svc.rental.unit === 'day' ? 0 : svc.rental.minNights ) } ) } /> }
						</Field>
						<Field label={ svc.rental.unit === 'day' ? __( 'Last day', 'slotwise' ) : __( 'Check-out', 'slotwise' ) }>
							{ ( id ) => <input id={ id } className="sw-input" type="date" required min={ v.from } value={ v.to || '' } onChange={ ( e ) => set( { to: e.target.value } ) } /> }
						</Field>
					</>
				) }
				{ qtyMax > 1 && (
					<Field label={ svc.type === 'rental' ? __( 'Units', 'slotwise' ) : __( 'Guests', 'slotwise' ) }>
						{ ( id ) => <input id={ id } className="sw-input" type="number" min="1" max={ qtyMax } value={ v.quantity || 1 } onChange={ ( e ) => set( { quantity: Math.max( 1, Number( e.target.value ) || 1 ), time: '' } ) } /> }
					</Field>
				) }
			</div>
			{ error && <ErrorBox message={ error } /> }
			{ svc.type === 'appointment' && v.date && (
				<div className="sw-slot-pick">
					{ ! options && ! error && <Spinner /> }
					{ options && ! options.slots.length && <p className="sw-muted">{ __( 'No free times on this day.', 'slotwise' ) }</p> }
					{ options && (
						<div className="sw-slot-pick__list" role="group" aria-label={ __( 'Free times', 'slotwise' ) }>
							{ options.slots.map( ( s ) => (
								<button key={ s.time } type="button" className="sw-chip-button" aria-pressed={ v.time === s.time } onClick={ () => set( { time: s.time } ) }>
									{ time( s.time ) }
								</button>
							) ) }
						</div>
					) }
				</div>
			) }
			{ svc.type === 'event' && v.date && (
				<div className="sw-slot-pick">
					{ ! options && ! error && <Spinner /> }
					{ options && ! options.sessions.length && <p className="sw-muted">{ __( 'No dates scheduled after this day. Add them in the service.', 'slotwise' ) }</p> }
					{ options && options.sessions.length > 0 && (
						<div className="sw-session-pick">
							{ options.sessions.slice( 0, 12 ).map( ( s ) => (
								<button key={ s.id } type="button" className="sw-chip-button" aria-pressed={ v.sessionId === s.id } disabled={ s.status !== 'active' } onClick={ () => set( { sessionId: s.id } ) }>
									{ formatDate( s.date, { weekday: 'short', day: 'numeric', month: 'short' } ) } { time( s.start ) }
									<small>{ s.status !== 'active' ? __( 'cancelled', 'slotwise' ) : sprintf( __( '%1$d/%2$d', 'slotwise' ), s.booked, s.capacity ) }</small>
								</button>
							) ) }
						</div>
					) }
				</div>
			) }
		</div>
	);
}

/** Request fields for the API from the picker value. */
export function whenPayload( svc, v ) {
	const out = { quantity: v.quantity || 1 };
	if ( svc.type === 'appointment' ) {
		Object.assign( out, { date: v.date, time: v.time, staffId: v.staffId || 0 } );
	} else if ( svc.type === 'event' ) {
		out.sessionId = v.sessionId;
	} else {
		Object.assign( out, { from: v.from, to: v.to } );
	}
	return out;
}

export const whenReady = ( svc, v ) =>
	!! svc && ( svc.type === 'appointment' ? !! v.time : svc.type === 'event' ? !! v.sessionId : !! ( v.from && v.to ) );

// ---------------------------------------------------------------------------

export function NewBooking( { services, staff, preset = {}, today, onClose, onSaved } ) {
	const active = services.filter( ( s ) => s.status === 'active' );
	const first =
		services.find( ( s ) => s.id === preset.serviceId ) ||
		( preset.staffId ? active.find( ( s ) => s.type === 'appointment' && s.staff.includes( preset.staffId ) ) : null ) ||
		active.find( ( s ) => s.type === 'appointment' ) ||
		active[ 0 ] ||
		services[ 0 ];
	const [ serviceId, setServiceId ] = useState( first ? first.id : 0 );
	const [ when, setWhen ] = useState( { date: preset.date || today, time: preset.time || '', staffId: preset.staffId || 0, quantity: 1, from: preset.date || today, to: '' } );
	const [ customer, setCustomer ] = useState( { name: '', email: '', phone: '' } );
	const [ found, setFound ] = useState( [] );
	const [ picked, setPicked ] = useState( null );
	const [ extra, setExtra ] = useState( { status: 'approved', note: '', internalNote: '' } );
	const [ extras, setExtras ] = useState( {} );
	const [ coupon, setCoupon ] = useState( '' );
	const [ quote, setQuote ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const svc = services.find( ( s ) => s.id === serviceId );

	useEffect( () => {
		const q = customer.name.trim() || customer.email.trim();
		if ( picked || q.length < 2 ) {
			setFound( [] );
			return;
		}
		const t = setTimeout( () => get( '/admin/customers', { search: q, limit: 5 } ).then( setFound ).catch( () => {} ), 250 );
		return () => clearTimeout( t );
	}, [ customer.name, customer.email, picked ] );

	// Live price for what is picked so far.
	useEffect( () => {
		setQuote( null );
		if ( ! whenReady( svc, when ) ) {
			return;
		}
		const t = setTimeout( () => post( '/admin/quote', { serviceId, ...whenPayload( svc, when ), extras, coupon } ).then( setQuote ).catch( () => {} ), 200 );
		return () => clearTimeout( t );
	}, [ serviceId, JSON.stringify( when ), JSON.stringify( extras ), coupon ] );

	const save = ( e ) => {
		e.preventDefault();
		setBusy( true );
		setError( '' );
		post( '/admin/bookings', {
			serviceId,
			extras,
			coupon: quote && quote.coupon ? coupon : '',
			...whenPayload( svc, when ),
			...( picked ? { customerId: picked.id, name: picked.name } : customer ),
			...extra,
		} )
			.then( onSaved )
			.catch( ( err ) => {
				setError( errorMessage( err ) );
				setBusy( false );
			} );
	};

	return (
		<Dialog
			title={ __( 'New booking', 'slotwise' ) }
			onClose={ onClose }
			drawer
			footer={
				<>
					<Button variant="secondary" onClick={ onClose }>
						{ __( 'Cancel', 'slotwise' ) }
					</Button>
					<Button type="submit" form="sw-new-booking" busy={ busy } disabled={ ! whenReady( svc, when ) }>
						{ __( 'Save booking', 'slotwise' ) }
					</Button>
				</>
			}
		>
			<form id="sw-new-booking" className="sw-stack" onSubmit={ save }>
				<Field label={ __( 'Service', 'slotwise' ) }>
					{ ( id ) => (
						<select
							id={ id }
							className="sw-input"
							value={ serviceId }
							onChange={ ( e ) => {
								const next = services.find( ( x ) => x.id === Number( e.target.value ) );
								setServiceId( next.id );
								setWhen( { ...when, time: '', sessionId: 0, staffId: next.staff.includes( when.staffId ) ? when.staffId : 0 } );
							} }
						>
							{ services.map( ( s ) => (
								<option key={ s.id } value={ s.id }>
									{ s.name }
									{ s.status === 'hidden' ? ` (${ __( 'hidden', 'slotwise' ) })` : '' }
								</option>
							) ) }
						</select>
					) }
				</Field>
				<WhenPicker svc={ svc } staffList={ staff } value={ when } onChange={ setWhen } today={ today } />
				{ svc && svc.extras.length > 0 && (
					<fieldset className="sw-fieldset">
						<legend>{ __( 'Extras', 'slotwise' ) }</legend>
						<div className="sw-chips-pick">
							{ svc.extras.map( ( x ) => (
								<label key={ x.id } className="sw-check">
									<input type="checkbox" checked={ !! extras[ x.id ] } onChange={ ( e ) => setExtras( { ...extras, [ x.id ]: e.target.checked ? 1 : 0 } ) } /> { x.name } <span className="sw-muted">+{ money( x.price ) }</span>
								</label>
							) ) }
						</div>
					</fieldset>
				) }
				<div className="sw-form-grid">
					<Field label={ __( 'Discount code', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input sw-input--code" value={ coupon } onChange={ ( e ) => setCoupon( e.target.value.toUpperCase() ) } /> }</Field>
					<div className="sw-quote-mini" aria-live="polite">
						{ quote && (
							<>
								<span className="sw-muted">{ __( 'Total', 'slotwise' ) }</span>
								<strong>{ money( quote.total ) }</strong>
								{ quote.couponError && coupon && <span className="sw-danger-text">{ quote.couponError }</span> }
								{ quote.discount > 0 && <span className="sw-minus">−{ money( quote.discount ) }</span> }
							</>
						) }
					</div>
				</div>
				<fieldset className="sw-fieldset">
					<legend>{ __( 'Customer', 'slotwise' ) }</legend>
					{ picked ? (
						<div className="sw-picked">
							<span>
								<strong>{ picked.name }</strong> <span className="sw-muted">{ [ picked.email, picked.phone ].filter( Boolean ).join( ' · ' ) }</span>
							</span>
							<button type="button" className="sw-link" onClick={ () => setPicked( null ) }>
								{ __( 'Change', 'slotwise' ) }
							</button>
						</div>
					) : (
						<div className="sw-form-grid">
							<Field label={ __( 'Name', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" required autoComplete="off" value={ customer.name } onChange={ ( e ) => setCustomer( { ...customer, name: e.target.value } ) } /> }</Field>
							<Field label={ __( 'Phone', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" type="tel" value={ customer.phone } onChange={ ( e ) => setCustomer( { ...customer, phone: e.target.value } ) } /> }</Field>
							<Field label={ __( 'Email (optional)', 'slotwise' ) } hint={ __( 'With an email the customer gets a confirmation.', 'slotwise' ) }>
								{ ( id ) => <input id={ id } className="sw-input" type="email" value={ customer.email } onChange={ ( e ) => setCustomer( { ...customer, email: e.target.value } ) } /> }
							</Field>
							{ found.length > 0 && (
								<div className="sw-suggest">
									<span className="sw-muted">{ __( 'Existing customers', 'slotwise' ) }</span>
									{ found.map( ( c ) => (
										<button key={ c.id } type="button" onClick={ () => setPicked( c ) }>
											<strong>{ c.name }</strong> <span className="sw-muted">{ c.email || c.phone }</span>
										</button>
									) ) }
								</div>
							) }
						</div>
					) }
				</fieldset>
				<div className="sw-form-grid">
					<Field label={ __( 'Status', 'slotwise' ) }>
						{ ( id ) => (
							<select id={ id } className="sw-input" value={ extra.status } onChange={ ( e ) => setExtra( { ...extra, status: e.target.value } ) }>
								<option value="approved">{ __( 'Approved', 'slotwise' ) }</option>
								<option value="pending">{ __( 'Pending', 'slotwise' ) }</option>
							</select>
						) }
					</Field>
					<Field label={ __( 'Internal note', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" value={ extra.internalNote } onChange={ ( e ) => setExtra( { ...extra, internalNote: e.target.value } ) } /> }</Field>
				</div>
				{ error && <ErrorBox message={ error } /> }
			</form>
		</Dialog>
	);
}

// ---------------------------------------------------------------------------

const PAY_STATUS = {
	none: () => __( 'Free', 'slotwise' ),
	unpaid: () => __( 'Not paid', 'slotwise' ),
	partial: () => __( 'Deposit paid', 'slotwise' ),
	paid: () => __( 'Paid', 'slotwise' ),
	refunded: () => __( 'Refunded', 'slotwise' ),
};

export function PayBadge( { b } ) {
	const k = b.payment.status;
	return <span className={ `sw-badge sw-pay-badge sw-pay-badge--${ k }` }>{ ( PAY_STATUS[ k ] || PAY_STATUS.none )() }</span>;
}

/** Price lines, what is paid, what is left, and recording money taken on the spot. */
function PaymentPanel( { b, onChange, toast } ) {
	const [ amount, setAmount ] = useState( b.due );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => setAmount( b.due ), [ b.due ] );
	const record = () => {
		setBusy( true );
		post( `/admin/bookings/${ b.id }/payment`, { amount, method: 'on_site' } )
			.then( ( x ) => {
				toast( __( 'Payment recorded.', 'slotwise' ) );
				onChange( x );
			} )
			.catch( ( e ) => toast( errorMessage( e ), true ) )
			.finally( () => setBusy( false ) );
	};
	return (
		<section className="sw-card sw-card--flat sw-pay">
			<div className="sw-card__head">
				<h3 className="sw-card__title">{ __( 'Payment', 'slotwise' ) }</h3>
				<PayBadge b={ b } />
			</div>
			{ b.lines.length > 0 && (
				<dl className="sw-details sw-details--small">
					{ b.lines.map( ( l, i ) => (
						<div key={ i }>
							<dt>{ l.label }</dt>
							<dd className={ l.amount < 0 ? 'sw-minus' : '' }>{ l.amount < 0 ? '−' + money( -l.amount, b.currency ) : money( l.amount, b.currency ) }</dd>
						</div>
					) ) }
				</dl>
			) }
			<dl className="sw-details">
				<div>
					<dt>{ __( 'Total', 'slotwise' ) }</dt>
					<dd>{ money( b.price, b.currency ) }</dd>
				</div>
				{ b.deposit > 0 && (
					<div>
						<dt>{ __( 'Deposit', 'slotwise' ) }</dt>
						<dd>{ money( b.deposit, b.currency ) }</dd>
					</div>
				) }
				<div>
					<dt>{ __( 'Paid', 'slotwise' ) }</dt>
					<dd>
						{ money( b.paid, b.currency ) }
						{ b.orderUrl && (
							<>
								{ ' · ' }
								<a href={ b.orderUrl }>{ sprintf( __( 'Order #%d', 'slotwise' ), b.orderId ) }</a>
							</>
						) }
					</dd>
				</div>
				<div>
					<dt>{ __( 'Left to pay', 'slotwise' ) }</dt>
					<dd>
						<strong>{ money( b.due, b.currency ) }</strong>
					</dd>
				</div>
			</dl>
			{ b.holdUntil && b.payment.status === 'unpaid' && <p className="sw-muted">{ sprintf( __( 'Waiting for online payment until %s.', 'slotwise' ), time( b.holdUntil.slice( 11, 16 ) ) ) }</p> }
			{ b.due > 0 && b.status !== 'cancelled' && b.status !== 'rejected' && (
				<div className="sw-inline-form">
					<span className="sw-number">
						<input className="sw-input" type="number" min="0" step="0.01" aria-label={ __( 'Amount received', 'slotwise' ) } value={ amount } onChange={ ( e ) => setAmount( Number( e.target.value ) ) } />
					</span>
					<Button variant="secondary" busy={ busy } disabled={ ! amount } onClick={ record }>
						{ __( 'Record payment', 'slotwise' ) }
					</Button>
				</div>
			) }
		</section>
	);
}

export function BookingDrawer( { id, services, staff, today, onClose, onChanged, toast } ) {
	const [ b, setB ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( '' );
	const [ moving, setMoving ] = useState( null );
	const [ note, setNote ] = useState( '' );

	const load = () =>
		get( '/admin/bookings/' + id )
			.then( ( x ) => {
				setB( x );
				setNote( x.internalNote );
			} )
			.catch( ( e ) => setError( errorMessage( e ) ) );
	useEffect( () => {
		load();
	}, [ id ] );

	const change = ( data, msg, key ) => {
		setBusy( key );
		return put( '/admin/bookings/' + id, data )
			.then( ( x ) => {
				setB( x );
				setMoving( null );
				toast( msg );
				onChanged();
			} )
			.catch( ( e ) => toast( errorMessage( e ), true ) )
			.finally( () => setBusy( '' ) );
	};

	const svc = b && services.find( ( s ) => s.id === b.service.id );
	const active = b && ( b.status === 'pending' || b.status === 'approved' );
	const when =
		b &&
		( b.type === 'rental'
			? `${ formatDate( b.date ) } – ${ formatDate( b.endDate ) } · ${ nightsLabel( b.nights, b.start === '00:00' ? 'day' : 'night' ) }`
			: `${ longDate( b.date ) }, ${ time( b.start ) }–${ time( b.end ) }` );

	return (
		<Dialog title={ b ? b.service.name : __( 'Booking', 'slotwise' ) } subtitle={ b && <code>{ b.ref }</code> } onClose={ onClose } drawer>
			{ error && <ErrorBox message={ error } /> }
			{ ! b && ! error && <Spinner /> }
			{ b && (
				<div className="sw-stack">
					<div className="sw-drawer-head">
						<StatusBadge status={ b.status } />
						<TypeBadge type={ b.type } />
						{ b.source === 'admin' && <span className="sw-muted">{ __( 'Added by staff', 'slotwise' ) }</span> }
					</div>
					<dl className="sw-details">
						<div>
							<dt>{ __( 'When', 'slotwise' ) }</dt>
							<dd>{ when }</dd>
						</div>
						{ b.staff && (
							<div>
								<dt>{ __( 'Staff', 'slotwise' ) }</dt>
								<dd className="sw-inline">
									<Avatar person={ staff.find( ( p ) => p.id === b.staff.id ) || b.staff } size={ 22 } /> { b.staff.name }
								</dd>
							</div>
						) }
						{ b.location && (
							<div>
								<dt>{ __( 'Location', 'slotwise' ) }</dt>
								<dd>{ b.location.name }</dd>
							</div>
						) }
						{ b.quantity > 1 && (
							<div>
								<dt>{ b.type === 'rental' ? __( 'Units', 'slotwise' ) : __( 'Guests', 'slotwise' ) }</dt>
								<dd>{ b.quantity }</dd>
							</div>
						) }
					</dl>

					<PaymentPanel b={ b } onChange={ ( x ) => { setB( x ); onChanged(); } } toast={ toast } />

					<section className="sw-card sw-card--flat">
						<h3 className="sw-card__title">{ __( 'Customer', 'slotwise' ) }</h3>
						{ b.customer ? (
							<div className="sw-contact">
								<strong>{ b.customer.name }</strong>
								{ b.customer.phone && <a href={ 'tel:' + b.customer.phone.replace( /\s/g, '' ) }>{ b.customer.phone }</a> }
								{ b.customer.email && <a href={ 'mailto:' + b.customer.email }>{ b.customer.email }</a> }
								<a href={ '#/bookings?customer=' + b.customer.id } onClick={ onClose }>
									{ __( 'All bookings of this customer', 'slotwise' ) } →
								</a>
							</div>
						) : (
							<p className="sw-muted">—</p>
						) }
						{ b.fields.length > 0 && (
							<dl className="sw-details sw-details--small">
								{ b.fields.map( ( f ) => (
									<div key={ f.id }>
										<dt>{ f.label }</dt>
										<dd>{ f.value }</dd>
									</div>
								) ) }
							</dl>
						) }
						{ b.note && <p className="sw-quote">“{ b.note }”</p> }
					</section>

					{ ( b.cancelReason || b.reschedules > 0 ) && (
						<p className="sw-notice">
							{ b.reschedules > 0 && sprintf( _n( 'The customer moved this booking once.', 'The customer moved this booking %d times.', b.reschedules, 'slotwise' ), b.reschedules ) }
							{ b.reschedules > 0 && b.cancelReason && ' ' }
							{ b.cancelReason && sprintf( __( 'Reason for cancelling: “%s”', 'slotwise' ), b.cancelReason ) }
						</p>
					) }

					<div className="sw-actions sw-actions--left">
						{ b.status === 'pending' && (
							<Button busy={ busy === 'approved' } onClick={ () => change( { status: 'approved' }, __( 'Approved. The customer was told.', 'slotwise' ), 'approved' ) }>
								{ __( 'Approve', 'slotwise' ) }
							</Button>
						) }
						{ b.status === 'pending' && (
							<Button variant="danger" busy={ busy === 'rejected' } onClick={ () => change( { status: 'rejected' }, __( 'Rejected.', 'slotwise' ), 'rejected' ) }>
								{ __( 'Reject', 'slotwise' ) }
							</Button>
						) }
						{ active && ! moving && (
							<Button variant="secondary" onClick={ () => setMoving( { date: b.date, time: '', staffId: b.staff ? b.staff.id : 0, quantity: b.quantity, sessionId: 0, from: b.date, to: b.type === 'rental' && b.start === '00:00' ? addDays( b.endDate, -1 ) : b.endDate } ) }>
								{ __( 'Move', 'slotwise' ) }
							</Button>
						) }
						{ b.status === 'approved' && b.date <= today && (
							<Button variant="secondary" busy={ busy === 'no_show' } onClick={ () => change( { status: 'no_show' }, __( 'Marked as no-show.', 'slotwise' ), 'no_show' ) }>
								{ __( 'No-show', 'slotwise' ) }
							</Button>
						) }
						{ active && (
							<Button variant="danger" busy={ busy === 'cancelled' } onClick={ () => change( { status: 'cancelled' }, __( 'Cancelled. The customer was told.', 'slotwise' ), 'cancelled' ) }>
								{ __( 'Cancel booking', 'slotwise' ) }
							</Button>
						) }
						{ ! active && (
							<Button variant="secondary" busy={ busy === 'restore' } onClick={ () => change( { status: 'approved' }, __( 'Booking restored.', 'slotwise' ), 'restore' ) }>
								{ __( 'Restore', 'slotwise' ) }
							</Button>
						) }
					</div>

					{ moving && svc && (
						<section className="sw-card sw-card--flat sw-move">
							<h3 className="sw-card__title">{ __( 'Move booking', 'slotwise' ) }</h3>
							<WhenPicker svc={ svc } staffList={ staff } value={ moving } onChange={ setMoving } ignore={ b.id } today={ today } />
							<div className="sw-actions">
								<Button variant="secondary" onClick={ () => setMoving( null ) }>
									{ __( 'Back', 'slotwise' ) }
								</Button>
								<Button busy={ busy === 'move' } disabled={ ! whenReady( svc, moving ) } onClick={ () => change( whenPayload( svc, moving ), __( 'Moved. The customer was told.', 'slotwise' ), 'move' ) }>
									{ __( 'Save new time', 'slotwise' ) }
								</Button>
							</div>
						</section>
					) }

					<Field label={ __( 'Internal note', 'slotwise' ) } hint={ __( 'Only staff see this.', 'slotwise' ) }>
						{ ( fid ) => (
							<textarea
								id={ fid }
								className="sw-input"
								rows="2"
								value={ note }
								onChange={ ( e ) => setNote( e.target.value ) }
								onBlur={ () => note !== b.internalNote && change( { internalNote: note }, __( 'Note saved.', 'slotwise' ), 'note' ) }
							/>
						) }
					</Field>
					{ b.messages && b.messages.length > 0 && (
						<details className="sw-history">
							<summary>{ sprintf( _n( '%d email', '%d emails', b.messages.length, 'slotwise' ), b.messages.length ) }</summary>
							<ul>
								{ b.messages.map( ( m ) => (
									<li key={ m.id }>
										<span className="sw-history__when">
											{ formatDate( m.sentAt.slice( 0, 10 ), { day: 'numeric', month: 'short' } ) } { m.sentAt.slice( 11, 16 ) }
										</span>
										<span className="sw-grow">
											<strong>{ m.label }</strong>
											<span className="sw-muted sw-sub">{ m.to }</span>
										</span>
										<MailStatus status={ m.status } />
									</li>
								) ) }
							</ul>
						</details>
					) }
					<p className="sw-muted">
						{ sprintf( __( 'Booked %s', 'slotwise' ), formatDate( b.createdAt.slice( 0, 10 ) ) ) }
						{ ' · ' }
						{ b.source === 'online' ? __( 'online', 'slotwise' ) : __( 'by staff', 'slotwise' ) }
						{ b.link && (
							<>
								{ ' · ' }
								<a href={ b.link } target="_blank" rel="noreferrer">
									{ __( 'Customer’s page', 'slotwise' ) } ↗
								</a>
							</>
						) }
					</p>
				</div>
			) }
		</Dialog>
	);
}
