<?php
/**
 * Uninstall handler for Oonak Armenian Payments.
 *
 * By default preserves transaction ledger & settings to prevent accidental data loss.
 * Full cleanup only runs when the admin explicitly enabled "Delete all data on uninstall"
 * in WooCommerce -> Oonak Payments -> Settings.
 *
 * @package OonakArmenianPayments
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$oonak_ap_settings = get_option( 'oonak_ap_settings', array() );

if ( ! is_array( $oonak_ap_settings ) || empty( $oonak_ap_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

delete_option( 'oonak_ap_settings' );
delete_option( 'oonak_ap_db_version' );
delete_option( 'oonak_ap_return_secret' );

// Remove settings options strictly for Oonak Armenian Payments gateways.
$oonak_ap_gateway_options = array(
	'woocommerce_oonak_acba_way4_settings',
	'woocommerce_oonak_ameria_vpos_settings',
	'woocommerce_oonak_ineco_settings',
	'woocommerce_oonak_araratbank_settings',
	'woocommerce_oonak_conversebank_settings',
	'woocommerce_oonak_armeconombank_settings',
	'woocommerce_oonak_idram_settings',
	'woocommerce_oonak_telcell_settings',
	'woocommerce_oonak_fastshift_settings',
);

foreach ( $oonak_ap_gateway_options as $oonak_ap_option_name ) {
	delete_option( $oonak_ap_option_name );
}

// Drop custom transaction ledger table.
$oonak_ap_table_name = $wpdb->prefix . 'oonak_ap_transactions';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $oonak_ap_table_name ) );
