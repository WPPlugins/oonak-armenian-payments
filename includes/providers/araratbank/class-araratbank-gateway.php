<?php
namespace OonakArmenianPayments\Providers\Araratbank;

use OonakArmenianPayments\WooCommerce\Abstract_Gateway;
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
class Araratbank_Gateway extends Abstract_Gateway {
	public function __construct() {
		$this->provider_slug = Araratbank_Provider::SLUG;
		parent::__construct(); }
}
