<?php
/**
 * Free Updates admin page: choose which products are free, and the download limit.
 *
 * @package KeyLion_FU
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_FU_Admin {

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_filter( 'keylion_notice_messages', array( __CLASS__, 'messages' ) );
		add_action( 'admin_post_keylion_fu_save', array( __CLASS__, 'handle_save' ) );
	}

	public static function messages( $m ) {
		$m['fu_saved'] = __( 'Free update settings saved.', 'keylion-free-updates' );
		return $m;
	}

	public static function register_page( $pages ) {
		$pages['free-updates'] = array(
			'title' => __( 'Free updates', 'keylion-free-updates' ),
			'cb'    => array( __CLASS__, 'render_page' ),
			'order' => 57,
		);
		return $pages;
	}

	public static function render_page() {
		$s = KeyLion_FU::settings();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'fu_save' );

		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Free updates', 'keylion-free-updates' ) . '</h2>';
		echo '<p class="kl-muted">' . esc_html__( 'Give users of a free plugin updates from this store with no license key. Upload the plugin zip on the Releases page as usual, then turn the product on here.', 'keylion-free-updates' ) . '</p>';
		KeyLion_UI::toggle( 's[enabled]', $s['enabled'], __( 'Serve free updates', 'keylion-free-updates' ), __( 'Turns the keyless update and download routes on or off.', 'keylion-free-updates' ) );
		echo '<div data-kl-depends="s[enabled]">';
		KeyLion_UI::input( 's[per_hour]', $s['per_hour'], __( 'Downloads per hour, per address', 'keylion-free-updates' ), __( 'Update checks allow four times this. Extra requests are refused until the hour is over.', 'keylion-free-updates' ), array( 'type' => 'number', 'min' => 1, 'max' => 1000, 'small' => true ) );
		echo '</div></div>';

		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Free products', 'keylion-free-updates' ) . '</h2>';
		$rows = KeyLion_Products::managed();
		if ( ! $rows ) {
			KeyLion_UI::empty_state( __( 'No products are set up in KeyLion yet.', 'keylion-free-updates' ) );
		}
		foreach ( $rows as $row ) {
			$pid     = (int) $row['product_id'];
			$release = KeyLion_Releases::current_version( $pid );
			$desc    = sprintf(
				/* translators: 1: product ID, 2: current version or a note */
				__( 'Product ID %1$d. %2$s', 'keylion-free-updates' ),
				$pid,
				$release ? sprintf( /* translators: %s: version */ __( 'Current release: %s', 'keylion-free-updates' ), $release['version'] ) : __( 'No release uploaded yet.', 'keylion-free-updates' )
			);
			KeyLion_UI::toggle( 's[products][' . $pid . ']', in_array( $pid, array_map( 'intval', (array) $s['products'] ), true ), get_the_title( $pid ) ? get_the_title( $pid ) : '#' . $pid, $desc );
		}
		echo '</div>';

		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Endpoints for the client', 'keylion-free-updates' ) . '</h2>';
		echo '<p><code class="kl-code">' . esc_html( rest_url( KeyLion_Rest::NS . '/free-version' ) ) . '</code></p>';
		echo '<p class="kl-muted">' . esc_html__( 'POST product_id and version (and an optional nonce). The answer is signed with your KeyLion key. The update client for free plugins comes in phase 2.', 'keylion-free-updates' ) . '</p></div>';

		echo '<div class="kl-actions-end"><button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Save changes', 'keylion-free-updates' ) . '</button></div></form>';
	}

	public static function handle_save() {
		KeyLion_Admin::verify( 'fu_save' );
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- verified above; sanitize() cleans every value.
		$raw = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array();
		// phpcs:enable
		update_option( KeyLion_FU::OPT, KeyLion_FU::sanitize( $raw ), false );
		KeyLion_Admin::redirect( 'free-updates', array( 'kl_notice' => 'fu_saved' ) );
	}
}
