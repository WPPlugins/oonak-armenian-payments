<?php
namespace OonakArmenianPayments\Providers\Armeconombank;

use OonakArmenianPayments\WooCommerce\Abstract_Gateway;
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
class Armeconombank_Gateway extends Abstract_Gateway {
	public function __construct() {
		$this->provider_slug = Armeconombank_Provider::SLUG;
		parent::__construct(); }
}
