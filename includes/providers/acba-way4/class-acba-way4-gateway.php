<?php
/**
 * WooCommerce Payment Gateway adapter for ACBA Bank (WAY4).
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Acba_Way4;

use OonakArmenianPayments\WooCommerce\Abstract_Gateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Acba_Way4_Gateway extends Abstract_Gateway {

	public function __construct() {
		$this->provider_slug = Acba_Way4_Provider::SLUG;
		parent::__construct();
	}
}
