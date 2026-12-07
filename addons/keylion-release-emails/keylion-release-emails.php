<?php
/**
 * Plugin Name:       KeyLion - Release Emails (Add-On)
 * Description:       Email customers with a valid license when you publish a new version. Sends in small batches and honors opt-outs. Needs KeyLion.
 * Version:           0.1.3
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce, keylion
 * Author:            KeyLion
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       keylion-release-emails
 * Domain Path:       /languages
 *
 * @package KeyLion_Release_Emails
 */

defined( 'ABSPATH' ) || exit;

define( 'KEYLION_RE_VERSION', '0.1.3' );
define( 'KEYLION_RE_FILE', __FILE__ );
define( 'KEYLION_RE_PATH', plugin_dir_path( __FILE__ ) );

require_once KEYLION_RE_PATH . 'includes/class-keylion-re.php';

add_action( 'keylion_loaded', array( 'KeyLion_RE', 'boot' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KEYLION_RE_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KEYLION_RE_FILE, true );
		}
	}
);
