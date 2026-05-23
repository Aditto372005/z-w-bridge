<?php
/**
 * Event Dispatcher.
 *
 * Hooks into WooCommerce lifecycle to inject Zaraz ecommerce event data
 * into the frontend via wp_localize_script().
 *
 * @package ZarazBridge
 */

namespace ZarazBridge;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Event_Dispatcher
 */
class Event_Dispatcher {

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
	 * Order_Data instance.
	 *
	 * @var Order_Data
	 */
	private $order_data;

	/**
	 * Cart_Data instance.
	 *
	 * @var Cart_Data
	 */
	private $cart_data;

	/**
	 * User_Data instance.
	 *
	 * @var User_Data
	 */
	private $user_data;

	/**
	 * Deduplication instance.
	 *
	 * @var Deduplication
	 */
	private $dedup;

	/**
	 * Consent instance.
	 *
	 * @var Consent
	 */
	private $consent;

	/**
	 * Queued events to be fired on page load.
	 *
	 * @var array
	 */
	private $queued_events = array();

	/**
	 * Constructor.
	 *
	 * @param Settings      $settings     Plugin settings.
	 * @param Product_Data  $product_data Product data extractor.
	 * @param Order_Data    $order_data   Order data extractor.
	 * @param Cart_Data     $cart_data    Cart data extractor.
	 * @param User_Data     $user_data    User data extractor.
	 * @param Deduplication $dedup        Deduplication handler.
	 * @param Consent       $consent      Consent handler.
	 */
	public function __construct(
		Settings $settings,
		Product_Data $product_data,
		Order_Data $order_data,
		Cart_Data $cart_data,
		User_Data $user_data,
		Deduplication $dedup,
		Consent $consent
	) {
		$this->settings     = $settings;
		$this->product_data = $product_data;
		$this->order_data   = $order_data;
		$this->cart_data    = $cart_data;
		$this->user_data    = $user_data;
		$this->dedup        = $dedup;
		$this->consent      = $consent;

		$this->init_hooks();
	}

	/**
	 * Register all WordPress/WooCommerce hooks.
	 */
	private function init_hooks() {
		// Only run on frontend.
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		// Enqueue scripts.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ), 5 );

		// Zaraz initialization script injection.
		add_action( 'wp_head', array( $this, 'inject_zaraz_script' ), 1 );

		// Inject global user data via zaraz.set() in wp_head.
		add_action( 'wp_head', array( $this, 'inject_user_data_globally' ), 5 );

		// Product page events — only on actual single product pages.
		add_action( 'woocommerce_after_single_product', array( $this, 'track_product_viewed' ) );

		// Product list events (shop, category, archive).
		add_action( 'woocommerce_after_shop_loop', array( $this, 'track_product_list_viewed' ) );
		// Fallback: wp_footer always fires — guarded by WC page conditionals.
		add_action( 'wp_footer', array( $this, 'track_product_list_viewed_fallback' ), 1 );

		// Cart page events.
		add_action( 'woocommerce_after_cart', array( $this, 'track_cart_viewed' ) );

		// Checkout page events.
		add_action( 'woocommerce_before_checkout_form', array( $this, 'track_checkout_started' ) );
		// Fallback: wp_footer for CartFlows/Elementor/custom checkouts.
		add_action( 'wp_footer', array( $this, 'track_checkout_started_fallback' ), 1 );

		// Order completed (thank-you page).
		add_action( 'woocommerce_thankyou', array( $this, 'track_order_completed' ), 10, 1 );
		// Fallback: wp_footer for custom thank-you pages / missing hooks.
		add_action( 'wp_footer', array( $this, 'track_order_completed_fallback' ), 1 );
		// Backend/AJAX session fallback on checkout processing.
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'queue_order_completed_on_checkout' ), 10, 1 );

		// Save Facebook cookies to order meta on order creation (supports legacy checkout and modern Blocks checkout).
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'save_facebook_cookies_to_order_meta' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'save_facebook_cookies_to_order_meta' ), 10, 1 );

		// Search results.
		add_action( 'template_redirect', array( $this, 'track_products_searched' ) );

		// Server-side coupon events (queue for next page load).
		add_action( 'woocommerce_applied_coupon', array( $this, 'queue_coupon_applied' ), 10, 1 );
		add_action( 'woocommerce_removed_coupon', array( $this, 'queue_coupon_removed' ), 10, 1 );

		// Inject queued events data.
		add_action( 'wp_footer', array( $this, 'output_event_data' ), 5 );

		// AJAX handlers for add-to-cart data.
		add_action( 'woocommerce_add_to_cart', array( $this, 'capture_add_to_cart' ), 10, 6 );

		// S2S cart removal hook.
		add_action( 'woocommerce_cart_item_removed', array( $this, 'capture_product_removed_s2s' ), 10, 2 );

		// Backend order hooks.
		add_action( 'woocommerce_order_status_changed', array( $this, 'handle_order_status_change' ), 10, 4 );
		add_action( 'woocommerce_order_refunded', array( $this, 'handle_order_refunded' ), 10, 2 );

		// WooCommerce AJAX add-to-cart response data.
		add_filter( 'woocommerce_add_to_cart_fragments', array( $this, 'add_zaraz_cart_fragment' ), 10, 1 );
	}

	/**
	 * Inject Zaraz initialization script if configured.
	 */
	public function inject_zaraz_script() {
		$script_url = $this->settings->get_zaraz_script_url();

		if ( empty( $script_url ) ) {
			return;
		}

		// Use esc_attr() instead of esc_url() because esc_url() strips
		// relative paths like /cdn-cgi/zaraz/i.js (no protocol = invalid URL).
		// esc_attr() safely escapes for HTML attributes while preserving relative paths.
		$safe_url = esc_attr( $script_url );
		$strategy = $this->settings->get_loading_strategy();

		switch ( $strategy ) {
			case 'before_interactive':
				// Load immediately, highest priority — no defer.
				printf(
					'<script src="%s"></script>' . "\n",
					$safe_url
				);
				break;

			case 'lazy_onload':
				// Load after page load event.
				?>
				<script>
				window.addEventListener('load', function() {
					var s = document.createElement('script');
					s.src = <?php echo wp_json_encode( $script_url ); ?>;
					s.async = true;
					document.head.appendChild(s);
				});
				</script>
				<?php
				break;

			case 'after_interactive':
			default:
				// Standard deferred loading.
				printf(
					'<script src="%s" defer></script>' . "\n",
					$safe_url
				);
				break;
		}
	}

	/**
	 * Enqueue frontend tracking scripts.
	 */
	public function enqueue_scripts() {
		// Main tracking bridge.
		wp_enqueue_script(
			'zaraz-wc-bridge',
			ZARAZ_WC_BRIDGE_URL . 'assets/js/zaraz-bridge.js',
			array(),
			ZARAZ_WC_BRIDGE_VERSION,
			true // In footer.
		);

		// Add defer attribute.
		add_filter( 'script_loader_tag', array( $this, 'add_defer_attribute' ), 10, 2 );

		// Module scripts.
		$modules = array(
			'transport',
			'product-events',
			'cart-events',
			'checkout-events',
			'order-events',
			'search-events',
			'coupon-events',
			'dedup',
		);

		foreach ( $modules as $module ) {
			wp_enqueue_script(
				'zaraz-wc-bridge-' . $module,
				ZARAZ_WC_BRIDGE_URL . 'assets/js/modules/' . $module . '.js',
				array( 'zaraz-wc-bridge' ),
				ZARAZ_WC_BRIDGE_VERSION,
				true
			);
		}

		// Debug inspector (only if debug is enabled).
		if ( $this->settings->is_debug() ) {
			wp_enqueue_script(
				'zaraz-wc-bridge-inspector',
				ZARAZ_WC_BRIDGE_URL . 'assets/js/debug/inspector.js',
				array( 'zaraz-wc-bridge' ),
				ZARAZ_WC_BRIDGE_VERSION,
				true
			);
		}

		// Pass configuration to JS.
		wp_localize_script( 'zaraz-wc-bridge', 'zarazBridgeConfig', $this->get_js_config() );
	}

	/**
	 * Add defer attribute to our scripts.
	 *
	 * @param string $tag    Script HTML tag.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public function add_defer_attribute( $tag, $handle ) {
		if ( 0 === strpos( $handle, 'zaraz-wc-bridge' ) ) {
			if ( false === strpos( $tag, 'defer' ) ) {
				$tag = str_replace( ' src', ' defer src', $tag );
			}
		}
		return $tag;
	}

	/**
	 * Get JavaScript configuration object.
	 *
	 * @return array
	 */
	private function get_js_config() {
		$config = array(
			'transportMode'   => $this->settings->get_transport_mode(),
			'debug'           => $this->settings->is_debug(),
			'testMode'        => $this->settings->is_test_mode(),
			'spaSupport'      => (bool) $this->settings->get( 'enable_spa_support' ),
			'dedupEnabled'    => (bool) $this->settings->get( 'enable_dedup' ),
			'consentRequired' => (bool) $this->settings->get( 'enable_consent_mode' ),
			'currency'        => $this->settings->get_currency(),
			'affiliation'     => $this->settings->get_affiliation(),
			'enabledEvents'   => $this->settings->get( 'enabled_events', array() ),
			'enableS2S'       => (bool) $this->settings->get( 'enable_s2s', false ),
			's2sEvents'       => $this->settings->get( 'enabled_s2s_events', array() ),
			'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
			'nonce'           => wp_create_nonce( 'zaraz_wc_bridge_nonce' ),
			'version'         => ZARAZ_WC_BRIDGE_VERSION,
		);

		/**
		 * Filter the JS configuration passed to the frontend.
		 *
		 * @param array $config Configuration array.
		 */
		return apply_filters( 'zaraz_wc_bridge_js_config', $config );
	}

	/**
	 * Track Product Viewed event.
	 */
	public function track_product_viewed() {
		if ( ! $this->settings->is_event_enabled( 'product_viewed' ) ) {
			return;
		}

		// IMPORTANT: Only fire on actual single product pages.
		// Some themes/Elementor reuse the single product template in loops,
		// which would fire this on shop/category pages.
		if ( ! is_product() || ! is_singular( 'product' ) ) {
			return;
		}

		global $product;

		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		$data = $this->product_data->get_product_data( $product );

		$this->queue_event( 'Product Viewed', $data );
	}

	/**
	 * Track Product List Viewed event.
	 */
	public function track_product_list_viewed() {
		if ( ! $this->settings->is_event_enabled( 'product_list_viewed' ) ) {
			return;
		}

		// Don't fire on single product pages.
		if ( is_product() ) {
			return;
		}

		// Prevent double-fire if fallback also runs.
		if ( ! empty( $this->_list_viewed_fired ) ) {
			return;
		}
		$this->_list_viewed_fired = true;

		$this->_collect_and_queue_product_list();
	}

	/**
	 * Fallback for Product List Viewed — for Elementor/custom themes.
	 */
	public function track_product_list_viewed_fallback() {
		if ( ! $this->settings->is_event_enabled( 'product_list_viewed' ) ) {
			return;
		}

		// Don't fire on single product pages.
		if ( is_product() ) {
			return;
		}

		// Only fire if the primary hook didn't already fire.
		if ( ! empty( $this->_list_viewed_fired ) ) {
			return;
		}
		$this->_list_viewed_fired = true;

		// Only fire on WooCommerce pages (shop, category, tag, search).
		if ( ! is_shop() && ! is_product_category() && ! is_product_tag() && ! ( is_search() && is_woocommerce() ) ) {
			return;
		}

		$this->_collect_and_queue_product_list();
	}

	/**
	 * Collect product list data and queue the event.
	 */
	private function _collect_and_queue_product_list() {
		global $wp_query;

		$products = array();
		$position = 1;

		if ( $wp_query->have_posts() ) {
			foreach ( $wp_query->posts as $post ) {
				$product = wc_get_product( $post->ID );
				if ( $product ) {
					$products[] = $this->product_data->get_product_data( $product, 1, $position, array(), false );
					$position++;
				}
			}
		}

		if ( ! empty( $products ) ) {
			$list_name = 'Shop';
			if ( is_product_category() ) {
				$term = get_queried_object();
				$list_name = $term ? $term->name : 'Category';
			} elseif ( is_search() ) {
				$list_name = 'Search Results';
			} elseif ( is_product_tag() ) {
				$term = get_queried_object();
				$list_name = $term ? $term->name : 'Tag';
			}

			$this->queue_event( 'Product List Viewed', array(
				'list_id' => sanitize_title( $list_name ),
				'category' => $list_name,
				'products' => $products,
			) );
		}
	}

	/**
	 * Track Cart Viewed event.
	 */
	public function track_cart_viewed() {
		if ( ! $this->settings->is_event_enabled( 'cart_viewed' ) ) {
			return;
		}

		$data = $this->cart_data->get_cart_data();

		if ( ! empty( $data ) ) {
			$this->queue_event( 'Cart Viewed', $data );
		}
	}

	/**
	 * Track Checkout Started event.
	 */
	public function track_checkout_started() {
		if ( ! $this->settings->is_event_enabled( 'checkout_started' ) ) {
			return;
		}

		// Prevent double-fire with fallback.
		if ( ! empty( $this->_checkout_started_fired ) ) {
			return;
		}
		$this->_checkout_started_fired = true;

		$this->_fire_checkout_started();
	}

	/**
	 * Fallback for Checkout Started — CartFlows/Elementor/custom checkouts.
	 */
	public function track_checkout_started_fallback() {
		if ( ! $this->settings->is_event_enabled( 'checkout_started' ) ) {
			return;
		}

		if ( ! empty( $this->_checkout_started_fired ) ) {
			return;
		}

		// Detect checkout page: WooCommerce checkout, CartFlows checkout, or URL contains 'checkout'.
		$is_checkout = is_checkout() && ! is_order_received_page();

		// CartFlows detection.
		if ( ! $is_checkout && function_exists( 'wcf' ) ) {
			$is_checkout = wcf()->utils->is_step_post_type() && 'checkout' === get_post_meta( get_the_ID(), 'wcf-step-type', true );
		}

		if ( ! $is_checkout ) {
			return;
		}

		$this->_checkout_started_fired = true;
		$this->_fire_checkout_started();
	}

	/**
	 * Fire the Checkout Started event.
	 */
	private function _fire_checkout_started() {
		$data = $this->cart_data->get_checkout_data();

		if ( ! empty( $data ) ) {
			$this->queue_event( 'Checkout Started', $data );
		}
	}

	/**
	 * Track Order Completed event.
	 *
	 * @param int $order_id Order ID.
	 */
	public function track_order_completed( $order_id ) {
		if ( ! $this->settings->is_event_enabled( 'order_completed' ) ) {
			return;
		}

		if ( ! $order_id ) {
			return;
		}

		// Prevent double-fire with fallback.
		if ( ! empty( $this->_order_completed_fired ) ) {
			return;
		}
		$this->_order_completed_fired = true;

		// If S2S tracking is enabled, dispatch directly from backend server.
		if ( $this->settings->is_s2s_event_enabled( 'order_completed' ) ) {
			$this->send_order_completed_s2s( $order_id );
			return;
		}

		// Check server-side deduplication.
		if ( $this->dedup->is_order_tracked( $order_id ) ) {
			return;
		}

		$data = $this->order_data->get_order_data( $order_id );

		if ( ! empty( $data ) ) {
			$this->queue_event( 'Order Completed', $data );

			// Clear checkout session ID.
			$this->cart_data->clear_checkout_id();
		}
	}

	/**
	 * Fallback for Order Completed — for custom thank you templates, custom redirect pages, or blocks.
	 */
	public function track_order_completed_fallback() {
		if ( ! $this->settings->is_event_enabled( 'order_completed' ) ) {
			return;
		}

		// Prevent double-fire if primary hook already fired.
		if ( ! empty( $this->_order_completed_fired ) ) {
			return;
		}

		$order_id  = 0;
		$order_key = '';

		// 1. Detect standard WooCommerce order-received endpoint
		if ( is_order_received_page() ) {
			global $wp;
			$order_id  = isset( $wp->query_vars['order-received'] ) ? absint( $wp->query_vars['order-received'] ) : 0;
			$order_key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		// 2. Fallback to custom URLs / query parameters (e.g. custom thank you page plugins, CartFlows)
		if ( ! $order_id ) {
			if ( isset( $_GET['order_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$order_id = absint( $_GET['order_id'] );
			} elseif ( isset( $_GET['order'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$order_id = absint( $_GET['order'] );
			} elseif ( isset( $_GET['wcf-order'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$order_id = absint( $_GET['wcf-order'] );
			}

			if ( isset( $_GET['key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$order_key = sanitize_text_field( wp_unslash( $_GET['key'] ) );
			} elseif ( isset( $_GET['order_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$order_key = sanitize_text_field( wp_unslash( $_GET['order_key'] ) );
			} elseif ( isset( $_GET['wcf-key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$order_key = sanitize_text_field( wp_unslash( $_GET['wcf-key'] ) );
			}
		}

		// Verify order validity and key security
		if ( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				// If we have an order key in URL, validate it strictly to prevent tracking abuse
				if ( ! empty( $order_key ) && $order->get_order_key() !== $order_key ) {
					return;
				}

				$this->_order_completed_fired = true;
				$this->track_order_completed( $order_id );
			}
		}
	}

	/**
	 * Queue order completed event in session when checkout is successfully processed.
	 *
	 * @param int $order_id Order ID.
	 */
	public function queue_order_completed_on_checkout( $order_id ) {
		try {
			if ( ! $this->settings->is_event_enabled( 'order_completed' ) ) {
				return;
			}

			if ( ! $order_id ) {
				return;
			}

			// If S2S tracking is enabled, dispatch directly from backend server.
			if ( $this->settings->is_s2s_event_enabled( 'order_completed' ) ) {
				$this->send_order_completed_s2s( $order_id );
				return;
			}

			// Check server-side deduplication.
			if ( $this->dedup->is_order_tracked( $order_id ) ) {
				return;
			}

			$data = $this->order_data->get_order_data( $order_id );

			if ( ! empty( $data ) ) {
				$session = WC()->session;
				if ( $session ) {
					// Store the event in the session queue.
					$queued = $session->get( 'zaraz_queued_events', array() );

					// Make sure we don't queue duplicates of the same order in the session.
					$already_queued = false;
					foreach ( $queued as $evt ) {
						if ( 'Order Completed' === $evt['event'] && isset( $evt['data']['order_id'] ) && (string) $evt['data']['order_id'] === (string) $order_id ) {
							$already_queued = true;
							break;
						}
					}

					if ( ! $already_queued ) {
						// Facebook strictly requires action_source for server events.
						$data['action_source'] = 'website';

						$queued[] = array(
							'event' => 'Order Completed',
							'data'  => $data,
						);
						$session->set( 'zaraz_queued_events', $queued );

						// Clear checkout session ID.
						$this->cart_data->clear_checkout_id();
					}
				}
			}
		} catch ( \Exception $e ) {
			if ( $this->settings->is_debug() ) {
				error_log( '[ZarazBridge] Error in queue_order_completed_on_checkout: ' . $e->getMessage() );
			}
		}
	}

	/**
	 * Track Products Searched event.
	 */
	public function track_products_searched() {
		if ( ! $this->settings->is_event_enabled( 'products_searched' ) ) {
			return;
		}

		if ( ! is_search() || ! isset( $_GET['post_type'] ) || 'product' !== $_GET['post_type'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			// Also check if it's a WooCommerce product search.
			if ( ! is_search() || ! is_woocommerce() ) {
				return;
			}
		}

		$query = get_search_query();

		if ( ! empty( $query ) ) {
			$this->queue_event( 'Products Searched', array( 'query' => sanitize_text_field( $query ) ) );
		}
	}

	/**
	 * Queue Coupon Applied event.
	 *
	 * @param string $coupon_code Coupon code.
	 */
	public function queue_coupon_applied( $coupon_code ) {
		if ( ! $this->settings->is_event_enabled( 'coupon_applied' ) ) {
			return;
		}

		$data = array(
			'coupon'        => sanitize_text_field( $coupon_code ),
			'currency'      => $this->settings->get_currency(),
			'action_source' => 'website',
		);

		if ( $this->settings->is_s2s_event_enabled( 'coupon_applied' ) ) {
			$customer_data = $this->user_data->get_customer_info();
			$customer_data['action_source'] = 'website';
			$client_payload = array_merge(
				array( 'customer_info' => $customer_data ),
				$data,
				$customer_data
			);
			$this->send_event_s2s( 'Coupon Applied', $client_payload );
			return;
		}

		$session = WC()->session;
		if ( $session ) {
			$queued = $session->get( 'zaraz_queued_events', array() );
			$queued[] = array(
				'event' => 'Coupon Applied',
				'data'  => $data,
			);
			$session->set( 'zaraz_queued_events', $queued );
		}
	}

	/**
	 * Queue Coupon Removed event.
	 *
	 * @param string $coupon_code Coupon code.
	 */
	public function queue_coupon_removed( $coupon_code ) {
		if ( ! $this->settings->is_event_enabled( 'coupon_removed' ) ) {
			return;
		}

		$data = array(
			'coupon'        => sanitize_text_field( $coupon_code ),
			'currency'      => $this->settings->get_currency(),
			'action_source' => 'website',
		);

		if ( $this->settings->is_s2s_event_enabled( 'coupon_removed' ) ) {
			$customer_data = $this->user_data->get_customer_info();
			$customer_data['action_source'] = 'website';
			$client_payload = array_merge(
				array( 'customer_info' => $customer_data ),
				$data,
				$customer_data
			);
			$this->send_event_s2s( 'Coupon Removed', $client_payload );
			return;
		}

		$session = WC()->session;
		if ( $session ) {
			$queued = $session->get( 'zaraz_queued_events', array() );
			$queued[] = array(
				'event' => 'Coupon Removed',
				'data'  => $data,
			);
			$session->set( 'zaraz_queued_events', $queued );
		}
	}

	/**
	 * Capture add-to-cart data for AJAX responses.
	 *
	 * @param string $cart_key       Cart item key.
	 * @param int    $product_id     Product ID.
	 * @param int    $quantity       Quantity.
	 * @param int    $variation_id   Variation ID.
	 * @param array  $variation      Variation data.
	 * @param array  $cart_item_data Cart item data.
	 */
	public function capture_add_to_cart( $cart_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data ) {
		if ( ! $this->settings->is_event_enabled( 'product_added' ) ) {
			return;
		}

		$actual_product_id = $variation_id ? $variation_id : $product_id;
		$product           = wc_get_product( $actual_product_id );

		if ( ! $product ) {
			return;
		}

		$extra = array();
		if ( ! empty( $variation ) && is_array( $variation ) ) {
			$variant_parts = array();
			foreach ( $variation as $attr => $val ) {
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

		$data = $this->product_data->get_product_data( $product, $quantity, 0, $extra );

		// If S2S tracking is enabled, dispatch directly from backend server.
		if ( $this->settings->is_s2s_event_enabled( 'product_added' ) ) {
			$this->send_add_to_cart_s2s( $data );
			return;
		}

		// Store for AJAX fragment response. Ensure guest session is initialized.
		$session = WC()->session;
		if ( $session ) {
			if ( ! $session->has_session() ) {
				$session->set_customer_session_cookie( true );
			}
			$session->set( 'zaraz_last_added_product', $data );
		}
	}

	/**
	 * Add Zaraz data to WooCommerce cart fragments (AJAX add-to-cart response).
	 *
	 * @param array $fragments Cart fragments.
	 * @return array
	 */
	public function add_zaraz_cart_fragment( $fragments ) {
		// If S2S is enabled, don't return client-side add to cart fragments to prevent double tracking.
		if ( $this->settings->is_s2s_event_enabled( 'product_added' ) ) {
			return $fragments;
		}

		$session = WC()->session;

		if ( $session ) {
			$product_data = $session->get( 'zaraz_last_added_product' );

			if ( ! empty( $product_data ) ) {
				$fragments['zaraz_product_added'] = $product_data;
				$session->set( 'zaraz_last_added_product', null );
			}
		}

		return $fragments;
	}

	/**
	 * Handle order status changes for backend events.
	 *
	 * @param int      $order_id   Order ID.
	 * @param string   $old_status Old status.
	 * @param string   $new_status New status.
	 * @param \WC_Order $order      Order object.
	 */
	public function handle_order_status_change( $order_id, $old_status, $new_status, $order ) {
		// Order Cancelled.
		if ( 'cancelled' === $new_status && $this->settings->is_event_enabled( 'order_cancelled' ) ) {
			$order->update_meta_data( '_zaraz_cancelled', 'yes' );
			$order->save();

			if ( $this->settings->is_s2s_event_enabled( 'order_cancelled' ) ) {
				$this->send_order_event_s2s( 'Order Cancelled', $order_id );
			}
		}

		// Order Updated (any status change of an already finalized/placed order, avoiding cart/checkout drafts).
		$post_checkout_statuses = array( 'processing', 'completed', 'on-hold', 'refunded', 'cancelled', 'failed' );
		if ( $this->settings->is_event_enabled( 'order_updated' ) && in_array( $old_status, $post_checkout_statuses, true ) ) {
			$order->update_meta_data( '_zaraz_status_changed', $new_status );
			$order->save();

			if ( $this->settings->is_s2s_event_enabled( 'order_updated' ) ) {
				$this->send_order_event_s2s( 'Order Updated', $order_id );
			}
		}

		// Queue Order Completed event if the order transitions into a successful status (processing, completed, or on-hold)
		// and has not been marked with these statuses previously.
		$success_statuses = array( 'processing', 'completed', 'on-hold' );
		if ( in_array( $new_status, $success_statuses, true ) && ! in_array( $old_status, $success_statuses, true ) ) {
			$this->queue_order_completed_on_checkout( $order_id );
		}
	}

	/**
	 * Handle order refund for backend events.
	 *
	 * @param int $order_id  Order ID.
	 * @param int $refund_id Refund ID.
	 */
	public function handle_order_refunded( $order_id, $refund_id ) {
		if ( ! $this->settings->is_event_enabled( 'order_refunded' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( $order ) {
			$order->update_meta_data( '_zaraz_refunded', 'yes' );
			$order->update_meta_data( '_zaraz_refund_id', $refund_id );
			$order->save();

			if ( $this->settings->is_s2s_event_enabled( 'order_refunded' ) ) {
				$this->send_order_event_s2s( 'Order Refunded', $order_id );
			}
		}
	}

	/**
	 * Queue an event for frontend output.
	 *
	 * @param string $event_name Zaraz event name.
	 * @param array  $data       Event data.
	 */
	private function queue_event( $event_name, $data ) {
		// Facebook strictly requires action_source for server events.
		$data['action_source'] = 'website';

		$this->queued_events[] = array(
			'event' => $event_name,
			'data'  => $data,
		);
	}

	/**
	 * Output queued events data in footer.
	 */
	public function output_event_data() {
		// Merge in session-queued events (coupons, etc.).
		$session = WC()->session;
		if ( $session ) {
			$session_events = $session->get( 'zaraz_queued_events', array() );
			if ( ! empty( $session_events ) ) {
				$this->queued_events = array_merge( $this->queued_events, $session_events );
				$session->set( 'zaraz_queued_events', array() );
			}
		}

		if ( empty( $this->queued_events ) ) {
			return;
		}

		$events_json = wp_json_encode( $this->queued_events );
		?>
		<script id="zaraz-wc-bridge-events" type="application/json"><?php echo $events_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded. ?></script>
		<?php

		// Mark any completed orders as tracked in the database now that they are outputted.
		foreach ( $this->queued_events as $evt ) {
			if ( 'Order Completed' === $evt['event'] && isset( $evt['data']['order_id'] ) ) {
				$this->dedup->mark_order_tracked( (int) $evt['data']['order_id'] );
			}
		}
	}

	/**
	 * Inject customer_info globally using zaraz.set() in wp_head.
	 * This prevents 400 validation errors by keeping PII out of custom_data.
	 */
	public function inject_user_data_globally() {
		$customer_info = $this->user_data->get_customer_info();
		if ( empty( $customer_info ) ) {
			return;
		}

		?>
		<script id="zaraz-wc-bridge-global-user-data">
		(function() {
			var pollZaraz = setInterval(function() {
				if (typeof zaraz !== 'undefined' && typeof zaraz.set === 'function') {
					clearInterval(pollZaraz);
					var customerInfo = <?php echo wp_json_encode( $customer_info ); ?>;
					// Set nested customer_info object to support existing Zaraz dashboard mappings
					zaraz.set('customer_info', customerInfo);

					// Also set flat top-level parameters to guarantee auto-mapping and EMQ ticks
					for (var key in customerInfo) {
						if (customerInfo.hasOwnProperty(key)) {
							zaraz.set(key, customerInfo[key]);
						}
					}
					zaraz.set('action_source', 'website');

					if (window.zarazBridgeConfig && window.zarazBridgeConfig.debug) {
						console.log(
							'%c[ZarazBridge] Global User Data (Quality Fields) Set:',
							'color: #10b981; font-weight: bold;',
							customerInfo
						);
					}
				}
			}, 50);
			// Stop polling after 5 seconds to prevent infinite loops.
			setTimeout(function() { clearInterval(pollZaraz); }, 5000);
		})();
		</script>
		<?php
	}

	/**
	 * Send direct Server-to-Server Order Completed event to Zaraz HTTP Events API.
	 *
	 * @param int $order_id Order ID.
	 * @return bool True if successfully dispatched.
	 */
	public function send_order_completed_s2s( $order_id ) {
		try {
			if ( $this->dedup->is_order_tracked( $order_id ) ) {
				if ( $this->settings->is_debug() ) {
					error_log( '[ZarazBridge:S2S] Order ' . $order_id . ' already marked as tracked in database. Skipping S2S.' );
				}
				return false;
			}

			$success = $this->send_order_event_s2s( 'Order Completed', $order_id );

			if ( $success ) {
				$this->dedup->mark_order_tracked( (int) $order_id );
			}

			return $success;
		} catch ( \Exception $e ) {
			if ( $this->settings->is_debug() ) {
				error_log( '[ZarazBridge:S2S] Error in send_order_completed_s2s: ' . $e->getMessage() );
			}
			return false;
		}
	}

	/**
	 * Save Facebook tracking cookies to order meta on checkout submission.
	 * This allows server-side status changes (e.g. backend completion) to still access
	 *
	 */
	public function save_facebook_cookies_to_order_meta( $order_id, $data = array() ) {
		try {
			$order = $order_id instanceof \WC_Order ? $order_id : wc_get_order( $order_id );
			if ( $order ) {
				$updated = false;

				$fbc = $this->user_data->get_fbc_cookie();
				$fbp = $this->user_data->get_fbp_cookie();

				if ( ! empty( $fbc ) && empty( $order->get_meta( '_zaraz_fbc' ) ) ) {
					$order->update_meta_data( '_zaraz_fbc', $fbc );
					$updated = true;
				}
				if ( ! empty( $fbp ) && empty( $order->get_meta( '_zaraz_fbp' ) ) ) {
					$order->update_meta_data( '_zaraz_fbp', $fbp );
					$updated = true;
				}
				if ( $updated ) {
					$order->save_meta_data();
				}
			}
		} catch ( \Exception $e ) {
			if ( $this->settings->is_debug() ) {
				error_log( '[ZarazBridge] Error saving cookies to order meta: ' . $e->getMessage() );
			}
		}
	}

	/**
	 * Send direct Server-to-Server Product Added event to Zaraz HTTP Events API.
	 *
	 * @param array $product_data Product data array.
	 * @return bool True if successfully dispatched.
	 */
	public function send_add_to_cart_s2s( $product_data ) {
		if ( empty( $product_data ) ) {
			return false;
		}

		$customer_data = $this->user_data->get_customer_info();
		$customer_data['action_source'] = 'website';

		$client_payload = array_merge(
			array(
				'customer_info' => $customer_data,
			),
			$product_data,
			$customer_data
		);

		return $this->send_event_s2s( 'Product Added', $client_payload );
	}

	/**
	 * Capture product removed event for S2S.
	 *
	 * @param string    $cart_key Cart item key.
	 * @param \WC_Cart  $cart     Cart object.
	 */
	public function capture_product_removed_s2s( $cart_key, $cart ) {
		if ( ! $this->settings->is_s2s_event_enabled( 'product_removed' ) ) {
			return;
		}

		$removed_contents = $cart->get_removed_cart_contents();
		if ( isset( $removed_contents[ $cart_key ] ) ) {
			$cart_item = $removed_contents[ $cart_key ];
			$product_data = $this->product_data->get_product_data_from_cart_item( $cart_item, 0, false );

			if ( ! empty( $product_data ) ) {
				$customer_data = $this->user_data->get_customer_info();
				$customer_data['action_source'] = 'website';

				$client_payload = array_merge(
					array( 'customer_info' => $customer_data ),
					$product_data,
					$customer_data
				);

				$this->send_event_s2s( 'Product Removed', $client_payload );
			}
		}
	}

	/**
	 * Send order-related events via S2S.
	 *
	 * @param string $event_name Event name.
	 * @param int    $order_id   Order ID.
	 * @return bool
	 */
	public function send_order_event_s2s( $event_name, $order_id ) {
		try {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				return false;
			}

			$order_data = $this->order_data->get_order_data( $order );
			if ( empty( $order_data ) ) {
				return false;
			}

			$customer_data = array(
				'email'         => strtolower( trim( $order->get_billing_email() ) ),
				'phone_number'  => preg_replace( '/[^\+0-9]/', '', $order->get_billing_phone() ),
				'first_name'    => trim( $order->get_billing_first_name() ),
				'last_name'     => trim( $order->get_billing_last_name() ),
				'city'          => trim( $order->get_billing_city() ),
				'state'         => trim( $order->get_billing_state() ),
				'zip_code'      => trim( $order->get_billing_postcode() ),
				'country'       => trim( $order->get_billing_country() ),
				'action_source' => 'website',
			);

			// Resolve external_id (WordPress User ID or persistent Guest Session ID) and custom demographics.
			$user_id = $order->get_customer_id();
			if ( $user_id > 0 ) {
				$customer_data['external_id'] = (string) $user_id;

				// Demographics fallback 1: WordPress User Profile Meta
				$gender = get_user_meta( $user_id, 'gender', true );
				if ( empty( $gender ) ) {
					$gender = get_user_meta( $user_id, 'billing_gender', true );
				}
				if ( ! empty( $gender ) ) {
					$gender_val = strtolower( trim( $gender ) );
					$first_letter = substr( $gender_val, 0, 1 );
					if ( in_array( $first_letter, array( 'm', 'f' ), true ) ) {
						$customer_data['gender'] = $first_letter;
						$customer_data['ge']     = $first_letter;
					}
				}

				$dob = get_user_meta( $user_id, 'dob', true );
				if ( empty( $dob ) ) {
					$dob = get_user_meta( $user_id, 'date_of_birth', true );
				}
				if ( empty( $dob ) ) {
					$dob = get_user_meta( $user_id, 'billing_dob', true );
				}
				if ( ! empty( $dob ) ) {
					$dob_time = strtotime( $dob );
					if ( $dob_time ) {
						$dob_formatted = date( 'Ymd', $dob_time );
						$customer_data['date_of_birth'] = $dob_formatted;
						$customer_data['db']            = $dob_formatted;
					}
				}
			} else {
				if ( isset( $_COOKIE['_zaraz_guest_id'] ) ) {
					$customer_data['external_id'] = sanitize_text_field( wp_unslash( $_COOKIE['_zaraz_guest_id'] ) );
				}
			}

			// Demographics fallback 2: Order Custom Fields (e.g. from checkout editors)
			if ( empty( $customer_data['gender'] ) ) {
				$order_gender = $order->get_meta( '_billing_gender' );
				if ( empty( $order_gender ) ) {
					$order_gender = $order->get_meta( 'billing_gender' );
				}
				if ( ! empty( $order_gender ) ) {
					$gender_val = strtolower( trim( $order_gender ) );
					$first_letter = substr( $gender_val, 0, 1 );
					if ( in_array( $first_letter, array( 'm', 'f' ), true ) ) {
						$customer_data['gender'] = $first_letter;
						$customer_data['ge']     = $first_letter;
					}
				}
			}

			if ( empty( $customer_data['date_of_birth'] ) ) {
				$order_dob = $order->get_meta( '_billing_dob' );
				if ( empty( $order_dob ) ) {
					$order_dob = $order->get_meta( 'billing_dob' );
				}
				if ( empty( $order_dob ) ) {
					$order_dob = $order->get_meta( '_billing_date_of_birth' );
				}
				if ( ! empty( $order_dob ) ) {
					$dob_time = strtotime( $order_dob );
					if ( $dob_time ) {
						$dob_formatted = date( 'Ymd', $dob_time );
						$customer_data['date_of_birth'] = $dob_formatted;
						$customer_data['db']            = $dob_formatted;
					}
				}
			}

			$customer_data = array_filter( $customer_data );

			// Capture Click and Browser IDs from cookies or order metadata.
			$fbc = $this->user_data->get_fbc_cookie();
			if ( ! empty( $fbc ) ) {
				$customer_data['fbc'] = $fbc;
			} else {
				$saved_fbc = $order->get_meta( '_zaraz_fbc' );
				if ( ! empty( $saved_fbc ) ) {
					$customer_data['fbc'] = $saved_fbc;
				}
			}

			$fbp = $this->user_data->get_fbp_cookie();
			if ( ! empty( $fbp ) ) {
				$customer_data['fbp'] = $fbp;
			} else {
				$saved_fbp = $order->get_meta( '_zaraz_fbp' );
				if ( ! empty( $saved_fbp ) ) {
					$customer_data['fbp'] = $saved_fbp;
				}
			}

			// Flat short keys
			$short_keys = array(
				'email'        => 'em',
				'phone_number' => 'ph',
				'first_name'   => 'fn',
				'last_name'    => 'ln',
				'city'         => 'ct',
				'state'        => 'st',
				'zip_code'     => 'zp',
				'country'      => 'co',
			);
			foreach ( $short_keys as $long_key => $short_key ) {
				if ( ! empty( $customer_data[ $long_key ] ) ) {
					$customer_data[ $short_key ] = $customer_data[ $long_key ];
				}
			}
			if ( ! empty( $customer_data['zip_code'] ) ) {
				$customer_data['zip'] = $customer_data['zip_code'];
			}

			$client_payload = array_merge(
				array(
					'customer_info' => $customer_data,
				),
				$order_data,
				$customer_data
			);

			return $this->send_event_s2s( $event_name, $client_payload );
		} catch ( \Exception $e ) {
			if ( $this->settings->is_debug() ) {
				error_log( '[ZarazBridge:S2S] Error in send_order_event_s2s: ' . $e->getMessage() );
			}
			return false;
		}
	}

	/**
	 * Send direct Server-to-Server event to Zaraz HTTP Events API.
	 *
	 * @param string $zaraz_track_name Zaraz event name.
	 * @param array  $client_payload   Payload array.
	 * @return bool True if successfully dispatched.
	 */
	public function send_event_s2s( $zaraz_track_name, $client_payload ) {
		try {
			if ( empty( $client_payload ) ) {
				return false;
			}

			// Ensure __zarazTrack is set.
			$client_payload['__zarazTrack'] = $zaraz_track_name;

			// Set standard e-commerce flag so Zaraz automatically translates e-commerce events natively
			$client_payload['__zarazEcommerce'] = true;

			// Securely hash customer short-keys to ensure Facebook Meta CAPI validation compliance.
			$client_payload = $this->hash_payload_pii_keys( $client_payload );

			// Clean empty values recursively to prevent Meta validation from rejecting empty strings
			$client_payload = $this->clean_empty_values( $client_payload );

			// Construct HTTP Events API endpoint.
			$s2s_path = $this->settings->get( 'zaraz_s2s_path', '/zaraz/api' );
			$url      = ( 0 === strpos( $s2s_path, 'http' ) ) ? $s2s_path : site_url( $s2s_path );

			// Assemble standard system context
			$system_payload = array();

			// IP and User-Agent capture with fallback to proxy/Cloudflare headers for accurate attribution
			$ip = $this->user_data->get_client_ip();
			$ua = $this->user_data->get_client_user_agent();

			// Resolve order ID if applicable to read fallback data
			$order_id = 0;
			if ( isset( $client_payload['order_id'] ) ) {
				$order_id = (int) $client_payload['order_id'];
			} elseif ( isset( $client_payload['id'] ) && 'Purchase' === $zaraz_track_name ) {
				$order_id = (int) $client_payload['id'];
			}

			if ( $order_id > 0 ) {
				$order = wc_get_order( $order_id );
				if ( $order ) {
					if ( empty( $ip ) || '127.0.0.1' === $ip || '::1' === $ip ) {
						$order_ip = $order->get_customer_ip_address();
						if ( ! empty( $order_ip ) ) {
							$ip = $order_ip;
						}
					}
					if ( empty( $ua ) ) {
						$order_ua = $order->get_customer_user_agent();
						if ( ! empty( $order_ua ) ) {
							$ua = $order_ua;
						}
					}
				}
			}

			// Clean loopback/local/private IPs so Meta doesn't reject the payload
			if ( ! empty( $ip ) ) {
				$is_public = filter_var(
					$ip,
					FILTER_VALIDATE_IP,
					FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
				);
				if ( ! $is_public ) {
					$ip = ''; // Clear local/private/loopback IPs
				}
			}

			$system_payload['device'] = array();
			if ( ! empty( $ip ) ) {
				$system_payload['device']['ip'] = $ip;
			}
			if ( ! empty( $ua ) ) {
				$system_payload['device']['user-agent'] = $ua;
			}

			// Assemble cookies list with fallback to saved order cookies for post-checkout backend hooks
			$cookies_payload = array();
			if ( ! empty( $_COOKIE ) ) {
				foreach ( $_COOKIE as $name => $value ) {
					$cookies_payload[ $name ] = sanitize_text_field( wp_unslash( $value ) );
				}
			}

			if ( $order_id > 0 ) {
				$order = isset( $order ) ? $order : wc_get_order( $order_id );
				if ( $order ) {
					if ( empty( $cookies_payload['_fbc'] ) ) {
						$saved_fbc = $order->get_meta( '_zaraz_fbc' );
						if ( ! empty( $saved_fbc ) ) {
							$cookies_payload['_fbc'] = $saved_fbc;
						}
					}
					if ( empty( $cookies_payload['_fbp'] ) ) {
						$saved_fbp = $order->get_meta( '_zaraz_fbp' );
						if ( ! empty( $saved_fbp ) ) {
							$cookies_payload['_fbp'] = $saved_fbp;
						}
					}
				}
			}

			if ( ! empty( $cookies_payload ) ) {
				$system_payload['cookies'] = $cookies_payload;
			}

			// Compile page request context URL
			$system_payload['page'] = array(
				'url' => home_url( isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/' ),
			);

			// Explicitly inject resolved IP and UA into the client payload for 100% accurate EMQ mapping.
			if ( ! empty( $ip ) ) {
				$client_payload['client_ip_address'] = $ip;
				$client_payload['ip_address']        = $ip;
				if ( isset( $client_payload['customer_info'] ) && is_array( $client_payload['customer_info'] ) ) {
					$client_payload['customer_info']['client_ip_address'] = $ip;
					$client_payload['customer_info']['ip_address']        = $ip;
				}
			}
			if ( ! empty( $ua ) ) {
				$client_payload['client_user_agent'] = $ua;
				$client_payload['user_agent']        = $ua;
				if ( isset( $client_payload['customer_info'] ) && is_array( $client_payload['customer_info'] ) ) {
					$client_payload['customer_info']['client_user_agent'] = $ua;
					$client_payload['customer_info']['user_agent']        = $ua;
				}
			}

			// Assemble JSON body with both client e-commerce payload and system device metadata
			$body = array(
				'events' => array(
					array(
						'client' => $client_payload,
						'system' => $system_payload,
					),
				),
			);

			// Assemble Cookie HTTP Header
			$cookies_header = '';
			if ( ! empty( $cookies_payload ) ) {
				$cookie_pairs = array();
				foreach ( $cookies_payload as $name => $val ) {
					$cookie_pairs[] = urlencode( $name ) . '=' . urlencode( $val );
				}
				$cookies_header = implode( '; ', $cookie_pairs );
			}

			if ( $this->settings->is_debug() ) {
				error_log( '[ZarazBridge:S2S] Dispatching payload for ' . $zaraz_track_name . ' to: ' . $url );
				error_log( '[ZarazBridge:S2S] Body: ' . wp_json_encode( $body ) );
			}

			// Fire POST request forwarding device headers & cookies for 100% accurate proxy attribution
			$response = wp_remote_post(
				$url,
				array(
					'method'      => 'POST',
					'timeout'     => 15,
					'redirection' => 5,
					'httpversion' => '1.0',
					'blocking'    => true,
					'sslverify'   => false,
					'headers'     => array(
						'Content-Type'    => 'application/json; charset=utf-8',
						'User-Agent'      => ! empty( $ua ) ? $ua : 'ZarazWooCommerceBridge/' . ZARAZ_WC_BRIDGE_VERSION,
						'X-Forwarded-For' => ! empty( $ip ) ? $ip : '',
						'Cookie'          => $cookies_header,
					),
					'body'        => wp_json_encode( $body ),
					'cookies'     => array(),
				)
			);

			if ( is_wp_error( $response ) ) {
				error_log( '[ZarazBridge:S2S] ' . $zaraz_track_name . ' Dispatch failed: ' . $response->get_error_message() );
				return false;
			}

			$response_code = wp_remote_retrieve_response_code( $response );

			if ( $response_code < 200 || $response_code >= 300 ) {
				// Always log non-success codes so that 400 Bad Requests can be immediately inspected
				error_log( '[ZarazBridge:S2S] ' . $zaraz_track_name . ' S2S Request Failed. Status code: ' . $response_code );
				error_log( '[ZarazBridge:S2S] ' . $zaraz_track_name . ' Response Body: ' . wp_remote_retrieve_body( $response ) );
			} elseif ( $this->settings->is_debug() ) {
				error_log( '[ZarazBridge:S2S] ' . $zaraz_track_name . ' Server returned status code: ' . $response_code );
				error_log( '[ZarazBridge:S2S] ' . $zaraz_track_name . ' Response Body: ' . wp_remote_retrieve_body( $response ) );
			}

			return ( $response_code >= 200 && $response_code < 300 );
		} catch ( \Exception $e ) {
			if ( $this->settings->is_debug() ) {
				error_log( '[ZarazBridge:S2S] Error in send_event_s2s for ' . $zaraz_track_name . ': ' . $e->getMessage() );
			}
			return false;
		}
	}

	/**
	 * Securely hash customer data for Meta Conversions API compliance.
	 *
	 * @param string $key   Key name (short or long key).
	 * @param string $value Value to hash.
	 * @return string Hashed string.
	 */
	private function hash_customer_parameter( $key, $value ) {
		$value = trim( $value );
		if ( empty( $value ) ) {
			return '';
		}

		// Normalize according to Meta specs
		switch ( $key ) {
			case 'em':
			case 'email':
				$value = strtolower( $value );
				// If email format is invalid (such as local dummy accounts), clear it to avoid 400
				if ( ! is_email( $value ) ) {
					$value = '';
				}
				break;
			case 'ph':
			case 'phone':
			case 'phone_number':
				$value = preg_replace( '/[^\d]/', '', $value );
				// Meta expects phone numbers to contain country code and be at least 7-8 digits.
				// Clear filler values (e.g. "0", "12345") to prevent 400 rejections.
				if ( strlen( $value ) < 7 ) {
					$value = '';
				}
				break;
			case 'fn':
			case 'first_name':
			case 'ln':
			case 'last_name':
			case 'ct':
			case 'city':
			case 'st':
			case 'state':
			case 'co':
			case 'country':
				$value = strtolower( $value );
				// Clear common filler values
				if ( in_array( $value, array( 'na', 'n/a', 'none', 'null', '0' ), true ) ) {
					$value = '';
				}
				break;
			case 'zp':
			case 'zip':
			case 'zip_code':
				$value = strtolower( str_replace( ' ', '', $value ) );
				// Clear filler zip codes
				if ( in_array( $value, array( '0', 'none', 'na', 'n/a', 'null' ), true ) ) {
					$value = '';
				}
				break;
		}

		if ( empty( $value ) ) {
			return '';
		}

		// If it's already a SHA-256 hash (64 hex characters), don't hash it again
		if ( preg_match( '/^[0-9a-f]{64}$/i', $value ) ) {
			return strtolower( $value );
		}

		return hash( 'sha256', $value );
	}

	/**
	 * Recursively search and hash customer parameters in the S2S payload.
	 *
	 * @param array $payload Payload reference.
	 * @return array
	 */
	private function hash_payload_pii_keys( $payload ) {
		if ( ! is_array( $payload ) ) {
			return $payload;
		}

		$target_keys = array(
			'em', 'email',
			'ph', 'phone', 'phone_number',
			'fn', 'first_name',
			'ln', 'last_name',
			'ct', 'city',
			'st', 'state',
			'zp', 'zip', 'zip_code',
			'co', 'country'
		);

		foreach ( $payload as $key => $value ) {
			if ( is_array( $value ) ) {
				$payload[ $key ] = $this->hash_payload_pii_keys( $value );
			} elseif ( in_array( $key, $target_keys, true ) && is_string( $value ) ) {
				$payload[ $key ] = $this->hash_customer_parameter( $key, $value );
			}
		}

		return $payload;
	}

	/**
	 * Recursively remove empty string and null values from a payload.
	 *
	 * @param array $arr Array to clean.
	 * @return array Cleaned array.
	 */
	private function clean_empty_values( $arr ) {
		if ( ! is_array( $arr ) ) {
			return $arr;
		}

		foreach ( $arr as $key => $value ) {
			if ( is_array( $value ) ) {
				$arr[ $key ] = $this->clean_empty_values( $value );
				// If the sub-array is now empty, remove it
				if ( empty( $arr[ $key ] ) ) {
					unset( $arr[ $key ] );
				}
			} elseif ( '' === $value || null === $value ) {
				unset( $arr[ $key ] );
			}
		}

		return $arr;
	}
}
