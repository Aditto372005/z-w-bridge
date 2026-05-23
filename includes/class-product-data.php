<?php
/**
 * Product data extractor.
 *
 * Extracts standardized product data from WooCommerce products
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
 * Class Product_Data
 */
class Product_Data {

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
	 * Get standardized product data for Zaraz ecommerce events.
	 *
	 * @param \WC_Product|int $product                 Product object or ID.
	 * @param int             $quantity                Quantity (default 1).
	 * @param int             $position                Position in list (default 0).
	 * @param array           $extra                   Additional data to merge.
	 * @param bool            $include_nested_products Whether to include self-contained products array.
	 * @return array Zaraz-compatible product data.
	 */
	public function get_product_data( $product, $quantity = 1, $position = 0, $extra = array(), $include_nested_products = true ) {
		if ( is_numeric( $product ) ) {
			$product = wc_get_product( $product );
		}

		if ( ! $product instanceof \WC_Product ) {
			return array();
		}

		$parent  = null;
		$variant = '';

		// Handle variable product variations.
		if ( $product->is_type( 'variation' ) ) {
			$parent    = wc_get_product( $product->get_parent_id() );
			$variant   = $this->get_variant_string( $product );
		}

		$source = $parent ? $parent : $product;

		$data = array(
			'id'         => (string) $source->get_id(),
			'product_id' => (string) $source->get_id(),
			'sku'        => $this->get_sku( $product, $source ),
			'name'       => $source->get_name(),
			'category'   => $this->get_primary_category( $source ),
			'brand'      => $this->get_brand( $source ),
			'variant'    => $variant,
			'price'      => $this->get_numeric_price( $product ),
			'quantity'   => (int) $quantity,
			'currency'   => $this->settings->get_currency(),
			'value'      => $this->get_numeric_price( $product ) * (int) $quantity,
		);

		// Add position if provided.
		if ( $position > 0 ) {
			$data['position'] = (int) $position;
		}

		// Merge any extra data.
		if ( ! empty( $extra ) ) {
			$data = array_merge( $data, $extra );
		}

		// Remove empty values to keep payloads clean.
		$data = array_filter( $data, function ( $v ) {
			return '' !== $v && null !== $v;
		} );

		// Add a self-contained products array containing the single item.
		// This guarantees that if a tool (like Facebook CAPI) maps 'products' for AddToCart/ViewContent, it maps correctly.
		if ( $include_nested_products ) {
			$data['products'] = array(
				array_filter( array(
					'id'         => isset( $data['id'] ) ? (string) $data['id'] : '',
					'product_id' => isset( $data['product_id'] ) ? (string) $data['product_id'] : '',
					'sku'        => isset( $data['sku'] ) ? (string) $data['sku'] : '',
					'name'       => isset( $data['name'] ) ? (string) $data['name'] : '',
					'price'      => isset( $data['price'] ) ? (float) $data['price'] : 0.0,
					'quantity'   => isset( $data['quantity'] ) ? (int) $data['quantity'] : 1,
				) )
			);
		}

		/**
		 * Filter the product data before it's sent to Zaraz.
		 *
		 * @param array       $data    Product data array.
		 * @param \WC_Product $product WooCommerce product object.
		 * @param int         $quantity Quantity.
		 * @param int         $position Position in list.
		 */
		return apply_filters( 'zaraz_wc_bridge_product_data', $data, $product, $quantity, $position );
	}

	/**
	 * Get product data from a cart item array.
	 *
	 * @param array $cart_item               WooCommerce cart item.
	 * @param int   $position                Position in cart.
	 * @param bool  $include_nested_products Whether to include self-contained products array.
	 * @return array
	 */
	public function get_product_data_from_cart_item( $cart_item, $position = 0, $include_nested_products = false ) {
		$product_id = ! empty( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : $cart_item['product_id'];
		$product    = wc_get_product( $product_id );
		$quantity   = isset( $cart_item['quantity'] ) ? $cart_item['quantity'] : 1;

		$extra = array();

		// Add variation attributes if present.
		if ( ! empty( $cart_item['variation'] ) && is_array( $cart_item['variation'] ) ) {
			$variant_parts = array();
			foreach ( $cart_item['variation'] as $attr => $val ) {
				if ( ! empty( $val ) ) {
					$attr_label      = str_replace( 'attribute_', '', $attr );
					$attr_label      = str_replace( 'pa_', '', $attr_label );
					$variant_parts[] = ucfirst( $attr_label ) . ': ' . $val;
				}
			}
			if ( ! empty( $variant_parts ) ) {
				$extra['variant'] = implode( ', ', $variant_parts );
			}
		}

		return $this->get_product_data( $product, $quantity, $position, $extra, $include_nested_products );
	}

	/**
	 * Get SKU with fallback to parent product.
	 *
	 * @param \WC_Product $product Product.
	 * @param \WC_Product $source  Source/parent product.
	 * @return string
	 */
	private function get_sku( $product, $source ) {
		$sku = $product->get_sku();
		if ( empty( $sku ) && $source !== $product ) {
			$sku = $source->get_sku();
		}
		if ( empty( $sku ) ) {
			$sku = (string) $product->get_id();
		}
		return $sku;
	}

	/**
	 * Get the primary product category name.
	 *
	 * @param \WC_Product $product Product object.
	 * @return string
	 */
	private function get_primary_category( $product ) {
		$categories = get_the_terms( $product->get_id(), 'product_cat' );

		if ( empty( $categories ) || is_wp_error( $categories ) ) {
			return '';
		}

		// Use the first category, or try to find one that isn't "Uncategorized".
		$primary = '';
		foreach ( $categories as $cat ) {
			if ( 'uncategorized' !== $cat->slug ) {
				$primary = $cat->name;
				break;
			}
		}

		if ( empty( $primary ) ) {
			$primary = $categories[0]->name;
		}

		return $primary;
	}

	/**
	 * Get the full category hierarchy path.
	 *
	 * @param \WC_Product $product Product object.
	 * @return string Category path like "Clothing/T-shirts/V-neck".
	 */
	public function get_category_path( $product ) {
		$categories = get_the_terms( $product->get_id(), 'product_cat' );

		if ( empty( $categories ) || is_wp_error( $categories ) ) {
			return '';
		}

		// Find the deepest category.
		$deepest   = null;
		$max_depth = -1;

		foreach ( $categories as $cat ) {
			$ancestors = get_ancestors( $cat->term_id, 'product_cat' );
			$depth     = count( $ancestors );
			if ( $depth > $max_depth ) {
				$max_depth = $depth;
				$deepest   = $cat;
			}
		}

		if ( ! $deepest ) {
			return $categories[0]->name;
		}

		// Build path from root to deepest.
		$ancestors = get_ancestors( $deepest->term_id, 'product_cat' );
		$ancestors = array_reverse( $ancestors );
		$path      = array();

		foreach ( $ancestors as $ancestor_id ) {
			$ancestor = get_term( $ancestor_id, 'product_cat' );
			if ( $ancestor && ! is_wp_error( $ancestor ) ) {
				$path[] = $ancestor->name;
			}
		}

		$path[] = $deepest->name;

		return implode( '/', $path );
	}

	/**
	 * Get brand from configured taxonomy.
	 *
	 * @param \WC_Product $product Product object.
	 * @return string
	 */
	private function get_brand( $product ) {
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
	 * Get variant string for a variation product.
	 *
	 * @param \WC_Product $variation Variation product.
	 * @return string
	 */
	private function get_variant_string( $variation ) {
		if ( ! $variation->is_type( 'variation' ) ) {
			return '';
		}

		$attributes = $variation->get_attributes();
		$parts      = array();

		foreach ( $attributes as $attr => $value ) {
			if ( ! empty( $value ) ) {
				$attr_label = wc_attribute_label( $attr, $variation );
				$parts[]    = $attr_label . ': ' . $value;
			}
		}

		return implode( ', ', $parts );
	}

	/**
	 * Get numeric price value (float).
	 *
	 * @param \WC_Product $product Product object.
	 * @return float
	 */
	private function get_numeric_price( $product ) {
		$price = $product->get_price();
		if ( is_string( $price ) ) {
			$price = str_replace( ',', '', $price );
		}
		return $price ? (float) $price : 0.0;
	}

	/**
	 * Get product data for a list of products (e.g., shop page).
	 *
	 * @param \WC_Product[] $products Array of product objects.
	 * @return array Array of product data arrays.
	 */
	public function get_product_list_data( $products ) {
		$list = array();
		$pos  = 1;

		foreach ( $products as $product ) {
			if ( is_numeric( $product ) ) {
				$product = wc_get_product( $product );
			}
			if ( $product ) {
				$list[] = $this->get_product_data( $product, 1, $pos, array(), false );
				$pos++;
			}
		}

		return $list;
	}
}
