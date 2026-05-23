/**
 * Zaraz WooCommerce Bridge — Transport Layer
 *
 * Abstraction for sending events via zaraz.ecommerce(), dataLayer.push(), or zaraz.track().
 * Includes Zaraz availability polling and event queue for pre-load events.
 *
 * @package ZarazBridge
 */
(function () {
  'use strict';

  var Bridge = window.ZarazBridge || {};
  var config = window.zarazBridgeConfig || {};

  /**
   * @type {Object} Transport module namespace.
   */
  Bridge.Transport = Bridge.Transport || {};

  var Transport = Bridge.Transport;

  /** @type {Array} Queue for events sent before Zaraz is ready. */
  var _queue = [];

  /** @type {boolean} Whether the transport is ready. */
  var _ready = false;

  /** @type {number} Max wait time for Zaraz (ms). */
  var MAX_WAIT = 5000;

  /** @type {number} Poll interval (ms). */
  var POLL_INTERVAL = 100;

  /**
   * Send an ecommerce event through the configured transport.
   *
   * @param {string} eventName - Zaraz event name (e.g., "Product Added").
   * @param {Object} data - Event parameters.
   */
  Transport.send = function (eventName, data) {
    // Test mode: log but don't send.
    if (config.testMode) {
      _logTestMode(eventName, data);
      Bridge.logEvent(eventName, data, 'test_mode');
      return;
    }

    // Consent check.
    if (config.consentRequired && !_hasConsent()) {
      if (config.debug) {
        console.warn('[ZarazBridge:Transport] Consent not granted, skipping:', eventName);
      }
      Bridge.logEvent(eventName, data, 'consent_blocked');
      return;
    }

    // Check if transport is available.
    if (!_isTransportReady()) {
      _queue.push({ event: eventName, data: data });
      _waitForTransport();
      return;
    }

    _dispatch(eventName, data);
  };

  /**
   * Dispatch event to the configured transport.
   *
   * @param {string} eventName - Event name.
   * @param {Object} data - Event data.
   */
  function _dispatch(eventName, data) {
    var mode = config.transportMode || 'zaraz_ecommerce';

    try {
      switch (mode) {
        case 'zaraz_ecommerce':
          _sendViaEcommerce(eventName, data);
          break;

        case 'datalayer':
          _sendViaDataLayer(eventName, data);
          break;

        case 'zaraz_track':
          _sendViaTrack(eventName, data);
          break;

        default:
          _sendViaEcommerce(eventName, data);
      }

      Bridge.logEvent(eventName, data, 'sent');

      if (config.debug) {
        console.log(
          '%c[ZarazBridge] ✓ ' + eventName,
          'color: #22c55e; font-weight: bold;',
          data
        );
      }
    } catch (err) {
      Bridge.logEvent(eventName, data, 'error');

      if (config.debug) {
        console.error('[ZarazBridge:Transport] Error dispatching "' + eventName + '":', err);
      }

      // Emit custom event for error reporting.
      _emitError(eventName, data, err);
    }
  }

  /**
   * Mode A: Send via zaraz.ecommerce() — native Zaraz E-commerce API.
   *
   * @param {string} eventName - Event name.
   * @param {Object} data - Event data.
   */
  function _sendViaEcommerce(eventName, data) {
    if (typeof window.zaraz === 'undefined' || typeof window.zaraz.ecommerce !== 'function') {
      throw new Error('zaraz.ecommerce() is not available');
    }
    window.zaraz.ecommerce(eventName, data);
  }

  /**
   * Mode B: Send via dataLayer.push() — Zaraz DataLayer compatibility.
   *
   * @param {string} eventName - Event name.
   * @param {Object} data - Event data.
   */
  function _sendViaDataLayer(eventName, data) {
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({
      event: eventName,
      ecommerce: data,
    });
  }

  /**
   * Mode C: Send via zaraz.track() — custom event tracking.
   *
   * @param {string} eventName - Event name.
   * @param {Object} data - Event data.
   */
  function _sendViaTrack(eventName, data) {
    if (typeof window.zaraz === 'undefined' || typeof window.zaraz.track !== 'function') {
      throw new Error('zaraz.track() is not available');
    }
    window.zaraz.track(eventName, data);
  }

  /**
   * Check if the chosen transport method is ready.
   *
   * @returns {boolean}
   */
  function _isTransportReady() {
    var mode = config.transportMode || 'zaraz_ecommerce';

    switch (mode) {
      case 'zaraz_ecommerce':
        return (
          typeof window.zaraz !== 'undefined' &&
          typeof window.zaraz.ecommerce === 'function'
        );

      case 'datalayer':
        // dataLayer is always available (we create it if needed).
        return true;

      case 'zaraz_track':
        return (
          typeof window.zaraz !== 'undefined' &&
          typeof window.zaraz.track === 'function'
        );

      default:
        return true;
    }
  }

  /**
   * Wait for the transport to become available, then flush queue.
   */
  function _waitForTransport() {
    if (_ready) {
      return;
    }

    var elapsed = 0;
    var interval = setInterval(function () {
      elapsed += POLL_INTERVAL;

      if (_isTransportReady()) {
        _ready = true;
        clearInterval(interval);
        _flushQueue();
        return;
      }

      if (elapsed >= MAX_WAIT) {
        clearInterval(interval);

        if (config.debug) {
          console.warn(
            '[ZarazBridge:Transport] Timed out waiting for transport. ' +
              _queue.length +
              ' events in queue.'
          );
        }

        // Fallback: try dataLayer for queued events.
        var mode = config.transportMode || 'zaraz_ecommerce';
        if (mode !== 'datalayer') {
          if (config.debug) {
            console.warn('[ZarazBridge:Transport] Falling back to dataLayer for queued events.');
          }
          _flushQueueViaDataLayer();
        }
      }
    }, POLL_INTERVAL);
  }

  /**
   * Flush all queued events.
   */
  function _flushQueue() {
    var queued = _queue.splice(0);
    for (var i = 0; i < queued.length; i++) {
      _dispatch(queued[i].event, queued[i].data);
    }
  }

  /**
   * Flush queued events via dataLayer as fallback.
   */
  function _flushQueueViaDataLayer() {
    window.dataLayer = window.dataLayer || [];
    var queued = _queue.splice(0);
    for (var i = 0; i < queued.length; i++) {
      window.dataLayer.push({
        event: queued[i].event,
        ecommerce: queued[i].data,
      });
      Bridge.logEvent(queued[i].event, queued[i].data, 'fallback_datalayer');
    }
  }

  /**
   * Check consent status.
   *
   * @returns {boolean}
   */
  function _hasConsent() {
    // Check Zaraz consent API.
    if (typeof window.zaraz !== 'undefined' && typeof window.zaraz.consent === 'function') {
      try {
        return !!window.zaraz.consent();
      } catch (e) {
        // Zaraz consent API might not be set up.
      }
    }

    // Check generic consent flag.
    if (typeof window.ZarazBridgeConsent !== 'undefined') {
      return !!window.ZarazBridgeConsent;
    }

    // Check cookie consent integrations.
    // CookieYes.
    if (typeof window.getCkyConsent === 'function') {
      return window.getCkyConsent('analytics');
    }

    // Default: assume consent granted if no consent tool detected.
    return true;
  }

  /**
   * Log event in test mode.
   *
   * @param {string} eventName - Event name.
   * @param {Object} data - Event data.
   */
  function _logTestMode(eventName, data) {
    console.log(
      '%c[ZarazBridge:TEST] 🧪 ' + eventName,
      'color: #f59e0b; font-weight: bold; font-size: 13px;',
      '\n',
      JSON.stringify(data, null, 2)
    );
  }

  /**
   * Emit a custom DOM event for error reporting.
   *
   * @param {string} eventName - Event name.
   * @param {Object} data - Event data.
   * @param {Error} error - The error.
   */
  function _emitError(eventName, data, error) {
    try {
      var customEvent = new CustomEvent('zarazBridgeError', {
        detail: {
          event: eventName,
          data: data,
          error: error.message,
          timestamp: new Date().toISOString(),
        },
      });
      document.dispatchEvent(customEvent);
    } catch (e) {
      // Swallow — CustomEvent might not be supported in very old browsers.
    }
  }

  window.ZarazBridge = Bridge;
})();
