<?php
/**
 * Telcell Wallet Payment Provider (Official WEB Protocol v1).
 *
 * Implements:
 * - HTML Form POST (action=PostInvoice) to https://telcellmoney.am/invoices
 * - Armenian Dram currency sign ("֏"), base64-encoded product & issuer_id, MD5 security_code
 * - Server-to-server callback verification (checksum = md5(shop_key+invoice+issuer_id+payment_id+currency+sum+time+status))
 * - Full status mapping: PAID, NEW, REJECTED, EXPIRED, CANCELLED, CANCELLED FOR REPEAT
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Telcell;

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
 * Telcell Wallet protocol adapter.
 */
class Telcell_Provider implements Provider_Interface {

	const GATEWAY_ID = 'oonak_telcell';
	const SLUG       = 'telcell';

	const DEFAULT_GATEWAY_URL = 'https://telcellmoney.am/invoices';
	const CURRENCY_SYMBOL     = '֏';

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
				'name'                 => __( 'Telcell Wallet', 'oonak-armenian-payments' ),
				'default_title'        => __( 'Telcell Wallet', 'oonak-armenian-payments' ),
				'default_description'  => __( 'Pay securely with your Telcell Wallet account or mobile app.', 'oonak-armenian-payments' ),
				'admin_description'    => __( 'Official Telcell Wallet WEB v1 integration with PostInvoice signing, Base64 order encoding, and MD5 callback checksum verification.', 'oonak-armenian-payments' ),
				'logo_file'            => 'telcell.png',
				'badge_files'          => array(),
				'supported_currencies' => array( 'AMD' ),
				'capabilities'         => array( 'products', 'form_post' ),
				'hdm_tender'           => 'card',
				'gateway_class'        => __NAMESPACE__ . '\\Telcell_Gateway',
				'status'               => 'active',
				'brand_color'          => '#FF6B00',
			)
		);
	}

	public function get_settings_fields() {
		return array(
			'section_test'     => array(
				'title'       => __( 'Test / Sandbox Credentials (Telcell Wallet)', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'Provide your Server Callback URL (Callback Link) and Return URL (Redirect Page Link) shown above to Telcell technical support.', 'oonak-armenian-payments' ),
			),
			'test_gateway_url' => array(
				'title'       => __( 'Test Invoice Endpoint URL', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => self::DEFAULT_GATEWAY_URL,
				'placeholder' => self::DEFAULT_GATEWAY_URL,
				'desc_tip'    => true,
				'description' => __( 'Telcell PostInvoice URL (default: https://telcellmoney.am/invoices).', 'oonak-armenian-payments' ),
			),
			'test_issuer'      => array(
				'title'       => __( 'Test Shop Issuer Email (issuer)', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Merchant email registered with Telcell for sandbox invoices (e.g., shop@example.am).', 'oonak-armenian-payments' ),
			),
			'test_shop_key'    => array(
				'title'       => __( 'Test Shop Key (shop_key)', 'oonak-armenian-payments' ),
				'type'        => 'password',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Secret shop key issued by Telcell for MD5 security_code and callback checksum verification.', 'oonak-armenian-payments' ),
			),
			'section_live'     => array(
				'title'       => __( 'Live / Production Credentials (Telcell Wallet)', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'Used when Environment is switched to Live. Also supports wp-config.php constants (OONAK_AP_TELCELL_LIVE_ISSUER, OONAK_AP_TELCELL_LIVE_SHOP_KEY).', 'oonak-armenian-payments' ),
			),
			'live_gateway_url' => array(
				'title'       => __( 'Live Invoice Endpoint URL', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => self::DEFAULT_GATEWAY_URL,
				'placeholder' => self::DEFAULT_GATEWAY_URL,
				'desc_tip'    => true,
				'description' => __( 'Production Telcell PostInvoice endpoint URL.', 'oonak-armenian-payments' ),
			),
			'live_issuer'      => array(
				'title'       => __( 'Live Shop Issuer Email (issuer)', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Production merchant issuer email registered with Telcell.', 'oonak-armenian-payments' ),
			),
			'live_shop_key'    => array(
				'title'       => __( 'Live Shop Key (shop_key)', 'oonak-armenian-payments' ),
				'type'        => 'password',
				'default'     => '',
				'desc_tip'    => true,
				'description' => __( 'Production secret shop key issued by Telcell.', 'oonak-armenian-payments' ),
			),
			'section_protocol' => array(
				'title'       => __( 'Telcell Invoice Options', 'oonak-armenian-payments' ),
				'type'        => 'title',
				'description' => __( 'Configure invoice expiration window.', 'oonak-armenian-payments' ),
			),
			'valid_days'       => array(
				'title'             => __( 'Invoice Validity (days)', 'oonak-armenian-payments' ),
				'type'              => 'number',
				'default'           => '1',
				'desc_tip'          => true,
				'description'       => __( 'Number of days the Telcell invoice remains valid for payment (1–30).', 'oonak-armenian-payments' ),
				'custom_attributes' => array(
					'min' => '1',
					'max' => '30',
				),
			),
		);
	}

	public function get_secret_field_keys() {
		return array( 'test_shop_key', 'live_shop_key' );
	}

	public function is_configured( array $config, $mode ) {
		$creds = $this->resolve_credentials( $config, $mode );
		return '' !== $creds['gateway_url']
			&& '' !== $creds['issuer']
			&& '' !== $creds['shop_key'];
	}

	public function start_checkout( Checkout_Request $request, array $config ) {
		$creds = $this->resolve_credentials( $config, $request->mode );
		if ( ! $this->is_configured( $config, $request->mode ) ) {
			return Checkout_Response::failure(
				__( 'Telcell Wallet credentials are incomplete. Please check gateway settings.', 'oonak-armenian-payments' ),
				'config_incomplete'
			);
		}

		if ( 'AMD' !== strtoupper( $request->currency ) ) {
			return Checkout_Response::failure(
				__( 'Telcell Wallet only supports AMD currency.', 'oonak-armenian-payments' ),
				'unsupported_currency'
			);
		}

		$amount   = (float) $request->amount;
		$price    = ( (float) floor( $amount ) === $amount ) ? (string) (int) round( $amount ) : number_format( $amount, 2, '.', '' );
		$currency = self::CURRENCY_SYMBOL;
		// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required by Telcell WEB v1 PostInvoice protocol.
		$product_b64   = base64_encode( mb_substr( sanitize_text_field( $request->description ), 0, 200, 'UTF-8' ) );
		$issuer_id_b64 = base64_encode( $request->gateway_order_id );
		// phpcs:enable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$valid_days = isset( $config['valid_days'] ) ? (string) max( 1, min( 30, (int) $config['valid_days'] ) ) : '1';
		$lang       = $this->map_language( $request->language );

		$security_code = Telcell_Signer::compute_request_code(
			$creds['shop_key'],
			$creds['issuer'],
			$currency,
			$price,
			$product_b64,
			$issuer_id_b64,
			$valid_days
		);

		$fields = array(
			'action'        => 'PostInvoice',
			'issuer'        => $creds['issuer'],
			'currency'      => $currency,
			'price'         => $price,
			'product'       => $product_b64,
			'issuer_id'     => $issuer_id_b64,
			'valid_days'    => $valid_days,
			'lang'          => $lang,
			'security_code' => $security_code,
		);

		$this->logger->info(
			'Prepared Telcell Wallet PostInvoice form.',
			array(
				'order_id'  => $request->order_id,
				'issuer_id' => $request->gateway_order_id,
				'price'     => $price,
			)
		);

		return Checkout_Response::form_post(
			$creds['gateway_url'],
			$fields,
			$request->gateway_order_id,
			'PostInvoice',
			array(
				'action' => $creds['gateway_url'],
				'fields' => $fields,
			)
		);
	}

	public function handle_callback( array $payload, array $config, $context = 'callback' ) {
		$mode     = ( isset( $config['environment'] ) && 'live' === $config['environment'] ) ? 'live' : 'test';
		$creds    = $this->resolve_credentials( $config, $mode );
		$safe_raw = $this->filter_callback_payload( $payload );

		if ( ! $this->is_configured( $config, $mode ) ) {
			return Transaction_Result::rejected( __( 'Telcell Wallet credentials are not configured.', 'oonak-armenian-payments' ), $safe_raw );
		}

		// Browser redirect (Redirect Page Link) does not carry signed settlement fields.
		if ( 'return' === $context && empty( $safe_raw['checksum'] ) ) {
			$issuer_id = isset( $safe_raw['issuer_id'] ) ? $safe_raw['issuer_id'] : '';
			return new Transaction_Result(
				array(
					'verified'         => false,
					'status'           => Transaction_Result::STATUS_PENDING,
					'gateway_order_id' => $issuer_id,
					'message'          => __( 'Waiting for Telcell Wallet payment confirmation.', 'oonak-armenian-payments' ),
					'raw'              => $safe_raw,
				)
			);
		}

		$required = array( 'invoice', 'issuer_id', 'status', 'checksum' );
		foreach ( $required as $field ) {
			if ( ! isset( $safe_raw[ $field ] ) || '' === $safe_raw[ $field ] ) {
				return Transaction_Result::rejected(
					/* translators: %s: missing Telcell callback parameter name. */
					sprintf( __( 'Missing required Telcell callback field: %s', 'oonak-armenian-payments' ), $field ),
					$safe_raw
				);
			}
		}

		if ( ! Telcell_Signer::verify_callback_checksum( $safe_raw, $creds['shop_key'] ) ) {
			$this->logger->warning(
				'Telcell callback checksum verification failed.',
				array(
					'invoice'   => $safe_raw['invoice'],
					'issuer_id' => $safe_raw['issuer_id'],
				)
			);
			return Transaction_Result::rejected( __( 'Invalid Telcell callback checksum.', 'oonak-armenian-payments' ), $safe_raw );
		}

		$raw_status   = strtoupper( $safe_raw['status'] );
		$invoice      = $safe_raw['invoice'];
		$issuer_id    = $safe_raw['issuer_id'];
		$payment_id   = isset( $safe_raw['payment_id'] ) ? $safe_raw['payment_id'] : '';
		$buyer        = isset( $safe_raw['buyer'] ) ? $safe_raw['buyer'] : '';
		$raw_sum      = isset( $safe_raw['sum'] ) ? str_replace( array( ' ', ',' ), array( '', '.' ), $safe_raw['sum'] ) : '';
		$sum          = ( '' !== $raw_sum && is_numeric( $raw_sum ) ) ? (float) $raw_sum : null;
		$raw_currency = isset( $safe_raw['currency'] ) ? $safe_raw['currency'] : '';
		if ( in_array( strtoupper( $raw_currency ), array( '051', 'AMD' ), true ) || self::CURRENCY_SYMBOL === $raw_currency ) {
			$currency = 'AMD';
		} else {
			$currency = strtoupper( $raw_currency );
		}

		if ( 'PAID' === $raw_status ) {
			if ( null === $sum ) {
				return Transaction_Result::rejected( __( 'Telcell PAID callback is missing a valid payment amount (sum).', 'oonak-armenian-payments' ), $safe_raw );
			}
			$status = Transaction_Result::STATUS_COMPLETED;
			/* translators: 1: Telcell invoice ID, 2: Telcell payment ID. */
			$message = sprintf( __( 'Telcell invoice #%1$s paid (Payment ID: %2$s).', 'oonak-armenian-payments' ), $invoice, $payment_id );
		} elseif ( 'NEW' === $raw_status ) {
			$status = Transaction_Result::STATUS_PENDING;
			/* translators: %s: Telcell invoice ID. */
			$message = sprintf( __( 'Telcell invoice #%s created and awaiting payment.', 'oonak-armenian-payments' ), $invoice );
		} else {
			// REJECTED, EXPIRED, CANCELLED, CANCELLED FOR REPEAT.
			$status = Transaction_Result::STATUS_FAILED;
			/* translators: 1: Telcell invoice ID, 2: Telcell status code. */
			$message = sprintf( __( 'Telcell invoice #%1$s status: %2$s.', 'oonak-armenian-payments' ), $invoice, $raw_status );
		}

		return new Transaction_Result(
			array(
				'verified'         => true,
				'status'           => $status,
				'gateway_order_id' => $issuer_id,
				'rrn'              => $payment_id,
				'int_ref'          => $invoice,
				'response_code'    => $raw_status,
				'amount'           => $sum,
				'currency'         => $currency,
				'card_masked'      => '' !== $buyer ? 'Telcell ' . $buyer : '',
				'message'          => $message,
				'http_reply'       => 'OK',
				'http_status'      => 200,
				'raw'              => $safe_raw,
			)
		);
	}

	private function filter_callback_payload( array $payload ) {
		$allowed = array(
			'invoice',
			'issuer_id',
			'payment_id',
			'buyer',
			'currency',
			'sum',
			'time',
			'status',
			'checksum',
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
		return Transaction_Result::unsupported( __( 'Telcell Wallet settles invoices immediately and does not use separate pre-auth capture.', 'oonak-armenian-payments' ) );
	}

	public function refund( array $transaction, $amount, $reason, array $config ) {
		return Transaction_Result::unsupported( __( 'Telcell WEB v1 does not expose a refund API; process refunds via Telcell Business.', 'oonak-armenian-payments' ) );
	}

	public function fetch_status( array $transaction, array $config ) {
		return Transaction_Result::unsupported( __( 'Telcell Wallet pushes invoice status updates via server Callback Link.', 'oonak-armenian-payments' ) );
	}

	private function resolve_credentials( array $config, $mode ) {
		$prefix  = ( 'live' === $mode ) ? 'live_' : 'test_';
		$raw_url = (string) Settings::resolve_gateway_field( self::SLUG, $prefix . 'gateway_url', isset( $config[ $prefix . 'gateway_url' ] ) ? (string) $config[ $prefix . 'gateway_url' ] : self::DEFAULT_GATEWAY_URL );
		if ( '' === trim( $raw_url ) && ! preg_match( '/[\x00-\x1f\x7f]/', $raw_url ) ) {
			$gateway_url = self::DEFAULT_GATEWAY_URL;
		} else {
			$gateway_url = Settings::validate_endpoint_url( $raw_url, array( 'telcellmoney.am', 'telcell.am' ), array( 443 ), false );
		}

		return array(
			'gateway_url' => $gateway_url,
			'issuer'      => trim( (string) Settings::resolve_gateway_field( self::SLUG, $prefix . 'issuer', isset( $config[ $prefix . 'issuer' ] ) ? (string) $config[ $prefix . 'issuer' ] : '' ) ),
			'shop_key'    => trim( (string) Settings::resolve_gateway_field( self::SLUG, $prefix . 'shop_key', isset( $config[ $prefix . 'shop_key' ] ) ? (string) $config[ $prefix . 'shop_key' ] : '' ) ),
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
}
