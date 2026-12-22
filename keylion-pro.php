<?php
/**
 * Plugin Name:       KeyLion Pro
 * Description:       Installs and updates KeyLion add-ons for stores with a KeyLion Pro license. Needs the free KeyLion plugin.
 * Version:           0.1.11
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce, keylion
 * WC requires at least: 7.0
 * WC tested up to:   11.3
 * Author:            KeyLion
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Domain Path:       /languages
 * Text Domain:       keylion-pro
 *
 * @package KeyLion_Pro
 */

defined( 'ABSPATH' ) || exit;

define( 'KEYLION_PRO_VERSION', '0.1.11' );
define( 'KEYLION_PRO_FILE', __FILE__ );
define( 'KEYLION_PRO_PATH', plugin_dir_path( __FILE__ ) );

require_once KEYLION_PRO_PATH . 'sdk/keylion-sdk.php';
require_once KEYLION_PRO_PATH . 'includes/class-keylion-pro.php';

add_action( 'plugins_loaded', array( 'KeyLion_Pro', 'boot' ), 30 );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KEYLION_PRO_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KEYLION_PRO_FILE, true );
		}
	}
);
