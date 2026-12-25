<?php
/**
 * Central registry of Armenian payment providers.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\Registry;

use OonakArmenianPayments\Contracts\Provider_Interface;
use OonakArmenianPayments\Logger;
use OonakArmenianPayments\Providers\Acba_Way4\Acba_Way4_Provider;
use OonakArmenianPayments\Providers\Ameria_Vpos\Ameria_Vpos_Provider;
use OonakArmenianPayments\Providers\Araratbank\Araratbank_Provider;
use OonakArmenianPayments\Providers\Armeconombank\Armeconombank_Provider;
use OonakArmenianPayments\Providers\Conversebank\Conversebank_Provider;
use OonakArmenianPayments\Providers\Fastshift\Fastshift_Provider;
use OonakArmenianPayments\Providers\Idram\Idram_Provider;
use OonakArmenianPayments\Providers\Ineco\Ineco_Provider;
use OonakArmenianPayments\Providers\Telcell\Telcell_Provider;
use OonakArmenianPayments\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Provider_Registry {

	private $providers           = array();
	private $defaults_registered = false;
	private $roadmap             = array();
	private $settings;
	private $logger;

	public function __construct( Settings $settings, Logger $logger ) {
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	public function register_defaults() {
		if ( $this->defaults_registered ) {
			return;
		}
		$this->defaults_registered = true;

		// Card-acquiring banks.
		$this->register( new Acba_Way4_Provider( $this->settings, $this->logger ) );
		$this->register( new Ameria_Vpos_Provider( $this->settings, $this->logger ) );
		$this->register( new Ineco_Provider( $this->settings, $this->logger ) );
		$this->register( new Araratbank_Provider( $this->settings, $this->logger ) );
		$this->register( new Conversebank_Provider( $this->settings, $this->logger ) );
		$this->register( new Armeconombank_Provider( $this->settings, $this->logger ) );

		// Digital wallets.
		$this->register( new Idram_Provider( $this->settings, $this->logger ) );
		$this->register( new Telcell_Provider( $this->settings, $this->logger ) );
		$this->register( new Fastshift_Provider( $this->settings, $this->logger ) );

		do_action( 'oonak_ap_register_providers', $this );
	}

	public function register( Provider_Interface $provider ) {
		$slug                     = $provider->get_descriptor()->slug;
		$this->providers[ $slug ] = $provider;
		unset( $this->roadmap[ $slug ] );
	}

	public function get( $slug ) {
		return isset( $this->providers[ $slug ] ) ? $this->providers[ $slug ] : null; }

	public function get_by_gateway_id( $gateway_id ) {
		foreach ( $this->providers as $provider ) {
			if ( $provider->get_descriptor()->gateway_id === $gateway_id ) {
				return $provider;
			}
		}
		return null;
	}

	public function all() {
		return $this->providers; }

	public function get_gateway_classes() {
		if ( ! $this->defaults_registered ) {
			$this->register_defaults();
		}
		$classes = array();
		foreach ( $this->providers as $provider ) {
			$class = $provider->get_descriptor()->gateway_class;
			if ( '' !== $class && class_exists( $class ) ) {
				$classes[] = $class;
			}
		}
		return $classes;
	}

	public function get_gateway_ids() {
		$ids = array();
		foreach ( $this->providers as $provider ) {
			$ids[] = $provider->get_descriptor()->gateway_id;
		}
		return $ids;
	}

	public function get_catalog() {
		$catalog = array();
		foreach ( $this->providers as $provider ) {
			$catalog[] = $provider->get_descriptor();
		}
		foreach ( $this->roadmap as $descriptor ) {
			$catalog[] = $descriptor;
		}
		return $catalog;
	}
}
