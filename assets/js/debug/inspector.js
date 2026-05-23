/**
 * Zaraz WooCommerce Bridge — Debug Inspector
 *
 * Console debug logging, event inspector, and test utilities.
 * Only loaded when debug mode is enabled in settings.
 *
 * @package ZarazBridge
 */
(function () {
  'use strict';

  var Bridge = window.ZarazBridge || {};
  var config = window.zarazBridgeConfig || {};

  /**
   * @type {Object} Public debug API on window.ZarazBridgeDebug.
   */
  var Debug = {};

  /**
   * Get the full event log.
   * @returns {Array}
   */
  Debug.getEventLog = function () {
    return (Bridge._eventLog || []).slice();
  };

  /**
   * Get the last fired event.
   * @returns {Object|null}
   */
  Debug.getLastEvent = function () {
    var log = Bridge._eventLog || [];
    return log.length > 0 ? log[log.length - 1] : null;
  };

  /**
   * Get events filtered by name.
   * @param {string} eventName - Event name to filter by.
   * @returns {Array}
   */
  Debug.getEventsByName = function (eventName) {
    return (Bridge._eventLog || []).filter(function (e) {
      return e.event === eventName;
    });
  };

  /**
   * Get events filtered by status.
   * @param {string} status - Status to filter by.
   * @returns {Array}
   */
  Debug.getEventsByStatus = function (status) {
    return (Bridge._eventLog || []).filter(function (e) {
      return e.status === status;
    });
  };

  /**
   * Simulate firing an event (test mode only).
   * @param {string} eventName - Event name.
   * @param {Object} data - Event data.
   */
  Debug.simulateEvent = function (eventName, data) {
    console.group('%c[ZarazBridge:Debug] Simulating Event', 'color: #8b5cf6; font-weight: bold;');
    console.log('Event:', eventName);
    console.log('Data:', JSON.stringify(data, null, 2));
    console.log('Transport Mode:', config.transportMode);
    console.log('Would call:', _getTransportCall(eventName, data));
    console.groupEnd();
    Bridge.logEvent(eventName, data, 'simulated');
  };

  /**
   * Get a summary of all tracked events.
   */
  Debug.summary = function () {
    var log = Bridge._eventLog || [];
    var counts = {};
    for (var i = 0; i < log.length; i++) {
      var key = log[i].event + ' (' + log[i].status + ')';
      counts[key] = (counts[key] || 0) + 1;
    }
    console.group('%c[ZarazBridge:Debug] Event Summary', 'color: #06b6d4; font-weight: bold;');
    console.log('Total events:', log.length);
    console.table(counts);
    console.log('Config:', config);
    console.groupEnd();
  };

  /**
   * Clear the event log.
   */
  Debug.clearLog = function () {
    Bridge._eventLog = [];
    console.log('[ZarazBridge:Debug] Event log cleared.');
  };

  /**
   * Get the transport call string.
   * @param {string} eventName
   * @param {Object} data
   * @returns {string}
   */
  function _getTransportCall(eventName, data) {
    var mode = config.transportMode || 'zaraz_ecommerce';
    switch (mode) {
      case 'zaraz_ecommerce':
        return 'zaraz.ecommerce("' + eventName + '", {...})';
      case 'datalayer':
        return 'dataLayer.push({ event: "' + eventName + '", ecommerce: {...} })';
      case 'zaraz_track':
        return 'zaraz.track("' + eventName + '", {...})';
      default:
        return 'unknown';
    }
  }

  /**
   * Log initialization info.
   */
  function _logInit() {
    console.group(
      '%c🔗 Zaraz WooCommerce Bridge v' + (config.version || '1.0.0'),
      'color: #f97316; font-weight: bold; font-size: 14px;'
    );
    console.log('Transport:', config.transportMode);
    console.log('Debug:', config.debug);
    console.log('Test Mode:', config.testMode);
    console.log('Dedup:', config.dedupEnabled);
    console.log('SPA Support:', config.spaSupport);
    console.log('Enabled Events:', (config.enabledEvents || []).length);
    console.log('');
    console.log('API: window.ZarazBridgeDebug');
    console.log('  .getEventLog()     - View all events');
    console.log('  .getLastEvent()    - Last event fired');
    console.log('  .summary()         - Event summary');
    console.log('  .simulateEvent()   - Test fire an event');
    console.log('  .clearLog()        - Clear event log');
    console.groupEnd();
  }

  // Listen for errors.
  document.addEventListener('zarazBridgeError', function (e) {
    var detail = e.detail || {};
    console.error(
      '%c[ZarazBridge:Error] ✗ ' + detail.event,
      'color: #ef4444; font-weight: bold;',
      detail.error,
      detail.data
    );
  });

  // Initialize.
  Bridge.onReady(function () {
    _logInit();
  });

  window.ZarazBridgeDebug = Debug;
  window.ZarazBridge = Bridge;
})();
