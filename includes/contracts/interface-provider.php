<?php
/**
 * Universal Payment Provider contract for Oonak Armenian Payments.
 *
 * Every Armenian payment gateway (ACBA WAY4, Ameriabank vPOS, Idram, Telcell,
 * Inecobank, EasyPay, FastShift, etc.) implements this interface so the core
 * WooCommerce adapter, Checkout Blocks bridge, Callback Router, Ledger, and
 * Admin UI work identically with zero boilerplate.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Contracts;

use OonakArmenianPayments\Data\Checkout_Request;
use OonakArmenianPayments\Data\Checkout_Response;
use OonakArmenianPayments\Data\Provider_Descriptor;
use OonakArmenianPayments\Data\Transaction_Result;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Payment provider protocol adapter interface.
 */
interface Provider_Interface {

	/**
	 * Static provider descriptor (ID, slug, name, logos, capabilities, currencies).
	 *
	 * @return Provider_Descriptor
	 */
	public function get_descriptor();

	/**
	 * WooCommerce gateway settings form fields specific to this provider.
	 *
	 * Merged into Abstract_Gateway::init_form_fields() alongside standard
	 * enable/title/description/logo/environment fields.
	 *
	 * @return array<string, array>
	 */
	public function get_settings_fields();

	/**
	 * Field keys that store secrets (passwords, MAC keys, API tokens).
	 *
	 * Abstract_Gateway automatically preserves blank secret submissions, masks
	 * them in logs, and checks matching `wp-config.php` constants.
	 *
	 * @return string[]
	 */
	public function get_secret_field_keys();

	/**
	 * Check whether the provider has complete credentials for the active mode.
	 *
	 * @param array  $config Resolved gateway configuration array.
	 * @param string $mode   'test' or 'live'.
	 * @return bool
	 */
	public function is_configured( array $config, $mode );

	/**
	 * Initiate a checkout payment session.
	 *
	 * May return either:
	 * - A direct redirect URL (API-registration banks like Ameria, Ineco), OR
	 * - A hosted form-POST action + hidden fields (CGI/wallet gateways like ACBA WAY4, Idram, Telcell).
	 *
	 * @param Checkout_Request $request Normalized checkout request.
	 * @param array            $config  Resolved gateway configuration array.
	 * @return Checkout_Response
	 */
	public function start_checkout( Checkout_Request $request, array $config );

	/**
	 * Parse and cryptographically verify an incoming callback or return payload.
	 *
	 * MUST verify the gateway MAC/checksum/signature before returning an accepted
	 * result. Never trust unsigned browser return parameters for settlement.
	 *
	 * @param array  $payload Raw incoming request parameters ($_POST / $_GET / JSON).
	 * @param array  $config  Resolved gateway configuration array.
	 * @param string $context 'callback' (server-to-server) or 'return' (customer browser BACKREF).
	 * @return Transaction_Result
	 */
	public function handle_callback( array $payload, array $config, $context = 'callback' );

	/**
	 * Capture (Sales Completion) a previously pre-authorized transaction.
	 *
	 * Providers without pre-auth support return Transaction_Result::unsupported().
	 *
	 * @param array $transaction Stored transaction row from ledger.
	 * @param float $amount      Amount to capture in order currency.
	 * @param array $config      Resolved gateway configuration array.
	 * @return Transaction_Result
	 */
	public function capture( array $transaction, $amount, array $config );

	/**
	 * Refund or reverse a previously authorized or completed transaction.
	 *
	 * Providers without API refund support return Transaction_Result::unsupported().
	 *
	 * @param array  $transaction Stored transaction row from ledger.
	 * @param float  $amount      Amount to refund/reverse in order currency.
	 * @param string $reason      Optional human-readable refund reason.
	 * @param array  $config      Resolved gateway configuration array.
	 * @return Transaction_Result
	 */
	public function refund( array $transaction, $amount, $reason, array $config );

	/**
	 * Query the provider for the latest status of an order/transaction.
	 *
	 * Providers without a status-check API return Transaction_Result::unsupported().
	 *
	 * @param array $transaction Stored transaction row from ledger.
	 * @param array $config      Resolved gateway configuration array.
	 * @return Transaction_Result
	 */
	public function fetch_status( array $transaction, array $config );
}
