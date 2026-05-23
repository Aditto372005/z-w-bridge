<?php
/**
 * CartFlows compatibility layer.
 *
 * Hooks into CartFlows funnel pages, upsells, and downsells
 * to fire Zaraz ecommerce events.
 *
 * @package ZarazBridge
 */

namespace ZarazBridge;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Cartflows_Compat
 */
class Cartflows_Compat {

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
	 * Constructor.
	 *
	 * @param Settings     $settings     Plugin settings.
	 * @param Product_Data $product_data Product data extractor.
	 * @param Order_Data   $order_data   Order data extractor.
	 */
	public function __construct( Settings $settings, Product_Data $product_data, Order_Data $order_data ) {
		$this->settings     = $settings;
		$this->product_data = $product_data;
		$this->order_data   = $order_data;

		if ( $this->is_cartflows_active() ) {
			$this->init_hooks();
		}
	}

	/**
	 * Check if CartFlows is active.
	 *
	 * @return bool
	 */
	private function is_cartflows_active() {
		return class_exists( 'Starter_Templates_CartFlows' ) || class_exists( 'CartFlows_Loader' ) || defined( 'CARTFLOWS_FILE' );
	}

	/**
	 * Register CartFlows-specific hooks.
	 */
	private function init_hooks() {
		// CartFlows checkout page.
		add_action( 'cartflows_checkout_form_before', array( $this, 'track_checkout_started' ), 10, 1 );

		// CartFlows thank you page.
		add_action( 'cartflows_thankyou_head', array( $this, 'track_order_completed' ), 10, 1 );

		// CartFlows upsell accepted.
		add_action( 'cartflows_offer_accepted', array( $this, 'track_upsell_accepted' ), 10, 2 );

		// CartFlows offer rejected.
		add_action( 'cartflows_offer_rejected', array( $this, 'track_offer_rejected' ), 10, 2 );

		// CartFlows offer page viewed.
		add_action( 'cartflows_offer_page_header', array( $this, 'track_offer_viewed' ), 10, 1 );
	}

	/**
	 * Track Checkout Started on CartFlows checkout page.
	 *
	 * @param int $step_id CartFlows step ID.
	 */
	public function track_checkout_started( $step_id ) {
		if ( ! $this->settings->is_event_enabled( 'checkout_started' ) ) {
			return;
		}

		$this->output_event( 'Checkout Started', array(
			'step'     => 1,
			'currency' => $this->settings->get_currency(),
		) );
	}

	/**
	 * Track Order Completed on CartFlows thank-you page.
	 *
	 * @param int $step_id CartFlows step ID.
	 */
	public function track_order_completed( $step_id ) {
		if ( ! $this->settings->is_event_enabled( 'order_completed' ) ) {
			return;
		}

		// Get the order from CartFlows session.
		$order_id = 0;

		if ( function_exists( 'wcf' ) ) {
			$order_id = wcf()->utils->get_flow_id();
		}

		// Fallback: check URL for order-received.
		if ( ! $order_id ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$order_id = isset( $_GET['wcf-order'] ) ? absint( $_GET['wcf-order'] ) : 0;
		}

		if ( $order_id ) {
			$data = $this->order_data->get_order_data( $order_id );
			if ( ! empty( $data ) ) {
				$this->output_event( 'Order Completed', $data );
			}
		}
	}

	/**
	 * Track upsell/offer accepted.
	 *
	 * @param int   $step_id  CartFlows step ID.
	 * @param array $offer    Offer data.
	 */
	public function track_upsell_accepted( $step_id, $offer ) {
		if ( ! $this->settings->is_event_enabled( 'product_added' ) ) {
			return;
		}

		$product_id = isset( $offer['id'] ) ? $offer['id'] : 0;
		if ( $product_id ) {
			$data = $this->product_data->get_product_data( $product_id );
			$this->output_event( 'Product Added', $data );
		}
	}

	/**
	 * Track offer rejected (custom event).
	 *
	 * @param int   $step_id CartFlows step ID.
	 * @param array $offer   Offer data.
	 */
	public function track_offer_rejected( $step_id, $offer ) {
		$product_id = isset( $offer['id'] ) ? $offer['id'] : 0;
		$data       = array(
			'step'     => $step_id,
			'currency' => $this->settings->get_currency(),
		);

		if ( $product_id ) {
			$product       = wc_get_product( $product_id );
			$data['name']  = $product ? $product->get_name() : '';
			$data['product_id'] = (string) $product_id;
		}

		$this->output_event( 'Offer Rejected', $data );
	}

	/**
	 * Track offer page viewed.
	 *
	 * @param int $step_id CartFlows step ID.
	 */
	public function track_offer_viewed( $step_id ) {
		$this->output_event( 'Checkout Step Viewed', array(
			'step'     => $step_id,
			'currency' => $this->settings->get_currency(),
		) );
	}

	/**
	 * Output an event as inline script.
	 *
	 * @param string $event_name Event name.
	 * @param array  $data       Event data.
	 */
	private function output_event( $event_name, $data ) {
		$mode = $this->settings->get_transport_mode();
		$json = wp_json_encode( $data );

		echo '<script>';

		switch ( $mode ) {
			case 'zaraz_ecommerce':
				printf(
					'if(typeof zaraz!=="undefined"&&zaraz.ecommerce){zaraz.ecommerce(%s,%s);}',
					wp_json_encode( $event_name ),
					$json
				);
				break;

			case 'datalayer':
				printf(
					'window.dataLayer=window.dataLayer||[];window.dataLayer.push({event:%s,ecommerce:%s});',
					wp_json_encode( $event_name ),
					$json
				);
				break;

			case 'zaraz_track':
				printf(
					'if(typeof zaraz!=="undefined"&&zaraz.track){zaraz.track(%s,%s);}',
					wp_json_encode( $event_name ),
					$json
				);
				break;
		}

		echo '</script>' . "\n";
	}
}
