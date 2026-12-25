<?php
namespace OonakArmenianPayments\Providers\Fastshift;

use OonakArmenianPayments\WooCommerce\Abstract_Gateway;
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
class Fastshift_Gateway extends Abstract_Gateway {
	public function __construct() {
		$this->provider_slug = Fastshift_Provider::SLUG;
		parent::__construct(); }
}
