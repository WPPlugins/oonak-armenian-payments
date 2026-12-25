<?php
/**
 * WooCommerce Payment Gateway adapter for Idram Wallet & Rocket Line.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Idram;

use OonakArmenianPayments\WooCommerce\Abstract_Gateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Idram_Gateway extends Abstract_Gateway {

	public function __construct() {
		$this->provider_slug = Idram_Provider::SLUG;
		parent::__construct();
	}

	/**
	 * Show Idram-specific RESULT_URL, SUCCESS_URL, and FAIL_URL right in the settings header.
	 */
	public function admin_options() {
		parent::admin_options();
		$success_url = add_query_arg( 'status', 'success', $this->get_return_endpoint_url() );
		$fail_url    = add_query_arg( 'status', 'fail', $this->get_return_endpoint_url() );
		echo '<div class="notice notice-info inline" style="margin-top:12px;"><p>';
		echo '<strong>' . esc_html__( 'URLs to provide to Idram support:', 'oonak-armenian-payments' ) . '</strong><br />';
		echo '<code>RESULT_URL</code>: <code>' . esc_html( $this->get_callback_url() ) . '</code><br />';
		echo '<code>SUCCESS_URL</code>: <code>' . esc_html( $success_url ) . '</code><br />';
		echo '<code>FAIL_URL</code>: <code>' . esc_html( $fail_url ) . '</code>';
		echo '</p></div>';
	}
}
