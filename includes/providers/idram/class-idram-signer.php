<?php
/**
 * Idram Merchant API MD5 Checksum Calculator & Timing-Safe Verifier.
 *
 * Per official Idram Merchant API specification (Section 4b):
 * EDP_CHECKSUM = strtoupper( md5( EDP_REC_ACCOUNT . ':' . EDP_AMOUNT . ':' . SECRET_KEY . ':' . EDP_BILL_NO . ':' . EDP_PAYER_ACCOUNT . ':' . EDP_TRANS_ID . ':' . EDP_TRANS_DATE ) )
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Idram;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure cryptographic checksum helper for Idram RESULT_URL callbacks.
 */
class Idram_Signer {

	/**
	 * Compute the uppercase MD5 checksum for an Idram payment confirmation payload.
	 *
	 * @param string $rec_account   Merchant IdramID (EDP_REC_ACCOUNT).
	 * @param string $amount        Exact EDP_AMOUNT string as received from Idram.
	 * @param string $secret_key    Merchant SECRET_KEY.
	 * @param string $bill_no       Merchant bill/order ID (EDP_BILL_NO).
	 * @param string $payer_account Customer IdramID (EDP_PAYER_ACCOUNT).
	 * @param string $trans_id      14-char Idram transaction ID (EDP_TRANS_ID).
	 * @param string $trans_date    Transaction date dd/mm/yyyy (EDP_TRANS_DATE).
	 * @return string Uppercase 32-char MD5 hex digest.
	 */
	public static function compute_checksum( $rec_account, $amount, $secret_key, $bill_no, $payer_account, $trans_id, $trans_date ) {
		$source = implode(
			':',
			array(
				(string) $rec_account,
				(string) $amount,
				(string) $secret_key,
				(string) $bill_no,
				(string) $payer_account,
				(string) $trans_id,
				(string) $trans_date,
			)
		);

		return strtoupper( md5( $source ) );
	}

	/**
	 * Timing-safe verification of incoming Idram EDP_CHECKSUM.
	 *
	 * @param array  $payload    Incoming POST parameters.
	 * @param string $rec_account Expected merchant IdramID.
	 * @param string $secret_key Merchant SECRET_KEY.
	 * @return bool
	 */
	public static function verify_checksum( array $payload, $rec_account, $secret_key ) {
		if ( '' === (string) $rec_account || '' === (string) $secret_key ) {
			return false;
		}

		$received = isset( $payload['EDP_CHECKSUM'] ) ? strtoupper( trim( (string) $payload['EDP_CHECKSUM'] ) ) : '';
		if ( '' === $received ) {
			return false;
		}

		$expected = self::compute_checksum(
			$rec_account,
			isset( $payload['EDP_AMOUNT'] ) ? (string) $payload['EDP_AMOUNT'] : '',
			$secret_key,
			isset( $payload['EDP_BILL_NO'] ) ? (string) $payload['EDP_BILL_NO'] : '',
			isset( $payload['EDP_PAYER_ACCOUNT'] ) ? (string) $payload['EDP_PAYER_ACCOUNT'] : '',
			isset( $payload['EDP_TRANS_ID'] ) ? (string) $payload['EDP_TRANS_ID'] : '',
			isset( $payload['EDP_TRANS_DATE'] ) ? (string) $payload['EDP_TRANS_DATE'] : ''
		);

		return hash_equals( $expected, $received );
	}
}
