<?php
/**
 * Nonce- and capability-protected AJAX endpoints for Oonak Armenian Payments admin actions.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Admin;

use OonakArmenianPayments\Data\Transaction_Result;
use OonakArmenianPayments\Logger;
use OonakArmenianPayments\Registry\Provider_Registry;
use OonakArmenianPayments\Settings;
use OonakArmenianPayments\WooCommerce\Abstract_Gateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ajax_Handler {

	const NONCE_ACTION = 'oonak_ap_admin_action';

	private $registry;
	private $settings;
	private $logger;

	public function __construct( Provider_Registry $registry, Settings $settings, Logger $logger ) {
		$this->registry = $registry;
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	public function register() {
		add_action( 'wp_ajax_oonak_ap_capture_order', array( $this, 'handle_capture_order' ) );
		add_action( 'wp_ajax_oonak_ap_check_outbound_ip', array( $this, 'handle_check_outbound_ip' ) );
		add_action( 'wp_ajax_oonak_ap_check_status', array( $this, 'handle_check_status' ) );
	}

	public function handle_capture_order() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions to capture payments.', 'oonak-armenian-payments' ) ), 403 );
		}

		$order_id   = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$raw_amount = isset( $_POST['amount'] ) ? sanitize_text_field( wp_unslash( $_POST['amount'] ) ) : '';
		$amount     = '' !== trim( $raw_amount ) ? (float) $raw_amount : null;

		if ( $order_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid order ID.', 'oonak-armenian-payments' ) ), 400 );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => __( 'Order not found.', 'oonak-armenian-payments' ) ), 404 );
		}

		$gateway_id = (string) $order->get_payment_method();
		$gateway    = \oonak_ap()->get_wc_gateway_instance( $gateway_id );

		if ( ! $gateway instanceof Abstract_Gateway ) {
			wp_send_json_error( array( 'message' => __( 'Payment gateway is not an active Oonak Armenian Payments gateway.', 'oonak-armenian-payments' ) ), 400 );
		}

		$result = $gateway->capture_order_payment( $order_id, $amount );

		if ( $result->verified && Transaction_Result::STATUS_COMPLETED === $result->status ) {
			wp_send_json_success(
				array(
					'message' => '' !== $result->message ? $result->message : __( 'Pre-authorization captured successfully.', 'oonak-armenian-payments' ),
					'rrn'     => $result->rrn,
					'int_ref' => $result->int_ref,
				)
			);
		}

		wp_send_json_error(
			array(
				'message' => '' !== $result->message ? $result->message : __( 'Capture failed.', 'oonak-armenian-payments' ),
				'code'    => $result->response_code,
			),
			400
		);
	}

	public function handle_check_status() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions to check payment status.', 'oonak-armenian-payments' ) ), 403 );
		}

		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		if ( $order_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid order ID.', 'oonak-armenian-payments' ) ), 400 );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => __( 'Order not found.', 'oonak-armenian-payments' ) ), 404 );
		}

		$gateway = \oonak_ap()->get_wc_gateway_instance( (string) $order->get_payment_method() );
		if ( ! $gateway instanceof Abstract_Gateway ) {
			wp_send_json_error( array( 'message' => __( 'Payment gateway is not an active Oonak Armenian Payments gateway.', 'oonak-armenian-payments' ) ), 400 );
		}

		$result = $gateway->check_order_payment_status( $order_id );
		if ( $result->verified ) {
			wp_send_json_success(
				array(
					'status'  => $result->status,
					/* translators: %s: payment status slug. */
					'message' => '' !== $result->message ? $result->message : sprintf( __( 'Status: %s', 'oonak-armenian-payments' ), $result->status ),
				)
			);
		}

		wp_send_json_error( array( 'message' => '' !== $result->message ? $result->message : __( 'Status check failed.', 'oonak-armenian-payments' ) ), 400 );
	}

	public function handle_check_outbound_ip() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'oonak-armenian-payments' ) ), 403 );
		}

		$endpoints = array(
			'https://icanhazip.com',
			'https://checkip.amazonaws.com',
		);

		$detected_ip = '';
		$source      = '';

		foreach ( $endpoints as $url ) {
			$get_args = array(
				'timeout'     => 8,
				'redirection' => 0,
				'sslverify'   => true,
				'headers'     => array( 'Accept' => 'application/json, text/plain' ),
			);
			$response = function_exists( 'wp_safe_remote_get' )
				? wp_safe_remote_get( $url, $get_args )
				: wp_remote_get( $url, $get_args );
			if ( is_wp_error( $response ) ) {
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = trim( (string) wp_remote_retrieve_body( $response ) );
			if ( $code < 200 || $code >= 300 || '' === $body ) {
				continue;
			}
			if ( 0 === strpos( $body, '{' ) ) {
				$decoded = json_decode( $body, true );
				if ( is_array( $decoded ) && ! empty( $decoded['ip'] ) ) {
					$body = trim( (string) $decoded['ip'] );
				}
			}
			if ( filter_var( $body, FILTER_VALIDATE_IP ) ) {
				$detected_ip = $body;
				$source      = wp_parse_url( $url, PHP_URL_HOST );
				break;
			}
		}

		if ( '' === $detected_ip ) {
			$this->logger->warning( 'Outbound IP check failed across all endpoints.' );
			wp_send_json_error( array( 'message' => __( 'Could not determine outbound IP automatically. Please check with your hosting provider or run "curl -4 https://icanhazip.com" on your server.', 'oonak-armenian-payments' ) ), 502 );
		}

		wp_send_json_success(
			array(
				'ip'     => $detected_ip,
				'source' => (string) $source,
				'utc'    => gmdate( 'Y-m-d H:i:s \U\T\C' ),
			)
		);
	}
}
