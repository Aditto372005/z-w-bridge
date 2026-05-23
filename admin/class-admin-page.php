<?php
/**
 * Admin Settings Page.
 *
 * Simple and clean native settings page for the Zaraz WooCommerce Bridge.
 *
 * @package ZarazBridge
 */

namespace ZarazBridge\Admin;

use ZarazBridge\Settings;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Admin_Page
 */
class Admin_Page {

	/**
	 * Settings instance.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Current tab.
	 *
	 * @var string
	 */
	private $current_tab = 'general';

	/**
	 * Available tabs.
	 *
	 * @var array
	 */
	private $tabs = array(
		'general'  => 'General Settings',
		'browser'  => 'Browser Tracking',
		's2s'      => 'Server-to-Server (S2S)',
		'debug'    => 'Diagnostics',
		'advanced' => 'Advanced Settings',
	);

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Plugin settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
		$this->init_hooks();
	}

	/**
	 * Register hooks.
	 */
	private function init_hooks() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Add menu page under WooCommerce.
	 */
	public function add_menu_page() {
		add_submenu_page(
			'woocommerce',
			__( 'Zaraz Bridge', 'zaraz-wc-bridge' ),
			__( 'Zaraz Bridge', 'zaraz-wc-bridge' ),
			'manage_woocommerce',
			'zaraz-wc-bridge',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue admin CSS and JS.
	 *
	 * @param string $hook Page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'woocommerce_page_zaraz-wc-bridge' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'zaraz-wc-bridge-admin',
			ZARAZ_WC_BRIDGE_URL . 'admin/css/admin.css',
			array(),
			ZARAZ_WC_BRIDGE_VERSION
		);

		wp_enqueue_script(
			'zaraz-wc-bridge-admin',
			ZARAZ_WC_BRIDGE_URL . 'admin/js/admin.js',
			array(),
			ZARAZ_WC_BRIDGE_VERSION,
			true
		);
	}

	/**
	 * Register settings with WordPress Settings API.
	 */
	public function register_settings() {
		// Handle live S2S connection diagnostic test
		if ( is_admin() && isset( $_GET['page'] ) && 'zaraz-wc-bridge' === $_GET['page'] && isset( $_GET['test_s2s_connection'] ) ) {
			$test_payload = array(
				'id'         => 'test-123',
				'product_id' => 'test-123',
				'sku'        => 'TEST-SKU',
				'name'       => 'S2S Connection Test Product',
				'price'      => 9.99,
				'quantity'   => 1,
				'currency'   => $this->settings->get_currency(),
				'value'      => 9.99,
			);
			
			$s2s_path = $this->settings->get( 'zaraz_s2s_path', '/zaraz/api' );
			$url      = ( 0 === strpos( $s2s_path, 'http' ) ) ? $s2s_path : site_url( $s2s_path );
			
			$customer_data = array(
				'email'         => 'test_s2s@example.com',
				'action_source' => 'website',
			);
			$client_payload = array_merge(
				array(
					'__zarazTrack'  => 'Product Added',
					'customer_info' => $customer_data,
				),
				$test_payload,
				$customer_data
			);
			
			$body = array(
				'events' => array(
					array(
						'client' => $client_payload,
					),
				),
			);
			
			$response = wp_remote_post(
				$url,
				array(
					'method'      => 'POST',
					'timeout'     => 10,
					'redirection' => 3,
					'sslverify'   => false,
					'headers'     => array(
						'Content-Type' => 'application/json; charset=utf-8',
					),
					'body'        => wp_json_encode( $body ),
				)
			);
			
			$result = array();
			if ( is_wp_error( $response ) ) {
				$result['success'] = false;
				$result['message'] = $response->get_error_message();
			} else {
				$code = wp_remote_retrieve_response_code( $response );
				if ( $code >= 200 && $code < 300 ) {
					$result['success'] = true;
					$result['message'] = sprintf( __( 'Connection Successful! Zaraz server returned HTTP %d OK.', 'zaraz-wc-bridge' ), $code );
				} else {
					$result['success'] = false;
					$result['message'] = sprintf( __( 'Zaraz server returned HTTP %d Error. Check your HTTP Events Path configuration.', 'zaraz-wc-bridge' ), $code );
				}
			}
			
			set_transient( 'zaraz_s2s_test_result', $result, 30 );
			wp_safe_redirect( admin_url( 'admin.php?page=zaraz-wc-bridge&tab=s2s' ) );
			exit;
		}

		register_setting(
			'zaraz_wc_bridge_settings_group',
			Settings::OPTION_KEY,
			array( $this, 'sanitize_settings' )
		);
	}

	/**
	 * Sanitize settings before save.
	 *
	 * @param array $input Raw input.
	 * @return array Sanitized settings.
	 */
	public function sanitize_settings( $input ) {
		// Start with existing settings so we don't wipe fields from other tabs.
		$existing  = get_option( Settings::OPTION_KEY, Settings::get_defaults() );
		$sanitized = wp_parse_args( $existing, Settings::get_defaults() );

		// Determine which tab is being saved.
		$tab = isset( $input['current_tab'] ) ? sanitize_key( $input['current_tab'] ) : 'general';

		// --- General tab fields ---
		if ( 'general' === $tab ) {
			$sanitized['zaraz_script_url']  = isset( $input['zaraz_script_url'] ) ? sanitize_text_field( wp_unslash( $input['zaraz_script_url'] ) ) : '';
			$sanitized['store_affiliation'] = isset( $input['store_affiliation'] ) ? sanitize_text_field( $input['store_affiliation'] ) : '';
			$sanitized['brand_taxonomy']    = isset( $input['brand_taxonomy'] ) ? sanitize_key( $input['brand_taxonomy'] ) : 'pa_brand';

			$sanitized['loading_strategy'] = isset( $input['loading_strategy'] ) && array_key_exists( $input['loading_strategy'], Settings::LOADING_STRATEGIES )
				? $input['loading_strategy']
				: 'before_interactive';

			$sanitized['transport_mode'] = isset( $input['transport_mode'] ) && array_key_exists( $input['transport_mode'], Settings::TRANSPORT_MODES )
				? $input['transport_mode']
				: 'zaraz_ecommerce';
		}

		// --- Browser Tracking tab fields ---
		if ( 'browser' === $tab || 'events' === $tab ) {
			$sanitized['enabled_events'] = array();
			if ( isset( $input['enabled_events'] ) && is_array( $input['enabled_events'] ) ) {
				$valid_events = array_keys( Settings::EVENTS );
				foreach ( $input['enabled_events'] as $event_key ) {
					if ( in_array( $event_key, $valid_events, true ) ) {
						$sanitized['enabled_events'][] = $event_key;
					}
				}
			}
		}

		// --- Diagnostics tab fields ---
		if ( 'debug' === $tab ) {
			$sanitized['enable_debug']     = ! empty( $input['enable_debug'] );
			$sanitized['enable_test_mode'] = ! empty( $input['enable_test_mode'] );
		}

		// --- Advanced Settings tab fields ---
		if ( 'advanced' === $tab ) {
			$sanitized['enable_dedup']         = ! empty( $input['enable_dedup'] );
			$sanitized['enable_cartflows']     = ! empty( $input['enable_cartflows'] );
			$sanitized['enable_spa_support']   = ! empty( $input['enable_spa_support'] );
			$sanitized['enable_consent_mode']  = ! empty( $input['enable_consent_mode'] );
		}

		// --- S2S interface fields ---
		if ( 's2s' === $tab ) {
			$sanitized['enable_s2s']        = ! empty( $input['enable_s2s'] );
			$sanitized['zaraz_s2s_path']    = isset( $input['zaraz_s2s_path'] ) ? sanitize_text_field( wp_unslash( $input['zaraz_s2s_path'] ) ) : '/zaraz/api';
			$sanitized['enable_s2s_dedup']  = ! empty( $input['enable_s2s_dedup'] );
			
			$sanitized['enabled_s2s_events'] = array();
			if ( isset( $input['enabled_s2s_events'] ) && is_array( $input['enabled_s2s_events'] ) ) {
				$valid_s2s_events = array( 'product_added', 'order_completed', 'product_removed', 'coupon_applied', 'coupon_removed', 'order_refunded', 'order_cancelled', 'order_updated' );
				foreach ( $input['enabled_s2s_events'] as $event_key ) {
					if ( in_array( $event_key, $valid_s2s_events, true ) ) {
						$sanitized['enabled_s2s_events'][] = $event_key;
					}
				}
			}
		}

		return $sanitized;
	}

	/**
	 * Render the settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$this->current_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general';
		if ( ! array_key_exists( $this->current_tab, $this->tabs ) ) {
			$this->current_tab = 'general';
		}

		$all_settings   = $this->settings->get_all();
		$is_s2s_active  = ! empty( $all_settings['enable_s2s'] );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Zaraz WooCommerce Bridge', 'zaraz-wc-bridge' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Integrate WooCommerce tracking seamlessly with Cloudflare Zaraz.', 'zaraz-wc-bridge' ); ?>
				<?php if ( $is_s2s_active ) : ?>
					<span style="color: #6366f1; font-weight: bold; margin-left: 10px;">⚡ <?php esc_html_e( 'Server-to-Server Tracking Enabled', 'zaraz-wc-bridge' ); ?></span>
				<?php else : ?>
					<span style="color: #10b981; font-weight: bold; margin-left: 10px;">⚡ <?php esc_html_e( 'Browser Tracking Active', 'zaraz-wc-bridge' ); ?></span>
				<?php endif; ?>
			</p>

			<?php
			$test_result = get_transient( 'zaraz_s2s_test_result' );
			if ( $test_result ) {
				delete_transient( 'zaraz_s2s_test_result' );
				$class = $test_result['success'] ? 'notice-success' : 'notice-error';
				printf(
					'<div class="notice %s is-dismissible" style="margin-left: 0; margin-right: 0;"><p><strong>%s</strong></p></div>',
					esc_attr( $class ),
					esc_html( $test_result['message'] )
				);
			}
			?>

			<!-- Default WP Tab Navigation -->
			<?php $this->render_tabs(); ?>

			<form method="post" action="options.php" style="margin-top: 20px;">
				<?php settings_fields( 'zaraz_wc_bridge_settings_group' ); ?>
				<input type="hidden" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[current_tab]" value="<?php echo esc_attr( $this->current_tab ); ?>" />

				<div class="zaraz-bridge-tab-content">
					<?php
					switch ( $this->current_tab ) {
						case 'browser':
							$this->render_events_tab( $all_settings );
							break;
						case 's2s':
							$this->render_s2s_interface( $all_settings );
							break;
						case 'debug':
							$this->render_debug_tab( $all_settings );
							break;
						case 'advanced':
							$this->render_advanced_tab( $all_settings );
							break;
						default:
							$this->render_general_tab( $all_settings );
							break;
					}
					?>
				</div>

				<?php submit_button( __( 'Save Settings', 'zaraz-wc-bridge' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render tab navigation.
	 */
	private function render_tabs() {
		echo '<h2 class="nav-tab-wrapper" style="margin-bottom: 20px;">';
		foreach ( $this->tabs as $key => $label ) {
			$url    = admin_url( 'admin.php?page=zaraz-wc-bridge&tab=' . $key );
			$active = $this->current_tab === $key ? ' nav-tab-active' : '';
			printf(
				'<a href="%s" class="nav-tab%s">%s</a>',
				esc_url( $url ),
				esc_attr( $active ),
				esc_html( $label )
			);
		}
		echo '</h2>';
	}

	/**
	 * Render General settings tab.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_general_tab( $settings ) {
		?>
		<h2><?php esc_html_e( 'Zaraz Script Configuration', 'zaraz-wc-bridge' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'If your site is proxied through Cloudflare, Zaraz injects automatically. Otherwise, enter the script URL below.', 'zaraz-wc-bridge' ); ?>
		</p>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="zaraz_script_url"><?php esc_html_e( 'Zaraz Script URL', 'zaraz-wc-bridge' ); ?></label>
				</th>
				<td>
					<input type="text" id="zaraz_script_url"
						   name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[zaraz_script_url]"
						   value="<?php echo esc_attr( $settings['zaraz_script_url'] ?? '' ); ?>"
						   class="regular-text"
						   placeholder="/cdn-cgi/zaraz/i.js" />
					<p class="description">
						<?php esc_html_e( 'Leave empty if Cloudflare proxy auto-injects Zaraz. Example: /cdn-cgi/zaraz/i.js', 'zaraz-wc-bridge' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="loading_strategy"><?php esc_html_e( 'Loading Strategy', 'zaraz-wc-bridge' ); ?></label>
				</th>
				<td>
					<select id="loading_strategy" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[loading_strategy]">
						<?php foreach ( Settings::LOADING_STRATEGIES as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $settings['loading_strategy'] ?? 'before_interactive', $key ); ?>>
								<?php echo esc_html( $label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description">
						<?php esc_html_e( 'Determines when to load the custom helper scripts on the front end.', 'zaraz-wc-bridge' ); ?>
					</p>
				</td>
			</tr>
		</table>

		<hr />

		<h2><?php esc_html_e( 'Transport Mode', 'zaraz-wc-bridge' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Choose how events are sent to Zaraz. Mode A (zaraz.ecommerce) is recommended for automatic GA4/Meta/TikTok mapping.', 'zaraz-wc-bridge' ); ?>
		</p>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Transport Mode', 'zaraz-wc-bridge' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><span><?php esc_html_e( 'Transport Mode', 'zaraz-wc-bridge' ); ?></span></legend>
						<?php foreach ( Settings::TRANSPORT_MODES as $key => $label ) : ?>
							<label style="display: block; margin-bottom: 8px;">
								<input type="radio" name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[transport_mode]"
									   value="<?php echo esc_attr( $key ); ?>"
									   <?php checked( $settings['transport_mode'] ?? 'zaraz_ecommerce', $key ); ?> />
								<span><?php echo esc_html( $label ); ?></span>
							</label>
						<?php endforeach; ?>
					</fieldset>
				</td>
			</tr>
		</table>

		<hr />

		<h2><?php esc_html_e( 'Store Configuration', 'zaraz-wc-bridge' ); ?></h2>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="store_affiliation"><?php esc_html_e( 'Store Affiliation', 'zaraz-wc-bridge' ); ?></label>
				</th>
				<td>
					<input type="text" id="store_affiliation"
						   name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[store_affiliation]"
						   value="<?php echo esc_attr( $settings['store_affiliation'] ?? '' ); ?>"
						   class="regular-text"
						   placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" />
					<p class="description">
						<?php esc_html_e( 'Store name sent with order events. Defaults to site name.', 'zaraz-wc-bridge' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="brand_taxonomy"><?php esc_html_e( 'Brand Taxonomy', 'zaraz-wc-bridge' ); ?></label>
				</th>
				<td>
					<input type="text" id="brand_taxonomy"
						   name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[brand_taxonomy]"
						   value="<?php echo esc_attr( $settings['brand_taxonomy'] ?? 'pa_brand' ); ?>"
						   class="regular-text"
						   placeholder="pa_brand" />
					<p class="description">
						<?php esc_html_e( 'Product taxonomy used for the brand field. Common: pa_brand, pwb-brand.', 'zaraz-wc-bridge' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render Events settings tab.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_events_tab( $settings ) {
		$enabled = $settings['enabled_events'] ?? array_keys( Settings::EVENTS );
		?>
		<h2><?php esc_html_e( 'Ecommerce Events', 'zaraz-wc-bridge' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Enable or disable individual Zaraz ecommerce events. Disabled events will not be tracked.', 'zaraz-wc-bridge' ); ?>
		</p>

		<p style="margin: 15px 0;">
			<button type="button" class="button zaraz-bridge-select-all"><?php esc_html_e( 'Select All', 'zaraz-wc-bridge' ); ?></button>
			<button type="button" class="button zaraz-bridge-deselect-all"><?php esc_html_e( 'Deselect All', 'zaraz-wc-bridge' ); ?></button>
		</p>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enabled Events', 'zaraz-wc-bridge' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><span><?php esc_html_e( 'Enabled Events', 'zaraz-wc-bridge' ); ?></span></legend>
						<div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 12px; margin-top: 5px;">
							<?php foreach ( Settings::EVENTS as $key => $label ) : ?>
								<label style="display: flex; align-items: flex-start; gap: 8px;">
									<input type="checkbox"
										   name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enabled_events][]"
										   value="<?php echo esc_attr( $key ); ?>"
										   <?php checked( in_array( $key, $enabled, true ) ); ?>
										   class="zaraz-bridge-event-checkbox" />
									<span>
										<strong><?php echo esc_html( $label ); ?></strong><br />
										<code style="font-size: 11px; color: #64748b; background: none; padding: 0;"><?php echo esc_html( $key ); ?></code>
									</span>
								</label>
							<?php endforeach; ?>
						</div>
					</fieldset>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render Debug settings tab.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_debug_tab( $settings ) {
		?>
		<h2><?php esc_html_e( 'Debug & Testing Settings', 'zaraz-wc-bridge' ); ?></h2>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Debug Mode', 'zaraz-wc-bridge' ); ?></th>
				<td>
					<label for="enable_debug">
						<input type="checkbox" id="enable_debug"
							   name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_debug]"
							   value="1"
							   <?php checked( $settings['enable_debug'] ?? false ); ?> />
						<?php esc_html_e( 'Enables console logging and loads the event inspector (window.ZarazBridgeDebug).', 'zaraz-wc-bridge' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Test Mode', 'zaraz-wc-bridge' ); ?></th>
				<td>
					<label for="enable_test_mode">
						<input type="checkbox" id="enable_test_mode"
							   name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_test_mode]"
							   value="1"
							   <?php checked( $settings['enable_test_mode'] ?? false ); ?> />
						<?php esc_html_e( 'Events are logged to console but NOT sent to Zaraz. Use for validation.', 'zaraz-wc-bridge' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<hr />

		<h3><?php esc_html_e( 'Browser Console API Reference', 'zaraz-wc-bridge' ); ?></h3>
		<p class="description" style="margin-bottom: 15px;">
			<?php esc_html_e( 'When Debug Mode is enabled, the following functions can be used in your browser\'s console for real-time validation:', 'zaraz-wc-bridge' ); ?>
		</p>
		
		<ul style="list-style-type: disc; padding-left: 20px; line-height: 1.6;">
			<li><code>ZarazBridgeDebug.getEventLog()</code> — <?php esc_html_e( 'Retrieves logs of all captured eCommerce events.', 'zaraz-wc-bridge' ); ?></li>
			<li><code>ZarazBridgeDebug.getLastEvent()</code> — <?php esc_html_e( 'Retrieves the most recent eCommerce event metadata.', 'zaraz-wc-bridge' ); ?></li>
			<li><code>ZarazBridgeDebug.summary()</code> — <?php esc_html_e( 'Outputs a summary table of tracked events in the console.', 'zaraz-wc-bridge' ); ?></li>
			<li><code>ZarazBridgeDebug.simulateEvent( "Product Added", { ... } )</code> — <?php esc_html_e( 'Simulates triggering an eCommerce tracking event client-side.', 'zaraz-wc-bridge' ); ?></li>
		</ul>
		<?php
	}

	/**
	 * Render Advanced settings tab (Normal/Client-Side mode, S2S configurations removed).
	 *
	 * @param array $settings Current settings.
	 */
	private function render_advanced_tab( $settings ) {
		?>
		<h2><?php esc_html_e( 'Event Deduplication', 'zaraz-wc-bridge' ); ?></h2>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable Deduplication', 'zaraz-wc-bridge' ); ?></th>
				<td>
					<label for="enable_dedup">
						<input type="checkbox" id="enable_dedup"
							   name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_dedup]"
							   value="1"
							   <?php checked( $settings['enable_dedup'] ?? true ); ?> />
						<?php esc_html_e( 'Prevents duplicate events from page refreshes and AJAX retries.', 'zaraz-wc-bridge' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<hr />

		<h2><?php esc_html_e( 'Compatibility Settings', 'zaraz-wc-bridge' ); ?></h2>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'CartFlows Support', 'zaraz-wc-bridge' ); ?></th>
				<td>
					<label for="enable_cartflows">
						<input type="checkbox" id="enable_cartflows"
							   name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_cartflows]"
							   value="1"
							   <?php checked( $settings['enable_cartflows'] ?? false ); ?> />
						<?php esc_html_e( 'Enable tracking for CartFlows funnels, upsells, and downsells.', 'zaraz-wc-bridge' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'SPA Support', 'zaraz-wc-bridge' ); ?></th>
				<td>
					<label for="enable_spa_support">
						<input type="checkbox" id="enable_spa_support"
							   name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_spa_support]"
							   value="1"
							   <?php checked( $settings['enable_spa_support'] ?? false ); ?> />
						<?php esc_html_e( 'Monitors URL changes for single-page application themes. Enable if using headless WooCommerce or SPA themes.', 'zaraz-wc-bridge' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Consent Mode', 'zaraz-wc-bridge' ); ?></th>
				<td>
					<label for="enable_consent_mode">
						<input type="checkbox" id="enable_consent_mode"
							   name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_consent_mode]"
							   value="1"
							   <?php checked( $settings['enable_consent_mode'] ?? false ); ?> />
						<?php esc_html_e( 'Requires user consent before sending events. Integrates with Zaraz Consent API, CookieYes, and Complianz.', 'zaraz-wc-bridge' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<hr />

		<h3><?php esc_html_e( 'Developer Action & Filter Hooks', 'zaraz-wc-bridge' ); ?></h3>
		<p class="description" style="margin-bottom: 15px;">
			<?php esc_html_e( 'Integrate your own custom code with the Zaraz Bridge plugin using these native PHP hooks:', 'zaraz-wc-bridge' ); ?>
		</p>
		
		<ul style="list-style-type: disc; padding-left: 20px; line-height: 1.6;">
			<li><code>zaraz_wc_bridge_product_data</code> — <?php esc_html_e( 'Filter to modify the product tracking object before transmission.', 'zaraz-wc-bridge' ); ?></li>
			<li><code>zaraz_wc_bridge_order_data</code> — <?php esc_html_e( 'Filter to customize the order confirmation parameters passed to Zaraz.', 'zaraz-wc-bridge' ); ?></li>
			<li><code>zaraz_wc_bridge_script_url</code> — <?php esc_html_e( 'Filter to programmatically override the injected Zaraz script URL.', 'zaraz-wc-bridge' ); ?></li>
			<li><code>zaraz_wc_bridge_js_config</code> — <?php esc_html_e( 'Filter to append properties to the client-side configuration array.', 'zaraz-wc-bridge' ); ?></li>
			<li><code>zaraz_wc_bridge_consent_granted</code> — <?php esc_html_e( 'Filter to inject custom business logic overriding standard tracking consent.', 'zaraz-wc-bridge' ); ?></li>
		</ul>
		<?php
	}

	/**
	 * Render the Server-to-Server tracking settings page.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_s2s_interface( $settings ) {
		$enabled_s2s    = $settings['enabled_s2s_events'] ?? array();
		$is_s2s_enabled = ! empty( $settings['enable_s2s'] );
		?>
		<h2><?php esc_html_e( 'Server-to-Server (S2S) Tracking', 'zaraz-wc-bridge' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Direct server-side event tracking sends ecommerce actions straight from your server to Cloudflare Zaraz Events API, bypassing ad-blockers and improving data reliability.', 'zaraz-wc-bridge' ); ?>
		</p>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable S2S Tracking', 'zaraz-wc-bridge' ); ?></th>
				<td>
					<label for="enable_s2s">
						<input type="checkbox" id="enable_s2s"
							   name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_s2s]"
							   value="1"
							   <?php checked( $is_s2s_enabled ); ?> />
						<strong><?php esc_html_e( 'Activate S2S Direct Backend Pipeline', 'zaraz-wc-bridge' ); ?></strong>
					</label>
					<p class="description">
						<?php esc_html_e( 'Activate to bypass client-side event tracking for server-handled actions and route transactions directly via server.', 'zaraz-wc-bridge' ); ?>
					</p>
				</td>
			</tr>
			<?php if ( $is_s2s_enabled ) : ?>
				<tr>
					<th scope="row">
						<label for="zaraz_s2s_path"><?php esc_html_e( 'Zaraz HTTP Events Path', 'zaraz-wc-bridge' ); ?></label>
					</th>
					<td>
						<input type="text" id="zaraz_s2s_path"
							   name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[zaraz_s2s_path]"
							   value="<?php echo esc_attr( $settings['zaraz_s2s_path'] ?? '/zaraz/api' ); ?>"
							   class="regular-text"
							   placeholder="/zaraz/api" />
						<p class="description">
							<?php esc_html_e( 'The specific endpoint set up under Zaraz Endpoints in Cloudflare dashboard. Defaults to: /zaraz/api', 'zaraz-wc-bridge' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Server-Side Deduplication', 'zaraz-wc-bridge' ); ?></th>
					<td>
						<label for="enable_s2s_dedup">
							<input type="checkbox" id="enable_s2s_dedup"
								   name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enable_s2s_dedup]"
								   value="1"
								   <?php checked( $settings['enable_s2s_dedup'] ?? true ); ?> />
							<?php esc_html_e( 'Avoids duplicate tracking of S2S purchase conversions.', 'zaraz-wc-bridge' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Enabled S2S Events', 'zaraz-wc-bridge' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><span><?php esc_html_e( 'Enabled S2S Events', 'zaraz-wc-bridge' ); ?></span></legend>
							<div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 12px; margin-top: 5px;">
								<?php 
								$s2s_events_labels = array(
									'order_completed' => 'Purchase (Order Completed)',
									'product_added'   => 'AddToCart (Product Added)',
									'product_removed' => 'RemoveFromCart (Product Removed)',
									'coupon_applied'  => 'ApplyCoupon (Coupon Applied)',
									'coupon_removed'  => 'RemoveCoupon (Coupon Removed)',
									'order_refunded'  => 'Refund (Order Refunded)',
									'order_cancelled' => 'OrderCancelled (Order Cancelled)',
									'order_updated'   => 'OrderUpdated (Order Updated)',
								);
								foreach ( $s2s_events_labels as $key => $label ) : 
								?>
									<label style="display: flex; align-items: flex-start; gap: 8px;">
										<input type="checkbox"
											   name="<?php echo esc_attr( Settings::OPTION_KEY ); ?>[enabled_s2s_events][]"
											   value="<?php echo esc_attr( $key ); ?>"
											   <?php checked( in_array( $key, $enabled_s2s, true ) ); ?>
											   class="zaraz-bridge-event-checkbox" />
										<span>
											<strong><?php echo esc_html( $label ); ?></strong><br />
											<code style="font-size: 11px; color: #64748b; background: none; padding: 0;"><?php echo esc_html( $key ); ?></code>
										</span>
									</label>
								<?php endforeach; ?>
							</div>
						</fieldset>
					</td>
				</tr>
			<?php endif; ?>
		</table>

		<?php if ( $is_s2s_enabled ) : ?>
			<hr />
			<h2><?php esc_html_e( 'S2S Connectivity Diagnostics', 'zaraz-wc-bridge' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Verify the routing link between your WordPress backend and Cloudflare Zaraz Events API by triggering a mock tracking request.', 'zaraz-wc-bridge' ); ?>
			</p>
			
			<div style="margin-top: 15px; padding: 15px; border: 1px solid #ccd0d4; background: #fff; border-radius: 4px;">
				<h4 style="margin: 0 0 10px 0;"><?php esc_html_e( 'Run Connection Diagnostics', 'zaraz-wc-bridge' ); ?></h4>
				<p style="margin: 0 0 15px 0;" class="description">
					<?php esc_html_e( 'This will dispatch a mock "AddToCart" S2S event to your configured path and verify the HTTP response code.', 'zaraz-wc-bridge' ); ?>
				</p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=zaraz-wc-bridge&test_s2s_connection=1' ) ); ?>" class="button button-secondary">
					<?php esc_html_e( 'Test S2S Connection', 'zaraz-wc-bridge' ); ?>
				</a>
			</div>
		<?php else : ?>
			<div style="margin-top: 20px; padding: 20px; text-align: center; border: 1px dashed #ccd0d4; background: #fafafa; border-radius: 4px;">
				<span class="dashicons dashicons-cloud" style="font-size: 32px; width: 32px; height: 32px; color: #94a3b8; margin-bottom: 8px;"></span>
				<h3 style="margin: 0; font-size: 14px; color: #334155;"><?php esc_html_e( 'Server-to-Server Tracking is Disabled', 'zaraz-wc-bridge' ); ?></h3>
				<p class="description" style="max-width: 460px; margin: 8px auto 0;">
					<?php esc_html_e( 'Toggle the S2S switch above and click Save Settings to unlock robust direct backend dispatches and connection testing.', 'zaraz-wc-bridge' ); ?>
				</p>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Get a human-readable transport mode label.
	 *
	 * @return string
	 */
	private function get_transport_label() {
		$mode = $this->settings->get_transport_mode();
		switch ( $mode ) {
			case 'zaraz_ecommerce':
				return 'zaraz.ecommerce()';
			case 'datalayer':
				return 'dataLayer';
			case 'zaraz_track':
				return 'zaraz.track()';
			default:
				return $mode;
		}
	}
}
