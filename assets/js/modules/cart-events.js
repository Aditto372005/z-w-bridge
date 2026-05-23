/**
 * Zaraz WooCommerce Bridge — Cart Events Module
 *
 * Handles Product Added, Product Removed, and Cart Viewed events.
 * Listens to WooCommerce AJAX add-to-cart and cart update events.
 *
 * @package ZarazBridge
 */
(function () {
  'use strict';

  var Bridge = window.ZarazBridge || {};
  var config = window.zarazBridgeConfig || {};
  Bridge.CartEvents = {};

  Bridge.CartEvents.init = function () {
    _initAddToCart();
    _initRemoveFromCart();
    _initCartUpdated();
  };

  // Timestamp of last sent Product Added — prevents double-fire.
  var _lastSentAt = 0;

  /**
   * Product Added — listen to WC AJAX add-to-cart via jQuery event
   * OR intercept XHR (fallback when jQuery unavailable).
   */
  function _initAddToCart() {
    if (!Bridge.isEventEnabled('product_added')) return;
    if (config.enableS2S && config.s2sEvents && config.s2sEvents.indexOf('product_added') !== -1) return;

    if (typeof jQuery !== 'undefined') {
      // jQuery event from WooCommerce (classic AJAX add-to-cart).
      jQuery(document.body).on('added_to_cart', function (e, fragments) {
        if (fragments && fragments.zaraz_product_added) {
          _sendProductAdded(fragments.zaraz_product_added);
        }
      });
    }

    // Always run XHR and Fetch interceptors as a bulletproof global fallback for modern AJAX drawers & fetch.
    _interceptAjaxAddToCart();
    _interceptFetchAddToCart();

    // Single product page form submit (non-AJAX).
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form || !form.classList.contains('cart')) return;

      var addBtn = form.querySelector('[name="add-to-cart"]');
      if (!addBtn) return;

      var data = _extractFormProductData(form);
      if (data) {
        try {
          sessionStorage.setItem('zaraz_pending_add', JSON.stringify(data));
        } catch (err) { /* storage unavailable */ }
      }
    });

    // Check for pending add-to-cart from previous page submit.
    _checkPendingAdd();
  }

  /**
   * Send Product Added with double-fire protection.
   */
  function _sendProductAdded(data) {
    var now = Date.now();
    // Ignore if fired within last 2 seconds (same action, different listener).
    if (now - _lastSentAt < 2000) {
      if (config.debug) {
        console.log('[ZarazBridge:Cart] Duplicate Product Added blocked (within 2s)');
      }
      return;
    }
    _lastSentAt = now;

    if (Bridge.Dedup && !Bridge.Dedup.shouldFire('Product Added', data)) return;
    Bridge.Transport.send('Product Added', data);
  }

  /**
   * Check if current page is checkout or cart (don't re-fire Product Added here).
   */
  function _isCheckoutOrCartPage() {
    var body = document.body;
    if (!body) return false;
    return body.classList.contains('woocommerce-checkout') ||
           body.classList.contains('woocommerce-cart') ||
           !!document.querySelector('form.checkout') ||
           !!document.querySelector('.woocommerce-cart-form');
  }

  /**
   * Intercept XMLHttpRequest for AJAX add-to-cart when jQuery isn't used.
   */
  function _interceptAjaxAddToCart() {
    var origOpen = XMLHttpRequest.prototype.open;
    var origSend = XMLHttpRequest.prototype.send;

    XMLHttpRequest.prototype.open = function (method, url) {
      this._zarazUrl = url;
      return origOpen.apply(this, arguments);
    };

    XMLHttpRequest.prototype.send = function (body) {
      var xhr = this;
      var url = xhr._zarazUrl || '';

      if (url.indexOf('wc-ajax=') !== -1 || url.indexOf('add-to-cart=') !== -1) {
        xhr.addEventListener('load', function () {
          try {
            var resp = JSON.parse(xhr.responseText);
            if (resp && resp.zaraz_product_added) {
              _sendProductAdded(resp.zaraz_product_added);
            }
          } catch (e) { /* not JSON */ }
        });
      }

      return origSend.apply(this, arguments);
    };
  }

  /**
   * Intercept window.fetch for modern AJAX add-to-cart and blocks.
   */
  function _interceptFetchAddToCart() {
    if (typeof window.fetch !== 'function') return;

    var origFetch = window.fetch;
    window.fetch = function () {
      var args = arguments;
      var url = '';
      if (typeof args[0] === 'string') {
        url = args[0];
      } else if (args[0] && typeof args[0] === 'object' && args[0].url) {
        url = args[0].url;
      }

      return origFetch.apply(this, args).then(function (response) {
        if (url.indexOf('wc-ajax=') !== -1 || url.indexOf('add-to-cart=') !== -1) {
          try {
            response.clone().json().then(function (resp) {
              if (resp && resp.zaraz_product_added) {
                _sendProductAdded(resp.zaraz_product_added);
              }
            }).catch(function () {});
          } catch (err) {}
        }
        return response;
      });
    };
  }

  /**
   * Check for pending add-to-cart event from form submission.
   */
  function _checkPendingAdd() {
    try {
      var pending = sessionStorage.getItem('zaraz_pending_add');
      if (pending) {
        sessionStorage.removeItem('zaraz_pending_add');
        var data = JSON.parse(pending);
        Bridge.Transport.send('Product Added', data);
      }
    } catch (e) { /* storage unavailable */ }
  }

  /**
   * Extract product data from a WC add-to-cart form.
   */
  function _extractFormProductData(form) {
    var productId = form.querySelector('[name="add-to-cart"]');
    var quantity = form.querySelector('[name="quantity"]');
    var variationId = form.querySelector('[name="variation_id"]');

    if (!productId) return null;

    var data = {
      id: String(productId.value),
      product_id: String(productId.value),
      quantity: quantity ? parseInt(quantity.value, 10) || 1 : 1,
      currency: config.currency || 'USD',
    };

    if (variationId && variationId.value) {
      data.variant = variationId.value;
    }

    // Try to get name from page title or product title.
    var titleEl = document.querySelector('.product_title') ||
                  document.querySelector('h1.entry-title');
    if (titleEl) data.name = titleEl.textContent.trim();

    // Try to get price.
    var priceEl = document.querySelector('.single_variation_wrap .woocommerce-Price-amount') ||
                  document.querySelector('p.price .woocommerce-Price-amount');
    if (priceEl) {
      var price = 0;
      var cleanText = priceEl.textContent.replace(/[^\d.,]/g, '');
      if (cleanText.indexOf(',') !== -1 && cleanText.indexOf('.') !== -1) {
        price = parseFloat(cleanText.replace(/,/g, '')) || 0;
      } else if (cleanText.indexOf(',') !== -1) {
        var parts = cleanText.split(',');
        if (parts[1] && parts[1].length === 2) {
          price = parseFloat(cleanText.replace(',', '.')) || 0;
        } else {
          price = parseFloat(cleanText.replace(/,/g, '')) || 0;
        }
      } else {
        price = parseFloat(cleanText) || 0;
      }
      data.price = price;
      data.value = data.price * data.quantity;
    }

    data.products = [
      {
        id: data.id,
        product_id: data.product_id,
        name: data.name || '',
        price: data.price || 0,
        quantity: data.quantity || 1
      }
    ];

    return data;
  }

  /**
   * Product Removed — listen to WC cart remove clicks.
   */
  function _initRemoveFromCart() {
    if (!Bridge.isEventEnabled('product_removed')) return;
    if (config.enableS2S && config.s2sEvents && config.s2sEvents.indexOf('product_removed') !== -1) return;

    document.addEventListener('click', function (e) {
      var removeLink = e.target.closest ? e.target.closest('.remove') : null;
      if (!removeLink) return;

      // Check if it's in cart context.
      if (!removeLink.closest('.woocommerce-cart-form, .widget_shopping_cart, .cart_list')) return;

      var productId = removeLink.getAttribute('data-product_id');
      var productName = removeLink.getAttribute('aria-label') || '';
      // Clean up aria-label like 'Remove Gawa Ghee 1kg from cart'.
      productName = productName.replace(/^Remove\s+/i, '').replace(/\s+from\s+cart$/i, '');

      var data = {
        id: productId ? String(productId) : '',
        product_id: productId ? String(productId) : '',
        name: productName,
        currency: config.currency || 'USD',
        action_source: 'website',
      };

      Bridge.Transport.send('Product Removed', data);
    });

    // jQuery event.
    if (typeof jQuery !== 'undefined') {
      jQuery(document.body).on('removed_from_cart', function () {
        // Event already handled via click listener above.
      });
    }
  }

  /**
   * Listen for cart updates (quantity changes).
   */
  function _initCartUpdated() {
    if (typeof jQuery !== 'undefined') {
      jQuery(document.body).on('updated_cart_totals', function () {
        if (config.debug) {
          console.log('[ZarazBridge:Cart] Cart totals updated');
        }
      });
    }
  }

  Bridge.onReady(Bridge.CartEvents.init);
  window.ZarazBridge = Bridge;
})();
