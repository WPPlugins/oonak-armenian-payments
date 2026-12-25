<?php
/**
 * Static metadata descriptor for a registered Armenian payment provider.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Immutable provider descriptor DTO.
 */
class Provider_Descriptor {

	public $gateway_id;
	public $slug;
	public $name;
	public $default_title;
	public $default_description;
	public $admin_description;
	public $logo_file;
	public $badge_files;
	public $supported_currencies;
	public $capabilities;
	public $hdm_tender;
	public $gateway_class;
	public $status;
	public $brand_color;

	public function __construct( array $args ) {
		$defaults = array(
			'gateway_id'           => '',
			'slug'                 => '',
			'name'                 => '',
			'default_title'        => '',
			'default_description'  => '',
			'admin_description'    => '',
			'logo_file'            => '',
			'badge_files'          => array(),
			'supported_currencies' => array( 'AMD' ),
			'capabilities'         => array( 'products' ),
			'hdm_tender'           => 'card',
			'gateway_class'        => '',
			'status'               => 'active',
			'brand_color'          => '#0073aa',
		);

		$data = array_merge( $defaults, $args );

		$this->gateway_id           = (string) $data['gateway_id'];
		$this->slug                 = (string) $data['slug'];
		$this->name                 = (string) $data['name'];
		$this->default_title        = (string) $data['default_title'];
		$this->default_description  = (string) $data['default_description'];
		$this->admin_description    = (string) $data['admin_description'];
		$this->logo_file            = (string) $data['logo_file'];
		$this->badge_files          = is_array( $data['badge_files'] ) ? array_values( $data['badge_files'] ) : array();
		$this->supported_currencies = is_array( $data['supported_currencies'] ) ? array_values( $data['supported_currencies'] ) : array( 'AMD' );
		$this->capabilities         = is_array( $data['capabilities'] ) ? array_values( $data['capabilities'] ) : array( 'products' );
		$this->hdm_tender           = (string) $data['hdm_tender'];
		$this->gateway_class        = (string) $data['gateway_class'];
		$this->status               = (string) $data['status'];
		$this->brand_color          = (string) $data['brand_color'];
	}

	public function supports( $capability ) {
		return in_array( (string) $capability, $this->capabilities, true );
	}

	public function get_logo_url() {
		if ( '' === $this->logo_file ) {
			return '';
		}
		if ( 0 === strpos( $this->logo_file, 'http://' ) || 0 === strpos( $this->logo_file, 'https://' ) ) {
			return $this->logo_file;
		}
		return OONAK_AP_URL . 'assets/logos/' . ltrim( $this->logo_file, '/' );
	}

	public function get_badge_urls() {
		$out = array();
		foreach ( $this->badge_files as $file ) {
			$name  = pathinfo( $file, PATHINFO_FILENAME );
			$out[] = array(
				'name' => strtoupper( $name ),
				'url'  => OONAK_AP_URL . 'assets/logos/' . ltrim( $file, '/' ),
			);
		}
		return $out;
	}
}
