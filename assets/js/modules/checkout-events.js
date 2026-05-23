/**
 * Zaraz WooCommerce Bridge — Checkout Events Module
 *
 * Handles Checkout Started, Checkout Step Viewed/Completed,
 * Payment Info Entered, and Shipping Info Entered events.
 *
 * @package ZarazBridge
 */
(function () {
  'use strict';

  var Bridge = window.ZarazBridge || {};
  var config = window.zarazBridgeConfig || {};
  Bridge.CheckoutEvents = {};

  var _currentStep = 1;
  var _paymentTracked = false;
  var _shippingTracked = false;

  Bridge.CheckoutEvents.init = function () {
    // Only run on checkout page.
    if (!document.querySelector('form.checkout, .woocommerce-checkout')) return;

    _initCheckoutUpdated();
    _initPaymentInfo();
    _initShippingInfo();
    _initStepTracking();
  };

  /**
   * Listen for WC updated_checkout event (AJAX checkout refresh).
   */
  function _initCheckoutUpdated() {
    if (typeof jQuery === 'undefined') return;

    jQuery(document.body).on('updated_checkout', function () {
      if (config.debug) {
        console.log('[ZarazBridge:Checkout] Checkout updated');
      }
    });
  }

  /**
   * Payment Info Entered — payment method selection.
   */
  function _initPaymentInfo() {
    if (!Bridge.isEventEnabled('payment_info_entered')) return;

    document.addEventListener('change', function (e) {
      var target = e.target;
      if (!target) return;

      // Payment method radio buttons.
      if (target.name === 'payment_method') {
        if (_paymentTracked) return;
        _paymentTracked = true;

        var label = '';
        var labelEl = document.querySelector('label[for="' + target.id + '"]');
        if (labelEl) label = labelEl.textContent.trim();

        Bridge.Transport.send('Payment Info Entered', {
          payment_type: label || target.value,
          step: 3,
          currency: config.currency || 'USD',
        });
      }
    });

    // jQuery event for Stripe/payment gateway changes.
    if (typeof jQuery !== 'undefined') {
      jQuery(document.body).on('payment_method_selected', function () {
        if (_paymentTracked) return;
        _paymentTracked = true;

        var checked = document.querySelector('input[name="payment_method"]:checked');
        if (checked) {
          var label = '';
          var labelEl = document.querySelector('label[for="' + checked.id + '"]');
          if (labelEl) label = labelEl.textContent.trim();

          Bridge.Transport.send('Payment Info Entered', {
            payment_type: label || checked.value,
            step: 3,
            currency: config.currency || 'USD',
          });
        }
      });
    }
  }

  /**
   * Shipping Info Entered — shipping fields completion detection.
   */
  function _initShippingInfo() {
    if (!Bridge.isEventEnabled('shipping_info_entered')) return;

    var shippingFields = ['billing_city', 'billing_postcode', 'billing_country',
                          'shipping_city', 'shipping_postcode', 'shipping_country'];

    document.addEventListener('change', function (e) {
      var target = e.target;
      if (!target || !target.id) return;

      if (shippingFields.indexOf(target.id) !== -1 && !_shippingTracked) {
        // Check if key shipping fields are filled.
        var country = document.getElementById('billing_country') ||
                      document.getElementById('shipping_country');
        var postcode = document.getElementById('billing_postcode') ||
                       document.getElementById('shipping_postcode');

        if (country && country.value && postcode && postcode.value) {
          _shippingTracked = true;
          Bridge.Transport.send('Shipping Info Entered', {
            step: 2,
            currency: config.currency || 'USD',
          });
        }
      }
    });
  }

  /**
   * Checkout step tracking via section visibility/interaction.
   */
  function _initStepTracking() {
    if (!Bridge.isEventEnabled('checkout_step_viewed') &&
        !Bridge.isEventEnabled('checkout_step_completed')) return;

    // Track step completion when user moves between sections.
    var sections = document.querySelectorAll('.woocommerce-checkout .col2-set .col-1, ' +
      '.woocommerce-checkout .col2-set .col-2, ' +
      '#order_review');

    for (var i = 0; i < sections.length; i++) {
      (function (section, stepNum) {
        section.addEventListener('focusin', function () {
          if (stepNum > _currentStep) {
            // Previous step completed.
            if (Bridge.isEventEnabled('checkout_step_completed')) {
              Bridge.Transport.send('Checkout Step Completed', { step: _currentStep });
            }

            _currentStep = stepNum;

            if (Bridge.isEventEnabled('checkout_step_viewed')) {
              Bridge.Transport.send('Checkout Step Viewed', { step: stepNum });
            }
          }
        });
      })(sections[i], i + 1);
    }
  }

  Bridge.onReady(Bridge.CheckoutEvents.init);
  window.ZarazBridge = Bridge;
})();
