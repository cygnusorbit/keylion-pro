<?php
/**
 * Plugin Name:       KeyLion - Reports (Add-On)
 * Description:       Sales, renewals, version adoption and quiet sites for your licenses, on one page. Needs KeyLion.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce, keylion
 * Author:            KeyLion
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       keylion-reports
 * Domain Path:       /languages
 *
 * @package KeyLion_Reports
 */

defined( 'ABSPATH' ) || exit;

define( 'KEYLION_RP_VERSION', '0.1.0' );
define( 'KEYLION_RP_FILE', __FILE__ );
define( 'KEYLION_RP_PATH', plugin_dir_path( __FILE__ ) );

require_once KEYLION_RP_PATH . 'includes/class-keylion-rp.php';

add_action( 'keylion_loaded', array( 'KeyLion_RP', 'boot' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KEYLION_RP_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KEYLION_RP_FILE, true );
		}
	}
);
