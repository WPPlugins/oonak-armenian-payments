<?php
/**
 * Inecobank Payment Gateway (EPG / TSYS SmartVista v1.3) error codes and order statuses.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Ineco;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Error code and OrderStatus dictionary for Inecobank Payment Gateway.
 */
class Ineco_Errors {

	/**
	 * Map Inecobank getOrderStatusExtended orderStatus (0–6) to human label.
	 *
	 * @param int|string $status OrderStatus integer.
	 * @return string
	 */
	public static function order_status_label( $status ) {
		$map = array(
			'0' => 'Order registered, not paid',
			'1' => 'Pre-authorization amount put on hold (two-phase)',
			'2' => 'Amount deposited successfully',
			'3' => 'Authorization reversed',
			'4' => 'Transaction refunded',
			'5' => 'Authorization initiated via issuer ACS (3-D Secure)',
			'6' => 'Authorization declined',
		);
		$key = (string) $status;
		return isset( $map[ $key ] ) ? $map[ $key ] : 'Unknown order status (' . $key . ')';
	}

	/**
	 * Map Inecobank REST errorCode values to clear descriptions.
	 *
	 * @param int|string $code Error code.
	 * @return string
	 */
	public static function error_code_message( $code ) {
		$map = array(
			'0'  => 'No system error',
			'1'  => 'Duplicate order number or missing order identifier',
			'2'  => 'Order declined due to payment credential error',
			'3'  => 'Unknown or unsupported currency',
			'4'  => 'Required parameter missing (orderNumber / userName)',
			'5'  => 'Access denied or invalid request parameter / amount',
			'6'  => 'Unregistered PaymentId / orderId',
			'7'  => 'System error or operation not permitted in current transaction state',
			'10' => 'Required parameter not specified',
			'11' => 'Validation error',
		);
		$key = trim( (string) $code );
		return isset( $map[ $key ] ) ? $map[ $key ] : 'Inecobank error code ' . $key;
	}

	/**
	 * Combine errorCode, errorMessage, and actionCodeDescription cleanly.
	 *
	 * @param string $error_code   errorCode value.
	 * @param string $error_msg    errorMessage from gateway.
	 * @param string $action_desc  actionCodeDescription from gateway.
	 * @return string
	 */
	public static function format_message( $error_code, $error_msg = '', $action_desc = '' ) {
		$parts = array();
		if ( '' !== trim( (string) $action_desc ) ) {
			$parts[] = trim( (string) $action_desc );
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
