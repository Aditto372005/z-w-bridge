<?php
/**
 * Cart data extractor.
 *
 * Extracts standardized cart data from WooCommerce cart
 * in the Zaraz ecommerce parameter schema.
 *
 * @package ZarazBridge
 */

namespace ZarazBridge;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Cart_Data
 */
class Cart_Data {

	/**
	 * Settings instance.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Product_Data instance.
	 *
	 * @var Product_Data
	 */
	private $product_data;

	/**
	 * Constructor.
	 *
	 * @param Settings     $settings     Plugin settings.
	 * @param Product_Data $product_data Product data extractor.
	 */
	public function __construct( Settings $settings, Product_Data $product_data ) {
		$this->settings     = $settings;
		$this->product_data = $product_data;
	}

	/**
	 * Get standardized cart data for Zaraz ecommerce events.
	 *
	 * @return array Zaraz-compatible cart data.
	 */
	public function get_cart_data() {
		$cart = WC()->cart;

		if ( ! $cart || $cart->is_empty() ) {
			return array();
		}

		$data = array(
			'currency' => $this->settings->get_currency(),
			'value'    => (float) str_replace( ',', '', $cart->get_cart_contents_total() ),
			'total'    => (float) str_replace( ',', '', $cart->get_total( 'edit' ) ),
			'shipping' => (float) str_replace( ',', '', $cart->get_shipping_total() ),
			'tax'      => (float) str_replace( ',', '', $cart->get_cart_contents_tax() ),
			'discount' => (float) str_replace( ',', '', $cart->get_discount_total() ),
			'coupon'   => $this->get_cart_coupons(),
			'products' => $this->get_cart_items(),
		);

		// Remove empty values.
		$data = array_filter( $data, function ( $v ) {
			if ( is_array( $v ) ) {
				return ! empty( $v );
			}
			return '' !== $v && null !== $v && 0.0 !== $v;
		} );

		// Always keep currency and products.
		$data['currency'] = $this->settings->get_currency();
		if ( ! isset( $data['products'] ) ) {
			$data['products'] = array();
		}

		/**
		 * Filter the cart data before it's sent to Zaraz.
		 *
		 * @param array $data Cart data array.
		 */
		return apply_filters( 'zaraz_wc_bridge_cart_data', $data );
	}

	/**
	 * Get checkout data (cart data + checkout-specific fields).
	 *
	 * @return array
	 */
	public function get_checkout_data() {
		$data = $this->get_cart_data();

		$data['checkout_id'] = $this->generate_checkout_id();
		$data['step']        = 1;
		$data['affiliation'] = $this->settings->get_affiliation();

		return $data;
	}

	/**
	 * Get all cart items as Zaraz product arrays.
	 *
	 * @return array
	 */
	private function get_cart_items() {
		$cart     = WC()->cart;
		$items    = array();
		$position = 1;

		foreach ( $cart->get_cart() as $cart_key => $cart_item ) {
			$item_data = $this->product_data->get_product_data_from_cart_item( $cart_item, $position, false );

			if ( ! empty( $item_data ) ) {
				$items[] = $item_data;
				$position++;
			}
		}

		return $items;
	}

	/**
	 * Get a single cart item data by cart key.
	 *
	 * @param string $cart_key Cart item key.
	 * @return array
	 */
	public function get_cart_item_data( $cart_key ) {
		$cart      = WC()->cart;
		$cart_item = $cart->get_cart_item( $cart_key );

		if ( empty( $cart_item ) ) {
			return array();
		}

		return $this->product_data->get_product_data_from_cart_item( $cart_item, 0, true );
	}

	/**
	 * Get applied coupon codes as comma-separated string.
	 *
	 * @return string
	 */
	private function get_cart_coupons() {
		$cart    = WC()->cart;
		$coupons = $cart->get_applied_coupons();

		return ! empty( $coupons ) ? implode( ', ', $coupons ) : '';
	}

	/**
	 * Generate a unique checkout ID for session tracking.
	 *
	 * @return string
	 */
	private function generate_checkout_id() {
		$session = WC()->session;

		if ( $session ) {
			$checkout_id = $session->get( 'zaraz_checkout_id' );

			if ( empty( $checkout_id ) ) {
				$checkout_id = wp_generate_uuid4();
				$session->set( 'zaraz_checkout_id', $checkout_id );
			}

			return $checkout_id;
		}

		return wp_generate_uuid4();
	}

	/**
	 * Clear the stored checkout ID (after order completion).
	 */
	public function clear_checkout_id() {
		$session = WC()->session;

		if ( $session ) {
			$session->set( 'zaraz_checkout_id', null );
		}
	}
}
