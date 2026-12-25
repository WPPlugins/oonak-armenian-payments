<?php
/**
 * Normalized checkout request passed to any Armenian payment provider.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checkout request DTO.
 */
class Checkout_Request {

	public $order_id;
	public $gateway_order_id;
	public $amount;
	public $currency;
	public $description;
	public $customer_email;
	public $language;
	public $return_url;
	public $callback_url;
	public $merchant_url;
	public $merchant_name;
	public $mode;
	public $extra;

	public function __construct( array $args ) {
		$defaults = array(
			'order_id'         => 0,
			'gateway_order_id' => '',
			'amount'           => 0.0,
			'currency'         => 'AMD',
			'description'      => '',
			'customer_email'   => '',
			'language'         => 'hy',
			'return_url'       => '',
			'callback_url'     => '',
			'merchant_url'     => '',
			'merchant_name'    => '',
			'mode'             => 'test',
			'extra'            => array(),
		);

		$data = array_merge( $defaults, $args );

		$this->order_id         = (int) $data['order_id'];
		$this->gateway_order_id = (string) $data['gateway_order_id'];
		$this->amount           = (float) $data['amount'];
		$this->currency         = strtoupper( (string) $data['currency'] );
		$this->description      = (string) $data['description'];
		$this->customer_email   = (string) $data['customer_email'];
		$this->language         = (string) $data['language'];
		$this->return_url       = (string) $data['return_url'];
		$this->callback_url     = (string) $data['callback_url'];
		$this->merchant_url     = (string) $data['merchant_url'];
		$this->merchant_name    = (string) $data['merchant_name'];
		$this->mode             = 'live' === $data['mode'] ? 'live' : 'test';
		$this->extra            = is_array( $data['extra'] ) ? $data['extra'] : array();
	}
}
