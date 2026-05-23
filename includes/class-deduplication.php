<?php
/**
 * Server-side deduplication.
 *
 * Prevents duplicate event firing using WooCommerce order meta
 * and transient-based session tracking.
 *
 * @package ZarazBridge
 */

namespace ZarazBridge;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Deduplication
 */
class Deduplication {

	/**
	 * Settings instance.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Order meta key for tracking status.
	 */
	const ORDER_META_KEY = '_zaraz_tracked';

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Plugin settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Check if an order has already been tracked.
	 *
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	public function is_order_tracked( $order_id ) {
		if ( ! $this->settings->get( 'enable_s2s_dedup', true ) ) {
			return false;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return false;
		}

		return 'yes' === $order->get_meta( self::ORDER_META_KEY );
	}

	/**
	 * Mark an order as tracked.
	 *
	 * @param int $order_id Order ID.
	 */
	public function mark_order_tracked( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$order->update_meta_data( self::ORDER_META_KEY, 'yes' );
		$order->update_meta_data( '_zaraz_tracked_at', current_time( 'mysql' ) );
		$order->save();
	}

	/**
	 * Check if a general event has been recently fired (transient-based).
	 *
	 * @param string $event_key   Event identifier.
	 * @param int    $ttl_seconds Time-to-live in seconds.
	 * @return bool True if the event was recently fired.
	 */
	public function is_event_recent( $event_key, $ttl_seconds = 30 ) {
		if ( ! $this->settings->get( 'enable_dedup' ) ) {
			return false;
		}

		$transient_key = 'zaraz_evt_' . md5( $event_key );
		return false !== get_transient( $transient_key );
	}

	/**
	 * Mark an event as recently fired.
	 *
	 * @param string $event_key   Event identifier.
	 * @param int    $ttl_seconds Time-to-live in seconds.
	 */
	public function mark_event_fired( $event_key, $ttl_seconds = 30 ) {
		$transient_key = 'zaraz_evt_' . md5( $event_key );
		set_transient( $transient_key, time(), $ttl_seconds );
	}

	/**
	 * Reset tracking status for an order (useful for debugging).
	 *
	 * @param int $order_id Order ID.
	 */
	public function reset_order_tracking( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$order->delete_meta_data( self::ORDER_META_KEY );
		$order->delete_meta_data( '_zaraz_tracked_at' );
		$order->save();
	}
}
