<?php
/**
 * Converse Bank (BPC IPay 1.55.1.0) Payment Provider.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Conversebank;

use OonakArmenianPayments\Data\Provider_Descriptor;
use OonakArmenianPayments\Providers\Arca_Ipay\Abstract_Arca_Ipay_Provider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Conversebank_Provider extends Abstract_Arca_Ipay_Provider {

	const GATEWAY_ID = 'oonak_conversebank';
	const SLUG       = 'conversebank';

	public function get_descriptor() {
		return new Provider_Descriptor(
			array(
				'gateway_id'           => self::GATEWAY_ID,
				'slug'                 => self::SLUG,
				'name'                 => __( 'Converse Bank (vPOS / IPay)', 'oonak-armenian-payments' ),
				'default_title'        => __( 'Bank Card (Converse Bank)', 'oonak-armenian-payments' ),
				'default_description'  => __( 'Pay securely with ArCa, Visa, or Mastercard via Converse Bank.', 'oonak-armenian-payments' ),
				'admin_description'    => __( 'Converse Bank BPC IPay gateway supporting one-phase sale, two-phase pre-authorization & capture, reversals, refunds, 3DS2, and multi-currency terminals.', 'oonak-armenian-payments' ),
				'logo_file'            => 'conversebank.png',
				'badge_files'          => array( 'arca.svg', 'visa.svg', 'mastercard.svg' ),
				'supported_currencies' => array( 'AMD', 'USD', 'EUR', 'RUB' ),
				'capabilities'         => array( 'products', 'refunds', 'pre_auth', 'status_check', 'redirect' ),
				'hdm_tender'           => 'card',
				'gateway_class'        => __NAMESPACE__ . '\\Conversebank_Gateway',
				'status'               => 'active',
				'brand_color'          => '#F37021',
			)
		);
	}
}
