<?php
/**
 * Universal WooCommerce Cart & Checkout Blocks integration for any Oonak provider.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\WooCommerce;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use OonakArmenianPayments\Contracts\Provider_Interface;
use OonakArmenianPayments\Currency;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\\Automattic\\WooCommerce\\Blocks\\Payments\\Integrations\\AbstractPaymentMethodType' ) ) {
	return;
}

class Blocks_Support extends AbstractPaymentMethodType {

	private $provider;

	public function __construct( Provider_Interface $provider ) {
		$this->provider = $provider;
		$this->name     = $provider->get_descriptor()->gateway_id;
	}

	public function initialize() {
		$this->settings = get_option( 'woocommerce_' . $this->name . '_settings', array() );
		if ( ! is_array( $this->settings ) ) {
			$this->settings = array();
		}
	}

	public function is_active() {
		if ( 'yes' !== $this->get_setting( 'enabled', 'no' ) ) {
			return false;
		}

		$mode = ( 'live' === $this->get_setting( 'environment', 'test' ) ) ? 'live' : 'test';
		if ( ! $this->provider->is_configured( $this->settings, $mode ) ) {
			return false;
		}

		$descriptor = $this->provider->get_descriptor();
		$currency   = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'AMD';
		$resolved   = Currency::resolve_for_provider( 1.0, $currency, $descriptor->supported_currencies, $descriptor->slug, null );

		return $resolved['supported'];
	}

	public function get_payment_method_script_handles() {
		$handle = 'oonak-ap-blocks-checkout';

		if ( ! wp_script_is( $handle, 'registered' ) ) {
			wp_register_script(
				$handle,
				OONAK_AP_URL . 'assets/js/blocks-checkout.js',
				array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities', 'wp-i18n' ),
				OONAK_AP_VERSION,
				true
			);
			wp_localize_script(
				$handle,
				'oonakApBlocksConfig',
				array(
					'gatewayIds' => \oonak_ap()->registry()->get_gateway_ids(),
				)
			);
		}

		return array( $handle );
	}

	public function get_payment_method_data() {
		$descriptor    = $this->provider->get_descriptor();
		$global_logos  = (bool) \oonak_ap()->settings()->get( 'show_gateway_logos', true );
		$global_badges = (bool) \oonak_ap()->settings()->get( 'show_card_badges', true );

		$supports = array( 'products' );
		if ( $descriptor->supports( 'refunds' ) ) {
			$supports[] = 'refunds';
		}

		return array(
			'id'          => $descriptor->gateway_id,
			'slug'        => $descriptor->slug,
			'name'        => $descriptor->name,
			'title'       => $this->get_setting( 'title', $descriptor->default_title ),
			'description' => $this->get_setting( 'description', $descriptor->default_description ),
			'logoUrl'     => ( $global_logos && 'yes' === $this->get_setting( 'show_logo', empty( $descriptor->badge_files ) ? 'yes' : 'no' ) ) ? $descriptor->get_logo_url() : '',
			'badges'      => ( $global_badges && 'yes' === $this->get_setting( 'show_badges', 'yes' ) ) ? $descriptor->get_badge_urls() : array(),
			'isTestMode'  => 'live' !== $this->get_setting( 'environment', 'test' ),
			'supports'    => $supports,
		);
	}
}
