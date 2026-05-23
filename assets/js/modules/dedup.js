/**
 * Zaraz WooCommerce Bridge — Client-Side Deduplication Module
 *
 * Prevents duplicate event firing using sessionStorage.
 * Handles page refresh, SPA navigation, and order completion dedup.
 *
 * @package ZarazBridge
 */
(function () {
  'use strict';

  var Bridge = window.ZarazBridge || {};
  var config = window.zarazBridgeConfig || {};
  Bridge.Dedup = {};

  /** @type {string} Storage prefix. */
  var PREFIX = 'zaraz_dedup_';

  /** @type {Object} TTL per event type in ms. */
  var TTL = {
    'Product Viewed': 30000,        // 30s — same product view.
    'Product List Viewed': 30000,
    'Cart Viewed': 15000,           // 15s — cart refresh.
    'Checkout Started': 60000,      // 60s — checkout page.
    'Checkout Step Viewed': 30000,
    'Order Completed': 86400000,    // 24h — order should never re-fire.
    'Products Searched': 10000,     // 10s — same search.
    _default: 5000,                 // 5s default.
  };

  /**
   * Check whether an event should fire (not a duplicate).
   *
   * @param {string} eventName - Event name.
   * @param {Object} data - Event data.
   * @returns {boolean} True if the event should fire.
   */
  Bridge.Dedup.shouldFire = function (eventName, data) {
    if (!config.dedupEnabled) return true;

    var fingerprint = _getFingerprint(eventName, data);
    var key = PREFIX + fingerprint;

    try {
      var stored = sessionStorage.getItem(key);
      if (stored) {
        var timestamp = parseInt(stored, 10);
        var ttl = TTL[eventName] || TTL._default;

        if (Date.now() - timestamp < ttl) {
          if (config.debug) {
            console.log('[ZarazBridge:Dedup] Blocked duplicate:', eventName, fingerprint);
          }
          return false;
        }
      }

      // Mark as fired.
      sessionStorage.setItem(key, Date.now().toString());
      return true;
    } catch (e) {
      // sessionStorage unavailable — allow all events.
      return true;
    }
  };

  /**
   * Clear page-view dedup entries (called on SPA navigation).
   */
  Bridge.Dedup.clearPageViewEntries = function () {
    var pageViewEvents = ['Product Viewed', 'Product List Viewed', 'Cart Viewed',
                          'Checkout Started', 'Products Searched'];
    try {
      for (var i = 0; i < sessionStorage.length; i++) {
        var key = sessionStorage.key(i);
        if (key && key.indexOf(PREFIX) === 0) {
          for (var j = 0; j < pageViewEvents.length; j++) {
            if (key.indexOf(_slugify(pageViewEvents[j])) !== -1) {
              sessionStorage.removeItem(key);
              i--; // Adjust index after removal.
              break;
            }
          }
        }
      }
    } catch (e) { /* storage unavailable */ }
  };

  /**
   * Generate a fingerprint for an event.
   *
   * @param {string} eventName - Event name.
   * @param {Object} data - Event data.
   * @returns {string}
   */
  function _getFingerprint(eventName, data) {
    var parts = [_slugify(eventName)];

    // Add identifying data for the fingerprint.
    if (data) {
      if (data.order_id) parts.push('o' + data.order_id);
      if (data.product_id) parts.push('p' + data.product_id);
      if (data.query) parts.push('q' + data.query.substring(0, 20));
      if (data.step) parts.push('s' + data.step);
    }

    return parts.join('_');
  }

  /**
   * Slugify an event name.
   *
   * @param {string} str - String to slugify.
   * @returns {string}
   */
  function _slugify(str) {
    return str.toLowerCase().replace(/\s+/g, '_').replace(/[^a-z0-9_]/g, '');
  }

  window.ZarazBridge = Bridge;
})();
