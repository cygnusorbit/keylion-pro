<?php
/**
 * Plugin Name:       KeyLion - EDD Sync (Add-On)
 * Description:       Copy licenses from an Easy Digital Downloads store into KeyLion, keeping the same keys. One way, EDD to KeyLion. Needs KeyLion.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce, keylion
 * Author:            KeyLion
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       keylion-edd-sync
 * Domain Path:       /languages
 *
 * @package KeyLion_EDD_Sync
 */

defined( 'ABSPATH' ) || exit;

define( 'KEYLION_ES_FILE', __FILE__ );
define( 'KEYLION_ES_PATH', plugin_dir_path( __FILE__ ) );

require_once KEYLION_ES_PATH . 'includes/class-keylion-es-map.php';
require_once KEYLION_ES_PATH . 'includes/class-keylion-es.php';
require_once KEYLION_ES_PATH . 'includes/class-keylion-es-admin.php';

add_action( 'keylion_loaded', array( 'KeyLion_ES', 'boot' ) );
register_deactivation_hook( __FILE__, array( 'KeyLion_ES', 'unschedule' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KEYLION_ES_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KEYLION_ES_FILE, true );
		}
	}
);
