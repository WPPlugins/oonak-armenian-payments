<?php
/**
 * ACBA Bank WAY4 e-Commerce Gateway (Merchant CGI 3.5.3) Provider.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Acba_Way4;

use OonakArmenianPayments\Contracts\Provider_Interface;
use OonakArmenianPayments\Currency;
use OonakArmenianPayments\Data\Checkout_Request;
use OonakArmenianPayments\Data\Checkout_Response;
use OonakArmenianPayments\Data\Provider_Descriptor;
use OonakArmenianPayments\Data\Transaction_Result;
use OonakArmenianPayments\Logger;
use OonakArmenianPayments\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Acba_Way4_Provider implements Provider_Interface {

	const GATEWAY_ID = 'oonak_acba_way4';
	const SLUG       = 'acba-way4';

	const DEFAULT_TEST_URL = 'https://mpi-test.acba.am:8443/cgi-bin/cgi_link';
	const DEFAULT_LIVE_URL = 'https://mpi.acba.am/cgi-bin/cgi_link';

	const TRTYPE_PREAUTH    = '0';
	const TRTYPE_SALE       = '1';
	const TRTYPE_COMPLETION = '21';
	const TRTYPE_REVERSAL   = '24';

	private $logger;
	private $settings;

	public function __construct( Settings $settings, Logger $logger ) {
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	public function get_descriptor() {
		return new Provider_Descriptor(
			array(
				'gateway_id'           => self::GATEWAY_ID,
				'slug'                 => self::SLUG,
				'name'                 => __( 'ACBA Bank (WAY4)', 'oonak-armenian-payments' ),
				'default_title'        => __( 'Bank Card (ACBA Bank)', 'oonak-armenian-payments' ),
				'default_description'  => __( 'Pay securely with ArCa, Visa, Mastercard, or American Express via ACBA Bank WAY4 e-Gateway.', 'oonak-armenian-payments' ),
				'admin_description'    => __( 'Accept ArCa, Visa, Mastercard, and American Express online payments through ACBA Bank\'s own WAY4 e-Commerce Gateway (CGI 3.5.3). Supports Direct Purchase, Pre-Authorization & Capture (TRTYPE 21), Reversals/Refunds (TRTYPE 24), and EMV 3-D Secure v2.', 'oonak-armenian-payments' ),
				'logo_file'            => 'acba.svg',
				'badge_files'          => array( 'arca.svg', 'visa.svg', 'mastercard.svg', 'amex.svg' ),
				'supported_currencies' => array( 'AMD', 'USD', 'EUR', 'RUB' ),
				'capabilities'         => array( 'products', 'refunds', 'pre_auth', 'form_post', '3ds_m_info' ),
				'hdm_tender'           => 'card',
				'gateway_class'        => __NAMESPACE__ . '\\Acba_Way4_Gateway',
				'status'               => 'active',
				'brand_color'          => '#00843D',
			)
		);
	}

	public function get_settings_fields() {
		return array(
			'section_test'        => array(
				'title'       => __( 'Test / Sandbox Credentials (ACBA WAY4)', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'Enter the test credentials provided by ACBA Bank. Remember to share your server outbound IP with ACBA Bank for whitelisting (see WooCommerce → Oonak Payments → Diagnostics).', 'oonak-armenian-payments' ),
			),
			'test_gateway_url'    => array(
				'title'       => __( 'Test CGI URL', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => self::DEFAULT_TEST_URL,
				'placeholder' => self::DEFAULT_TEST_URL,
				'desc_tip'    => true,
				'description' => __( 'ACBA WAY4 test CGI endpoint URL (typically https://mpi-test.acba.am:8443/cgi-bin/cgi_link).', 'oonak-armenian-payments' ),
			),
			'test_merchant_id'    => array(
				'title'       => __( 'Test Merchant ID (MERCHANT)', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Merchant ID assigned by ACBA Bank (up to 15 characters).', 'oonak-armenian-payments' ),
			),
			'test_terminal_id'    => array(
				'title'       => __( 'Test Terminal ID (TERMINAL)', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( '8-character Terminal ID assigned by ACBA Bank.', 'oonak-armenian-payments' ),
			),
			'test_secret_key'     => array(
				'title'       => __( 'Test Merchant Password / MAC Key', 'oonak-armenian-payments' ),
				'type'        => 'password',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Secret signing key (merchantpass) issued by ACBA Bank for P_SIGN MAC calculation. Leave blank after saving to keep existing value.', 'oonak-armenian-payments' ),
			),
			'section_live'        => array(
				'title'       => __( 'Live / Production Credentials (ACBA WAY4)', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'Used when Environment is switched to Live. Can also be supplied via wp-config.php constants (OONAK_AP_ACBA_WAY4_LIVE_MERCHANT_ID, etc.).', 'oonak-armenian-payments' ),
			),
			'live_gateway_url'    => array(
				'title'       => __( 'Live CGI URL', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => self::DEFAULT_LIVE_URL,
				'placeholder' => self::DEFAULT_LIVE_URL,
				'desc_tip'    => true,
				'description' => __( 'Production ACBA WAY4 CGI endpoint URL provided by the bank upon go-live.', 'oonak-armenian-payments' ),
			),
			'live_merchant_id'    => array(
				'title'       => __( 'Live Merchant ID (MERCHANT)', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Production Merchant ID assigned by ACBA Bank.', 'oonak-armenian-payments' ),
			),
			'live_terminal_id'    => array(
				'title'       => __( 'Live Terminal ID (TERMINAL)', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Production 8-character Terminal ID assigned by ACBA Bank.', 'oonak-armenian-payments' ),
			),
			'live_secret_key'     => array(
				'title'       => __( 'Live Merchant Password / MAC Key', 'oonak-armenian-payments' ),
				'type'        => 'password',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Production secret signing key (merchantpass) issued by ACBA Bank.', 'oonak-armenian-payments' ),
			),
			'section_protocol'    => array(
				'title'       => __( 'WAY4 Protocol & Merchant Options', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'Fine-tune transaction flow, MAC signing parameters, and merchant metadata sent to WAY4.', 'oonak-armenian-payments' ),
			),
			'transaction_mode'    => array(
				'title'       => __( 'Transaction Mode', 'oonak-armenian-payments' ),
				'type'        => 'select',
				'default'     => 'sale',
				'desc_tip'    => true,
				'description' => __( 'Direct Purchase (TRTYPE=1) charges immediately. Pre-Authorization (TRTYPE=0) holds funds until captured via Sales Completion (TRTYPE=21).', 'oonak-armenian-payments' ),
				'options'     => array(
					'sale'    => __( 'Direct Purchase / Immediate Sale (TRTYPE = 1)', 'oonak-armenian-payments' ),
					'preauth' => __( 'Pre-Authorization Hold + Capture (TRTYPE = 0 → 21)', 'oonak-armenian-payments' ),
				),
			),
			'auto_capture_status' => array(
				'title'       => __( 'Auto-Capture Pre-Auth On Status', 'oonak-armenian-payments' ),
				'type'        => 'select',
				'default'     => 'none',
				'desc_tip'    => true,
				'description' => __( 'Only applies when Transaction Mode is Pre-Authorization. Automatically sends TRTYPE=21 Sales Completion when an order moves to the chosen status.', 'oonak-armenian-payments' ),
				'options'     => array(
					'none'       => __( 'Manual capture only (from Order Metabox)', 'oonak-armenian-payments' ),
					'processing' => __( 'Automatically capture when status becomes Processing', 'oonak-armenian-payments' ),
					'completed'  => __( 'Automatically capture when status becomes Completed', 'oonak-armenian-payments' ),
				),
			),
			'mac_algorithm'       => array(
				'title'       => __( 'MAC Algorithm (P_SIGN)', 'oonak-armenian-payments' ),
				'type'        => 'select',
				'default'     => 'sha1',
				'desc_tip'    => true,
				'description' => __( 'OpenWay WAY4 default is HMAC-SHA1. Switch only if ACBA Bank configured a different algorithm for your terminal.', 'oonak-armenian-payments' ),
				'options'     => array(
					'sha1'   => __( 'HMAC-SHA1 (WAY4 Default)', 'oonak-armenian-payments' ),
					'sha256' => __( 'HMAC-SHA256', 'oonak-armenian-payments' ),
					'sha512' => __( 'HMAC-SHA512', 'oonak-armenian-payments' ),
				),
			),
			'secret_key_format'   => array(
				'title'       => __( 'Secret Key Encoding', 'oonak-armenian-payments' ),
				'type'        => 'select',
				'default'     => 'auto',
				'desc_tip'    => true,
				'description' => __( 'Auto decodes hex strings (32+ hex chars) to binary bytes and uses alphanumeric merchantpass values as raw ASCII bytes.', 'oonak-armenian-payments' ),
				'options'     => array(
					'auto' => __( 'Auto-detect (Recommended)', 'oonak-armenian-payments' ),
					'raw'  => __( 'Raw ASCII / UTF-8 Password (merchantpass)', 'oonak-armenian-payments' ),
					'hex'  => __( 'Hexadecimal Secret Key (hex2bin)', 'oonak-armenian-payments' ),
				),
			),
			'merchant_name'       => array(
				'title'       => __( 'Merchant Name (MERCH_NAME)', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'placeholder' => function_exists( 'get_bloginfo' ) ? get_bloginfo( 'name' ) : '',
				'desc_tip'    => true,
				'description' => __( 'Recognizable store name displayed on the bank payment page (max 50 characters). Defaults to WordPress site title.', 'oonak-armenian-payments' ),
			),
			'merchant_url'        => array(
				'title'       => __( 'Merchant URL (MERCH_URL)', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'placeholder' => function_exists( 'home_url' ) ? home_url( '/' ) : '',
				'desc_tip'    => true,
				'description' => __( 'Primary merchant website URL (max 250 characters). Defaults to WordPress Home URL.', 'oonak-armenian-payments' ),
			),
			'notification_email'  => array(
				'title'       => __( 'Notification Email (EMAIL)', 'oonak-armenian-payments' ),
				'type'        => 'email',
				'default'     => '',
				'placeholder' => function_exists( 'get_option' ) ? (string) get_option( 'admin_email', '' ) : '',
				'desc_tip'    => true,
				'description' => __( 'Optional email address where WAY4 can send backup transaction result notifications (max 80 chars).', 'oonak-armenian-payments' ),
			),
			'country_code'        => array(
				'title'       => __( 'Store Country Code (COUNTRY)', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => 'AM',
				'desc_tip'    => true,
				'description' => __( '2-letter ISO country code (AM for Armenia). Leave empty to omit.', 'oonak-armenian-payments' ),
			),
			'merch_gmt'           => array(
				'title'       => __( 'Merchant GMT Offset (MERCH_GMT)', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '+4',
				'desc_tip'    => true,
				'description' => __( 'Merchant UTC/GMT timezone offset (e.g. +4 for Yerevan / Armenia). Leave empty to omit.', 'oonak-armenian-payments' ),
			),
			'send_m_info'         => array(
				'title'       => __( 'EMV 3-D Secure v2 (M_INFO)', 'oonak-armenian-payments' ),
				'type'        => 'checkbox',
				'label'       => __( 'Send Base64-encoded browser & billing metadata in M_INFO (Spec Section 3.3)', 'oonak-armenian-payments' ),
				'default'     => 'yes',
				'desc_tip'    => true,
				'description' => __( 'Improves 3-D Secure v2 frictionless authentication rates with issuing banks.', 'oonak-armenian-payments' ),
			),
		);
	}

	public function get_secret_field_keys() {
		return array( 'test_secret_key', 'live_secret_key' ); }

	public function is_configured( array $config, $mode ) {
		$creds = $this->resolve_credentials( $config, $mode );
		return '' !== $creds['gateway_url'] && '' !== $creds['merchant_id'] && '' !== $creds['terminal_id'] && '' !== $creds['secret_key'];
	}

	public function resolve_credentials( array $config, $mode ) {
		$prefix      = ( 'live' === $mode ) ? 'live_' : 'test_';
		$default_url = ( 'live' === $mode ) ? self::DEFAULT_LIVE_URL : self::DEFAULT_TEST_URL;
		$raw_url     = (string) Settings::resolve_gateway_field( self::SLUG, $prefix . 'gateway_url', isset( $config[ $prefix . 'gateway_url' ] ) ? $config[ $prefix . 'gateway_url' ] : $default_url );
		if ( '' === trim( $raw_url ) && ! preg_match( '/[\x00-\x1f\x7f]/', $raw_url ) ) {
			$gateway_url = $default_url;
		} else {
			$gateway_url = Settings::validate_endpoint_url( $raw_url, array( 'acba.am' ), array( 443, 8443 ), false );
		}
		return array(
			'gateway_url'       => $gateway_url,
			'merchant_id'       => trim( Settings::resolve_gateway_field( self::SLUG, $prefix . 'merchant_id', isset( $config[ $prefix . 'merchant_id' ] ) ? $config[ $prefix . 'merchant_id' ] : '' ) ),
			'terminal_id'       => trim( Settings::resolve_gateway_field( self::SLUG, $prefix . 'terminal_id', isset( $config[ $prefix . 'terminal_id' ] ) ? $config[ $prefix . 'terminal_id' ] : '' ) ),
			'secret_key'        => trim( Settings::resolve_gateway_field( self::SLUG, $prefix . 'secret_key', isset( $config[ $prefix . 'secret_key' ] ) ? $config[ $prefix . 'secret_key' ] : '' ) ),
			'mac_algorithm'     => isset( $config['mac_algorithm'] ) ? (string) $config['mac_algorithm'] : 'sha1',
			'secret_key_format' => isset( $config['secret_key_format'] ) ? (string) $config['secret_key_format'] : 'auto',
		);
	}

	public function start_checkout( Checkout_Request $request, array $config ) {
		$creds = $this->resolve_credentials( $config, $request->mode );
		if ( ! $this->is_configured( $config, $request->mode ) ) {
			return Checkout_Response::failure( __( 'ACBA Bank WAY4 credentials are incomplete for the selected environment.', 'oonak-armenian-payments' ), 'NOT_CONFIGURED' ); }
		if ( $request->amount <= 0 ) {
			return Checkout_Response::failure( __( 'Payment amount must be greater than zero.', 'oonak-armenian-payments' ), 'INVALID_AMOUNT' ); }
		$order_num = preg_replace( '/\D+/', '', (string) $request->gateway_order_id );
		if ( strlen( $order_num ) < 6 ) {
			$order_num = str_pad( $order_num, 6, '0', STR_PAD_LEFT ); }
		$order_num     = substr( $order_num, 0, 32 );
		$trtype        = ( isset( $config['transaction_mode'] ) && 'preauth' === $config['transaction_mode'] ) ? self::TRTYPE_PREAUTH : self::TRTYPE_SALE;
		$amount_str    = (string) apply_filters( 'oonak_ap_acba_way4_amount', Currency::format_decimal( $request->amount, 2 ), $request, $config );
		$merch_name    = ! empty( $config['merchant_name'] ) ? (string) $config['merchant_name'] : $request->merchant_name;
		$merch_url     = ! empty( $config['merchant_url'] ) ? (string) $config['merchant_url'] : $request->merchant_url;
		$email         = ! empty( $config['notification_email'] ) ? (string) $config['notification_email'] : '';
		$country       = isset( $config['country_code'] ) ? strtoupper( trim( (string) $config['country_code'] ) ) : 'AM';
		$merch_gmt     = isset( $config['merch_gmt'] ) ? trim( (string) $config['merch_gmt'] ) : '+4';
		$signed_fields = array(
			'AMOUNT'     => substr( $amount_str, 0, 12 ),
			'CURRENCY'   => substr( strtoupper( $request->currency ), 0, 3 ),
			'ORDER'      => $order_num,
			'DESC'       => $this->truncate_ascii_safe( $request->description, 50 ),
			'MERCH_NAME' => $this->truncate_ascii_safe( $merch_name, 50 ),
			'MERCH_URL'  => substr( trim( $merch_url ), 0, 250 ),
			'MERCHANT'   => substr( $creds['merchant_id'], 0, 15 ),
			'TERMINAL'   => substr( $creds['terminal_id'], 0, 8 ),
			'EMAIL'      => substr( trim( $email ), 0, 80 ),
			'TRTYPE'     => $trtype,
			'COUNTRY'    => substr( $country, 0, 2 ),
			'MERCH_GMT'  => substr( $merch_gmt, 0, 5 ),
			'TIMESTAMP'  => Acba_Way4_Signer::utc_timestamp(),
			'NONCE'      => Acba_Way4_Signer::generate_nonce( 16 ),
			'BACKREF'    => substr( trim( $request->return_url ), 0, 250 ),
		);
		$signed_fields = (array) apply_filters( 'oonak_ap_acba_way4_auth_fields', $signed_fields, $request, $config );
		$p_sign        = Acba_Way4_Signer::sign_fields( $signed_fields, Acba_Way4_Signer::AUTH_REQUEST_FIELDS, $creds['secret_key'], $creds['mac_algorithm'], $creds['secret_key_format'] );
		$form_fields   = array();
		foreach ( $signed_fields as $key => $value ) {
			if ( '' !== (string) $value ) {
				$form_fields[ $key ] = (string) $value; }
		}
		$form_fields['P_SIGN'] = $p_sign;
		if ( ! isset( $config['send_m_info'] ) || 'yes' === $config['send_m_info'] || true === $config['send_m_info'] ) {
			$m_info = $this->build_m_info( $request );
			if ( '' !== $m_info ) {
				$form_fields['M_INFO'] = $m_info; }
		}
		if ( '' !== $request->language ) {
			$form_fields['LANG'] = $this->map_language( $request->language ); }
		$this->logger->info(
			'ACBA WAY4 checkout form prepared.',
			array(
				'order_id'         => $request->order_id,
				'gateway_order_id' => $order_num,
				'trtype'           => $trtype,
				'amount'           => $signed_fields['AMOUNT'],
				'currency'         => $signed_fields['CURRENCY'],
				'terminal'         => $signed_fields['TERMINAL'],
				'mode'             => $request->mode,
			)
		);
		return Checkout_Response::form_post( $creds['gateway_url'], $form_fields, $order_num, $trtype, $form_fields );
	}

	public function handle_callback( array $payload, array $config, $context = 'callback' ) {
		$allowed_keys = array(
			'TERMINAL',
			'TRTYPE',
			'ORDER',
			'AMOUNT',
			'CURRENCY',
			'ACTION',
			'RC',
			'APPROVAL',
			'RRN',
			'INT_REF',
			'TIMESTAMP',
			'NONCE',
			'P_SIGN',
			'CARD',
			'MASKED_CARD',
			'ECI',
			'STATUS',
			'TEXT',
			'DESC',
			'MERCHANT',
			'MERCH_NAME',
			'MERCH_URL',
			'EMAIL',
			'COUNTRY',
			'MERCH_GMT',
			'BACKREF',
		);
		$data         = array();
		foreach ( $payload as $k => $v ) {
			if ( is_scalar( $v ) ) {
				$upper_key = strtoupper( sanitize_text_field( (string) $k ) );
				if ( in_array( $upper_key, $allowed_keys, true ) ) {
					$data[ $upper_key ] = sanitize_text_field( (string) $v );
				}
			}
		}
		$mode  = ( isset( $config['environment'] ) && 'live' === $config['environment'] ) ? 'live' : 'test';
		$creds = $this->resolve_credentials( $config, $mode );
		if ( ! $this->is_configured( $config, $mode ) ) {
			return Transaction_Result::rejected( __( 'ACBA Bank WAY4 credentials are not configured.', 'oonak-armenian-payments' ), $data );
		}
		if ( empty( $data['ORDER'] ) || ! isset( $data['ACTION'] ) ) {
			return Transaction_Result::rejected( __( 'Missing required WAY4 callback parameters (ORDER / ACTION).', 'oonak-armenian-payments' ), $data );
		}
		if ( empty( $data['TERMINAL'] ) || '' === $creds['terminal_id'] || ! hash_equals( $creds['terminal_id'], $data['TERMINAL'] ) ) {
			$this->logger->warning(
				'ACBA WAY4 callback terminal mismatch.',
				array(
					'expected_terminal' => $creds['terminal_id'],
					'received_terminal' => isset( $data['TERMINAL'] ) ? $data['TERMINAL'] : '',
					'order'             => $data['ORDER'],
				)
			);
			return Transaction_Result::rejected( __( 'Terminal ID mismatch in ACBA WAY4 response.', 'oonak-armenian-payments' ), $data );
		}
		$received_sign = isset( $data['P_SIGN'] ) ? $data['P_SIGN'] : '';
		$mac_fields    = (array) apply_filters( 'oonak_ap_acba_way4_response_mac_fields', Acba_Way4_Signer::RESPONSE_FIELDS, $data, $config );
		if ( ! Acba_Way4_Signer::verify_fields( $data, $mac_fields, $received_sign, $creds['secret_key'], $creds['mac_algorithm'], $creds['secret_key_format'] ) ) {
			$this->logger->error(
				'ACBA WAY4 callback P_SIGN verification failed.',
				array(
					'order'   => $data['ORDER'],
					'action'  => $data['ACTION'],
					'rc'      => isset( $data['RC'] ) ? $data['RC'] : '',
					'context' => $context,
				)
			);
			return Transaction_Result::rejected( __( 'Invalid ACBA WAY4 cryptographic signature (P_SIGN).', 'oonak-armenian-payments' ), $data );
		}
		return $this->map_gateway_response( $data, true );
	}

	public function capture( array $transaction, $amount, array $config ) {
		return $this->send_backoffice_request( self::TRTYPE_COMPLETION, $transaction, $amount, $config ); }
	public function refund( array $transaction, $amount, $reason, array $config ) {
		return $this->send_backoffice_request( self::TRTYPE_REVERSAL, $transaction, $amount, $config ); }
	public function fetch_status( array $transaction, array $config ) {
		return Transaction_Result::unsupported( __( 'ACBA WAY4 CGI 3.5.3 delivers transaction results via signed BACKREF/HTTP callback rather than a polling status endpoint.', 'oonak-armenian-payments' ) ); }

	private function send_backoffice_request( $trtype, array $transaction, $amount, array $config ) {
		$mode  = ! empty( $transaction['environment'] ) ? (string) $transaction['environment'] : ( ( isset( $config['environment'] ) && 'live' === $config['environment'] ) ? 'live' : 'test' );
		$creds = $this->resolve_credentials( $config, $mode );
		if ( ! $this->is_configured( $config, $mode ) ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => __( 'ACBA Bank WAY4 credentials are not configured.', 'oonak-armenian-payments' ),
				)
			); }
		$rrn     = isset( $transaction['rrn'] ) ? trim( (string) $transaction['rrn'] ) : '';
		$int_ref = isset( $transaction['int_ref'] ) ? trim( (string) $transaction['int_ref'] ) : '';
		$order   = isset( $transaction['gateway_order_id'] ) ? trim( (string) $transaction['gateway_order_id'] ) : '';
		$curr    = ! empty( $transaction['currency'] ) ? strtoupper( (string) $transaction['currency'] ) : 'AMD';
		if ( '' === $order || '' === $rrn || '' === $int_ref ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => __( 'Cannot complete/reverse transaction: missing ORDER, RRN, or INT_REF from original authorization.', 'oonak-armenian-payments' ),
				)
			); }
		$fields           = array(
			'ORDER'     => $order,
			'AMOUNT'    => Currency::format_decimal( $amount, 2 ),
			'CURRENCY'  => substr( $curr, 0, 3 ),
			'RRN'       => $rrn,
			'INT_REF'   => $int_ref,
			'TRTYPE'    => (string) $trtype,
			'TERMINAL'  => $creds['terminal_id'],
			'TIMESTAMP' => Acba_Way4_Signer::utc_timestamp(),
			'NONCE'     => Acba_Way4_Signer::generate_nonce( 16 ),
		);
		$fields['P_SIGN'] = Acba_Way4_Signer::sign_fields( $fields, Acba_Way4_Signer::COMPLETION_REQUEST_FIELDS, $creds['secret_key'], $creds['mac_algorithm'], $creds['secret_key_format'] );
		$timeout          = (int) $this->settings->get( 'http_timeout', 30 );
		$post_args        = array(
			'timeout'     => $timeout,
			'redirection' => 0,
			'sslverify'   => true,
			'body'        => $fields,
			'headers'     => array( 'Content-Type' => 'application/x-www-form-urlencoded; charset=UTF-8' ),
		);
		$response         = function_exists( 'wp_safe_remote_post' )
			? wp_safe_remote_post( $creds['gateway_url'], $post_args )
			: wp_remote_post( $creds['gateway_url'], $post_args );
		if ( is_wp_error( $response ) ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'trtype'   => $trtype,
					/* translators: %s: HTTP transport error message. */
					'message'  => sprintf( __( 'Could not reach ACBA WAY4 gateway: %s', 'oonak-armenian-payments' ), $response->get_error_message() ),
				)
			); }
		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$body      = (string) wp_remote_retrieve_body( $response );
		$parsed    = $this->parse_backoffice_response_body( $body );
		if ( empty( $parsed ) || ! isset( $parsed['ACTION'] ) ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'trtype'   => $trtype,
					/* translators: %d: HTTP status code. */
					'message'  => sprintf( __( 'Unexpected response from ACBA WAY4 gateway (HTTP %d). Check Oonak Payments logs.', 'oonak-armenian-payments' ), $http_code ),
					'raw'      => array(
						'http_code' => $http_code,
						'body'      => substr( $body, 0, 1000 ),
					),
				)
			); }
		if ( empty( $parsed['P_SIGN'] ) ) {
			return Transaction_Result::rejected( __( 'Missing P_SIGN signature in ACBA WAY4 backoffice response.', 'oonak-armenian-payments' ), $parsed );
		}
		$mac_fields = (array) apply_filters( 'oonak_ap_acba_way4_response_mac_fields', Acba_Way4_Signer::RESPONSE_FIELDS, $parsed, $config );
		$verified   = Acba_Way4_Signer::verify_fields( $parsed, $mac_fields, $parsed['P_SIGN'], $creds['secret_key'], $creds['mac_algorithm'], $creds['secret_key_format'] );
		if ( ! $verified ) {
			return Transaction_Result::rejected( __( 'Invalid P_SIGN signature in ACBA WAY4 backoffice response.', 'oonak-armenian-payments' ), $parsed );
		}
		if ( ! empty( $parsed['ORDER'] ) && ! hash_equals( $order, (string) $parsed['ORDER'] ) ) {
			return Transaction_Result::rejected( __( 'ORDER mismatch in ACBA WAY4 backoffice response.', 'oonak-armenian-payments' ), $parsed );
		}
		if ( empty( $parsed['TRTYPE'] ) ) {
			$parsed['TRTYPE'] = (string) $trtype; }
		return $this->map_gateway_response( $parsed, $verified );
	}

	public function parse_backoffice_response_body( $body ) {
		$trimmed = trim( (string) $body );
		if ( '' === $trimmed ) {
			return array(); }
		$result = array();
		if ( false !== stripos( $trimmed, '<input' ) && preg_match_all( '/<input\b[^>]*>/i', $trimmed, $matches ) ) {
			foreach ( $matches[0] as $tag ) {
				$name  = preg_match( '/\bname=["\']([^"\']+)["\']/i', $tag, $nm ) ? strtoupper( trim( html_entity_decode( $nm[1], ENT_QUOTES, 'UTF-8' ) ) ) : '';
				$value = preg_match( '/\bvalue=["\']([^"\']*)["\']/i', $tag, $vm ) ? trim( html_entity_decode( $vm[1], ENT_QUOTES, 'UTF-8' ) ) : '';
				if ( '' !== $name ) {
					$result[ $name ] = $value; }
			}
			if ( ! empty( $result ) ) {
				return $result; }
		}
		parse_str( (string) preg_replace( '/\r\n|\r|\n/', '&', $trimmed ), $parsed );
		if ( is_array( $parsed ) ) {
			foreach ( $parsed as $k => $v ) {
				if ( is_scalar( $v ) ) {
					$result[ strtoupper( trim( (string) $k ) ) ] = trim( (string) $v ); }
			}
		}
		return $result;
	}

	private function map_gateway_response( array $data, $verified ) {
		$action = isset( $data['ACTION'] ) ? trim( (string) $data['ACTION'] ) : '';
		$rc     = isset( $data['RC'] ) ? trim( (string) $data['RC'] ) : '';
		$trtype = isset( $data['TRTYPE'] ) ? trim( (string) $data['TRTYPE'] ) : '';
		if ( '0' === $action && ( '' === $rc || '00' === $rc ) ) {
			$status = ( self::TRTYPE_PREAUTH === $trtype ) ? Transaction_Result::STATUS_AUTHORIZED : ( ( self::TRTYPE_REVERSAL === $trtype ) ? Transaction_Result::STATUS_REFUNDED : Transaction_Result::STATUS_COMPLETED );
		} elseif ( '1' === $action ) {
			$status = Transaction_Result::STATUS_DUPLICATE;
		} else {
			$status = Transaction_Result::STATUS_FAILED;
		}
		$card_masked = '';
		foreach ( array( 'MASKED_CARD', 'CARD', 'PAN' ) as $card_key ) {
			if ( ! empty( $data[ $card_key ] ) ) {
				$card_masked = (string) $data[ $card_key ];
				break; }
		}
		return new Transaction_Result(
			array(
				'verified'         => (bool) $verified,
				'status'           => $status,
				'gateway_order_id' => isset( $data['ORDER'] ) ? $data['ORDER'] : '',
				'rrn'              => isset( $data['RRN'] ) ? $data['RRN'] : '',
				'int_ref'          => isset( $data['INT_REF'] ) ? $data['INT_REF'] : '',
				'approval_code'    => isset( $data['APPROVAL'] ) ? $data['APPROVAL'] : '',
				'trtype'           => $trtype,
				'action_code'      => $action,
				'response_code'    => $rc,
				'amount'           => isset( $data['AMOUNT'] ) && '' !== $data['AMOUNT'] ? (float) $data['AMOUNT'] : null,
				'currency'         => isset( $data['CURRENCY'] ) ? $data['CURRENCY'] : '',
				'card_masked'      => $card_masked,
				'message'          => Acba_Way4_Errors::format( $action, $rc ),
				'http_reply'       => 'OK',
				'http_status'      => 200,
				'raw'              => $data,
			)
		);
	}

	public function build_m_info( Checkout_Request $request ) {
		$extra        = is_array( $request->extra ) ? $request->extra : array();
		$info         = array();
		$allowed_keys = array( 'browserLanguage', 'browserColorDepth', 'browserScreenHeight', 'browserScreenWidth', 'browserTZ', 'browserUserAgent', 'browserIP', 'browserAcceptHeader', 'browserJavaEnabled', 'browserJavascriptEnabled', 'billAddrCity', 'billAddrCountry', 'billAddrLine1', 'billAddrLine2', 'billAddrPostCode', 'billAddrState', 'shipAddrCity', 'shipAddrCountry', 'shipAddrLine1', 'shipAddrLine2', 'shipAddrPostCode', 'shipAddrState' );
		foreach ( $allowed_keys as $key ) {
			if ( isset( $extra[ $key ] ) && '' !== $extra[ $key ] && null !== $extra[ $key ] ) {
				$info[ $key ] = is_bool( $extra[ $key ] ) ? $extra[ $key ] : (string) $extra[ $key ]; }
		}
		if ( empty( $info ) ) {
			return ''; }
		$json = wp_json_encode( $info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) || '' === $json ) {
			return ''; }
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required by OpenWay WAY4 EMV 3DS v2 M_INFO specification.
		$encoded = base64_encode( $json );
		return strlen( $encoded ) <= 35000 ? $encoded : '';
	}

	private function map_language( $lang ) {
		$short = strtolower( substr( trim( (string) $lang ), 0, 2 ) );
		if ( 'hy' === $short || 'am' === $short ) {
			return 'hy'; }
		if ( 'ru' === $short ) {
			return 'ru'; }
		return 'en';
	}

	private function truncate_ascii_safe( $text, $max_bytes ) {
		$clean = preg_replace( '/\s{2,}/', ' ', (string) preg_replace( '/[\r\n\t]+/', ' ', trim( (string) $text ) ) );
		if ( strlen( $clean ) <= $max_bytes ) {
			return $clean; }
		return function_exists( 'mb_strcut' ) ? trim( mb_strcut( $clean, 0, $max_bytes, 'UTF-8' ) ) : trim( substr( $clean, 0, $max_bytes ) );
	}
}
