<?php
/**
 * Plugin Name:       KeyLion - Webhooks (Add-On)
 * Description:       Send a signed message to your own URL when a license is created, renewed, upgraded, activated or flagged, or a release is published. Retries on failure. Needs KeyLion.
 * Version:           0.1.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce, keylion
 * Author:            KeyLion
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       keylion-webhooks
 * Domain Path:       /languages
 *
 * @package KeyLion_Webhooks
 */

defined( 'ABSPATH' ) || exit;

define( 'KEYLION_WH_VERSION', '0.1.2' );
define( 'KEYLION_WH_FILE', __FILE__ );
define( 'KEYLION_WH_PATH', plugin_dir_path( __FILE__ ) );

require_once KEYLION_WH_PATH . 'includes/class-keylion-wh.php';

add_action( 'keylion_loaded', array( 'KeyLion_WH', 'boot' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KEYLION_WH_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KEYLION_WH_FILE, true );
		}
	}
);
