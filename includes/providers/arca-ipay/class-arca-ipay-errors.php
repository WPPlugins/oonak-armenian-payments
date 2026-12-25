<?php
/**
 * Armenian Card CJSC BPC IPay (Merchant Manual 1.55.1.0) error codes & order states.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Arca_Ipay;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Arca_Ipay_Errors {

	public static function order_status_label( $status ) {
		$map = array(
			'0' => 'Order registered, not paid',
			'1' => 'Pre-authorization amount held (two-phase payment)',
			'2' => 'Amount deposited successfully',
			'3' => 'Authorization reversed',
			'4' => 'Transaction refunded',
			'5' => 'Authorization initiated via issuer ACS (3-D Secure)',
			'6' => 'Authorization declined',
		);
		$key = (string) $status;
		return isset( $map[ $key ] ) ? $map[ $key ] : 'Unknown order status (' . $key . ')';
	}

	public static function error_code_message( $code ) {
		$map = array(
			'0' => 'No system error',
			'1' => 'Duplicate order number (order already registered)',
			'2' => 'Order declined due to payment credential error',
			'3' => 'Unknown or unsupported currency',
			'4' => 'Required parameter missing',
			'5' => 'Access denied or invalid parameter value',
			'6' => 'Unregistered orderId',
			'7' => 'System error or invalid state transition',
		);
		$key = trim( (string) $code );
		return isset( $map[ $key ] ) ? $map[ $key ] : 'IPay error code ' . $key;
	}

	public static function action_code_message( $code ) {
		$map = array(
			'0'    => 'Approved',
			'100'  => 'Declined by issuer bank',
			'101'  => 'Expired card',
			'104'  => 'Restricted card',
			'107'  => 'Contact card issuer',
			'111'  => 'Invalid card number',
			'116'  => 'Insufficient funds',
			'119'  => 'Transaction not permitted to cardholder',
			'121'  => 'Exceeds withdrawal/spending limit',
			'125'  => 'Card not effective or invalid',
			'200'  => 'Declined — pick up card / fraud restriction',
			'907'  => 'Issuer bank temporarily unavailable',
			'909'  => 'Processing system malfunction',
			'913'  => 'Duplicate transaction',
			'999'  => '3-D Secure authentication failed or declined',
			'-100' => 'No payment attempts made before session expired',
		);
		$key = trim( (string) $code );
		return isset( $map[ $key ] ) ? $map[ $key ] : '';
	}

	public static function format_message( $error_code, $error_msg = '', $action_code = '', $action_desc = '' ) {
		$parts = array();
		if ( '' !== trim( (string) $action_desc ) ) {
			$parts[] = trim( (string) $action_desc );
		} elseif ( '' !== trim( (string) $action_code ) ) {
			$mapped = self::action_code_message( $action_code );
			if ( '' !== $mapped ) {
				$parts[] = $mapped; }
		}
		if ( '' !== trim( (string) $error_msg ) && ( empty( $parts ) || false === stripos( $parts[0], trim( (string) $error_msg ) ) ) ) {
			$parts[] = trim( (string) $error_msg );
		}
		if ( empty( $parts ) && '' !== trim( (string) $error_code ) ) {
			$parts[] = self::error_code_message( $error_code );
		}
		return implode( ' — ', $parts );
	}
}
