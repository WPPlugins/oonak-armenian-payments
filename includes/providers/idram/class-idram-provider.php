<?php
/**
 * Idram Wallet & Rocket Line Payment Provider (Official Idram Merchant API).
 *
 * Implements:
 * - UTF-8 HTML Form POST to https://banking.idram.am/Payment/GetPayment
 * - Step (a) RESULT_URL Pre-check (EDP_PRECHECK=YES) returning plain 'OK'
 * - Step (b) RESULT_URL Payment Confirmation with timing-safe MD5 EDP_CHECKSUM verification
 * - Safe unsigned SUCCESS_URL / FAIL_URL customer return handling
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Idram;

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
 * Idram Merchant API protocol adapter.
 */
class Idram_Provider implements Provider_Interface {

	const GATEWAY_ID = 'oonak_idram';
	const SLUG       = 'idram';

	const DEFAULT_GATEWAY_URL = 'https://banking.idram.am/Payment/GetPayment';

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
				'name'                 => __( 'Idram Wallet & Rocket Line', 'oonak-armenian-payments' ),
				'default_title'        => __( 'Idram & Rocket Line', 'oonak-armenian-payments' ),
				'default_description'  => __( 'Pay instantly with your Idram Wallet or Rocket Line 0% digital credit.', 'oonak-armenian-payments' ),
				'admin_description'    => __( 'Official Idram Merchant API integration supporting Idram Wallet and Rocket Line, two-step RESULT_URL pre-check (EDP_PRECHECK=YES), and timing-safe MD5 EDP_CHECKSUM settlement.', 'oonak-armenian-payments' ),
				'logo_file'            => 'idram.svg',
				'badge_files'          => array(),
				'supported_currencies' => array( 'AMD' ),
				'capabilities'         => array( 'products', 'form_post' ),
				'hdm_tender'           => 'card',
				'gateway_class'        => __NAMESPACE__ . '\\Idram_Gateway',
				'status'               => 'active',
				'brand_color'          => '#F58220',
			)
		);
	}

	public function get_settings_fields() {
		return array(
			'section_test'     => array(
				'title'       => __( 'Test / Sandbox Credentials (Idram)', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'Provide your RESULT_URL, SUCCESS_URL, and FAIL_URL (shown in the banner above) to Idram technical support during onboarding.', 'oonak-armenian-payments' ),
			),
			'test_gateway_url' => array(
				'title'       => __( 'Test Payment Endpoint URL', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => self::DEFAULT_GATEWAY_URL,
				'placeholder' => self::DEFAULT_GATEWAY_URL,
				'desc_tip'    => true,
				'description' => __( 'Idram GetPayment form action URL (https://banking.idram.am/Payment/GetPayment).', 'oonak-armenian-payments' ),
			),
			'test_rec_account' => array(
				'title'       => __( 'Test Merchant IdramID (EDP_REC_ACCOUNT)', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Merchant IdramID assigned by Idram for testing (e.g., 100000114).', 'oonak-armenian-payments' ),
			),
			'test_secret_key'  => array(
				'title'       => __( 'Test SECRET_KEY', 'oonak-armenian-payments' ),
				'type'        => 'password',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Secret key used for EDP_CHECKSUM verification. Leave blank after saving to keep existing secret.', 'oonak-armenian-payments' ),
			),
			'test_email'       => array(
				'title'       => __( 'Test Fallback Email (EDP_EMAIL)', 'oonak-armenian-payments' ),
				'type'        => 'email',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Optional email address where Idram sends payment confirmation if RESULT_URL does not reply OK.', 'oonak-armenian-payments' ),
			),
			'section_live'     => array(
				'title'       => __( 'Live / Production Credentials (Idram)', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'Used when Environment is switched to Live. Also supports wp-config.php constants (OONAK_AP_IDRAM_LIVE_REC_ACCOUNT, OONAK_AP_IDRAM_LIVE_SECRET_KEY).', 'oonak-armenian-payments' ),
			),
			'live_gateway_url' => array(
				'title'       => __( 'Live Payment Endpoint URL', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => self::DEFAULT_GATEWAY_URL,
				'placeholder' => self::DEFAULT_GATEWAY_URL,
				'desc_tip'    => true,
				'description' => __( 'Production Idram GetPayment endpoint URL.', 'oonak-armenian-payments' ),
			),
			'live_rec_account' => array(
				'title'       => __( 'Live Merchant IdramID (EDP_REC_ACCOUNT)', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Production Merchant IdramID.', 'oonak-armenian-payments' ),
			),
			'live_secret_key'  => array(
				'title'       => __( 'Live SECRET_KEY', 'oonak-armenian-payments' ),
				'type'        => 'password',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Production Idram SECRET_KEY.', 'oonak-armenian-payments' ),
			),
			'live_email'       => array(
				'title'       => __( 'Live Fallback Email (EDP_EMAIL)', 'oonak-armenian-payments' ),
				'type'        => 'email',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Optional production fallback confirmation email.', 'oonak-armenian-payments' ),
			),
		);
	}

	public function get_secret_field_keys() {
		return array( 'test_secret_key', 'live_secret_key' );
	}

	public function is_configured( array $config, $mode ) {
		$creds = $this->resolve_credentials( $config, $mode );
		return '' !== $creds['gateway_url']
			&& '' !== $creds['rec_account']
			&& '' !== $creds['secret_key'];
	}

	public function start_checkout( Checkout_Request $request, array $config ) {
		$creds = $this->resolve_credentials( $config, $request->mode );
		if ( ! $this->is_configured( $config, $request->mode ) ) {
			return Checkout_Response::failure(
				__( 'Idram credentials are incomplete. Please check gateway settings.', 'oonak-armenian-payments' ),
				'config_incomplete'
			);
		}

		if ( 'AMD' !== strtoupper( $request->currency ) ) {
			return Checkout_Response::failure(
				__( 'Idram only supports AMD currency.', 'oonak-armenian-payments' ),
				'unsupported_currency'
			);
		}

		$amount_str = Currency::format_decimal( $request->amount, 2 );
		$fields     = array(
			'EDP_LANGUAGE'    => $this->map_language( $request->language ),
			'EDP_REC_ACCOUNT' => $creds['rec_account'],
			'EDP_DESCRIPTION' => mb_substr( sanitize_text_field( $request->description ), 0, 200, 'UTF-8' ),
			'EDP_AMOUNT'      => $amount_str,
			'EDP_BILL_NO'     => $request->gateway_order_id,
		);

		if ( '' !== $creds['email'] ) {
			$fields['EDP_EMAIL'] = $creds['email'];
		}

		// Non-EDP merchant passthrough field returned back to our return URL.
		$fields['order_id'] = (string) $request->order_id;

		$this->logger->info(
			'Prepared Idram checkout form.',
			array(
				'order_id'    => $request->order_id,
				'edp_bill_no' => $request->gateway_order_id,
				'amount'      => $amount_str,
			)
		);

		return Checkout_Response::form_post(
			$creds['gateway_url'],
			$fields,
			$request->gateway_order_id,
			'idram_web',
			array(
				'action' => $creds['gateway_url'],
				'fields' => $fields,
			)
		);
	}

	public function handle_callback( array $payload, array $config, $context = 'callback' ) {
		$mode       = ( isset( $config['environment'] ) && 'live' === $config['environment'] ) ? 'live' : 'test';
		$creds      = $this->resolve_credentials( $config, $mode );
		$safe_raw   = $this->filter_callback_payload( $payload );

		if ( ! $this->is_configured( $config, $mode ) ) {
			return Transaction_Result::rejected( __( 'Idram credentials are not configured.', 'oonak-armenian-payments' ), $safe_raw );
		}

		// Browser return (SUCCESS_URL / FAIL_URL) is unsigned: never settle from browser params.
		if ( 'return' === $context ) {
			$bill_no = isset( $safe_raw['EDP_BILL_NO'] ) ? $safe_raw['EDP_BILL_NO'] : '';
			$status  = isset( $safe_raw['status'] ) ? strtolower( $safe_raw['status'] ) : '';
			if ( 'fail' === $status ) {
				return new Transaction_Result(
					array(
						'verified'         => false,
						'status'           => Transaction_Result::STATUS_FAILED,
						'gateway_order_id' => $bill_no,
						'message'          => __( 'Idram payment was cancelled or declined.', 'oonak-armenian-payments' ),
						'raw'              => $safe_raw,
					)
				);
			}

			return new Transaction_Result(
				array(
					'verified'         => false,
					'status'           => Transaction_Result::STATUS_PENDING,
					'gateway_order_id' => $bill_no,
					'message'          => __( 'Waiting for Idram server payment confirmation.', 'oonak-armenian-payments' ),
					'raw'              => $safe_raw,
				)
			);
		}

		// Step (a): Preliminary order authenticity check (EDP_PRECHECK=YES).
		if ( isset( $safe_raw['EDP_PRECHECK'] ) && 'YES' === strtoupper( $safe_raw['EDP_PRECHECK'] ) ) {
			$bill_no     = isset( $safe_raw['EDP_BILL_NO'] ) ? $safe_raw['EDP_BILL_NO'] : '';
			$rec_account = isset( $safe_raw['EDP_REC_ACCOUNT'] ) ? $safe_raw['EDP_REC_ACCOUNT'] : '';
			$amount_raw  = isset( $safe_raw['EDP_AMOUNT'] ) ? $safe_raw['EDP_AMOUNT'] : '';

			if ( '' === $bill_no || '' === $rec_account || '' === $amount_raw || ! is_numeric( $amount_raw ) ) {
				return Transaction_Result::rejected( __( 'Incomplete Idram EDP_PRECHECK parameters.', 'oonak-armenian-payments' ), $safe_raw );
			}

			if ( ! hash_equals( $creds['rec_account'], $rec_account ) ) {
				$this->logger->warning( 'Idram EDP_PRECHECK receiver account mismatch.', array( 'received' => $rec_account ) );
				return Transaction_Result::rejected( __( 'Idram EDP_REC_ACCOUNT mismatch.', 'oonak-armenian-payments' ), $safe_raw );
			}

			return new Transaction_Result(
				array(
					'verified'         => true,
					'status'           => Transaction_Result::STATUS_PRECHECK,
					'gateway_order_id' => $bill_no,
					'amount'           => (float) $amount_raw,
					'currency'         => 'AMD',
					'message'          => __( 'Idram pre-check validated.', 'oonak-armenian-payments' ),
					'http_reply'       => 'OK',
					'http_status'      => 200,
					'raw'              => $safe_raw,
				)
			);
		}

		// Step (b): Signed payment confirmation.
		$required = array( 'EDP_BILL_NO', 'EDP_REC_ACCOUNT', 'EDP_PAYER_ACCOUNT', 'EDP_AMOUNT', 'EDP_TRANS_ID', 'EDP_TRANS_DATE', 'EDP_CHECKSUM' );
		foreach ( $required as $field ) {
			if ( ! isset( $safe_raw[ $field ] ) || '' === $safe_raw[ $field ] ) {
				return Transaction_Result::rejected(
					/* translators: %s: missing Idram callback parameter name. */
					sprintf( __( 'Missing required Idram confirmation field: %s', 'oonak-armenian-payments' ), $field ),
					$safe_raw
				);
			}
		}

		$rec_account = $safe_raw['EDP_REC_ACCOUNT'];
		if ( ! hash_equals( $creds['rec_account'], $rec_account ) ) {
			$this->logger->warning( 'Idram confirmation receiver account mismatch.', array( 'received' => $rec_account ) );
			return Transaction_Result::rejected( __( 'Idram EDP_REC_ACCOUNT mismatch.', 'oonak-armenian-payments' ), $safe_raw );
		}

		if ( ! Idram_Signer::verify_checksum( $safe_raw, $creds['rec_account'], $creds['secret_key'] ) ) {
			$this->logger->warning( 'Idram EDP_CHECKSUM verification failed.', array( 'bill_no' => $safe_raw['EDP_BILL_NO'] ) );
			return Transaction_Result::rejected( __( 'Invalid Idram EDP_CHECKSUM signature.', 'oonak-armenian-payments' ), $safe_raw );
		}

		return new Transaction_Result(
			array(
				'verified'         => true,
				'status'           => Transaction_Result::STATUS_COMPLETED,
				'gateway_order_id' => $safe_raw['EDP_BILL_NO'],
				'rrn'              => $safe_raw['EDP_TRANS_ID'],
				'int_ref'          => $safe_raw['EDP_PAYER_ACCOUNT'],
				'response_code'    => '00',
				'amount'           => (float) $safe_raw['EDP_AMOUNT'],
				'currency'         => 'AMD',
				'card_masked'      => 'Idram #' . $safe_raw['EDP_PAYER_ACCOUNT'],
				/* translators: %s: Idram transaction ID. */
				'message'          => sprintf( __( 'Idram payment confirmed (Trans ID: %s).', 'oonak-armenian-payments' ), $safe_raw['EDP_TRANS_ID'] ),
				'http_reply'       => 'OK',
				'http_status'      => 200,
				'raw'              => $safe_raw,
			)
		);
	}

	private function filter_callback_payload( array $payload ) {
		$allowed = array(
			'EDP_PRECHECK',
			'EDP_BILL_NO',
			'EDP_REC_ACCOUNT',
			'EDP_PAYER_ACCOUNT',
			'EDP_AMOUNT',
			'EDP_TRANS_ID',
			'EDP_TRANS_DATE',
			'EDP_CHECKSUM',
			'status',
		);
		$clean   = array();
		foreach ( $allowed as $key ) {
			if ( isset( $payload[ $key ] ) && is_scalar( $payload[ $key ] ) ) {
				$clean[ $key ] = sanitize_text_field( (string) $payload[ $key ] );
			}
		}
		return $clean;
	}

	public function capture( array $transaction, $amount, array $config ) {
		return Transaction_Result::unsupported( __( 'Idram settles payments immediately and does not use separate pre-auth capture.', 'oonak-armenian-payments' ) );
	}

	public function refund( array $transaction, $amount, $reason, array $config ) {
		return Transaction_Result::unsupported( __( 'Idram Merchant API does not expose an automated refund endpoint; process refunds via your Idram merchant portal.', 'oonak-armenian-payments' ) );
	}

	public function fetch_status( array $transaction, array $config ) {
		return Transaction_Result::unsupported( __( 'Idram pushes payment status via RESULT_URL callbacks.', 'oonak-armenian-payments' ) );
	}

	private function resolve_credentials( array $config, $mode ) {
		$prefix  = ( 'live' === $mode ) ? 'live_' : 'test_';
		$raw_url = (string) Settings::resolve_gateway_field( self::SLUG, $prefix . 'gateway_url', isset( $config[ $prefix . 'gateway_url' ] ) ? (string) $config[ $prefix . 'gateway_url' ] : self::DEFAULT_GATEWAY_URL );
		if ( '' === trim( $raw_url ) && ! preg_match( '/[\x00-\x1f\x7f]/', $raw_url ) ) {
			$gateway_url = self::DEFAULT_GATEWAY_URL;
		} else {
			$gateway_url = Settings::validate_endpoint_url( $raw_url, array( 'idram.am' ), array( 443 ), false );
		}

		return array(
			'gateway_url' => $gateway_url,
			'rec_account' => trim( (string) Settings::resolve_gateway_field( self::SLUG, $prefix . 'rec_account', isset( $config[ $prefix . 'rec_account' ] ) ? (string) $config[ $prefix . 'rec_account' ] : '' ) ),
			'secret_key'  => trim( (string) Settings::resolve_gateway_field( self::SLUG, $prefix . 'secret_key', isset( $config[ $prefix . 'secret_key' ] ) ? (string) $config[ $prefix . 'secret_key' ] : '' ) ),
			'email'       => trim( (string) Settings::resolve_gateway_field( self::SLUG, $prefix . 'email', isset( $config[ $prefix . 'email' ] ) ? (string) $config[ $prefix . 'email' ] : '' ) ),
		);
	}

	private function map_language( $lang ) {
		$lang = strtolower( substr( (string) $lang, 0, 2 ) );
		if ( in_array( $lang, array( 'hy', 'am' ), true ) ) {
			return 'AM';
		}
		if ( 'ru' === $lang ) {
			return 'RU';
		}
		return 'EN';
	}
}
