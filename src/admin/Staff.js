import { useEffect, useState } from '@wordpress/element';
import { __, sprintf, _n } from '@wordpress/i18n';
import { useResource, go } from '../shared/hooks';
import { get, post, put, del, errorMessage } from '../shared/api';
import { time } from '../shared/format';
import { Button, Field, Spinner, ErrorBox, Dialog } from '../shared/ui';
import { PageHead, Toggle, ImagePicker, Avatar, TypeBadge, WEEKDAYS } from './common';
import { WeekEditor, TimeOff } from './Hours';

const summary = ( week ) => {
	const days = WEEKDAYS().filter( ( [ d ] ) => week[ d ] && week[ d ].length );
	if ( ! days.length ) {
		return __( 'No working days', 'slotwise' );
	}
	return days.map( ( [ d, l ] ) => `${ l.slice( 0, 3 ) } ${ week[ d ].map( ( r ) => `${ time( r[ 0 ] ) }–${ time( r[ 1 ] ) }` ).join( ', ' ) }` ).join( ' · ' );
};

export function StaffList( { ctx } ) {
	const { data, error, reload } = useResource( '/admin/staff' );
	if ( error ) {
		return <ErrorBox message={ error } onRetry={ () => reload() } />;
	}
	if ( ! data ) {
		return <Spinner />;
	}
	return (
		<div className="sw-stack">
			<PageHead title={ __( 'Staff', 'slotwise' ) } subtitle={ __( 'People customers can book, with their hours and time off.', 'slotwise' ) }>
				<Button onClick={ () => go( 'staff/new' ) }>+ { __( 'Add staff member', 'slotwise' ) }</Button>
			</PageHead>
			{ ! data.length && (
				<div className="sw-empty sw-card">
					<p>{ __( 'Working alone? You can skip this: services without staff use your business hours.', 'slotwise' ) }</p>
					<Button onClick={ () => go( 'staff/new' ) }>{ __( 'Add staff member', 'slotwise' ) }</Button>
				</div>
			) }
			<div className="sw-staff-grid">
				{ data.map( ( p ) => (
					<a key={ p.id } className={ `sw-staff-card ${ p.status !== 'active' ? 'is-hidden' : '' }` } href={ '#/staff/' + p.id }>
						<Avatar person={ p } size={ 48 } />
						<span>
							<strong>{ p.name }</strong>
							<span className="sw-muted sw-block">{ p.email || p.phone || '—' }</span>
							<span className="sw-muted sw-block">
								{ sprintf( _n( '%d service', '%d services', p.services.length, 'slotwise' ), p.services.length ) }
								{ p.status !== 'active' && ' · ' + __( 'inactive', 'slotwise' ) }
							</span>
						</span>
					</a>
				) ) }
			</div>
		</div>
	);
}

export function StaffEditor( { id, ctx } ) {
	const isNew = id === 'new';
	const [ p, setP ] = useState( null );
	const [ services, setServices ] = useState( [] );
	const [ business, setBusiness ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ confirmDelete, setConfirmDelete ] = useState( false );

	const load = () =>
		Promise.all( [ isNew ? null : get( '/admin/staff/' + id ), get( '/admin/services' ), get( '/admin/business-hours' ) ] )
			.then( ( [ staff, svc, hours ] ) => {
				setServices( svc.services.filter( ( s ) => s.type === 'appointment' ) );
				setBusiness( hours.week );
				setP( staff || { name: '', email: '', phone: '', color: '#0ea5e9', imageId: 0, image: '', bio: '', status: 'active', services: svc.services.filter( ( s ) => s.type === 'appointment' ).map( ( s ) => s.id ), ownHours: false, schedule: hours.week, timeOff: [] } );
			} )
			.catch( ( e ) => setError( errorMessage( e ) ) );
	useEffect( () => {
		load();
	}, [ id ] );

	if ( error && ! p ) {
		return <ErrorBox message={ error } />;
	}
	if ( ! p ) {
		return <Spinner />;
	}
	const set = ( patch ) => setP( { ...p, ...patch } );
	const save = () => {
		setBusy( true );
		setError( '' );
		const body = { ...p };
		delete body.timeOff;
		( isNew ? post( '/admin/staff', body ) : put( '/admin/staff/' + p.id, body ) )
			.then( ( saved ) => {
				ctx.toast( __( 'Saved.', 'slotwise' ) );
				ctx.reloadMeta();
				isNew ? go( 'staff/' + saved.id ) : setP( saved );
			} )
			.catch( ( err ) => setError( errorMessage( err ) ) )
			.finally( () => setBusy( false ) );
	};
	const remove = () =>
		del( '/admin/staff/' + p.id )
			.then( ( r ) => {
				ctx.toast( r.deleted ? __( 'Removed.', 'slotwise' ) : __( 'This person has bookings, so they were set inactive instead.', 'slotwise' ) );
				ctx.reloadMeta();
				go( 'staff' );
			} )
			.catch( ( err ) => ctx.toast( errorMessage( err ), true ) );

	return (
		<div className="sw-stack">
			<a className="sw-back-link" href="#/staff">
				← { __( 'Staff', 'slotwise' ) }
			</a>
			<PageHead title={ isNew ? __( 'New staff member', 'slotwise' ) : p.name }>
				{ ! isNew && (
					<Button variant="danger" onClick={ () => setConfirmDelete( true ) }>
						{ __( 'Remove', 'slotwise' ) }
					</Button>
				) }
				<Button onClick={ save } busy={ busy }>
					{ isNew ? __( 'Add staff member', 'slotwise' ) : __( 'Save changes', 'slotwise' ) }
				</Button>
			</PageHead>
			{ error && <ErrorBox message={ error } /> }
			<div className="sw-two-col">
				<div className="sw-stack">
					<section className="sw-card sw-form-card">
						<h3 className="sw-card__title">{ __( 'Profile', 'slotwise' ) }</h3>
						<div className="sw-form-grid">
							<Field label={ __( 'Name', 'slotwise' ) }>{ ( fid ) => <input id={ fid } className="sw-input" required value={ p.name } onChange={ ( e ) => set( { name: e.target.value } ) } /> }</Field>
							<Field label={ __( 'Colour', 'slotwise' ) }>{ ( fid ) => <input id={ fid } className="sw-input sw-input--color" type="color" value={ p.color } onChange={ ( e ) => set( { color: e.target.value } ) } /> }</Field>
							<Field label={ __( 'Email', 'slotwise' ) } hint={ __( 'Gets an email for each new booking.', 'slotwise' ) }>{ ( fid ) => <input id={ fid } className="sw-input" type="email" value={ p.email } onChange={ ( e ) => set( { email: e.target.value } ) } /> }</Field>
							<Field label={ __( 'Phone', 'slotwise' ) }>{ ( fid ) => <input id={ fid } className="sw-input" type="tel" value={ p.phone } onChange={ ( e ) => set( { phone: e.target.value } ) } /> }</Field>
						</div>
						<Field label={ __( 'Short bio', 'slotwise' ) } hint={ __( 'Shown when customers choose who they want.', 'slotwise' ) }>{ ( fid ) => <input id={ fid } className="sw-input" value={ p.bio } onChange={ ( e ) => set( { bio: e.target.value } ) } /> }</Field>
						<Field label={ __( 'Photo', 'slotwise' ) }>{ () => <ImagePicker imageId={ p.imageId } image={ p.image } onChange={ ( v ) => set( { imageId: v } ) } /> }</Field>
						<Toggle checked={ p.status === 'active' } onChange={ ( on ) => set( { status: on ? 'active' : 'inactive' } ) } label={ __( 'Active', 'slotwise' ) } hint={ __( 'Inactive people can not be booked.', 'slotwise' ) } />
					</section>
					<section className="sw-card sw-form-card">
						<h3 className="sw-card__title">{ __( 'Services', 'slotwise' ) }</h3>
						{ ! services.length && <p className="sw-muted">{ __( 'No appointment services yet.', 'slotwise' ) }</p> }
						<div className="sw-pick-list">
							{ services.map( ( s ) => (
								<label key={ s.id } className="sw-pick">
									<input type="checkbox" checked={ p.services.includes( s.id ) } onChange={ ( e ) => set( { services: e.target.checked ? [ ...p.services, s.id ] : p.services.filter( ( x ) => x !== s.id ) } ) } />
									<span className="sw-dot" style={ { background: s.color } } />
									<span>{ s.name }</span>
								</label>
							) ) }
						</div>
					</section>
				</div>
				<div className="sw-stack">
					<section className="sw-card sw-form-card">
						<h3 className="sw-card__title">{ __( 'Working hours', 'slotwise' ) }</h3>
						<Toggle
							checked={ p.ownHours }
							onChange={ ( on ) => set( { ownHours: on, schedule: on ? p.schedule : business } ) }
							label={ __( 'Own working hours', 'slotwise' ) }
							hint={ p.ownHours ? '' : sprintf( __( 'Uses business hours: %s', 'slotwise' ), summary( business ) ) }
						/>
						{ p.ownHours && <WeekEditor week={ p.schedule || {} } onChange={ ( w ) => set( { schedule: w } ) } /> }
					</section>
					{ ! isNew && (
						<section className="sw-card sw-form-card">
							<h3 className="sw-card__title">{ __( 'Time off', 'slotwise' ) }</h3>
							<TimeOff list={ p.timeOff } owner={ { staffId: p.id } } onChange={ () => get( '/admin/staff/' + p.id ).then( ( x ) => set( { timeOff: x.timeOff } ) ) } toast={ ctx.toast } today={ ctx.today } />
						</section>
					) }
				</div>
			</div>
			{ confirmDelete && (
				<Dialog
					title={ sprintf( __( 'Remove %s?', 'slotwise' ), p.name ) }
					onClose={ () => setConfirmDelete( false ) }
					footer={
						<>
							<Button variant="secondary" onClick={ () => setConfirmDelete( false ) }>
								{ __( 'Keep', 'slotwise' ) }
							</Button>
							<Button variant="danger" onClick={ remove }>
								{ __( 'Remove', 'slotwise' ) }
							</Button>
						</>
					}
				>
					<p>{ __( 'People with bookings are set inactive instead, so past bookings keep their name.', 'slotwise' ) }</p>
				</Dialog>
			) }
		</div>
	);
}
