/**
 * Order Delivery Date Lite – React Admin SPA entry point.
 *
 * Configures the apiFetch nonce middleware (using the same ordddAdminData
 * variable as the Pro plugin) and mounts the App into the DOM.
 */

import { render } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import App from './App';
import { hasReservedQueryKey } from './utils/rest-path';
import './admin.scss';

// Configure global nonce middleware once. ordddAdminData is injected by
// ORDDD_Lite_Admin_Scripts::enqueue() via wp_localize_script.
if ( window.ordddAdminData && window.ordddAdminData.nonce ) {
	apiFetch.use( apiFetch.createNonceMiddleware( window.ordddAdminData.nonce ) );
}

// Defense in depth: refuse any request whose path tries to carry WordPress
// routing/method-override params (rest_route, _method). Registered last so it
// runs first, before the nonce is attached.
apiFetch.use( ( options, next ) => {
	if ( hasReservedQueryKey( options && options.path ) ) {
		return Promise.reject( {
			code: 'orddd_invalid_request_path',
			message: 'Invalid request path.',
		} );
	}
	return next( options );
} );

const root = document.getElementById( 'order-delivery-date-for-woocommerce' );
if ( root ) {
	render( <App />, root );
}
