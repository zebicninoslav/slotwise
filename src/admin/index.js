/**
 * Slotwise admin app.
 */
import { createRoot, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { get } from '../shared/api';
import { setup } from '../shared/format';
import { useToast, Spinner } from '../shared/ui';
import Dashboard from './Dashboard';
import Calendar from './Calendar';
import Bookings from './Bookings';
import Customers from './Customers';
import Settings from './Settings';
import Pricing from './Pricing';
import Waitlist from './Waitlist';
import { ServiceList, ServiceEditor } from './Services';
import { StaffList, StaffEditor } from './Staff';
import { BookingDrawer, NewBooking } from './BookingForms';
import './style.css';

/** "#/bookings?status=pending" => { parts: [ 'bookings' ], query: { status: 'pending' } } */
function readHash() {
	const raw = window.location.hash.replace( /^#\/?/, '' );
	const [ path, qs ] = raw.split( '?' );
	return { parts: path.split( '/' ).filter( Boolean ), query: Object.fromEntries( new URLSearchParams( qs || '' ) ) };
}

function useHash() {
	const [ route, setRoute ] = useState( readHash );
	useEffect( () => {
		const on = () => {
			setRoute( readHash() );
		};
		window.addEventListener( 'hashchange', on );
		return () => window.removeEventListener( 'hashchange', on );
	}, [] );
	const setQuery = ( q ) => {
		const qs = new URLSearchParams( Object.entries( q ).filter( ( [ , v ] ) => v !== '' && v !== undefined && v !== null && v !== 0 && v !== '0' ) ).toString();
		window.location.hash = '#/' + route.parts.join( '/' ) + ( qs ? '?' + qs : '' );
	};
	return [ route, setQuery ];
}

function App( { config } ) {
	const [ route, setQuery ] = useHash();
	const [ toastNode, toast ] = useToast();
	const [ meta, setMeta ] = useState( null );
	const [ drawer, setDrawer ] = useState( null );
	const [ creating, setCreating ] = useState( null );
	const onBookingsChanged = useRef( () => {} );

	const reloadMeta = () => get( '/admin/services' ).then( setMeta );
	useEffect( () => {
		reloadMeta();
	}, [] );

	const [ section, a, b ] = route.parts;
	const ctx = {
		config,
		today: config.today,
		services: meta ? meta.services : [],
		staff: meta ? meta.staff.filter( ( p ) => p.status === 'active' ) : [],
		toast,
		reloadMeta,
		onBookingsChanged,
		openBooking: ( id ) => setDrawer( id ),
		newBooking: ( preset = {} ) => setCreating( preset ),
	};

	// Moving to another section closes an open booking.
	useEffect( () => {
		setDrawer( null );
		setCreating( null );
	}, [ section ] );

	// Deep link: #/bookings/12 opens that booking.
	useEffect( () => {
		if ( section === 'bookings' && a && /^\d+$/.test( a ) ) {
			setDrawer( Number( a ) );
		}
	}, [ section, a ] );

	const nav = [
		[ '', __( 'Dashboard', 'slotwise' ) ],
		[ 'calendar', __( 'Calendar', 'slotwise' ) ],
		[ 'bookings', __( 'Bookings', 'slotwise' ) ],
		[ 'services', __( 'Services', 'slotwise' ) ],
		[ 'staff', __( 'Staff', 'slotwise' ) ],
		[ 'pricing', __( 'Pricing', 'slotwise' ) ],
		[ 'customers', __( 'Customers', 'slotwise' ) ],
		[ 'waitlist', __( 'Waiting list', 'slotwise' ) ],
		[ 'settings', __( 'Settings', 'slotwise' ) ],
	];

	let screen;
	if ( ! meta ) {
		screen = <Spinner />;
	} else if ( section === 'calendar' ) {
		screen = <Calendar view={ a } date={ b } ctx={ ctx } query={ route.query } setQuery={ setQuery } />;
	} else if ( section === 'bookings' ) {
		screen = <Bookings query={ route.query } setQuery={ setQuery } ctx={ ctx } />;
	} else if ( section === 'services' && a ) {
		screen = <ServiceEditor key={ a + ( b || '' ) } id={ a } type={ b } ctx={ ctx } />;
	} else if ( section === 'services' ) {
		screen = <ServiceList ctx={ ctx } />;
	} else if ( section === 'staff' && a ) {
		screen = <StaffEditor key={ a } id={ a } ctx={ ctx } />;
	} else if ( section === 'staff' ) {
		screen = <StaffList ctx={ ctx } />;
	} else if ( section === 'pricing' ) {
		screen = <Pricing tab={ a } ctx={ ctx } />;
	} else if ( section === 'waitlist' ) {
		screen = <Waitlist ctx={ ctx } />;
	} else if ( section === 'customers' ) {
		screen = <Customers ctx={ ctx } />;
	} else if ( section === 'settings' ) {
		screen = <Settings tab={ a } ctx={ ctx } />;
	} else {
		screen = <Dashboard ctx={ ctx } />;
	}

	return (
		<div className="sw-admin">
			<header className="sw-admin__bar">
				<a className="sw-admin__brand" href="#/">
					<span className="sw-admin__mark" aria-hidden="true">
						S
					</span>
					Slotwise
				</a>
				<nav className="sw-admin__nav" aria-label={ __( 'Slotwise sections', 'slotwise' ) }>
					{ nav.map( ( [ k, l ] ) => (
						<a key={ k } href={ '#/' + k } aria-current={ ( section || '' ) === k ? 'page' : undefined }>
							{ l }
						</a>
					) ) }
				</nav>
				<a className="sw-admin__view" href={ config.bookingPage } target="_blank" rel="noreferrer">
					{ __( 'Booking page', 'slotwise' ) } ↗
				</a>
			</header>
			<main className="sw-admin__main">{ screen }</main>
			{ drawer && meta && (
				<BookingDrawer
					id={ drawer }
					services={ meta.services }
					staff={ meta.staff }
					today={ config.today }
					toast={ toast }
					onClose={ () => {
						setDrawer( null );
						if ( section === 'bookings' && a ) {
							window.location.hash = '#/bookings';
						}
					} }
					onChanged={ () => onBookingsChanged.current() }
				/>
			) }
			{ creating && meta && (
				<NewBooking
					services={ meta.services }
					staff={ meta.staff.filter( ( p ) => p.status === 'active' ) }
					preset={ creating }
					today={ config.today }
					onClose={ () => setCreating( null ) }
					onSaved={ ( bk ) => {
						setCreating( null );
						toast( __( 'Booking saved.', 'slotwise' ) );
						onBookingsChanged.current();
						setDrawer( bk.id );
					} }
				/>
			) }
			{ toastNode }
		</div>
	);
}

document.querySelectorAll( '.sw-admin-root' ).forEach( ( el ) => {
	const config = JSON.parse( el.dataset.config || '{}' );
	setup( config );
	createRoot( el ).render( <App config={ config } /> );
} );
