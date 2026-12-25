<?php
/**
 * Main Oonak Armenian Payments plugin container and WordPress/WooCommerce lifecycle bootstrap.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments;

use OonakArmenianPayments\Admin\Admin_Menu;
use OonakArmenianPayments\Admin\Ajax_Handler;
use OonakArmenianPayments\Admin\Order_Columns;
use OonakArmenianPayments\Admin\Order_Metabox;
use OonakArmenianPayments\Registry\Provider_Registry;
use OonakArmenianPayments\WooCommerce\Abstract_Gateway;
use OonakArmenianPayments\WooCommerce\Blocks_Support;
use OonakArmenianPayments\WooCommerce\Hdm_Tax_Bridge;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Plugin {

	private static $instance = null;
	private $initialized     = false;
	private $settings;
	private $logger;
	private $registry;
	private $repository;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->settings   = new Settings();
		$this->logger     = new Logger( $this->settings );
		$this->repository = new Transaction_Repository();
		$this->registry   = new Provider_Registry( $this->settings, $this->logger );
	}

	public static function reset_for_tests() {
		self::$instance = null;
	}

	public function settings() {
		return $this->settings; }
	public function logger() {
		return $this->logger; }
	public function registry() {
		return $this->registry; }
	public function repository() {
		return $this->repository; }

	public function init() {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'render_woocommerce_missing_notice' ) );
			return;
		}

		if ( is_admin() ) {
			Installer::maybe_upgrade();
		}
		add_action( 'init', array( $this->registry, 'register_defaults' ), 5 );
		add_filter( 'woocommerce_payment_gateways', array( $this, 'register_wc_gateways' ) );
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->register_blocks_support();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( $this, 'register_blocks_support' ) ); }

		$hdm_bridge = new Hdm_Tax_Bridge( $this->registry, $this->settings );
		$hdm_bridge->register();

		add_action( 'woocommerce_order_status_processing', array( $this, 'maybe_auto_capture_on_status' ), 20, 2 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'maybe_auto_capture_on_status' ), 20, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );

		if ( is_admin() ) {
			add_filter( 'plugin_action_links_' . OONAK_AP_BASENAME, array( $this, 'add_plugin_action_links' ) );
			( new Admin_Menu( $this->registry, $this->settings, $this->repository ) )->register();
			( new Order_Metabox( $this->registry, $this->repository ) )->register();
			( new Order_Columns( $this->registry ) )->register();
			( new Ajax_Handler( $this->registry, $this->settings, $this->logger ) )->register();
		}
	}

	public function register_wc_gateways( $gateways ) {
		if ( ! is_array( $gateways ) ) {
			$gateways = array(); }
		foreach ( $this->registry->get_gateway_classes() as $gateway_class ) {
			$gateways[] = $gateway_class;
		}
		return $gateways;
	}

	public function register_blocks_support() {
		if ( ! class_exists( '\\Automattic\\WooCommerce\\Blocks\\Payments\\Integrations\\AbstractPaymentMethodType' ) ) {
			return;
		}
		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			function ( $payment_method_registry ) {
				$this->registry->register_defaults();
				foreach ( $this->registry->all() as $provider ) {
					$payment_method_registry->register( new Blocks_Support( $provider ) );
				}
			}
		);
	}

	public function enqueue_frontend_assets() {
		if ( ! function_exists( 'is_checkout' ) || ( ! is_checkout() && ! is_wc_endpoint_url( 'order-pay' ) ) ) {
			return;
		}
		wp_enqueue_style( 'oonak-ap-frontend', OONAK_AP_URL . 'assets/css/frontend.css', array(), OONAK_AP_VERSION );
		wp_enqueue_script( 'oonak-ap-checkout-3ds', OONAK_AP_URL . 'assets/js/checkout-3ds.js', array(), OONAK_AP_VERSION, true );
		wp_register_script( 'oonak-ap-redirect-form', OONAK_AP_URL . 'assets/js/redirect-form.js', array(), OONAK_AP_VERSION, true );
	}

	public function maybe_auto_capture_on_status( $order_id, $order = null ) {
		if ( ! $order instanceof \WC_Order ) {
			$order = wc_get_order( $order_id ); }
		if ( ! $order || 'authorized' !== $order->get_meta( '_oonak_ap_payment_state', true ) ) {
			return; }
		$gateway_id = (string) $order->get_payment_method();
		if ( ! $this->registry->get_by_gateway_id( $gateway_id ) ) {
			return; }
		$gateway = $this->get_wc_gateway_instance( $gateway_id );
		if ( ! $gateway instanceof Abstract_Gateway ) {
			return; }
		$auto_status = (string) $gateway->get_option( 'auto_capture_status', 'none' );
		if ( in_array( $auto_status, array( '', 'none', 'manual' ), true ) || $order->get_status() !== $auto_status ) {
			return; }
		$this->logger->info(
			'Triggering automatic pre-auth capture on status change.',
			array(
				'order_id'   => $order->get_id(),
				'gateway_id' => $gateway_id,
				'status'     => $order->get_status(),
			)
		);
		$gateway->capture_order_payment( $order->get_id() );
	}

	public function get_wc_gateway_instance( $gateway_id ) {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return null; }
		$gateways = WC()->payment_gateways()->payment_gateways();
		return ( isset( $gateways[ $gateway_id ] ) && $gateways[ $gateway_id ] instanceof Abstract_Gateway ) ? $gateways[ $gateway_id ] : null;
	}

	public function add_plugin_action_links( $links ) {
		$custom = array(
			'<a href="' . esc_url( admin_url( 'admin.php?page=oonak-armenian-payments' ) ) . '">' . esc_html__( 'Gateways', 'oonak-armenian-payments' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=oonak-armenian-payments&tab=diagnostics' ) ) . '">' . esc_html__( 'Diagnostics', 'oonak-armenian-payments' ) . '</a>',
		);
		return array_merge( $custom, $links );
	}

	public function render_woocommerce_missing_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return; }
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Oonak Armenian Payments requires WooCommerce 7.0 or newer to be installed and active.', 'oonak-armenian-payments' ) . '</p></div>';
	}
}
