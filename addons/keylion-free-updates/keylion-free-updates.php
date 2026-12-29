<?php
/**
 * Plugin Name:       KeyLion - Free Updates (Add-On)
 * Description:       Host a free plugin on your own KeyLion store and give its users updates with no license key. Needs KeyLion.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce, keylion
 * Author:            KeyLion
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       keylion-free-updates
 *
 * @package KeyLion_FU
 */

defined( 'ABSPATH' ) || exit;

define( 'KEYLION_FU_VERSION', '0.1.0' );
define( 'KEYLION_FU_FILE', __FILE__ );
define( 'KEYLION_FU_PATH', plugin_dir_path( __FILE__ ) );

require_once KEYLION_FU_PATH . 'includes/class-keylion-fu.php';
require_once KEYLION_FU_PATH . 'includes/class-keylion-fu-admin.php';

add_action( 'keylion_loaded', array( 'KeyLion_FU', 'boot' ) );
add_action( 'keylion_loaded', array( 'KeyLion_FU_Admin', 'boot' ) );
