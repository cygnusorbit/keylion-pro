=== KeyLion - Release Emails (Add-On) ===
Contributors: keylion
Tags: license keys, woocommerce, email, releases, updates
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce, keylion
Stable tag: 0.1.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Tell customers with a valid license when a new version is out. Needs the free KeyLion plugin.

== Description ==

* Automatic email when you publish a new version (off by default), or send by hand with the count shown first.
* Only versions higher than every older one are sent automatically, so a rollback never emails anyone.
* Only customers with a valid, unexpired license for that product.
* Nobody gets the same version twice.
* Sent in small batches by WP-Cron, so a big list does not time out.
* Message and subject with placeholders; every email has a signed unsubscribe link and opt-outs are kept.

== Installation ==

1. Install and activate WooCommerce and KeyLion.
2. Install KeyLion Pro and activate your license.
3. Open KeyLion > Add-ons and click Install next to this add-on.
4. Open KeyLion > Release Emails.

== Changelog ==

= 0.1.3 =
* Design: every row in the Send now table has the same height, and the Send now button is smaller.

= 0.1.2 =
* Design: each setting in the Release emails box now sits in its own row with a divider line and even spacing.

= 0.1.1 =
* Fix: the Save button no longer touches the card below it. It now sits on its own row at the right, like the other add-ons. The "Opted out" line has side padding.

= 0.1.0 =
* First release.

== Upgrade Notice ==

= 0.1.0 =
First release.
