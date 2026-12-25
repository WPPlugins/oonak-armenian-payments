/**
 * Oonak Armenian Payments — Hosted Form-POST Auto-Submit Helper.
 *
 * Automatically submits the signed bank/wallet checkout form rendered on
 * the WooCommerce order-pay receipt page.
 */
( function () {
	'use strict';

	function submitGatewayForm() {
		var form = document.getElementById( 'oonak-ap-gateway-form' );
		if ( form ) {
			form.submit();
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', submitGatewayForm );
	} else {
		submitGatewayForm();
	}
}() );
