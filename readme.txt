=== KeyLion Pro ===
Contributors: keylion
Tags: license keys, woocommerce, software licensing, add-ons, updates
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: woocommerce, keylion
Stable tag: 0.1.05
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Installs and updates KeyLion add-ons for stores with a KeyLion Pro license. Needs the free KeyLion plugin.

== Description ==

KeyLion Pro extends the free KeyLion license manager for WooCommerce.

* Activate your Pro license from KeyLion > Activate Pro.
* Until a license is active, the menu item is orange and a notice bar asks you to activate.
* See the add-ons your license covers, and install and update them from KeyLion > Add-ons.
* Updates for KeyLion Pro and its add-ons come through the normal WordPress updater while the license is active.

KeyLion Pro needs the free KeyLion plugin and WooCommerce to be installed and active.

== Installation ==

1. Install and activate WooCommerce and the free KeyLion plugin.
2. Upload KeyLion Pro in Plugins > Add New Plugin > Upload Plugin, then activate it.
3. Go to KeyLion > Activate Pro and enter the license key from your purchase email.

== Changelog ==

= 0.1.05 =
* Fix: installing or updating an add-on from KeyLion > Add-ons now returns to the Add-ons page with a notice, instead of stopping on a plain "Unpacking the package" page.
* New: add-ons ship with their own readme.txt and changelog.
* Change: add-on names now follow the format "KeyLion - <Add-On Name> (Add-On)".

= 0.1.04 =
* Fixed Plugin Release

= 0.1.03 =
* New: "Activate Pro" is now in the KeyLion menu (last item, below Settings). It replaces the page that used to sit under Settings.
* New: "Activate Pro" shows in orange until a license is active.
* New: a notice bar asks you to activate Pro on every admin screen and inside KeyLion screens (needs KeyLion 0.1.03 or later for the KeyLion screens). It goes away once a license is active.
* Change: store address, product ID and public key are built into the release zip. The build script refuses to build with local or test store details.

= 0.1.02 =
* First Dev

= 0.1.01 =
* First Dev

== Upgrade Notice ==

= 0.1.05 =
Add-on installs now return to the Add-ons page. Add-on names changed.

= 0.1.03 =
Adds an Activate Pro item to the KeyLion menu and a reminder until your license is active.
