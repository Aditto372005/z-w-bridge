# Zaraz WooCommerce Bridge

**Automatically generate Cloudflare Zaraz Ecommerce API compatible events from WooCommerce stores — no GTM, Stape, or Meta Pixel plugins required.**

## Overview

This plugin bridges WooCommerce ecommerce events to Cloudflare Zaraz's native `zaraz.ecommerce()` API. Zaraz then automatically translates these events into the correct format for your configured analytics tools (GA4, Meta CAPI, TikTok, Pinterest, etc.).

## Requirements

- WordPress 5.8+
- WooCommerce 5.0+
- PHP 7.4+
- Cloudflare Zaraz (free plan supported)

## Installation

1. Upload the `zaraz-woocommerce-bridge` folder to `/wp-content/plugins/`
2. Activate the plugin in WordPress → Plugins
3. Navigate to **WooCommerce → Zaraz Bridge** to configure
4. In Cloudflare Dashboard: Zaraz → Settings → Enable **E-commerce tracking**
5. In Cloudflare Dashboard: Zaraz → Tools → [Your Tool] → Settings → Enable **E-commerce tracking**

### Non-Cloudflare Proxied Sites

If your site is **not** proxied through Cloudflare, enter your Zaraz script URL in the General settings tab:

```
/cdn-cgi/zaraz/i.js
```

Choose a loading strategy:
- **Before Interactive** — Loads first, no defer (recommended)
- **After Interactive** — Loads with defer
- **Lazy Onload** — Loads after page load

## Supported Events

| Event | Trigger |
|-------|---------|
| Product Viewed | Single product page |
| Product List Viewed | Shop / category pages |
| Products Searched | Search results |
| Product Clicked | Click on product link |
| Product Added | Add to cart (AJAX + form) |
| Product Added to Wishlist | YITH Wishlist integration |
| Product Removed | Remove from cart |
| Cart Viewed | Cart page |
| Checkout Started | Checkout page |
| Checkout Step Viewed | Step progression |
| Checkout Step Completed | Step completion |
| Payment Info Entered | Payment method selection |
| Shipping Info Entered | Shipping fields completion |
| Order Completed | Thank-you page |
| Order Updated | Admin status change |
| Order Refunded | Admin refund |
| Order Cancelled | Order cancellation |
| Coupon Applied | Coupon applied |
| Coupon Removed | Coupon removed |

## Transport Modes

| Mode | Method | Use Case |
|------|--------|----------|
| **A** (Recommended) | `zaraz.ecommerce()` | Native Zaraz — auto-maps to all tools |
| **B** | `dataLayer.push()` | Zaraz DataLayer compatibility mode |
| **C** | `zaraz.track()` | Custom event mapping via Zaraz triggers |

## Event Schema

Events use the official Zaraz parameter schema:

```javascript
zaraz.ecommerce("Product Added", {
  product_id: "29",
  sku: "GG-1KG",
  name: "Gawa Ghee 1kg",
  category: "Ghee",
  brand: "Gawa",
  variant: "Size: 1kg",
  price: 1700,
  quantity: 1,
  currency: "BDT",
  value: 1700
});

zaraz.ecommerce("Order Completed", {
  order_id: "ORD123",
  checkout_id: "abc-123-def",
  affiliation: "My Store",
  total: 1700,
  revenue: 1500,
  shipping: 100,
  tax: 100,
  discount: 0,
  coupon: "SUMMER10",
  currency: "BDT",
  payment_type: "bKash",
  products: [{
    product_id: "29",
    sku: "GG-1KG",
    name: "Gawa Ghee 1kg",
    category: "Ghee",
    price: 1700,
    quantity: 1
  }]
});
```

## Deduplication

- **Server-side**: Order meta `_zaraz_tracked` prevents duplicate Order Completed events
- **Client-side**: `sessionStorage`-based fingerprinting with per-event TTL
- **Order refresh protection**: Both server and client prevent re-firing on thank-you page refresh

## Debug Mode

Enable in Settings → Debug tab. Provides:

- Console group logging for every event
- `window.ZarazBridgeDebug` API:
  - `.getEventLog()` — All fired events
  - `.getLastEvent()` — Most recent event
  - `.summary()` — Event count table
  - `.simulateEvent(name, data)` — Test firing
  - `.getEventsByName(name)` — Filter by name
  - `.getEventsByStatus(status)` — Filter by status

## Developer Hooks

### PHP Filters

```php
// Modify product data
add_filter('zaraz_wc_bridge_product_data', function($data, $product, $quantity, $position) {
    $data['custom_field'] = 'value';
    return $data;
}, 10, 4);

// Modify order data
add_filter('zaraz_wc_bridge_order_data', function($data, $order) {
    return $data;
}, 10, 2);

// Modify cart data
add_filter('zaraz_wc_bridge_cart_data', function($data) {
    return $data;
});

// Override Zaraz script URL
add_filter('zaraz_wc_bridge_script_url', function($url) {
    return '/cdn-cgi/zaraz/i.js';
});

// Custom consent check
add_filter('zaraz_wc_bridge_consent_granted', function($granted) {
    return my_custom_consent_check();
});

// Modify JS config
add_filter('zaraz_wc_bridge_js_config', function($config) {
    return $config;
});
```

### JavaScript Events

```javascript
// Listen for transport errors
document.addEventListener('zarazBridgeError', function(e) {
    console.log('Event failed:', e.detail.event, e.detail.error);
});

// Manual consent update
document.dispatchEvent(new CustomEvent('zarazBridgeConsentUpdate', {
    detail: { granted: true }
}));
```

## Compatibility

- ✅ WooCommerce 5.0 – 9.0
- ✅ WordPress 5.8 – 6.7
- ✅ WooCommerce HPOS (High-Performance Order Storage)
- ✅ CartFlows funnels
- ✅ Elementor themes
- ✅ YITH WooCommerce Wishlist
- ✅ Variable / Grouped / Subscription products
- ✅ AJAX add-to-cart
- ✅ Page caching plugins
- ✅ CookieYes, Complianz, CookieBot

## Architecture

```
zaraz-woocommerce-bridge/
├── zaraz-woocommerce-bridge.php    # Bootstrap + autoloader
├── uninstall.php                   # Clean uninstall
├── includes/
│   ├── class-plugin.php            # Singleton orchestrator
│   ├── class-settings.php          # Settings API
│   ├── class-product-data.php      # Product data extraction
│   ├── class-order-data.php        # Order data extraction
│   ├── class-cart-data.php         # Cart data extraction
│   ├── class-event-dispatcher.php  # WC hooks + JS injection
│   ├── class-deduplication.php     # Server-side dedup
│   ├── class-cartflows-compat.php  # CartFlows integration
│   └── class-consent.php          # Consent mode
├── admin/
│   ├── class-admin-page.php        # Settings page
│   ├── css/admin.css               # Admin styles
│   └── js/admin.js                 # Admin logic
└── assets/js/
    ├── zaraz-bridge.js             # Main entry point
    ├── modules/
    │   ├── transport.js            # Transport abstraction
    │   ├── product-events.js       # Product tracking
    │   ├── cart-events.js          # Cart tracking
    │   ├── checkout-events.js      # Checkout tracking
    │   ├── order-events.js         # Order tracking
    │   ├── search-events.js        # Search tracking
    │   ├── coupon-events.js        # Coupon tracking
    │   └── dedup.js                # Client dedup
    └── debug/
        └── inspector.js            # Debug inspector
```

## License

GPL-2.0-or-later
