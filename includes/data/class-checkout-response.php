<?php
/**
 * Normalized checkout initialization response returned by a payment provider.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checkout response DTO.
 */
class Checkout_Response {

	const FLOW_REDIRECT  = 'redirect';
	const FLOW_FORM_POST = 'form_post';
	const FLOW_IFRAME    = 'iframe';

	public $success;
	public $flow;
	public $gateway_order_id;
	public $redirect_url;
	public $form_action;
	public $form_method;
	public $form_fields;
	public $trtype;
	public $error_code;
	public $error_message;
	public $raw;

	public function __construct( array $args ) {
		$defaults = array(
			'success'          => false,
			'flow'             => self::FLOW_REDIRECT,
			'gateway_order_id' => '',
			'redirect_url'     => '',
			'form_action'      => '',
			'form_method'      => 'POST',
			'form_fields'      => array(),
			'trtype'           => '',
			'error_code'       => '',
			'error_message'    => '',
			'raw'              => array(),
		);

		$data = array_merge( $defaults, $args );

		$this->success          = (bool) $data['success'];
		$this->flow             = (string) $data['flow'];
		$this->gateway_order_id = (string) $data['gateway_order_id'];
		$this->redirect_url     = (string) $data['redirect_url'];
		$this->form_action      = (string) $data['form_action'];
		$this->form_method      = strtoupper( (string) $data['form_method'] );
		$this->form_fields      = is_array( $data['form_fields'] ) ? $data['form_fields'] : array();
		$this->trtype           = (string) $data['trtype'];
		$this->error_code       = (string) $data['error_code'];
		$this->error_message    = (string) $data['error_message'];
		$this->raw              = is_array( $data['raw'] ) ? $data['raw'] : array();
	}

	public static function redirect( $redirect_url, $gateway_order_id, array $raw = array() ) {
		return new self(
			array(
				'success'          => true,
				'flow'             => self::FLOW_REDIRECT,
				'gateway_order_id' => $gateway_order_id,
				'redirect_url'     => $redirect_url,
				'raw'              => $raw,
			)
		);
	}

	public static function form_post( $form_action, array $form_fields, $gateway_order_id, $trtype = '', array $raw = array() ) {
		return new self(
			array(
				'success'          => true,
				'flow'             => self::FLOW_FORM_POST,
				'gateway_order_id' => $gateway_order_id,
				'form_action'      => $form_action,
				'form_method'      => 'POST',
				'form_fields'      => $form_fields,
				'trtype'           => $trtype,
				'raw'              => $raw,
			)
		);
	}

	public static function failure( $message, $code = '', array $raw = array() ) {
		return new self(
			array(
				'success'       => false,
				'error_code'    => (string) $code,
				'error_message' => (string) $message,
				'raw'           => $raw,
			)
		);
	}
}
