<?php
/**
 * Global plugin settings and wp-config.php constant resolver.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages global Oonak Armenian Payments settings.
 */
class Settings {

	const OPTION_NAME = 'oonak_ap_settings';

	/**
	 * Cached option array.
	 *
	 * @var array|null
	 */
	private $cache = null;

	/**
	 * Default global settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'debug_logging'            => false,
			'show_gateway_logos'       => true,
			'show_card_badges'         => true,
			'hdm_tax_auto_mapping'     => true,
			'http_timeout'             => 30,
			'delete_data_on_uninstall' => false,
		);
	}

	/**
	 * Retrieve all settings merged with defaults.
	 *
	 * @return array
	 */
	public function all() {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION_NAME, array() );
			$stored      = is_array( $stored ) ? $stored : array();
			$this->cache = array_merge( self::defaults(), $stored );
		}

		return $this->cache;
	}

	/**
	 * Retrieve a single setting value.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Fallback value.
	 * @return mixed
	 */
	public function get( $key, $fallback = null ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Whether verbose debug logging is enabled globally.
	 *
	 * @return bool
	 */
	public function is_debug_enabled() {
		return (bool) $this->get( 'debug_logging', false );
	}

	/**
	 * Save sanitized global settings.
	 *
	 * @param array $raw Raw submitted values.
	 * @return array Saved settings.
	 */
	public function save( array $raw ) {
		$sanitized = self::sanitize( $raw );
		update_option( self::OPTION_NAME, $sanitized, false );
		$this->flush_cache();
		return $sanitized;
	}

	/**
	 * Clear in-memory cache.
	 *
	 * @return void
	 */
	public function flush_cache() {
		$this->cache = null;
	}

	/**
	 * Sanitize global settings input.
	 *
	 * @param array $raw Raw input.
	 * @return array
	 */
	public static function sanitize( array $raw ) {
		$timeout = isset( $raw['http_timeout'] ) ? absint( $raw['http_timeout'] ) : 30;
		$timeout = max( 10, min( 120, $timeout ) );

		return array(
			'debug_logging'            => ! empty( $raw['debug_logging'] ),
			'show_gateway_logos'       => ! empty( $raw['show_gateway_logos'] ),
			'show_card_badges'         => ! empty( $raw['show_card_badges'] ),
			'hdm_tax_auto_mapping'     => ! empty( $raw['hdm_tax_auto_mapping'] ),
			'http_timeout'             => $timeout,
			'delete_data_on_uninstall' => ! empty( $raw['delete_data_on_uninstall'] ),
		);
	}

	/**
	 * Build the wp-config.php constant name for a gateway setting field.
	 *
	 * Example: gateway_slug='acba-way4', field_key='test_secret_key'
	 * -> 'OONAK_AP_ACBA_WAY4_TEST_SECRET_KEY'
	 *
	 * @param string $provider_slug Provider slug.
	 * @param string $field_key     Setting field key.
	 * @return string
	 */
	public static function constant_name( $provider_slug, $field_key ) {
		$slug  = strtoupper( preg_replace( '/[^a-zA-Z0-9]+/', '_', (string) $provider_slug ) );
		$field = strtoupper( preg_replace( '/[^a-zA-Z0-9]+/', '_', (string) $field_key ) );
		return 'OONAK_AP_' . trim( $slug, '_' ) . '_' . trim( $field, '_' );
	}

	/**
	 * Check whether a gateway field is defined via a wp-config.php constant.
	 *
	 * @param string $provider_slug Provider slug.
	 * @param string $field_key     Setting field key.
	 * @return bool
	 */
	public static function is_from_constant( $provider_slug, $field_key ) {
		$const = self::constant_name( $provider_slug, $field_key );
		return defined( $const ) && is_string( constant( $const ) ) && '' !== constant( $const );
	}

	/**
	 * Read a gateway field value from wp-config.php constant if defined, else fallback.
	 *
	 * @param string $provider_slug Provider slug.
	 * @param string $field_key     Setting field key.
	 * @param string $fallback      Stored option value.
	 * @return string
	 */
	public static function resolve_gateway_field( $provider_slug, $field_key, $fallback = '' ) {
		$const = self::constant_name( $provider_slug, $field_key );
		if ( defined( $const ) && is_string( constant( $const ) ) && '' !== constant( $const ) ) {
			return (string) constant( $const );
		}
		return (string) $fallback;
	}

	/**
	 * Strictly validate an editable gateway endpoint URL against an official domain allowlist.
	 *
	 * Requires HTTPS, rejects userinfo/query/fragment/control chars/IP literals/path traversal,
	 * and enforces exact domain or subdomain match plus allowed HTTPS ports.
	 *
	 * @param string             $url                  Candidate URL.
	 * @param array<int, string> $allowed_domains      Allowed base domains (lowercase).
	 * @param array<int, int>    $allowed_ports        Allowed ports when port is explicitly specified.
	 * @param bool               $strip_trailing_slash Whether to trim trailing slashes.
	 * @return string Validated URL, or empty string if invalid.
	 */
	public static function validate_endpoint_url( $url, array $allowed_domains, array $allowed_ports = array( 443 ), $strip_trailing_slash = true ) {
		$raw = (string) $url;
		if ( '' === $raw || preg_match( '/[\x00-\x1f\x7f\\\\]/', $raw ) ) {
			return '';
		}
		$trimmed = trim( $raw );
		if ( '' === $trimmed || preg_match( '/[\s?#\@]/', $trimmed ) ) {
			return '';
		}
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $trimmed ) : parse_url( $trimmed );
		if ( ! is_array( $parts ) ) {
			return '';
		}
		if ( 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) ) {
			return '';
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return '';
		}
		$host = strtolower( (string) ( $parts['host'] ?? '' ) );
		if ( '' === $host || false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		if ( ! preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/', $host ) ) {
			return '';
		}
		$host_ok = false;
		foreach ( $allowed_domains as $domain ) {
			$domain = strtolower( trim( (string) $domain ) );
			if ( '' === $domain ) {
				continue;
			}
			if ( $host === $domain || substr( $host, -strlen( '.' . $domain ) ) === '.' . $domain ) {
				$host_ok = true;
				break;
			}
		}
		if ( ! $host_ok ) {
			return '';
		}
		if ( isset( $parts['port'] ) && ! in_array( (int) $parts['port'], $allowed_ports, true ) ) {
			return '';
		}
		$path = (string) ( $parts['path'] ?? '' );
		if ( false !== strpos( $path, '..' ) ) {
			return '';
		}
		return $strip_trailing_slash ? rtrim( $trimmed, '/' ) : $trimmed;
	}
}
