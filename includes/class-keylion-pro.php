<?php
/**
 * KeyLion Pro: its own license (checked through the SDK) and the add-on manager.
 *
 * Store details live in includes/config.php (filled in by you before building the zip).
 * Optional override for testing: KEYLION_PRO_STORE_URL, KEYLION_PRO_PRODUCT_ID, KEYLION_PRO_PUBLIC_KEY in wp-config.php.
 *
 * @package KeyLion_Pro
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_Pro {

	/** @var KeyLionPro_KeyLion_SDK_Client|null */
	private static $client = null;

	public static function boot() {
		load_plugin_textdomain( 'keylion-pro', false, dirname( plugin_basename( KEYLION_PRO_FILE ) ) . '/languages' );
		if ( ! class_exists( 'KeyLion_Plugin' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'notice_missing_core' ) );
			return;
		}
		$cfg = self::config();
		if ( $cfg['store_url'] && $cfg['product_id'] && $cfg['public_key'] ) {
			self::$client = keylionpro_keylion_sdk_register(
				array(
					'store_url'  => $cfg['store_url'],
					'product_id' => $cfg['product_id'],
					'public_key' => $cfg['public_key'],
					'file'       => KEYLION_PRO_FILE,
					'version'    => KEYLION_PRO_VERSION,
					'name'       => 'KeyLion Pro',
					'menu'       => '',
				)
			);
		} elseif ( is_admin() ) {
			add_action( 'admin_notices', array( __CLASS__, 'notice_not_configured' ) );
		}
		if ( is_admin() ) {
			require_once KEYLION_PRO_PATH . 'includes/class-keylion-pro-addons.php';
			KeyLion_Pro_Addons::boot();
		}
	}

	public static function config() {
		$built = (array) include KEYLION_PRO_PATH . 'includes/config.php';
		// Built-in values win for buyers. The constants exist only so you can test against a different store.
		return apply_filters(
			'keylion_pro_config',
			array(
				'store_url'  => defined( 'KEYLION_PRO_STORE_URL' ) ? (string) KEYLION_PRO_STORE_URL : (string) $built['store_url'],
				'product_id' => defined( 'KEYLION_PRO_PRODUCT_ID' ) ? (int) KEYLION_PRO_PRODUCT_ID : (int) $built['product_id'],
				'public_key' => defined( 'KEYLION_PRO_PUBLIC_KEY' ) ? (string) KEYLION_PRO_PUBLIC_KEY : (string) $built['public_key'],
			)
		);
	}

	public static function client() {
		return self::$client;
	}

	public static function notice_missing_core() {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'KeyLion Pro needs the free KeyLion plugin to be installed and active.', 'keylion-pro' ) . '</p></div>';
		}
	}

	public static function notice_not_configured() {
		if ( current_user_can( 'manage_options' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'This copy of KeyLion Pro has no store details built in. Fill in includes/config.php before you build the zip.', 'keylion-pro' ) . '</p></div>';
		}
	}
}
