<?php
/**
 * Plugin Name:       KeyLion - Upgrades (Add-On)
 * Description:       Let customers pay to move a license up to a bigger tier. The price is worked out from the time left, the price difference, or a credit. Needs KeyLion.
 * Version:           0.1.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce, keylion
 * Author:            KeyLion
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       keylion-upgrades
 * Domain Path:       /languages
 *
 * @package KeyLion_Upgrades
 */

defined( 'ABSPATH' ) || exit;

define( 'KEYLION_UP_VERSION', '0.1.2' );
define( 'KEYLION_UP_FILE', __FILE__ );
define( 'KEYLION_UP_PATH', plugin_dir_path( __FILE__ ) );

require_once KEYLION_UP_PATH . 'includes/class-keylion-up.php';

add_action( 'keylion_loaded', array( 'KeyLion_UP', 'boot' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KEYLION_UP_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KEYLION_UP_FILE, true );
		}
	}
);
