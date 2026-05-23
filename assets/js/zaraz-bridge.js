/**
 * Zaraz WooCommerce Bridge — Main Entry Point
 *
 * Lightweight, no-jQuery frontend tracking bridge.
 * Reads server-injected event data and attaches DOM/AJAX listeners.
 *
 * @package ZarazBridge
 * @version 1.0.0
 */
(function () {
  'use strict';

  // Bail if already initialized (SPA protection).
  if (window.ZarazBridge && window.ZarazBridge._initialized) {
    return;
  }

  /**
   * @type {Object} Main bridge namespace.
   */
  window.ZarazBridge = window.ZarazBridge || {};

  var Bridge = window.ZarazBridge;
  var config = window.zarazBridgeConfig || {};

  Bridge._initialized = false;
  Bridge._eventLog = [];
  Bridge.config = config;

  /**
   * Check if a specific event is enabled in config.
   *
   * @param {string} eventKey - Event key (snake_case).
   * @returns {boolean}
   */
  Bridge.isEventEnabled = function (eventKey) {
    if (!config.enabledEvents || !Array.isArray(config.enabledEvents)) {
      return true;
    }
    return config.enabledEvents.indexOf(eventKey) !== -1;
  };

  /**
   * Log an event to the internal event log.
   *
   * @param {string} eventName - Zaraz event name.
   * @param {Object} data - Event data.
   * @param {string} status - 'sent', 'blocked', 'error'.
   */
  Bridge.logEvent = function (eventName, data, status) {
    var entry = {
      event: eventName,
      data: data,
      status: status || 'sent',
      timestamp: new Date().toISOString(),
    };

    Bridge._eventLog.push(entry);

    // Keep log size manageable.
    if (Bridge._eventLog.length > 100) {
      Bridge._eventLog.shift();
    }
  };

  /**
   * Initialize the bridge — fire page-load events and attach listeners.
   */
  Bridge.init = function () {
    if (Bridge._initialized) {
      return;
    }

    Bridge._initialized = true;

    // Wait for modules to load, then process.
    Bridge._readyCallbacks = Bridge._readyCallbacks || [];

    // Process server-injected events.
    Bridge._processServerEvents();

    // Fire module ready callbacks.
    Bridge._fireReadyCallbacks();

    // SPA support: listen for URL changes.
    if (config.spaSupport) {
      Bridge._initSpaSupport();
    }
  };

  /**
   * Register a callback to run when bridge is ready.
   *
   * @param {Function} fn - Callback function.
   */
  Bridge.onReady = function (fn) {
    if (Bridge._initialized) {
      fn();
    } else {
      Bridge._readyCallbacks = Bridge._readyCallbacks || [];
      Bridge._readyCallbacks.push(fn);
    }
  };

  /**
   * Fire all registered ready callbacks.
   */
  Bridge._fireReadyCallbacks = function () {
    var callbacks = Bridge._readyCallbacks || [];
    for (var i = 0; i < callbacks.length; i++) {
      try {
        callbacks[i]();
      } catch (e) {
        if (config.debug) {
          console.error('[ZarazBridge] Ready callback error:', e);
        }
      }
    }
    Bridge._readyCallbacks = [];
  };

  /**
   * Read and process server-injected events from JSON script tag.
   */
  Bridge._processServerEvents = function () {
    var scriptEl = document.getElementById('zaraz-wc-bridge-events');
    if (!scriptEl) {
      if (config.debug) {
        console.log('%c[ZarazBridge] No queued server events found on this page load.', 'color: #94a3b8;');
      }
      return;
    }

    try {
      var events = JSON.parse(scriptEl.textContent);
      if (!Array.isArray(events)) {
        if (config.debug) {
          console.error('[ZarazBridge] Queued events script block is not a valid JSON array.');
        }
        return;
      }

      if (config.debug && events.length > 0) {
        console.log('%c[ZarazBridge] Found ' + events.length + ' server-queued events to dispatch:', 'color: #3b82f6; font-weight: bold;', events);
      }

      for (var i = 0; i < events.length; i++) {
        var evt = events[i];
        if (evt && evt.event && evt.data) {
          // Check dedup before firing.
          if (Bridge.Dedup && !Bridge.Dedup.shouldFire(evt.event, evt.data)) {
            Bridge.logEvent(evt.event, evt.data, 'deduplicated');
            if (config.debug) {
              console.warn('[ZarazBridge:Dedup] Blocked duplicate event execution:', evt.event, evt.data);
            }
            continue;
          }

          Bridge.Transport.send(evt.event, evt.data);
        }
      }
    } catch (e) {
      if (config.debug) {
        console.error('[ZarazBridge] Error parsing server events:', e);
      }
    }
  };

  /**
   * Initialize SPA support — watch for URL changes.
   */
  Bridge._initSpaSupport = function () {
    var lastUrl = location.href;

    // Intercept pushState/replaceState.
    var origPush = history.pushState;
    var origReplace = history.replaceState;

    history.pushState = function () {
      origPush.apply(this, arguments);
      Bridge._onUrlChange(lastUrl);
      lastUrl = location.href;
    };

    history.replaceState = function () {
      origReplace.apply(this, arguments);
      Bridge._onUrlChange(lastUrl);
      lastUrl = location.href;
    };

    window.addEventListener('popstate', function () {
      Bridge._onUrlChange(lastUrl);
      lastUrl = location.href;
    });
  };

  /**
   * Handle URL change for SPA mode.
   *
   * @param {string} previousUrl - The URL before the change.
   */
  Bridge._onUrlChange = function (previousUrl) {
    if (config.debug) {
      console.log('[ZarazBridge] SPA navigation detected:', previousUrl, '->', location.href);
    }

    // Clear page-view dedup entries.
    if (Bridge.Dedup) {
      Bridge.Dedup.clearPageViewEntries();
    }
  };

  /**
   * Initialize when DOM is ready.
   */
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      // Small delay to ensure all module scripts are loaded.
      setTimeout(Bridge.init, 50);
    });
  } else {
    setTimeout(Bridge.init, 50);
  }
})();
