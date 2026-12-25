/**
 * Oonak Armenian Payments — EMV 3-D Secure v2 Browser Metadata Collector.
 *
 * Collects standard EMV 3DS v2 browser parameters (screen dimensions, color
 * depth, timezone offset, language) and attaches them to classic checkout
 * forms so card-acquiring gateways (such as ACBA WAY4 M_INFO) can improve
 * frictionless authentication rates.
 */
( function () {
	'use strict';

	function collectBrowserInfo() {
		var javaEnabled = false;
		try {
			javaEnabled = typeof navigator.javaEnabled === 'function'
				? Boolean( navigator.javaEnabled() )
				: false;
		} catch ( e ) {
			javaEnabled = false;
		}

		return JSON.stringify( {
			browserLanguage: navigator.language || navigator.userLanguage || 'en-US',
			browserColorDepth: ( window.screen && window.screen.colorDepth )
				? String( window.screen.colorDepth )
				: '24',
			browserScreenHeight: ( window.screen && window.screen.height )
				? String( window.screen.height )
				: '1080',
			browserScreenWidth: ( window.screen && window.screen.width )
				? String( window.screen.width )
				: '1920',
			browserTZ: String( new Date().getTimezoneOffset() ),
			browserJavaEnabled: javaEnabled,
			browserJavascriptEnabled: true,
		} );
	}

	function injectMetadataField() {
		var forms = document.querySelectorAll( 'form.checkout, form#order_review' );
		if ( ! forms || ! forms.length ) {
			return;
		}

		var payload = collectBrowserInfo();

		for ( var i = 0; i < forms.length; i++ ) {
			var form  = forms[ i ];
			var input = form.querySelector( 'input[name="oonak_ap_3ds"]' );

			if ( ! input ) {
				input      = document.createElement( 'input' );
				input.type = 'hidden';
				input.name = 'oonak_ap_3ds';
				form.appendChild( input );
			}

			input.value = payload;
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', injectMetadataField );
	} else {
		injectMetadataField();
	}

	if ( typeof window.jQuery !== 'undefined' ) {
		window.jQuery( document.body ).on( 'updated_checkout', injectMetadataField );
	}
}() );
