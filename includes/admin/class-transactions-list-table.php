<?php
/**
 * WordPress List Table for the unified Oonak Armenian Payments transaction ledger.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Admin;

use OonakArmenianPayments\Currency;
use OonakArmenianPayments\Registry\Provider_Registry;
use OonakArmenianPayments\Transaction_Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Transactions_List_Table extends \WP_List_Table {

	private $registry;
	private $repository;

	public function __construct( Provider_Registry $registry, Transaction_Repository $repository ) {
		$this->registry   = $registry;
		$this->repository = $repository;
		parent::__construct(
			array(
				'singular' => 'oonak_ap_transaction',
				'plural'   => 'oonak_ap_transactions',
				'ajax'     => false,
			)
		);
	}

	public function get_columns() {
		return array(
			'id'               => __( 'ID', 'oonak-armenian-payments' ),
			'order_id'         => __( 'WC Order', 'oonak-armenian-payments' ),
			'provider_slug'    => __( 'Provider', 'oonak-armenian-payments' ),
			'operation'        => __( 'Operation', 'oonak-armenian-payments' ),
			'amount'           => __( 'Amount', 'oonak-armenian-payments' ),
			'status'           => __( 'Status', 'oonak-armenian-payments' ),
			'gateway_order_id' => __( 'Gateway Order / Refs', 'oonak-armenian-payments' ),
			'response'         => __( 'Bank Response', 'oonak-armenian-payments' ),
			'created_at'       => __( 'Date (UTC)', 'oonak-armenian-payments' ),
		);
	}

	public function prepare_items() {
		$per_page = 20;
		$paged    = $this->get_pagenum();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only WP_List_Table filters on manage_woocommerce screen.
		$result = $this->repository->query(
			array(
				'provider_slug' => isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : '',
				'status'        => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
				'environment'   => isset( $_GET['env'] ) ? sanitize_key( wp_unslash( $_GET['env'] ) ) : '',
				'search'        => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
				'per_page'      => $per_page,
				'paged'         => $paged,
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$this->items           = $result['items'];
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'id' );
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $result['total'] / $per_page ),
			)
		);
	}

	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return; }
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only WP_List_Table filter UI state.
		$current_provider = isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : '';
		$current_status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$current_env      = isset( $_GET['env'] ) ? sanitize_key( wp_unslash( $_GET['env'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		echo '<div class="alignleft actions"><select name="provider"><option value="">' . esc_html__( 'All Providers', 'oonak-armenian-payments' ) . '</option>';
		foreach ( $this->registry->all() as $slug => $provider ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $slug ), selected( $current_provider, $slug, false ), esc_html( $provider->get_descriptor()->name ) ); }
		echo '</select>';
		$statuses = array(
			'pending'            => __( 'Pending', 'oonak-armenian-payments' ),
			'authorized'         => __( 'Authorized (Hold)', 'oonak-armenian-payments' ),
			'completed'          => __( 'Completed', 'oonak-armenian-payments' ),
			'failed'             => __( 'Failed', 'oonak-armenian-payments' ),
			'mismatch'           => __( 'Amount / Currency Mismatch', 'oonak-armenian-payments' ),
			'cancelled'          => __( 'Cancelled', 'oonak-armenian-payments' ),
			'refunded'           => __( 'Refunded', 'oonak-armenian-payments' ),
			'partially_refunded' => __( 'Partially Refunded', 'oonak-armenian-payments' ),
		);
		echo '<select name="status"><option value="">' . esc_html__( 'All Statuses', 'oonak-armenian-payments' ) . '</option>';
		foreach ( $statuses as $key => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $key ), selected( $current_status, $key, false ), esc_html( $label ) ); }
		echo '</select><select name="env"><option value="">' . esc_html__( 'All Environments', 'oonak-armenian-payments' ) . '</option><option value="live"' . selected( $current_env, 'live', false ) . '>' . esc_html__( 'Live', 'oonak-armenian-payments' ) . '</option><option value="test"' . selected( $current_env, 'test', false ) . '>' . esc_html__( 'Test / Sandbox', 'oonak-armenian-payments' ) . '</option></select>';
		submit_button( __( 'Filter', 'oonak-armenian-payments' ), '', 'filter_action', false );
		echo '</div>';
	}

	public function no_items() {
		esc_html_e( 'No Oonak Armenian Payments transactions recorded yet.', 'oonak-armenian-payments' ); }

	public function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'id':
				return '#' . absint( $item['id'] );
			case 'order_id':
				$order_id = absint( $item['order_id'] );
				if ( $order_id <= 0 ) {
					return '&mdash;'; }
				$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
				return ( $order && method_exists( $order, 'get_edit_order_url' ) ) ? '<a href="' . esc_url( $order->get_edit_order_url() ) . '"><strong>#' . esc_html( (string) $order_id ) . '</strong></a>' : '#' . esc_html( (string) $order_id );
			case 'provider_slug':
				$slug     = (string) $item['provider_slug'];
				$provider = $this->registry->get( $slug );
				$name     = $provider ? $provider->get_descriptor()->name : $slug;
				$env      = 'live' === $item['environment'] ? 'live' : 'test';
				return '<strong>' . esc_html( $name ) . '</strong> <span class="oonak-ap-pill oonak-ap-pill--' . esc_attr( $env ) . '">' . esc_html( strtoupper( $env ) ) . '</span>';
			case 'operation':
				return '<code>' . esc_html( (string) $item['operation'] ) . '</code>' . ( '' !== (string) $item['trtype'] ? '<br><small>TRTYPE ' . esc_html( (string) $item['trtype'] ) . '</small>' : '' );
			case 'amount':
				return '<strong>' . esc_html( Currency::format_decimal( (float) $item['amount'], 2 ) . ' ' . (string) $item['currency'] ) . '</strong>' . ( (float) $item['refunded_amount'] > 0 ? '<br><small>' . esc_html__( 'Refunded:', 'oonak-armenian-payments' ) . ' ' . esc_html( Currency::format_decimal( (float) $item['refunded_amount'], 2 ) ) . '</small>' : '' );
			case 'status':
				$status = sanitize_key( (string) $item['status'] );
				return '<span class="oonak-ap-pill oonak-ap-pill--status-' . esc_attr( $status ) . '">' . esc_html( ucwords( str_replace( '_', ' ', $status ) ) ) . '</span>';
			case 'gateway_order_id':
				$lines = array();
				if ( ! empty( $item['gateway_order_id'] ) ) {
					$lines[] = '<strong>ORDER:</strong> <code>' . esc_html( (string) $item['gateway_order_id'] ) . '</code>'; }
				if ( ! empty( $item['rrn'] ) ) {
					$lines[] = '<strong>RRN:</strong> <code>' . esc_html( (string) $item['rrn'] ) . '</code>'; }
				if ( ! empty( $item['int_ref'] ) ) {
					$lines[] = '<strong>INT_REF:</strong> <code>' . esc_html( (string) $item['int_ref'] ) . '</code>'; }
				if ( ! empty( $item['approval_code'] ) ) {
					$lines[] = '<strong>AUTH:</strong> <code>' . esc_html( (string) $item['approval_code'] ) . '</code>'; }
				return ! empty( $lines ) ? implode( '<br>', $lines ) : '&mdash;';
			case 'response':
				$parts = array();
				if ( null !== $item['action_code'] && '' !== $item['action_code'] ) {
					$parts[] = 'ACTION=' . esc_html( (string) $item['action_code'] ); }
				if ( null !== $item['response_code'] && '' !== $item['response_code'] ) {
					$parts[] = 'RC=' . esc_html( (string) $item['response_code'] ); }
				$header = ! empty( $parts ) ? '<code>' . implode( ' / ', $parts ) . '</code><br>' : '';
				$msg    = ! empty( $item['message'] ) ? '<small>' . esc_html( (string) $item['message'] ) . '</small>' : '';
				return ( '' !== $header || '' !== $msg ) ? $header . $msg : '&mdash;';
			case 'created_at':
				return esc_html( (string) $item['created_at'] );
			default:
				return '';
		}
	}
}
