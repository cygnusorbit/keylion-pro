<?php
/**
 * Betas admin page: switch it on, the warning customers see, and where each product stands.
 *
 * @package KeyLion_Betas
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_BT_Admin {

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_filter( 'keylion_notice_messages', array( __CLASS__, 'messages' ) );
		add_action( 'admin_post_keylion_bt_save', array( __CLASS__, 'handle_save' ) );
	}

	public static function messages( $m ) {
		$m['bt_saved'] = __( 'Beta settings saved.', 'keylion-betas' );
		return $m;
	}

	public static function register_page( $pages ) {
		$pages['betas'] = array(
			'title' => __( 'Betas', 'keylion-betas' ),
			'cb'    => array( __CLASS__, 'render_page' ),
			'order' => 62,
		);
		return $pages;
	}

	public static function render_page() {
		$s = KeyLion_BT::settings();
		if ( ! defined( 'KeyLion_Releases::FILTERS' ) ) {
			echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Update KeyLion first', 'keylion-betas' ) . '</h2><p class="kl-muted">' . esc_html__( 'This version of KeyLion is too old for betas. Until you update it, a beta you upload would be offered to every customer. Do not upload betas yet.', 'keylion-betas' ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'bt_save' );
		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Betas', 'keylion-betas' ) . '</h2>';
		echo '<div class="kl-setting">';
		KeyLion_UI::toggle( 's[enabled]', $s['enabled'], __( 'Offer beta versions', 'keylion-betas' ), __( 'Customers see a Join button in My Account when a product has a beta. Only those who join are offered it.', 'keylion-betas' ) );
		echo '</div><div class="kl-setting" data-kl-depends="s[enabled]">';
		KeyLion_UI::textarea( 's[warning]', $s['warning'], __( 'Warning shown to customers', 'keylion-betas' ), __( 'Plain text, up to 400 characters.', 'keylion-betas' ) );
		echo '</div></div>';
		echo '<div class="kl-actions-end"><button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Save changes', 'keylion-betas' ) . '</button></div></form>';

		echo '<div class="kl-card kl-card--table"><h2 class="kl-card__title">' . esc_html__( 'How to publish a beta', 'keylion-betas' ) . '</h2>';
		echo '<p class="kl-muted">' . esc_html__( 'Upload the zip under Releases as usual. Give it a version with a tag, such as 1.3.0-beta1 or 1.3.0-rc2. It is stored but never becomes the current release, so everyone else keeps getting the stable version. When you publish the final 1.3.0, it replaces the beta for everyone.', 'keylion-betas' ) . '</p></div>';

		echo '<div class="kl-card kl-card--table"><h2 class="kl-card__title">' . esc_html__( 'Products', 'keylion-betas' ) . '</h2>';
		$rows = self::rows();
		if ( ! $rows ) {
			KeyLion_UI::empty_state( __( 'No product has a release yet.', 'keylion-betas' ) );
		} else {
			echo '<div class="kl-table-wrap"><table class="kl-table"><thead><tr><th>' . esc_html__( 'Product', 'keylion-betas' ) . '</th><th>' . esc_html__( 'Stable', 'keylion-betas' ) . '</th><th>' . esc_html__( 'Newest beta', 'keylion-betas' ) . '</th><th>' . esc_html__( 'In the beta program', 'keylion-betas' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				echo '<tr style="height:56px"><td>' . esc_html( $r['name'] ) . '</td><td>' . ( $r['stable'] ? esc_html( $r['stable'] ) : '&mdash;' ) . '</td><td>' . ( $r['beta'] ? esc_html( $r['beta'] ) : '&mdash;' ) . '</td><td>' . (int) $r['count'] . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</tbody></table></div>';
		}
		echo '</div>';
	}

	/** One row per managed product that has at least one version. */
	private static function rows() {
		$counts = array();
		foreach ( KeyLion_BT::opted_in_ids() as $license_id ) {
			$license = KeyLion_Licenses::get( $license_id );
			if ( $license ) {
				$pid            = (int) $license['product_id'];
				$counts[ $pid ] = isset( $counts[ $pid ] ) ? $counts[ $pid ] + 1 : 1;
			}
		}
		$out = array();
		foreach ( KeyLion_Products::managed() as $row ) {
			$pid     = (int) $row['product_id'];
			$history = KeyLion_Releases::history( $pid );
			if ( ! $history ) {
				continue;
			}
			$current = KeyLion_Releases::current_version( $pid );
			$beta    = KeyLion_BT::newest_beta( $history );
			$product = wc_get_product( $pid );
			$out[]   = array(
				'name'   => $product ? wp_strip_all_tags( $product->get_name() ) : '#' . $pid,
				'stable' => $current ? $current['version'] : '',
				'beta'   => $beta ? $beta['version'] : '',
				'count'  => isset( $counts[ $pid ] ) ? $counts[ $pid ] : 0,
			);
		}
		return $out;
	}

	public static function handle_save() {
		KeyLion_Admin::verify( 'bt_save' );
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- verified above; sanitize() cleans every value.
		$raw = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array();
		// phpcs:enable
		update_option( KeyLion_BT::OPT, KeyLion_BT::sanitize( $raw ), false );
		KeyLion_Admin::redirect( 'betas', array( 'kl_notice' => 'bt_saved' ) );
	}
}
