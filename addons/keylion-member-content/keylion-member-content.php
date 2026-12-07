<?php
/**
 * Plugin Name:       KeyLion - Member Content (Add-On)
 * Description:       Show pages, posts and parts of a page only to customers with a valid license. Needs KeyLion.
 * Version:           0.1.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce, keylion
 * Author:            KeyLion
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       keylion-member-content
 * Domain Path:       /languages
 *
 * @package KeyLion_Member_Content
 */

defined( 'ABSPATH' ) || exit;

define( 'KEYLION_MC_VERSION', '0.1.1' );
define( 'KEYLION_MC_FILE', __FILE__ );
define( 'KEYLION_MC_PATH', plugin_dir_path( __FILE__ ) );

require_once KEYLION_MC_PATH . 'includes/class-keylion-mc.php';

add_action( 'keylion_loaded', array( 'KeyLion_MC', 'boot' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KEYLION_MC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KEYLION_MC_FILE, true );
		}
	}
);
