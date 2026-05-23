=== Zaraz WooCommerce Bridge ===
Contributors: zarazwcbridge
Tags: zaraz, cloudflare, woocommerce, ecommerce, tracking, analytics, ga4, meta pixel, facebook pixel
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
WC requires at least: 5.0
WC tested up to: 9.0
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatically generates Cloudflare Zaraz Ecommerce API compatible events from WooCommerce stores. No GTM or Stape required.

== Description ==

**Zaraz WooCommerce Bridge** is a lightweight, production-ready WordPress plugin that bridges WooCommerce ecommerce events to Cloudflare Zaraz's native `zaraz.ecommerce()` API.

= Why This Plugin? =

* **No GTM Required** — Direct integration with Cloudflare Zaraz
* **No Stape Required** — Server-side tracking handled by Zaraz
* **No Meta Pixel Plugin Required** — Zaraz auto-maps to Meta CAPI
* **Automatic Event Generation** — All ecommerce events generated from WooCommerce data
* **GA4 + Meta Compatible** — Events auto-translate through Zaraz to GA4, Meta, TikTok, and more

= Supported Events =

* Product Viewed
* Product List Viewed
* Products Searched
* Product Clicked
* Product Added
* Product Added to Wishlist
* Product Removed
* Cart Viewed
* Checkout Started
* Checkout Step Viewed / Completed
* Payment Info Entered
* Shipping Info Entered
* Order Completed
* Order Updated / Refunded / Cancelled
* Coupon Applied / Removed

= Features =

* Three transport modes: zaraz.ecommerce(), dataLayer.push(), zaraz.track()
* Configurable Zaraz script injection with loading strategies
* Event deduplication (server + client side)
* CartFlows funnel support
* SPA-safe navigation tracking
* Consent mode with CookieYes, Complianz, CookieBot integrations
* AJAX add-to-cart tracking
* Variable product support
* Debug inspector and test mode
* No jQuery dependency
* Deferred script loading
* HPOS compatible

== Installation ==

1. Upload the `zaraz-woocommerce-bridge` folder to `/wp-content/plugins/`
2. Activate the plugin through the 'Plugins' menu
3. Go to WooCommerce → Zaraz Bridge to configure settings
4. Enable E-commerce tracking in your Cloudflare Zaraz dashboard
5. Enable E-commerce for each tool (GA4, Meta Pixel, etc.) in Zaraz

= Cloudflare Zaraz Setup =

1. Log in to Cloudflare Dashboard
2. Navigate to Zaraz → Settings
3. Enable **E-commerce tracking**
4. Go to Zaraz → Tools Configuration → Third-party tools
5. Select your tool (e.g., Google Analytics 4) → Edit → Settings
6. Under Advanced, enable **E-commerce tracking**
7. Save

== Frequently Asked Questions ==

= Does this plugin replace Google Tag Manager? =

Yes. This plugin sends events directly to Cloudflare Zaraz, which then forwards them to your configured analytics tools. No GTM or tag manager is needed.

= Do I need the Meta Pixel plugin? =

No. Zaraz automatically translates ecommerce events into Meta CAPI format when the Meta Pixel tool is configured in Zaraz.

= Does this work with page caching? =

Yes. Dynamic event data is injected via `wp_localize_script()` which is compatible with page caching plugins.

= What if my site isn't proxied through Cloudflare? =

Enter the Zaraz script URL in the plugin settings (General tab). The plugin will inject the Zaraz initialization script for you.

== Changelog ==

= 1.1.0 =
* UI Overhaul: Simplified administrative settings dashboard to fully utilize standard WordPress native UI and styles.
* Performance: Removed custom fonts and heavy CSS styling, drastically speeding up loading times.

= 1.0.0 =
* Initial release
* Full Zaraz Ecommerce API support (18 events)
* Three transport modes
* CartFlows compatibility
* Consent mode integrations
* Debug inspector and test mode
* Event deduplication

== Upgrade Notice ==

= 1.0.0 =
Initial release.
