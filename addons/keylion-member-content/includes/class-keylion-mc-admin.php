<?php
/**
 * Member Content admin: the "Members only" box on pages and posts, and the message setting.
 *
 * @package KeyLion_Member_Content
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_MC_Admin {

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_filter( 'keylion_notice_messages', array( __CLASS__, 'messages' ) );
		add_action( 'admin_post_keylion_mc_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_box' ), 10, 2 );
	}

	public static function messages( $m ) {
		$m['mc_saved'] = __( 'Member content settings saved.', 'keylion-member-content' );
		return $m;
	}

	public static function register_page( $pages ) {
		$pages['member-content'] = array(
			'title' => __( 'Member Content', 'keylion-member-content' ),
			'cb'    => array( __CLASS__, 'render_page' ),
			'order' => 60,
		);
		return $pages;
	}

	public static function render_page() {
		$s = KeyLion_MC::settings();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'mc_save' );
		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Member content', 'keylion-member-content' ) . '</h2>';
		KeyLion_UI::textarea( 's[message]', $s['message'], __( 'Message for everyone else', 'keylion-member-content' ), __( 'Shown in place of protected content.', 'keylion-member-content' ) );
		KeyLion_UI::toggle( 's[show_login]', $s['show_login'], __( 'Show a log in link to visitors who are not logged in', 'keylion-member-content' ) );
		echo '</div><div class="kl-actions-end"><button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Save changes', 'keylion-member-content' ) . '</button></div></form>';
		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'How to protect content', 'keylion-member-content' ) . '</h2>';
		echo '<p>' . esc_html__( 'A whole page or post: open it and use the "Members only" box. Part of a page: wrap it in a shortcode.', 'keylion-member-content' ) . '</p>';
		echo '<p><code>[keylion_members]' . esc_html__( 'Any customer with a valid license', 'keylion-member-content' ) . '[/keylion_members]</code></p>';
		echo '<p><code>[keylion_members product="12,15"]' . esc_html__( 'Only licenses for products 12 or 15', 'keylion-member-content' ) . '[/keylion_members]</code></p>';
		echo '<p class="kl-muted">' . esc_html__( 'Editors always see everything. Licenses that cover more products, such as All Access, count for each product they cover.', 'keylion-member-content' ) . '</p></div>';
	}

	public static function handle_save() {
		KeyLion_Admin::verify( 'mc_save' );
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- verified above; sanitize() cleans every value.
		$raw = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array();
		// phpcs:enable
		update_option( KeyLion_MC::OPT, KeyLion_MC::sanitize( $raw ), false );
		KeyLion_Admin::redirect( 'member-content', array( 'kl_notice' => 'mc_saved' ) );
	}

	public static function add_box() {
		foreach ( array( 'page', 'post' ) as $type ) {
			add_meta_box( 'keylion_mc', __( 'Members only', 'keylion-member-content' ), array( __CLASS__, 'render_box' ), $type, 'side' );
		}
	}

	public static function render_box( $post ) {
		$rule = KeyLion_MC::rule_of( $post->ID );
		wp_nonce_field( 'keylion_mc_box', 'keylion_mc_nonce' );
		echo '<p><label for="keylion_mc_mode">' . esc_html__( 'Who can see this', 'keylion-member-content' ) . '</label><br /><select id="keylion_mc_mode" name="keylion_mc_mode" style="width:100%">';
		$modes = array(
			'off'      => __( 'Everyone', 'keylion-member-content' ),
			'any'      => __( 'Any valid license', 'keylion-member-content' ),
			'products' => __( 'Valid license for these products', 'keylion-member-content' ),
		);
		foreach ( $modes as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $rule['mode'], $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p><p><label for="keylion_mc_products">' . esc_html__( 'Product IDs (comma separated)', 'keylion-member-content' ) . '</label><br />';
		echo '<input type="text" id="keylion_mc_products" name="keylion_mc_products" style="width:100%" value="' . esc_attr( implode( ', ', $rule['products'] ) ) . '" /></p>';
	}

	public static function save_box( $post_id, $post ) {
		if ( ! isset( $_POST['keylion_mc_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['keylion_mc_nonce'] ) ), 'keylion_mc_box' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$mode = isset( $_POST['keylion_mc_mode'] ) ? sanitize_key( wp_unslash( $_POST['keylion_mc_mode'] ) ) : 'off';
		$ids  = isset( $_POST['keylion_mc_products'] ) ? sanitize_text_field( wp_unslash( $_POST['keylion_mc_products'] ) ) : '';
		$rule = KeyLion_MC::clean_rule( $mode, $ids );
		if ( 'off' === $rule['mode'] ) {
			delete_post_meta( $post_id, KeyLion_MC::META );
		} else {
			update_post_meta( $post_id, KeyLion_MC::META, $rule );
		}
	}
}
