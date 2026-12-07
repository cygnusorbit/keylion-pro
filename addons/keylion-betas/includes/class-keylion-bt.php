<?php
/**
 * Betas: a version name with a pre-release tag (1.3.0-beta1, 1.3.0-rc2) is a beta.
 * Betas are stored like any version but never become the current release. A license that opted in is offered the
 * newest beta when it is newer than the stable release. Everyone else is unchanged.
 *
 * @package KeyLion_Betas
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_BT {

	const OPT   = 'keylion_bt_settings';
	const OPTIN = 'keylion_bt_optin';

	public static function defaults() {
		return array(
			'enabled' => 1,
			'warning' => 'Beta versions are for testing. They can have bugs, so keep a backup and try them on a staging site first.',
		);
	}

	public static function settings() {
		return array_merge( self::defaults(), (array) get_option( self::OPT, array() ) );
	}

	/** Clean the settings form. Unticked toggles arrive as 0. */
	public static function sanitize( $raw ) {
		$raw     = (array) $raw;
		$warning = isset( $raw['warning'] ) ? trim( wp_strip_all_tags( (string) $raw['warning'] ) ) : '';
		return array(
			'enabled' => empty( $raw['enabled'] ) ? 0 : 1,
			'warning' => '' === $warning ? self::defaults()['warning'] : substr( $warning, 0, 400 ),
		);
	}

	/* ---------------------------------------------------------------- versions */

	/** True for 1.3.0-beta1, 1.3.0-rc.2, 2.0-alpha, 1.3.0dev. */
	public static function is_beta( $version ) {
		return (bool) preg_match( '/\d[-._]?(alpha|beta|rc|dev|pre)[-._]?\d*$/i', trim( (string) $version ) );
	}

	/** The highest beta in a list of version rows, or null. */
	public static function newest_beta( $rows ) {
		$best = null;
		foreach ( (array) $rows as $row ) {
			if ( empty( $row['version'] ) || ! self::is_beta( $row['version'] ) ) {
				continue;
			}
			if ( null === $best || version_compare( $row['version'], $best['version'], '>' ) || ( 0 === version_compare( $row['version'], $best['version'] ) && (int) $row['id'] > (int) $best['id'] ) ) {
				$best = $row;
			}
		}
		return $best;
	}

	/** The beta when it is newer than the stable release, otherwise the stable release. */
	public static function pick( $current, $beta ) {
		if ( ! $beta ) {
			return $current;
		}
		if ( ! $current || version_compare( $beta['version'], $current['version'], '>' ) ) {
			return $beta;
		}
		return $current;
	}

	/** Core asks this when a version is uploaded. A beta is stored but not made current. */
	public static function filter_is_current( $flag, $info ) {
		if ( is_array( $info ) && isset( $info['version'] ) && self::is_beta( $info['version'] ) ) {
			return false;
		}
		return $flag;
	}

	/** Core asks this when a site checks for updates. */
	public static function update_release( $current, $target, $license, $activation = null ) {
		if ( ! self::settings()['enabled'] || ! is_array( $license ) || empty( $license['id'] ) || ! self::is_opted_in( $license['id'] ) ) {
			return $current;
		}
		return self::pick( $current, self::newest_beta( KeyLion_Releases::history( (int) $target ) ) );
	}

	/* ----------------------------------------------------------------- opt-in */

	private static function optin() {
		$list = get_option( self::OPTIN, array() );
		return is_array( $list ) ? $list : array();
	}

	public static function is_opted_in( $license_id ) {
		return isset( self::optin()[ (int) $license_id ] );
	}

	public static function set_opt_in( $license_id, $on ) {
		$list = self::optin();
		if ( $on ) {
			$list[ (int) $license_id ] = 1;
		} else {
			unset( $list[ (int) $license_id ] );
		}
		update_option( self::OPTIN, $list, false );
	}

	/** Licenses opted in, as license ids. */
	public static function opted_in_ids() {
		return array_map( 'intval', array_keys( self::optin() ) );
	}

	/* -------------------------------------------------------------------- boot */

	public static function boot() {
		add_filter( 'keylion_update_release', array( __CLASS__, 'update_release' ), 10, 4 );
		add_action( 'keylion_account_license', array( __CLASS__, 'render_account' ) );
		add_action( 'admin_post_keylion_bt_toggle', array( __CLASS__, 'handle_toggle' ) );
		if ( is_admin() ) {
			require_once KEYLION_BT_PATH . 'includes/class-keylion-bt-admin.php';
			KeyLion_BT_Admin::boot();
		}
	}

	/* ---------------------------------------------------------------- account */

	private static function owns( $license, $user ) {
		return $license && $user && $user->ID && ( (int) $license['customer_id'] === (int) $user->ID || ( $license['email'] && 0 === strcasecmp( $license['email'], $user->user_email ) ) );
	}

	/** A Join or Leave button under each license in My Account, shown when its product has a beta. */
	public static function render_account( $license ) {
		if ( ! self::settings()['enabled'] || ! is_array( $license ) || empty( $license['id'] ) ) {
			return;
		}
		$beta = self::newest_beta( KeyLion_Releases::history( (int) $license['product_id'] ) );
		$in   = self::is_opted_in( $license['id'] );
		if ( ! $beta && ! $in ) {
			return;
		}
		echo '<div class="keylion-beta"><strong>' . esc_html__( 'Beta versions', 'keylion-betas' ) . '</strong>';
		if ( $beta ) {
			/* translators: %s: version number, for example 1.3.0-beta1 */
			echo '<p>' . esc_html( sprintf( __( 'Newest beta: %s', 'keylion-betas' ), $beta['version'] ) ) . '</p>';
		}
		echo '<p class="description">' . esc_html( self::settings()['warning'] ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="keylion_bt_toggle" /><input type="hidden" name="license" value="' . (int) $license['id'] . '" /><input type="hidden" name="join" value="' . ( $in ? '0' : '1' ) . '" />';
		wp_nonce_field( 'keylion_bt_toggle_' . (int) $license['id'], '_kl_nonce' );
		echo '<button type="submit" class="woocommerce-button wp-element-button button">' . esc_html( $in ? __( 'Leave the beta program', 'keylion-betas' ) : __( 'Join the beta program', 'keylion-betas' ) ) . '</button></form></div>';
	}

	public static function handle_toggle() {
		$id   = isset( $_POST['license'] ) ? (int) $_POST['license'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- verified just below.
		$back = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/' );
		$ref  = wp_get_referer();
		$back = $ref ? $ref : $back;
		if ( ! is_user_logged_in() || ! isset( $_POST['_kl_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_kl_nonce'] ) ), 'keylion_bt_toggle_' . $id ) ) {
			wp_safe_redirect( $back );
			exit;
		}
		$license = KeyLion_Licenses::get( $id );
		if ( ! self::settings()['enabled'] || ! self::owns( $license, wp_get_current_user() ) ) {
			wp_safe_redirect( $back );
			exit;
		}
		$join = ! empty( $_POST['join'] ) && '0' !== $_POST['join']; // phpcs:ignore WordPress.Security.NonceVerification
		self::set_opt_in( $id, $join );
		KeyLion_Logger::log( 'info', 'activity', $join ? 'Joined the beta program' : 'Left the beta program', array(), $id );
		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( $join ? __( 'You will now be offered beta versions.', 'keylion-betas' ) : __( 'You will get stable versions only.', 'keylion-betas' ) );
		}
		wp_safe_redirect( $back );
		exit;
	}
}
