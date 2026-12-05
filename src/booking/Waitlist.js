/**
 * "Join the waiting list" form for a full date.
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { post, errorMessage } from '../shared/api';
import { Button, Field, ErrorBox } from '../shared/ui';

const remembered = () => {
	try {
		return JSON.parse( window.localStorage.getItem( 'slotwise_contact' ) || '{}' );
	} catch ( e ) {
		return {};
	}
};

/**
 * @param {Object}   props
 * @param {Object}   props.request What to wait for: serviceId, date, sessionId, staffId, from, to, quantity.
 * @param {string}   props.what    Human description ("Saturday 13 March, 08:00").
 * @param {boolean}  props.dates   Let the customer set from/to (rentals).
 * @param {Function} props.onClose Back to the calendar.
 */
export default function JoinWaitlist( { request, what, dates, onClose } ) {
	const saved = remembered();
	const [ c, setC ] = useState( { name: saved.name || '', email: saved.email || '', phone: saved.phone || '', website: '' } );
	const [ range, setRange ] = useState( { from: request.from || '', to: request.to || '' } );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ done, setDone ] = useState( null );

	if ( done ) {
		return (
			<div className="sw-wait sw-wait--done" role="status">
				<strong>{ __( 'You are on the waiting list', 'slotwise' ) }</strong>
				<p>{ sprintf( __( 'We will email %s as soon as a place opens up. Places go to whoever books first.', 'slotwise' ), c.email ) }</p>
				<button type="button" className="sw-link-button" onClick={ onClose }>
					{ __( 'Back to the calendar', 'slotwise' ) }
				</button>
			</div>
		);
	}

	return (
		<form
			className="sw-wait"
			onSubmit={ ( e ) => {
				e.preventDefault();
				setBusy( true );
				setError( '' );
				post( '/waitlist', { ...request, ...( dates ? range : {} ), ...c } )
					.then( ( r ) => {
						try {
							window.localStorage.setItem( 'slotwise_contact', JSON.stringify( { name: c.name, email: c.email, phone: c.phone } ) );
						} catch ( x ) {}
						setDone( r );
					} )
					.catch( ( x ) => setError( errorMessage( x ) ) )
					.finally( () => setBusy( false ) );
			} }
		>
			<div className="sw-wait__head">
				<strong>{ __( 'Join the waiting list', 'slotwise' ) }</strong>
				{ what && <span className="sw-muted">{ what }</span> }
			</div>
			<p className="sw-muted">{ __( 'Leave your details and we will email you if a place opens up.', 'slotwise' ) }</p>
			{ dates && (
				<div className="sw-wait__grid">
					<Field label={ __( 'From', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" type="date" required value={ range.from } onChange={ ( e ) => setRange( { ...range, from: e.target.value } ) } /> }</Field>
					<Field label={ __( 'To', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" type="date" required min={ range.from } value={ range.to } onChange={ ( e ) => setRange( { ...range, to: e.target.value } ) } /> }</Field>
				</div>
			) }
			<div className="sw-wait__grid">
				<Field label={ __( 'Name', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" required autoComplete="name" value={ c.name } onChange={ ( e ) => setC( { ...c, name: e.target.value } ) } /> }</Field>
				<Field label={ __( 'Email', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" type="email" required autoComplete="email" value={ c.email } onChange={ ( e ) => setC( { ...c, email: e.target.value } ) } /> }</Field>
			</div>
			<div className="sw-hp" aria-hidden="true">
				<label>
					Website <input tabIndex="-1" autoComplete="off" value={ c.website } onChange={ ( e ) => setC( { ...c, website: e.target.value } ) } />
				</label>
			</div>
			{ error && <ErrorBox message={ error } /> }
			<div className="sw-actions sw-actions--left">
				<Button type="submit" busy={ busy }>
					{ __( 'Add me to the list', 'slotwise' ) }
				</Button>
				<button type="button" className="sw-link" onClick={ onClose }>
					{ __( 'Cancel', 'slotwise' ) }
				</button>
			</div>
		</form>
	);
}
