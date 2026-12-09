/**
 * Helpers for building safe REST paths from untrusted values
 * (hash-route params, query strings, etc.).
 */

/**
 * Schedule ids accepted by the admin SPA: 'new', '0' (default schedule),
 * or a positive integer. Anything else (e.g. "1?rest_route=...") is rejected.
 *
 * @param {*} id Raw route param.
 * @return {boolean}
 */
export function isValidScheduleId( id ) {
	return typeof id === 'string' && /^(?:new|0|[1-9][0-9]*)$/.test( id );
}

/**
 * Query keys that WordPress core treats specially and that this app never sends.
 * A path carrying any of them could redirect the request to another route
 * or change its HTTP method.
 */
const RESERVED_QUERY_KEYS = [ 'rest_route', '_method', '_wpnonce' ];

/**
 * Whether an apiFetch path tries to smuggle in reserved query params.
 *
 * @param {string} path apiFetch path option.
 * @return {boolean}
 */
export function hasReservedQueryKey( path ) {
	if ( typeof path !== 'string' ) {
		return false;
	}
	const qIndex = path.indexOf( '?' );
	if ( qIndex === -1 ) {
		return false;
	}
	const keys = path
		.slice( qIndex + 1 )
		.split( '&' )
		.map( ( pair ) => {
			const raw = pair.split( '=' )[ 0 ];
			try {
				return decodeURIComponent( raw ).toLowerCase();
			} catch ( e ) {
				return raw.toLowerCase();
			}
		} );
	return keys.some( ( k ) => RESERVED_QUERY_KEYS.includes( k ) );
}
