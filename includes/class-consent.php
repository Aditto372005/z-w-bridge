<?php
/**
 * Consent mode handler.
 *
 * Integrates with cookie consent plugins and the Zaraz Consent API
 * to control when tracking events are allowed to fire.
 *
 * @package ZarazBridge
 */

namespace ZarazBridge;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Consent
 */
class Consent {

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

		if ( $this->settings->get( 'enable_consent_mode' ) ) {
			$this->init_hooks();
		}
	}

	/**
	 * Register consent-related hooks.
	 */
	private function init_hooks() {
		// Output consent configuration JS.
		add_action( 'wp_head', array( $this, 'output_consent_config' ), 2 );

		// Integration hooks for specific consent plugins.
		$this->init_cookieyes_integration();
		$this->init_complianz_integration();
		$this->init_cookiebot_integration();
	}

	/**
	 * Output consent configuration to frontend.
	 */
	public function output_consent_config() {
		?>
		<script>
		/**
		 * Zaraz WooCommerce Bridge Consent Handler.
		 * Set window.ZarazBridgeConsent = true to allow tracking.
		 * Set window.ZarazBridgeConsent = false to block tracking.
		 */
		window.ZarazBridgeConsent = <?php echo wp_json_encode( $this->is_consent_granted() ); ?>;

		// Listen for consent changes.
		document.addEventListener('zarazBridgeConsentUpdate', function(e) {
			window.ZarazBridgeConsent = !!(e.detail && e.detail.granted);
		});
		</script>
		<?php
	}

	/**
	 * Check if consent has been granted (server-side check).
	 *
	 * @return bool
	 */
	public function is_consent_granted() {
		/**
		 * Filter to override the consent check.
		 *
		 * @param bool $granted Whether consent is granted.
		 */
		$granted = apply_filters( 'zaraz_wc_bridge_consent_granted', null );

		if ( null !== $granted ) {
			return (bool) $granted;
		}

		// If no consent plugin integration returns a definitive answer,
		// default to true (opt-out model).
		return true;
	}

	/**
	 * CookieYes integration.
	 */
	private function init_cookieyes_integration() {
		if ( ! class_exists( 'Cookie_Law_Info' ) && ! defined( 'CLI_PLUGIN_BASENAME' ) ) {
			return;
		}

		add_action( 'wp_footer', function () {
			?>
			<script>
			if (typeof getCkyConsent === 'function') {
				window.ZarazBridgeConsent = getCkyConsent('analytics');
				document.addEventListener('cookieyes_consent_update', function(e) {
					if (e.detail && typeof e.detail.accepted !== 'undefined') {
						window.ZarazBridgeConsent = e.detail.accepted.indexOf('analytics') !== -1;
					}
				});
			}
			</script>
			<?php
		} );
	}

	/**
	 * Complianz integration.
	 */
	private function init_complianz_integration() {
		if ( ! defined( 'CMPLZ_PLUGIN_FILE' ) ) {
			return;
		}

		add_action( 'wp_footer', function () {
			?>
			<script>
			document.addEventListener('cmplz_fire_categories', function(e) {
				if (e.detail && e.detail.categories) {
					window.ZarazBridgeConsent = e.detail.categories.indexOf('statistics') !== -1 ||
					                            e.detail.categories.indexOf('marketing') !== -1;
				}
			});
			document.addEventListener('cmplz_revoke', function() {
				window.ZarazBridgeConsent = false;
			});
			</script>
			<?php
		} );
	}

	/**
	 * CookieBot integration.
	 */
	private function init_cookiebot_integration() {
		if ( ! defined( 'COOKIEBOT_PLUGIN_DIR' ) && ! function_exists( 'cookiebot_active' ) ) {
			return;
		}

		add_action( 'wp_footer', function () {
			?>
			<script>
			window.addEventListener('CookiebotOnAccept', function() {
				if (typeof Cookiebot !== 'undefined' && Cookiebot.consent) {
					window.ZarazBridgeConsent = Cookiebot.consent.statistics || Cookiebot.consent.marketing;
				}
			});
			window.addEventListener('CookiebotOnDecline', function() {
				window.ZarazBridgeConsent = false;
			});
			</script>
			<?php
		} );
	}
}
