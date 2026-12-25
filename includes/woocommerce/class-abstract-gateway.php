<?php
/**
 * Universal WooCommerce Payment Gateway base class for all Oonak Armenian Payments providers.
 *
 * @package OonakArmenianPayments
 */

namespace OonakArmenianPayments\WooCommerce;

use OonakArmenianPayments\Currency;
use OonakArmenianPayments\Data\Checkout_Request;
use OonakArmenianPayments\Data\Checkout_Response;
use OonakArmenianPayments\Data\Transaction_Result;
use OonakArmenianPayments\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	return;
}

abstract class Abstract_Gateway extends \WC_Payment_Gateway {

	protected $provider_slug = '';
	protected $provider;
	protected $descriptor;
	public $environment = 'test';

	public function __construct() {
		$plugin           = \oonak_ap();
		$this->provider   = $plugin->registry()->get( $this->provider_slug );
		$this->descriptor = $this->provider->get_descriptor();
		$this->id         = $this->descriptor->gateway_id;
		$this->has_fields = false;
		/* translators: %s: payment provider name. */
		$this->method_title       = sprintf( __( 'Oonak — %s', 'oonak-armenian-payments' ), $this->descriptor->name );
		$this->method_description = $this->descriptor->admin_description;
		$this->supports           = array( 'products' );
		if ( $this->descriptor->supports( 'refunds' ) ) {
			$this->supports[] = 'refunds'; }
		$this->init_form_fields();
		$this->init_settings();
		$this->enabled     = $this->get_option( 'enabled', 'no' );
		$this->environment = ( 'live' === $this->get_option( 'environment', 'test' ) ) ? 'live' : 'test';
		$this->title       = $this->get_option( 'title', $this->descriptor->default_title );
		$this->description = $this->get_option( 'description', $this->descriptor->default_description );
		$this->icon        = $this->descriptor->get_logo_url();
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_receipt_' . $this->id, array( $this, 'render_receipt_page' ) );
		add_action( 'woocommerce_api_' . $this->get_callback_endpoint_slug(), array( $this, 'handle_server_callback' ) );
		add_action( 'woocommerce_api_' . $this->get_return_endpoint_slug(), array( $this, 'handle_customer_return' ) );
	}

	public function get_provider() {
		return $this->provider; }
	public function get_descriptor() {
		return $this->descriptor; }
	public function get_callback_endpoint_slug() {
		return 'oonak_ap_' . str_replace( '-', '_', $this->descriptor->slug ) . '_callback'; }
	public function get_return_endpoint_slug() {
		return 'oonak_ap_' . str_replace( '-', '_', $this->descriptor->slug ) . '_return'; }
	public function get_callback_url() {
		return add_query_arg( 'wc-api', $this->get_callback_endpoint_slug(), home_url( '/' ) ); }
	public function get_return_endpoint_url( $order_id = null ) {
		$args = array( 'wc-api' => $this->get_return_endpoint_slug() );
		if ( null !== $order_id && (int) $order_id > 0 ) {
			$args['order_id'] = (int) $order_id;
			$order            = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;
			if ( $order && method_exists( $order, 'get_order_key' ) ) {
				$args['oonak_sig'] = $this->sign_return_token( $order );
			}
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	protected function return_signing_secret() {
		static $cached_secret = null;
		if ( is_string( $cached_secret ) && strlen( $cached_secret ) >= 32 ) {
			return $cached_secret;
		}

		$option_name = 'oonak_ap_return_secret';
		$secret      = function_exists( 'get_option' ) ? get_option( $option_name, '' ) : '';

		if ( ! is_string( $secret ) || strlen( $secret ) < 32 ) {
			try {
				$secret = bin2hex( random_bytes( 32 ) );
			} catch ( \Exception $e ) {
				$secret = function_exists( 'wp_generate_password' )
					? wp_generate_password( 64, true, true )
					: hash( 'sha256', uniqid( (string) $this->id, true ) . microtime( true ) );
			}

			if ( function_exists( 'add_option' ) ) {
				if ( ! add_option( $option_name, $secret, '', false ) ) {
					$existing = get_option( $option_name, '' );
					if ( is_string( $existing ) && strlen( $existing ) >= 32 ) {
						$secret = $existing;
					} elseif ( function_exists( 'update_option' ) ) {
						update_option( $option_name, $secret, false );
					}
				}
			} elseif ( function_exists( 'update_option' ) ) {
				update_option( $option_name, $secret, false );
			}
		}

		$cached_secret = $secret;
		return $cached_secret;
	}

	public function sign_return_token( $order ) {
		$order_id  = is_object( $order ) && method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0;
		$order_key = is_object( $order ) && method_exists( $order, 'get_order_key' ) ? (string) $order->get_order_key() : '';
		return substr( hash_hmac( 'sha256', $order_id . '|' . $order_key . '|' . $this->id, $this->return_signing_secret() ), 0, 32 );
	}

	public function verify_return_token( $order, array $payload ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_order_key' ) ) {
			return false;
		}
		if ( isset( $payload['oonak_sig'] ) && is_scalar( $payload['oonak_sig'] ) && '' !== trim( (string) $payload['oonak_sig'] ) ) {
			return hash_equals( $this->sign_return_token( $order ), trim( (string) $payload['oonak_sig'] ) );
		}
		if ( isset( $payload['key'] ) && is_scalar( $payload['key'] ) && '' !== trim( (string) $payload['key'] ) ) {
			return hash_equals( (string) $order->get_order_key(), trim( (string) $payload['key'] ) );
		}
		return false;
	}

	public function init_form_fields() {
		$base_fields     = array(
			'enabled'                 => array(
				'title'   => __( 'Enable / Disable', 'oonak-armenian-payments' ),
				'type'    => 'checkbox',
				/* translators: %s: payment provider name. */
				'label'   => sprintf( __( 'Enable %s at checkout', 'oonak-armenian-payments' ), $this->descriptor->name ),
				'default' => 'no',
			),
			'environment'             => array(
				'title'       => __( 'Environment', 'oonak-armenian-payments' ),
				'type'        => 'select',
				'default'     => 'test',
				'desc_tip'    => true,
				'description' => __( 'Use Test / Sandbox while verifying with the bank, then switch to Live for real customer charges.', 'oonak-armenian-payments' ),
				'options'     => array(
					'test' => __( 'Test / Sandbox', 'oonak-armenian-payments' ),
					'live' => __( 'Live / Production', 'oonak-armenian-payments' ),
				),
			),
			'title'                   => array(
				'title'       => __( 'Checkout Title', 'oonak-armenian-payments' ),
				'type'        => 'text',
				'default'     => $this->descriptor->default_title,
				'desc_tip'    => true,
				'description' => __( 'Payment method title displayed to customers during checkout.', 'oonak-armenian-payments' ),
			),
			'description'             => array(
				'title'       => __( 'Checkout Description', 'oonak-armenian-payments' ),
				'type'        => 'textarea',
				'default'     => $this->descriptor->default_description,
				'desc_tip'    => true,
				'description' => __( 'Short description shown under the payment method at checkout.', 'oonak-armenian-payments' ),
			),
			'show_logo'               => array(
				'title'   => __( 'Display Provider Logo', 'oonak-armenian-payments' ),
				'type'    => 'checkbox',
				'label'   => __( 'Show individual provider logo next to the checkout title', 'oonak-armenian-payments' ),
				'default' => empty( $this->descriptor->badge_files ) ? 'yes' : 'no',
			),
			'show_badges'             => array(
				'title'   => __( 'Display Card Network Badges', 'oonak-armenian-payments' ),
				'type'    => 'checkbox',
				'label'   => __( 'Show supported card network badges (ArCa, Visa, Mastercard) at checkout', 'oonak-armenian-payments' ),
				'default' => 'yes',
			),
			'order_status_on_payment' => array(
				'title'       => __( 'Order Status After Payment', 'oonak-armenian-payments' ),
				'type'        => 'select',
				'default'     => 'default',
				'desc_tip'    => true,
				'description' => __( 'WooCommerce Default sets virtual/downloadable orders to Completed and physical orders to Processing.', 'oonak-armenian-payments' ),
				'options'     => array(
					'default'    => __( 'WooCommerce Default (Recommended)', 'oonak-armenian-payments' ),
					'processing' => __( 'Processing', 'oonak-armenian-payments' ),
					'completed'  => __( 'Completed', 'oonak-armenian-payments' ),
				),
			),
		);
		$provider_fields = $this->provider->get_settings_fields();
		foreach ( $provider_fields as $key => $field ) {
			if ( Settings::is_from_constant( $this->descriptor->slug, $key ) ) {
				$provider_fields[ $key ]['disabled'] = true;
				/* translators: %s: wp-config.php constant name. */
				$provider_fields[ $key ]['description'] = trim( ( isset( $field['description'] ) ? $field['description'] . ' ' : '' ) . sprintf( __( 'Defined via %s in wp-config.php.', 'oonak-armenian-payments' ), Settings::constant_name( $this->descriptor->slug, $key ) ) );
			}
		}
		$this->form_fields = array_merge( $base_fields, $provider_fields );
	}

	public function generate_password_html( $key, $data ) {
		if ( ! in_array( $key, $this->provider->get_secret_field_keys(), true ) ) {
			return parent::generate_password_html( $key, $data ); }
		$field_key  = $this->get_field_key( $key );
		$data       = wp_parse_args(
			$data,
			array(
				'title'             => '',
				'disabled'          => false,
				'class'             => '',
				'css'               => '',
				'placeholder'       => '',
				'type'              => 'password',
				'desc_tip'          => false,
				'description'       => '',
				'custom_attributes' => array(),
			)
		);
		$has_const  = Settings::is_from_constant( $this->descriptor->slug, $key );
		$has_stored = '' !== (string) $this->get_option( $key, '' );
		if ( $has_const ) {
			$data['disabled']    = true;
			$data['placeholder'] = __( 'Defined via wp-config.php constant', 'oonak-armenian-payments' );
		} elseif ( $has_stored ) {
			$data['placeholder'] = __( '•••••••••••• (saved — leave blank to keep)', 'oonak-armenian-payments' ); }
		ob_start();
		?>
		<tr valign="top"><th scope="row" class="titledesc"><label for="<?php echo esc_attr( $field_key ); ?>"><?php echo wp_kses_post( $data['title'] ); ?><?php echo wp_kses_post( $this->get_tooltip_html( $data ) ); ?></label></th><td class="forminp"><fieldset><input class="input-text regular-input <?php echo esc_attr( $data['class'] ); ?>" type="password" autocomplete="new-password" name="<?php echo esc_attr( $field_key ); ?>" id="<?php echo esc_attr( $field_key ); ?>" style="<?php echo esc_attr( $data['css'] ); ?>" value="" placeholder="<?php echo esc_attr( $data['placeholder'] ); ?>" <?php disabled( $data['disabled'], true ); ?> <?php echo $this->get_custom_attribute_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core WC_Settings_API helper returns escaped HTML attributes. ?> />
		<?php
		if ( $has_stored && ! $has_const ) :
			?>
			<label style="display:block;margin-top:6px;"><input type="checkbox" name="<?php echo esc_attr( $field_key . '__clear' ); ?>" value="1" /> <?php esc_html_e( 'Clear saved secret', 'oonak-armenian-payments' ); ?></label><?php endif; ?><?php echo wp_kses_post( $this->get_description_html( $data ) ); ?></fieldset></td></tr>
		<?php
		return (string) ob_get_clean();
	}

	public function validate_password_field( $key, $value ) {
		$value = is_null( $value ) ? '' : trim( (string) $value );
		if ( ! in_array( $key, $this->provider->get_secret_field_keys(), true ) ) {
			return $value;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Executed inside WC_Settings_API::process_admin_options() after WooCommerce verifies its settings nonce.
		if ( ! empty( $_POST[ $this->get_field_key( $key ) . '__clear' ] ) ) {
			return '';
		}
		return '' === $value ? (string) $this->get_option( $key, '' ) : $value;
	}

	public function admin_options() {
		$configured = $this->provider->is_configured( $this->get_resolved_config(), $this->environment );
		$logo_url   = $this->descriptor->get_logo_url();
		echo '<div class="oonak-ap-settings-banner">';
		if ( '' !== $logo_url ) {
			echo '<img src="' . esc_url( $logo_url ) . '" alt="' . esc_attr( $this->descriptor->name ) . '" />'; }
		echo '<div><h2>' . esc_html( $this->get_method_title() ) . ' ' . ( $configured ? '<span class="oonak-ap-pill oonak-ap-pill--enabled">' . esc_html( 'live' === $this->environment ? __( 'Live Ready', 'oonak-armenian-payments' ) : __( 'Test Ready', 'oonak-armenian-payments' ) ) . '</span>' : '<span class="oonak-ap-pill oonak-ap-pill--setup">' . esc_html__( 'Credentials Incomplete', 'oonak-armenian-payments' ) . '</span>' ) . '</h2><p>' . esc_html( $this->get_method_description() ) . '</p><p><strong>' . esc_html__( 'Return / BACKREF URL:', 'oonak-armenian-payments' ) . '</strong> <code>' . esc_html( $this->get_return_endpoint_url() ) . '</code><br /><strong>' . esc_html__( 'Server Callback / Notification URL:', 'oonak-armenian-payments' ) . '</strong> <code>' . esc_html( $this->get_callback_url() ) . '</code></p></div></div>';
		parent::admin_options();
	}

	public function get_icon() {
		$default_show_logo = empty( $this->descriptor->badge_files ) ? 'yes' : 'no';
		$show_logo         = (bool) \oonak_ap()->settings()->get( 'show_gateway_logos', true ) && 'yes' === $this->get_option( 'show_logo', $default_show_logo );
		$show_badges       = (bool) \oonak_ap()->settings()->get( 'show_card_badges', true ) && 'yes' === $this->get_option( 'show_badges', 'yes' );
		$html              = '<span class="oonak-ap-icons">';
		if ( $show_logo && '' !== $this->descriptor->get_logo_url() ) {
			$html .= sprintf( '<img src="%1$s" alt="%2$s" class="oonak-ap-logo" />', esc_url( $this->descriptor->get_logo_url() ), esc_attr( $this->descriptor->name ) ); }
		if ( $show_badges ) {
			foreach ( $this->descriptor->get_badge_urls() as $badge ) {
				$html .= sprintf( '<img src="%1$s" alt="%2$s" class="oonak-ap-badge" />', esc_url( $badge['url'] ), esc_attr( $badge['name'] ) ); }
		}
		$html .= '</span>';
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WooCommerce filter.
		return (string) apply_filters( 'woocommerce_gateway_icon', $html, $this->id );
	}

	public function is_available() {
		if ( ! parent::is_available() || ! $this->provider->is_configured( $this->get_resolved_config(), $this->environment ) ) {
			return false; }
		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'AMD';
		$resolved = Currency::resolve_for_provider( 1.0, $currency, $this->descriptor->supported_currencies, $this->descriptor->slug, null );
		return $resolved['supported'];
	}

	public function get_resolved_config() {
		$config = is_array( $this->settings ) ? $this->settings : array();
		foreach ( array_keys( $this->form_fields ) as $field_key ) {
			if ( Settings::is_from_constant( $this->descriptor->slug, $field_key ) ) {
				$config[ $field_key ] = Settings::resolve_gateway_field( $this->descriptor->slug, $field_key, '' ); }
		}
		$config['environment'] = $this->environment;
		return $config;
	}

	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wc_add_notice( __( 'Order not found. Please try again.', 'oonak-armenian-payments' ), 'error' );
			return array( 'result' => 'failure' ); }
		$config   = $this->get_resolved_config();
		$currency = Currency::resolve_for_provider( (float) $order->get_total(), $order->get_currency(), $this->descriptor->supported_currencies, $this->descriptor->slug, $order );
		if ( ! $currency['supported'] ) {
			/* translators: 1: ISO 4217 currency code, 2: payment provider name. */
			wc_add_notice( sprintf( __( 'Currency %1$s is not supported by %2$s.', 'oonak-armenian-payments' ), $currency['currency'], $this->descriptor->name ), 'error' );
			return array( 'result' => 'failure' ); }
		$repo             = \oonak_ap()->repository();
		$gateway_order_id = $repo->generate_daily_unique_numeric_order_id( $order->get_id(), $this->descriptor->slug, $this->environment );
		$request          = new Checkout_Request(
			array(
				'order_id'         => $order->get_id(),
				'gateway_order_id' => $gateway_order_id,
				'amount'           => $currency['amount'],
				'currency'         => $currency['currency'],
				/* translators: 1: store site name, 2: WooCommerce order number. */
				'description'      => sprintf( __( 'Order #%2$s — %1$s', 'oonak-armenian-payments' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $order->get_order_number() ),
				'customer_email'   => $order->get_billing_email(),
				'language'         => $this->detect_customer_language(),
				'return_url'       => $this->get_return_endpoint_url( $order->get_id() ),
				'callback_url'     => $this->get_callback_url(),
				'merchant_url'     => home_url( '/' ),
				'merchant_name'    => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'mode'             => $this->environment,
				'extra'            => $this->collect_3ds_metadata( $order ),
			)
		);
		$response         = $this->provider->start_checkout( $request, $config );
		if ( ! $response->success ) {
			wc_add_notice( '' !== $response->error_message ? $response->error_message : __( 'Unable to start payment with the bank. Please try again or choose another payment method.', 'oonak-armenian-payments' ), 'error' );
			return array( 'result' => 'failure' ); }
		$init_int_ref = ( isset( $response->raw['int_ref'] ) && is_scalar( $response->raw['int_ref'] ) ) ? trim( (string) $response->raw['int_ref'] ) : '';
		$init_rrn     = ( isset( $response->raw['rrn'] ) && is_scalar( $response->raw['rrn'] ) ) ? trim( (string) $response->raw['rrn'] ) : '';
		$tx_id        = $repo->insert(
			array(
				'order_id'         => $order->get_id(),
				'provider_slug'    => $this->descriptor->slug,
				'gateway_id'       => $this->id,
				'environment'      => $this->environment,
				'operation'        => ( '0' === $response->trtype ) ? 'preauth' : 'charge',
				'trtype'           => $response->trtype,
				'gateway_order_id' => $response->gateway_order_id,
				'rrn'              => '' !== $init_rrn ? $init_rrn : null,
				'int_ref'          => '' !== $init_int_ref ? $init_int_ref : null,
				'status'           => Transaction_Result::STATUS_PENDING,
				'amount'           => $currency['amount'],
				'currency'         => $currency['currency'],
				'request_payload'  => $response->raw,
			)
		);
		$order->update_meta_data( '_oonak_ap_provider', $this->descriptor->slug );
		$order->update_meta_data( '_oonak_ap_environment', $this->environment );
		$order->update_meta_data( '_oonak_ap_gateway_order_id', $response->gateway_order_id );
		$order->update_meta_data( '_oonak_ap_tx_id', (int) $tx_id );
		if ( '' !== $init_int_ref ) {
			$order->update_meta_data( '_oonak_ap_int_ref', $init_int_ref ); }
		if ( '' !== $init_rrn ) {
			$order->update_meta_data( '_oonak_ap_rrn', $init_rrn ); }
		if ( Checkout_Response::FLOW_FORM_POST === $response->flow ) {
			set_transient(
				$this->form_transient_key( $order->get_id() ),
				array(
					'action' => $response->form_action,
					'method' => $response->form_method,
					'fields' => $response->form_fields,
				),
				15 * MINUTE_IN_SECONDS
			);
			$order->save();
			return array(
				'result'   => 'success',
				'redirect' => $order->get_checkout_payment_url( true ),
			);
		}
		$order->save();
		return array(
			'result'   => 'success',
			'redirect' => $response->redirect_url,
		);
	}

	public function render_receipt_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			echo '<p>' . esc_html__( 'Order not found.', 'oonak-armenian-payments' ) . '</p>';
			return;
		}
		if ( $order->is_paid() ) {
			wp_safe_redirect( $this->get_return_url( $order ) );
			exit;
		}
		if ( in_array( $order->get_status(), array( 'cancelled', 'refunded', 'trash' ), true ) ) {
			echo '<p class="woocommerce-error">' . esc_html__( 'This order can no longer be paid.', 'oonak-armenian-payments' ) . '</p>';
			return;
		}
		$payload = get_transient( $this->form_transient_key( $order->get_id() ) );
		if ( ! is_array( $payload ) || empty( $payload['action'] ) || empty( $payload['fields'] ) ) {
			$result  = $this->process_payment( $order->get_id() );
			$payload = get_transient( $this->form_transient_key( $order->get_id() ) );
			if ( 'success' !== $result['result'] || ! is_array( $payload ) ) {
				echo '<p class="woocommerce-error">' . esc_html__( 'Could not prepare the bank payment form. Please return to checkout and try again.', 'oonak-armenian-payments' ) . '</p>';
				return;
			}
		}
		if ( ! wp_script_is( 'oonak-ap-redirect-form', 'registered' ) ) {
			wp_register_script( 'oonak-ap-redirect-form', OONAK_AP_URL . 'assets/js/redirect-form.js', array(), OONAK_AP_VERSION, true );
		}
		wp_enqueue_script( 'oonak-ap-redirect-form' );
		$logo_url = $this->descriptor->get_logo_url();
		?>
		<div class="oonak-ap-redirect-box">
		<?php
		if ( '' !== $logo_url ) :
			?>
			<img class="oonak-ap-redirect-logo" src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $this->descriptor->name ); ?>" /><?php endif; ?><p><?php printf( /* translators: %s: payment provider name. */ esc_html__( 'Redirecting you securely to %s to complete your payment…', 'oonak-armenian-payments' ), esc_html( $this->descriptor->name ) ); ?></p><form id="oonak-ap-gateway-form" action="<?php echo esc_url( $payload['action'] ); ?>" method="<?php echo esc_attr( strtolower( $payload['method'] ) ); ?>" accept-charset="UTF-8">
			<?php
			foreach ( $payload['fields'] as $name => $value ) :
				?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" /><?php endforeach; ?><button type="submit" class="button alt" id="oonak-ap-submit-btn"><?php esc_html_e( 'Proceed to Payment Page', 'oonak-armenian-payments' ); ?></button></form></div>
		<?php
	}

	public function handle_server_callback() {
		$outcome = $this->process_incoming_result( $this->read_incoming_request_data(), 'callback' );
		status_header( (int) $outcome['http_status'] );
		header( 'Content-Type: text/plain; charset=UTF-8' );
		echo esc_html( $outcome['http_reply'] );
		exit;
	}

	public function handle_customer_return() {
		$outcome        = $this->process_incoming_result( $this->read_incoming_request_data(), 'return' );
		$order          = isset( $outcome['order'] ) ? $outcome['order'] : null;
		$order_verified = ! empty( $outcome['order_verified'] );

		if ( $order && $order_verified ) {
			if ( in_array( $outcome['status'], array( Transaction_Result::STATUS_COMPLETED, Transaction_Result::STATUS_AUTHORIZED ), true ) || $order->is_paid() ) {
				wp_safe_redirect( $this->get_return_url( $order ) );
				exit;
			}
			if ( Transaction_Result::STATUS_PENDING === $outcome['status'] ) {
				if ( function_exists( 'wc_add_notice' ) ) {
					wc_add_notice( __( 'Your payment is being confirmed by the payment provider. You will receive an order confirmation shortly.', 'oonak-armenian-payments' ), 'notice' );
				}
				wp_safe_redirect( $this->get_return_url( $order ) );
				exit;
			}
			if ( function_exists( 'wc_add_notice' ) ) {
				wc_add_notice( ! empty( $outcome['message'] ) ? $outcome['message'] : __( 'Payment was not completed. Please try again or choose another payment method.', 'oonak-armenian-payments' ), 'error' );
			}
			wp_safe_redirect( $order->get_checkout_payment_url() );
			exit;
		}

		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( ! empty( $outcome['message'] ) ? $outcome['message'] : __( 'Payment could not be verified. Please check your order status or try again.', 'oonak-armenian-payments' ), 'error' );
		}
		wp_safe_redirect( wc_get_checkout_url() );
		exit;
	}

	public function process_incoming_result( array $payload, $context = 'callback' ) {
		$repo              = \oonak_ap()->repository();
		$config            = $this->get_resolved_config();
		$signed_return_ord = null;

		// Only trust order_id query hints when accompanied by a valid HMAC return signature or order_key.
		if ( ! empty( $payload['order_id'] ) ) {
			$candidate_order = wc_get_order( absint( $payload['order_id'] ) );
			if (
				$candidate_order
				&& $candidate_order->get_payment_method() === $this->id
				&& $this->verify_return_token( $candidate_order, $payload )
			) {
				$signed_return_ord = $candidate_order;
				$pre_tx            = $repo->find_latest_charge_for_order( $candidate_order->get_id(), $this->descriptor->slug );
				if ( $pre_tx && $pre_tx['environment'] === $this->environment ) {
					$config['_stored_tx'] = $pre_tx;
				}
			}
		}

		$result = $this->provider->handle_callback( $payload, $config, $context );
		$tx     = null;
		if ( '' !== $result->gateway_order_id ) {
			$tx = $repo->find_by_gateway_order_id( $this->descriptor->slug, $result->gateway_order_id, $this->environment );
		}
		if ( ! $tx && '' !== $result->int_ref ) {
			$tx = $repo->find_by_int_ref( $this->descriptor->slug, $result->int_ref, $this->environment );
		}
		if ( ! $tx && isset( $config['_stored_tx'] ) ) {
			$tx = $config['_stored_tx'];
		}

		$order          = null;
		$order_verified = false;
		if ( $tx && ! empty( $tx['order_id'] ) ) {
			$tx_order = wc_get_order( (int) $tx['order_id'] );
			if ( $tx_order && $tx_order->get_payment_method() === $this->id ) {
				$order          = $tx_order;
				$order_verified = ( $result->verified || null !== $signed_return_ord );
			}
		} elseif ( null !== $signed_return_ord ) {
			$order          = $signed_return_ord;
			$order_verified = true;
		}

		if ( ! $result->verified ) {
			return array(
				'status'         => $result->status,
				'message'        => $result->message,
				'http_status'    => $result->http_status,
				'http_reply'     => $result->http_reply,
				'order'          => $order,
				'order_verified' => $order_verified,
				'result'         => $result,
			);
		}
		if ( ! $order ) {
			return array(
				'status'         => Transaction_Result::STATUS_FAILED,
				'message'        => __( 'Matching WooCommerce order could not be found.', 'oonak-armenian-payments' ),
				'http_status'    => 404,
				'http_reply'     => 'ORDER_NOT_FOUND',
				'order'          => null,
				'order_verified' => false,
				'result'         => $result,
			);
		}

		$locked = $this->acquire_order_lock( $order->get_id() );
		try {
			// Reload fresh order & transaction inside the lock to prevent concurrent webhook/return races.
			$fresh_order = wc_get_order( $order->get_id() );
			if ( $fresh_order ) {
				$order = $fresh_order;
			}
			if ( $tx && isset( $tx['id'] ) ) {
				$fresh_tx = $repo->find( (int) $tx['id'] );
				if ( $fresh_tx ) {
					$tx = $fresh_tx;
				}
			}

			if ( Transaction_Result::STATUS_PRECHECK === $result->status ) {
				$expected_amount = $tx ? (float) $tx['amount'] : (float) $order->get_total();
				$amount_ok       = ( null !== $result->amount ) && ( abs( (float) $result->amount - $expected_amount ) <= 0.05 );
				$payable         = ! $order->is_paid() && ! in_array( $order->get_status(), array( 'cancelled', 'refunded', 'trash' ), true );
				if ( ! $payable || ! $amount_ok ) {
					return array(
						'status'         => Transaction_Result::STATUS_REJECTED,
						'message'        => __( 'Order pre-check failed (already paid, cancelled, or amount mismatch).', 'oonak-armenian-payments' ),
						'http_status'    => 400,
						'http_reply'     => 'INVALID',
						'order'          => $order,
						'order_verified' => $order_verified,
						'result'         => $result,
					);
				}
				return array(
					'status'         => Transaction_Result::STATUS_PRECHECK,
					'message'        => $result->message,
					'http_status'    => 200,
					'http_reply'     => 'OK',
					'order'          => $order,
					'order_verified' => $order_verified,
					'result'         => $result,
				);
			}

			$is_settlement = in_array( $result->status, array( Transaction_Result::STATUS_COMPLETED, Transaction_Result::STATUS_AUTHORIZED ), true );

			// Block callback replay from resurrecting already-refunded or cancelled orders.
			if ( $is_settlement && in_array( $order->get_status(), array( 'refunded', 'cancelled', 'trash' ), true ) ) {
				$order->add_order_note(
					sprintf(
						/* translators: 1: payment provider name, 2: current order status. */
						__( 'Ignored replayed %1$s settlement callback because order status is %2$s.', 'oonak-armenian-payments' ),
						$this->descriptor->name,
						$order->get_status()
					)
				);
				return array(
					'status'         => Transaction_Result::STATUS_DUPLICATE,
					'message'        => __( 'Order is already closed (refunded or cancelled).', 'oonak-armenian-payments' ),
					'http_status'    => 200,
					'http_reply'     => $result->http_reply,
					'order'          => $order,
					'order_verified' => $order_verified,
					'result'         => $result,
				);
			}

			if ( $is_settlement && ! $this->verify_settlement_amount_and_currency( $order, $tx, $result, $repo ) ) {
				return array(
					'status'         => Transaction_Result::STATUS_MISMATCH,
					'message'        => __( 'Payment amount or currency did not match the order. The order has been placed on hold for review.', 'oonak-armenian-payments' ),
					'http_status'    => 200,
					'http_reply'     => $result->http_reply,
					'order'          => $order,
					'order_verified' => $order_verified,
					'result'         => $result,
				);
			}

			if ( $tx ) {
				$tx_update      = array(
					'rrn'              => '' !== $result->rrn ? $result->rrn : $tx['rrn'],
					'int_ref'          => '' !== $result->int_ref ? $result->int_ref : $tx['int_ref'],
					'approval_code'    => '' !== $result->approval_code ? $result->approval_code : $tx['approval_code'],
					'action_code'      => $result->action_code,
					'response_code'    => $result->response_code,
					'card_masked'      => '' !== $result->card_masked ? $result->card_masked : $tx['card_masked'],
					'message'          => $result->message,
					'response_payload' => $result->raw,
				);
				$is_terminal_tx = in_array( $tx['status'], array( Transaction_Result::STATUS_COMPLETED, Transaction_Result::STATUS_REFUNDED ), true );
				if ( ! $is_terminal_tx || ( Transaction_Result::STATUS_COMPLETED === $tx['status'] && Transaction_Result::STATUS_REFUNDED === $result->status ) ) {
					$tx_update['status'] = $result->status;
					if ( Transaction_Result::STATUS_COMPLETED === $result->status ) {
						$tx_update['captured_amount'] = null !== $result->amount ? $result->amount : (float) $tx['amount'];
					}
				}
				$repo->update( (int) $tx['id'], $tx_update );
			}

			if ( Transaction_Result::STATUS_COMPLETED === $result->status ) {
				delete_transient( $this->form_transient_key( $order->get_id() ) );
				$this->apply_completed_payment( $order, $result );
			} elseif ( Transaction_Result::STATUS_AUTHORIZED === $result->status ) {
				delete_transient( $this->form_transient_key( $order->get_id() ) );
				$this->apply_authorized_payment( $order, $result );
			} elseif ( Transaction_Result::STATUS_PENDING === $result->status ) {
				/* translators: 1: payment provider name, 2: gateway status message. */
				$order->add_order_note( sprintf( __( '%1$s payment status is pending: %2$s', 'oonak-armenian-payments' ), $this->descriptor->name, $result->message ) );
			} elseif ( Transaction_Result::STATUS_REFUNDED === $result->status ) {
				$this->persist_order_transaction_meta( $order, $result, 'refunded' );
				/* translators: 1: payment provider name, 2: gateway status message. */
				$order->add_order_note( sprintf( __( '%1$s reported transaction refunded: %2$s', 'oonak-armenian-payments' ), $this->descriptor->name, $result->message ) );
			} elseif ( Transaction_Result::STATUS_DUPLICATE === $result->status ) {
				/* translators: 1: payment provider name, 2: gateway status message. */
				$order->add_order_note( sprintf( __( '%1$s reported duplicate transaction: %2$s', 'oonak-armenian-payments' ), $this->descriptor->name, $result->message ) );
			} else {
				if ( ! $order->is_paid() && ! in_array( $order->get_status(), array( 'refunded', 'cancelled', 'trash' ), true ) ) {
					/* translators: 1: payment provider name, 2: gateway error message. */
					$order->update_status( 'failed', sprintf( __( '%1$s payment failed: %2$s', 'oonak-armenian-payments' ), $this->descriptor->name, $result->message ) );
				}
				do_action( 'oonak_ap_payment_failed', $order, $result, $this->descriptor->slug );
			}
		} finally {
			if ( $locked ) {
				$this->release_order_lock( $order->get_id() );
			}
		}

		return array(
			'status'         => $result->status,
			'message'        => $result->message,
			'http_status'    => $result->http_status,
			'http_reply'     => $result->http_reply,
			'order'          => $order,
			'order_verified' => $order_verified,
			'result'         => $result,
		);
	}

	public function check_order_payment_status( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => __( 'Order not found.', 'oonak-armenian-payments' ),
				)
			);
		}
		$repo = \oonak_ap()->repository();
		$tx   = $repo->find_latest_charge_for_order( $order->get_id(), $this->descriptor->slug );
		if ( ! $tx ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => __( 'No gateway transaction found for this order.', 'oonak-armenian-payments' ),
				)
			);
		}
		$result = $this->provider->fetch_status( $tx, $this->get_resolved_config() );
		if ( $result->verified ) {
			$locked = $this->acquire_order_lock( $order->get_id() );
			try {
				$fresh_order = wc_get_order( $order->get_id() );
				if ( $fresh_order ) {
					$order = $fresh_order;
				}
				$fresh_tx = isset( $tx['id'] ) ? $repo->find( (int) $tx['id'] ) : null;
				if ( $fresh_tx ) {
					$tx = $fresh_tx;
				}

				$is_settlement = in_array( $result->status, array( Transaction_Result::STATUS_COMPLETED, Transaction_Result::STATUS_AUTHORIZED ), true );
				if ( $is_settlement && in_array( $order->get_status(), array( 'refunded', 'cancelled', 'trash' ), true ) ) {
					return $result;
				}
				if ( $is_settlement && ! $this->verify_settlement_amount_and_currency( $order, $tx, $result, $repo ) ) {
					return new Transaction_Result(
						array(
							'verified'         => false,
							'status'           => Transaction_Result::STATUS_MISMATCH,
							'gateway_order_id' => $result->gateway_order_id,
							'rrn'              => $result->rrn,
							'int_ref'          => $result->int_ref,
							'amount'           => $result->amount,
							'currency'         => $result->currency,
							'message'          => __( 'Payment amount or currency did not match the order. The order has been placed on hold for review.', 'oonak-armenian-payments' ),
							'raw'              => $result->raw,
						)
					);
				}
				$tx_update      = array(
					'rrn'              => '' !== $result->rrn ? $result->rrn : $tx['rrn'],
					'int_ref'          => '' !== $result->int_ref ? $result->int_ref : $tx['int_ref'],
					'approval_code'    => '' !== $result->approval_code ? $result->approval_code : $tx['approval_code'],
					'action_code'      => $result->action_code,
					'response_code'    => $result->response_code,
					'card_masked'      => '' !== $result->card_masked ? $result->card_masked : $tx['card_masked'],
					'message'          => $result->message,
					'response_payload' => $result->raw,
				);
				$is_terminal_tx = in_array( $tx['status'], array( Transaction_Result::STATUS_COMPLETED, Transaction_Result::STATUS_REFUNDED ), true );
				if ( ! $is_terminal_tx || ( Transaction_Result::STATUS_COMPLETED === $tx['status'] && Transaction_Result::STATUS_REFUNDED === $result->status ) ) {
					$tx_update['status'] = $result->status;
					if ( Transaction_Result::STATUS_COMPLETED === $result->status ) {
						$tx_update['captured_amount'] = null !== $result->amount ? $result->amount : (float) $tx['amount'];
					}
				}
				$repo->update( (int) $tx['id'], $tx_update );
				if ( Transaction_Result::STATUS_COMPLETED === $result->status ) {
					$this->apply_completed_payment( $order, $result );
				} elseif ( Transaction_Result::STATUS_AUTHORIZED === $result->status ) {
					$this->apply_authorized_payment( $order, $result );
				} elseif ( Transaction_Result::STATUS_REFUNDED === $result->status ) {
					$this->persist_order_transaction_meta( $order, $result, 'refunded' );
				}
			} finally {
				if ( $locked ) {
					$this->release_order_lock( $order->get_id() );
				}
			}
		}
		return $result;
	}

	/**
	 * Verify that a settled or authorized payment matches the expected order amount and currency.
	 *
	 * Prevents underpayment or cross-currency settlement attacks by placing mismatched
	 * orders on hold for manual merchant review rather than marking them paid.
	 *
	 * @param \WC_Order                                     $order  WooCommerce order.
	 * @param array|null                                    $tx     Stored ledger transaction row.
	 * @param Transaction_Result                            $result Verified gateway result.
	 * @param \OonakArmenianPayments\Transaction_Repository $repo   Transaction repository.
	 * @return bool True if amount and currency match (or were not supplied by the gateway).
	 */
	protected function verify_settlement_amount_and_currency( $order, $tx, Transaction_Result $result, $repo ) {

		$expected_amount   = ( $tx && isset( $tx['amount'] ) && (float) $tx['amount'] > 0 )
			? (float) $tx['amount']
			: (float) $order->get_total();
		$expected_currency = ( $tx && ! empty( $tx['currency'] ) )
		? strtoupper( (string) $tx['currency'] )
			: strtoupper( (string) $order->get_currency() );

		$amount_mismatch = ( null === $result->amount )
			|| ( abs( (float) $result->amount - $expected_amount ) > 0.05 );

		$received_currency = strtoupper( trim( (string) $result->currency ) );
		$currency_mismatch = ( '' !== $received_currency )
		&& ( '' !== $expected_currency )
			&& ( $received_currency !== $expected_currency );

		if ( ! $amount_mismatch && ! $currency_mismatch ) {
			return true;
		}

		$received_amount_label   = null !== $result->amount ? Currency::format_decimal( (float) $result->amount, 2 ) : '?';
		$received_currency_label = '' !== $received_currency ? $received_currency : '?';
		$expected_amount_label   = Currency::format_decimal( $expected_amount, 2 );

		$mismatch_note = sprintf(
			/* translators: 1: provider name, 2: expected amount, 3: expected currency, 4: received amount, 5: received currency. */
			__( '%1$s payment verification mismatch: expected %2$s %3$s, received %4$s %5$s. Order placed on hold for manual review.', 'oonak-armenian-payments' ),
			$this->descriptor->name,
			$expected_amount_label,
			$expected_currency,
			$received_amount_label,
			$received_currency_label
		);

		\oonak_ap()->logger()->error(
			'Payment settlement amount/currency mismatch.',
			array(
				'order_id'          => $order->get_id(),
				'provider'          => $this->descriptor->slug,
				'expected_amount'   => $expected_amount,
				'expected_currency' => $expected_currency,
				'received_amount'   => $result->amount,
				'received_currency' => $received_currency,
				'rrn'               => $result->rrn,
				'int_ref'           => $result->int_ref,
			)
		);

		if ( $tx && isset( $tx['id'] ) ) {
			$repo->update(
				(int) $tx['id'],
				array(
					'status'           => Transaction_Result::STATUS_MISMATCH,
					'rrn'              => '' !== $result->rrn ? $result->rrn : $tx['rrn'],
					'int_ref'          => '' !== $result->int_ref ? $result->int_ref : $tx['int_ref'],
					'approval_code'    => '' !== $result->approval_code ? $result->approval_code : $tx['approval_code'],
					'action_code'      => $result->action_code,
					'response_code'    => $result->response_code,
					'card_masked'      => '' !== $result->card_masked ? $result->card_masked : $tx['card_masked'],
					'message'          => $mismatch_note,
					'response_payload' => $result->raw,
				)
			);
		}

		$this->persist_order_transaction_meta( $order, $result, Transaction_Result::STATUS_MISMATCH );

		if ( ! $order->is_paid() ) {
			$order->update_status( 'on-hold', $mismatch_note );
		} else {
			$order->add_order_note( $mismatch_note );
		}

		do_action( 'oonak_ap_payment_mismatch', $order, $result, $this->descriptor->slug );

		return false;
	}

	protected function apply_completed_payment( $order, Transaction_Result $result ) {
		if ( $order->is_paid() ) {
			return; }
		$this->persist_order_transaction_meta( $order, $result, 'completed' );
		$order->payment_complete( $result->get_primary_reference() );
		$custom_status = $this->get_option( 'order_status_on_payment', 'default' );
		if ( in_array( $custom_status, array( 'processing', 'completed' ), true ) && $order->get_status() !== $custom_status ) {
			$order->update_status( $custom_status ); }
		/* translators: 1: payment provider name, 2: RRN reference, 3: approval code, 4: internal reference or gateway order ID. */
		$order->add_order_note( sprintf( __( '%1$s payment completed. RRN: %2$s | Approval: %3$s | Ref: %4$s', 'oonak-armenian-payments' ), $this->descriptor->name, '' !== $result->rrn ? $result->rrn : '—', '' !== $result->approval_code ? $result->approval_code : '—', '' !== $result->int_ref ? $result->int_ref : $result->gateway_order_id ) );
		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart(); }
		do_action( 'oonak_ap_payment_completed', $order, $result, $this->descriptor->slug );
	}

	protected function apply_authorized_payment( $order, Transaction_Result $result ) {
		if ( $order->is_paid() || 'authorized' === $order->get_meta( '_oonak_ap_payment_state', true ) ) {
			return; }
		$this->persist_order_transaction_meta( $order, $result, 'authorized' );
		if ( '' !== $result->get_primary_reference() && method_exists( $order, 'set_transaction_id' ) ) {
			$order->set_transaction_id( $result->get_primary_reference() ); }
		/* translators: 1: payment provider name, 2: RRN reference, 3: approval code, 4: internal reference. */
		$order->update_status( 'on-hold', sprintf( __( '%1$s pre-authorization approved (funds held, awaiting capture). RRN: %2$s | Approval: %3$s | INT_REF: %4$s', 'oonak-armenian-payments' ), $this->descriptor->name, '' !== $result->rrn ? $result->rrn : '—', '' !== $result->approval_code ? $result->approval_code : '—', '' !== $result->int_ref ? $result->int_ref : '—' ) );
		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart(); }
		do_action( 'oonak_ap_payment_authorized', $order, $result, $this->descriptor->slug );
	}

	public function capture_order_payment( $order_id, $amount = null ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new Transaction_Result(
				array(
					'verified' => false,
					'status'   => Transaction_Result::STATUS_FAILED,
					'message'  => __( 'Order not found.', 'oonak-armenian-payments' ),
				)
			);
		}

		$locked = $this->acquire_order_lock( $order->get_id() );
		try {
			$repo = \oonak_ap()->repository();
			$tx   = $repo->find_latest_charge_for_order( $order->get_id(), $this->descriptor->slug );
			if ( ! $tx ) {
				return new Transaction_Result(
					array(
						'verified' => false,
						'status'   => Transaction_Result::STATUS_FAILED,
						'message'  => __( 'No gateway transaction found for this order.', 'oonak-armenian-payments' ),
					)
				);
			}
			if ( Transaction_Result::STATUS_COMPLETED === $tx['status'] ) {
				return new Transaction_Result(
					array(
						'verified' => true,
						'status'   => Transaction_Result::STATUS_COMPLETED,
						'message'  => __( 'This order has already been captured.', 'oonak-armenian-payments' ),
					)
				);
			}
			if ( Transaction_Result::STATUS_AUTHORIZED !== $tx['status'] ) {
				return new Transaction_Result(
					array(
						'verified' => false,
						'status'   => Transaction_Result::STATUS_FAILED,
						'message'  => __( 'Only pre-authorized (held) transactions can be captured.', 'oonak-armenian-payments' ),
					)
				);
			}
			if ( null !== $amount && (float) $amount <= 0 ) {
				return new Transaction_Result(
					array(
						'verified' => false,
						'status'   => Transaction_Result::STATUS_FAILED,
						'message'  => __( 'Capture amount must be greater than zero.', 'oonak-armenian-payments' ),
					)
				);
			}

			$authorized_cap = (float) $tx['amount'];
			$capture_amount = ( null !== $amount ) ? round( (float) $amount, 2 ) : $authorized_cap;
			if ( $capture_amount > $authorized_cap + 0.01 ) {
				return new Transaction_Result(
					array(
						'verified' => false,
						'status'   => Transaction_Result::STATUS_FAILED,
						'message'  => __( 'Capture amount cannot exceed the authorized amount.', 'oonak-armenian-payments' ),
					)
				);
			}

			$result = $this->provider->capture( $tx, $capture_amount, $this->get_resolved_config() );
			$repo->insert(
				array(
					'order_id'         => $order->get_id(),
					'parent_id'        => (int) $tx['id'],
					'provider_slug'    => $this->descriptor->slug,
					'gateway_id'       => $this->id,
					'environment'      => $tx['environment'],
					'operation'        => 'capture',
					'trtype'           => $result->trtype,
					'gateway_order_id' => $tx['gateway_order_id'],
					'rrn'              => '' !== $result->rrn ? $result->rrn : $tx['rrn'],
					'int_ref'          => '' !== $result->int_ref ? $result->int_ref : $tx['int_ref'],
					'approval_code'    => $result->approval_code,
					'action_code'      => $result->action_code,
					'response_code'    => $result->response_code,
					'status'           => $result->status,
					'amount'           => $capture_amount,
					'captured_amount'  => Transaction_Result::STATUS_COMPLETED === $result->status ? $capture_amount : 0.0,
					'currency'         => $tx['currency'],
					'message'          => $result->message,
					'response_payload' => $result->raw,
				)
			);
			if ( $result->verified && Transaction_Result::STATUS_COMPLETED === $result->status ) {
				$repo->update(
					(int) $tx['id'],
					array(
						'status'          => Transaction_Result::STATUS_COMPLETED,
						'captured_amount' => $capture_amount,
					)
				);
				$this->persist_order_transaction_meta( $order, $result, 'completed' );
				$order->payment_complete( '' !== $result->get_primary_reference() ? $result->get_primary_reference() : (string) $tx['rrn'] );
				/* translators: 1: payment provider name, 2: captured amount, 3: currency code, 4: RRN reference. */
				$order->add_order_note( sprintf( __( '%1$s capture (Sales Completion) succeeded for %2$s %3$s. RRN: %4$s', 'oonak-armenian-payments' ), $this->descriptor->name, Currency::format_decimal( $capture_amount, 2 ), $tx['currency'], '' !== $result->rrn ? $result->rrn : (string) $tx['rrn'] ) );
				do_action( 'oonak_ap_payment_captured', $order, $result, $this->descriptor->slug );
			} else {
				/* translators: 1: payment provider name, 2: gateway error message. */
				$order->add_order_note( sprintf( __( '%1$s capture failed: %2$s', 'oonak-armenian-payments' ), $this->descriptor->name, $result->message ) );
			}
			return $result;
		} finally {
			if ( $locked ) {
				$this->release_order_lock( $order->get_id() );
			}
		}
	}

	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'oonak_ap_order_not_found', __( 'Order not found.', 'oonak-armenian-payments' ) );
		}

		$locked = $this->acquire_order_lock( $order->get_id() );
		try {
			$repo = \oonak_ap()->repository();
			$tx   = $repo->find_latest_charge_for_order( $order->get_id(), $this->descriptor->slug );
			if ( ! $tx ) {
				return new \WP_Error( 'oonak_ap_no_tx', __( 'No original gateway transaction found for this order.', 'oonak-armenian-payments' ) );
			}

			$refundable_states = array( Transaction_Result::STATUS_COMPLETED, Transaction_Result::STATUS_AUTHORIZED, 'partially_refunded' );
			if ( ! in_array( (string) $tx['status'], $refundable_states, true ) ) {
				return new \WP_Error( 'oonak_ap_not_refundable', __( 'This transaction is not in a refundable state.', 'oonak-armenian-payments' ) );
			}

			if ( null !== $amount && (float) $amount <= 0 ) {
				return new \WP_Error( 'oonak_ap_invalid_refund_amount', __( 'Refund amount must be greater than zero.', 'oonak-armenian-payments' ) );
			}

			$refundable_cap = ( (float) $tx['captured_amount'] > 0 ) ? (float) $tx['captured_amount'] : (float) $tx['amount'];
			$already_ref    = (float) $tx['refunded_amount'];
			$remaining_cap  = round( max( 0.0, $refundable_cap - $already_ref ), 2 );

			if ( $remaining_cap <= 0.0 ) {
				return new \WP_Error( 'oonak_ap_already_refunded', __( 'This transaction has already been fully refunded.', 'oonak-armenian-payments' ) );
			}

			if ( null === $amount ) {
				$refund_amount = $remaining_cap;
			} else {
				$refund_amount = round( (float) $amount, 2 );
				$order_curr    = strtoupper( (string) $order->get_currency() );
				$tx_curr       = strtoupper( (string) $tx['currency'] );
				$order_total   = (float) $order->get_total();

				// Convert proportional refund amount when order currency differs from settled gateway currency.
				if ( '' !== $tx_curr && '' !== $order_curr && $order_curr !== $tx_curr ) {
					if ( $order_total <= 0 ) {
						return new \WP_Error( 'oonak_ap_currency_refund_error', __( 'Cannot compute cross-currency refund amount.', 'oonak-armenian-payments' ) );
					}
					$refund_amount = round( ( $refund_amount / $order_total ) * $refundable_cap, 2 );
				}
			}

			if ( $refund_amount > $remaining_cap + 0.01 ) {
				return new \WP_Error(
					'oonak_ap_over_refund',
					sprintf(
						/* translators: 1: requested refund amount, 2: remaining refundable balance, 3: currency code. */
						__( 'Requested refund amount (%1$s %3$s) exceeds the remaining refundable balance (%2$s %3$s).', 'oonak-armenian-payments' ),
						Currency::format_decimal( $refund_amount, 2 ),
						Currency::format_decimal( $remaining_cap, 2 ),
						(string) $tx['currency']
					)
				);
			}

			// Clamp minor rounding overage within 0.01 to exact remaining cap.
			if ( $refund_amount > $remaining_cap ) {
				$refund_amount = $remaining_cap;
			}

			// Uncaptured pre-authorizations can only be voided in full via reversal/cancel; partial refunds require capture first.
			if ( Transaction_Result::STATUS_AUTHORIZED === (string) $tx['status'] && abs( $refund_amount - $refundable_cap ) > 0.01 ) {
				return new \WP_Error(
					'oonak_ap_preauth_partial_refund',
					__( 'Partial refunds are not supported on an uncaptured pre-authorization. Capture the desired amount or refund the full hold to reverse it.', 'oonak-armenian-payments' )
				);
			}

			$result = $this->provider->refund( $tx, $refund_amount, (string) $reason, $this->get_resolved_config() );
			$repo->insert(
				array(
					'order_id'         => $order->get_id(),
					'parent_id'        => (int) $tx['id'],
					'provider_slug'    => $this->descriptor->slug,
					'gateway_id'       => $this->id,
					'environment'      => $tx['environment'],
					'operation'        => 'refund',
					'trtype'           => $result->trtype,
					'gateway_order_id' => $tx['gateway_order_id'],
					'rrn'              => '' !== $result->rrn ? $result->rrn : $tx['rrn'],
					'int_ref'          => '' !== $result->int_ref ? $result->int_ref : $tx['int_ref'],
					'approval_code'    => $result->approval_code,
					'action_code'      => $result->action_code,
					'response_code'    => $result->response_code,
					'status'           => $result->status,
					'amount'           => $refund_amount,
					'refunded_amount'  => Transaction_Result::STATUS_REFUNDED === $result->status ? $refund_amount : 0.0,
					'currency'         => $tx['currency'],
					'message'          => $result->message,
					'response_payload' => $result->raw,
				)
			);
			if ( $result->verified && Transaction_Result::STATUS_REFUNDED === $result->status ) {
				$new_refunded = round( $already_ref + $refund_amount, 2 );
				$new_status   = ( $new_refunded >= $refundable_cap - 0.01 ) ? Transaction_Result::STATUS_REFUNDED : 'partially_refunded';
				$repo->update(
					(int) $tx['id'],
					array(
						'refunded_amount' => $new_refunded,
						'status'          => $new_status,
					)
				);
				$order->update_meta_data( '_oonak_ap_payment_state', $new_status );
				$order->save_meta_data();
				/* translators: 1: payment provider name, 2: refunded amount, 3: currency code, 4: RRN reference. */
				$order->add_order_note( sprintf( __( '%1$s refund/reversal succeeded for %2$s %3$s. RRN: %4$s', 'oonak-armenian-payments' ), $this->descriptor->name, Currency::format_decimal( $refund_amount, 2 ), $tx['currency'], '' !== $result->rrn ? $result->rrn : (string) $tx['rrn'] ) );
				do_action( 'oonak_ap_payment_refunded', $order, $result, $refund_amount, $this->descriptor->slug );
				return true;
			}
			/* translators: 1: payment provider name, 2: gateway error message. */
			$order->add_order_note( sprintf( __( '%1$s refund/reversal failed: %2$s', 'oonak-armenian-payments' ), $this->descriptor->name, $result->message ) );
			return new \WP_Error( 'oonak_ap_refund_failed', $result->message );
		} finally {
			if ( $locked ) {
				$this->release_order_lock( $order->get_id() );
			}
		}
	}

	protected function persist_order_transaction_meta( $order, Transaction_Result $result, $state ) {
		$order->update_meta_data( '_oonak_ap_payment_state', $state );
		if ( '' !== $result->rrn ) {
			$order->update_meta_data( '_oonak_ap_rrn', $result->rrn ); }
		if ( '' !== $result->int_ref ) {
			$order->update_meta_data( '_oonak_ap_int_ref', $result->int_ref ); }
		if ( '' !== $result->approval_code ) {
			$order->update_meta_data( '_oonak_ap_approval_code', $result->approval_code ); }
		if ( '' !== $result->card_masked ) {
			$order->update_meta_data( '_oonak_ap_card_masked', $result->card_masked ); }
		$order->save_meta_data();
	}

	protected function read_incoming_request_data() {
		$data = array();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- External bank/wallet callbacks and return URLs are authenticated cryptographically by each provider or signed return token.
		if ( ! empty( $_GET ) && is_array( $_GET ) ) {
			$sanitized_get = map_deep( wp_unslash( $_GET ), 'sanitize_text_field' );
			if ( is_array( $sanitized_get ) ) {
				foreach ( $sanitized_get as $k => $v ) {
					if ( is_scalar( $v ) ) {
						$clean_key = sanitize_text_field( (string) $k );
						if ( '' !== $clean_key ) {
							$data[ $clean_key ] = sanitize_text_field( (string) $v );
						}
					}
				}
			}
		}
		if ( ! empty( $_POST ) && is_array( $_POST ) ) {
			$sanitized_post = map_deep( wp_unslash( $_POST ), 'sanitize_text_field' );
			if ( is_array( $sanitized_post ) ) {
				foreach ( $sanitized_post as $k => $v ) {
					if ( is_scalar( $v ) ) {
						$clean_key = sanitize_text_field( (string) $k );
						if ( '' !== $clean_key ) {
							$data[ $clean_key ] = sanitize_text_field( (string) $v );
						}
					}
				}
			}
		}
		$content_type = isset( $_SERVER['CONTENT_TYPE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['CONTENT_TYPE'] ) ) ) : '';
		if ( false !== strpos( $content_type, 'application/json' ) ) {
			$raw_body = (string) file_get_contents( 'php://input', false, null, 0, 65536 );
			if ( '' !== trim( $raw_body ) ) {
				$decoded = json_decode( $raw_body, true );
				if ( is_array( $decoded ) ) {
					foreach ( $decoded as $k => $v ) {
						if ( is_scalar( $v ) ) {
							$clean_key = sanitize_text_field( (string) $k );
							if ( '' !== $clean_key ) {
								$data[ $clean_key ] = sanitize_text_field( (string) $v );
							}
						}
					}
					if ( isset( $decoded['data'] ) && is_array( $decoded['data'] ) ) {
						foreach ( $decoded['data'] as $k => $v ) {
							if ( is_scalar( $v ) ) {
								$clean_key = sanitize_text_field( (string) $k );
								if ( '' !== $clean_key && ! isset( $data[ $clean_key ] ) ) {
									$data[ $clean_key ] = sanitize_text_field( (string) $v );
								}
							}
						}
						if ( isset( $decoded['data']['order'] ) && is_array( $decoded['data']['order'] ) ) {
							foreach ( $decoded['data']['order'] as $k => $v ) {
								if ( is_scalar( $v ) ) {
									$clean_key = sanitize_text_field( (string) $k );
									if ( '' !== $clean_key && ! isset( $data[ $clean_key ] ) ) {
										$data[ $clean_key ] = sanitize_text_field( (string) $v );
									}
								}
							}
						}
					}
				}
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
		return $data;
	}

	protected function acquire_order_lock( $order_id ) {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
			return false;
		}

		$lock_name = 'oonak_ap_ord_' . absint( $order_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic MySQL advisory lock for payment concurrency.
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $lock_name, 10 ) );

		return '1' === (string) $acquired;
	}

	protected function release_order_lock( $order_id ) {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
			return;
		}

		$lock_name = 'oonak_ap_ord_' . absint( $order_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release MySQL advisory lock.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock_name ) );
	}

	protected function collect_3ds_metadata( $order ) {
		$extra = array(
			'billAddrCity'     => $order->get_billing_city(),
			'billAddrCountry'  => $order->get_billing_country(),
			'billAddrLine1'    => $order->get_billing_address_1(),
			'billAddrLine2'    => $order->get_billing_address_2(),
			'billAddrPostCode' => $order->get_billing_postcode(),
			'billAddrState'    => $order->get_billing_state(),
			'shipAddrCity'     => $order->get_shipping_city(),
			'shipAddrCountry'  => $order->get_shipping_country(),
			'shipAddrLine1'    => $order->get_shipping_address_1(),
			'shipAddrLine2'    => $order->get_shipping_address_2(),
			'shipAddrPostCode' => $order->get_shipping_postcode(),
			'shipAddrState'    => $order->get_shipping_state(),
		);
		if ( ! empty( $_SERVER['HTTP_USER_AGENT'] ) ) {
			$extra['browserUserAgent'] = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ); }
		if ( ! empty( $_SERVER['HTTP_ACCEPT'] ) ) {
			$extra['browserAcceptHeader'] = sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ); }
		if ( class_exists( 'WC_Geolocation' ) ) {
			$extra['browserIP'] = \WC_Geolocation::get_ip_address();
		} elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$extra['browserIP'] = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ); }
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called inside WC_Checkout::process_checkout() after WooCommerce verifies the checkout nonce.
		$raw_3ds = isset( $_POST['oonak_ap_3ds'] ) && is_string( $_POST['oonak_ap_3ds'] ) ? sanitize_text_field( wp_unslash( $_POST['oonak_ap_3ds'] ) ) : '';
		if ( '' !== $raw_3ds ) {
			$decoded = json_decode( $raw_3ds, true );
			if ( is_array( $decoded ) ) {
				foreach ( array( 'browserLanguage', 'browserColorDepth', 'browserScreenHeight', 'browserScreenWidth', 'browserTZ', 'browserJavaEnabled', 'browserJavascriptEnabled' ) as $k ) {
					if ( isset( $decoded[ $k ] ) ) {
						$extra[ $k ] = is_bool( $decoded[ $k ] ) ? $decoded[ $k ] : sanitize_text_field( (string) $decoded[ $k ] );
					}
				}
			}
		}
		return array_filter(
			$extra,
			static function ( $v ) {
				return '' !== $v && null !== $v;
			}
		);
	}

	protected function detect_customer_language() {
		$short = strtolower( substr( (string) ( function_exists( 'determine_locale' ) ? determine_locale() : get_locale() ), 0, 2 ) );
		if ( in_array( $short, array( 'hy', 'am' ), true ) ) {
			return 'hy'; }
		if ( 'ru' === $short ) {
			return 'ru'; }
		return 'en';
	}

	protected function form_transient_key( $order_id ) {
		return 'oonak_ap_form_' . $this->descriptor->slug . '_' . (int) $order_id; }
}
