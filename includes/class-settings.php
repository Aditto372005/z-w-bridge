<?php
/**
 * Settings management.
 *
 * Wraps the WordPress Options API for plugin configuration.
 *
 * @package ZarazBridge
 */

namespace ZarazBridge;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Settings
 */
class Settings {

	/**
	 * Option key in wp_options.
	 */
	const OPTION_KEY = 'zaraz_wc_bridge_settings';

	/**
	 * Cached settings array.
	 *
	 * @var array
	 */
	private $settings;

	/**
	 * All supported Zaraz ecommerce events.
	 *
	 * @var array
	 */
	const EVENTS = array(
		'product_viewed'           => 'Product Viewed',
		'product_list_viewed'      => 'Product List Viewed',
		'products_searched'        => 'Products Searched',
		'product_clicked'          => 'Product Clicked',
		'product_added'            => 'Product Added',
		'product_added_to_wishlist'=> 'Product Added to Wishlist',
		'product_removed'          => 'Product Removed',
		'cart_viewed'              => 'Cart Viewed',
		'checkout_started'         => 'Checkout Started',
		'checkout_step_viewed'     => 'Checkout Step Viewed',
		'checkout_step_completed'  => 'Checkout Step Completed',
		'payment_info_entered'     => 'Payment Info Entered',
		'shipping_info_entered'    => 'Shipping Info Entered',
		'order_completed'          => 'Order Completed',
		'order_updated'            => 'Order Updated',
		'order_refunded'           => 'Order Refunded',
		'order_cancelled'          => 'Order Cancelled',
		'coupon_applied'           => 'Coupon Applied',
		'coupon_removed'           => 'Coupon Removed',
	);

	/**
	 * Transport mode options.
	 *
	 * @var array
	 */
	const TRANSPORT_MODES = array(
		'zaraz_ecommerce' => 'zaraz.ecommerce() — Native Zaraz E-commerce API (Recommended)',
		'datalayer'       => 'dataLayer.push() — Zaraz DataLayer Compatibility',
		'zaraz_track'     => 'zaraz.track() — Custom Event Tracking',
	);

	/**
	 * Loading strategy options.
	 *
	 * @var array
	 */
	const LOADING_STRATEGIES = array(
		'before_interactive' => 'Before Interactive — Loads before any other scripts',
		'after_interactive'  => 'After Interactive — Loads with page scripts (deferred)',
		'lazy_onload'        => 'Lazy Onload — Loads after page load',
	);

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->settings = wp_parse_args(
			get_option( self::OPTION_KEY, array() ),
			self::get_defaults()
		);
	}

	/**
	 * Get default settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		$defaults = array(
			'zaraz_script_url'      => '/cdn-cgi/zaraz/i.js',
			'loading_strategy'      => 'before_interactive',
			'transport_mode'        => 'zaraz_ecommerce',
			'enable_debug'          => false,
			'enable_test_mode'      => false,
			'enable_cartflows'      => false,
			'enable_spa_support'    => false,
			'enable_dedup'          => true,
			'enable_consent_mode'   => false,
			'brand_taxonomy'        => 'pa_brand',
			'store_affiliation'     => '',
			'enabled_events'        => array_keys( self::EVENTS ),
			'enable_s2s'            => false,
			'zaraz_s2s_path'        => '/zaraz/api',
			'enabled_s2s_events'    => array( 'product_added', 'order_completed', 'product_removed', 'coupon_applied', 'coupon_removed', 'order_refunded', 'order_cancelled', 'order_updated' ),
			'enable_s2s_dedup'      => true,
		);

		return $defaults;
	}

	/**
	 * Get a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Optional default value.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		if ( isset( $this->settings[ $key ] ) ) {
			return $this->settings[ $key ];
		}

		$defaults = self::get_defaults();
		if ( null !== $default ) {
			return $default;
		}

		return isset( $defaults[ $key ] ) ? $defaults[ $key ] : null;
	}

	/**
	 * Get all settings.
	 *
	 * @return array
	 */
	public function get_all() {
		return $this->settings;
	}

	/**
	 * Update a single setting.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Setting value.
	 * @return bool
	 */
	public function set( $key, $value ) {
		$this->settings[ $key ] = $value;
		return update_option( self::OPTION_KEY, $this->settings );
	}

	/**
	 * Update multiple settings at once.
	 *
	 * @param array $values Key-value pairs.
	 * @return bool
	 */
	public function update( $values ) {
		$this->settings = wp_parse_args( $values, $this->settings );
		return update_option( self::OPTION_KEY, $this->settings );
	}

	/**
	 * Check if a specific event is enabled.
	 *
	 * @param string $event_key Event key (e.g., 'product_viewed').
	 * @return bool
	 */
	public function is_event_enabled( $event_key ) {
		$enabled = $this->get( 'enabled_events', array() );
		return in_array( $event_key, $enabled, true );
	}

	/**
	 * Check if a specific event is enabled for S2S tracking.
	 *
	 * @param string $event_key Event key (e.g., 'product_added').
	 * @return bool
	 */
	public function is_s2s_event_enabled( $event_key ) {
		if ( ! $this->get( 'enable_s2s', false ) ) {
			return false;
		}
		$enabled = $this->get( 'enabled_s2s_events', array() );
		return in_array( $event_key, $enabled, true );
	}

	/**
	 * Get the Zaraz event name for a given event key.
	 *
	 * @param string $event_key Event key.
	 * @return string|null
	 */
	public function get_event_name( $event_key ) {
		return isset( self::EVENTS[ $event_key ] ) ? self::EVENTS[ $event_key ] : null;
	}

	/**
	 * Get the store affiliation string.
	 *
	 * @return string
	 */
	public function get_affiliation() {
		$affiliation = $this->get( 'store_affiliation' );
		if ( empty( $affiliation ) ) {
			$affiliation = get_bloginfo( 'name' );
		}
		return $affiliation;
	}

	/**
	 * Get the store currency.
	 *
	 * @return string
	 */
	public function get_currency() {
		return get_woocommerce_currency();
	}

	/**
	 * Check if debug mode is active.
	 *
	 * @return bool
	 */
	public function is_debug() {
		return (bool) $this->get( 'enable_debug' );
	}

	/**
	 * Check if test mode is active.
	 *
	 * @return bool
	 */
	public function is_test_mode() {
		return (bool) $this->get( 'enable_test_mode' );
	}

	/**
	 * Get the transport mode.
	 *
	 * @return string
	 */
	public function get_transport_mode() {
		return $this->get( 'transport_mode', 'zaraz_ecommerce' );
	}

	/**
	 * Get the Zaraz script URL.
	 *
	 * @return string
	 */
	public function get_zaraz_script_url() {
		$url = $this->get( 'zaraz_script_url', '' );

		/**
		 * Filter the Zaraz initialization script URL.
		 *
		 * @param string $url The configured Zaraz script URL.
		 */
		return apply_filters( 'zaraz_wc_bridge_script_url', $url );
	}

	/**
	 * Get the loading strategy for the Zaraz script.
	 *
	 * @return string
	 */
	public function get_loading_strategy() {
		return $this->get( 'loading_strategy', 'before_interactive' );
	}
}
