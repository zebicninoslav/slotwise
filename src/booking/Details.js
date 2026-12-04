import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { post, errorMessage } from '../shared/api';
import { money } from '../shared/format';
import { Button, Field, ErrorBox } from '../shared/ui';

function CustomField( { f, value, onChange } ) {
	return (
		<Field label={ f.label + ( f.required ? ' *' : '' ) }>
			{ ( id ) => {
				switch ( f.type ) {
					case 'textarea':
						return <textarea id={ id } className="sw-input" rows="3" required={ f.required } value={ value || '' } onChange={ ( e ) => onChange( e.target.value ) } />;
					case 'select':
						return (
							<select id={ id } className="sw-input" required={ f.required } value={ value || '' } onChange={ ( e ) => onChange( e.target.value ) }>
								<option value="">{ __( 'Choose…', 'slotwise' ) }</option>
								{ f.options.map( ( o ) => (
									<option key={ o }>{ o }</option>
								) ) }
							</select>
						);
					case 'checkbox':
						return (
							<label className="sw-check">
								<input id={ id } type="checkbox" required={ f.required } checked={ !! value } onChange={ ( e ) => onChange( e.target.checked ) } />
								<span>{ __( 'Yes', 'slotwise' ) }</span>
							</label>
						);
					default:
						return <input id={ id } className="sw-input" type={ f.type === 'number' ? 'number' : f.type === 'date' ? 'date' : 'text' } required={ f.required } value={ value || '' } onChange={ ( e ) => onChange( e.target.value ) } />;
				}
			} }
		</Field>
	);
}

const unitLabel = ( e, svc ) =>
	( {
		person: __( 'per person', 'slotwise' ),
		night: svc.rental && svc.rental.unit === 'day' ? __( 'per day', 'slotwise' ) : __( 'per night', 'slotwise' ),
		booking: '',
	} )[ e.unit ];

/** Extras: a checkbox for one-offs, a stepper when several are allowed. */
function Extras( { svc, value, onChange } ) {
	return (
		<fieldset className="sw-extras">
			<legend>{ __( 'Add extras', 'slotwise' ) }</legend>
			{ svc.extras.map( ( e ) => {
				const n = value[ e.id ] || 0;
				const set = ( x ) => onChange( { ...value, [ e.id ]: Math.max( 0, Math.min( e.max, x ) ) } );
				return (
					<div key={ e.id } className={ `sw-extra ${ n ? 'is-on' : '' }` }>
						{ e.max === 1 ? (
							<label className="sw-extra__main">
								<input type="checkbox" checked={ n > 0 } onChange={ ( ev ) => set( ev.target.checked ? 1 : 0 ) } />
								<span className="sw-extra__text">
									<strong>{ e.name }</strong>
									{ e.description && <small>{ e.description }</small> }
								</span>
							</label>
						) : (
							<div className="sw-extra__main">
								<span className="sw-extra__text">
									<strong>{ e.name }</strong>
									{ e.description && <small>{ e.description }</small> }
								</span>
								<div className="sw-stepper sw-stepper--small">
									<button type="button" onClick={ () => set( n - 1 ) } disabled={ n <= 0 } aria-label={ sprintf( __( 'Fewer %s', 'slotwise' ), e.name ) }>
										−
									</button>
									<output aria-live="polite">{ n }</output>
									<button type="button" onClick={ () => set( n + 1 ) } disabled={ n >= e.max } aria-label={ sprintf( __( 'More %s', 'slotwise' ), e.name ) }>
										+
									</button>
								</div>
							</div>
						) }
						<span className="sw-extra__price">
							+{ money( e.price ) } <small>{ unitLabel( e, svc ) }</small>
						</span>
					</div>
				);
			} ) }
		</fieldset>
	);
}

/**
 * Extras, coupon, contact details, custom questions and the final button.
 * Keeps the price breakdown fresh by asking the server for a quote.
 */
export default function Details( { svc, request, fields, phoneRequired, onQuote, onSubmit, onTaken } ) {
	const [ form, setForm ] = useState( { name: '', email: '', phone: '', note: '', website: '' } );
	const [ answers, setAnswers ] = useState( {} );
	const [ extras, setExtras ] = useState( {} );
	const [ codeOpen, setCodeOpen ] = useState( false );
	const [ code, setCode ] = useState( '' );
	const [ applied, setApplied ] = useState( '' );
	const [ quote, setQuote ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const set = ( k ) => ( e ) => setForm( { ...form, [ k ]: e.target.value } );
	const ticket = useRef( 0 );

	useEffect( () => {
		const t = ++ticket.current;
		const timer = setTimeout( () => {
			post( '/quote', { ...request, extras, coupon: applied } )
				.then( ( q ) => {
					if ( t === ticket.current ) {
						setQuote( q );
						onQuote( q );
					}
				} )
				.catch( ( e ) => t === ticket.current && setError( e ) );
		}, 150 );
		return () => clearTimeout( timer );
	}, [ JSON.stringify( extras ), applied ] );

	const submit = ( e ) => {
		e.preventDefault();
		setBusy( true );
		setError( null );
		onSubmit( { ...form, fields: answers, extras, coupon: quote && quote.coupon ? applied : '' } )
			.then( ( res ) => {
				if ( ! res || ! res.redirect ) {
					setBusy( false );
				}
			} )
			.catch( ( err ) => {
				setBusy( false );
				setError( err );
			} );
	};
	const taken = error && [ 'sw_taken', 'sw_full', 'sw_late', 'sw_closed' ].includes( error.code );

	let label = __( 'Book now', 'slotwise' );
	if ( quote && quote.online && quote.payNow > 0 ) {
		label = quote.deposit > 0 ? sprintf( __( 'Pay deposit %s', 'slotwise' ), money( quote.payNow ) ) : sprintf( __( 'Pay %s', 'slotwise' ), money( quote.payNow ) );
	} else if ( quote && quote.total > 0 ) {
		label = sprintf( __( 'Book for %s', 'slotwise' ), money( quote.total ) );
	}

	return (
		<form className="sw-form" onSubmit={ submit }>
			{ svc.extras.length > 0 && <Extras svc={ svc } value={ extras } onChange={ setExtras } /> }

			<h2 className="sw-panel__title">{ __( 'Your details', 'slotwise' ) }</h2>
			<div className="sw-form__row">
				<Field label={ __( 'Full name', 'slotwise' ) + ' *' }>
					{ ( id ) => <input id={ id } className="sw-input" required autoComplete="name" value={ form.name } onChange={ set( 'name' ) } /> }
				</Field>
				<Field label={ __( 'Phone', 'slotwise' ) + ( phoneRequired ? ' *' : '' ) }>
					{ ( id ) => <input id={ id } className="sw-input" type="tel" required={ phoneRequired } autoComplete="tel" value={ form.phone } onChange={ set( 'phone' ) } /> }
				</Field>
			</div>
			<Field label={ __( 'Email', 'slotwise' ) + ' *' } hint={ __( 'Your confirmation goes here.', 'slotwise' ) }>
				{ ( id ) => <input id={ id } className="sw-input" type="email" required autoComplete="email" value={ form.email } onChange={ set( 'email' ) } /> }
			</Field>
			{ fields.map( ( f ) => (
				<CustomField key={ f.id } f={ f } value={ answers[ f.id ] } onChange={ ( v ) => setAnswers( { ...answers, [ f.id ]: v } ) } />
			) ) }
			<Field label={ __( 'Anything else? (optional)', 'slotwise' ) }>
				{ ( id ) => <textarea id={ id } className="sw-input" rows="2" value={ form.note } onChange={ set( 'note' ) } /> }
			</Field>
			<div className="sw-hp" aria-hidden="true">
				<label>
					Website <input tabIndex="-1" autoComplete="off" value={ form.website } onChange={ set( 'website' ) } />
				</label>
			</div>

			<div className="sw-coupon">
				{ ! codeOpen && ! applied && (
					<button type="button" className="sw-link" onClick={ () => setCodeOpen( true ) }>
						{ __( 'Have a discount code?', 'slotwise' ) }
					</button>
				) }
				{ ( codeOpen || applied ) && (
					<div className="sw-coupon__row">
						<input
							className="sw-input"
							aria-label={ __( 'Discount code', 'slotwise' ) }
							placeholder={ __( 'Discount code', 'slotwise' ) }
							value={ code }
							onChange={ ( e ) => setCode( e.target.value.toUpperCase() ) }
							onKeyDown={ ( e ) => {
								if ( e.key === 'Enter' ) {
									e.preventDefault();
									setApplied( code.trim() );
								}
							} }
						/>
						{ applied && quote && quote.coupon ? (
							<Button
								variant="secondary"
								onClick={ () => {
									setApplied( '' );
									setCode( '' );
								} }
							>
								{ __( 'Remove', 'slotwise' ) }
							</Button>
						) : (
							<Button variant="secondary" disabled={ ! code.trim() } onClick={ () => setApplied( code.trim() ) }>
								{ __( 'Apply', 'slotwise' ) }
							</Button>
						) }
					</div>
				) }
				{ quote && applied && quote.couponError && <p className="sw-coupon__msg is-error">{ quote.couponError }</p> }
				{ quote && quote.coupon && <p className="sw-coupon__msg is-ok">{ sprintf( __( 'Code %1$s applied: −%2$s', 'slotwise' ), quote.coupon, money( quote.discount ) ) }</p> }
			</div>

			{ error && <ErrorBox message={ errorMessage( error ) } onRetry={ taken ? onTaken : null } retryLabel={ __( 'Choose another time', 'slotwise' ) } /> }
			{ quote && quote.online && quote.payNow > 0 && (
				<p className="sw-pay-note">
					{ quote.deposit > 0
						? sprintf( __( 'You pay a deposit of %1$s now and %2$s on the day. Your place is held while you pay.', 'slotwise' ), money( quote.payNow ), money( quote.total - quote.payNow ) )
						: __( 'Next you pay securely online. Your place is held while you pay.', 'slotwise' ) }
				</p>
			) }
			<div className="sw-actions">
				<Button type="submit" busy={ busy } disabled={ ! quote }>
					{ label }
				</Button>
			</div>
		</form>
	);
}
