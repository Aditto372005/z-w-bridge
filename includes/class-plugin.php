<?php
/**
 * Main Plugin singleton class.
 *
 * Orchestrates all plugin components.
 *
 * @package ZarazBridge
 */

namespace ZarazBridge;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Plugin
 *
 * Singleton entry point that boots all modules.
 */
class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Settings instance.
	 *
	 * @var Settings
	 */
	public $settings;

	/**
	 * Product_Data instance.
	 *
	 * @var Product_Data
	 */
	public $product_data;

	/**
	 * Order_Data instance.
	 *
	 * @var Order_Data
	 */
	public $order_data;

	/**
	 * Cart_Data instance.
	 *
	 * @var Cart_Data
	 */
	public $cart_data;

	/**
	 * User_Data instance.
	 *
	 * @var User_Data
	 */
	public $user_data;

	/**
	 * Event_Dispatcher instance.
	 *
	 * @var Event_Dispatcher
	 */
	public $event_dispatcher;

	/**
	 * Deduplication instance.
	 *
	 * @var Deduplication
	 */
	public $deduplication;

	/**
	 * Cartflows_Compat instance.
	 *
	 * @var Cartflows_Compat
	 */
	public $cartflows;

	/**
	 * Consent instance.
	 *
	 * @var Consent
	 */
	public $consent;

	/**
	 * Get singleton instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor — private to enforce singleton.
	 */
	private function __construct() {
		$this->init_modules();
		$this->init_hooks();
	}

	/**
	 * Initialize all plugin modules.
	 */
	private function init_modules() {
		$this->settings         = new Settings();
		$this->product_data     = new Product_Data( $this->settings );
		$this->order_data       = new Order_Data( $this->settings );
		$this->cart_data        = new Cart_Data( $this->settings, $this->product_data );
		$this->user_data        = new User_Data( $this->settings );
		$this->deduplication    = new Deduplication( $this->settings );
		$this->consent          = new Consent( $this->settings );
		$this->event_dispatcher = new Event_Dispatcher(
			$this->settings,
			$this->product_data,
			$this->order_data,
			$this->cart_data,
			$this->user_data,
			$this->deduplication,
			$this->consent
		);

		// Conditional modules.
		if ( $this->settings->get( 'enable_cartflows' ) ) {
			$this->cartflows = new Cartflows_Compat(
				$this->settings,
				$this->product_data,
				$this->order_data
			);
		}

		// Admin page.
		if ( is_admin() ) {
			new Admin\Admin_Page( $this->settings );
		}
	}

	/**
	 * Register global hooks.
	 */
	private function init_hooks() {
		// Add settings link on plugins page.
		add_filter( 'plugin_action_links_' . ZARAZ_WC_BRIDGE_BASENAME, array( $this, 'add_settings_link' ) );
	}

	/**
	 * Add settings link to plugin actions.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function add_settings_link( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=zaraz-wc-bridge' ) ),
			esc_html__( 'Settings', 'zaraz-wc-bridge' )
		);
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Prevent cloning.
	 */
	private function __clone() {}

	/**
	 * Prevent unserialization.
	 */
	public function __wakeup() {
		throw new \Exception( 'Cannot unserialize singleton.' );
	}
}
