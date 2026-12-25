<?php
/**
 * Plugin Name:       Oonak Armenian Payments
 * Plugin URI:        https://oonatools.oonak.ai
 * Description:       Universal Armenian payment gateways suite for WooCommerce — ACBA Bank (WAY4), Ameriabank (vPOS 3.1), Inecobank (PG), AraratBank, Converse Bank, ArmEconomBank, Idram, Telcell Wallet, and FastShift, with modular architecture for more. Supports HPOS, Cart & Checkout Blocks, Pre-Authorization/Capture, Refunds, and HDM.TAX.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Oonak
 * Author URI:        https://oonak.ai
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       oonak-armenian-payments
 * WC requires at least: 7.0
 * WC tested up to:   11.3
 *
 * @package OonakArmenianPayments
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OONAK_AP_VERSION', '1.0.0' );
define( 'OONAK_AP_DB_VERSION', '1.0.0' );
define( 'OONAK_AP_FILE', __FILE__ );
define( 'OONAK_AP_DIR', plugin_dir_path( __FILE__ ) );
define( 'OONAK_AP_URL', plugin_dir_url( __FILE__ ) );
define( 'OONAK_AP_BASENAME', plugin_basename( __FILE__ ) );

/**
 * PSR-4-style autoloader for the OonakArmenianPayments namespace.
 *
 * Maps:
 * - OonakArmenianPayments\Class_Name              -> includes/class-class-name.php
 * - OonakArmenianPayments\Contracts\Foo_Interface -> includes/contracts/interface-foo-interface.php
 * - OonakArmenianPayments\Providers\Acba_Way4\Bar -> includes/providers/acba-way4/class-bar.php
 */
spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'OonakArmenianPayments\\';

		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$parts    = explode( '\\', $relative );
		$symbol   = array_pop( $parts );

		$subdir = '';
		if ( ! empty( $parts ) ) {
			$normalized_dirs = array_map(
				static function ( $segment ) {
					return strtolower( str_replace( '_', '-', $segment ) );
				},
				$parts
			);
			$subdir          = implode( '/', $normalized_dirs ) . '/';
		}

		$slug       = strtolower( str_replace( '_', '-', $symbol ) );
		$is_iface   = ( '_Interface' === substr( $symbol, -10 ) || 'contracts/' === $subdir );
		$file_class = OONAK_AP_DIR . 'includes/' . $subdir . 'class-' . $slug . '.php';
		$file_iface = OONAK_AP_DIR . 'includes/' . $subdir . 'interface-' . preg_replace( '/-interface$/', '', $slug ) . '.php';

		if ( $is_iface && is_readable( $file_iface ) ) {
			require_once $file_iface;
			return;
		}

		if ( is_readable( $file_class ) ) {
			require_once $file_class;
			return;
		}

		if ( is_readable( $file_iface ) ) {
			require_once $file_iface;
		}
	}
);

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage (HPOS)
 * and Cart & Checkout Blocks.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'OonakArmenianPayments\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'OonakArmenianPayments\\Installer', 'deactivate' ) );

/**
 * Return the main Oonak Armenian Payments plugin container instance.
 *
 * @return \OonakArmenianPayments\Plugin
 */
function oonak_ap() {
	return \OonakArmenianPayments\Plugin::instance();
}

add_action(
	'plugins_loaded',
	static function () {
		oonak_ap()->init();
	},
	15
);
