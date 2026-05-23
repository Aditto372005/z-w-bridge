/**
 * Zaraz WooCommerce Bridge — Search Events Module
 *
 * Handles Products Searched event (server-injected, with SPA support).
 *
 * @package ZarazBridge
 */
(function () {
  'use strict';

  var Bridge = window.ZarazBridge || {};
  var config = window.zarazBridgeConfig || {};
  Bridge.SearchEvents = {};

  Bridge.SearchEvents.init = function () {
    _initSearchTracking();
  };

  /**
   * Track search form submissions (SPA/live search support).
   */
  function _initSearchTracking() {
    if (!Bridge.isEventEnabled('products_searched')) return;

    // Listen for search form submissions.
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form) return;

      var searchInput = form.querySelector('input[name="s"]');
      var postType = form.querySelector('input[name="post_type"]');

      if (searchInput && searchInput.value) {
        // Only track product searches.
        if (postType && postType.value === 'product') {
          Bridge.Transport.send('Products Searched', {
            query: searchInput.value.trim(),
          });
        }
        // Also check if it's a WC search form.
        if (form.classList.contains('woocommerce-product-search')) {
          Bridge.Transport.send('Products Searched', {
            query: searchInput.value.trim(),
          });
        }
      }
    });

    // Live/AJAX search support (e.g., SearchWP, Relevanssi).
    var debounceTimer;
    document.addEventListener('input', function (e) {
      var target = e.target;
      if (!target || target.tagName !== 'INPUT') return;

      var form = target.closest('.woocommerce-product-search, .dgwt-wcas-search-form');
      if (!form) return;

      clearTimeout(debounceTimer);
      debounceTimer = setTimeout(function () {
        if (target.value && target.value.length >= 3) {
          Bridge.Transport.send('Products Searched', {
            query: target.value.trim(),
          });
        }
      }, 1500);
    });
  }

  Bridge.onReady(Bridge.SearchEvents.init);
  window.ZarazBridge = Bridge;
})();
