<?php
/**
 * Universal Armenian Card CJSC BPC IPay (Merchant Manual 1.55.1.0) base provider.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Arca_Ipay;

use OonakArmenianPayments\Contracts\Provider_Interface;
use OonakArmenianPayments\Data\Checkout_Request;
use OonakArmenianPayments\Data\Checkout_Response;
use OonakArmenianPayments\Data\Transaction_Result;
use OonakArmenianPayments\Logger;
use OonakArmenianPayments\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Abstract_Arca_Ipay_Provider implements Provider_Interface {

	const DEFAULT_TEST_BASE_URL = 'https://ipaytest.arca.am:8445/payment/rest';
	const DEFAULT_LIVE_BASE_URL = 'https://ipay.arca.am/payment/rest';

	protected static $currency_codes = array(
		'AMD' => '051',
		'USD' => '840',
		'EUR' => '978',
		'RUB' => '643',
	);
	protected $settings;
	protected $logger;

	public function __construct( Settings $settings, Logger $logger ) {
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	protected function get_default_test_base_url() {
		return self::DEFAULT_TEST_BASE_URL; }
	protected function get_default_live_base_url() {
		return self::DEFAULT_LIVE_BASE_URL; }

	public function get_settings_fields() {
		$desc       = $this->get_descriptor();
		$bank_name  = $desc->name;
		$const_slug = strtoupper( str_replace( '-', '_', $desc->slug ) );

		return array(
			'section_test'          => array(
				/* translators: %s: bank provider name. */
				'title'       => sprintf( __( 'Test / Sandbox Credentials (%s)', 'oonak-armenian-payments' ), $bank_name ),
				'type'        => 'title',
				/* translators: %s: bank provider name. */
				'description' => sprintf( __( 'Enter your BPC IPay test userName and password issued by %s.', 'oonak-armenian-payments' ), $bank_name ),
			),
			'test_base_url'         => array(
				'title'       => __( 'Test REST Base URL', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => $this->get_default_test_base_url(),
				'placeholder' => $this->get_default_test_base_url(),
				'desc_tip'    => true,
				'description' => __( 'BPC IPay test REST endpoint without trailing slash.', 'oonak-armenian-payments' ),
			),
			'test_username'         => array(
				'title'       => __( 'Test API Username (AMD / Default)', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Test merchant API login (e.g., merchant_api).', 'oonak-armenian-payments' ),
			),
			'test_password'         => array(
				'title'       => __( 'Test API Password (AMD / Default)', 'oonak-armenian-payments' ),
				'type'        => 'password',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Test merchant API password. Leave blank after saving to keep existing secret.', 'oonak-armenian-payments' ),
			),
			'section_live'          => array(
				/* translators: %s: bank provider name. */
				'title'       => sprintf( __( 'Live / Production Credentials (%s)', 'oonak-armenian-payments' ), $bank_name ),
				'type'        => 'title',
				/* translators: %1$s: uppercase provider slug used in wp-config.php constant names. */
				'description' => sprintf( __( 'Used when Environment is Live. Supports wp-config.php constants (OONAK_AP_%1$s_LIVE_USERNAME, OONAK_AP_%1$s_LIVE_PASSWORD).', 'oonak-armenian-payments' ), $const_slug ),
			),
			'live_base_url'         => array(
				'title'       => __( 'Live REST Base URL', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => $this->get_default_live_base_url(),
				'placeholder' => $this->get_default_live_base_url(),
				'desc_tip'    => true,
				'description' => __( 'Production BPC IPay REST endpoint without trailing slash.', 'oonak-armenian-payments' ),
			),
			'live_username'         => array(
				'title'       => __( 'Live API Username (AMD / Default)', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Production merchant API login.', 'oonak-armenian-payments' ),
			),
			'live_password'         => array(
				'title'       => __( 'Live API Password (AMD / Default)', 'oonak-armenian-payments' ),
				'type'        => 'password',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Production merchant API password.', 'oonak-armenian-payments' ),
			),
			'section_multicurrency' => array(
				'title'       => __( 'Multi-Currency Accounts (Optional)', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'If the bank issued separate IPay logins for USD, EUR, or RUB terminals, enter them here. Leave blank to use the primary credentials.', 'oonak-armenian-payments' ),
			),
			'live_usd_username'     => array(
				'title'   => __( 'USD API Username (Live)', 'oonak-armenian-payments' ),
				'type'    => 'text',
				'default' => '',
			),
			'live_usd_password'     => array(
				'title'   => __( 'USD API Password (Live)', 'oonak-armenian-payments' ),
				'type'    => 'password',
				'default' => '',
			),
			'live_eur_username'     => array(
				'title'   => __( 'EUR API Username (Live)', 'oonak-armenian-payments' ),
				'type'    => 'text',
				'default' => '',
			),
			'live_eur_password'     => array(
				'title'   => __( 'EUR API Password (Live)', 'oonak-armenian-payments' ),
				'type'    => 'password',
				'default' => '',
			),
			'live_rub_username'     => array(
				'title'   => __( 'RUB API Username (Live)', 'oonak-armenian-payments' ),
				'type'    => 'text',
				'default' => '',
			),
			'live_rub_password'     => array(
				'title'   => __( 'RUB API Password (Live)', 'oonak-armenian-payments' ),
				'type'    => 'password',
				'default' => '',
			),
			'section_protocol'      => array(
				'title'       => __( 'BPC IPay Protocol Options', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'One-phase vs two-phase pre-authorization, 3DS2 enforcement, and session timeout.', 'oonak-armenian-payments' ),
			),
			'transaction_mode'      => array(
				'title'       => __( 'Payment Phase Mode', 'oonak-armenian-payments' ),
				'type'        => 'select',
				'default'     => 'sale',
				'desc_tip'    => true,
				'description' => __( 'One-phase (register.do) charges immediately. Two-phase (registerPreAuth.do) holds funds until captured via deposit.do or voided via reverse.do.', 'oonak-armenian-payments' ),
				'options'     => array(
					'sale'    => __( 'One-Phase Direct Sale (register.do)', 'oonak-armenian-payments' ),
					'preauth' => __( 'Two-Phase Pre-Authorization (registerPreAuth.do)', 'oonak-armenian-payments' ),
				),
			),
			'auto_capture_status'   => array(
				'title'       => __( 'Auto-Capture Pre-Auth On Status', 'oonak-armenian-payments' ),
				'type'        => 'select',
				'default'     => 'none',
				'desc_tip'    => true,
				'description' => __( 'Optionally auto-call deposit.do on order status change when using Pre-Authorization.', 'oonak-armenian-payments' ),
				'options'     => array(
					'none'       => __( 'Manual capture only (from Order Metabox)', 'oonak-armenian-payments' ),
					'processing' => __( 'When order becomes Processing', 'oonak-armenian-payments' ),
					'completed'  => __( 'When order becomes Completed', 'oonak-armenian-payments' ),
				),
			),
			'force_3ds2'            => array(
				'title'   => __( 'Force 3-D Secure v2', 'oonak-armenian-payments' ),
				'type'    => 'checkbox',
				'label'   => __( 'Send jsonParams={"FORCE_3DS2":"true"} on order registration (recommended)', 'oonak-armenian-payments' ),
				'default' => 'yes',
			),
			'session_timeout'       => array(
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
		return array( 'test_password', 'live_password', 'live_usd_password', 'live_eur_password', 'live_rub_password' ); }

	public function is_configured( array $config, $mode ) {
		$creds = $this->resolve_credentials( $config, $mode, 'AMD' );
		return '' !== $creds['base_url'] && '' !== $creds['username'] && '' !== $creds['password'];
	}

	public static function to_minor_units( $amount ) {
		return (string) (int) round( (float) $amount * 100 ); }

	public function start_checkout( Checkout_Request $request, array $config ) {
		$creds = $this->resolve_credentials( $config, $request->mode, $request->currency );
		if ( '' === $creds['base_url'] || '' === $creds['username'] || '' === $creds['password'] ) {
			/* translators: %s: bank provider name. */
			return Checkout_Response::failure( sprintf( __( '%s credentials are incomplete. Please check gateway settings.', 'oonak-armenian-payments' ), $this->get_descriptor()->name ), 'config_incomplete' );
		}
		$currency_iso = isset( self::$currency_codes[ $request->currency ] ) ? self::$currency_codes[ $request->currency ] : '';
		if ( '' === $currency_iso ) {
			/* translators: 1: ISO 4217 currency code, 2: payment provider name. */
			return Checkout_Response::failure( sprintf( __( 'Currency %1$s is not supported by %2$s.', 'oonak-armenian-payments' ), $request->currency, $this->get_descriptor()->name ), 'unsupported_currency' );
		}
		if ( $request->amount <= 0 ) {
			return Checkout_Response::failure( __( 'Payment amount must be greater than zero.', 'oonak-armenian-payments' ), 'invalid_amount' );
		}
		$is_preauth   = ( isset( $config['transaction_mode'] ) && 'preauth' === $config['transaction_mode'] );
		$endpoint     = $is_preauth ? '/registerPreAuth.do' : '/register.do';
		$order_number = substr( $request->gateway_order_id, 0, 32 );
		$timeout      = isset( $config['session_timeout'] ) ? max( 60, min( 7200, (int) $config['session_timeout'] ) ) : 1200;
		$params       = array(
			'userName'           => $creds['username'],
			'password'           => $creds['password'],
			'orderNumber'        => $order_number,
			'amount'             => self::to_minor_units( $request->amount ),
			'currency'           => $currency_iso,
			'returnUrl'          => $request->return_url,
			'failUrl'            => add_query_arg( 'status', 'fail', $request->return_url ),
			'description'        => mb_substr( sanitize_text_field( $request->description ), 0, 250, 'UTF-8' ),
			'language'           => $this->map_language( $request->language ),
			'pageView'           => 'DESKTOP',
			'sessionTimeoutSecs' => (string) $timeout,
		);
		if ( ! isset( $config['force_3ds2'] ) || 'yes' === $config['force_3ds2'] ) {
			$params['jsonParams'] = wp_json_encode( array( 'FORCE_3DS2' => 'true' ) );
		}
		$resp = $this->post_form( $creds['base_url'] . $endpoint, $params, $config );
		if ( ! $resp['ok'] ) {
			return Checkout_Response::failure( $resp['error'], 'http_error', $resp ); }
		$data       = $resp['data'];
		$error_code = isset( $data['errorCode'] ) ? (int) $data['errorCode'] : 0;
		$error_msg  = isset( $data['errorMessage'] ) ? (string) $data['errorMessage'] : '';
		$pg_id      = isset( $data['orderId'] ) ? trim( (string) $data['orderId'] ) : '';
		$form_url   = isset( $data['formUrl'] ) ? trim( (string) $data['formUrl'] ) : '';
		if ( 0 !== $error_code || '' === $pg_id || '' === $form_url ) {
			$msg = Arca_Ipay_Errors::format_message( (string) $error_code, $error_msg );
			/* translators: 1: bank provider name, 2: gateway error message. */
			return Checkout_Response::failure( sprintf( __( '%1$s order registration failed: %2$s', 'oonak-armenian-payments' ), $this->get_descriptor()->name, $msg ), (string) $error_code, $data );
		}
		$this->logger->info(
			sprintf( '%s IPay order registered.', $this->get_descriptor()->name ),
			array(
				'provider'     => $this->get_descriptor()->slug,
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
			/* translators: %s: bank provider name. */
			return Transaction_Result::rejected( sprintf( __( '%s credentials are incomplete.', 'oonak-armenian-payments' ), $this->get_descriptor()->name ), $payload );
		}
		$stored_tx    = isset( $config['_stored_tx'] ) && is_array( $config['_stored_tx'] ) ? $config['_stored_tx'] : null;
		$pg_order_id  = $this->extract_field( $payload, array( 'orderId', 'mdOrder', 'orderid', 'OrderId' ) );
		$order_number = $this->extract_field( $payload, array( 'orderNumber', 'OrderNumber' ) );
		if ( ! $stored_tx && '' !== $pg_order_id && function_exists( 'oonak_ap' ) ) {
			$stored_tx = \oonak_ap()->repository()->find_by_int_ref( $this->get_descriptor()->slug, $pg_order_id, $mode );
		}
		$currency = ( $stored_tx && ! empty( $stored_tx['currency'] ) ) ? (string) $stored_tx['currency'] : 'AMD';
		if ( '' === $pg_order_id && $stored_tx && ! empty( $stored_tx['int_ref'] ) ) {
			$pg_order_id = (string) $stored_tx['int_ref'];
		}
		if ( '' === $order_number && $stored_tx && ! empty( $stored_tx['gateway_order_id'] ) ) {
			$order_number = (string) $stored_tx['gateway_order_id'];
		}
		if ( '' === $pg_order_id && '' === $order_number ) {
			/* translators: %s: bank provider name. */
			return Transaction_Result::rejected( sprintf( __( 'Missing %s IPay orderId in return payload.', 'oonak-armenian-payments' ), $this->get_descriptor()->name ), $payload );
		}
		return $this->query_order_status( $pg_order_id, $order_number, $config, $mode, $currency );
	}

	public function capture( array $transaction, $amount, array $config ) {
		$mode        = ( isset( $transaction['environment'] ) && 'live' === $transaction['environment'] ) ? 'live' : 'test';
		$currency    = isset( $transaction['currency'] ) ? (string) $transaction['currency'] : 'AMD';
		$creds       = $this->resolve_credentials( $config, $mode, $currency );
		if ( '' === $creds['base_url'] ) {
			return Transaction_Result::rejected( __( 'Invalid IPay endpoint URL.', 'oonak-armenian-payments' ) );
		}
		$pg_order_id = isset( $transaction['int_ref'] ) ? trim( (string) $transaction['int_ref'] ) : '';
		if ( '' === $pg_order_id ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => __( 'Cannot capture: missing IPay orderId (INT_REF).', 'oonak-armenian-payments' ),
				)
			); }
		$orig_amount   = isset( $transaction['amount'] ) ? (float) $transaction['amount'] : (float) $amount;
		$deposit_minor = ( abs( (float) $amount - $orig_amount ) < 0.01 ) ? '0' : self::to_minor_units( $amount );
		$resp          = $this->post_form(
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
			); }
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
				'currency'         => $currency,
				'message'          => Arca_Ipay_Errors::format_message( $ec, $em ),
				'raw'              => $data,
			)
		);
	}

	public function refund( array $transaction, $amount, $reason, array $config ) {
		$mode        = ( isset( $transaction['environment'] ) && 'live' === $transaction['environment'] ) ? 'live' : 'test';
		$currency    = isset( $transaction['currency'] ) ? (string) $transaction['currency'] : 'AMD';
		$creds       = $this->resolve_credentials( $config, $mode, $currency );
		if ( '' === $creds['base_url'] ) {
			return Transaction_Result::rejected( __( 'Invalid IPay endpoint URL.', 'oonak-armenian-payments' ) );
		}
		$pg_order_id = isset( $transaction['int_ref'] ) ? trim( (string) $transaction['int_ref'] ) : '';
		if ( '' === $pg_order_id ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => __( 'Cannot refund: missing IPay orderId (INT_REF).', 'oonak-armenian-payments' ),
				)
			); }
		$is_preauth = ( isset( $transaction['status'] ) && Transaction_Result::STATUS_AUTHORIZED === $transaction['status'] );
		$endpoint   = $is_preauth ? '/reverse.do' : '/refund.do';
		$params     = array(
			'userName' => $creds['username'],
			'password' => $creds['password'],
			'orderId'  => $pg_order_id,
		);
		if ( ! $is_preauth ) {
			$params['amount'] = self::to_minor_units( $amount ); }
		$resp = $this->post_form( $creds['base_url'] . $endpoint, $params, $config );
		if ( ! $resp['ok'] ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => $resp['error'],
					'raw'      => $resp,
				)
			); }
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
				'currency'         => $currency,
				'message'          => Arca_Ipay_Errors::format_message( $ec, $em ),
				'raw'              => $data,
			)
		);
	}

	public function fetch_status( array $transaction, array $config ) {
		$mode         = ( isset( $transaction['environment'] ) && 'live' === $transaction['environment'] ) ? 'live' : 'test';
		$currency     = isset( $transaction['currency'] ) ? (string) $transaction['currency'] : 'AMD';
		$pg_order_id  = isset( $transaction['int_ref'] ) ? trim( (string) $transaction['int_ref'] ) : '';
		$order_number = isset( $transaction['gateway_order_id'] ) ? trim( (string) $transaction['gateway_order_id'] ) : '';
		if ( '' === $pg_order_id && '' === $order_number ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => __( 'Missing IPay orderId or orderNumber for status lookup.', 'oonak-armenian-payments' ),
				)
			); }
		return $this->query_order_status( $pg_order_id, $order_number, $config, $mode, $currency );
	}

	public static function parse_order_status( array $data, $pg_order_id, $fallback_order_number = '' ) {
		$ec           = isset( $data['errorCode'] ) ? trim( (string) $data['errorCode'] ) : ( isset( $data['ErrorCode'] ) ? trim( (string) $data['ErrorCode'] ) : '0' );
		$em           = isset( $data['errorMessage'] ) ? (string) $data['errorMessage'] : ( isset( $data['ErrorMessage'] ) ? (string) $data['ErrorMessage'] : '' );
		$order_status = isset( $data['orderStatus'] ) ? (int) $data['orderStatus'] : ( isset( $data['OrderStatus'] ) ? (int) $data['OrderStatus'] : -1 );
		$action_code  = isset( $data['actionCode'] ) ? (string) $data['actionCode'] : ( isset( $data['SvfeResponse'] ) ? (string) $data['SvfeResponse'] : '' );
		$action_desc  = isset( $data['actionCodeDescription'] ) ? (string) $data['actionCodeDescription'] : '';
		$order_number = ! empty( $data['orderNumber'] ) ? (string) $data['orderNumber'] : ( ! empty( $data['OrderNumber'] ) ? (string) $data['OrderNumber'] : (string) $fallback_order_number );
		$rrn          = isset( $data['authRefNum'] ) ? (string) $data['authRefNum'] : '';
		$card_info    = isset( $data['cardAuthInfo'] ) && is_array( $data['cardAuthInfo'] ) ? $data['cardAuthInfo'] : array();
		$card_masked  = isset( $card_info['pan'] ) ? (string) $card_info['pan'] : ( isset( $card_info['maskedPan'] ) ? (string) $card_info['maskedPan'] : ( isset( $data['Pan'] ) ? (string) $data['Pan'] : '' ) );
		$approval     = isset( $card_info['approvalCode'] ) ? (string) $card_info['approvalCode'] : ( isset( $data['approvalCode'] ) ? (string) $data['approvalCode'] : '' );
		$amount_info  = isset( $data['paymentAmountInfo'] ) && is_array( $data['paymentAmountInfo'] ) ? $data['paymentAmountInfo'] : array();
		if ( 2 === $order_status && isset( $amount_info['depositedAmount'] ) && is_numeric( $amount_info['depositedAmount'] ) && (float) $amount_info['depositedAmount'] > 0 ) {
			$raw_amount = $amount_info['depositedAmount'];
		} elseif ( 1 === $order_status && isset( $amount_info['approvedAmount'] ) && is_numeric( $amount_info['approvedAmount'] ) && (float) $amount_info['approvedAmount'] > 0 ) {
			$raw_amount = $amount_info['approvedAmount'];
		} else {
			$raw_amount = isset( $data['amount'] ) ? $data['amount'] : ( isset( $data['Amount'] ) ? $data['Amount'] : null );
		}
		$amount   = is_numeric( $raw_amount ) ? round( ( (float) $raw_amount ) / 100, 2 ) : null;
		$currency = self::iso_to_alpha_currency( isset( $data['currency'] ) ? (string) $data['currency'] : ( isset( $data['currencyCode'] ) ? (string) $data['currencyCode'] : '' ) );

		if ( '0' !== $ec && '' !== $ec ) {
			return new Transaction_Result(
				array(
					'verified'         => false,
					'status'           => Transaction_Result::STATUS_FAILED,
					'gateway_order_id' => $order_number,
					'int_ref'          => (string) $pg_order_id,
					'action_code'      => $action_code,
					'response_code'    => $ec,
					'message'          => Arca_Ipay_Errors::format_message( $ec, $em, $action_code, $action_desc ),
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
					'message'          => __( 'BPC IPay status response did not include an orderStatus field.', 'oonak-armenian-payments' ),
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
			$status = Transaction_Result::STATUS_FAILED; }
		$msg = Arca_Ipay_Errors::format_message( $ec, '' !== $em ? $em : Arca_Ipay_Errors::order_status_label( $order_status ), $action_code, $action_desc );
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

	protected function query_order_status( $pg_order_id, $order_number, array $config, $mode, $currency = 'AMD' ) {
		$creds = $this->resolve_credentials( $config, $mode, $currency );
		if ( '' === $creds['base_url'] || '' === $creds['username'] || '' === $creds['password'] ) {
			/* translators: %s: bank provider name. */
			return Transaction_Result::rejected( sprintf( __( '%s credentials are incomplete.', 'oonak-armenian-payments' ), $this->get_descriptor()->name ) );
		}
		$params = array(
			'userName' => $creds['username'],
			'password' => $creds['password'],
		);
		if ( '' !== $pg_order_id ) {
			$params['orderId'] = $pg_order_id;
		} else {
			$params['orderNumber'] = $order_number; }
		$resp = $this->post_form( $creds['base_url'] . '/getOrderStatusExtended.do', $params, $config );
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
			); }
		return self::parse_order_status( $resp['data'], $pg_order_id, $order_number );
	}

	protected function post_form( $url, array $params, array $config ) {
		unset( $config );
		$timeout = (int) $this->settings->get( 'http_timeout', 30 );
		$this->logger->debug(
			sprintf( '%s IPay HTTP POST', $this->get_descriptor()->name ),
			array(
				'url'    => $url,
				'params' => $params,
			)
		);
		$args     = array(
			'timeout'     => max( 10, $timeout ),
			'redirection' => 0,
			'sslverify'   => true,
			'headers'     => array(
				'Content-Type' => 'application/x-www-form-urlencoded; charset=UTF-8',
				'Accept'       => 'application/json, text/plain, */*',
			),
			'body'        => $params,
		);
		$response = function_exists( 'wp_safe_remote_post' ) ? wp_safe_remote_post( $url, $args ) : wp_remote_post( $url, $args );
		if ( is_wp_error( $response ) ) {
			$err = $response->get_error_message();
			$this->logger->error(
				sprintf( '%s IPay HTTP error.', $this->get_descriptor()->name ),
				array(
					'url'   => $url,
					'error' => $err,
				)
			);
			return array(
				'ok'    => false,
				/* translators: 1: bank provider name, 2: HTTP transport error message. */
				'error' => sprintf( __( 'Could not connect to %1$s: %2$s', 'oonak-armenian-payments' ), $this->get_descriptor()->name, $err ),
				'data'  => array(),
			);
		}
		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body  = (string) wp_remote_retrieve_body( $response );
		$decoded   = json_decode( $raw_body, true );
		if ( $http_code < 200 || $http_code >= 300 || ! is_array( $decoded ) ) {
			$this->logger->error(
				sprintf( '%s IPay invalid response.', $this->get_descriptor()->name ),
				array(
					'url'       => $url,
					'http_code' => $http_code,
					'body'      => substr( $raw_body, 0, 400 ),
				)
			);
			return array(
				'ok'    => false,
				/* translators: 1: bank provider name, 2: HTTP status code. */
				'error' => sprintf( __( 'Unexpected %1$s response (HTTP %2$d).', 'oonak-armenian-payments' ), $this->get_descriptor()->name, $http_code ),
				'data'  => array(),
			);
		}
		return array(
			'ok'    => true,
			'error' => '',
			'data'  => $decoded,
		);
	}

	protected function resolve_credentials( array $config, $mode, $currency = 'AMD' ) {
		$slug         = $this->get_descriptor()->slug;
		$prefix       = ( 'live' === $mode ) ? 'live_' : 'test_';
		$default_base = ( 'live' === $mode ) ? $this->get_default_live_base_url() : $this->get_default_test_base_url();
		$raw_base     = (string) Settings::resolve_gateway_field( $slug, $prefix . 'base_url', isset( $config[ $prefix . 'base_url' ] ) ? (string) $config[ $prefix . 'base_url' ] : $default_base );
		if ( '' === trim( $raw_base ) && ! preg_match( '/[\x00-\x1f\x7f]/', $raw_base ) ) {
			$base_url = $default_base;
		} else {
			$base_url = Settings::validate_endpoint_url( $raw_base, array( 'arca.am', 'araratbank.am', 'conversebank.am', 'aeb.am' ), array( 443, 8443, 8444, 8445 ) );
		}
		$username  = trim( (string) Settings::resolve_gateway_field( $slug, $prefix . 'username', isset( $config[ $prefix . 'username' ] ) ? (string) $config[ $prefix . 'username' ] : '' ) );
		$password  = trim( (string) Settings::resolve_gateway_field( $slug, $prefix . 'password', isset( $config[ $prefix . 'password' ] ) ? (string) $config[ $prefix . 'password' ] : '' ) );
		$cur_lower = strtolower( (string) $currency );
		if ( 'live' === $mode && in_array( $cur_lower, array( 'usd', 'eur', 'rub' ), true ) ) {
			$cur_user = trim( (string) Settings::resolve_gateway_field( $slug, 'live_' . $cur_lower . '_username', isset( $config[ 'live_' . $cur_lower . '_username' ] ) ? (string) $config[ 'live_' . $cur_lower . '_username' ] : '' ) );
			$cur_pass = trim( (string) Settings::resolve_gateway_field( $slug, 'live_' . $cur_lower . '_password', isset( $config[ 'live_' . $cur_lower . '_password' ] ) ? (string) $config[ 'live_' . $cur_lower . '_password' ] : '' ) );
			if ( '' !== $cur_user && '' !== $cur_pass ) {
				$username = $cur_user;
				$password = $cur_pass; }
		}
		return array(
			'base_url' => $base_url,
			'username' => $username,
			'password' => $password,
		);
	}

	protected function map_language( $lang ) {
		$lang = strtolower( substr( (string) $lang, 0, 2 ) );
		if ( in_array( $lang, array( 'hy', 'am' ), true ) ) {
			return 'hy'; }
		if ( 'ru' === $lang ) {
			return 'ru'; }
		return 'en';
	}

	protected static function iso_to_alpha_currency( $iso ) {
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

	protected function extract_field( array $payload, array $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $payload[ $key ] ) && '' !== trim( (string) $payload[ $key ] ) ) {
				return trim( (string) $payload[ $key ] ); }
		}
		return '';
	}
}
