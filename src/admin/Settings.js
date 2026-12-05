import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useResource, go } from '../shared/hooks';
import { get, post, put, del, errorMessage } from '../shared/api';
import { Button, Field, Spinner, ErrorBox } from '../shared/ui';
import { PageHead, Toggle } from './common';
import { WeekEditor, TimeOff } from './Hours';
import Emails from './Emails';
import Integrations from './Integrations';

const TABS = () => [
	[ 'general', __( 'General', 'slotwise' ) ],
	[ 'hours', __( 'Hours & holidays', 'slotwise' ) ],
	[ 'form', __( 'Booking form', 'slotwise' ) ],
	[ 'customers', __( 'Changes & reminders', 'slotwise' ) ],
	[ 'emails', __( 'Emails', 'slotwise' ) ],
	[ 'integrations', __( 'Integrations', 'slotwise' ) ],
	[ 'places', __( 'Categories & locations', 'slotwise' ) ],
	[ 'embed', __( 'Booking page', 'slotwise' ) ],
];

export default function Settings( { tab: t, ctx } ) {
	const tab = TABS().some( ( [ k ] ) => k === t ) ? t : 'general';
	return (
		<div className="sw-stack">
			<PageHead title={ __( 'Settings', 'slotwise' ) } />
			<div className="sw-tabs" role="tablist">
				{ TABS().map( ( [ k, l ] ) => (
					<a key={ k } role="tab" aria-selected={ tab === k } href={ '#/settings/' + k }>
						{ l }
					</a>
				) ) }
			</div>
			{ tab === 'general' && <General ctx={ ctx } /> }
			{ tab === 'hours' && <Hours ctx={ ctx } /> }
			{ tab === 'form' && <FormFields ctx={ ctx } /> }
			{ tab === 'customers' && <SelfService ctx={ ctx } /> }
			{ tab === 'emails' && <Emails ctx={ ctx } /> }
			{ tab === 'integrations' && <Integrations ctx={ ctx } /> }
			{ tab === 'places' && (
				<div className="sw-two-col">
					<Terms table="categories" title={ __( 'Categories', 'slotwise' ) } hint={ __( 'Group services into tabs on the booking page.', 'slotwise' ) } ctx={ ctx } />
					<Terms table="locations" title={ __( 'Locations', 'slotwise' ) } hint={ __( 'Where a service takes place. Shown in emails.', 'slotwise' ) } ctx={ ctx } withAddress />
				</div>
			) }
			{ tab === 'embed' && <Embed ctx={ ctx } /> }
		</div>
	);
}

function useSettings( ctx ) {
	const { data, error, reload } = useResource( '/admin/settings' );
	const [ s, setS ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => {
		if ( data ) {
			setS( data.settings );
		}
	}, [ data ] );
	const save = ( patch ) => {
		setBusy( true );
		return put( '/admin/settings', patch || s )
			.then( ( r ) => {
				setS( r.settings );
				ctx.toast( __( 'Settings saved.', 'slotwise' ) );
				ctx.reloadMeta();
			} )
			.catch( ( e ) => ctx.toast( errorMessage( e ), true ) )
			.finally( () => setBusy( false ) );
	};
	return { data, error, reload, s, setS, busy, save };
}

function General( { ctx } ) {
	const { data, error, s, setS, busy, save } = useSettings( ctx );
	if ( error ) {
		return <ErrorBox message={ error } />;
	}
	if ( ! s ) {
		return <Spinner />;
	}
	const set = ( patch ) => setS( { ...s, ...patch } );
	return (
		<form
			className="sw-stack"
			onSubmit={ ( e ) => {
				e.preventDefault();
				save();
			} }
		>
			<section className="sw-card sw-form-card">
				<h3 className="sw-card__title">{ __( 'Business', 'slotwise' ) }</h3>
				<div className="sw-form-grid">
					<Field label={ __( 'Business name', 'slotwise' ) } hint={ __( 'Used in emails. Empty uses the site title.', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" value={ s.businessName } onChange={ ( e ) => set( { businessName: e.target.value } ) } /> }</Field>
					<Field label={ __( 'Currency', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" maxLength="3" value={ s.currency } onChange={ ( e ) => set( { currency: e.target.value.toUpperCase() } ) } /> }</Field>
					<Field label={ __( 'Clock', 'slotwise' ) }>
						{ ( id ) => (
							<select id={ id } className="sw-input" value={ s.timeFormat } onChange={ ( e ) => set( { timeFormat: e.target.value } ) }>
								<option value="24">14:30</option>
								<option value="12">2:30 PM</option>
							</select>
						) }
					</Field>
					<Field label={ __( 'Week starts on', 'slotwise' ) }>
						{ ( id ) => (
							<select id={ id } className="sw-input" value={ s.weekStart } onChange={ ( e ) => set( { weekStart: Number( e.target.value ) } ) }>
								<option value={ 1 }>{ __( 'Monday', 'slotwise' ) }</option>
								<option value={ 0 }>{ __( 'Sunday', 'slotwise' ) }</option>
							</select>
						) }
					</Field>
					<Field label={ __( 'Accent colour', 'slotwise' ) } hint={ __( 'Buttons and highlights on the booking page.', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input sw-input--color" type="color" value={ s.accent } onChange={ ( e ) => set( { accent: e.target.value } ) } /> }</Field>
				</div>
			</section>
			<section className="sw-card sw-form-card">
				<h3 className="sw-card__title">{ __( 'Booking', 'slotwise' ) }</h3>
				<div className="sw-form-grid">
					<Field label={ __( 'New bookings', 'slotwise' ) }>
						{ ( id ) => (
							<select id={ id } className="sw-input" value={ s.approval } onChange={ ( e ) => set( { approval: e.target.value } ) }>
								<option value="auto">{ __( 'Confirm automatically', 'slotwise' ) }</option>
								<option value="manual">{ __( 'I approve each one', 'slotwise' ) }</option>
							</select>
						) }
					</Field>
					<Field label={ __( 'Start times every', 'slotwise' ) } hint={ __( 'Default for appointments.', 'slotwise' ) }>
						{ ( id ) => (
							<select id={ id } className="sw-input" value={ s.step } onChange={ ( e ) => set( { step: Number( e.target.value ) } ) }>
								{ [ 5, 10, 15, 20, 30, 45, 60, 90, 120 ].map( ( m ) => (
									<option key={ m } value={ m }>
										{ sprintf( __( '%d min', 'slotwise' ), m ) }
									</option>
								) ) }
							</select>
						) }
					</Field>
				</div>
				<Toggle checked={ s.chooseStaff } onChange={ ( v ) => set( { chooseStaff: v } ) } label={ __( 'Customers choose a staff member', 'slotwise' ) } hint={ __( 'Off: they only pick a time and the least busy person gets it.', 'slotwise' ) } />
				<Toggle checked={ s.phoneRequired } onChange={ ( v ) => set( { phoneRequired: v } ) } label={ __( 'Phone number is required', 'slotwise' ) } />
			</section>
			<section className="sw-card sw-form-card">
				<h3 className="sw-card__title">{ __( 'Payments', 'slotwise' ) }</h3>
				<fieldset className="sw-choices">
					<legend className="sw-sr">{ __( 'How customers pay', 'slotwise' ) }</legend>
					<label className="sw-choice">
						<input type="radio" name="sw-payment" checked={ s.payment === 'none' } onChange={ () => set( { payment: 'none' } ) } />
						<span>
							<strong>{ __( 'On the spot', 'slotwise' ) }</strong>
							<span className="sw-muted">{ __( 'Customers book without paying. You record payments in the booking.', 'slotwise' ) }</span>
						</span>
					</label>
					<label className="sw-choice">
						<input type="radio" name="sw-payment" checked={ s.payment === 'woocommerce' } disabled={ ! ( data && data.hasWooCommerce ) } onChange={ () => set( { payment: 'woocommerce' } ) } />
						<span>
							<strong>{ __( 'Online when booking (WooCommerce)', 'slotwise' ) }</strong>
							<span className="sw-muted">
								{ data && data.hasWooCommerce
									? __( 'Any payment method your shop offers. The place is held while the customer pays and the booking is confirmed when the payment arrives.', 'slotwise' )
									: __( 'Install and activate WooCommerce, with at least one payment method, to take payments online.', 'slotwise' ) }
							</span>
						</span>
					</label>
				</fieldset>
				<div className="sw-form-grid">
					<Field label={ __( 'Hold unpaid places for', 'slotwise' ) }>{ ( id ) => <span className="sw-number"><input id={ id } className="sw-input" type="number" min="5" max="1440" value={ s.holdMinutes } onChange={ ( e ) => set( { holdMinutes: Number( e.target.value ) } ) } /><span className="sw-number__suffix">{ __( 'minutes', 'slotwise' ) }</span></span> }</Field>
					<Field label={ __( 'Deposit', 'slotwise' ) } hint={ __( 'Services can set their own.', 'slotwise' ) }>
						{ ( id ) => (
							<select id={ id } className="sw-input" value={ s.deposit.type } onChange={ ( e ) => set( { deposit: { ...s.deposit, type: e.target.value } } ) }>
								<option value="none">{ __( 'No deposit: pay in full', 'slotwise' ) }</option>
								<option value="percent">{ __( 'Percentage', 'slotwise' ) }</option>
								<option value="fixed">{ __( 'Fixed amount', 'slotwise' ) }</option>
							</select>
						) }
					</Field>
					{ s.deposit.type !== 'none' && (
						<Field label={ s.deposit.type === 'percent' ? __( 'Deposit %', 'slotwise' ) : __( 'Deposit amount', 'slotwise' ) }>
							{ ( id ) => <input id={ id } className="sw-input" type="number" min="0" step={ s.deposit.type === 'percent' ? 1 : 0.01 } value={ s.deposit.value } onChange={ ( e ) => set( { deposit: { ...s.deposit, value: Number( e.target.value ) } } ) } /> }
						</Field>
					) }
				</div>
			</section>
			<section className="sw-card sw-form-card">
				<h3 className="sw-card__title">{ __( 'Emails', 'slotwise' ) }</h3>
				<Toggle checked={ s.emailsEnabled } onChange={ ( v ) => set( { emailsEnabled: v } ) } label={ __( 'Send booking emails', 'slotwise' ) } hint={ __( 'Confirmations, changes and cancellations to customers; new bookings to you and the staff member.', 'slotwise' ) } />
				<Field label={ __( 'Send new bookings to', 'slotwise' ) } hint={ __( 'Empty uses the site admin email.', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" type="email" value={ s.notifyEmail } onChange={ ( e ) => set( { notifyEmail: e.target.value } ) } /> }</Field>
			</section>
			<div>
				<Button type="submit" busy={ busy }>
					{ __( 'Save settings', 'slotwise' ) }
				</Button>
			</div>
		</form>
	);
}

/** Hours as a number with a suffix, 0 meaning "off" where allowed. */
function HoursField( { label, hint, value, onChange, max = 720 } ) {
	return (
		<Field label={ label } hint={ hint }>
			{ ( id ) => (
				<span className="sw-number">
					<input id={ id } className="sw-input" type="number" min="0" max={ max } value={ value } onChange={ ( e ) => onChange( Number( e.target.value ) ) } />
					<span className="sw-number__suffix">{ __( 'hours', 'slotwise' ) }</span>
				</span>
			) }
		</Field>
	);
}

function SelfService( { ctx } ) {
	const { data, error, s, setS, busy, save } = useSettings( ctx );
	if ( error ) {
		return <ErrorBox message={ error } />;
	}
	if ( ! s ) {
		return <Spinner />;
	}
	const set = ( patch ) => setS( { ...s, ...patch } );
	return (
		<form
			className="sw-stack"
			onSubmit={ ( e ) => {
				e.preventDefault();
				save();
			} }
		>
			<section className="sw-card sw-form-card">
				<h3 className="sw-card__title">{ __( 'Customers change their own bookings', 'slotwise' ) }</h3>
				<p className="sw-muted">
					{ __( 'From the link in their emails or the My bookings page. You get an email for every change.', 'slotwise' ) }{ ' ' }
					{ data && data.accountPage && (
						<a href={ data.accountPage } target="_blank" rel="noreferrer">
							{ __( 'Open My bookings', 'slotwise' ) } ↗
						</a>
					) }
				</p>
				<Toggle checked={ s.customerCancel } onChange={ ( v ) => set( { customerCancel: v } ) } label={ __( 'Customers can cancel online', 'slotwise' ) } />
				{ s.customerCancel && (
					<div className="sw-form-grid">
						<HoursField label={ __( 'Until', 'slotwise' ) } hint={ __( 'Hours before the start. 0 = until it starts.', 'slotwise' ) } max={ 2160 } value={ s.cancelHours } onChange={ ( v ) => set( { cancelHours: v } ) } />
					</div>
				) }
				<Toggle checked={ s.customerReschedule } onChange={ ( v ) => set( { customerReschedule: v } ) } label={ __( 'Customers can move a booking to another time', 'slotwise' ) } hint={ __( 'Same service, guests and extras. The new time follows your normal booking rules and the price is worked out again.', 'slotwise' ) } />
				{ s.customerReschedule && (
					<div className="sw-form-grid">
						<HoursField label={ __( 'Until', 'slotwise' ) } hint={ __( 'Hours before the start.', 'slotwise' ) } max={ 2160 } value={ s.rescheduleHours } onChange={ ( v ) => set( { rescheduleHours: v } ) } />
						<Field label={ __( 'How many times', 'slotwise' ) }>
							{ ( id ) => (
								<select id={ id } className="sw-input" value={ s.rescheduleLimit } onChange={ ( e ) => set( { rescheduleLimit: Number( e.target.value ) } ) }>
									<option value={ 0 }>{ __( 'No limit', 'slotwise' ) }</option>
									{ [ 1, 2, 3, 5 ].map( ( n ) => (
										<option key={ n } value={ n }>
											{ sprintf( __( 'Up to %d', 'slotwise' ), n ) }
										</option>
									) ) }
								</select>
							) }
						</Field>
					</div>
				) }
			</section>
			<section className="sw-card sw-form-card">
				<h3 className="sw-card__title">{ __( 'Reminders', 'slotwise' ) }</h3>
				<p className="sw-muted">{ __( 'Emails to customers with a confirmed booking. Set 0 to switch one off. You can change the wording under Emails.', 'slotwise' ) }</p>
				<div className="sw-form-grid">
					<HoursField label={ __( 'Reminder', 'slotwise' ) } hint={ __( 'Hours before the start.', 'slotwise' ) } value={ s.reminderHours } onChange={ ( v ) => set( { reminderHours: v } ) } />
					<HoursField label={ __( 'Second reminder', 'slotwise' ) } hint={ __( 'For example 2 hours before.', 'slotwise' ) } value={ s.reminder2Hours } onChange={ ( v ) => set( { reminder2Hours: v } ) } />
					<HoursField label={ __( 'Thank-you email', 'slotwise' ) } hint={ __( 'Hours after the end.', 'slotwise' ) } value={ s.followUpHours } onChange={ ( v ) => set( { followUpHours: v } ) } />
					<Field label={ __( 'Review link', 'slotwise' ) } hint={ __( 'Optional, added to the thank-you email: Google, Facebook, TripAdvisor…', 'slotwise' ) }>
						{ ( id ) => <input id={ id } className="sw-input" type="url" placeholder="https://" value={ s.reviewUrl } onChange={ ( e ) => set( { reviewUrl: e.target.value } ) } /> }
					</Field>
				</div>
			</section>
			<section className="sw-card sw-form-card">
				<h3 className="sw-card__title">{ __( 'Waiting list', 'slotwise' ) }</h3>
				<Toggle
					checked={ s.waitlist }
					onChange={ ( v ) => set( { waitlist: v } ) }
					label={ __( 'Customers can join a waiting list for full dates', 'slotwise' ) }
					hint={ __( 'When a place frees up, everyone waiting gets an email and the first to book gets it.', 'slotwise' ) }
				/>
			</section>
			<div>
				<Button type="submit" busy={ busy }>
					{ __( 'Save settings', 'slotwise' ) }
				</Button>
			</div>
		</form>
	);
}

function Hours( { ctx } ) {
	const { data, error, reload } = useResource( '/admin/business-hours' );
	const [ week, setWeek ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => {
		if ( data ) {
			setWeek( data.week );
		}
	}, [ data ] );
	if ( error ) {
		return <ErrorBox message={ error } />;
	}
	if ( ! week ) {
		return <Spinner />;
	}
	return (
		<div className="sw-two-col">
			<section className="sw-card sw-form-card">
				<h3 className="sw-card__title">{ __( 'Business hours', 'slotwise' ) }</h3>
				<p className="sw-muted">{ __( 'Used by staff without their own hours and by services without staff. Add a second period for a lunch break.', 'slotwise' ) }</p>
				<WeekEditor week={ week } onChange={ setWeek } />
				<div>
					<Button
						busy={ busy }
						onClick={ () => {
							setBusy( true );
							put( '/admin/business-hours', { week } )
								.then( ( r ) => {
									setWeek( r.week );
									ctx.toast( __( 'Hours saved.', 'slotwise' ) );
								} )
								.catch( ( e ) => ctx.toast( errorMessage( e ), true ) )
								.finally( () => setBusy( false ) );
						} }
					>
						{ __( 'Save hours', 'slotwise' ) }
					</Button>
				</div>
			</section>
			<section className="sw-card sw-form-card">
				<h3 className="sw-card__title">{ __( 'Holidays and closures', 'slotwise' ) }</h3>
				<p className="sw-muted">{ __( 'Nothing can be booked on these days, for any service.', 'slotwise' ) }</p>
				<TimeOff list={ data.closures } owner={ {} } onChange={ () => reload( true ) } toast={ ctx.toast } today={ ctx.today } labels={ { empty: __( 'No closures planned.', 'slotwise' ), add: __( 'Add closure', 'slotwise' ), placeholder: __( 'Public holiday…', 'slotwise' ) } } />
			</section>
		</div>
	);
}

const FIELD_TYPES = () => [
	[ 'text', __( 'Short text', 'slotwise' ) ],
	[ 'textarea', __( 'Long text', 'slotwise' ) ],
	[ 'select', __( 'Choice list', 'slotwise' ) ],
	[ 'checkbox', __( 'Checkbox', 'slotwise' ) ],
	[ 'number', __( 'Number', 'slotwise' ) ],
	[ 'date', __( 'Date', 'slotwise' ) ],
];

function FormFields( { ctx } ) {
	const { error, s, setS, busy, save } = useSettings( ctx );
	if ( error ) {
		return <ErrorBox message={ error } />;
	}
	if ( ! s ) {
		return <Spinner />;
	}
	const fields = s.fields;
	const setFields = ( list ) => setS( { ...s, fields: list } );
	const update = ( i, patch ) => setFields( fields.map( ( f, j ) => ( j === i ? { ...f, ...patch } : f ) ) );
	const move = ( i, d ) => {
		const list = [ ...fields ];
		const [ x ] = list.splice( i, 1 );
		list.splice( i + d, 0, x );
		setFields( list );
	};
	return (
		<div className="sw-stack">
			<section className="sw-card sw-form-card">
				<p className="sw-muted">{ __( 'Name, email and phone are always asked. Add your own questions below; answers appear on the booking and in your email.', 'slotwise' ) }</p>
				{ ! fields.length && <p className="sw-empty">{ __( 'No extra questions.', 'slotwise' ) }</p> }
				<ol className="sw-field-list">
					{ fields.map( ( f, i ) => (
						<li key={ f.id || i } className="sw-field-row">
							<div className="sw-form-grid">
								<Field label={ __( 'Question', 'slotwise' ) }>{ ( id ) => <input id={ id } className="sw-input" required value={ f.label } onChange={ ( e ) => update( i, { label: e.target.value } ) } /> }</Field>
								<Field label={ __( 'Answer type', 'slotwise' ) }>
									{ ( id ) => (
										<select id={ id } className="sw-input" value={ f.type } onChange={ ( e ) => update( i, { type: e.target.value } ) }>
											{ FIELD_TYPES().map( ( [ k, l ] ) => (
												<option key={ k } value={ k }>
													{ l }
												</option>
											) ) }
										</select>
									) }
								</Field>
								<Field label={ __( 'Ask for', 'slotwise' ) }>
									{ ( id ) => (
										<select
											id={ id }
											className="sw-input"
											value={ f.services.length ? String( f.services[ 0 ] ) : '' }
											onChange={ ( e ) => update( i, { services: e.target.value ? [ Number( e.target.value ) ] : [] } ) }
										>
											<option value="">{ __( 'All services', 'slotwise' ) }</option>
											{ ctx.services.map( ( x ) => (
												<option key={ x.id } value={ x.id }>
													{ x.name }
												</option>
											) ) }
										</select>
									) }
								</Field>
							</div>
							{ f.type === 'select' && (
								<Field label={ __( 'Choices (one per line)', 'slotwise' ) }>
									{ ( id ) => <textarea id={ id } className="sw-input" rows="3" value={ Array.isArray( f.options ) ? f.options.join( '\n' ) : f.options } onChange={ ( e ) => update( i, { options: e.target.value.split( '\n' ) } ) } /> }
								</Field>
							) }
							<div className="sw-field-row__foot">
								<label className="sw-check">
									<input type="checkbox" checked={ f.required } onChange={ ( e ) => update( i, { required: e.target.checked } ) } /> { __( 'Required', 'slotwise' ) }
								</label>
								<span className="sw-row-actions">
									<button type="button" className="sw-link" disabled={ i === 0 } onClick={ () => move( i, -1 ) }>
										↑ { __( 'Up', 'slotwise' ) }
									</button>
									<button type="button" className="sw-link" disabled={ i === fields.length - 1 } onClick={ () => move( i, 1 ) }>
										↓ { __( 'Down', 'slotwise' ) }
									</button>
									<button type="button" className="sw-link sw-link--danger" onClick={ () => setFields( fields.filter( ( x, j ) => j !== i ) ) }>
										{ __( 'Remove', 'slotwise' ) }
									</button>
								</span>
							</div>
						</li>
					) ) }
				</ol>
				<div>
					<Button variant="secondary" onClick={ () => setFields( [ ...fields, { id: '', label: '', type: 'text', required: false, options: [], services: [] } ] ) }>
						+ { __( 'Add question', 'slotwise' ) }
					</Button>
				</div>
			</section>
			<div>
				<Button busy={ busy } onClick={ () => save( { fields } ) }>
					{ __( 'Save form', 'slotwise' ) }
				</Button>
			</div>
		</div>
	);
}

function Terms( { table, title, hint, withAddress, ctx } ) {
	const { data, error, reload } = useResource( '/admin/' + table );
	const [ form, setForm ] = useState( { name: '', address: '' } );
	const add = ( e ) => {
		e.preventDefault();
		post( '/admin/' + table, { ...form, position: ( data || [] ).length } )
			.then( () => {
				setForm( { name: '', address: '' } );
				reload( true );
				ctx.reloadMeta();
			} )
			.catch( ( err ) => ctx.toast( errorMessage( err ), true ) );
	};
	const rename = ( t, patch ) =>
		put( `/admin/${ table }/${ t.id }`, { ...t, ...patch } )
			.then( () => reload( true ) )
			.catch( ( err ) => ctx.toast( errorMessage( err ), true ) );
	const remove = ( t ) =>
		del( `/admin/${ table }/${ t.id }` )
			.then( () => {
				reload( true );
				ctx.reloadMeta();
			} )
			.catch( ( err ) => ctx.toast( errorMessage( err ), true ) );
	return (
		<section className="sw-card sw-form-card">
			<h3 className="sw-card__title">{ title }</h3>
			<p className="sw-muted">{ hint }</p>
			{ error && <ErrorBox message={ error } /> }
			{ data && (
				<ul className="sw-term-list">
					{ data.map( ( t ) => (
						<li key={ t.id }>
							<input className="sw-input" aria-label={ __( 'Name', 'slotwise' ) } defaultValue={ t.name } onBlur={ ( e ) => e.target.value !== t.name && rename( t, { name: e.target.value } ) } />
							{ withAddress && <input className="sw-input" aria-label={ __( 'Address', 'slotwise' ) } defaultValue={ t.address } placeholder={ __( 'Address', 'slotwise' ) } onBlur={ ( e ) => e.target.value !== t.address && rename( t, { address: e.target.value } ) } /> }
							<button type="button" className="sw-icon-button sw-icon-button--quiet" aria-label={ __( 'Delete', 'slotwise' ) } onClick={ () => remove( t ) }>
								×
							</button>
						</li>
					) ) }
				</ul>
			) }
			<form className="sw-inline-form" onSubmit={ add }>
				<input className="sw-input" required placeholder={ __( 'Name', 'slotwise' ) } aria-label={ __( 'Name', 'slotwise' ) } value={ form.name } onChange={ ( e ) => setForm( { ...form, name: e.target.value } ) } />
				{ withAddress && <input className="sw-input" placeholder={ __( 'Address', 'slotwise' ) } aria-label={ __( 'Address', 'slotwise' ) } value={ form.address } onChange={ ( e ) => setForm( { ...form, address: e.target.value } ) } /> }
				<Button type="submit" variant="secondary">
					{ __( 'Add', 'slotwise' ) }
				</Button>
			</form>
		</section>
	);
}

function Embed( { ctx } ) {
	const codes = [
		[ '[slotwise]', __( 'All services', 'slotwise' ) ],
		[ '[slotwise category="1"]', __( 'One category', 'slotwise' ) ],
		[ '[slotwise service="3"]', __( 'One service, starting at the calendar', 'slotwise' ) ],
		[ '[slotwise staff="2"]', __( 'One staff member', 'slotwise' ) ],
		[ '[slotwise_account]', __( 'The customer’s own bookings (My bookings page)', 'slotwise' ) ],
	];
	return (
		<section className="sw-card sw-form-card">
			<h3 className="sw-card__title">{ __( 'Your booking page', 'slotwise' ) }</h3>
			<p>
				<a href={ ctx.config.bookingPage } target="_blank" rel="noreferrer">
					{ ctx.config.bookingPage }
				</a>
			</p>
			<p className="sw-muted">{ __( 'Put the booking form on any page with the Slotwise block or a shortcode. IDs are shown in the address bar when you edit a service, category or staff member.', 'slotwise' ) }</p>
			<table className="sw-table sw-table--plain">
				<tbody>
					{ codes.map( ( [ c, l ] ) => (
						<tr key={ c }>
							<td>
								<code>{ c }</code>
							</td>
							<td>{ l }</td>
						</tr>
					) ) }
				</tbody>
			</table>
		</section>
	);
}
