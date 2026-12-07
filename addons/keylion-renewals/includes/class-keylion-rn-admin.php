<?php
/**
 * Renewals admin page: renewal rules and reminder emails.
 *
 * @package KeyLion_Renewals
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_RN_Admin {

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_filter( 'keylion_notice_messages', array( __CLASS__, 'messages' ) );
		add_action( 'admin_post_keylion_rn_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_keylion_rn_run', array( __CLASS__, 'handle_run' ) );
	}

	public static function messages( $m ) {
		$m['rn_saved'] = __( 'Renewal settings saved.', 'keylion-renewals' );
		$m['rn_ran']   = __( 'Reminders checked. See the Logs page for what was sent.', 'keylion-renewals' );
		return $m;
	}

	public static function register_page( $pages ) {
		$pages['renewals'] = array(
			'title' => __( 'Renewals', 'keylion-renewals' ),
			'cb'    => array( __CLASS__, 'render_page' ),
			'order' => 56,
		);
		return $pages;
	}

	public static function render_page() {
		$s = KeyLion_RN::settings();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'rn_save' );

		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Renewals', 'keylion-renewals' ) . '</h2>';
		KeyLion_UI::toggle( 's[enabled]', $s['enabled'], __( 'Let customers renew', 'keylion-renewals' ), __( 'Turns on renewal links, the renewal form and the Renew button in My Account.', 'keylion-renewals' ) );
		echo '<div data-kl-depends="s[enabled]">';
		KeyLion_UI::input( 's[discount]', $s['discount'], __( 'Renewal discount (%)', 'keylion-renewals' ), __( 'Taken off the price of a renewal. 0 turns it off.', 'keylion-renewals' ), array( 'type' => 'number', 'min' => 0, 'max' => 100, 'step' => '0.5', 'small' => true ) );
		KeyLion_UI::toggle( 's[block_coupons]', $s['block_coupons'], __( 'Block discount codes on renewals', 'keylion-renewals' ) );
		KeyLion_UI::toggle( 's[require_email]', $s['require_email'], __( 'Only the license email can renew', 'keylion-renewals' ), __( 'The customer must be logged in with the email used for the license.', 'keylion-renewals' ) );
		KeyLion_UI::input( 's[show_days]', $s['show_days'], __( 'Show Renew in My Account within (days)', 'keylion-renewals' ), __( 'Counted before the end date. Expired keys always show it.', 'keylion-renewals' ), array( 'type' => 'number', 'min' => 0, 'max' => 365, 'small' => true ) );
		KeyLion_UI::toggle( 's[sub_sync]', $s['sub_sync'], __( 'Extend keys when a WooCommerce Subscriptions payment succeeds', 'keylion-renewals' ), __( 'Works with WooCommerce Subscriptions and Milo Subscriptions.', 'keylion-renewals' ) );
		echo '</div></div>';

		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Reminder emails', 'keylion-renewals' ) . '</h2>';
		KeyLion_UI::toggle( 's[reminders]', $s['reminders'], __( 'Send reminder emails', 'keylion-renewals' ), __( 'Checked once a day. Each notice is sent once per end date.', 'keylion-renewals' ) );
		echo '<p class="kl-muted">' . esc_html__( 'You can use {name}, {key}, {product}, {expires}, {renew_url} and {site}.', 'keylion-renewals' ) . '</p>';
		echo '<div data-kl-depends="s[reminders]">';
		foreach ( $s['notices'] as $i => $n ) {
			$base = 's[notices][' . (int) $i . ']';
			echo '<div class="kl-subcard"><h3>' . esc_html( sprintf( /* translators: %d: notice number */ __( 'Notice %d', 'keylion-renewals' ), $i + 1 ) ) . '</h3>';
			KeyLion_UI::toggle( $base . '[enabled]', $n['enabled'], __( 'Send this notice', 'keylion-renewals' ) );
			echo '<div class="kl-row">';
			KeyLion_UI::input( $base . '[days]', $n['days'], __( 'Days', 'keylion-renewals' ), '', array( 'type' => 'number', 'min' => 0, 'max' => 365, 'small' => true ) );
			KeyLion_UI::select( $base . '[when]', $n['when'], array( 'before' => __( 'before the key ends', 'keylion-renewals' ), 'after' => __( 'after the key ended', 'keylion-renewals' ) ), __( 'Sent', 'keylion-renewals' ) );
			echo '</div>';
			KeyLion_UI::input( $base . '[subject]', $n['subject'], __( 'Subject', 'keylion-renewals' ) );
			KeyLion_UI::textarea( $base . '[body]', $n['body'], __( 'Message', 'keylion-renewals' ), '', array( 'rows' => 7 ) );
			echo '</div>';
		}
		echo '</div></div>';
		echo '<div class="kl-actions-end"><button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Save changes', 'keylion-renewals' ) . '</button></div></form>';

		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Send due reminders now', 'keylion-renewals' ) . '</h2>';
		echo '<p class="kl-muted">' . esc_html__( 'Runs the daily check right away. A notice already sent for the same end date is not sent twice.', 'keylion-renewals' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'rn_run' );
		echo '<button type="submit" class="kl-btn">' . esc_html__( 'Check and send', 'keylion-renewals' ) . '</button></form></div>';
	}

	public static function handle_save() {
		KeyLion_Admin::verify( 'rn_save' );
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- verified above; sanitize() cleans every value.
		$raw = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array();
		// phpcs:enable
		update_option( KeyLion_RN::OPT, KeyLion_RN::sanitize( $raw ), false );
		KeyLion_Admin::redirect( 'renewals', array( 'kl_notice' => 'rn_saved' ) );
	}

	public static function handle_run() {
		KeyLion_Admin::verify( 'rn_run' );
		KeyLion_RN::send_due_reminders();
		KeyLion_Admin::redirect( 'renewals', array( 'kl_notice' => 'rn_ran' ) );
	}
}
