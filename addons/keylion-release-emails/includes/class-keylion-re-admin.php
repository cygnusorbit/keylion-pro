<?php
/**
 * Release Emails admin page.
 *
 * @package KeyLion_Release_Emails
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_RE_Admin {

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_filter( 'keylion_notice_messages', array( __CLASS__, 'messages' ) );
		add_action( 'admin_post_keylion_re_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_keylion_re_send', array( __CLASS__, 'handle_send' ) );
	}

	public static function messages( $m ) {
		$m['re_saved'] = __( 'Release email settings saved.', 'keylion-release-emails' );
		$m['re_sent']  = __( 'Emails are queued and will go out in small batches.', 'keylion-release-emails' );
		$m['re_none']  = __( 'Nobody to email: everyone already got this version, opted out, or has no valid license.', 'keylion-release-emails' );
		return $m;
	}

	public static function register_page( $pages ) {
		$pages['release-emails'] = array(
			'title' => __( 'Release Emails', 'keylion-release-emails' ),
			'cb'    => array( __CLASS__, 'render_page' ),
			'order' => 59,
		);
		return $pages;
	}

	public static function render_page() {
		$s = KeyLion_RE::settings();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 're_save' );
		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Release emails', 'keylion-release-emails' ) . '</h2>';
		echo '<div class="kl-setting">';
		KeyLion_UI::toggle( 's[auto]', $s['auto'], __( 'Email customers when I publish a new version', 'keylion-release-emails' ), __( 'Only when the new version is higher than every older one. Off by default: you can still send by hand below.', 'keylion-release-emails' ) );
		echo '</div><div class="kl-setting">';
		KeyLion_UI::input( 's[subject]', $s['subject'], __( 'Subject', 'keylion-release-emails' ), __( 'You can use {product}, {version}, {site}.', 'keylion-release-emails' ) );
		echo '</div><div class="kl-setting">';
		KeyLion_UI::textarea( 's[body]', $s['body'], __( 'Message', 'keylion-release-emails' ), __( 'You can use {name}, {product}, {version}, {changelog}, {update_url}, {site} and {unsubscribe_url}.', 'keylion-release-emails' ) );
		echo '</div><div class="kl-setting">';
		KeyLion_UI::input( 's[batch]', $s['batch'], __( 'Emails per batch', 'keylion-release-emails' ), __( 'One batch goes out every minute. Lower it if your host limits mail.', 'keylion-release-emails' ), array( 'type' => 'number', 'min' => 5, 'max' => 500, 'small' => true ) );
		echo '</div></div><div class="kl-actions-end"><button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Save changes', 'keylion-release-emails' ) . '</button></div></form>';

		echo '<div class="kl-card kl-card--table"><h2 class="kl-card__title">' . esc_html__( 'Send now', 'keylion-release-emails' ) . '</h2>';
		$rows = array();
		foreach ( KeyLion_Products::managed() as $p ) {
			$cur = KeyLion_Releases::current_version( (int) $p['product_id'] );
			if ( $cur ) {
				$rows[] = array( $p, $cur, count( KeyLion_RE::audience( (int) $cur['id'] ) ) );
			}
		}
		if ( ! $rows ) {
			KeyLion_UI::empty_state( __( 'No published versions yet.', 'keylion-release-emails' ) );
		} else {
			echo '<div class="kl-table-wrap"><table class="kl-table"><thead><tr><th>' . esc_html__( 'Product', 'keylion-release-emails' ) . '</th><th>' . esc_html__( 'Current version', 'keylion-release-emails' ) . '</th><th>' . esc_html__( 'Would be emailed', 'keylion-release-emails' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				$prod = wc_get_product( (int) $r[0]['product_id'] );
				echo '<tr style="height:56px"><td>' . esc_html( $prod ? wp_strip_all_tags( $prod->get_name() ) : '#' . (int) $r[0]['product_id'] ) . '</td><td>' . esc_html( $r[1]['version'] ) . '</td><td>' . (int) $r[2] . '</td><td>';
				if ( $r[2] ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
					KeyLion_Admin::nonce_fields( 're_send' );
					echo '<input type="hidden" name="version_id" value="' . (int) $r[1]['id'] . '" /><button type="submit" class="kl-btn kl-btn--sm">' . esc_html__( 'Send now', 'keylion-release-emails' ) . '</button></form>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '<p class="kl-muted">' . esc_html( sprintf( /* translators: %d: number of addresses */ __( 'Opted out: %d', 'keylion-release-emails' ), count( KeyLion_RE::optout_list() ) ) ) . '</p></div>';
	}

	public static function handle_save() {
		KeyLion_Admin::verify( 're_save' );
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- verified above; sanitize() cleans every value.
		$raw = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array();
		// phpcs:enable
		update_option( KeyLion_RE::OPT, KeyLion_RE::sanitize( $raw ), false );
		KeyLion_Admin::redirect( 'release-emails', array( 'kl_notice' => 're_saved' ) );
	}

	public static function handle_send() {
		KeyLion_Admin::verify( 're_send' );
		$id = isset( $_POST['version_id'] ) ? absint( wp_unslash( $_POST['version_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$n  = $id ? KeyLion_RE::queue( $id ) : 0;
		KeyLion_Admin::redirect( 'release-emails', array( 'kl_notice' => $n ? 're_sent' : 're_none' ) );
	}
}
