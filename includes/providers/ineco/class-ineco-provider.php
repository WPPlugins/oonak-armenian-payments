<?php
/**
 * Inecobank Payment Gateway (PG 1.0 / TSYS SmartVista REST v1.3) Provider.
 *
 * Implements:
 * - POST /register.do (one-phase sale) & POST /registerPreAuth.do (two-phase pre-authorization)
 * - POST /getOrderStatusExtended.do (authoritative server verification on returnUrl & status check)
 * - POST /deposit.do (two-phase pre-authorization completion / capture)
 * - POST /reverse.do (pre-auth reversal) & POST /refund.do (deposited transaction refund)
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Ineco;

use OonakArmenianPayments\Contracts\Provider_Interface;
use OonakArmenianPayments\Data\Checkout_Request;
use OonakArmenianPayments\Data\Checkout_Response;
use OonakArmenianPayments\Data\Provider_Descriptor;
use OonakArmenianPayments\Data\Transaction_Result;
use OonakArmenianPayments\Logger;
use OonakArmenianPayments\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inecobank PG REST protocol adapter.
 */
class Ineco_Provider implements Provider_Interface {

	const GATEWAY_ID = 'oonak_ineco';
	const SLUG       = 'ineco';

	const DEFAULT_BASE_URL = 'https://pg.inecoecom.am/payment/rest';

	/**
	 * Supported Inecobank ISO 4217 numeric currency codes.
	 *
	 * @var array<string, string>
	 */
	private static $currency_codes = array(
		'AMD' => '051',
		'EUR' => '978',
		'USD' => '840',
		'RUB' => '643',
	);

	private $settings;
	private $logger;

	public function __construct( Settings $settings, Logger $logger ) {
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	public function get_descriptor() {
		return new Provider_Descriptor(
			array(
				'gateway_id'           => self::GATEWAY_ID,
				'slug'                 => self::SLUG,
				'name'                 => __( 'Inecobank (vPOS / PG)', 'oonak-armenian-payments' ),
				'default_title'        => __( 'Bank Card (Inecobank)', 'oonak-armenian-payments' ),
				'default_description'  => __( 'Pay securely with ArCa, Visa, or Mastercard via Inecobank Payment Gateway.', 'oonak-armenian-payments' ),
				'admin_description'    => __( 'Official Inecobank Payment Gateway (REST v1.3) supporting one-phase sale (register.do), two-phase pre-auth (registerPreAuth.do + deposit.do), reversals (reverse.do), refunds (refund.do), and extended status checks.', 'oonak-armenian-payments' ),
				'logo_file'            => 'inecobank.png',
				'badge_files'          => array( 'arca.svg', 'visa.svg', 'mastercard.svg' ),
				'supported_currencies' => array( 'AMD', 'USD', 'EUR', 'RUB' ),
				'capabilities'         => array( 'products', 'refunds', 'pre_auth', 'status_check', 'redirect' ),
				'hdm_tender'           => 'card',
				'gateway_class'        => __NAMESPACE__ . '\\Ineco_Gateway',
				'status'               => 'active',
				'brand_color'          => '#007B5F',
			)
		);
	}

	public function get_settings_fields() {
		return array(
			'section_test'        => array(
				'title'       => __( 'Test / Sandbox Credentials (Inecobank PG)', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'Enter your Inecobank test API userName and password provided by Inecobank.', 'oonak-armenian-payments' ),
			),
			'test_base_url'       => array(
				'title'       => __( 'Test REST Base URL', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => self::DEFAULT_BASE_URL,
				'placeholder' => self::DEFAULT_BASE_URL,
				'desc_tip'    => true,
				'description' => __( 'Inecobank Payment Gateway REST base URL without trailing slash (e.g., https://pg.inecoecom.am/payment/rest).', 'oonak-armenian-payments' ),
			),
			'test_username'       => array(
				'title'       => __( 'Test API Username (userName)', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Test merchant API login (up to 30 characters).', 'oonak-armenian-payments' ),
			),
			'test_password'       => array(
				'title'       => __( 'Test API Password (password)', 'oonak-armenian-payments' ),
				'type'        => 'password',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Test merchant API password. Leave blank after saving to keep existing secret.', 'oonak-armenian-payments' ),
			),
			'section_live'        => array(
				'title'       => __( 'Live / Production Credentials (Inecobank PG)', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'Used when Environment is switched to Live. Also supports wp-config.php constants (OONAK_AP_INECO_LIVE_USERNAME, OONAK_AP_INECO_LIVE_PASSWORD).', 'oonak-armenian-payments' ),
			),
			'live_base_url'       => array(
				'title'       => __( 'Live REST Base URL', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => self::DEFAULT_BASE_URL,
				'placeholder' => self::DEFAULT_BASE_URL,
				'desc_tip'    => true,
				'description' => __( 'Production Inecobank REST base URL (default: https://pg.inecoecom.am/payment/rest).', 'oonak-armenian-payments' ),
			),
			'live_username'       => array(
				'title'       => __( 'Live API Username (userName)', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Production merchant API login.', 'oonak-armenian-payments' ),
			),
			'live_password'       => array(
				'title'       => __( 'Live API Password (password)', 'oonak-armenian-payments' ),
				'type'        => 'password',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Production merchant API password.', 'oonak-armenian-payments' ),
			),
			'section_protocol'    => array(
				'title'       => __( 'Inecobank Protocol Options', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'Configure one-phase sale vs two-phase pre-authorization, payload encoding, and session timeout.', 'oonak-armenian-payments' ),
			),
			'transaction_mode'    => array(
				'title'       => __( 'Payment Phase Mode', 'oonak-armenian-payments' ),
				'type'        => 'select',
				'default'     => 'sale',
				'desc_tip'    => true,
				'description' => __( 'One-phase (register.do) charges immediately and supports refund.do. Two-phase (registerPreAuth.do) holds funds for deposit.do capture or reverse.do void.', 'oonak-armenian-payments' ),
				'options'     => array(
					'sale'    => __( 'One-Phase Direct Sale (register.do)', 'oonak-armenian-payments' ),
					'preauth' => __( 'Two-Phase Pre-Authorization (registerPreAuth.do)', 'oonak-armenian-payments' ),
				),
			),
			'auto_capture_status' => array(
				'title'       => __( 'Auto-Capture Pre-Auth On Status', 'oonak-armenian-payments' ),
				'type'        => 'select',
				'default'     => 'none',
				'desc_tip'    => true,
				'description' => __( 'When using Two-Phase Pre-Authorization, optionally auto-call deposit.do when the WooCommerce order status changes.', 'oonak-armenian-payments' ),
				'options'     => array(
					'none'       => __( 'Manual capture only (from Order Metabox)', 'oonak-armenian-payments' ),
					'processing' => __( 'When order becomes Processing', 'oonak-armenian-payments' ),
					'completed'  => __( 'When order becomes Completed', 'oonak-armenian-payments' ),
				),
			),
			'request_format'      => array(
				'title'       => __( 'REST Request Encoding', 'oonak-armenian-payments' ),
				'type'        => 'select',
				'default'     => 'json',
				'desc_tip'    => true,
				'description' => __( 'JSON body per Inecobank PG v1.3 docs (switch to form-urlencoded if your terminal uses legacy SmartVista form encoding).', 'oonak-armenian-payments' ),
				'options'     => array(
					'json' => __( 'JSON (application/json — v1.3 default)', 'oonak-armenian-payments' ),
					'form' => __( 'Form URL-Encoded (application/x-www-form-urlencoded)', 'oonak-armenian-payments' ),
				),
			),
			'session_timeout'     => array(
				'title'             => __( 'Session Timeout (seconds)', 'oonak-armenian-payments' ),
				'type'              => 'number',
				'default'           => '1200',
				'desc_tip'          => true,
				'description'       => __( 'Payment page expiration in seconds (sessionTimeoutSecs).', 'oonak-armenian-payments' ),
				'custom_attributes' => array(
					'min' => '60',
					'max' => '7200',
				),
			),
		);
	}

	public function get_secret_field_keys() {
		return array( 'test_password', 'live_password' );
	}

	public function is_configured( array $config, $mode ) {
		$creds = $this->resolve_credentials( $config, $mode );
		return '' !== $creds['base_url']
			&& '' !== $creds['username']
			&& '' !== $creds['password'];
	}

	/**
	 * Convert major currency units into Inecobank minor denomination (e.g., 100.00 -> "10000").
	 *
	 * @param float $amount Major currency amount.
	 * @return string Integer string in minor units.
	 */
	public static function to_minor_units( $amount ) {
		return (string) (int) round( (float) $amount * 100 );
	}

	public function start_checkout( Checkout_Request $request, array $config ) {
		$creds = $this->resolve_credentials( $config, $request->mode );
		if ( ! $this->is_configured( $config, $request->mode ) ) {
			return Checkout_Response::failure(
				__( 'Inecobank credentials are incomplete. Please check gateway settings.', 'oonak-armenian-payments' ),
				'config_incomplete'
			);
		}

		$currency_iso = isset( self::$currency_codes[ $request->currency ] ) ? self::$currency_codes[ $request->currency ] : '';
		if ( '' === $currency_iso ) {
			return Checkout_Response::failure(
				/* translators: %s: ISO 4217 currency code. */
				sprintf( __( 'Currency %s is not supported by Inecobank.', 'oonak-armenian-payments' ), $request->currency ),
				'unsupported_currency'
			);
		}

		if ( $request->amount <= 0 ) {
			return Checkout_Response::failure(
				__( 'Payment amount must be greater than zero.', 'oonak-armenian-payments' ),
				'invalid_amount'
			);
		}

		$is_preauth   = ( isset( $config['transaction_mode'] ) && 'preauth' === $config['transaction_mode'] );
		$endpoint     = $is_preauth ? '/registerPreAuth.do' : '/register.do';
		$gw_id_raw    = (string) $request->gateway_order_id;
		$order_number = strlen( $gw_id_raw ) > 24 ? substr( $gw_id_raw, -24 ) : $gw_id_raw;
		$timeout      = isset( $config['session_timeout'] ) ? max( 60, min( 7200, (int) $config['session_timeout'] ) ) : 1200;

		$body = array(
			'userName'           => $creds['username'],
			'password'           => $creds['password'],
			'orderNumber'        => $order_number,
			'amount'             => self::to_minor_units( $request->amount ),
			'currency'           => $currency_iso,
			'returnUrl'          => $request->return_url,
			'description'        => mb_substr( sanitize_text_field( $request->description ), 0, 250, 'UTF-8' ),
			'language'           => $this->map_language( $request->language ),
			'pageView'           => 'DESKTOP',
			'sessionTimeoutSecs' => (string) $timeout,
		);

		if ( '' !== $request->customer_email ) {
			$body['email'] = $request->customer_email;
		}

		$resp = $this->post_request( $creds['base_url'] . $endpoint, $body, $config );
		if ( ! $resp['ok'] ) {
			return Checkout_Response::failure( $resp['error'], 'http_error', $resp );
		}

		$data       = $resp['data'];
		$error_code = isset( $data['errorCode'] ) ? (int) $data['errorCode'] : 0;
		$error_msg  = isset( $data['errorMessage'] ) ? (string) $data['errorMessage'] : '';
		$pg_id      = isset( $data['orderId'] ) ? trim( (string) $data['orderId'] ) : '';
		$form_url   = isset( $data['formUrl'] ) ? trim( (string) $data['formUrl'] ) : '';

		if ( 0 !== $error_code || '' === $pg_id || '' === $form_url ) {
			$msg = Ineco_Errors::format_message( (string) $error_code, $error_msg );
			/* translators: %s: Inecobank error message. */
			return Checkout_Response::failure( sprintf( __( 'Inecobank registration failed: %s', 'oonak-armenian-payments' ), $msg ), (string) $error_code, $data );
		}

		$this->logger->info(
			'Inecobank order registered.',
			array(
				'order_id'     => $request->order_id,
				'order_number' => $order_number,
				'pg_order_id'  => $pg_id,
				'preauth'      => $is_preauth,
			)
		);

		return new Checkout_Response(
			array(
				'success'          => true,
				'flow'             => Checkout_Response::FLOW_REDIRECT,
				'gateway_order_id' => $order_number,
				'redirect_url'     => $form_url,
				'trtype'           => $is_preauth ? '0' : '1',
				'raw'              => array(
					'int_ref'     => $pg_id,
					'pg_order_id' => $pg_id,
					'form_url'    => $form_url,
					'response'    => $data,
				),
			)
		);
	}

	public function handle_callback( array $payload, array $config, $context = 'callback' ) {
		$mode = ( isset( $config['environment'] ) && 'live' === $config['environment'] ) ? 'live' : 'test';
		if ( ! $this->is_configured( $config, $mode ) ) {
			return Transaction_Result::rejected( __( 'Inecobank credentials are incomplete.', 'oonak-armenian-payments' ), $payload );
		}
		$stored_tx = isset( $config['_stored_tx'] ) && is_array( $config['_stored_tx'] ) ? $config['_stored_tx'] : null;

		$pg_order_id  = $this->extract_field( $payload, array( 'orderId', 'mdOrder', 'orderid', 'OrderId' ) );
		$order_number = $this->extract_field( $payload, array( 'orderNumber', 'OrderNumber' ) );

		if ( '' === $pg_order_id && $stored_tx && ! empty( $stored_tx['int_ref'] ) ) {
			$pg_order_id = (string) $stored_tx['int_ref'];
		}
		if ( '' === $order_number && $stored_tx && ! empty( $stored_tx['gateway_order_id'] ) ) {
			$order_number = (string) $stored_tx['gateway_order_id'];
		}

		if ( '' === $pg_order_id && '' === $order_number ) {
			return Transaction_Result::rejected( __( 'Missing Inecobank orderId / orderNumber in return payload.', 'oonak-armenian-payments' ), $payload );
		}

		return $this->query_order_status( $pg_order_id, $order_number, $config, $mode );
	}

	public function capture( array $transaction, $amount, array $config ) {
		$mode        = ( isset( $transaction['environment'] ) && 'live' === $transaction['environment'] ) ? 'live' : 'test';
		$creds       = $this->resolve_credentials( $config, $mode );
		if ( '' === $creds['base_url'] ) {
			return Transaction_Result::rejected( __( 'Invalid Inecobank endpoint URL.', 'oonak-armenian-payments' ) );
		}
		$pg_order_id = isset( $transaction['int_ref'] ) ? trim( (string) $transaction['int_ref'] ) : '';

		if ( '' === $pg_order_id ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => __( 'Cannot capture: missing Inecobank orderId (INT_REF).', 'oonak-armenian-payments' ),
				)
			);
		}

		$orig_amount   = isset( $transaction['amount'] ) ? (float) $transaction['amount'] : (float) $amount;
		$is_full       = ( abs( (float) $amount - $orig_amount ) < 0.01 );
		$deposit_minor = $is_full ? '0' : self::to_minor_units( $amount );

		$resp = $this->post_request(
			$creds['base_url'] . '/deposit.do',
			array(
				'userName' => $creds['username'],
				'password' => $creds['password'],
				'orderId'  => $pg_order_id,
				'amount'   => $deposit_minor,
			),
			$config
		);

		if ( ! $resp['ok'] ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => $resp['error'],
					'raw'      => $resp,
				)
			);
		}

		$data     = $resp['data'];
		$ec       = isset( $data['errorCode'] ) ? trim( (string) $data['errorCode'] ) : ( isset( $data['ErrorCode'] ) ? trim( (string) $data['ErrorCode'] ) : '' );
		$em       = isset( $data['errorMessage'] ) ? (string) $data['errorMessage'] : ( isset( $data['ErrorMessage'] ) ? (string) $data['ErrorMessage'] : '' );
		$approved = ( '0' === $ec );

		return new Transaction_Result(
			array(
				'verified'         => $approved,
				'status'           => $approved ? Transaction_Result::STATUS_COMPLETED : Transaction_Result::STATUS_FAILED,
				'gateway_order_id' => isset( $transaction['gateway_order_id'] ) ? (string) $transaction['gateway_order_id'] : '',
				'int_ref'          => $pg_order_id,
				'response_code'    => $ec,
				'amount'           => (float) $amount,
				'currency'         => isset( $transaction['currency'] ) ? (string) $transaction['currency'] : 'AMD',
				'message'          => Ineco_Errors::format_message( $ec, $em ),
				'raw'              => $data,
			)
		);
	}

	public function refund( array $transaction, $amount, $reason, array $config ) {
		$mode        = ( isset( $transaction['environment'] ) && 'live' === $transaction['environment'] ) ? 'live' : 'test';
		$creds       = $this->resolve_credentials( $config, $mode );
		if ( '' === $creds['base_url'] ) {
			return Transaction_Result::rejected( __( 'Invalid Inecobank endpoint URL.', 'oonak-armenian-payments' ) );
		}
		$pg_order_id = isset( $transaction['int_ref'] ) ? trim( (string) $transaction['int_ref'] ) : '';

		if ( '' === $pg_order_id ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => __( 'Cannot refund: missing Inecobank orderId (INT_REF).', 'oonak-armenian-payments' ),
				)
			);
		}

		// Per Inecobank PG v1.3 spec: reverse.do for pre-authorized (two-phase) holds, refund.do for deposited orders.
		$is_preauth = ( isset( $transaction['status'] ) && Transaction_Result::STATUS_AUTHORIZED === $transaction['status'] );
		$endpoint   = $is_preauth ? '/reverse.do' : '/refund.do';

		$resp = $this->post_request(
			$creds['base_url'] . $endpoint,
			array(
				'userName' => $creds['username'],
				'password' => $creds['password'],
				'orderId'  => $pg_order_id,
				'amount'   => self::to_minor_units( $amount ),
			),
			$config
		);

		if ( ! $resp['ok'] ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => $resp['error'],
					'raw'      => $resp,
				)
			);
		}

		$data     = $resp['data'];
		$ec       = isset( $data['errorCode'] ) ? trim( (string) $data['errorCode'] ) : ( isset( $data['ErrorCode'] ) ? trim( (string) $data['ErrorCode'] ) : '' );
		$em       = isset( $data['errorMessage'] ) ? (string) $data['errorMessage'] : ( isset( $data['ErrorMessage'] ) ? (string) $data['ErrorMessage'] : '' );
		$approved = ( '0' === $ec );

		return new Transaction_Result(
			array(
				'verified'         => $approved,
				'status'           => $approved ? Transaction_Result::STATUS_REFUNDED : Transaction_Result::STATUS_FAILED,
				'gateway_order_id' => isset( $transaction['gateway_order_id'] ) ? (string) $transaction['gateway_order_id'] : '',
				'int_ref'          => $pg_order_id,
				'response_code'    => $ec,
				'amount'           => (float) $amount,
				'currency'         => isset( $transaction['currency'] ) ? (string) $transaction['currency'] : 'AMD',
				'message'          => Ineco_Errors::format_message( $ec, $em ),
				'raw'              => $data,
			)
		);
	}

	public function fetch_status( array $transaction, array $config ) {
		$mode         = ( isset( $transaction['environment'] ) && 'live' === $transaction['environment'] ) ? 'live' : 'test';
		$pg_order_id  = isset( $transaction['int_ref'] ) ? trim( (string) $transaction['int_ref'] ) : '';
		$order_number = isset( $transaction['gateway_order_id'] ) ? trim( (string) $transaction['gateway_order_id'] ) : '';

		if ( '' === $pg_order_id && '' === $order_number ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => __( 'Missing Inecobank orderId or orderNumber for status lookup.', 'oonak-armenian-payments' ),
				)
			);
		}

		return $this->query_order_status( $pg_order_id, $order_number, $config, $mode );
	}

	/**
	 * Parse a getOrderStatusExtended.do response into a normalized Transaction_Result.
	 *
	 * @param array  $data                  Decoded JSON payload.
	 * @param string $pg_order_id           Inecobank UUID orderId.
	 * @param string $fallback_order_number Fallback merchant orderNumber.
	 * @return Transaction_Result
	 */
	public static function parse_extended_status( array $data, $pg_order_id, $fallback_order_number = '' ) {
		$ec           = isset( $data['errorCode'] ) ? trim( (string) $data['errorCode'] ) : ( isset( $data['ErrorCode'] ) ? trim( (string) $data['ErrorCode'] ) : '0' );
		$em           = isset( $data['errorMessage'] ) ? (string) $data['errorMessage'] : ( isset( $data['ErrorMessage'] ) ? (string) $data['ErrorMessage'] : '' );
		$order_status = isset( $data['orderStatus'] ) ? (int) $data['orderStatus'] : ( isset( $data['OrderStatus'] ) ? (int) $data['OrderStatus'] : -1 );
		$action_code  = isset( $data['actionCode'] ) ? (string) $data['actionCode'] : '';
		$action_desc  = isset( $data['actionCodeDescription'] ) ? (string) $data['actionCodeDescription'] : '';
		$order_number = ! empty( $data['orderNumber'] ) ? (string) $data['orderNumber'] : (string) $fallback_order_number;
		$rrn          = isset( $data['authRefNum'] ) ? (string) $data['authRefNum'] : '';
		$card_info    = isset( $data['cardAuthInfo'] ) && is_array( $data['cardAuthInfo'] ) ? $data['cardAuthInfo'] : ( isset( $data['cardAuthinfo'] ) && is_array( $data['cardAuthinfo'] ) ? $data['cardAuthinfo'] : array() );
		$card_masked  = isset( $card_info['pan'] ) ? (string) $card_info['pan'] : ( isset( $card_info['maskedPan'] ) ? (string) $card_info['maskedPan'] : '' );
		$approval     = isset( $card_info['approvalCode'] ) ? (string) $card_info['approvalCode'] : '';
		$amount_info  = isset( $data['paymentAmountInfo'] ) && is_array( $data['paymentAmountInfo'] ) ? $data['paymentAmountInfo'] : array();
		if ( 2 === $order_status && isset( $amount_info['depositedAmount'] ) && is_numeric( $amount_info['depositedAmount'] ) && (float) $amount_info['depositedAmount'] > 0 ) {
			$raw_amount = $amount_info['depositedAmount'];
		} elseif ( 1 === $order_status && isset( $amount_info['approvedAmount'] ) && is_numeric( $amount_info['approvedAmount'] ) && (float) $amount_info['approvedAmount'] > 0 ) {
			$raw_amount = $amount_info['approvedAmount'];
		} else {
			$raw_amount = isset( $data['amount'] ) ? $data['amount'] : null;
		}
		$amount   = is_numeric( $raw_amount ) ? round( ( (float) $raw_amount ) / 100, 2 ) : null;
		$currency = self::iso_to_alpha_currency( isset( $data['currency'] ) ? (string) $data['currency'] : '' );

		if ( '0' !== $ec && '' !== $ec ) {
			return new Transaction_Result(
				array(
					'verified'         => false,
					'status'           => Transaction_Result::STATUS_FAILED,
					'gateway_order_id' => $order_number,
					'int_ref'          => (string) $pg_order_id,
					'action_code'      => $action_code,
					'response_code'    => $ec,
					'message'          => Ineco_Errors::format_message( $ec, $em, $action_desc ),
					'raw'              => $data,
				)
			);
		}

		if ( $order_status < 0 ) {
			return new Transaction_Result(
				array(
					'verified'         => false,
					'status'           => Transaction_Result::STATUS_FAILED,
					'gateway_order_id' => $order_number,
					'int_ref'          => (string) $pg_order_id,
					'message'          => __( 'Inecobank status response did not include an orderStatus field.', 'oonak-armenian-payments' ),
					'raw'              => $data,
				)
			);
		}

		if ( 2 === $order_status ) {
			$status = Transaction_Result::STATUS_COMPLETED;
		} elseif ( 1 === $order_status ) {
			$status = Transaction_Result::STATUS_AUTHORIZED;
		} elseif ( 4 === $order_status ) {
			$status = Transaction_Result::STATUS_REFUNDED;
		} elseif ( in_array( $order_status, array( 0, 5 ), true ) ) {
			$status = Transaction_Result::STATUS_PENDING;
		} else {
			// Order status 3 indicates a reversed transaction; 6 indicates declined.
			$status = Transaction_Result::STATUS_FAILED;
		}

		$msg = Ineco_Errors::format_message( $ec, '' !== $em ? $em : Ineco_Errors::order_status_label( $order_status ), $action_desc );

		return new Transaction_Result(
			array(
				'verified'         => true,
				'status'           => $status,
				'gateway_order_id' => $order_number,
				'rrn'              => $rrn,
				'int_ref'          => (string) $pg_order_id,
				'approval_code'    => $approval,
				'action_code'      => $action_code,
				'response_code'    => (string) $order_status,
				'amount'           => $amount,
				'currency'         => $currency,
				'card_masked'      => $card_masked,
				'message'          => $msg,
				'http_reply'       => 'OK',
				'http_status'      => 200,
				'raw'              => $data,
			)
		);
	}

	private function query_order_status( $pg_order_id, $order_number, array $config, $mode ) {
		$creds = $this->resolve_credentials( $config, $mode );
		if ( ! $this->is_configured( $config, $mode ) ) {
			return Transaction_Result::rejected( __( 'Inecobank credentials are incomplete.', 'oonak-armenian-payments' ) );
		}

		$body = array(
			'userName' => $creds['username'],
			'password' => $creds['password'],
		);
		if ( '' !== $pg_order_id ) {
			$body['orderId'] = $pg_order_id;
		} else {
			$body['orderNumber'] = $order_number;
		}

		$resp = $this->post_request( $creds['base_url'] . '/getOrderStatusExtended.do', $body, $config );
		if ( ! $resp['ok'] ) {
			return new Transaction_Result(
				array(
					'verified'         => false,
					'status'           => Transaction_Result::STATUS_FAILED,
					'gateway_order_id' => $order_number,
					'int_ref'          => $pg_order_id,
					'message'          => $resp['error'],
					'raw'              => $resp,
				)
			);
		}

		return self::parse_extended_status( $resp['data'], $pg_order_id, $order_number );
	}

	private function post_request( $url, array $body, array $config ) {
		$format  = ( isset( $config['request_format'] ) && 'form' === $config['request_format'] ) ? 'form' : 'json';
		$timeout = (int) $this->settings->get( 'http_timeout', 30 );

		$this->logger->debug(
			'Inecobank PG HTTP POST',
			array(
				'url'    => $url,
				'format' => $format,
				'body'   => $body,
			)
		);

		$args = array(
			'timeout'     => max( 10, $timeout ),
			'redirection' => 0,
			'sslverify'   => true,
			'headers'     => array( 'Accept' => 'application/json' ),
		);
		if ( 'form' === $format ) {
			$args['headers']['Content-Type'] = 'application/x-www-form-urlencoded; charset=UTF-8';
			$args['body']                    = $body;
		} else {
			$args['headers']['Content-Type'] = 'application/json; charset=UTF-8';
			$args['body']                    = wp_json_encode( $body );
		}

		$response = function_exists( 'wp_safe_remote_post' ) ? wp_safe_remote_post( $url, $args ) : wp_remote_post( $url, $args );
		if ( is_wp_error( $response ) ) {
			$err = $response->get_error_message();
			$this->logger->error(
				'Inecobank PG HTTP error.',
				array(
					'url'   => $url,
					'error' => $err,
				)
			);
			return array(
				'ok'    => false,
				/* translators: %s: HTTP transport error message. */
				'error' => sprintf( __( 'Could not connect to Inecobank: %s', 'oonak-armenian-payments' ), $err ),
				'data'  => array(),
			);
		}

		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body  = (string) wp_remote_retrieve_body( $response );
		$decoded   = json_decode( $raw_body, true );

		if ( $http_code < 200 || $http_code >= 300 || ! is_array( $decoded ) ) {
			$this->logger->error(
				'Inecobank PG invalid HTTP response.',
				array(
					'url'       => $url,
					'http_code' => $http_code,
					'body'      => substr( $raw_body, 0, 500 ),
				)
			);
			return array(
				'ok'    => false,
				/* translators: %d: HTTP status code. */
				'error' => sprintf( __( 'Unexpected Inecobank response (HTTP %d).', 'oonak-armenian-payments' ), $http_code ),
				'data'  => array(),
			);
		}

		return array(
			'ok'    => true,
			'error' => '',
			'data'  => $decoded,
		);
	}

	private function resolve_credentials( array $config, $mode ) {
		$prefix   = ( 'live' === $mode ) ? 'live_' : 'test_';
		$raw_base = (string) Settings::resolve_gateway_field( self::SLUG, $prefix . 'base_url', isset( $config[ $prefix . 'base_url' ] ) ? (string) $config[ $prefix . 'base_url' ] : self::DEFAULT_BASE_URL );
		if ( '' === trim( $raw_base ) && ! preg_match( '/[\x00-\x1f\x7f]/', $raw_base ) ) {
			$base_url = self::DEFAULT_BASE_URL;
		} else {
			$base_url = Settings::validate_endpoint_url( $raw_base, array( 'inecoecom.am', 'inecobank.am' ), array( 443, 8443, 8445 ) );
		}

		return array(
			'base_url' => $base_url,
			'username' => trim( (string) Settings::resolve_gateway_field( self::SLUG, $prefix . 'username', isset( $config[ $prefix . 'username' ] ) ? (string) $config[ $prefix . 'username' ] : '' ) ),
			'password' => trim( (string) Settings::resolve_gateway_field( self::SLUG, $prefix . 'password', isset( $config[ $prefix . 'password' ] ) ? (string) $config[ $prefix . 'password' ] : '' ) ),
		);
	}

	private function map_language( $lang ) {
		$lang = strtolower( substr( (string) $lang, 0, 2 ) );
		if ( in_array( $lang, array( 'hy', 'am' ), true ) ) {
			return 'hy';
		}
		if ( 'ru' === $lang ) {
			return 'ru';
		}
		return 'en';
	}

	private static function iso_to_alpha_currency( $iso ) {
		$iso = strtoupper( trim( (string) $iso ) );
		if ( '' === $iso ) {
			return '';
		}
		$rev = array_flip( self::$currency_codes );
		if ( isset( $rev[ $iso ] ) ) {
			return $rev[ $iso ];
		}
		if ( isset( self::$currency_codes[ $iso ] ) ) {
			return $iso;
		}
		return $iso;
	}

	private function extract_field( array $payload, array $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $payload[ $key ] ) && '' !== trim( (string) $payload[ $key ] ) ) {
				return trim( (string) $payload[ $key ] );
			}
		}
		return '';
	}
}
