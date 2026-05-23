<?php
/**
 * Plugin Name:       Zaraz WooCommerce Bridge
 * Plugin URI:        https://github.com/zaraz-woocommerce-bridge
 * Description:       Automatically generates Cloudflare Zaraz Ecommerce API compatible events from WooCommerce stores without GTM, Stape, or Meta Pixel plugins.
 * Version:           1.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Zaraz WooCommerce Bridge
 * Author URI:        https://github.com/zaraz-woocommerce-bridge
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       zaraz-wc-bridge
 * Domain Path:       /languages
 * WC requires at least: 5.0
 * WC tested up to:   9.0
 *
 * @package ZarazBridge
 */

namespace ZarazBridge;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin constants.
 */
define( 'ZARAZ_WC_BRIDGE_VERSION', '1.1.0' );
define( 'ZARAZ_WC_BRIDGE_FILE', __FILE__ );
define( 'ZARAZ_WC_BRIDGE_DIR', plugin_dir_path( __FILE__ ) );
define( 'ZARAZ_WC_BRIDGE_URL', plugin_dir_url( __FILE__ ) );
define( 'ZARAZ_WC_BRIDGE_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Autoloader for plugin classes.
 *
 * Maps ZarazBridge\ClassName to includes/class-classname.php
 * Maps ZarazBridge\Admin\ClassName to admin/class-classname.php
 */
spl_autoload_register( function ( $class ) {
	$prefix = 'ZarazBridge\\';

	if ( 0 !== strpos( $class, $prefix ) ) {
		return;
	}

	$relative_class = substr( $class, strlen( $prefix ) );
	$parts          = explode( '\\', $relative_class );

	if ( count( $parts ) === 2 && 'Admin' === $parts[0] ) {
		// Admin namespace: ZarazBridge\Admin\ClassName -> admin/class-classname.php
		$file = ZARAZ_WC_BRIDGE_DIR . 'admin/class-' . strtolower( str_replace( '_', '-', $parts[1] ) ) . '.php';
	} else {
		// Root namespace: ZarazBridge\ClassName -> includes/class-classname.php
		$file = ZARAZ_WC_BRIDGE_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', $parts[0] ) ) . '.php';
	}

	if ( file_exists( $file ) ) {
		require_once $file;
	}
} );

/**
 * Check if WooCommerce is active.
 *
 * @return bool
 */
function zaraz_wc_bridge_woocommerce_active() {
	return class_exists( 'WooCommerce' );
}

/**
 * Display admin notice if WooCommerce is not active.
 */
function zaraz_wc_bridge_wc_missing_notice() {
	?>
	<div class="notice notice-error">
		<p>
			<strong><?php esc_html_e( 'Zaraz WooCommerce Bridge', 'zaraz-wc-bridge' ); ?>:</strong>
			<?php esc_html_e( 'WooCommerce must be installed and activated for this plugin to work.', 'zaraz-wc-bridge' ); ?>
		</p>
	</div>
	<?php
}

/**
 * Initialize the plugin on plugins_loaded.
 */
function zaraz_wc_bridge_init() {
	if ( ! zaraz_wc_bridge_woocommerce_active() ) {
		add_action( 'admin_notices', __NAMESPACE__ . '\\zaraz_wc_bridge_wc_missing_notice' );
		return;
	}

	Plugin::instance();
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\zaraz_wc_bridge_init', 20 );

/**
 * Activation hook — set default options.
 */
function zaraz_wc_bridge_activate() {
	if ( ! get_option( 'zaraz_wc_bridge_settings' ) ) {
		update_option( 'zaraz_wc_bridge_settings', Settings::get_defaults() );
	}
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\\zaraz_wc_bridge_activate' );

/**
 * Deactivation hook — cleanup transients.
 */
function zaraz_wc_bridge_deactivate() {
	delete_transient( 'zaraz_wc_bridge_cache' );
}
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\zaraz_wc_bridge_deactivate' );

/**
 * Declare HPOS compatibility for WooCommerce.
 */
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );
