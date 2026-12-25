<?php
namespace OonakArmenianPayments\Providers\Conversebank;

use OonakArmenianPayments\WooCommerce\Abstract_Gateway;
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
class Conversebank_Gateway extends Abstract_Gateway {
	public function __construct() {
		$this->provider_slug = Conversebank_Provider::SLUG;
		parent::__construct(); }
}
