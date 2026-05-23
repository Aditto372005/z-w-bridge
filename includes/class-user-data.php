<?php
/**
 * User data extractor.
 *
 * Extracts user data to improve event match quality (Zaraz automatically hashes fields).
 *
 * @package ZarazBridge
 */

namespace ZarazBridge;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class User_Data
 */
class User_Data {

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
	 * Get normalized (but unhashed) customer info for tracking payload.
	 * Zaraz automatically hashes these fields before sending to Meta CAPI.
	 *
	 * @return array
	 */
	public function get_customer_info() {
		$data = array();

		// Get unhashed parameters.
		$fbc = $this->get_fbc_cookie();
		if ( ! empty( $fbc ) ) {
			$data['fbc'] = $fbc;
		}

		$fbp = $this->get_fbp_cookie();
		if ( ! empty( $fbp ) ) {
			$data['fbp'] = $fbp;
		}

		$external_id = $this->get_external_id();
		if ( ! empty( $external_id ) ) {
			$data['external_id'] = $this->clean_value( 'external_id', $external_id );
		}

		// (Optional) Facebook Login ID could be pulled from a third-party plugin meta.
		$fb_login_id = apply_filters( 'zaraz_wc_bridge_fb_login_id', '' );
		if ( ! empty( $fb_login_id ) ) {
			$data['facebook_login_id'] = $fb_login_id;
		}

		// Retrieve client IP and User Agent dynamically to boost Event Match Quality (EMQ).
		$ip = $this->get_client_ip();
		if ( ! empty( $ip ) ) {
			$data['client_ip_address'] = $ip;
			$data['ip_address']        = $ip;
		}

		$ua = $this->get_client_user_agent();
		if ( ! empty( $ua ) ) {
			$data['client_user_agent'] = $ua;
			$data['user_agent']        = $ua;
		}

		// Get raw PII from WC customer session or logged in user.
		$raw_pii = $this->get_raw_user_pii();

		$fields = array(
			'email'         => 'email',
			'phone'         => 'phone_number',
			'first_name'    => 'first_name',
			'last_name'     => 'last_name',
			'city'          => 'city',
			'state'         => 'state',
			'postcode'      => 'zip_code',
			'country'       => 'country',
			'date_of_birth' => 'date_of_birth',
		);

		foreach ( $fields as $raw_key => $zaraz_key ) {
			if ( ! empty( $raw_pii[ $raw_key ] ) ) {
				$cleaned = $this->clean_value( $raw_key, $raw_pii[ $raw_key ] );
				$data[ $zaraz_key ] = $cleaned;

				// Also add standard flat Conversions API short keys to guarantee auto-mapping and EMQ tick marks.
				if ( 'email' === $raw_key ) {
					$data['em'] = $cleaned;
				} elseif ( 'phone' === $raw_key ) {
					$data['ph'] = $cleaned;
				} elseif ( 'first_name' === $raw_key ) {
					$data['fn'] = $cleaned;
				} elseif ( 'last_name' === $raw_key ) {
					$data['ln'] = $cleaned;
				} elseif ( 'city' === $raw_key ) {
					$data['ct'] = $cleaned;
				} elseif ( 'state' === $raw_key ) {
					$data['st'] = $cleaned;
				} elseif ( 'postcode' === $raw_key ) {
					$data['zp']  = $cleaned;
					$data['zip'] = $cleaned;
				} elseif ( 'country' === $raw_key ) {
					$data['co'] = $cleaned;
				}
			}
		}

		return apply_filters( 'zaraz_wc_bridge_customer_info', $data );
	}

	/**
	 * Get raw PII data from WooCommerce Customer Session or WordPress User.
	 *
	 * @return array
	 */
	private function get_raw_user_pii() {
		$pii = array(
			'email'         => '',
			'phone'         => '',
			'first_name'    => '',
			'last_name'     => '',
			'city'          => '',
			'state'         => '',
			'postcode'      => '',
			'country'       => '',
			'date_of_birth' => '',
		);

		// Try to extract billing details from the order if we are on the thank you page (vital for guests).
		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			global $wp;
			$order_id = isset( $wp->query_vars['order-received'] ) ? absint( $wp->query_vars['order-received'] ) : 0;
			if ( $order_id ) {
				$order = wc_get_order( $order_id );
				if ( $order ) {
					$pii['email']      = $order->get_billing_email();
					$pii['phone']      = $order->get_billing_phone();
					$pii['first_name'] = $order->get_billing_first_name();
					$pii['last_name']  = $order->get_billing_last_name();
					$pii['city']       = $order->get_billing_city();
					$pii['state']      = $order->get_billing_state();
					$pii['postcode']   = $order->get_billing_postcode();
					$pii['country']    = $order->get_billing_country();
				}
			}
		}

		// Try WooCommerce Customer Session next (useful for guest checkouts).
		if ( empty( $pii['email'] ) && function_exists( 'WC' ) && WC()->customer ) {
			$customer = WC()->customer;
			
			$pii['email']      = $customer->get_billing_email();
			$pii['phone']      = $customer->get_billing_phone();
			$pii['first_name'] = $customer->get_billing_first_name();
			$pii['last_name']  = $customer->get_billing_last_name();
			$pii['city']       = $customer->get_billing_city();
			$pii['state']      = $customer->get_billing_state();
			$pii['postcode']   = $customer->get_billing_postcode();
			$pii['country']    = $customer->get_billing_country();
		}

		// Fallback to logged-in WordPress user data if session is empty.
		if ( empty( $pii['email'] ) && is_user_logged_in() ) {
			$user = wp_get_current_user();
			
			$pii['email']      = $user->user_email;
			$pii['first_name'] = $user->user_firstname;
			$pii['last_name']  = $user->user_lastname;

			// Fetch billing meta.
			if ( empty( $pii['phone'] ) ) {
				$pii['phone'] = get_user_meta( $user->ID, 'billing_phone', true );
			}
			if ( empty( $pii['city'] ) ) {
				$pii['city'] = get_user_meta( $user->ID, 'billing_city', true );
			}
			if ( empty( $pii['state'] ) ) {
				$pii['state'] = get_user_meta( $user->ID, 'billing_state', true );
			}
			if ( empty( $pii['postcode'] ) ) {
				$pii['postcode'] = get_user_meta( $user->ID, 'billing_postcode', true );
			}
			if ( empty( $pii['country'] ) ) {
				$pii['country'] = get_user_meta( $user->ID, 'billing_country', true );
			}
		}

		// Clean up empty values.
		return array_filter( $pii );
	}

	/**
	 * Normalize and clean values for Zaraz to process.
	 *
	 * @param string $key   Field key.
	 * @param string $value Raw value.
	 * @return string Normalized value.
	 */
	private function clean_value( $key, $value ) {
		$value = trim( $value );

		switch ( $key ) {
			case 'email':
				return strtolower( $value );
			case 'phone':
				// Strip non-numeric characters for phone number normalization.
				return preg_replace( '/[^\+0-9]/', '', $value );
			default:
				return $value;
		}
	}

	/**
	 * Retrieve Facebook Click ID (fbc) from cookies or URL query parameter.
	 *
	 * @return string
	 */
	public function get_fbc_cookie() {
		// 1. If cookie is already set, use it.
		if ( isset( $_COOKIE['_fbc'] ) ) {
			return sanitize_text_field( wp_unslash( $_COOKIE['_fbc'] ) );
		}

		// 2. If cookie is not set but fbclid is in the URL, capture, set cookie, and return.
		if ( isset( $_GET['fbclid'] ) ) {
			$fbclid = sanitize_text_field( wp_unslash( $_GET['fbclid'] ) );
			// Standard Facebook fbc format: fb.1.[creation_timestamp].[fbclid]
			$fbc_val = 'fb.1.' . time() . '.' . $fbclid;

			// Store cookie for 90 days (standard Facebook duration).
			if ( ! headers_sent() ) {
				setcookie( '_fbc', $fbc_val, time() + ( 90 * DAY_IN_SECONDS ), COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
			}
			$_COOKIE['_fbc'] = $fbc_val;

			return $fbc_val;
		}

		return '';
	}

	/**
	 * Retrieve Facebook Browser ID (fbp) from cookies or generate one natively if missing.
	 * This is critical for pure server-side tracking setups that lack client-side Meta Scripts.
	 *
	 * @return string
	 */
	public function get_fbp_cookie() {
		if ( isset( $_COOKIE['_fbp'] ) ) {
			return sanitize_text_field( wp_unslash( $_COOKIE['_fbp'] ) );
		}

		// Generate a valid, persistent standard _fbp cookie natively.
		// Format: fb.1.[creation_time_ms].[random_9_to_10_digit_number]
		$creation_time_ms = round( microtime( true ) * 1000 );
		$random_number    = rand( 1000000000, 2147483647 );
		$fbp_val          = 'fb.1.' . $creation_time_ms . '.' . $random_number;

		// Store cookie for 90 days.
		if ( ! headers_sent() ) {
			setcookie( '_fbp', $fbp_val, time() + ( 90 * DAY_IN_SECONDS ), COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
		}
		$_COOKIE['_fbp'] = $fbp_val;

		return $fbp_val;
	}

	private function get_external_id() {
		if ( is_user_logged_in() ) {
			return (string) get_current_user_id();
		}

		// Persistent Guest ID for anonymous sessions.
		$guest_id = '';
		if ( isset( $_COOKIE['_zaraz_guest_id'] ) ) {
			$guest_id = sanitize_text_field( wp_unslash( $_COOKIE['_zaraz_guest_id'] ) );
		}

		if ( empty( $guest_id ) ) {
			$guest_id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'guest_', true );
			// Store cookie for 90 days.
			if ( ! headers_sent() ) {
				setcookie( '_zaraz_guest_id', $guest_id, time() + ( 90 * DAY_IN_SECONDS ), COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
			}
			$_COOKIE['_zaraz_guest_id'] = $guest_id;
		}
		
		// Attempt to retrieve a persistent guest ID if implemented.
		return apply_filters( 'zaraz_wc_bridge_external_id', $guest_id );
	}

	/**
	 * Retrieve client IP address with proxy support.
	 *
	 * @return string
	 */
	public function get_client_ip() {
		$ip = '';
		if ( isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		} elseif ( isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$ips = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			$ip  = trim( $ips[0] );
		} elseif ( isset( $_SERVER['HTTP_X_REAL_IP'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REAL_IP'] ) );
		} elseif ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		// Clean loopback/local/private IPs so Meta doesn't reject the payload.
		if ( ! empty( $ip ) ) {
			$is_public = filter_var(
				$ip,
				FILTER_VALIDATE_IP,
				FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
			);
			if ( ! $is_public ) {
				return ''; // Clear local/private/loopback IPs
			}
		}

		return $ip;
	}

	/**
	 * Retrieve client user agent.
	 *
	 * @return string
	 */
	public function get_client_user_agent() {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	}
}
