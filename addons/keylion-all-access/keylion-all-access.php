<?php
/**
 * Plugin Name:       KeyLion - All Access (Add-On)
 * Description:       Sell all-access passes: one master key that unlocks many products, with download limits, member pricing and store messages. Needs KeyLion.
 * Version:           0.1.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce, keylion
 * Author:            KeyLion
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       keylion-all-access
 * Domain Path:       /languages
 *
 * @package KeyLion_All_Access
 */

defined( 'ABSPATH' ) || exit;

define( 'KEYLION_AA_VERSION', '0.1.2' );
define( 'KEYLION_AA_FILE', __FILE__ );
define( 'KEYLION_AA_PATH', plugin_dir_path( __FILE__ ) );

require_once KEYLION_AA_PATH . 'includes/class-keylion-aa.php';

register_activation_hook( __FILE__, array( 'KeyLion_AA', 'install' ) );
add_action( 'keylion_loaded', array( 'KeyLion_AA', 'boot' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KEYLION_AA_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KEYLION_AA_FILE, true );
		}
	}
);
