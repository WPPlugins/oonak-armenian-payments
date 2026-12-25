/**
 * Oonak Armenian Payments — Admin Hub & Order Metabox Scripts.
 */
( function () {
	'use strict';

	var cfg  = window.oonakApAdmin || {};
	var i18n = cfg.i18n || {};

	/**
	 * Send a nonce-authenticated POST request to admin-ajax.php.
	 *
	 * @param {string} action WordPress AJAX action name.
	 * @param {Object} params Additional request parameters.
	 * @return {Promise<Object>} Parsed JSON response.
	 */
	function postAjax( action, params ) {
		var body = new URLSearchParams();
		body.append( 'action', action );
		body.append( 'nonce', cfg.nonce || '' );

		Object.keys( params || {} ).forEach( function ( key ) {
			if ( undefined !== params[ key ] && null !== params[ key ] ) {
				body.append( key, String( params[ key ] ) );
			}
		} );

		return fetch( cfg.ajaxUrl || window.ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
			},
			body: body.toString(),
		} ).then( function ( response ) {
			return response.json();
		} );
	}

	document.addEventListener( 'click', function ( ev ) {
		// 1. Pre-authorization capture button in the Order Metabox.
		var capBtn = ev.target.closest( '.oonak-ap-capture-btn' );
		if ( capBtn ) {
			ev.preventDefault();
			var orderId = capBtn.getAttribute( 'data-order-id' );
			if (
				! orderId ||
				! window.confirm(
					i18n.captureConfirm ||
						'Capture this pre-authorized payment now?'
				)
			) {
				return;
			}

			var statusEl = capBtn.parentNode.querySelector( '.oonak-ap-capture-status' );
			capBtn.disabled = true;

			if ( statusEl ) {
				statusEl.className   = 'oonak-ap-capture-status is-loading';
				statusEl.textContent = i18n.capturing || 'Capturing…';
			}

			postAjax( 'oonak_ap_capture_order', { order_id: orderId } )
				.then( function ( res ) {
					if ( res && res.success ) {
						if ( statusEl ) {
							statusEl.className   = 'oonak-ap-capture-status is-success';
							statusEl.textContent = ( res.data && res.data.message ) ? res.data.message : 'Captured!';
						}
						window.setTimeout( function () {
							window.location.reload();
						}, 900 );
					} else {
						capBtn.disabled = false;
						if ( statusEl ) {
							statusEl.className   = 'oonak-ap-capture-status is-error';
							statusEl.textContent = ( res && res.data && res.data.message )
								? res.data.message
								: ( i18n.errorGeneric || 'Capture failed.' );
						}
					}
				} )
				.catch( function () {
					capBtn.disabled = false;
					if ( statusEl ) {
						statusEl.className   = 'oonak-ap-capture-status is-error';
						statusEl.textContent = i18n.errorGeneric || 'Request failed.';
					}
				} );
			return;
		}

		// 2. Live payment status check button in the Order Metabox.
		var statusBtn = ev.target.closest( '.oonak-ap-status-btn' );
		if ( statusBtn ) {
			ev.preventDefault();
			var statusOrderId = statusBtn.getAttribute( 'data-order-id' );
			if ( ! statusOrderId ) {
				return;
			}

			var resultEl = statusBtn.parentNode.querySelector( '.oonak-ap-status-result' );
			statusBtn.disabled = true;

			if ( resultEl ) {
				resultEl.className   = 'oonak-ap-status-result is-loading';
				resultEl.textContent = i18n.checkingStatus || 'Checking status…';
			}

			postAjax( 'oonak_ap_check_status', { order_id: statusOrderId } )
				.then( function ( res ) {
					statusBtn.disabled = false;
					if ( res && res.success ) {
						if ( resultEl ) {
							resultEl.className   = 'oonak-ap-status-result is-success';
							resultEl.textContent = ( res.data && res.data.message ) ? res.data.message : 'Updated!';
						}
						window.setTimeout( function () {
							window.location.reload();
						}, 1000 );
					} else if ( resultEl ) {
						resultEl.className   = 'oonak-ap-status-result is-error';
						resultEl.textContent = ( res && res.data && res.data.message )
							? res.data.message
							: ( i18n.errorGeneric || 'Status check failed.' );
					}
				} )
				.catch( function () {
					statusBtn.disabled = false;
					if ( resultEl ) {
						resultEl.className   = 'oonak-ap-status-result is-error';
						resultEl.textContent = i18n.errorGeneric || 'Request failed.';
					}
				} );
			return;
		}

		// 3. Outbound server IP detector button on the Diagnostics tab.
		var ipBtn = ev.target.closest( '#oonak-ap-check-ip-btn' );
		if ( ipBtn ) {
			ev.preventDefault();
			var ipResult = document.getElementById( 'oonak-ap-ip-result' );
			ipBtn.disabled = true;

			if ( ipResult ) {
				ipResult.className   = 'oonak-ap-ip-result is-loading';
				ipResult.textContent = i18n.checkingIp || 'Checking…';
			}

			postAjax( 'oonak_ap_check_outbound_ip', {} )
				.then( function ( res ) {
					ipBtn.disabled = false;
					if ( res && res.success && res.data && res.data.ip && ipResult ) {
						ipResult.className = 'oonak-ap-ip-result is-success';
						ipResult.innerHTML = '';

						var codeEl = document.createElement( 'code' );
						codeEl.textContent = res.data.ip;
						ipResult.appendChild( codeEl );

						if ( res.data.source ) {
							var srcEl = document.createElement( 'small' );
							srcEl.textContent = ' (' + res.data.source + ')';
							ipResult.appendChild( srcEl );
						}
					} else if ( ipResult ) {
						ipResult.className   = 'oonak-ap-ip-result is-error';
						ipResult.textContent = ( res && res.data && res.data.message )
							? res.data.message
							: ( i18n.errorGeneric || 'Failed.' );
					}
				} )
				.catch( function () {
					ipBtn.disabled = false;
					if ( ipResult ) {
						ipResult.className   = 'oonak-ap-ip-result is-error';
						ipResult.textContent = i18n.errorGeneric || 'Failed.';
					}
				} );
			return;
		}

		// 4. Copyable callback/return URL button.
		var copyBtn = ev.target.closest( '.oonak-ap-copy-btn' );
		if ( copyBtn ) {
			ev.preventDefault();
			var copyText = copyBtn.getAttribute( 'data-copy' ) || '';
			if ( ! copyText ) {
				return;
			}

			var onCopied = function () {
				var original = copyBtn.textContent;
				copyBtn.textContent = i18n.copied || 'Copied!';
				window.setTimeout( function () {
					copyBtn.textContent = original || ( i18n.copy || 'Copy' );
				}, 1500 );
			};

			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( copyText ).then( onCopied );
			} else {
				var textarea = document.createElement( 'textarea' );
				textarea.value          = copyText;
				textarea.style.position = 'fixed';
				textarea.style.opacity  = '0';
				document.body.appendChild( textarea );
				textarea.select();
				try {
					document.execCommand( 'copy' );
					onCopied();
				} finally {
					document.body.removeChild( textarea );
				}
			}
		}
	} );
}() );
