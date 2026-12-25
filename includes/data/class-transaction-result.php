<?php
/**
 * Normalized transaction result returned by callback verification, capture,
 * refund/reversal, or status-check operations.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Transaction result DTO.
 */
class Transaction_Result {

	const STATUS_PENDING     = 'pending';
	const STATUS_AUTHORIZED  = 'authorized';
	const STATUS_COMPLETED   = 'completed';
	const STATUS_REFUNDED    = 'refunded';
	const STATUS_FAILED      = 'failed';
	const STATUS_DUPLICATE   = 'duplicate';
	const STATUS_PRECHECK    = 'precheck';
	const STATUS_REJECTED    = 'rejected';
	const STATUS_MISMATCH    = 'mismatch';
	const STATUS_UNSUPPORTED = 'unsupported';

	public $verified;
	public $status;
	public $gateway_order_id;
	public $rrn;
	public $int_ref;
	public $approval_code;
	public $trtype;
	public $action_code;
	public $response_code;
	public $amount;
	public $currency;
	public $card_masked;
	public $message;
	public $http_reply;
	public $http_status;
	public $raw;

	public function __construct( array $args ) {
		$defaults = array(
			'verified'         => false,
			'status'           => self::STATUS_FAILED,
			'gateway_order_id' => '',
			'rrn'              => '',
			'int_ref'          => '',
			'approval_code'    => '',
			'trtype'           => '',
			'action_code'      => '',
			'response_code'    => '',
			'amount'           => null,
			'currency'         => '',
			'card_masked'      => '',
			'message'          => '',
			'http_reply'       => 'OK',
			'http_status'      => 200,
			'raw'              => array(),
		);

		$data = array_merge( $defaults, $args );

		$this->verified         = (bool) $data['verified'];
		$this->status           = (string) $data['status'];
		$this->gateway_order_id = (string) $data['gateway_order_id'];
		$this->rrn              = (string) $data['rrn'];
		$this->int_ref          = (string) $data['int_ref'];
		$this->approval_code    = (string) $data['approval_code'];
		$this->trtype           = (string) $data['trtype'];
		$this->action_code      = (string) $data['action_code'];
		$this->response_code    = (string) $data['response_code'];
		$this->amount           = null !== $data['amount'] ? (float) $data['amount'] : null;
		$this->currency         = strtoupper( (string) $data['currency'] );
		$this->card_masked      = (string) $data['card_masked'];
		$this->message          = (string) $data['message'];
		$this->http_reply       = (string) $data['http_reply'];
		$this->http_status      = (int) $data['http_status'];
		$this->raw              = is_array( $data['raw'] ) ? $data['raw'] : array();
	}

	public static function rejected( $message, array $raw = array() ) {
		return new self(
			array(
				'verified'    => false,
				'status'      => self::STATUS_REJECTED,
				'message'     => (string) $message,
				'http_reply'  => 'INVALID',
				'http_status' => 400,
				'raw'         => $raw,
			)
		);
	}

	public static function unsupported( $message = '' ) {
		return new self(
			array(
				'verified' => false,
				'status'   => self::STATUS_UNSUPPORTED,
				'message'  => '' !== $message ? $message : __( 'This operation is not supported by the selected payment provider.', 'oonak-armenian-payments' ),
			)
		);
	}

	public function get_primary_reference() {
		if ( '' !== $this->rrn ) {
			return $this->rrn;
		}
		if ( '' !== $this->int_ref ) {
			return $this->int_ref;
		}
		return $this->gateway_order_id;
	}
}
