/**
 * Zaraz WooCommerce Bridge — Product Events Module
 *
 * Handles Product Clicked and Product Added to Wishlist events.
 *
 * @package ZarazBridge
 */
(function () {
  'use strict';

  var Bridge = window.ZarazBridge || {};
  var config = window.zarazBridgeConfig || {};
  Bridge.ProductEvents = {};

  Bridge.ProductEvents.init = function () {
    _initProductClicked();
    _initWishlist();
  };

  function _initProductClicked() {
    if (!Bridge.isEventEnabled('product_clicked')) return;

    document.addEventListener('click', function (e) {
      var link = _findProductLink(e.target);
      if (!link) return;
      var container = _findProductContainer(link);
      if (!container) return;
      var data = _extractData(container);
      if (data) Bridge.Transport.send('Product Clicked', data);
    });
  }

  function _findProductLink(el) {
    var cur = el, d = 0;
    while (cur && d < 8) {
      if (cur.tagName === 'A') {
        var href = cur.getAttribute('href') || '';
        if (cur.classList.contains('woocommerce-loop-product__link') ||
            cur.classList.contains('woocommerce-LoopProduct-link') ||
            href.indexOf('/product/') !== -1) {
          return cur;
        }
      }
      cur = cur.parentElement; d++;
    }
    return null;
  }

  function _findProductContainer(el) {
    var cur = el, d = 0;
    while (cur && d < 10) {
      if (cur.classList && (cur.classList.contains('product') ||
          cur.classList.contains('e-loop-item'))) return cur;
      cur = cur.parentElement; d++;
    }
    return null;
  }

  function _extractData(el) {
    var id = el.getAttribute('data-product-id') || el.getAttribute('data-id');
    if (!id) {
      var m = (el.className || '').match(/post-(\d+)/);
      if (m) id = m[1];
    }
    if (!id) return null;

    var name = '';
    var titleEl = el.querySelector('.woocommerce-loop-product__title') ||
                  el.querySelector('h2') || el.querySelector('h3');
    if (titleEl) name = titleEl.textContent.trim();

    var price = 0;
    var priceEl = el.querySelector('.woocommerce-Price-amount');
    if (priceEl) {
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
    }

    return { id: String(id), product_id: String(id), name: name, price: price, currency: config.currency || 'USD', action_source: 'website' };
  }

  function _initWishlist() {
    if (!Bridge.isEventEnabled('product_added_to_wishlist')) return;
    if (typeof jQuery !== 'undefined') {
      jQuery(document.body).on('added_to_wishlist', function (e, el, data) {
        var payload = { currency: config.currency || 'USD', action_source: 'website' };
        if (data && data.product_id) payload.product_id = String(data.product_id);
        Bridge.Transport.send('Product Added to Wishlist', payload);
      });
    }
  }

  Bridge.onReady(Bridge.ProductEvents.init);
  window.ZarazBridge = Bridge;
})();
