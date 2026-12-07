<?php
/**
 * Plugin Name:       KeyLion - Betas (Add-On)
 * Description:       Let customers opt in to beta versions of your plugins. Everyone else keeps getting the stable release. Needs KeyLion.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce, keylion
 * Author:            KeyLion
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       keylion-betas
 * Domain Path:       /languages
 *
 * @package KeyLion_Betas
 */

defined( 'ABSPATH' ) || exit;

define( 'KEYLION_BT_VERSION', '0.1.0' );
define( 'KEYLION_BT_FILE', __FILE__ );
define( 'KEYLION_BT_PATH', plugin_dir_path( __FILE__ ) );

require_once KEYLION_BT_PATH . 'includes/class-keylion-bt.php';

// A beta must never become the release everyone is offered, even if this add-on is switched off in its own settings.
add_filter( 'keylion_release_is_current', array( 'KeyLion_BT', 'filter_is_current' ), 10, 2 );
add_action( 'keylion_loaded', array( 'KeyLion_BT', 'boot' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KEYLION_BT_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KEYLION_BT_FILE, true );
		}
	}
);
