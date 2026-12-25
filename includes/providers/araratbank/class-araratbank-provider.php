<?php
/**
 * AraratBank (BPC IPay 1.55.1.0) Payment Provider.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Araratbank;

use OonakArmenianPayments\Data\Provider_Descriptor;
use OonakArmenianPayments\Providers\Arca_Ipay\Abstract_Arca_Ipay_Provider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Araratbank_Provider extends Abstract_Arca_Ipay_Provider {

	const GATEWAY_ID = 'oonak_araratbank';
	const SLUG       = 'araratbank';

	public function get_descriptor() {
		return new Provider_Descriptor(
			array(
				'gateway_id'           => self::GATEWAY_ID,
				'slug'                 => self::SLUG,
				'name'                 => __( 'AraratBank (vPOS / IPay)', 'oonak-armenian-payments' ),
				'default_title'        => __( 'Bank Card (AraratBank)', 'oonak-armenian-payments' ),
				'default_description'  => __( 'Pay securely with ArCa, Visa, or Mastercard via AraratBank.', 'oonak-armenian-payments' ),
				'admin_description'    => __( 'AraratBank BPC IPay 1.55.1.0 gateway supporting one-phase sale, two-phase pre-authorization & capture (deposit.do), reversals (reverse.do), refunds (refund.do), 3DS2, and multi-currency terminals.', 'oonak-armenian-payments' ),
				'logo_file'            => 'araratbank.svg',
				'badge_files'          => array( 'arca.svg', 'visa.svg', 'mastercard.svg' ),
				'supported_currencies' => array( 'AMD', 'USD', 'EUR', 'RUB' ),
				'capabilities'         => array( 'products', 'refunds', 'pre_auth', 'status_check', 'redirect' ),
				'hdm_tender'           => 'card',
				'gateway_class'        => __NAMESPACE__ . '\\Araratbank_Gateway',
				'status'               => 'active',
				'brand_color'          => '#C69214',
			)
		);
	}
}
