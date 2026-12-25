<?php
/**
 * ACBA Bank WAY4 ACTION & ISO 8583 Response Code (RC) dictionary.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Acba_Way4;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Acba_Way4_Errors {

	public static function action_label( $action ) {
		$map = array(
			'0' => __( 'Transaction successfully completed', 'oonak-armenian-payments' ),
			'1' => __( 'Duplicate transaction detected', 'oonak-armenian-payments' ),
			'2' => __( 'Transaction declined', 'oonak-armenian-payments' ),
			'3' => __( 'Transaction processing error', 'oonak-armenian-payments' ),
		);

		$key = trim( (string) $action );
		return isset( $map[ $key ] ) ? $map[ $key ] : sprintf(
			/* translators: %s: WAY4 ACTION code. */
			__( 'Unknown gateway action (%s)', 'oonak-armenian-payments' ),
			$key
		);
	}

	public static function rc_label( $rc ) {
		$map = array(
			'00'  => __( 'Approved', 'oonak-armenian-payments' ),
			'01'  => __( 'Refer to card issuer', 'oonak-armenian-payments' ),
			'03'  => __( 'Invalid merchant', 'oonak-armenian-payments' ),
			'04'  => __( 'Pick up card', 'oonak-armenian-payments' ),
			'05'  => __( 'Do not honor (declined by card issuer)', 'oonak-armenian-payments' ),
			'12'  => __( 'Invalid transaction', 'oonak-armenian-payments' ),
			'13'  => __( 'Invalid amount', 'oonak-armenian-payments' ),
			'14'  => __( 'Invalid card number', 'oonak-armenian-payments' ),
			'15'  => __( 'No such issuer', 'oonak-armenian-payments' ),
			'30'  => __( 'Format error', 'oonak-armenian-payments' ),
			'33'  => __( 'Expired card', 'oonak-armenian-payments' ),
			'41'  => __( 'Lost card', 'oonak-armenian-payments' ),
			'43'  => __( 'Stolen card', 'oonak-armenian-payments' ),
			'51'  => __( 'Insufficient funds', 'oonak-armenian-payments' ),
			'54'  => __( 'Expired card', 'oonak-armenian-payments' ),
			'55'  => __( 'Incorrect PIN', 'oonak-armenian-payments' ),
			'57'  => __( 'Transaction not permitted to cardholder', 'oonak-armenian-payments' ),
			'58'  => __( 'Transaction not permitted to terminal', 'oonak-armenian-payments' ),
			'59'  => __( 'Suspected fraud', 'oonak-armenian-payments' ),
			'61'  => __( 'Exceeds withdrawal amount limit', 'oonak-armenian-payments' ),
			'62'  => __( 'Restricted card', 'oonak-armenian-payments' ),
			'63'  => __( 'Security violation', 'oonak-armenian-payments' ),
			'65'  => __( 'Activity count limit exceeded', 'oonak-armenian-payments' ),
			'75'  => __( 'PIN entry tries exceeded', 'oonak-armenian-payments' ),
			'82'  => __( 'Incorrect CVV / CVC2', 'oonak-armenian-payments' ),
			'85'  => __( 'No reason to decline', 'oonak-armenian-payments' ),
			'88'  => __( 'Cryptographic failure', 'oonak-armenian-payments' ),
			'89'  => __( 'Authentication failed (3-D Secure)', 'oonak-armenian-payments' ),
			'91'  => __( 'Issuer or switch is inoperative', 'oonak-armenian-payments' ),
			'94'  => __( 'Duplicate transmission', 'oonak-armenian-payments' ),
			'96'  => __( 'System malfunction', 'oonak-armenian-payments' ),
			'-1'  => __( 'Mandatory request field is missing', 'oonak-armenian-payments' ),
			'-2'  => __( 'Bad CGI request', 'oonak-armenian-payments' ),
			'-3'  => __( 'No or invalid response received', 'oonak-armenian-payments' ),
			'-4'  => __( 'Server is not responding', 'oonak-armenian-payments' ),
			'-5'  => __( 'Connection failed', 'oonak-armenian-payments' ),
			'-6'  => __( 'Configuration error', 'oonak-armenian-payments' ),
			'-7'  => __( 'Invalid gateway response', 'oonak-armenian-payments' ),
			'-10' => __( 'Error in the AMOUNT field', 'oonak-armenian-payments' ),
			'-11' => __( 'Error in the CURRENCY field', 'oonak-armenian-payments' ),
			'-12' => __( 'Error in the ORDER field', 'oonak-armenian-payments' ),
			'-13' => __( 'Error in the DESC field', 'oonak-armenian-payments' ),
			'-15' => __( 'Error in the RRN field', 'oonak-armenian-payments' ),
			'-16' => __( 'Error in the INT_REF field', 'oonak-armenian-payments' ),
			'-17' => __( 'Access denied (IP or terminal not allowed)', 'oonak-armenian-payments' ),
			'-19' => __( 'Authentication failed (invalid P_SIGN / MAC)', 'oonak-armenian-payments' ),
			'-20' => __( 'Expired transaction (TIMESTAMP > 1 hour difference)', 'oonak-armenian-payments' ),
			'-21' => __( 'Duplicate transaction', 'oonak-armenian-payments' ),
			'-22' => __( 'Invalid terminal', 'oonak-armenian-payments' ),
			'-24' => __( 'Invalid merchant ID', 'oonak-armenian-payments' ),
			'-25' => __( 'Invalid TRTYPE', 'oonak-armenian-payments' ),
		);

		$key = trim( (string) $rc );
		if ( '' === $key ) {
			return '';
		}

		return isset( $map[ $key ] ) ? $map[ $key ] : sprintf(
			/* translators: %s: WAY4 RC response code. */
			__( 'Gateway response code %s', 'oonak-armenian-payments' ),
			$key
		);
	}

	public static function format( $action, $rc = '' ) {
		$parts = array( self::action_label( $action ) );
		$rc    = trim( (string) $rc );

		if ( '' !== $rc ) {
			$parts[] = sprintf( 'RC %s: %s', $rc, self::rc_label( $rc ) );
		}

		return implode( ' — ', $parts );
	}
}
