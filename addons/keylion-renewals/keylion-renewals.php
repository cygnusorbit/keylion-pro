<?php
/**
 * Plugin Name:       KeyLion - Renewals (Add-On)
 * Description:       Renewal reminder emails, one-click renewal links with a discount, a renewal form, and WooCommerce Subscriptions sync. Needs KeyLion.
 * Version:           0.1.3
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce, keylion
 * Author:            KeyLion
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       keylion-renewals
 * Domain Path:       /languages
 *
 * @package KeyLion_Renewals
 */

defined( 'ABSPATH' ) || exit;

define( 'KEYLION_RN_VERSION', '0.1.3' );
define( 'KEYLION_RN_FILE', __FILE__ );
define( 'KEYLION_RN_PATH', plugin_dir_path( __FILE__ ) );

require_once KEYLION_RN_PATH . 'includes/class-keylion-rn.php';

register_activation_hook( __FILE__, array( 'KeyLion_RN', 'install' ) );
add_action( 'keylion_loaded', array( 'KeyLion_RN', 'boot' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KEYLION_RN_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KEYLION_RN_FILE, true );
		}
	}
);
