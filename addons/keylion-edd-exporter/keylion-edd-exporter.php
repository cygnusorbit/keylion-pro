<?php
/**
 * Plugin Name:       KeyLion - EDD Exporter
 * Description:       Install on your Easy Digital Downloads store. Gives the KeyLion EDD Sync add-on read-only access to your licenses.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            KeyLion
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       keylion-edd-exporter
 *
 * @package KeyLion_EDD_Exporter
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_EDD_Exporter {

	const OPTION = 'keylion_edx_secret';

	public static function boot() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_keylion_edx_reset', array( __CLASS__, 'reset' ) );
	}

	public static function secret() {
		$secret = (string) get_option( self::OPTION, '' );
		if ( '' === $secret ) {
			$secret = wp_generate_password( 48, false, false );
			update_option( self::OPTION, $secret, false );
		}
		return $secret;
	}

	public static function routes() {
		foreach ( array( 'products', 'licenses' ) as $route ) {
			register_rest_route(
				'keylion-edd/v1',
				'/' . $route,
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, $route ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
				)
			);
		}
	}

	public static function allowed( $request ) {
		if ( ! is_ssl() && 'local' !== wp_get_environment_type() ) {
			return new WP_Error( 'https_required', __( 'HTTPS is required.', 'keylion-edd-exporter' ), array( 'status' => 403 ) );
		}
		$saved = (string) get_option( self::OPTION, '' );
		$given = (string) $request->get_header( 'x_keylion_secret' );
		if ( '' === $saved || ! hash_equals( $saved, $given ) ) {
			return new WP_Error( 'bad_secret', __( 'The secret does not match.', 'keylion-edd-exporter' ), array( 'status' => 401 ) );
		}
		return true;
	}

	private static function table() {
		global $wpdb;
		$table = $wpdb->prefix . 'edd_licenses';
		if ( ! function_exists( 'edd_software_licensing' ) || $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) { // phpcs:ignore WordPress.DB
			return new WP_Error( 'no_licensing', __( 'EDD Software Licensing is not active on this site.', 'keylion-edd-exporter' ), array( 'status' => 500 ) );
		}
		return $table;
	}

	public static function products() {
		global $wpdb;
		$table = self::table();
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$rows = $wpdb->get_results( "SELECT download_id, COALESCE(price_id,0) AS price_id, COUNT(*) AS total FROM {$table} GROUP BY download_id, COALESCE(price_id,0) ORDER BY download_id, price_id", ARRAY_A ); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$name = get_the_title( (int) $row['download_id'] );
			if ( function_exists( 'edd_has_variable_prices' ) && edd_has_variable_prices( (int) $row['download_id'] ) ) {
				$name .= ' - ' . edd_get_price_option_name( (int) $row['download_id'], (int) $row['price_id'] );
			}
			$out[] = array(
				'source' => (int) $row['download_id'] . '-' . (int) $row['price_id'],
				'name'   => wp_strip_all_tags( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) ),
				'total'  => (int) $row['total'],
			);
		}
		return rest_ensure_response( array( 'items' => $out ) );
	}

	public static function licenses( $request ) {
		global $wpdb;
		$table = self::table();
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$after = max( 0, (int) $request->get_param( 'after' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, license_key, status, download_id, price_id, expiration, customer_id FROM {$table} WHERE id > %d ORDER BY id LIMIT 100", $after ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$license = edd_software_licensing()->get_license( (int) $row['id'] );
			if ( ! $license ) {
				// Never guess an activation limit: stop so the sync reports it.
				return new WP_Error( 'unreadable', sprintf( /* translators: %d: license ID */ __( 'License %d could not be read.', 'keylion-edd-exporter' ), (int) $row['id'] ), array( 'status' => 500 ) );
			}
			$customer = class_exists( 'EDD_Customer' ) && $row['customer_id'] ? new EDD_Customer( (int) $row['customer_id'] ) : null;
			$out[]    = array(
				'id'       => (int) $row['id'],
				'key'      => (string) $row['license_key'],
				'status'   => (string) $row['status'],
				'source'   => (int) $row['download_id'] . '-' . (int) $row['price_id'],
				'expires'  => $license->is_lifetime ? 0 : (int) $row['expiration'],
				'limit'    => (int) $license->activation_limit,
				'email'    => $customer ? (string) $customer->email : '',
			);
		}
		return rest_ensure_response( array( 'items' => $out ) );
	}

	public static function menu() {
		add_management_page( 'KeyLion Export', 'KeyLion Export', 'manage_options', 'keylion-edd-exporter', array( __CLASS__, 'render' ) );
	}

	public static function render() {
		echo '<div class="wrap"><h1>' . esc_html__( 'KeyLion Export', 'keylion-edd-exporter' ) . '</h1>';
		echo '<p>' . esc_html__( 'Paste these into KeyLion > EDD Sync on your new store. Keep the secret private: it can read every license. Deactivate this plugin once you have retired EDD.', 'keylion-edd-exporter' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Store address', 'keylion-edd-exporter' ) . ':</strong> <code>' . esc_html( home_url( '/' ) ) . '</code></p>';
		echo '<p><strong>' . esc_html__( 'Secret', 'keylion-edd-exporter' ) . ':</strong> <code>' . esc_html( self::secret() ) . '</code></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="keylion_edx_reset" />';
		wp_nonce_field( 'keylion_edx_reset' );
		submit_button( __( 'Make a new secret', 'keylion-edd-exporter' ), 'secondary' );
		echo '</form></div>';
	}

	public static function reset() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'keylion-edd-exporter' ), 403 );
		}
		check_admin_referer( 'keylion_edx_reset' );
		delete_option( self::OPTION );
		wp_safe_redirect( admin_url( 'tools.php?page=keylion-edd-exporter' ) );
		exit;
	}
}

KeyLion_EDD_Exporter::boot();
