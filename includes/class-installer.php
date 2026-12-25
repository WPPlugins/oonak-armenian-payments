<?php
/**
 * Plugin activation, database schema, and deactivation lifecycle handler.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages the custom payment transaction ledger table and default options.
 */
class Installer {

	/**
	 * Run on plugin activation.
	 *
	 * @return void
	 */
	public static function activate() {
		self::create_tables();
		self::maybe_set_defaults();
		update_option( 'oonak_ap_db_version', OONAK_AP_DB_VERSION, false );
	}

	/**
	 * Run on plugin deactivation.
	 *
	 * Never deletes transactions or settings.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Reserved for future scheduled sync hooks.
	}

	/**
	 * Upgrade database tables when the plugin version increments.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$installed = get_option( 'oonak_ap_db_version', '' );

		if ( OONAK_AP_DB_VERSION !== $installed ) {
			self::create_tables();
			update_option( 'oonak_ap_db_version', OONAK_AP_DB_VERSION, false );
		}
	}

	/**
	 * Create or migrate the unified transaction ledger table.
	 *
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;

		$table_name      = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			provider_slug varchar(48) NOT NULL DEFAULT '',
			gateway_id varchar(64) NOT NULL DEFAULT '',
			environment varchar(16) NOT NULL DEFAULT 'test',
			operation varchar(24) NOT NULL DEFAULT 'charge',
			trtype varchar(16) NOT NULL DEFAULT '',
			gateway_order_id varchar(64) NOT NULL DEFAULT '',
			rrn varchar(64) DEFAULT NULL,
			int_ref varchar(128) DEFAULT NULL,
			approval_code varchar(32) DEFAULT NULL,
			action_code varchar(16) DEFAULT NULL,
			response_code varchar(32) DEFAULT NULL,
			status varchar(24) NOT NULL DEFAULT 'pending',
			amount decimal(14,2) NOT NULL DEFAULT 0.00,
			captured_amount decimal(14,2) NOT NULL DEFAULT 0.00,
			refunded_amount decimal(14,2) NOT NULL DEFAULT 0.00,
			currency varchar(10) NOT NULL DEFAULT 'AMD',
			card_masked varchar(32) DEFAULT NULL,
			message text DEFAULT NULL,
			request_payload longtext DEFAULT NULL,
			response_payload longtext DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY idx_order_id (order_id),
			KEY idx_parent_id (parent_id),
			KEY idx_provider_order (provider_slug, environment, gateway_order_id),
			KEY idx_rrn (rrn),
			KEY idx_status (status),
			KEY idx_created_at (created_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Full prefixed table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . 'oonak_ap_transactions';
	}

	/**
	 * Seed default global settings if not present yet.
	 *
	 * @return void
	 */
	private static function maybe_set_defaults() {
		$existing = get_option( Settings::OPTION_NAME, null );

		if ( null === $existing ) {
			add_option( Settings::OPTION_NAME, Settings::defaults(), '', false );
		}
	}
}
