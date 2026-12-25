/**
 * Oonak Armenian Payments — WooCommerce Cart & Checkout Blocks Integration.
 *
 * Registers every active Oonak Armenian Payments gateway with WooCommerce
 * Blocks, rendering its configured title, description, optional logo, and
 * card-network badges.
 */
( function () {
	'use strict';

	if (
		typeof window.wc === 'undefined' ||
		! window.wc.wcBlocksRegistry ||
		! window.wc.wcSettings ||
		typeof window.wp === 'undefined' ||
		! window.wp.element
	) {
		return;
	}

	var registerPaymentMethod = window.wc.wcBlocksRegistry.registerPaymentMethod;
	var getSetting            = window.wc.wcSettings.getSetting;
	var createElement         = window.wp.element.createElement;
	var decodeEntities        = ( window.wp.htmlEntities && window.wp.htmlEntities.decodeEntities )
		? window.wp.htmlEntities.decodeEntities
		: function ( str ) {
			return str || '';
		};
	var __                    = ( window.wp.i18n && window.wp.i18n.__ )
		? window.wp.i18n.__
		: function ( str ) {
			return str;
		};
	var cfg                   = window.oonakApBlocksConfig || {};
	var gatewayIds            = Array.isArray( cfg.gatewayIds ) ? cfg.gatewayIds : [];

	gatewayIds.forEach( function ( gatewayId ) {
		var settings = getSetting( gatewayId + '_data', null );
		if ( ! settings || ! settings.id ) {
			return;
		}

		var title       = decodeEntities( settings.title || settings.name || gatewayId );
		var description = decodeEntities( settings.description || '' );
		var logoUrl     = settings.logoUrl || '';
		var badges      = Array.isArray( settings.badges ) ? settings.badges : [];
		var isTestMode  = Boolean( settings.isTestMode );
		var supports    = Array.isArray( settings.supports ) ? settings.supports : [ 'products' ];

		var LabelComponent = function ( props ) {
			var PaymentMethodLabel = props.components && props.components.PaymentMethodLabel;
			var children           = [
				PaymentMethodLabel
					? createElement( PaymentMethodLabel, { key: 'label', text: title } )
					: createElement( 'span', { key: 'label', className: 'oonak-ap-blocks-title' }, title ),
			];

			if ( logoUrl || badges.length > 0 ) {
				var iconNodes = [];

				if ( logoUrl ) {
					iconNodes.push(
						createElement( 'img', {
							key: 'logo',
							src: logoUrl,
							alt: settings.name || title,
							className: 'oonak-ap-logo oonak-ap-blocks-logo',
						} )
					);
				}

				badges.forEach( function ( badge, idx ) {
					var badgeUrl  = typeof badge === 'string'
						? badge
						: ( badge && badge.url ? badge.url : '' );
					var badgeAlt  = ( badge && badge.name ) ? badge.name : '';

					if ( ! badgeUrl ) {
						return;
					}

					iconNodes.push(
						createElement( 'img', {
							key: 'badge-' + idx,
							src: badgeUrl,
							alt: badgeAlt,
							className: 'oonak-ap-badge oonak-ap-blocks-badge',
						} )
					);
				} );

				children.push(
					createElement( 'span', { key: 'icons', className: 'oonak-ap-blocks-icons' }, iconNodes )
				);
			}

			return createElement( 'span', { className: 'oonak-ap-blocks-label' }, children );
		};

		var ContentComponent = function () {
			var nodes = [];

			if ( description ) {
				nodes.push(
					createElement( 'p', { key: 'desc', className: 'oonak-ap-blocks-desc' }, description )
				);
			}

			if ( isTestMode ) {
				nodes.push(
					createElement(
						'p',
						{ key: 'test', className: 'oonak-ap-test-banner' },
						__(
							'TEST / SANDBOX MODE ENABLED — No real funds will be charged.',
							'oonak-armenian-payments'
						)
					)
				);
			}

			return createElement( 'div', { className: 'oonak-ap-blocks-content' }, nodes );
		};

		registerPaymentMethod( {
			name: gatewayId,
			label: createElement( LabelComponent, null ),
			content: createElement( ContentComponent, null ),
			edit: createElement( ContentComponent, null ),
			canMakePayment: function () {
				return true;
			},
			ariaLabel: title,
			supports: {
				features: supports,
			},
		} );
	} );
}() );
