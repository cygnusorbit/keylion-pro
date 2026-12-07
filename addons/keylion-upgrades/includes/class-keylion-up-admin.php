<?php
/**
 * Upgrades admin page: price rule and the upgrade paths KeyLion found.
 *
 * @package KeyLion_Upgrades
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_UP_Admin {

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_filter( 'keylion_notice_messages', array( __CLASS__, 'messages' ) );
		add_action( 'admin_post_keylion_up_save', array( __CLASS__, 'handle_save' ) );
	}

	public static function messages( $m ) {
		$m['up_saved'] = __( 'Upgrade settings saved.', 'keylion-upgrades' );
		return $m;
	}

	public static function register_page( $pages ) {
		$pages['upgrades'] = array(
			'title' => __( 'Upgrades', 'keylion-upgrades' ),
			'cb'    => array( __CLASS__, 'render_page' ),
			'order' => 57,
		);
		return $pages;
	}

	public static function render_page() {
		$s = KeyLion_UP::settings();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'up_save' );
		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Upgrades', 'keylion-upgrades' ) . '</h2>';
		echo '<div class="kl-setting">';
		KeyLion_UI::toggle( 's[enabled]', $s['enabled'], __( 'Let customers upgrade', 'keylion-upgrades' ), __( 'Shows an Upgrade button in My Account for licenses that have a bigger tier available.', 'keylion-upgrades' ) );
		echo '</div>';
		echo '<div data-kl-depends="s[enabled]">';
		echo '<div class="kl-setting">';
		KeyLion_UI::select( 's[method]', $s['method'], KeyLion_UP::methods(), __( 'How the price is worked out', 'keylion-upgrades' ), __( 'Example: a $49 plan with half its year left, moving to a $99 plan. Scaled by time: $25. Full difference: $50. Credit: $74.50 and a fresh year.', 'keylion-upgrades' ) );
		echo '</div><div class="kl-setting">';
		KeyLion_UI::input( 's[extra_discount]', $s['extra_discount'], __( 'Extra upgrade discount (%)', 'keylion-upgrades' ), __( 'Taken off the upgrade price. 0 turns it off.', 'keylion-upgrades' ), array( 'type' => 'number', 'min' => 0, 'max' => 100, 'step' => '0.5', 'small' => true ) );
		echo '</div><div class="kl-setting">';
		KeyLion_UI::toggle( 's[block_coupons]', $s['block_coupons'], __( 'Block discount codes on upgrades', 'keylion-upgrades' ) );
		echo '</div><div class="kl-setting">';
		KeyLion_UI::toggle( 's[require_email]', $s['require_email'], __( 'Only the license email can upgrade', 'keylion-upgrades' ), __( 'The customer must be logged in with the email used for the license.', 'keylion-upgrades' ) );
		echo '</div>';
		echo '</div></div>';
		echo '<div class="kl-actions-end"><button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Save changes', 'keylion-upgrades' ) . '</button></div></form>';

		echo '<div class="kl-card kl-card--table"><h2 class="kl-card__title">' . esc_html__( 'Upgrade paths', 'keylion-upgrades' ) . '</h2>';
		echo '<p class="kl-muted">' . esc_html__( 'Found automatically: a license can move to any tier of the same product that costs more and is ready to sell.', 'keylion-upgrades' ) . '</p>';
		$rows = self::paths();
		if ( ! $rows ) {
			KeyLion_UI::empty_state( __( 'No product with several tiers yet.', 'keylion-upgrades' ) );
		} else {
			echo '<div class="kl-table-wrap"><table class="kl-table"><thead><tr><th>' . esc_html__( 'Product', 'keylion-upgrades' ) . '</th><th>' . esc_html__( 'From tier', 'keylion-upgrades' ) . '</th><th>' . esc_html__( 'Can upgrade to', 'keylion-upgrades' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $row ) {
				echo '<tr><td>' . esc_html( $row[0] ) . '</td><td>' . esc_html( $row[1] ) . '</td><td>' . ( $row[2] ? esc_html( implode( ', ', $row[2] ) ) : '&mdash;' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</tbody></table></div>';
		}
		echo '</div>';
	}

	/** Rows of product name, tier name, and the tier names it can upgrade to. */
	private static function paths() {
		$out = array();
		foreach ( KeyLion_Products::managed() as $row ) {
			if ( (int) $row['parent_id'] || 'archived' === $row['status'] ) {
				continue;
			}
			$parent = wc_get_product( (int) $row['product_id'] );
			if ( ! $parent || ! $parent->is_type( 'variable' ) ) {
				continue;
			}
			foreach ( $parent->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( ! $child ) {
					continue;
				}
				$names = array();
				foreach ( KeyLion_UP::targets_for_tier( $child_id ) as $target ) {
					$names[] = self::tier_name( $target );
				}
				$out[] = array( wp_strip_all_tags( $parent->get_name() ), self::tier_name( $child ), $names );
			}
		}
		return $out;
	}

	private static function tier_name( $product ) {
		$label = wc_get_formatted_variation( $product, true, false, false );
		return wp_strip_all_tags( $label ? $label : $product->get_name() );
	}

	public static function handle_save() {
		KeyLion_Admin::verify( 'up_save' );
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- verified above; sanitize() cleans every value.
		$raw = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array();
		// phpcs:enable
		update_option( KeyLion_UP::OPT, KeyLion_UP::sanitize( $raw ), false );
		KeyLion_Admin::redirect( 'upgrades', array( 'kl_notice' => 'up_saved' ) );
	}
}
