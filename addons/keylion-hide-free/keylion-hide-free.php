<?php
/**
 * Plugin Name:       KeyLion - Hide Free Products (Add-On)
 * Description:       One switch on WooCommerce > Products that hides $0.00 products from the product list and the shop. Needs KeyLion.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce, keylion
 * Author:            KeyLion
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       keylion-hide-free
 * Domain Path:       /languages
 *
 * @package KeyLion_Hide_Free
 */

defined( 'ABSPATH' ) || exit;

define( 'KEYLION_HF_VERSION', '0.1.0' );
define( 'KEYLION_HF_FILE', __FILE__ );
define( 'KEYLION_HF_PATH', plugin_dir_path( __FILE__ ) );
define( 'KEYLION_HF_URL', plugin_dir_url( __FILE__ ) );

require_once KEYLION_HF_PATH . 'includes/class-keylion-hf.php';

add_action( 'keylion_loaded', array( 'KeyLion_HF', 'boot' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KEYLION_HF_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KEYLION_HF_FILE, true );
		}
	}
);
