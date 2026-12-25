<?php
/**
 * WooCommerce Payment Gateway adapter for Ameriabank (vPOS 3.1).
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Ameria_Vpos;

use OonakArmenianPayments\WooCommerce\Abstract_Gateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ameria_Vpos_Gateway extends Abstract_Gateway {

	public function __construct() {
		$this->provider_slug = Ameria_Vpos_Provider::SLUG;
		parent::__construct();
	}
}
