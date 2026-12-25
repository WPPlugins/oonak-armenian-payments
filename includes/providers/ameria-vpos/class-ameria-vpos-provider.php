<?php
/**
 * Ameriabank vPOS 3.1 REST Payment Provider.
 *
 * Implements:
 * - POST /api/VPOS/InitPayment (register payment & redirect to /Payments/Pay?id=...&lang=...)
 * - POST /api/VPOS/GetPaymentDetails (server-to-server authoritative verification on BackURL & status check)
 * - POST /api/VPOS/ConfirmPayment (Pre-Authorization capture)
 * - POST /api/VPOS/CancelPayment & /api/VPOS/RefundPayment (cancellation within 72h & partial/full refunds)
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Ameria_Vpos;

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

/**
 * Ameriabank vPOS 3.1 REST gateway protocol adapter.
 */
class Ameria_Vpos_Provider implements Provider_Interface {

	const GATEWAY_ID = 'oonak_ameria_vpos';
	const SLUG       = 'ameria-vpos';

	const DEFAULT_TEST_BASE_URL = 'https://servicestest.ameriabank.am/VPOS';
	const DEFAULT_LIVE_BASE_URL = 'https://services.ameriabank.am/VPOS';

	/**
	 * Supported Ameriabank vPOS ISO 4217 numeric currency codes.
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
				'name'                 => __( 'Ameriabank (vPOS 3.1)', 'oonak-armenian-payments' ),
				'default_title'        => __( 'Bank Card (Ameriabank)', 'oonak-armenian-payments' ),
				'default_description'  => __( 'Pay securely with ArCa, Visa, or Mastercard via Ameriabank vPOS 3.1.', 'oonak-armenian-payments' ),
				'admin_description'    => __( 'Ameriabank vPOS 3.1 REST gateway (ArCa, Visa, Mastercard) supporting InitPayment, authoritative GetPaymentDetails verification, Pre-Auth ConfirmPayment, CancelPayment, and partial/full RefundPayment.', 'oonak-armenian-payments' ),
				'logo_file'            => 'ameria.svg',
				'badge_files'          => array( 'arca.svg', 'visa.svg', 'mastercard.svg' ),
				'supported_currencies' => array( 'AMD', 'USD', 'EUR', 'RUB' ),
				'capabilities'         => array( 'products', 'refunds', 'pre_auth', 'status_check', 'redirect' ),
				'hdm_tender'           => 'card',
				'gateway_class'        => __NAMESPACE__ . '\\Ameria_Vpos_Gateway',
				'status'               => 'active',
				'brand_color'          => '#008C45',
			)
		);
	}

	public function get_settings_fields() {
		return array(
			'section_test'         => array(
				'title'       => __( 'Test / Sandbox Credentials (Ameriabank vPOS)', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'Enter the vPOS 3.1 test credentials provided by Ameriabank. If Ameriabank assigned a specific numeric test OrderID range (e.g., 2800000–2899999), set Test OrderID Offset below.', 'oonak-armenian-payments' ),
			),
			'test_base_url'        => array(
				'title'       => __( 'Test vPOS Base URL', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => self::DEFAULT_TEST_BASE_URL,
				'placeholder' => self::DEFAULT_TEST_BASE_URL,
				'desc_tip'    => true,
				'description' => __( 'Base URL without trailing slash (default: https://servicestest.ameriabank.am/VPOS).', 'oonak-armenian-payments' ),
			),
			'test_client_id'       => array(
				'title'       => __( 'Test ClientID', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Merchant ClientID UUID issued by Ameriabank for sandbox testing.', 'oonak-armenian-payments' ),
			),
			'test_username'        => array(
				'title'       => __( 'Test Username', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Test vPOS API Username.', 'oonak-armenian-payments' ),
			),
			'test_password'        => array(
				'title'       => __( 'Test Password', 'oonak-armenian-payments' ),
				'type'        => 'password',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Test vPOS API Password. Leave blank after saving to keep existing secret.', 'oonak-armenian-payments' ),
			),
			'test_order_id_offset' => array(
				'title'       => __( 'Test OrderID Offset', 'oonak-armenian-payments' ),
				'type'        => 'number',
				'default'     => '0',
				'desc_tip'    => true,
				'description' => __( 'Optional starting integer assigned by Ameriabank for sandbox OrderIDs (e.g., 2800000). Added to a unique 32-bit integer derived from the WooCommerce order.', 'oonak-armenian-payments' ),
			),
			'section_live'         => array(
				'title'       => __( 'Live / Production Credentials (Ameriabank vPOS)', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'Used when Environment is switched to Live. Can also be supplied via wp-config.php constants (OONAK_AP_AMERIA_VPOS_LIVE_CLIENT_ID, etc.).', 'oonak-armenian-payments' ),
			),
			'live_base_url'        => array(
				'title'       => __( 'Live vPOS Base URL', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => self::DEFAULT_LIVE_BASE_URL,
				'placeholder' => self::DEFAULT_LIVE_BASE_URL,
				'desc_tip'    => true,
				'description' => __( 'Production base URL (default: https://services.ameriabank.am/VPOS).', 'oonak-armenian-payments' ),
			),
			'live_client_id'       => array(
				'title'       => __( 'Live ClientID', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Production Merchant ClientID UUID.', 'oonak-armenian-payments' ),
			),
			'live_username'        => array(
				'title'       => __( 'Live Username', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Production vPOS API Username.', 'oonak-armenian-payments' ),
			),
			'live_password'        => array(
				'title'       => __( 'Live Password', 'oonak-armenian-payments' ),
				'type'        => 'password',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Production vPOS API Password.', 'oonak-armenian-payments' ),
			),
			'section_protocol'     => array(
				'title'       => __( 'vPOS 3.1 Protocol Options', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'Session timeout, pre-authorization auto-capture, and TLS verification settings.', 'oonak-armenian-payments' ),
			),
			'session_timeout'      => array(
				'title'             => __( 'Payment Session Timeout (seconds)', 'oonak-armenian-payments' ),
				'type'              => 'number',
				'default'           => '1200',
				'desc_tip'          => true,
				'description'       => __( 'Ameriabank vPOS session duration in seconds (max 1200 = 20 minutes).', 'oonak-armenian-payments' ),
				'custom_attributes' => array(
					'min' => '60',
					'max' => '1200',
				),
			),
			'auto_capture_status'  => array(
				'title'       => __( 'Auto-Capture Pre-Auth On Status', 'oonak-armenian-payments' ),
				'type'        => 'select',
				'default'     => 'none',
				'desc_tip'    => true,
				'description' => __( 'If your Ameriabank merchant account uses two-stage Pre-Authorization, optionally auto-call ConfirmPayment when order status changes.', 'oonak-armenian-payments' ),
				'options'     => array(
					'none'       => __( 'Manual capture only (from Order Metabox)', 'oonak-armenian-payments' ),
					'processing' => __( 'When order becomes Processing', 'oonak-armenian-payments' ),
					'completed'  => __( 'When order becomes Completed', 'oonak-armenian-payments' ),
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
			&& '' !== $creds['client_id']
			&& '' !== $creds['username']
			&& '' !== $creds['password'];
	}

	/**
	 * Generate a 32-bit signed integer OrderID compliant with Ameriabank vPOS.
	 *
	 * @param int    $order_id WooCommerce order ID.
	 * @param array  $config   Resolved gateway config.
	 * @param string $mode    'test' or 'live'.
	 * @return int
	 */
	public static function build_vpos_order_id( $order_id, array $config, $mode ) {
		$base_order = max( 1, absint( $order_id ) );
		$offset     = ( 'test' === $mode && ! empty( $config['test_order_id_offset'] ) )
			? max( 0, (int) $config['test_order_id_offset'] )
			: 0;

		if ( $offset > 0 ) {
			// Keep within bank-assigned test range while avoiding duplicate order retries.
			$attempt_suffix = (int) ( time() % 900 );
			$candidate      = $offset + ( ( $base_order * 1000 + $attempt_suffix ) % 90000 );
			return min( 2147483640, max( 1, $candidate ) );
		}

		// Unique 32-bit positive integer: <order_id><3-digit time suffix>, bounded <= 2,147,483,640.
		$suffix    = (int) ( time() % 1000 );
		$candidate = ( $base_order * 1000 ) + $suffix;
		if ( $candidate > 2147483640 ) {
			$candidate = (int) ( ( ( $base_order % 2000000 ) * 1000 ) + $suffix );
		}
		return max( 1, $candidate );
	}

	/**
	 * Build an HMAC-authenticated Opaque value binding the WC order ID to the vPOS session.
	 *
	 * @param int    $order_id      WC order ID.
	 * @param int    $vpos_order_id Integer OrderID sent to vPOS.
	 * @param string $secret        Merchant password.
	 * @return string
	 */
	public static function build_opaque( $order_id, $vpos_order_id, $secret ) {
		$payload = (int) $order_id . ':' . (int) $vpos_order_id;
		$sig     = substr( hash_hmac( 'sha256', $payload, (string) $secret ), 0, 16 );
		return $payload . ':' . $sig;
	}

	/**
	 * Verify an Opaque value returned by Ameriabank.
	 *
	 * @param string $opaque Returned opaque string.
	 * @param string $secret Merchant password.
	 * @return bool
	 */
	public static function verify_opaque( $opaque, $secret ) {
		$parts = explode( ':', (string) $opaque );
		if ( 3 !== count( $parts ) ) {
			return false;
		}
		$expected = self::build_opaque( (int) $parts[0], (int) $parts[1], $secret );
		return hash_equals( $expected, (string) $opaque );
	}

	public function start_checkout( Checkout_Request $request, array $config ) {
		$creds = $this->resolve_credentials( $config, $request->mode );
		if ( ! $this->is_configured( $config, $request->mode ) ) {
			return Checkout_Response::failure(
				__( 'Ameriabank vPOS credentials are incomplete. Please check gateway settings.', 'oonak-armenian-payments' ),
				'config_incomplete'
			);
		}

		$currency_iso = isset( self::$currency_codes[ $request->currency ] ) ? self::$currency_codes[ $request->currency ] : '';
		if ( '' === $currency_iso ) {
			return Checkout_Response::failure(
				/* translators: %s: ISO 4217 currency code. */
				sprintf( __( 'Currency %s is not supported by Ameriabank vPOS.', 'oonak-armenian-payments' ), $request->currency ),
				'unsupported_currency'
			);
		}

		if ( $request->amount <= 0 ) {
			return Checkout_Response::failure(
				__( 'Payment amount must be greater than zero.', 'oonak-armenian-payments' ),
				'invalid_amount'
			);
		}

		$vpos_order_id = self::build_vpos_order_id( $request->order_id, $config, $request->mode );
		$opaque        = self::build_opaque( $request->order_id, $vpos_order_id, $creds['password'] );
		$timeout       = isset( $config['session_timeout'] ) ? max( 60, min( 1200, (int) $config['session_timeout'] ) ) : 1200;
		$amount        = round( (float) $request->amount, 2 );

		$body = array(
			'ClientID'    => $creds['client_id'],
			'Username'    => $creds['username'],
			'Password'    => $creds['password'],
			'Currency'    => $currency_iso,
			'Description' => mb_substr( sanitize_text_field( $request->description ), 0, 250, 'UTF-8' ),
			'OrderID'     => $vpos_order_id,
			'Amount'      => $amount,
			'BackURL'     => $request->return_url,
			'Opaque'      => $opaque,
			'Timeout'     => $timeout,
		);

		$url  = $creds['base_url'] . '/api/VPOS/InitPayment';
		$resp = $this->post_json( $url, $body, $config );

		if ( ! $resp['ok'] ) {
			return Checkout_Response::failure( $resp['error'], 'http_error', $resp );
		}

		$data          = $resp['data'];
		$response_code = isset( $data['ResponseCode'] ) ? (int) $data['ResponseCode'] : -1;
		$payment_id    = isset( $data['PaymentID'] ) ? trim( (string) $data['PaymentID'] ) : '';
		$response_msg  = isset( $data['ResponseMessage'] ) ? (string) $data['ResponseMessage'] : '';

		if ( 1 !== $response_code || '' === $payment_id ) {
			if ( '' !== $response_msg ) {
				/* translators: 1: Ameriabank response code, 2: Ameriabank response message. */
				$msg = sprintf( __( 'Ameriabank InitPayment failed (code %1$s): %2$s', 'oonak-armenian-payments' ), (string) $response_code, $response_msg );
			} else {
				/* translators: %s: Ameriabank response code. */
				$msg = sprintf( __( 'Ameriabank InitPayment failed with response code %s.', 'oonak-armenian-payments' ), (string) $response_code );
			}
			return Checkout_Response::failure( $msg, (string) $response_code, $data );
		}

		$lang         = $this->map_language( $request->language );
		$redirect_url = add_query_arg(
			array(
				'id'   => $payment_id,
				'lang' => $lang,
			),
			$creds['base_url'] . '/Payments/Pay'
		);

		$this->logger->info(
			'Ameriabank vPOS InitPayment succeeded.',
			array(
				'order_id'      => $request->order_id,
				'vpos_order_id' => $vpos_order_id,
				'payment_id'    => $payment_id,
			)
		);

		return Checkout_Response::redirect(
			$redirect_url,
			(string) $vpos_order_id,
			array(
				'int_ref'       => $payment_id,
				'vpos_order_id' => $vpos_order_id,
				'opaque'        => $opaque,
				'init_response' => $data,
			)
		);
	}

	public function handle_callback( array $payload, array $config, $context = 'callback' ) {
		$mode  = ( isset( $config['environment'] ) && 'live' === $config['environment'] ) ? 'live' : 'test';
		$creds = $this->resolve_credentials( $config, $mode );

		if ( ! $this->is_configured( $config, $mode ) ) {
			return Transaction_Result::rejected( __( 'Ameriabank vPOS credentials are not configured.', 'oonak-armenian-payments' ), $payload );
		}

		// Ameriabank returns paymentID / orderID / resposneCode (sic) / opaque on BackURL.
		$payment_id = $this->extract_field( $payload, array( 'paymentID', 'PaymentID', 'paymentId' ) );
		$order_id   = $this->extract_field( $payload, array( 'orderID', 'OrderID', 'orderId' ) );
		$opaque     = $this->extract_field( $payload, array( 'opaque', 'Opaque' ) );

		$stored_tx = isset( $config['_stored_tx'] ) && is_array( $config['_stored_tx'] ) ? $config['_stored_tx'] : null;
		if ( '' === $payment_id && $stored_tx && ! empty( $stored_tx['int_ref'] ) ) {
			$payment_id = (string) $stored_tx['int_ref'];
		}
		if ( '' === $order_id && $stored_tx && ! empty( $stored_tx['gateway_order_id'] ) ) {
			$order_id = (string) $stored_tx['gateway_order_id'];
		}

		if ( '' === $payment_id ) {
			return Transaction_Result::rejected(
				__( 'Missing Ameriabank PaymentID in return payload.', 'oonak-armenian-payments' ),
				$payload
			);
		}

		if ( '' !== $opaque && ! self::verify_opaque( $opaque, $creds['password'] ) ) {
			$this->logger->warning(
				'Ameriabank vPOS Opaque signature mismatch.',
				array(
					'payment_id' => $payment_id,
					'order_id'   => $order_id,
				)
			);
			return Transaction_Result::rejected(
				__( 'Invalid Ameriabank Opaque verification token.', 'oonak-armenian-payments' ),
				$payload
			);
		}

		// Always verify authoritatively via server-to-server GetPaymentDetails.
		return $this->query_payment_details( $payment_id, $order_id, $config, $mode );
	}

	public function capture( array $transaction, $amount, array $config ) {
		$mode       = ( isset( $transaction['environment'] ) && 'live' === $transaction['environment'] ) ? 'live' : 'test';
		$creds      = $this->resolve_credentials( $config, $mode );
		if ( '' === $creds['base_url'] ) {
			return Transaction_Result::rejected( __( 'Invalid Ameriabank vPOS endpoint URL.', 'oonak-armenian-payments' ) );
		}
		$payment_id = isset( $transaction['int_ref'] ) ? trim( (string) $transaction['int_ref'] ) : '';

		if ( '' === $payment_id ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => __( 'Cannot capture: missing Ameriabank PaymentID (INT_REF).', 'oonak-armenian-payments' ),
				)
			);
		}

		$body = array(
			'PaymentID' => $payment_id,
			'Username'  => $creds['username'],
			'Password'  => $creds['password'],
			'Amount'    => round( (float) $amount, 2 ),
		);

		$resp = $this->post_json( $creds['base_url'] . '/api/VPOS/ConfirmPayment', $body, $config );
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
		$rc       = isset( $data['ResponseCode'] ) ? trim( (string) $data['ResponseCode'] ) : '';
		$msg      = isset( $data['ResponseMessage'] ) ? (string) $data['ResponseMessage'] : '';
		$approved = ( '00' === $rc );

		return new Transaction_Result(
			array(
				'verified'         => $approved,
				'status'           => $approved ? Transaction_Result::STATUS_COMPLETED : Transaction_Result::STATUS_FAILED,
				'gateway_order_id' => isset( $transaction['gateway_order_id'] ) ? (string) $transaction['gateway_order_id'] : '',
				'int_ref'          => $payment_id,
				'response_code'    => $rc,
				'amount'           => (float) $amount,
				'currency'         => isset( $transaction['currency'] ) ? (string) $transaction['currency'] : 'AMD',
				'message'          => Ameria_Vpos_Errors::format_message( $rc, $msg ),
				'raw'              => $data,
			)
		);
	}

	public function refund( array $transaction, $amount, $reason, array $config ) {
		$mode       = ( isset( $transaction['environment'] ) && 'live' === $transaction['environment'] ) ? 'live' : 'test';
		$creds      = $this->resolve_credentials( $config, $mode );
		if ( '' === $creds['base_url'] ) {
			return Transaction_Result::rejected( __( 'Invalid Ameriabank vPOS endpoint URL.', 'oonak-armenian-payments' ) );
		}
		$payment_id = isset( $transaction['int_ref'] ) ? trim( (string) $transaction['int_ref'] ) : '';

		if ( '' === $payment_id ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => __( 'Cannot refund: missing Ameriabank PaymentID (INT_REF).', 'oonak-armenian-payments' ),
				)
			);
		}

		$orig_amount    = isset( $transaction['amount'] ) ? (float) $transaction['amount'] : (float) $amount;
		$is_preauth     = ( isset( $transaction['status'] ) && Transaction_Result::STATUS_AUTHORIZED === $transaction['status'] );
		$is_full_cancel = $is_preauth || ( abs( (float) $amount - $orig_amount ) < 0.01 && ! empty( $transaction['created_at'] ) && ( time() - strtotime( (string) $transaction['created_at'] . ' UTC' ) ) < ( 72 * 3600 ) );

		$data = array();
		$rc   = '';
		$msg  = '';

		if ( $is_full_cancel ) {
			$cancel_resp = $this->post_json(
				$creds['base_url'] . '/api/VPOS/CancelPayment',
				array(
					'PaymentID' => $payment_id,
					'Username'  => $creds['username'],
					'Password'  => $creds['password'],
				),
				$config
			);
			if ( $cancel_resp['ok'] ) {
				$data = $cancel_resp['data'];
				$rc   = isset( $data['ResponseCode'] ) ? trim( (string) $data['ResponseCode'] ) : '';
				$msg  = isset( $data['ResponseMessage'] ) ? (string) $data['ResponseMessage'] : '';
				if ( '00' === $rc ) {
					return new Transaction_Result(
						array(
							'verified'         => true,
							'status'           => Transaction_Result::STATUS_REFUNDED,
							'gateway_order_id' => isset( $transaction['gateway_order_id'] ) ? (string) $transaction['gateway_order_id'] : '',
							'int_ref'          => $payment_id,
							'response_code'    => $rc,
							'amount'           => (float) $amount,
							'currency'         => isset( $transaction['currency'] ) ? (string) $transaction['currency'] : 'AMD',
							'message'          => Ameria_Vpos_Errors::format_message( $rc, $msg ),
							'raw'              => $data,
						)
					);
				}
				// If CancelPayment failed solely because it is already settled/overtime/no cancel perm, fall through to RefundPayment.
				if ( $is_preauth ) {
					return new Transaction_Result(
						array(
							'verified'      => false,
							'status'        => Transaction_Result::STATUS_FAILED,
							'int_ref'       => $payment_id,
							'response_code' => $rc,
							'message'       => Ameria_Vpos_Errors::format_message( $rc, $msg ),
							'raw'           => $data,
						)
					);
				}
			} elseif ( $is_preauth ) {
				return new Transaction_Result(
					array(
						'verified' => false,
						'status'   => Transaction_Result::STATUS_FAILED,
						'int_ref'  => $payment_id,
						'message'  => $cancel_resp['error'],
						'raw'      => $cancel_resp,
					)
				);
			}
		}

		$refund_resp = $this->post_json(
			$creds['base_url'] . '/api/VPOS/RefundPayment',
			array(
				'PaymentID' => $payment_id,
				'Username'  => $creds['username'],
				'Password'  => $creds['password'],
				'Amount'    => round( (float) $amount, 2 ),
			),
			$config
		);

		if ( ! $refund_resp['ok'] ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => $refund_resp['error'],
					'raw'      => $refund_resp,
				)
			);
		}

		$data     = $refund_resp['data'];
		$rc       = isset( $data['ResponseCode'] ) ? trim( (string) $data['ResponseCode'] ) : '';
		$msg      = isset( $data['ResponseMessage'] ) ? (string) $data['ResponseMessage'] : '';
		$approved = ( '00' === $rc );

		return new Transaction_Result(
			array(
				'verified'         => $approved,
				'status'           => $approved ? Transaction_Result::STATUS_REFUNDED : Transaction_Result::STATUS_FAILED,
				'gateway_order_id' => isset( $transaction['gateway_order_id'] ) ? (string) $transaction['gateway_order_id'] : '',
				'int_ref'          => $payment_id,
				'response_code'    => $rc,
				'amount'           => (float) $amount,
				'currency'         => isset( $transaction['currency'] ) ? (string) $transaction['currency'] : 'AMD',
				'message'          => Ameria_Vpos_Errors::format_message( $rc, $msg ),
				'raw'              => $data,
			)
		);
	}

	public function fetch_status( array $transaction, array $config ) {
		$mode       = ( isset( $transaction['environment'] ) && 'live' === $transaction['environment'] ) ? 'live' : 'test';
		$payment_id = isset( $transaction['int_ref'] ) ? trim( (string) $transaction['int_ref'] ) : '';
		$order_id   = isset( $transaction['gateway_order_id'] ) ? (string) $transaction['gateway_order_id'] : '';

		if ( '' === $payment_id ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => __( 'Missing Ameriabank PaymentID for status lookup.', 'oonak-armenian-payments' ),
				)
			);
		}

		return $this->query_payment_details( $payment_id, $order_id, $config, $mode );
	}

	/**
	 * Parse a GetPaymentDetails JSON response into a normalized Transaction_Result.
	 *
	 * Public static so unit tests can verify every Table 2 OrderStatus transition cleanly.
	 *
	 * @param array  $data              Decoded GetPaymentDetails JSON payload.
	 * @param string $payment_id        Ameriabank PaymentID.
	 * @param string $fallback_order_id Fallback gateway order ID.
	 * @return Transaction_Result
	 */
	public static function parse_payment_details( array $data, $payment_id, $fallback_order_id = '' ) {
		$rc           = isset( $data['ResponseCode'] ) ? trim( (string) $data['ResponseCode'] ) : '';
		$order_status = isset( $data['OrderStatus'] ) ? (int) $data['OrderStatus'] : -1;
		$state_str    = isset( $data['PaymentState'] ) ? strtolower( trim( (string) $data['PaymentState'] ) ) : '';
		$gw_order_id  = ! empty( $data['OrderID'] ) ? (string) $data['OrderID'] : (string) $fallback_order_id;
		$rrn          = isset( $data['rrn'] ) ? (string) $data['rrn'] : ( isset( $data['RRN'] ) ? (string) $data['RRN'] : '' );
		$approval     = isset( $data['ApprovalCode'] ) ? (string) $data['ApprovalCode'] : '';
		$card_masked  = isset( $data['CardNumber'] ) ? (string) $data['CardNumber'] : '';
		$action_code  = isset( $data['ActionCode'] ) ? (string) $data['ActionCode'] : '';
		$amount_raw   = ( isset( $data['ApprovedAmount'] ) && is_numeric( $data['ApprovedAmount'] ) && (float) $data['ApprovedAmount'] > 0 )
			? $data['ApprovedAmount']
			: ( isset( $data['Amount'] ) && is_numeric( $data['Amount'] ) ? $data['Amount'] : null );
		$amount       = null !== $amount_raw ? round( (float) $amount_raw, 2 ) : null;
		$currency_raw = isset( $data['Currency'] ) ? (string) $data['Currency'] : '';
		$currency     = self::iso_to_alpha_currency( $currency_raw );
		$desc         = isset( $data['TrxnDescription'] ) ? (string) $data['TrxnDescription'] : '';

		if ( $order_status < 0 && '' === $state_str ) {
			return new Transaction_Result(
				array(
					'verified'         => false,
					'status'           => Transaction_Result::STATUS_FAILED,
					'gateway_order_id' => $gw_order_id,
					'int_ref'          => (string) $payment_id,
					'response_code'    => $rc,
					'message'          => '' !== $desc ? $desc : __( 'Ameriabank GetPaymentDetails returned an incomplete status response.', 'oonak-armenian-payments' ),
					'raw'              => $data,
				)
			);
		}

		if ( 2 === $order_status || 'payment_deposited' === $state_str ) {
			$status = ( '00' === $rc || '' === $rc ) ? Transaction_Result::STATUS_COMPLETED : Transaction_Result::STATUS_FAILED;
		} elseif ( 1 === $order_status || 'payment_approved' === $state_str ) {
			$status = ( '00' === $rc || '' === $rc ) ? Transaction_Result::STATUS_AUTHORIZED : Transaction_Result::STATUS_FAILED;
		} elseif ( 4 === $order_status || 'payment_refunded' === $state_str ) {
			$status = Transaction_Result::STATUS_REFUNDED;
		} elseif ( in_array( $order_status, array( 0, 5 ), true ) || in_array( $state_str, array( 'payment_started', 'payment_autoauthorized' ), true ) ) {
			$status = Transaction_Result::STATUS_PENDING;
		} else {
			$status = Transaction_Result::STATUS_FAILED;
		}

		$message = Ameria_Vpos_Errors::format_message( $rc, '' !== $desc ? $desc : Ameria_Vpos_Errors::order_status_label( $order_status ) );

		return new Transaction_Result(
			array(
				'verified'         => true,
				'status'           => $status,
				'gateway_order_id' => $gw_order_id,
				'rrn'              => $rrn,
				'int_ref'          => (string) $payment_id,
				'approval_code'    => $approval,
				'action_code'      => $action_code,
				'response_code'    => $rc,
				'amount'           => $amount,
				'currency'         => $currency,
				'card_masked'      => $card_masked,
				'message'          => $message,
				'http_reply'       => 'OK',
				'http_status'      => 200,
				'raw'              => $data,
			)
		);
	}

	private function query_payment_details( $payment_id, $order_id, array $config, $mode ) {
		$creds = $this->resolve_credentials( $config, $mode );
		if ( ! $this->is_configured( $config, $mode ) ) {
			return Transaction_Result::rejected(
				__( 'Ameriabank vPOS credentials are incomplete.', 'oonak-armenian-payments' )
			);
		}

		$resp = $this->post_json(
			$creds['base_url'] . '/api/VPOS/GetPaymentDetails',
			array(
				'PaymentID' => $payment_id,
				'Username'  => $creds['username'],
				'Password'  => $creds['password'],
			),
			$config
		);

		if ( ! $resp['ok'] ) {
			return new Transaction_Result(
				array(
					'verified'         => false,
					'status'           => Transaction_Result::STATUS_FAILED,
					'gateway_order_id' => $order_id,
					'int_ref'          => $payment_id,
					'message'          => $resp['error'],
					'raw'              => $resp,
				)
			);
		}

		$data_opaque = isset( $resp['data']['Opaque'] ) ? trim( (string) $resp['data']['Opaque'] ) : ( isset( $resp['data']['opaque'] ) ? trim( (string) $resp['data']['opaque'] ) : '' );
		if ( '' !== $data_opaque && ! self::verify_opaque( $data_opaque, $creds['password'] ) ) {
			$this->logger->warning(
				'Ameriabank GetPaymentDetails Opaque verification failed.',
				array(
					'payment_id' => $payment_id,
					'order_id'   => $order_id,
				)
			);
			return Transaction_Result::rejected(
				__( 'Invalid Ameriabank Opaque verification token in payment details.', 'oonak-armenian-payments' ),
				$resp['data']
			);
		}

		return self::parse_payment_details( $resp['data'], $payment_id, $order_id );
	}

	private function post_json( $url, array $body, array $config ) {
		unset( $config );
		$timeout = (int) $this->settings->get( 'http_timeout', 30 );

		$this->logger->debug(
			'Ameriabank vPOS HTTP POST',
			array(
				'url'  => $url,
				'body' => $body,
			)
		);

		$args     = array(
			'timeout'     => max( 10, $timeout ),
			'redirection' => 0,
			'sslverify'   => true,
			'headers'     => array(
				'Content-Type' => 'application/json; charset=UTF-8',
				'Accept'       => 'application/json',
			),
			'body'        => wp_json_encode( $body ),
		);
		$response = function_exists( 'wp_safe_remote_post' ) ? wp_safe_remote_post( $url, $args ) : wp_remote_post( $url, $args );

		if ( is_wp_error( $response ) ) {
			$err = $response->get_error_message();
			$this->logger->error(
				'Ameriabank vPOS HTTP error.',
				array(
					'url'   => $url,
					'error' => $err,
				)
			);
			return array(
				'ok'    => false,
				/* translators: %s: HTTP transport error message. */
				'error' => sprintf( __( 'Could not connect to Ameriabank vPOS: %s', 'oonak-armenian-payments' ), $err ),
				'data'  => array(),
			);
		}

		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body  = (string) wp_remote_retrieve_body( $response );
		$decoded   = json_decode( $raw_body, true );

		if ( $http_code < 200 || $http_code >= 300 || ! is_array( $decoded ) ) {
			$this->logger->error(
				'Ameriabank vPOS invalid HTTP response.',
				array(
					'url'       => $url,
					'http_code' => $http_code,
					'body'      => substr( $raw_body, 0, 500 ),
				)
			);
			return array(
				'ok'    => false,
				/* translators: %d: HTTP status code. */
				'error' => sprintf( __( 'Unexpected Ameriabank vPOS response (HTTP %d).', 'oonak-armenian-payments' ), $http_code ),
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
			$base_url = Settings::validate_endpoint_url( $raw_base, array( 'ameriabank.am' ), array( 443 ) );
		}

		return array(
			'base_url'  => $base_url,
			'client_id' => trim( (string) Settings::resolve_gateway_field( self::SLUG, $prefix . 'client_id', isset( $config[ $prefix . 'client_id' ] ) ? (string) $config[ $prefix . 'client_id' ] : '' ) ),
			'username'  => trim( (string) Settings::resolve_gateway_field( self::SLUG, $prefix . 'username', isset( $config[ $prefix . 'username' ] ) ? (string) $config[ $prefix . 'username' ] : '' ) ),
			'password'  => trim( (string) Settings::resolve_gateway_field( self::SLUG, $prefix . 'password', isset( $config[ $prefix . 'password' ] ) ? (string) $config[ $prefix . 'password' ] : '' ) ),
		);
	}

	private function map_language( $lang ) {
		$lang = strtolower( substr( (string) $lang, 0, 2 ) );
		if ( in_array( $lang, array( 'hy', 'am' ), true ) ) {
			return 'am';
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
