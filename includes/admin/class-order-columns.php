<?php
/**
 * HPOS & Legacy compatible WooCommerce Orders list column for Oonak Armenian Payments.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Admin;

use OonakArmenianPayments\Registry\Provider_Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Order_Columns {

	const COLUMN_KEY = 'oonak_ap_payment';

	private $registry;

	public function __construct( Provider_Registry $registry ) {
		$this->registry = $registry;
	}

	public function register() {
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_column' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_legacy_column' ), 20, 2 );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_column' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render_hpos_column' ), 20, 2 );
	}

	public function add_column( $columns ) {
		$new_columns = array();
		$inserted    = false;

		foreach ( $columns as $key => $label ) {
			$new_columns[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$new_columns[ self::COLUMN_KEY ] = __( 'Oonak Payment', 'oonak-armenian-payments' );
				$inserted                        = true;
			}
		}

		if ( ! $inserted ) {
			$new_columns[ self::COLUMN_KEY ] = __( 'Oonak Payment', 'oonak-armenian-payments' );
		}

		return $new_columns;
	}

	public function render_legacy_column( $column, $post_id ) {
		if ( self::COLUMN_KEY !== $column ) {
			return;
		}
		$order = wc_get_order( $post_id );
		if ( $order ) {
			$this->render_cell( $order );
		}
	}

	public function render_hpos_column( $column, $order ) {
		if ( self::COLUMN_KEY !== $column || ! $order instanceof \WC_Order ) {
			return;
		}
		$this->render_cell( $order );
	}

	private function render_cell( \WC_Order $order ) {
		$gateway_id = (string) $order->get_payment_method();
		$provider   = $this->registry->get_by_gateway_id( $gateway_id );

		if ( ! $provider ) {
			echo '&mdash;';
			return;
		}

		$descriptor = $provider->get_descriptor();
		$state      = (string) $order->get_meta( '_oonak_ap_payment_state', true );
		$env        = (string) $order->get_meta( '_oonak_ap_environment', true );
		$rrn        = (string) $order->get_meta( '_oonak_ap_rrn', true );

		echo '<div class="oonak-ap-order-col">';
		echo '<strong>' . esc_html( $descriptor->name ) . '</strong>';
		if ( 'test' === $env ) {
			echo ' <span class="oonak-ap-pill oonak-ap-pill--test">TEST</span>';
		}
		if ( '' !== $state ) {
			echo '<br><span class="oonak-ap-pill oonak-ap-pill--status-' . esc_attr( sanitize_key( $state ) ) . '">' . esc_html( ucwords( str_replace( '_', ' ', $state ) ) ) . '</span>';
		}
		if ( '' !== $rrn ) {
			echo '<br><small>RRN: <code>' . esc_html( $rrn ) . '</code></small>';
		}
		echo '</div>';
	}
}
