/**
 * Zaraz WooCommerce Bridge — Coupon Events Module
 *
 * Handles Coupon Applied and Coupon Removed custom events.
 * These are NOT official Zaraz ecommerce events, so they use
 * zaraz.track() regardless of transport mode.
 *
 * @package ZarazBridge
 */
(function () {
  'use strict';

  var Bridge = window.ZarazBridge || {};
  var config = window.zarazBridgeConfig || {};
  Bridge.CouponEvents = {};

  Bridge.CouponEvents.init = function () {
    _initCouponApply();
    _initCouponRemove();
  };

  /**
   * Track coupon application via AJAX.
   */
  function _initCouponApply() {
    if (!Bridge.isEventEnabled('coupon_applied')) return;

    // Listen for WC apply coupon form.
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form) return;

      var couponInput = form.querySelector('#coupon_code, [name="coupon_code"]');
      if (couponInput && couponInput.value) {
        // Will fire after page reload; server-side handles via session queue.
        if (config.debug) {
          console.log('[ZarazBridge:Coupon] Coupon apply detected:', couponInput.value);
        }
      }
    });

    // AJAX coupon application (WC triggers this jQuery event).
    if (typeof jQuery !== 'undefined') {
      jQuery(document.body).on('applied_coupon', function (e, couponCode) {
        if (couponCode) {
          Bridge.Transport.send('Coupon Applied', {
            coupon: couponCode,
            currency: config.currency || 'USD',
          });
        }
      });
    }
  }

  /**
   * Track coupon removal.
   */
  function _initCouponRemove() {
    if (!Bridge.isEventEnabled('coupon_removed')) return;

    // Listen for remove coupon link clicks.
    document.addEventListener('click', function (e) {
      var target = e.target;
      if (!target) return;

      var link = target.closest ? target.closest('.woocommerce-remove-coupon') : null;
      if (link) {
        var couponCode = link.getAttribute('data-coupon');
        if (couponCode) {
          Bridge.Transport.send('Coupon Removed', {
            coupon: couponCode,
            currency: config.currency || 'USD',
          });
        }
      }
    });

    // jQuery event.
    if (typeof jQuery !== 'undefined') {
      jQuery(document.body).on('removed_coupon', function (e, couponCode) {
        if (couponCode) {
          Bridge.Transport.send('Coupon Removed', {
            coupon: couponCode,
            currency: config.currency || 'USD',
          });
        }
      });
    }
  }

  Bridge.onReady(Bridge.CouponEvents.init);
  window.ZarazBridge = Bridge;
})();
