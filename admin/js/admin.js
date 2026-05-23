/**
 * Zaraz WooCommerce Bridge — Admin UI Logic
 *
 * Tab switching, select all/deselect all, and toggle interactions.
 *
 * @package ZarazBridge
 */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    _initSelectAll();
    _initDeselectAll();
  });

  /**
   * Select All events button.
   */
  function _initSelectAll() {
    var btn = document.querySelector('.zaraz-bridge-select-all');
    if (!btn) return;

    btn.addEventListener('click', function () {
      var checkboxes = document.querySelectorAll('.zaraz-bridge-event-checkbox');
      for (var i = 0; i < checkboxes.length; i++) {
        checkboxes[i].checked = true;
      }
    });
  }

  /**
   * Deselect All events button.
   */
  function _initDeselectAll() {
    var btn = document.querySelector('.zaraz-bridge-deselect-all');
    if (!btn) return;

    btn.addEventListener('click', function () {
      var checkboxes = document.querySelectorAll('.zaraz-bridge-event-checkbox');
      for (var i = 0; i < checkboxes.length; i++) {
        checkboxes[i].checked = false;
      }
    });
  }
})();
