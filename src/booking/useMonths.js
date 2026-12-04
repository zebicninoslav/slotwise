import { useEffect, useRef, useState } from '@wordpress/element';
import { get, errorMessage } from '../shared/api';

/**
 * Loads /availability month by month and keeps what it loaded, so moving
 * between months is instant and ranges can span months.
 *
 * @param {Object} query service, staff, quantity.
 * @param {string} month Y-m to load.
 * @return {Object} { days, all, error, retry, reset }
 */
export default function useMonths( query, month ) {
	const [ cache, setCache ] = useState( {} );
	const [ error, setError ] = useState( '' );
	const base = JSON.stringify( query );
	const key = base + '|' + month;
	const pending = useRef( {} );

	const load = ( m ) => {
		const k = base + '|' + m;
		if ( pending.current[ k ] ) {
			return;
		}
		pending.current[ k ] = true;
		setError( '' );
		get( '/availability', { ...query, month: m } )
			.then( ( res ) => setCache( ( c ) => ( { ...c, [ k ]: res.days } ) ) )
			.catch( ( e ) => {
				delete pending.current[ k ];
				setError( errorMessage( e ) );
			} );
	};

	useEffect( () => {
		if ( ! cache[ key ] ) {
			load( month );
		}
	}, [ key ] );

	// Every loaded day for this query, across months.
	const all = {};
	Object.keys( cache ).forEach( ( k ) => {
		if ( k.startsWith( base + '|' ) ) {
			cache[ k ].forEach( ( d ) => {
				all[ d.date ] = d;
			} );
		}
	} );

	return {
		days: cache[ key ] || null,
		all,
		error,
		retry: () => load( month ),
		reset: () => {
			pending.current = {};
			setCache( {} );
		},
	};
}
