<?php
/**
 * WooCommerce Payment Gateway adapter for Telcell Wallet.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Telcell;

use OonakArmenianPayments\WooCommerce\Abstract_Gateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Telcell_Gateway extends Abstract_Gateway {

	public function __construct() {
		$this->provider_slug = Telcell_Provider::SLUG;
		parent::__construct();
	}
}
