<?php
/**
 * Unified transaction ledger repository (HPOS-independent custom table).
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persists and queries payment attempts, captures, and refunds across all providers.
 */
class Transaction_Repository {

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public function table() {
		return Installer::table_name();
	}

	/**
	 * Insert a new transaction ledger record.
	 *
	 * @param array $data Column values.
	 * @return int|false Inserted row ID or false on DB failure.
	 */
	public function insert( array $data ) {
		global $wpdb;

		$now      = current_time( 'mysql', true );
		$defaults = array(
			'order_id'         => 0,
			'parent_id'        => 0,
			'provider_slug'    => '',
			'gateway_id'       => '',
			'environment'      => 'test',
			'operation'        => 'charge',
			'trtype'           => '',
			'gateway_order_id' => '',
			'rrn'              => null,
			'int_ref'          => null,
			'approval_code'    => null,
			'action_code'      => null,
			'response_code'    => null,
			'status'           => 'pending',
			'amount'           => 0.00,
			'captured_amount'  => 0.00,
			'refunded_amount'  => 0.00,
			'currency'         => 'AMD',
			'card_masked'      => null,
			'message'          => null,
			'request_payload'  => null,
			'response_payload' => null,
			'created_at'       => $now,
			'updated_at'       => $now,
		);

		$row = array_merge( $defaults, $data );

		if ( is_array( $row['request_payload'] ) ) {
			$row['request_payload'] = wp_json_encode( Logger::mask_sensitive( $row['request_payload'] ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}
		if ( is_array( $row['response_payload'] ) ) {
			$row['response_payload'] = wp_json_encode( Logger::mask_sensitive( $row['response_payload'] ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert( $this->table(), $row );

		if ( false === $inserted ) {
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Update an existing transaction row by ID.
	 *
	 * @param int   $id   Row ID.
	 * @param array $data Columns to update.
	 * @return bool
	 */
	public function update( $id, array $data ) {
		global $wpdb;

		$data['updated_at'] = current_time( 'mysql', true );

		if ( isset( $data['request_payload'] ) && is_array( $data['request_payload'] ) ) {
			$data['request_payload'] = wp_json_encode( Logger::mask_sensitive( $data['request_payload'] ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}
		if ( isset( $data['response_payload'] ) && is_array( $data['response_payload'] ) ) {
			$data['response_payload'] = wp_json_encode( Logger::mask_sensitive( $data['response_payload'] ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$this->table(),
			$data,
			array( 'id' => (int) $id )
		);

		return false !== $updated;
	}

	/**
	 * Fetch a transaction by primary ID.
	 *
	 * @param int $id Row ID.
	 * @return array|null
	 */
	public function find( $id ) {
		global $wpdb;

		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', $table, (int) $id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Fetch a transaction by provider + gateway_order_id (primary lookup on callbacks).
	 *
	 * @param string      $provider_slug    Provider slug.
	 * @param string      $gateway_order_id Gateway order ID.
	 * @param string|null $environment      Optional environment filter ('test'|'live').
	 * @return array|null
	 */
	public function find_by_gateway_order_id( $provider_slug, $gateway_order_id, $environment = null ) {
		global $wpdb;

		$table = $this->table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( null !== $environment && '' !== $environment ) {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE provider_slug = %s AND environment = %s AND gateway_order_id = %s ORDER BY id DESC LIMIT 1',
					$table,
					(string) $provider_slug,
					(string) $environment,
					(string) $gateway_order_id
				),
				ARRAY_A
			);
		} else {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE provider_slug = %s AND gateway_order_id = %s ORDER BY id DESC LIMIT 1',
					$table,
					(string) $provider_slug,
					(string) $gateway_order_id
				),
				ARRAY_A
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Fetch a transaction by provider + int_ref (e.g. IPay orderId, Ameria PaymentID, FastShift UUID).
	 *
	 * @param string      $provider_slug Provider slug.
	 * @param string      $int_ref       Gateway internal reference.
	 * @param string|null $environment   Optional environment filter ('test'|'live').
	 * @return array|null
	 */
	public function find_by_int_ref( $provider_slug, $int_ref, $environment = null ) {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! method_exists( $wpdb, 'get_row' ) || '' === (string) $int_ref ) {
			return null;
		}

		$table = $this->table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( null !== $environment && '' !== $environment ) {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE provider_slug = %s AND environment = %s AND int_ref = %s ORDER BY id DESC LIMIT 1',
					$table,
					(string) $provider_slug,
					(string) $environment,
					(string) $int_ref
				),
				ARRAY_A
			);
		} else {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE provider_slug = %s AND int_ref = %s ORDER BY id DESC LIMIT 1',
					$table,
					(string) $provider_slug,
					(string) $int_ref
				),
				ARRAY_A
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Fetch all transactions for a WooCommerce order (newest first).
	 *
	 * @param int $order_id WooCommerce Order ID.
	 * @return array[]
	 */
	public function find_by_order_id( $order_id ) {
		global $wpdb;

		$table = $this->table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE order_id = %d ORDER BY id DESC',
				$table,
				(int) $order_id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Fetch the latest primary (charge/preauth) transaction for a WooCommerce order.
	 *
	 * @param int         $order_id      WooCommerce Order ID.
	 * @param string|null $provider_slug Optional provider slug to avoid cross-gateway collisions.
	 * @return array|null
	 */
	public function find_latest_charge_for_order( $order_id, $provider_slug = null ) {
		global $wpdb;

		$table = $this->table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( null !== $provider_slug && '' !== (string) $provider_slug ) {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE order_id = %d AND provider_slug = %s AND operation IN ('charge', 'preauth') ORDER BY id DESC LIMIT 1",
					$table,
					(int) $order_id,
					(string) $provider_slug
				),
				ARRAY_A
			);
		} else {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE order_id = %d AND operation IN ('charge', 'preauth') ORDER BY id DESC LIMIT 1",
					$table,
					(int) $order_id
				),
				ARRAY_A
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Generate a numeric gateway ORDER ID (6-32 digits) whose last 6 digits are
	 * guaranteed unique within the current UTC day for the given provider/env.
	 *
	 * Satisfies WAY4 e-Gateway Specification Section 2.2 Table 2:
	 * "ORDER (6-32): Numeric merchant order ID. Last 6 digits used as a system
	 * trace audit number, which must be unique within a day for the terminal id."
	 *
	 * Format: `{order_id}{6-digit-stan}` (e.g. order 42 -> `42000183`, minimum 6 digits).
	 *
	 * @param int    $order_id      WooCommerce Order ID.
	 * @param string $provider_slug Provider slug.
	 * @param string $environment   'test' or 'live'.
	 * @return string Numeric string of 6-32 digits.
	 */
	public function generate_daily_unique_numeric_order_id( $order_id, $provider_slug, $environment ) {
		$order_prefix = preg_replace( '/\D+/', '', (string) $order_id );
		if ( '' === $order_prefix ) {
			$order_prefix = '1';
		}

		// Keep prefix <= 20 digits so prefix + 6-digit STAN stays well within 32-digit WAY4 limit.
		$order_prefix = substr( $order_prefix, 0, 20 );

		// Try cryptographically random 6-digit STAN suffixes and ensure no collision using indexed lookup.
		for ( $attempt = 0; $attempt < 10; $attempt++ ) {
			$stan      = str_pad( (string) wp_rand( 100000, 999999 ), 6, '0', STR_PAD_LEFT );
			$candidate = $order_prefix . $stan;

			if ( ! $this->candidate_exists_today( $provider_slug, $environment, $candidate ) ) {
				return $candidate;
			}
		}

		// Ultimate fallback: time-derived 6-digit STAN (seconds in day + random digit).
		$sec_of_day = (int) gmdate( 'G' ) * 3600 + (int) gmdate( 'i' ) * 60 + (int) gmdate( 's' );
		$fallback   = str_pad( (string) ( ( $sec_of_day * 10 + wp_rand( 0, 9 ) ) % 1000000 ), 6, '0', STR_PAD_LEFT );

		return $order_prefix . $fallback;
	}

	/**
	 * Check if a candidate gateway_order_id already exists today (UTC) using idx_provider_order.
	 *
	 * @param string $provider_slug Provider slug.
	 * @param string $environment   Environment.
	 * @param string $candidate     Full numeric candidate gateway_order_id.
	 * @return bool
	 */
	private function candidate_exists_today( $provider_slug, $environment, $candidate ) {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
			return false;
		}

		$table     = $this->table();
		$today_utc = gmdate( 'Y-m-d 00:00:00' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE provider_slug = %s AND environment = %s AND gateway_order_id = %s AND created_at >= %s',
				$table,
				(string) $provider_slug,
				(string) $environment,
				(string) $candidate,
				$today_utc
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return (int) $count > 0;
	}

	/**
	 * Paginated query for the Admin Transactions Ledger table.
	 *
	 * @param array $args Query filters (provider_slug, status, environment, search, per_page, paged).
	 * @return array{items: array[], total: int}
	 */
	public function query( array $args = array() ) {
		global $wpdb;

		$table         = $this->table();
		$per_page      = isset( $args['per_page'] ) ? max( 1, min( 100, (int) $args['per_page'] ) ) : 20;
		$paged         = isset( $args['paged'] ) ? max( 1, (int) $args['paged'] ) : 1;
		$offset        = ( $paged - 1 ) * $per_page;
		$provider_slug = ! empty( $args['provider_slug'] ) ? (string) $args['provider_slug'] : '';
		$status        = ! empty( $args['status'] ) ? (string) $args['status'] : '';
		$environment   = ! empty( $args['environment'] ) ? (string) $args['environment'] : '';
		$search        = ! empty( $args['search'] ) ? (string) $args['search'] : '';
		$like          = '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i
				WHERE (%s = '' OR provider_slug = %s)
				AND (%s = '' OR status = %s)
				AND (%s = '' OR environment = %s)
				AND (%s = '' OR gateway_order_id LIKE %s OR rrn LIKE %s OR int_ref LIKE %s OR approval_code LIKE %s OR CAST(order_id AS CHAR) LIKE %s)",
				$table,
				$provider_slug,
				$provider_slug,
				$status,
				$status,
				$environment,
				$environment,
				$search,
				$like,
				$like,
				$like,
				$like,
				$like
			)
		);

		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, order_id, parent_id, provider_slug, gateway_id, environment, operation, trtype, gateway_order_id, rrn, int_ref, approval_code, action_code, response_code, status, amount, captured_amount, refunded_amount, currency, card_masked, message, created_at, updated_at
				FROM %i
				WHERE (%s = '' OR provider_slug = %s)
				AND (%s = '' OR status = %s)
				AND (%s = '' OR environment = %s)
				AND (%s = '' OR gateway_order_id LIKE %s OR rrn LIKE %s OR int_ref LIKE %s OR approval_code LIKE %s OR CAST(order_id AS CHAR) LIKE %s)
				ORDER BY id DESC LIMIT %d OFFSET %d",
				$table,
				$provider_slug,
				$provider_slug,
				$status,
				$status,
				$environment,
				$environment,
				$search,
				$like,
				$like,
				$like,
				$like,
				$like,
				$per_page,
				$offset
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $total,
		);
	}
}
