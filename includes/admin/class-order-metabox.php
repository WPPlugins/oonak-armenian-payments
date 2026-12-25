<?php
/**
 * HPOS & Legacy compatible WooCommerce Order Metabox for Oonak Armenian Payments.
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

class Order_Metabox {

	private $registry;
	private $repository;
	private $tx_cache = array();

	public function __construct( Provider_Registry $registry, Transaction_Repository $repository ) {
		$this->registry   = $registry;
		$this->repository = $repository;
	}

	private function get_order_transactions( $order_id ) {
		$order_id = (int) $order_id;
		if ( ! isset( $this->tx_cache[ $order_id ] ) ) {
			$this->tx_cache[ $order_id ] = $this->repository->find_by_order_id( $order_id );
		}
		return $this->tx_cache[ $order_id ];
	}

	public function register() {
		add_action( 'add_meta_boxes', array( $this, 'add_metabox' ), 20, 2 );
	}

	public function add_metabox( $screen_id, $post_or_order ) {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		if ( ! in_array( $screen_id, array_unique( array_filter( $screens ) ), true ) ) {
			return;
		}
		$order = ( $post_or_order instanceof \WC_Order ) ? $post_or_order : ( isset( $post_or_order->ID ) ? wc_get_order( $post_or_order->ID ) : null );
		if ( ! $order ) {
			return;
		}
		if ( ! $this->registry->get_by_gateway_id( (string) $order->get_payment_method() ) && empty( $this->get_order_transactions( $order->get_id() ) ) ) {
			return;
		}
		add_meta_box( 'oonak-ap-order-metabox', __( 'Oonak Armenian Payments', 'oonak-armenian-payments' ), array( $this, 'render_metabox' ), $screen_id, 'side', 'high' );
	}

	public function render_metabox( $post_or_order ) {
		$order = ( $post_or_order instanceof \WC_Order ) ? $post_or_order : ( isset( $post_or_order->ID ) ? wc_get_order( $post_or_order->ID ) : null );
		if ( ! $order ) {
			return;
		}
		$provider     = $this->registry->get_by_gateway_id( (string) $order->get_payment_method() );
		$descriptor   = $provider ? $provider->get_descriptor() : null;
		$state        = (string) $order->get_meta( '_oonak_ap_payment_state', true );
		$env          = (string) $order->get_meta( '_oonak_ap_environment', true );
		$gw_order_id  = (string) $order->get_meta( '_oonak_ap_gateway_order_id', true );
		$rrn          = (string) $order->get_meta( '_oonak_ap_rrn', true );
		$int_ref      = (string) $order->get_meta( '_oonak_ap_int_ref', true );
		$approval     = (string) $order->get_meta( '_oonak_ap_approval_code', true );
		$card_masked  = (string) $order->get_meta( '_oonak_ap_card_masked', true );
		$transactions = $this->get_order_transactions( $order->get_id() );
		$latest_tx    = ! empty( $transactions ) ? $transactions[0] : null;
		if ( '' === $state && $latest_tx ) {
			$state = (string) $latest_tx['status']; }
		if ( '' === $env && $latest_tx ) {
			$env = (string) $latest_tx['environment']; }

		echo '<div class="oonak-ap-metabox">';
		if ( $descriptor ) {
			echo '<div class="oonak-ap-metabox__brand">';
			if ( '' !== $descriptor->get_logo_url() ) {
				echo '<img src="' . esc_url( $descriptor->get_logo_url() ) . '" alt="' . esc_attr( $descriptor->name ) . '" />'; }
			echo '<strong>' . esc_html( $descriptor->name ) . '</strong>';
			if ( '' !== $env ) {
				echo ' <span class="oonak-ap-pill oonak-ap-pill--' . esc_attr( 'live' === $env ? 'live' : 'test' ) . '">' . esc_html( strtoupper( $env ) ) . '</span>'; }
			echo '</div>';
		}
		echo '<dl class="oonak-ap-metabox__list">';
		if ( '' !== $state ) {
			echo '<dt>' . esc_html__( 'State', 'oonak-armenian-payments' ) . '</dt><dd><span class="oonak-ap-pill oonak-ap-pill--status-' . esc_attr( sanitize_key( $state ) ) . '">' . esc_html( ucwords( str_replace( '_', ' ', $state ) ) ) . '</span></dd>'; }
		if ( '' !== $gw_order_id ) {
			echo '<dt>' . esc_html__( 'Gateway ORDER', 'oonak-armenian-payments' ) . '</dt><dd><code>' . esc_html( $gw_order_id ) . '</code></dd>'; }
		if ( '' !== $rrn ) {
			echo '<dt>' . esc_html__( 'RRN', 'oonak-armenian-payments' ) . '</dt><dd><code>' . esc_html( $rrn ) . '</code></dd>'; }
		if ( '' !== $int_ref ) {
			echo '<dt>' . esc_html__( 'INT_REF', 'oonak-armenian-payments' ) . '</dt><dd><code>' . esc_html( $int_ref ) . '</code></dd>'; }
		if ( '' !== $approval ) {
			echo '<dt>' . esc_html__( 'Approval Code', 'oonak-armenian-payments' ) . '</dt><dd><code>' . esc_html( $approval ) . '</code></dd>'; }
		if ( '' !== $card_masked ) {
			echo '<dt>' . esc_html__( 'Card', 'oonak-armenian-payments' ) . '</dt><dd><code>' . esc_html( $card_masked ) . '</code></dd>'; }
		if ( $latest_tx && ( ! empty( $latest_tx['action_code'] ) || ! empty( $latest_tx['response_code'] ) ) ) {
			echo '<dt>' . esc_html__( 'Bank Code', 'oonak-armenian-payments' ) . '</dt><dd><code>ACTION=' . esc_html( (string) $latest_tx['action_code'] ) . ' / RC=' . esc_html( (string) $latest_tx['response_code'] ) . '</code></dd>'; }
		echo '</dl>';
		if ( 'authorized' === $state && $descriptor && $descriptor->supports( 'pre_auth' ) && current_user_can( 'manage_woocommerce' ) ) {
			echo '<div class="oonak-ap-metabox__capture"><p class="description">' . esc_html__( 'Funds are currently held (Pre-Authorization). Capture to settle funds to your merchant account.', 'oonak-armenian-payments' ) . '</p><button type="button" class="button button-primary oonak-ap-capture-btn" data-order-id="' . esc_attr( (string) $order->get_id() ) . '">' . esc_html__( 'Capture Pre-Authorization', 'oonak-armenian-payments' ) . '</button><div class="oonak-ap-capture-status" aria-live="polite"></div></div>';
		}
		if ( $descriptor && $descriptor->supports( 'status_check' ) && current_user_can( 'manage_woocommerce' ) && in_array( $state, array( 'pending', 'authorized', '' ), true ) ) {
			echo '<div class="oonak-ap-metabox__capture"><button type="button" class="button oonak-ap-status-btn" data-order-id="' . esc_attr( (string) $order->get_id() ) . '">' . esc_html__( 'Check Payment Status', 'oonak-armenian-payments' ) . '</button><div class="oonak-ap-status-result" aria-live="polite"></div></div>';
		}
		if ( ! empty( $transactions ) ) {
			echo '<div class="oonak-ap-metabox__history"><strong>' . esc_html__( 'Ledger Activity', 'oonak-armenian-payments' ) . '</strong><ul>';
			foreach ( array_slice( $transactions, 0, 5 ) as $tx ) {
				echo '<li><code>' . esc_html( strtoupper( (string) $tx['operation'] ) ) . '</code> ' . esc_html( Currency::format_decimal( (float) $tx['amount'], 2 ) . ' ' . (string) $tx['currency'] ) . ' — <strong>' . esc_html( (string) $tx['status'] ) . '</strong></li>';
			}
			echo '</ul></div>';
		}
		echo '</div>';
	}
}
