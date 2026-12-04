<?php
/**
 * All Access admin page: pass settings per product or tier, store messages, recount tool.
 *
 * @package KeyLion_All_Access
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_AA_Admin {

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_filter( 'keylion_notice_messages', array( __CLASS__, 'messages' ) );
		add_action( 'admin_post_keylion_aa_save', array( __CLASS__, 'handle_save' ) );
	}

	public static function messages( $m ) {
		$m['aa_saved'] = __( 'All Access settings saved.', 'keylion-all-access' );
		return $m;
	}

	public static function register_page( $pages ) {
		$pages['all-access'] = array(
			'title' => __( 'All Access', 'keylion-all-access' ),
			'cb'    => array( __CLASS__, 'render_page' ),
			'order' => 55,
		);
		return $pages;
	}

	/** Products and tiers that can be a pass: id => name. */
	private static function targets() {
		$out = array();
		foreach ( KeyLion_Products::managed() as $row ) {
			$tiers = KeyLion_Products::tiers_of( $row['product_id'] );
			$list  = $tiers ? wp_list_pluck( $tiers, 'product_id' ) : array( $row['product_id'] );
			foreach ( $list as $id ) {
				$product = wc_get_product( $id );
				if ( $product ) {
					$out[ (int) $id ] = wp_strip_all_tags( $product->get_formatted_name() );
				}
			}
		}
		return $out;
	}

	public static function render_page() {
		$targets = self::targets();
		$passes  = KeyLion_AA::passes();
		$s       = KeyLion_AA::settings();
		$cats    = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		$cats    = is_wp_error( $cats ) ? array() : $cats;
		$parents = array();
		foreach ( KeyLion_Products::managed() as $row ) {
			$p = wc_get_product( $row['product_id'] );
			if ( $p ) {
				$parents[ (int) $row['product_id'] ] = wp_strip_all_tags( $p->get_name() );
			}
		}

		if ( ! $targets ) {
			echo '<div class="kl-card">';
			KeyLion_UI::empty_state( __( 'Add a product in KeyLion first, then turn it into a pass here.', 'keylion-all-access' ) );
			echo '</div>';
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'aa_save' );
		echo '<div class="kl-tabs" data-kl-tabs role="tablist">';
		echo '<button type="button" class="is-current" data-kl-tab="passes">' . esc_html__( 'Passes', 'keylion-all-access' ) . '</button>';
		echo '<button type="button" data-kl-tab="messages">' . esc_html__( 'Messages', 'keylion-all-access' ) . '</button>';
		echo '</div>';
		echo '<div class="kl-tab-panel" data-kl-panel="passes">';

		$enabled_ids = array();
		foreach ( $targets as $tid => $tname ) {
			if ( ! empty( $passes[ $tid ]['enabled'] ) ) {
				$enabled_ids[] = (int) $tid;
			}
		}
		echo '<div class="kl-card kl-card--table kl-card--form"><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html__( 'All-access passes', 'keylion-all-access' ) . '</h2></div><div class="kl-card__body kl-form-rows">';
		KeyLion_UI::multiselect(
			__( 'All Access Products', 'keylion-all-access' ),
			$targets,
			$enabled_ids,
			'pass[%d][enabled]',
			array(
				'targets' => true,
				'add'     => __( 'Add product', 'keylion-all-access' ),
				'search'  => __( 'Search products...', 'keylion-all-access' ),
				'none'    => __( 'No products found.', 'keylion-all-access' ),
				'remove'  => __( 'Remove', 'keylion-all-access' ),
				'empty'   => __( 'No passes yet. Add a product to turn its license key into a master key.', 'keylion-all-access' ),
				'desc'    => __( 'Its license key becomes a master key that unlocks the products you choose below.', 'keylion-all-access' ),
			)
		);
		echo '</div></div>';
		echo '<div class="kl-cards-grid">';
		foreach ( $targets as $id => $name ) {
			$cfg  = wp_parse_args( isset( $passes[ $id ] ) ? $passes[ $id ] : array(), KeyLion_AA::pass_defaults() );
			$base = 'pass[' . (int) $id . ']';
			echo '<div class="kl-card kl-card--table kl-card--form" data-kl-ms-target="' . (int) $id . '"' . ( empty( $cfg['enabled'] ) ? ' hidden' : '' ) . '><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html( $name ) . '</h2></div><div class="kl-card__body kl-form-rows">';
			KeyLion_UI::select(
				$base . '[mode]',
				$cfg['mode'],
				array(
					'all'        => __( 'Every licensed product in the store', 'keylion-all-access' ),
					'categories' => __( 'Products in chosen categories', 'keylion-all-access' ),
					'products'   => __( 'A chosen list of products', 'keylion-all-access' ),
				),
				__( 'Covers', 'keylion-all-access' )
			);
			if ( $cats ) {
				$cat_opts = array();
				$cat_sel  = array();
				foreach ( $cats as $term ) {
					$cat_opts[ (int) $term->term_id ] = $term->name;
					if ( in_array( (int) $term->term_id, $cfg['categories'], true ) ) {
						$cat_sel[] = (int) $term->term_id;
					}
				}
				KeyLion_UI::multiselect(
					__( 'Categories', 'keylion-all-access' ),
					$cat_opts,
					$cat_sel,
					$base . '[categories][%d]',
					array(
						'depends' => $base . '[mode]=categories',
						'add'     => __( 'Add category', 'keylion-all-access' ),
						'search'  => __( 'Search categories...', 'keylion-all-access' ),
						'none'    => __( 'No categories found.', 'keylion-all-access' ),
						'remove'  => __( 'Remove', 'keylion-all-access' ),
					)
				);
			}
			$prod_opts = array();
			$prod_sel  = array();
			foreach ( $parents as $pid => $pname ) {
				if ( $pid !== $id ) {
					$prod_opts[ (int) $pid ] = $pname;
					if ( in_array( (int) $pid, $cfg['products'], true ) ) {
						$prod_sel[] = (int) $pid;
					}
				}
			}
			KeyLion_UI::multiselect(
				__( 'Products', 'keylion-all-access' ),
				$prod_opts,
				$prod_sel,
				$base . '[products][%d]',
				array(
					'depends' => $base . '[mode]=products',
					'add'     => __( 'Add product', 'keylion-all-access' ),
					'search'  => __( 'Search products...', 'keylion-all-access' ),
					'none'    => __( 'No products found.', 'keylion-all-access' ),
					'remove'  => __( 'Remove', 'keylion-all-access' ),
				)
			);
			KeyLion_UI::toggle( $base . '[future]', $cfg['future'], __( 'Include products added later', 'keylion-all-access' ), __( 'Applies to "every product" and "categories". Off: the pass only covers products that existed when it was bought.', 'keylion-all-access' ));
			echo '<div class="kl-row">';
			KeyLion_UI::input( $base . '[limit]', $cfg['limit'], __( 'Download limit', 'keylion-all-access' ), __( '0 means unlimited.', 'keylion-all-access' ), array( 'type' => 'number', 'min' => 0, 'small' => true ) );
			KeyLion_UI::select( $base . '[period]', $cfg['period'], array( 'day' => __( 'Per day', 'keylion-all-access' ), 'week' => __( 'Per week', 'keylion-all-access' ), 'month' => __( 'Per month', 'keylion-all-access' ), 'year' => __( 'Per year', 'keylion-all-access' ), 'total' => __( 'In total', 'keylion-all-access' ) ), __( 'Counted', 'keylion-all-access' ) );
			echo '</div>';
			KeyLion_UI::toggle( $base . '[redownload]', $cfg['redownload'], __( 'Re-downloads count toward the limit', 'keylion-all-access' ) );
			KeyLion_UI::input( $base . '[member_discount]', $cfg['member_discount'], __( 'Member discount (%)', 'keylion-all-access' ), __( 'Pass holders get this much off covered products in the cart. 0 turns it off.', 'keylion-all-access' ), array( 'type' => 'number', 'min' => 0, 'max' => 100, 'step' => '0.5', 'small' => true ) );
			echo '</div></div>';
		}

		echo '</div>';
		echo '</div>';
		echo '<div class="kl-tab-panel" data-kl-panel="messages" hidden>';
		echo '<div class="kl-card kl-card--table kl-card--form"><div class="kl-toolbar kl-card__head"><h2 class="kl-card__title">' . esc_html__( 'Messages', 'keylion-all-access' ) . '</h2></div><div class="kl-card__body kl-form-rows">';
		foreach ( array( 'expired' => __( 'Pass expired', 'keylion-all-access' ), 'not_covered' => __( 'Product not covered', 'keylion-all-access' ), 'limit' => __( 'Download limit reached', 'keylion-all-access' ) ) as $key => $label ) {
			KeyLion_UI::input( 'settings[msg_' . $key . ']', $s[ 'msg_' . $key ], $label );
			/* translators: %s: message name, for example "Pass expired". */
			KeyLion_UI::input( 'settings[url_' . $key . ']', $s[ 'url_' . $key ], sprintf( __( '%s link (optional)', 'keylion-all-access' ), $label ), '', array( 'type' => 'url', 'placeholder' => 'https://' ) );
		}
		echo '</div></div>';
		echo '</div>';
		echo '<p class="kl-actions-end"><button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Save changes', 'keylion-all-access' ) . '</button></p></form>';
	}

	public static function handle_save() {
		KeyLion_Admin::verify( 'aa_save' );
		$targets = self::targets();
		$passes  = array();
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- verified above; every value goes through sanitize_pass().
		$posted = isset( $_POST['pass'] ) && is_array( $_POST['pass'] ) ? wp_unslash( $_POST['pass'] ) : array();
		foreach ( $posted as $id => $raw ) {
			if ( isset( $targets[ (int) $id ] ) ) {
				$passes[ (int) $id ] = KeyLion_AA::sanitize_pass( $raw );
			}
		}
		$in = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array();
		// phpcs:enable
		$settings = array();
		foreach ( KeyLion_AA::settings() as $key => $default ) {
			$value            = isset( $in[ $key ] ) ? (string) $in[ $key ] : $default;
			$settings[ $key ] = 0 === strpos( $key, 'url_' ) ? esc_url_raw( $value ) : sanitize_text_field( $value );
		}
		update_option( KeyLion_AA::OPT_PASSES, $passes, false );
		update_option( KeyLion_AA::OPT_SETTINGS, $settings, false );
		KeyLion_Admin::redirect( 'all-access', array( 'kl_notice' => 'aa_saved' ) );
	}
}
