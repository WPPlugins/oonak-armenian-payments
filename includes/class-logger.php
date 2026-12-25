<?php
/**
 * Credential-masked logger backed by WooCommerce's WC_Logger.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes structured, secret-masked logs to WooCommerce -> Status -> Logs.
 */
class Logger {

	const SOURCE = 'oonak-armenian-payments';

	/**
	 * Settings instance.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Global settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Log a verbose debug entry (only when debug logging is enabled).
	 *
	 * @param string $message Log message.
	 * @param array  $context Structured context.
	 * @return void
	 */
	public function debug( $message, array $context = array() ) {
		if ( ! $this->settings->is_debug_enabled() ) {
			return;
		}
		$this->write( 'debug', $message, $context );
	}

	/**
	 * Log an informational entry (when debug logging is enabled or forced).
	 *
	 * @param string $message Log message.
	 * @param array  $context Structured context.
	 * @param bool   $force   Force logging (e.g. when per-gateway debug is on).
	 * @return void
	 */
	public function info( $message, array $context = array(), $force = false ) {
		if ( ! $force && ! $this->settings->is_debug_enabled() ) {
			return;
		}
		$this->write( 'info', $message, $context );
	}

	/**
	 * Log a warning (always recorded).
	 *
	 * @param string $message Log message.
	 * @param array  $context Structured context.
	 * @return void
	 */
	public function warning( $message, array $context = array() ) {
		$this->write( 'warning', $message, $context );
	}

	/**
	 * Log an error (always recorded).
	 *
	 * @param string $message Log message.
	 * @param array  $context Structured context.
	 * @return void
	 */
	public function error( $message, array $context = array() ) {
		$this->write( 'error', $message, $context );
	}

	/**
	 * Write a masked log entry via wc_get_logger().
	 *
	 * @param string $level   WC log level.
	 * @param string $message Message text.
	 * @param array  $context Context array.
	 * @return void
	 */
	private function write( $level, $message, array $context = array() ) {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		$logger = wc_get_logger();
		if ( ! $logger ) {
			return;
		}

		$formatted = (string) $message;
		if ( ! empty( $context ) ) {
			$safe_context = self::mask_sensitive( $context );
			$encoded      = wp_json_encode( $safe_context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			if ( is_string( $encoded ) ) {
				$formatted .= ' | ' . $encoded;
			}
		}

		$logger->log( $level, $formatted, array( 'source' => self::SOURCE ) );
	}

	/**
	 * Recursively mask secrets, passwords, signing keys, tokens, and card data.
	 *
	 * @param mixed $data Arbitrary context value.
	 * @return mixed
	 */
	public static function mask_sensitive( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		$partial_mask_keys = array(
			'p_sign',
			'checksum',
			'edp_checksum',
			'signature',
		);

		$redact_substrings = array(
			'password',
			'merchantpass',
			'passwd',
			'secret',
			'mac_key',
			'shop_key',
			'security_code',
			'token',
			'bearer',
			'authorization',
			'clientid',
			'client_id',
			'opaque',
			'm_info',
			'card_pan',
			'pan',
			'cvc',
			'cvv',
		);

		$out = array();

		foreach ( $data as $key => $value ) {
			$lower = strtolower( (string) $key );
			if ( in_array( $lower, $partial_mask_keys, true ) ) {
				$str         = is_scalar( $value ) ? (string) $value : '';
				$out[ $key ] = strlen( $str ) > 8
					? substr( $str, 0, 4 ) . '…' . substr( $str, -4 )
					: '********';
				continue;
			}

			$should_redact = false;
			foreach ( $redact_substrings as $needle ) {
				if ( false !== strpos( $lower, $needle ) ) {
					$should_redact = true;
					break;
				}
			}

			if ( $should_redact ) {
				$out[ $key ] = '[REDACTED]';
			} elseif ( is_array( $value ) ) {
				$out[ $key ] = self::mask_sensitive( $value );
			} else {
				$out[ $key ] = $value;
			}
		}

		return $out;
	}
}
