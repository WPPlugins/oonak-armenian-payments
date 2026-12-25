<?php
/**
 * Seamless bridge with the HDM.TAX WordPress/WooCommerce fiscal receipt plugin.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\WooCommerce;

use OonakArmenianPayments\Registry\Provider_Registry;
use OonakArmenianPayments\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Hdm_Tax_Bridge {

	private $registry;
	private $settings;

	public function __construct( Provider_Registry $registry, Settings $settings ) {
		$this->registry = $registry;
		$this->settings = $settings;
	}

	public function register() {
		add_filter( 'hdm_tax_order_tender', array( $this, 'filter_hdm_tender' ), 10, 2 );
	}

	public function filter_hdm_tender( $tender, $order ) {
		if ( ! $this->settings->get( 'hdm_tax_auto_mapping', true ) ) {
			return $tender;
		}

		if ( ! is_object( $order ) || ! method_exists( $order, 'get_payment_method' ) ) {
			return $tender;
		}

		$gateway_id = (string) $order->get_payment_method();
		$provider   = $this->registry->get_by_gateway_id( $gateway_id );

		if ( ! $provider ) {
			return $tender;
		}

		if ( in_array( $tender, array( 'card', 'cash', 'prepayment' ), true ) ) {
			return $tender;
		}

		return $provider->get_descriptor()->hdm_tender;
	}
}
