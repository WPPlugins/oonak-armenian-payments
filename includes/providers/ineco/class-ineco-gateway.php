<?php
/**
 * WooCommerce Payment Gateway adapter for Inecobank (PG / vPOS).
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Ineco;

use OonakArmenianPayments\WooCommerce\Abstract_Gateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ineco_Gateway extends Abstract_Gateway {

	public function __construct() {
		$this->provider_slug = Ineco_Provider::SLUG;
		parent::__construct();
	}
}
