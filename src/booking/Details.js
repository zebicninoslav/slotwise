import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { errorMessage } from '../shared/api';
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

/**
 * Contact details, custom questions and the final button.
 */
export default function Details( { svc, fields, phoneRequired, total, onSubmit, onTaken } ) {
	const [ form, setForm ] = useState( { name: '', email: '', phone: '', note: '', website: '' } );
	const [ answers, setAnswers ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const set = ( k ) => ( e ) => setForm( { ...form, [ k ]: e.target.value } );

	const submit = ( e ) => {
		e.preventDefault();
		setBusy( true );
		setError( null );
		onSubmit( { ...form, fields: answers } ).catch( ( err ) => {
			setBusy( false );
			setError( err );
		} );
	};
	const taken = error && ( error.code === 'sw_taken' || error.code === 'sw_full' || error.code === 'sw_late' || error.code === 'sw_closed' );

	return (
		<form className="sw-form" onSubmit={ submit }>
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
			{ error && <ErrorBox message={ errorMessage( error ) } onRetry={ taken ? onTaken : null } retryLabel={ __( 'Choose another time', 'slotwise' ) } /> }
			<div className="sw-actions">
				<Button type="submit" busy={ busy }>
					{ svc.price > 0 ? sprintf( __( 'Book for %s', 'slotwise' ), money( total ) ) : __( 'Book now', 'slotwise' ) }
				</Button>
			</div>
		</form>
	);
}
