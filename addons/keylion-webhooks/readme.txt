=== KeyLion - Webhooks (Add-On) ===
Contributors: keylion
Tags: license keys, woocommerce, webhooks, integration, automation
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce, keylion
Stable tag: 0.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send signed messages to your own URL when licenses and releases change. Needs the free KeyLion plugin.

== Description ==

* Events: license created, changed, site activated, site deactivated, flagged, renewed, upgraded, and release published.
* Each message is JSON, signed with HMAC-SHA256 and a timestamp, so your receiver can prove it came from your store.
* Sent from WP-Cron, so a slow endpoint never slows checkout or update checks.
* A failed message is tried again up to six times over about nine hours. Results are written to KeyLion > Logs.
* A "Send test" button for every webhook, and Pause/Resume without deleting.
* License keys are never sent. https only, unless you allow http.

== Installation ==

1. Install and activate WooCommerce and KeyLion.
2. Install KeyLion Pro and activate your license.
3. Open KeyLion > Add-ons and click Install next to this add-on.
4. Open KeyLion > Webhooks and add your address.

== Changelog ==

= 0.1.2 =
* Design: the Webhooks page is more compact. Event switches sit in a grid instead of one long column.

= 0.1.1 =
* Fix: the Save button no longer touches the card below it. It now sits on its own row at the right, like the other add-ons. Both forms now have the same spacing as a card.

= 0.1.0 =
* First release.

== Upgrade Notice ==

= 0.1.0 =
First release.
