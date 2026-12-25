<?php
/**
 * Admin hub under WooCommerce -> Oonak Payments (Gateways, Transactions, Settings, Diagnostics).
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Admin;

use OonakArmenianPayments\Installer;
use OonakArmenianPayments\Registry\Provider_Registry;
use OonakArmenianPayments\Settings;
use OonakArmenianPayments\Transaction_Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Menu {

	const MENU_SLUG = 'oonak-armenian-payments';

	private $registry;
	private $settings;
	private $repository;

	public function __construct( Provider_Registry $registry, Settings $settings, Transaction_Repository $repository ) {
		$this->registry   = $registry;
		$this->settings   = $settings;
		$this->repository = $repository;
	}

	public function register() {
		add_action( 'admin_menu', array( $this, 'register_submenu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_oonak_ap_save_settings', array( $this, 'handle_save_settings' ) );
	}

	public function register_submenu() {
		add_submenu_page( 'woocommerce', __( 'Oonak Armenian Payments', 'oonak-armenian-payments' ), __( 'Oonak Payments', 'oonak-armenian-payments' ), 'manage_woocommerce', self::MENU_SLUG, array( $this, 'render_page' ) );
	}

	public function enqueue_admin_assets( $hook_suffix ) {
		$screen     = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_id  = $screen ? (string) $screen->id : '';
		$is_our_tab = ( false !== strpos( (string) $hook_suffix, self::MENU_SLUG ) );
		$is_orders  = in_array( $screen_id, array( 'shop_order', 'edit-shop_order', 'woocommerce_page_wc-orders' ), true );
		$is_wc_set  = ( 'woocommerce_page_wc-settings' === $screen_id );
		if ( ! $is_our_tab && ! $is_orders && ! $is_wc_set ) {
			return; }
		wp_enqueue_style( 'oonak-ap-admin', OONAK_AP_URL . 'assets/css/admin.css', array(), OONAK_AP_VERSION );
		wp_enqueue_script( 'oonak-ap-admin', OONAK_AP_URL . 'assets/js/admin.js', array(), OONAK_AP_VERSION, true );
		wp_localize_script(
			'oonak-ap-admin',
			'oonakApAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( Ajax_Handler::NONCE_ACTION ),
				'i18n'    => array(
					'capturing'      => __( 'Capturing pre-authorization…', 'oonak-armenian-payments' ),
					'captureConfirm' => __( 'Capture this pre-authorized payment now? The held funds will be settled to your merchant account.', 'oonak-armenian-payments' ),
					'checkingStatus' => __( 'Checking payment status…', 'oonak-armenian-payments' ),
					'checkingIp'     => __( 'Checking outbound server IP…', 'oonak-armenian-payments' ),
					'copied'         => __( 'Copied!', 'oonak-armenian-payments' ),
					'copy'           => __( 'Copy', 'oonak-armenian-payments' ),
					'errorGeneric'   => __( 'Request failed. Please try again.', 'oonak-armenian-payments' ),
				),
			)
		);
	}

	public function handle_save_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage these settings.', 'oonak-armenian-payments' ), 403 ); }
		check_admin_referer( 'oonak_ap_save_settings', 'oonak_ap_settings_nonce' );
		$this->settings->save(
			array(
				'debug_logging'            => ! empty( $_POST['debug_logging'] ),
				'show_gateway_logos'       => ! empty( $_POST['show_gateway_logos'] ),
				'show_card_badges'         => ! empty( $_POST['show_card_badges'] ),
				'hdm_tax_auto_mapping'     => ! empty( $_POST['hdm_tax_auto_mapping'] ),
				'http_timeout'             => isset( $_POST['http_timeout'] ) ? absint( $_POST['http_timeout'] ) : 30,
				'delete_data_on_uninstall' => ! empty( $_POST['delete_data_on_uninstall'] ),
			)
		);
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::MENU_SLUG,
					'tab'     => 'settings',
					'updated' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'oonak-armenian-payments' ), 403 ); }
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation on manage_woocommerce screen.
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'gateways';
		$tabs       = array(
			'gateways'     => __( 'Payment Gateways', 'oonak-armenian-payments' ),
			'transactions' => __( 'Transactions', 'oonak-armenian-payments' ),
			'settings'     => __( 'Global Settings', 'oonak-armenian-payments' ),
			'diagnostics'  => __( 'Diagnostics', 'oonak-armenian-payments' ),
		);
		if ( ! isset( $tabs[ $active_tab ] ) ) {
			$active_tab = 'gateways'; }
		$catalog      = $this->registry->get_catalog();
		$total_count  = count( $catalog );
		$active_count = 0;
		foreach ( $catalog as $item_desc ) {
			$item_opts = get_option( 'woocommerce_' . $item_desc->gateway_id . '_settings', array() );
			if ( is_array( $item_opts ) && isset( $item_opts['enabled'] ) && 'yes' === $item_opts['enabled'] ) {
				++$active_count;
			}
		}

		echo '<div class="wrap oonak-ap-wrap"><div class="oonak-ap-header"><div><h1>' . esc_html__( 'Oonak Armenian Payments', 'oonak-armenian-payments' ) . ' <span class="oonak-ap-version">v' . esc_html( OONAK_AP_VERSION ) . '</span></h1><p class="description">' . esc_html__( 'Universal Armenian payment gateways suite for WooCommerce — individual branding, unified transaction ledger, HPOS & Checkout Blocks ready.', 'oonak-armenian-payments' ) . '</p></div><div class="oonak-ap-header__stats"><span class="oonak-ap-stat-pill">' . sprintf( /* translators: %d: total payment gateways count. */ esc_html__( '%d Gateways', 'oonak-armenian-payments' ), (int) $total_count ) . '</span><span class="oonak-ap-stat-pill oonak-ap-stat-pill--active">' . sprintf( /* translators: %d: active/enabled payment gateways count. */ esc_html__( '%d Enabled', 'oonak-armenian-payments' ), (int) $active_count ) . '</span></div></div><nav class="nav-tab-wrapper woo-nav-tab-wrapper">';
		foreach ( $tabs as $tab_key => $tab_label ) {
			$url   = add_query_arg(
				array(
					'page' => self::MENU_SLUG,
					'tab'  => $tab_key,
				),
				admin_url( 'admin.php' )
			);
			$class = ( $tab_key === $active_tab ) ? 'nav-tab nav-tab-active' : 'nav-tab';
			echo '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $class ) . '">' . esc_html( $tab_label ) . '</a>';
		}
		echo '</nav><div class="oonak-ap-tab-content">';
		if ( 'transactions' === $active_tab ) {
			$this->render_transactions_tab();
		} elseif ( 'settings' === $active_tab ) {
			$this->render_settings_tab();
		} elseif ( 'diagnostics' === $active_tab ) {
			$this->render_diagnostics_tab();
		} else {
			$this->render_gateways_tab(); }
		echo '</div></div>';
	}

	private function render_gateways_tab() {
		echo '<div class="oonak-ap-gateway-grid">';
		foreach ( $this->registry->get_catalog() as $descriptor ) {
			$provider      = $this->registry->get( $descriptor->slug );
			$is_ready      = ( null !== $provider && 'active' === $descriptor->status );
			$enabled       = false;
			$configured    = false;
			$environment   = 'test';
			$configure_url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . rawurlencode( $descriptor->gateway_id ) );
			if ( $is_ready ) {
				$raw_opts    = get_option( 'woocommerce_' . $descriptor->gateway_id . '_settings', array() );
				$raw_opts    = is_array( $raw_opts ) ? $raw_opts : array();
				$enabled     = ( isset( $raw_opts['enabled'] ) && 'yes' === $raw_opts['enabled'] );
				$environment = ( isset( $raw_opts['environment'] ) && 'live' === $raw_opts['environment'] ) ? 'live' : 'test';
				$resolved    = $raw_opts;
				foreach ( array_keys( $provider->get_settings_fields() ) as $field_key ) {
					$resolved[ $field_key ] = Settings::resolve_gateway_field( $descriptor->slug, $field_key, isset( $raw_opts[ $field_key ] ) ? (string) $raw_opts[ $field_key ] : '' );
				}
				$configured = $provider->is_configured( $resolved, $environment );
			}
			$card_classes = 'oonak-ap-card' . ( $is_ready ? ' oonak-ap-card--active' : ' oonak-ap-card--roadmap' );
			echo '<div class="' . esc_attr( $card_classes ) . '" style="--oonak-brand:' . esc_attr( $descriptor->brand_color ) . '"><div class="oonak-ap-card__top"><div class="oonak-ap-card__logo-wrap">';
			echo '' !== $descriptor->get_logo_url() ? '<img class="oonak-ap-card__logo" src="' . esc_url( $descriptor->get_logo_url() ) . '" alt="' . esc_attr( $descriptor->name ) . '" />' : '<span class="oonak-ap-card__logo-fallback">' . esc_html( $descriptor->name ) . '</span>';
			echo '</div><div class="oonak-ap-card__pills">';
			if ( ! $is_ready ) {
				echo '<span class="oonak-ap-pill oonak-ap-pill--roadmap">' . esc_html__( 'Coming Soon', 'oonak-armenian-payments' ) . '</span>';
			} else {
				if ( $enabled && $configured ) {
					echo '<span class="oonak-ap-pill oonak-ap-pill--enabled">' . esc_html__( 'Active', 'oonak-armenian-payments' ) . '</span>';
				} elseif ( $configured ) {
					echo '<span class="oonak-ap-pill oonak-ap-pill--configured">' . esc_html__( 'Configured (Disabled)', 'oonak-armenian-payments' ) . '</span>';
				} else {
					echo '<span class="oonak-ap-pill oonak-ap-pill--setup">' . esc_html__( 'Setup Required', 'oonak-armenian-payments' ) . '</span>';
				}
				echo '<span class="oonak-ap-pill oonak-ap-pill--' . esc_attr( $environment ) . '">' . esc_html( strtoupper( $environment ) ) . '</span>';
			}
			echo '</div></div><h2 class="oonak-ap-card__title">' . esc_html( $descriptor->name ) . '</h2><p class="oonak-ap-card__desc">' . esc_html( $descriptor->admin_description ) . '</p><div class="oonak-ap-card__meta"><div class="oonak-ap-card__currencies">';
			foreach ( $descriptor->supported_currencies as $curr_code ) {
				echo '<span class="oonak-ap-currency-chip">' . esc_html( $curr_code ) . '</span>';
			}
			echo '</div>';
			$badge_urls = $descriptor->get_badge_urls();
			if ( ! empty( $badge_urls ) ) {
				echo '<div class="oonak-ap-card__badges">';
				foreach ( $badge_urls as $badge ) {
					echo '<img src="' . esc_url( is_array( $badge ) ? (string) $badge['url'] : (string) $badge ) . '" alt="' . esc_attr( is_array( $badge ) && ! empty( $badge['name'] ) ? (string) $badge['name'] : '' ) . '" />';
				}
				echo '</div>';
			}
			echo '</div><div class="oonak-ap-card__footer">';
			if ( $is_ready ) {
				echo '<a class="button button-primary" href="' . esc_url( $configure_url ) . '">' . esc_html__( 'Configure Gateway', 'oonak-armenian-payments' ) . '</a><code class="oonak-ap-gateway-id">' . esc_html( $descriptor->gateway_id ) . '</code>';
			} else {
				echo '<span class="description">' . esc_html__( 'Modular provider slot ready — will be activated in an upcoming update.', 'oonak-armenian-payments' ) . '</span>';
			}
			echo '</div></div>';
		}
		echo '</div>';
	}

	private function render_transactions_tab() {
		$table = new Transactions_List_Table( $this->registry, $this->repository );
		$table->prepare_items();
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::MENU_SLUG ) . '" /><input type="hidden" name="tab" value="transactions" />';
		$table->search_box( __( 'Search Order, RRN, INT_REF, Auth', 'oonak-armenian-payments' ), 'oonak-ap-tx-search' );
		$table->display();
		echo '</form>';
	}

	private function render_settings_tab() {
		$opts = $this->settings->all();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice flag after nonce-verified POST save.
		if ( ! empty( $_GET['updated'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Global settings saved.', 'oonak-armenian-payments' ) . '</p></div>';
		}
		echo '<div class="oonak-ap-settings-card"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="oonak-ap-settings-form"><input type="hidden" name="action" value="oonak_ap_save_settings" />';
		wp_nonce_field( 'oonak_ap_save_settings', 'oonak_ap_settings_nonce' );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row">' . esc_html__( 'Debug Logging', 'oonak-armenian-payments' ) . '</th><td><label><input type="checkbox" name="debug_logging" value="1" ' . checked( ! empty( $opts['debug_logging'] ), true, false ) . ' /> ' . esc_html__( 'Enable verbose credential-masked logging to WooCommerce -> Status -> Logs (source: oonak-armenian-payments).', 'oonak-armenian-payments' ) . '</label></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Checkout Branding', 'oonak-armenian-payments' ) . '</th><td><p><label><input type="checkbox" name="show_gateway_logos" value="1" ' . checked( ! empty( $opts['show_gateway_logos'] ), true, false ) . ' /> ' . esc_html__( 'Show individual bank / wallet logos at WooCommerce Checkout (Classic & Blocks).', 'oonak-armenian-payments' ) . '</label></p><p><label><input type="checkbox" name="show_card_badges" value="1" ' . checked( ! empty( $opts['show_card_badges'] ), true, false ) . ' /> ' . esc_html__( 'Show payment network badges (ArCa, Visa, Mastercard) next to card gateways.', 'oonak-armenian-payments' ) . '</label></p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'HDM.TAX Fiscal Integration', 'oonak-armenian-payments' ) . '</th><td><label><input type="checkbox" name="hdm_tax_auto_mapping" value="1" ' . checked( ! empty( $opts['hdm_tax_auto_mapping'] ), true, false ) . ' /> ' . esc_html__( 'Automatically map Oonak Armenian Payments gateways to their fiscal tender type (e.g. card) in HDM.TAX unless overridden.', 'oonak-armenian-payments' ) . '</label></td></tr>';
		echo '<tr><th scope="row"><label for="oonak_ap_http_timeout">' . esc_html__( 'HTTP Timeout (seconds)', 'oonak-armenian-payments' ) . '</label></th><td><input type="number" id="oonak_ap_http_timeout" name="http_timeout" min="10" max="120" value="' . esc_attr( (string) $opts['http_timeout'] ) . '" class="small-text" /><p class="description">' . esc_html__( 'Timeout for server-to-server requests (Capture, Refund, Status checks). Recommended: 30 seconds.', 'oonak-armenian-payments' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Uninstall Cleanup', 'oonak-armenian-payments' ) . '</th><td><label><input type="checkbox" name="delete_data_on_uninstall" value="1" ' . checked( ! empty( $opts['delete_data_on_uninstall'] ), true, false ) . ' /> ' . esc_html__( 'Delete all Oonak Armenian Payments settings and drop the custom transactions table when the plugin is uninstalled.', 'oonak-armenian-payments' ) . '</label></td></tr>';
		echo '</table>';
		submit_button( __( 'Save Settings', 'oonak-armenian-payments' ) );
		echo '</form></div>';
	}

	private function render_diagnostics_tab() {
		global $wpdb;
		$table_name = Installer::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Diagnostics schema existence check.
		$table_exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name );
		$hpos_enabled = class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' ) && method_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil', 'custom_orders_table_usage_is_enabled' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		$hdm_active   = defined( 'HDM_TAX_VERSION' ) || class_exists( 'HDM_Tax\\Plugin' );
		echo '<div class="oonak-ap-diag-grid"><div class="oonak-ap-diag-card"><h2>' . esc_html__( 'Server Outbound IP (Bank Whitelisting)', 'oonak-armenian-payments' ) . '</h2><p>' . esc_html__( 'ACBA Bank WAY4 requires your server\'s public outbound IP address to be whitelisted before test or live transactions (including server-to-server Capture & Refund) are accepted.', 'oonak-armenian-payments' ) . '</p><div class="oonak-ap-ip-row"><button type="button" class="button button-primary" id="oonak-ap-check-ip-btn">' . esc_html__( 'Detect Server Outbound IP', 'oonak-armenian-payments' ) . '</button><span id="oonak-ap-ip-result" class="oonak-ap-ip-result"></span></div><p class="description"><strong>' . esc_html__( 'Current Server UTC Clock:', 'oonak-armenian-payments' ) . '</strong> <code>' . esc_html( gmdate( 'Y-m-d H:i:s \U\T\C' ) ) . '</code> — ' . esc_html__( 'WAY4 rejects TIMESTAMP values drifting more than 1 hour from UTC.', 'oonak-armenian-payments' ) . '</p></div><div class="oonak-ap-diag-card"><h2>' . esc_html__( 'Environment & Compatibility', 'oonak-armenian-payments' ) . '</h2><table class="widefat striped"><tbody>';
		$rows = array(
			__( 'Plugin Version', 'oonak-armenian-payments' ) => OONAK_AP_VERSION,
			__( 'PHP Version', 'oonak-armenian-payments' ) => PHP_VERSION,
			__( 'WordPress Version', 'oonak-armenian-payments' ) => get_bloginfo( 'version' ),
			__( 'WooCommerce Version', 'oonak-armenian-payments' ) => defined( 'WC_VERSION' ) ? WC_VERSION : 'N/A',
			__( 'SSL / HTTPS Site URL', 'oonak-armenian-payments' ) => is_ssl() ? __( 'Yes (HTTPS)', 'oonak-armenian-payments' ) : __( 'Warning: Not HTTPS', 'oonak-armenian-payments' ),
			__( 'HMAC-SHA1 / SHA256', 'oonak-armenian-payments' ) => ( function_exists( 'hash_hmac' ) && in_array( 'sha1', hash_algos(), true ) ) ? __( 'Available', 'oonak-armenian-payments' ) : __( 'Missing!', 'oonak-armenian-payments' ),
			__( 'WooCommerce HPOS', 'oonak-armenian-payments' ) => $hpos_enabled ? __( 'Enabled (Compatible)', 'oonak-armenian-payments' ) : __( 'Legacy Posts Storage (Compatible)', 'oonak-armenian-payments' ),
			__( 'Checkout Blocks', 'oonak-armenian-payments' ) => class_exists( '\\Automattic\\WooCommerce\\Blocks\\Payments\\Integrations\\AbstractPaymentMethodType' ) ? __( 'Registered & Compatible', 'oonak-armenian-payments' ) : __( 'Classic Checkout', 'oonak-armenian-payments' ),
			__( 'Transactions Table', 'oonak-armenian-payments' ) => $table_exists ? $table_name . ' ✓' : __( 'Missing (Deactivate & Reactivate plugin)', 'oonak-armenian-payments' ),
			__( 'HDM.TAX Fiscal Plugin', 'oonak-armenian-payments' ) => $hdm_active ? __( 'Detected (Auto-Bridge Active)', 'oonak-armenian-payments' ) : __( 'Not installed', 'oonak-armenian-payments' ),
		);
		foreach ( $rows as $label => $value ) {
			echo '<tr><td><strong>' . esc_html( $label ) . '</strong></td><td><code>' . esc_html( (string) $value ) . '</code></td></tr>'; }
		echo '</tbody></table></div></div><div class="oonak-ap-diag-card oonak-ap-diag-card--full"><h2>' . esc_html__( 'Active Gateway Callback & Return URLs', 'oonak-armenian-payments' ) . '</h2><p>' . esc_html__( 'Provide the Server Callback URL (if requested by the bank) and ensure your firewall/WAF allows POST requests from the bank processing center.', 'oonak-armenian-payments' ) . '</p><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Gateway', 'oonak-armenian-payments' ) . '</th><th>' . esc_html__( 'Server Callback URL (Webhook)', 'oonak-armenian-payments' ) . '</th><th>' . esc_html__( 'Customer Return URL (BACKREF)', 'oonak-armenian-payments' ) . '</th></tr></thead><tbody>';
		foreach ( $this->registry->all() as $provider ) {
			$desc         = $provider->get_descriptor();
			$cb_slug      = 'oonak_ap_' . str_replace( '-', '_', $desc->slug ) . '_callback';
			$ret_slug     = 'oonak_ap_' . str_replace( '-', '_', $desc->slug ) . '_return';
			$callback_url = function_exists( 'WC' ) ? WC()->api_request_url( $cb_slug ) : add_query_arg( 'wc-api', $cb_slug, home_url( '/' ) );
			$return_url   = function_exists( 'WC' ) ? WC()->api_request_url( $ret_slug ) : add_query_arg( 'wc-api', $ret_slug, home_url( '/' ) );
			echo '<tr><td><strong>' . esc_html( $desc->name ) . '</strong><br><small><code>' . esc_html( $desc->gateway_id ) . '</code></small></td><td><code class="oonak-ap-copyable">' . esc_html( $callback_url ) . '</code> <button type="button" class="button button-small oonak-ap-copy-btn" data-copy="' . esc_attr( $callback_url ) . '">' . esc_html__( 'Copy', 'oonak-armenian-payments' ) . '</button></td><td><code class="oonak-ap-copyable">' . esc_html( $return_url ) . '</code> <button type="button" class="button button-small oonak-ap-copy-btn" data-copy="' . esc_attr( $return_url ) . '">' . esc_html__( 'Copy', 'oonak-armenian-payments' ) . '</button></td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
