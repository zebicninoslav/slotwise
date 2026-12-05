import { useState, useEffect, useCallback, useRef } from '@wordpress/element';
import { get, errorMessage } from './api';

/** Hash route split into parts: "#/day/2027-05-01" => [ 'day', '2027-05-01' ]. */
export function useRoute( fallback ) {
	const read = () => ( window.location.hash.replace( /^#\/?/, '' ) || fallback ).split( '/' ).filter( Boolean );
	const [ route, setRoute ] = useState( read );
	useEffect( () => {
		const on = () => setRoute( read() );
		window.addEventListener( 'hashchange', on );
		return () => window.removeEventListener( 'hashchange', on );
	}, [] );
	return route;
}

export const go = ( path ) => {
	window.location.hash = '#/' + path;
};

/** GET with stale-answer protection and quiet reloads. */
export function useResource( path, query ) {
	const [ state, setState ] = useState( { data: null, error: '', loading: true } );
	const key = path + JSON.stringify( query || {} );
	const latest = useRef( 0 );
	const load = useCallback(
		( quiet ) => {
			const ticket = ++latest.current;
			if ( ! quiet ) {
				setState( ( s ) => ( { ...s, loading: true, error: '' } ) );
			}
			return get( path, query )
				.then( ( data ) => ticket === latest.current && setState( { data, error: '', loading: false } ) )
				.catch( ( e ) => ticket === latest.current && setState( ( s ) => ( { ...s, error: errorMessage( e ), loading: false } ) ) );
		},
		[ key ]
	);
	useEffect( () => {
		load();
	}, [ load ] );
	const setData = useCallback( ( data ) => setState( ( s ) => ( { ...s, data } ) ), [] );
	return { ...state, reload: load, setData };
}
