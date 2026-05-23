<?php
/**
 * Order data extractor.
 *
 * Extracts standardized order data from WooCommerce orders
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
 * Class Order_Data
 */
class Order_Data {

	/**
	 * Settings instance.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Plugin settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Get standardized order data for Zaraz ecommerce events.
	 *
	 * @param int|\WC_Order $order Order ID or object.
	 * @return array Zaraz-compatible order data.
	 */
	public function get_order_data( $order ) {
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order instanceof \WC_Order ) {
			return array();
		}

		$total    = (float) str_replace( ',', '', $order->get_total() );
		$shipping = (float) str_replace( ',', '', $order->get_shipping_total() );
		$tax      = (float) str_replace( ',', '', $order->get_total_tax() );
		$discount = (float) str_replace( ',', '', $order->get_total_discount() );
		$revenue  = $total - $shipping - $tax;

		$data = array(
			'order_id'     => (string) $order->get_id(),
			'checkout_id'  => (string) $order->get_id(),
			'affiliation'  => $this->settings->get_affiliation(),
			'total'        => $total,
			'revenue'      => $revenue,
			'shipping'     => $shipping,
			'tax'          => $tax,
			'discount'     => $discount,
			'coupon'       => $this->get_coupon_string( $order ),
			'currency'     => $order->get_currency(),
			'payment_type' => $order->get_payment_method_title(),
			'value'        => $total,
			'products'     => $this->get_order_items( $order ),
		);

		// Remove empty values.
		$data = array_filter( $data, function ( $v ) {
			if ( is_array( $v ) ) {
				return ! empty( $v );
			}
			return '' !== $v && null !== $v;
		} );

		/**
		 * Filter the order data before it's sent to Zaraz.
		 *
		 * @param array     $data  Order data array.
		 * @param \WC_Order $order WooCommerce order object.
		 */
		return apply_filters( 'zaraz_wc_bridge_order_data', $data, $order );
	}

	/**
	 * Get all order line items as Zaraz product arrays.
	 *
	 * @param \WC_Order $order Order object.
	 * @return array
	 */
	private function get_order_items( $order ) {
		$items    = array();
		$position = 1;

		foreach ( $order->get_items() as $item ) {
			/** @var \WC_Order_Item_Product $item */
			$product = $item->get_product();

			if ( ! $product ) {
				continue;
			}

			$parent  = null;
			$variant = '';

			if ( $product->is_type( 'variation' ) ) {
				$parent  = wc_get_product( $product->get_parent_id() );
				$variant = $this->get_item_variant( $item );
			}

			$source = $parent ? $parent : $product;

			$item_data = array(
				'id'         => (string) $source->get_id(),
				'product_id' => (string) $source->get_id(),
				'sku'        => $product->get_sku() ? $product->get_sku() : (string) $product->get_id(),
				'name'       => $item->get_name(),
				'category'   => $this->get_product_category( $source ),
				'price'      => (float) ( str_replace( ',', '', $item->get_total() ) / max( $item->get_quantity(), 1 ) ),
				'quantity'   => (int) $item->get_quantity(),
				'position'   => $position,
			);

			if ( ! empty( $variant ) ) {
				$item_data['variant'] = $variant;
			}

			// Get brand if available.
			$brand = $this->get_product_brand( $source );
			if ( ! empty( $brand ) ) {
				$item_data['brand'] = $brand;
			}

			// Item-level coupon.
			$coupon = $this->get_item_coupon( $item, $order );
			if ( ! empty( $coupon ) ) {
				$item_data['coupon'] = $coupon;
			}

			$items[] = array_filter( $item_data, function ( $v ) {
				return '' !== $v && null !== $v;
			} );

			$position++;
		}

		return $items;
	}

	/**
	 * Get coupon codes as comma-separated string.
	 *
	 * @param \WC_Order $order Order object.
	 * @return string
	 */
	private function get_coupon_string( $order ) {
		$coupons = $order->get_coupon_codes();
		return ! empty( $coupons ) ? implode( ', ', $coupons ) : '';
	}

	/**
	 * Get variant string from order item meta.
	 *
	 * @param \WC_Order_Item_Product $item Order item.
	 * @return string
	 */
	private function get_item_variant( $item ) {
		$meta  = $item->get_meta_data();
		$parts = array();

		foreach ( $meta as $meta_item ) {
			$key = $meta_item->key;
			// Skip internal meta.
			if ( 0 === strpos( $key, '_' ) ) {
				continue;
			}
			// Check if it's a product attribute.
			if ( taxonomy_exists( $key ) || 0 === strpos( $key, 'pa_' ) ) {
				$label   = wc_attribute_label( str_replace( 'pa_', '', $key ) );
				$parts[] = $label . ': ' . $meta_item->value;
			}
		}

		return implode( ', ', $parts );
	}

	/**
	 * Get primary category for a product.
	 *
	 * @param \WC_Product $product Product object.
	 * @return string
	 */
	private function get_product_category( $product ) {
		$categories = get_the_terms( $product->get_id(), 'product_cat' );

		if ( empty( $categories ) || is_wp_error( $categories ) ) {
			return '';
		}

		foreach ( $categories as $cat ) {
			if ( 'uncategorized' !== $cat->slug ) {
				return $cat->name;
			}
		}

		return $categories[0]->name;
	}

	/**
	 * Get brand from configured taxonomy.
	 *
	 * @param \WC_Product $product Product object.
	 * @return string
	 */
	private function get_product_brand( $product ) {
		$taxonomy = $this->settings->get( 'brand_taxonomy', 'pa_brand' );

		if ( empty( $taxonomy ) || ! taxonomy_exists( $taxonomy ) ) {
			return '';
		}

		$terms = get_the_terms( $product->get_id(), $taxonomy );

		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return '';
		}

		return $terms[0]->name;
	}

	/**
	 * Try to get a coupon code that applies to a specific item.
	 *
	 * @param \WC_Order_Item_Product $item  Order item.
	 * @param \WC_Order              $order Order object.
	 * @return string
	 */
	private function get_item_coupon( $item, $order ) {
		foreach ( $order->get_items( 'coupon' ) as $coupon_item ) {
			/** @var \WC_Order_Item_Coupon $coupon_item */
			$coupon = new \WC_Coupon( $coupon_item->get_code() );

			// Check if coupon applies to this product.
			$product_ids = $coupon->get_product_ids();
			if ( ! empty( $product_ids ) && in_array( $item->get_product_id(), $product_ids, true ) ) {
				return $coupon_item->get_code();
			}
		}

		return '';
	}

	/**
	 * Get refund data for an order.
	 *
	 * @param int|\WC_Order $order     Order ID or object.
	 * @param int           $refund_id Optional specific refund ID.
	 * @return array
	 */
	public function get_refund_data( $order, $refund_id = 0 ) {
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( $order );
		}

		if ( ! $order instanceof \WC_Order ) {
			return array();
		}

		$data = array(
			'order_id' => (string) $order->get_id(),
			'currency' => $order->get_currency(),
		);

		if ( $refund_id ) {
			$refund = wc_get_order( $refund_id );
			if ( $refund ) {
				$data['total'] = abs( (float) str_replace( ',', '', $refund->get_total() ) );
			}
		} else {
			$data['total'] = (float) str_replace( ',', '', $order->get_total_refunded() );
		}

		return $data;
	}
}
