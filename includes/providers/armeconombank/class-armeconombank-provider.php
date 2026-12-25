<?php
/**
 * ArmEconomBank (BPC IPay 1.55.1.0) Payment Provider.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Providers\Armeconombank;

use OonakArmenianPayments\Data\Provider_Descriptor;
use OonakArmenianPayments\Providers\Arca_Ipay\Abstract_Arca_Ipay_Provider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Armeconombank_Provider extends Abstract_Arca_Ipay_Provider {

	const GATEWAY_ID = 'oonak_armeconombank';
	const SLUG       = 'armeconombank';

	public function get_descriptor() {
		return new Provider_Descriptor(
			array(
				'gateway_id'           => self::GATEWAY_ID,
				'slug'                 => self::SLUG,
				'name'                 => __( 'ArmEconomBank (AEB vPOS)', 'oonak-armenian-payments' ),
				'default_title'        => __( 'Bank Card (ArmEconomBank)', 'oonak-armenian-payments' ),
				'default_description'  => __( 'Pay securely with ArCa, Visa, or Mastercard via ArmEconomBank.', 'oonak-armenian-payments' ),
				'admin_description'    => __( 'ArmEconomBank (AEB) BPC IPay gateway supporting one-phase sale, two-phase pre-authorization & capture, reversals, refunds, 3DS2, and multi-currency terminals.', 'oonak-armenian-payments' ),
				'logo_file'            => 'armeconombank.svg',
				'badge_files'          => array( 'arca.svg', 'visa.svg', 'mastercard.svg' ),
				'supported_currencies' => array( 'AMD', 'USD', 'EUR', 'RUB' ),
				'capabilities'         => array( 'products', 'refunds', 'pre_auth', 'status_check', 'redirect' ),
				'hdm_tender'           => 'card',
				'gateway_class'        => __NAMESPACE__ . '\\Armeconombank_Gateway',
				'status'               => 'active',
				'brand_color'          => '#223E7D',
			)
		);
	}
}
