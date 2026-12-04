/**
 * apiFetch wrapper for the drina-tours/v1 routes.
 */
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { __ } from '@wordpress/i18n';

const base = '/slotwise/v1';

export const get = ( path, query ) => apiFetch( { path: addQueryArgs( base + path, query || {} ) } );
export const send = ( method, path, data ) => apiFetch( { path: base + path, method, data } );
export const post = ( path, data ) => send( 'POST', path, data );
export const put = ( path, data ) => send( 'PUT', path, data );
export const del = ( path ) => send( 'DELETE', path );

export function errorMessage( error ) {
	return ( error && error.message ) || __( 'Something went wrong. Please try again.', 'slotwise' );
}
