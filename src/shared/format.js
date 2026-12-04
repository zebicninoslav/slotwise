/**
 * Formatting. Dates are plain "Y-m-d" strings in the site's time zone and are
 * never shifted by the browser.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

const cfg = { locale: 'en-US', currency: 'EUR', timeFormat: '24', weekStart: 1 };

export function setup( c ) {
	Object.keys( cfg ).forEach( ( k ) => {
		if ( c && c[ k ] !== undefined && c[ k ] !== null && c[ k ] !== '' ) {
			cfg[ k ] = c[ k ];
		}
	} );
}
export const config = () => cfg;

const safe = ( fn, fallback ) => {
	try {
		return fn();
	} catch ( e ) {
		return fallback;
	}
};

export const money = ( n, cur ) =>
	safe(
		() =>
			new Intl.NumberFormat( cfg.locale, { style: 'currency', currency: cur || cfg.currency, maximumFractionDigits: Number( n ) % 1 ? 2 : 0 } ).format( n ),
		`${ n } ${ cur || cfg.currency }`
	);

export const parse = ( ymd ) => new Date( ymd + 'T12:00:00Z' );
export const ymd = ( d ) => d.toISOString().slice( 0, 10 );

export const addDays = ( date, n ) => {
	const d = parse( date );
	d.setUTCDate( d.getUTCDate() + n );
	return ymd( d );
};

export const nights = ( a, b ) => Math.round( ( parse( b ) - parse( a ) ) / 864e5 );

export const formatDate = ( value, opts ) =>
	safe(
		() =>
			new Intl.DateTimeFormat( cfg.locale, { timeZone: 'UTC', ...( opts || { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' } ) } ).format( parse( value ) ),
		value
	);

export const longDate = ( value ) => formatDate( value, { weekday: 'long', day: 'numeric', month: 'long' } );

export const monthLabel = ( month ) => formatDate( month + '-01', { month: 'long', year: 'numeric' } );

export const addMonths = ( month, n ) => {
	const d = parse( month + '-01' );
	d.setUTCMonth( d.getUTCMonth() + n );
	return ymd( d ).slice( 0, 7 );
};

/** "14:30" in the site's chosen 12/24 hour style. */
export function time( hm ) {
	if ( ! hm || cfg.timeFormat !== '12' ) {
		return hm;
	}
	const [ h, m ] = hm.split( ':' ).map( Number );
	return `${ ( ( h + 11 ) % 12 ) + 1 }:${ String( m ).padStart( 2, '0' ) } ${ h < 12 ? 'AM' : 'PM' }`;
}

/** Weekday labels in calendar order. */
export function weekdays() {
	// 2024-01-01 was a Monday.
	const days = [ 1, 2, 3, 4, 5, 6, 7 ].map( ( i ) => formatDate( `2024-01-0${ i }`, { weekday: 'short' } ) );
	return Number( cfg.weekStart ) === 0 ? [ days[ 6 ], ...days.slice( 0, 6 ) ] : days;
}

/** Empty cells before the 1st of the month. */
export function leadingBlanks( month ) {
	const dow = parse( month + '-01' ).getUTCDay(); // 0 = Sunday
	return Number( cfg.weekStart ) === 0 ? dow : ( dow + 6 ) % 7;
}

export const daysInMonth = ( month ) => new Date( Date.UTC( +month.slice( 0, 4 ), +month.slice( 5 ), 0 ) ).getUTCDate();

/** "1 h 30 min". */
export function duration( min ) {
	const h = Math.floor( min / 60 );
	const m = min % 60;
	if ( ! h ) {
		return sprintf( __( '%d min', 'slotwise' ), m );
	}
	return m ? sprintf( __( '%1$d h %2$d min', 'slotwise' ), h, m ) : sprintf( __( '%d h', 'slotwise' ), h );
}

export const priceLabel = ( svc ) => {
	const p = money( svc.price );
	switch ( svc.priceUnit ) {
		case 'person':
			return sprintf( __( '%s / person', 'slotwise' ), p );
		case 'night':
			return svc.rental && svc.rental.unit === 'day' ? sprintf( __( '%s / day', 'slotwise' ), p ) : sprintf( __( '%s / night', 'slotwise' ), p );
		default:
			return p;
	}
};

export const nightsLabel = ( n, unit ) =>
	unit === 'day'
		? sprintf( _n( '%d day', '%d days', n, 'slotwise' ), n )
		: sprintf( _n( '%d night', '%d nights', n, 'slotwise' ), n );

export const initials = ( name ) =>
	( name || '?' )
		.split( /\s+/ )
		.map( ( w ) => w[ 0 ] )
		.slice( 0, 2 )
		.join( '' )
		.toUpperCase();
