<?php
/**
 * FastShift Wallet Payment Provider.
 *
 * Implements:
 * - POST /vpos/order/register (Bearer Token auth, JSON body with UUID order_number, amount, description, callback_url)
 * - GET  /vpos/order/status/{order_number} (authoritative server-to-server verification on callback & Order Metabox status check)
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Fastshift;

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

class Fastshift_Provider implements Provider_Interface {

	const GATEWAY_ID = 'oonak_fastshift';
	const SLUG       = 'fastshift';

	const DEFAULT_TEST_BASE_URL = 'https://test-merchants.fastshift.am/api/en';
	const DEFAULT_LIVE_BASE_URL = 'https://merchants.fastshift.am/api/en';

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
				'name'                 => __( 'FastShift Wallet', 'oonak-armenian-payments' ),
				'default_title'        => __( 'FastShift', 'oonak-armenian-payments' ),
				'default_description'  => __( 'Pay quickly and securely via FastShift Wallet.', 'oonak-armenian-payments' ),
				'admin_description'    => __( 'FastShift Wallet REST vPOS integration with Bearer token authentication, UUID order registration, and live order status verification.', 'oonak-armenian-payments' ),
				'logo_file'            => 'fastshift.svg',
				'badge_files'          => array(),
				'supported_currencies' => array( 'AMD' ),
				'capabilities'         => array( 'products', 'status_check', 'redirect' ),
				'hdm_tender'           => 'card',
				'gateway_class'        => __NAMESPACE__ . '\\Fastshift_Gateway',
				'status'               => 'active',
				'brand_color'          => '#394187',
			)
		);
	}

	public function get_settings_fields() {
		return array(
			'section_test'      => array(
				'title'       => __( 'Test / Sandbox Credentials (FastShift)', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'Enter your FastShift sandbox Bearer Token issued by FastShift.', 'oonak-armenian-payments' ),
			),
			'test_base_url'     => array(
				'title'       => __( 'Test API Base URL', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => self::DEFAULT_TEST_BASE_URL,
				'placeholder' => self::DEFAULT_TEST_BASE_URL,
				'desc_tip'    => true,
				'description' => __( 'FastShift test API base URL without trailing slash.', 'oonak-armenian-payments' ),
			),
			'test_bearer_token' => array(
				'title'       => __( 'Test Bearer Token', 'oonak-armenian-payments' ),
				'type'        => 'password',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Test Authorization Bearer token provided by FastShift. Leave blank after saving to keep existing secret.', 'oonak-armenian-payments' ),
			),
			'section_live'      => array(
				'title'       => __( 'Live / Production Credentials (FastShift)', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'Used when Environment is Live. Also supports wp-config.php constant OONAK_AP_FASTSHIFT_LIVE_BEARER_TOKEN.', 'oonak-armenian-payments' ),
			),
			'live_base_url'     => array(
				'title'       => __( 'Live API Base URL', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => self::DEFAULT_LIVE_BASE_URL,
				'placeholder' => self::DEFAULT_LIVE_BASE_URL,
				'desc_tip'    => true,
				'description' => __( 'Production FastShift API base URL without trailing slash.', 'oonak-armenian-payments' ),
			),
			'live_bearer_token' => array(
				'title'       => __( 'Live Bearer Token', 'oonak-armenian-payments' ),
				'type'        => 'password',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Production FastShift Authorization Bearer token.', 'oonak-armenian-payments' ),
			),
		);
	}

	public function get_secret_field_keys() {
		return array( 'test_bearer_token', 'live_bearer_token' ); }

	public function is_configured( array $config, $mode ) {
		$creds = $this->resolve_credentials( $config, $mode );
		return '' !== $creds['base_url'] && '' !== $creds['bearer_token'];
	}

	public static function generate_uuid_v4() {
		$bytes    = random_bytes( 16 );
		$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
		$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
		return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $bytes ), 4 ) );
	}

	public function start_checkout( Checkout_Request $request, array $config ) {
		$creds = $this->resolve_credentials( $config, $request->mode );
		if ( ! $this->is_configured( $config, $request->mode ) ) {
			return Checkout_Response::failure( __( 'FastShift credentials are incomplete. Please check gateway settings.', 'oonak-armenian-payments' ), 'config_incomplete' );
		}
		if ( 'AMD' !== strtoupper( $request->currency ) ) {
			return Checkout_Response::failure( __( 'FastShift only supports AMD currency.', 'oonak-armenian-payments' ), 'unsupported_currency' );
		}

		$order_guid = self::generate_uuid_v4();
		$body       = array(
			'order_number' => $order_guid,
			'amount'       => (int) round( (float) $request->amount ),
			'description'  => mb_substr( sanitize_text_field( $request->description ), 0, 200, 'UTF-8' ),
			'callback_url' => $request->return_url,
		);

		$resp = $this->http_request( 'POST', $creds['base_url'] . '/vpos/order/register', $creds['bearer_token'], $body, $config );
		if ( ! $resp['ok'] ) {
			return Checkout_Response::failure( $resp['error'], 'http_error', $resp ); }

		$data         = $resp['data'];
		$api_status   = isset( $data['status'] ) ? strtoupper( (string) $data['status'] ) : '';
		$redirect_url = isset( $data['data']['redirect_url'] ) ? trim( (string) $data['data']['redirect_url'] ) : '';
		$returned_num = isset( $data['data']['order']['order_number'] ) ? trim( (string) $data['data']['order']['order_number'] ) : $order_guid;

		if ( 'OK' !== $api_status || '' === $redirect_url ) {
			$err_detail = isset( $data['errors'] ) ? wp_json_encode( $data['errors'] ) : ( isset( $data['message'] ) ? (string) $data['message'] : 'Unknown error' );
			/* translators: %s: FastShift error detail. */
			return Checkout_Response::failure( sprintf( __( 'FastShift order registration failed: %s', 'oonak-armenian-payments' ), $err_detail ), 'register_failed', $data );
		}

		$this->logger->info(
			'FastShift order registered.',
			array(
				'order_id'     => $request->order_id,
				'order_number' => $returned_num,
			)
		);

		return Checkout_Response::redirect(
			$redirect_url,
			$returned_num,
			array(
				'int_ref'      => $returned_num,
				'order_number' => $returned_num,
				'redirect_url' => $redirect_url,
				'response'     => $data,
			)
		);
	}

	public function handle_callback( array $payload, array $config, $context = 'callback' ) {
		$mode = ( isset( $config['environment'] ) && 'live' === $config['environment'] ) ? 'live' : 'test';
		if ( ! $this->is_configured( $config, $mode ) ) {
			return Transaction_Result::rejected( __( 'FastShift credentials are not configured.', 'oonak-armenian-payments' ), $payload );
		}
		$stored_tx    = isset( $config['_stored_tx'] ) && is_array( $config['_stored_tx'] ) ? $config['_stored_tx'] : null;
		$order_number = isset( $payload['order_number'] ) ? trim( (string) $payload['order_number'] ) : '';
		if ( '' === $order_number && $stored_tx ) {
			$order_number = ! empty( $stored_tx['int_ref'] ) ? (string) $stored_tx['int_ref'] : (string) $stored_tx['gateway_order_id'];
		}
		if ( '' === $order_number ) {
			return Transaction_Result::rejected( __( 'Missing FastShift order_number in callback payload.', 'oonak-armenian-payments' ), $payload );
		}
		return $this->query_order_status( $order_number, $config, $mode );
	}

	public function capture( array $transaction, $amount, array $config ) {
		return Transaction_Result::unsupported( __( 'FastShift settles wallet payments immediately and does not use separate pre-auth capture.', 'oonak-armenian-payments' ) );
	}

	public function refund( array $transaction, $amount, $reason, array $config ) {
		return Transaction_Result::unsupported( __( 'FastShift Merchant API does not expose an automated refund endpoint; process refunds via your FastShift merchant cabinet.', 'oonak-armenian-payments' ) );
	}

	public function fetch_status( array $transaction, array $config ) {
		$mode         = ( isset( $transaction['environment'] ) && 'live' === $transaction['environment'] ) ? 'live' : 'test';
		$order_number = ! empty( $transaction['int_ref'] ) ? trim( (string) $transaction['int_ref'] ) : ( isset( $transaction['gateway_order_id'] ) ? trim( (string) $transaction['gateway_order_id'] ) : '' );
		if ( '' === $order_number ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => __( 'Missing FastShift order_number for status lookup.', 'oonak-armenian-payments' ),
				)
			);
		}
		return $this->query_order_status( $order_number, $config, $mode );
	}

	public static function parse_status_response( array $data, $order_number ) {
		$api_status = isset( $data['status'] ) ? strtoupper( trim( (string) $data['status'] ) ) : '';
		if ( isset( $data['data']['order'] ) && is_array( $data['data']['order'] ) ) {
			$order_data = $data['data']['order'];
		} elseif ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
			$order_data = $data['data'];
		} else {
			$order_data = array();
		}

		$state      = isset( $order_data['status'] ) ? strtolower( trim( (string) $order_data['status'] ) ) : '';
		$raw_amount = isset( $order_data['amount'] ) ? str_replace( array( ' ', ',' ), array( '', '.' ), trim( (string) $order_data['amount'] ) ) : '';
		$amount     = ( '' !== $raw_amount && is_numeric( $raw_amount ) ) ? (float) $raw_amount : null;
		$tx_id      = isset( $order_data['id'] ) ? (string) $order_data['id'] : ( isset( $order_data['transaction_id'] ) ? (string) $order_data['transaction_id'] : '' );
		$currency   = ! empty( $order_data['currency'] ) ? strtoupper( trim( (string) $order_data['currency'] ) ) : 'AMD';
		if ( '051' === $currency ) {
			$currency = 'AMD';
		}

		if ( 'OK' !== $api_status ) {
			$err = isset( $data['errors'] ) ? wp_json_encode( $data['errors'] ) : ( isset( $data['message'] ) ? (string) $data['message'] : 'API error' );
			return new Transaction_Result(
				array(
					'verified'         => false,
					'status'           => Transaction_Result::STATUS_FAILED,
					'gateway_order_id' => $order_number,
					'int_ref'          => $order_number,
					'response_code'    => $api_status,
					/* translators: %s: FastShift status check error message. */
					'message'          => sprintf( __( 'FastShift status check failed: %s', 'oonak-armenian-payments' ), $err ),
					'raw'              => $data,
				)
			);
		}

		if ( ! empty( $order_data['order_number'] ) && ! hash_equals( (string) $order_number, trim( (string) $order_data['order_number'] ) ) ) {
			return Transaction_Result::rejected( __( 'FastShift order_number mismatch in status response.', 'oonak-armenian-payments' ), $data );
		}

		if ( '' === $state ) {
			return new Transaction_Result(
				array(
					'verified'         => false,
					'status'           => Transaction_Result::STATUS_FAILED,
					'gateway_order_id' => $order_number,
					'int_ref'          => $order_number,
					'message'          => __( 'FastShift status response did not include an order status.', 'oonak-armenian-payments' ),
					'raw'              => $data,
				)
			);
		}

		if ( in_array( $state, array( 'completed', 'paid', 'success', 'succeeded' ), true ) ) {
			$status = Transaction_Result::STATUS_COMPLETED;
			/* translators: %s: FastShift order UUID. */
			$message = sprintf( __( 'FastShift payment completed (Order: %s).', 'oonak-armenian-payments' ), $order_number );
		} elseif ( in_array( $state, array( 'pending', 'new', 'created', 'processing' ), true ) ) {
			$status = Transaction_Result::STATUS_PENDING;
			/* translators: %s: FastShift order status. */
			$message = sprintf( __( 'FastShift payment status is %s.', 'oonak-armenian-payments' ), $state );
		} else {
			$status = Transaction_Result::STATUS_FAILED;
			/* translators: %s: FastShift order status. */
			$message = sprintf( __( 'FastShift payment did not complete (status: %s).', 'oonak-armenian-payments' ), $state );
		}

		return new Transaction_Result(
			array(
				'verified'         => true,
				'status'           => $status,
				'gateway_order_id' => $order_number,
				'rrn'              => $tx_id,
				'int_ref'          => $order_number,
				'response_code'    => $state,
				'amount'           => $amount,
				'currency'         => $currency,
				'message'          => $message,
				'http_reply'       => 'OK',
				'http_status'      => 200,
				'raw'              => $data,
			)
		);
	}

	private function query_order_status( $order_number, array $config, $mode ) {
		$creds = $this->resolve_credentials( $config, $mode );
		if ( ! $this->is_configured( $config, $mode ) ) {
			return Transaction_Result::rejected( __( 'FastShift credentials are incomplete.', 'oonak-armenian-payments' ) );
		}
		$resp = $this->http_request( 'GET', $creds['base_url'] . '/vpos/order/status/' . rawurlencode( $order_number ), $creds['bearer_token'], null, $config );
		if ( ! $resp['ok'] ) {
			return new Transaction_Result(
				array(
					'verified'         => false,
					'status'           => Transaction_Result::STATUS_FAILED,
					'gateway_order_id' => $order_number,
					'int_ref'          => $order_number,
					'message'          => $resp['error'],
					'raw'              => $resp,
				)
			);
		}
		return self::parse_status_response( $resp['data'], $order_number );
	}

	private function http_request( $method, $url, $bearer_token, $body, array $config ) {
		unset( $config );
		$timeout = (int) $this->settings->get( 'http_timeout', 30 );
		$this->logger->debug(
			'FastShift API HTTP ' . $method,
			array(
				'url'  => $url,
				'body' => $body,
			)
		);
		$args = array(
			'method'      => $method,
			'timeout'     => max( 10, $timeout ),
			'redirection' => 0,
			'sslverify'   => true,
			'headers'     => array(
				'Content-Type'  => 'application/json; charset=UTF-8',
				'Accept'        => 'application/json',
				'Authorization' => 'Bearer ' . $bearer_token,
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body ); }
		$response = function_exists( 'wp_safe_remote_request' ) ? wp_safe_remote_request( $url, $args ) : wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			$err = $response->get_error_message();
			$this->logger->error(
				'FastShift HTTP error.',
				array(
					'url'   => $url,
					'error' => $err,
				)
			);
			return array(
				'ok'    => false,
				/* translators: %s: HTTP transport error message. */
				'error' => sprintf( __( 'Could not connect to FastShift: %s', 'oonak-armenian-payments' ), $err ),
				'data'  => array(),
			);
		}
		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body  = (string) wp_remote_retrieve_body( $response );
		$decoded   = json_decode( $raw_body, true );
		if ( $http_code < 200 || $http_code >= 300 || ! is_array( $decoded ) ) {
			$this->logger->error(
				'FastShift invalid HTTP response.',
				array(
					'url'       => $url,
					'http_code' => $http_code,
					'body'      => substr( $raw_body, 0, 400 ),
				)
			);
			return array(
				'ok'    => false,
				/* translators: %d: HTTP status code. */
				'error' => sprintf( __( 'Unexpected FastShift response (HTTP %d).', 'oonak-armenian-payments' ), $http_code ),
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
		$prefix       = ( 'live' === $mode ) ? 'live_' : 'test_';
		$default_base = ( 'live' === $mode ) ? self::DEFAULT_LIVE_BASE_URL : self::DEFAULT_TEST_BASE_URL;
		$raw_base     = (string) Settings::resolve_gateway_field( self::SLUG, $prefix . 'base_url', isset( $config[ $prefix . 'base_url' ] ) ? (string) $config[ $prefix . 'base_url' ] : $default_base );
		if ( '' === trim( $raw_base ) && ! preg_match( '/[\x00-\x1f\x7f]/', $raw_base ) ) {
			$base_url = $default_base;
		} else {
			$base_url = Settings::validate_endpoint_url( $raw_base, array( 'fastshift.am' ), array( 443 ) );
		}
		return array(
			'base_url'     => $base_url,
			'bearer_token' => trim( (string) Settings::resolve_gateway_field( self::SLUG, $prefix . 'bearer_token', isset( $config[ $prefix . 'bearer_token' ] ) ? (string) $config[ $prefix . 'bearer_token' ] : '' ) ),
		);
	}
}
