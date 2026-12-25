<?php
/**
 * Currency mapping and amount formatting utilities for Armenian payment gateways.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ISO 4217 currency & amount helpers shared across all providers.
 */
class Currency {

	/**
	 * ISO 4217 alpha-3 to numeric-3 currency code map.
	 *
	 * @var array<string, string>
	 */
	const ISO_NUMERIC = array(
		'AMD' => '051',
		'USD' => '840',
		'EUR' => '978',
		'RUB' => '643',
		'GBP' => '826',
		'GEL' => '981',
		'CHF' => '756',
		'AED' => '784',
	);

	/**
	 * Convert ISO 4217 alpha-3 code to numeric-3 code.
	 *
	 * @param string $alpha3 Currency alpha-3 code (e.g. 'AMD').
	 * @return string Numeric code (e.g. '051') or empty string if unknown.
	 */
	public static function to_numeric( $alpha3 ) {
		$code = strtoupper( trim( (string) $alpha3 ) );
		return isset( self::ISO_NUMERIC[ $code ] ) ? self::ISO_NUMERIC[ $code ] : '';
	}

	/**
	 * Convert ISO 4217 numeric-3 code back to alpha-3.
	 *
	 * @param string $numeric_code Numeric code (e.g. '051').
	 * @return string Alpha-3 code (e.g. 'AMD') or empty string if unknown.
	 */
	public static function to_alpha( $numeric_code ) {
		$code = str_pad( preg_replace( '/\D+/', '', (string) $numeric_code ), 3, '0', STR_PAD_LEFT );
		$map  = array_flip( self::ISO_NUMERIC );
		return isset( $map[ $code ] ) ? $map[ $code ] : '';
	}

	/**
	 * Format a major-unit amount with fixed decimal point (dot separator, no thousands).
	 *
	 * WAY4 e-Gateway requires "Order total amount with a floating decimal point"
	 * (e.g. '11.48', '1500.00').
	 *
	 * @param float|int|string $amount   Major unit amount.
	 * @param int              $decimals Decimal precision (default 2).
	 * @return string
	 */
	public static function format_decimal( $amount, $decimals = 2 ) {
		return number_format( (float) $amount, (int) $decimals, '.', '' );
	}

	/**
	 * Convert a major-unit amount to minor units (e.g. luma/cents = x100).
	 *
	 * @param float|int|string $amount Major unit amount.
	 * @return int
	 */
	public static function to_minor_units( $amount ) {
		return (int) round( (float) $amount * 100 );
	}

	/**
	 * Resolve the final charge amount and currency for a WooCommerce order,
	 * allowing multi-currency sites to convert via `oonak_ap_convert_amount`.
	 *
	 * @param float       $amount               Order amount.
	 * @param string      $currency             Order ISO alpha-3 currency.
	 * @param string[]    $supported_currencies Provider supported currencies.
	 * @param string      $provider_slug        Provider slug.
	 * @param object|null $order                WC_Order instance if available.
	 * @return array{amount: float, currency: string, supported: bool}
	 */
	public static function resolve_for_provider( $amount, $currency, array $supported_currencies, $provider_slug, $order = null ) {
		$currency  = strtoupper( trim( (string) $currency ) );
		$supported = array_map( 'strtoupper', $supported_currencies );
		$amount    = (float) $amount;

		if ( ! in_array( $currency, $supported, true ) ) {
			/**
			 * Allow multi-currency shops to convert unsupported order currencies
			 * (e.g. USD -> AMD) before sending to an Armenian payment provider.
			 *
			 * Return array( 'amount' => float, 'currency' => 'AMD' ) or float (assumes 'AMD').
			 *
			 * @param float|array $amount        Order amount.
			 * @param string      $currency      Original order currency.
			 * @param string      $provider_slug Provider slug.
			 * @param object|null $order         WC_Order instance.
			 */
			$converted = apply_filters( 'oonak_ap_convert_amount', $amount, $currency, $provider_slug, $order );

			if ( is_array( $converted ) && isset( $converted['amount'], $converted['currency'] ) ) {
				$amount   = (float) $converted['amount'];
				$currency = strtoupper( (string) $converted['currency'] );
			} elseif ( is_numeric( $converted ) && (float) $converted !== $amount && in_array( 'AMD', $supported, true ) ) {
				$amount   = (float) $converted;
				$currency = 'AMD';
			}
		}

		return array(
			'amount'    => round( $amount, 2 ),
			'currency'  => $currency,
			'supported' => in_array( $currency, $supported, true ),
		);
	}
}
