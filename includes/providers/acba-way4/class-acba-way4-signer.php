<?php
/**
 * OpenWay WAY4 e-Commerce Gateway MAC (P_SIGN) Signer & Verifier.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Acba_Way4;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Acba_Way4_Signer {

	const AUTH_REQUEST_FIELDS = array(
		'AMOUNT',
		'CURRENCY',
		'ORDER',
		'DESC',
		'MERCH_NAME',
		'MERCH_URL',
		'MERCHANT',
		'TERMINAL',
		'EMAIL',
		'TRTYPE',
		'COUNTRY',
		'MERCH_GMT',
		'TIMESTAMP',
		'NONCE',
		'BACKREF',
	);

	const COMPLETION_REQUEST_FIELDS = array(
		'ORDER',
		'AMOUNT',
		'CURRENCY',
		'RRN',
		'INT_REF',
		'TRTYPE',
		'TERMINAL',
		'TIMESTAMP',
		'NONCE',
	);

	const RESPONSE_FIELDS = array(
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
	);

	public static function build_mac_source( array $fields, array $field_order ) {
		$source = '';

		foreach ( $field_order as $key ) {
			if ( ! array_key_exists( $key, $fields ) || null === $fields[ $key ] ) {
				$source .= '-';
				continue;
			}

			$val = (string) $fields[ $key ];
			if ( '' === $val ) {
				$source .= '-';
				continue;
			}

			$source .= strlen( $val ) . $val;
		}

		return $source;
	}

	public static function resolve_key_bytes( $secret, $key_format = 'auto' ) {
		$secret = trim( (string) $secret );
		$format = strtolower( trim( (string) $key_format ) );

		if ( 'raw' === $format ) {
			return $secret;
		}

		if ( 'hex' === $format ) {
			if ( 0 === strlen( $secret ) % 2 && ctype_xdigit( $secret ) ) {
				$decoded = hex2bin( $secret );
				if ( false !== $decoded ) {
					return $decoded;
				}
			}
			return $secret;
		}

		if ( strlen( $secret ) >= 28 && 0 === strlen( $secret ) % 2 && ctype_xdigit( $secret ) ) {
			$decoded = hex2bin( $secret );
			if ( false !== $decoded ) {
				return $decoded;
			}
		}

		return $secret;
	}

	public static function sign( $mac_source, $secret, $algorithm = 'sha1', $key_format = 'auto' ) {
		$algo = self::normalize_algorithm( $algorithm );
		$key  = self::resolve_key_bytes( $secret, $key_format );

		return strtoupper( hash_hmac( $algo, (string) $mac_source, $key ) );
	}

	public static function sign_fields( array $fields, array $field_order, $secret, $algorithm = 'sha1', $key_format = 'auto' ) {
		$source = self::build_mac_source( $fields, $field_order );
		return self::sign( $source, $secret, $algorithm, $key_format );
	}

	public static function verify_fields( array $fields, array $field_order, $received, $secret, $algorithm = 'sha1', $key_format = 'auto' ) {
		if ( '' === trim( (string) $secret ) ) {
			return false;
		}

		$received = strtoupper( trim( (string) $received ) );
		if ( '' === $received || ! ctype_xdigit( $received ) ) {
			return false;
		}

		$expected = self::sign_fields( $fields, $field_order, $secret, $algorithm, $key_format );

		return hash_equals( $expected, $received );
	}

	public static function generate_nonce( $num_bytes = 16 ) {
		$num_bytes = max( 8, min( 32, (int) $num_bytes ) );
		return strtoupper( bin2hex( random_bytes( $num_bytes ) ) );
	}

	public static function utc_timestamp( $unix_time = null ) {
		return null === $unix_time ? gmdate( 'YmdHis' ) : gmdate( 'YmdHis', (int) $unix_time );
	}

	public static function normalize_algorithm( $algorithm ) {
		$algo = strtolower( trim( (string) $algorithm ) );
		$algo = str_replace( array( 'hmac_', 'hmac-', '-' ), '', $algo );

		if ( in_array( $algo, array( 'sha1', 'sha256', 'sha512' ), true ) ) {
			return $algo;
		}

		return 'sha1';
	}
}
