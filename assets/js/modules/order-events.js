/**
 * Zaraz WooCommerce Bridge — Order Events Module
 *
 * Handles Order Completed deduplication on thank-you page.
 * Server-injected data is processed by the main bridge;
 * this module handles client-side order dedup.
 *
 * @package ZarazBridge
 */
(function () {
  'use strict';

  var Bridge = window.ZarazBridge || {};
  var config = window.zarazBridgeConfig || {};
  Bridge.OrderEvents = {};

  Bridge.OrderEvents.init = function () {
    // Order Completed is server-injected.
    // This module ensures no duplicate on refresh.
    _initOrderDedup();
  };

  /**
   * Client-side order completion dedup using sessionStorage.
   */
  function _initOrderDedup() {
    if (!Bridge.isEventEnabled('order_completed')) return;
    if (!config.dedupEnabled) return;

    // The main bridge processes server events; we hook into it
    // to mark orders as tracked client-side.
    var origSend = Bridge.Transport.send;
    Bridge.Transport.send = function (eventName, data) {
      if (eventName === 'Order Completed' && data && data.order_id) {
        var key = 'zaraz_order_' + data.order_id;
        try {
          if (sessionStorage.getItem(key)) {
            if (config.debug) {
              console.warn('[ZarazBridge:Order] Duplicate order prevented:', data.order_id);
            }
            Bridge.logEvent(eventName, data, 'deduplicated');
            return;
          }
          sessionStorage.setItem(key, Date.now().toString());
        } catch (e) { /* storage unavailable */ }
      }
      return origSend.call(Bridge.Transport, eventName, data);
    };
  }

  Bridge.onReady(Bridge.OrderEvents.init);
  window.ZarazBridge = Bridge;
})();
