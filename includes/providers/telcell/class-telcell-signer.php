<?php
/**
 * Telcell Wallet MD5 Security Code & Callback Checksum helper.
 *
 * Per official Telcell WEB protocol v1 specification:
 * - Request security_code = md5( shop_key . issuer . currency . price . base64(product) . base64(issuer_id) . valid_days )
 * - Callback checksum     = md5( shop_key . invoice . issuer_id . payment_id . currency . sum . time . status )
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Telcell;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure cryptographic signer/verifier for Telcell Wallet invoices and callbacks.
 */
class Telcell_Signer {

	/**
	 * Compute outbound PostInvoice security_code.
	 *
	 * @param string $shop_key      Merchant secret shop key.
	 * @param string $issuer        Merchant issuer email.
	 * @param string $currency      Invoice currency symbol ("֏").
	 * @param string $price         Formatted invoice amount.
	 * @param string $product_b64   Base64-encoded product/order description.
	 * @param string $issuer_id_b64 Base64-encoded merchant order ID.
	 * @param string $valid_days    Validity period in days.
	 * @return string Lowercase 32-char MD5 hex digest.
	 */
	public static function compute_request_code( $shop_key, $issuer, $currency, $price, $product_b64, $issuer_id_b64, $valid_days ) {
		return hash(
			'md5',
			(string) $shop_key
			. (string) $issuer
			. (string) $currency
			. (string) $price
			. (string) $product_b64
			. (string) $issuer_id_b64
			. (string) $valid_days
		);
	}

	/**
	 * Compute expected callback checksum.
	 *
	 * @param string $shop_key   Merchant secret shop key.
	 * @param string $invoice    Telcell invoice ID.
	 * @param string $issuer_id  Merchant order ID as received in callback.
	 * @param string $payment_id Telcell payment operation ID.
	 * @param string $currency   Currency code/symbol as received in callback.
	 * @param string $sum        Amount string as received in callback.
	 * @param string $time       Event timestamp (yyyy-MM-dd HH:mm:ss).
	 * @param string $status     Invoice status (PAID, REJECTED, NEW, etc.).
	 * @return string Lowercase 32-char MD5 hex digest.
	 */
	public static function compute_callback_checksum( $shop_key, $invoice, $issuer_id, $payment_id, $currency, $sum, $time, $status ) {
		return hash(
			'md5',
			(string) $shop_key
			. (string) $invoice
			. (string) $issuer_id
			. (string) $payment_id
			. (string) $currency
			. (string) $sum
			. (string) $time
			. (string) $status
		);
	}

	/**
	 * Timing-safe verification of incoming Telcell callback checksum.
	 *
	 * @param array  $payload  Incoming POST callback fields.
	 * @param string $shop_key Merchant secret shop key.
	 * @return bool
	 */
	public static function verify_callback_checksum( array $payload, $shop_key ) {
		if ( '' === (string) $shop_key ) {
			return false;
		}

		$received = isset( $payload['checksum'] ) ? strtolower( trim( (string) $payload['checksum'] ) ) : '';
		if ( '' === $received ) {
			return false;
		}

		$expected = self::compute_callback_checksum(
			$shop_key,
			isset( $payload['invoice'] ) ? (string) $payload['invoice'] : '',
			isset( $payload['issuer_id'] ) ? (string) $payload['issuer_id'] : '',
			isset( $payload['payment_id'] ) ? (string) $payload['payment_id'] : '',
			isset( $payload['currency'] ) ? (string) $payload['currency'] : '',
			isset( $payload['sum'] ) ? (string) $payload['sum'] : '',
			isset( $payload['time'] ) ? (string) $payload['time'] : '',
			isset( $payload['status'] ) ? (string) $payload['status'] : ''
		);

		return hash_equals( strtolower( $expected ), $received );
	}
}
