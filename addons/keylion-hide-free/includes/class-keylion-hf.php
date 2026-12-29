<?php
/**
 * "Hide $0.00 Product" switch on WooCommerce > Products.
 *
 * One store-wide switch. When it is on, products priced at $0.00 are hidden from the
 * WooCommerce product list in the admin and from shop, category and search listings on the
 * storefront. Product pages and direct links still work.
 *
 * @package KeyLion_Hide_Free
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_HF {

	const PARAM  = 'kl_hide_free';
	const OPTION = 'keylion_hide_free_products';

	public static function boot() {
		// Storefront listings: classic shop loop, shortcodes and the product blocks.
		add_action( 'woocommerce_product_query', array( __CLASS__, 'filter_shop' ) );
		add_filter( 'woocommerce_shortcode_products_query', array( __CLASS__, 'filter_args' ) );
		add_filter( 'query_loop_block_query_vars', array( __CLASS__, 'filter_block' ) );
		if ( is_admin() ) {
			add_action( 'load-edit.php', array( __CLASS__, 'init' ) );
		}
	}

	public static function init() {
		if ( ! self::is_product_list() ) {
			return;
		}
		self::remember();
		add_filter( 'views_edit-product', array( __CLASS__, 'add_view' ), 99 );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_query' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	private static function is_product_list() {
		$type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post'; // phpcs:ignore WordPress.Security.NonceVerification
		return 'product' === $type;
	}

	/** A switch click arrives as ?kl_hide_free=1 or 0. Save it for the whole store. */
	private static function remember() {
		if ( ! isset( $_GET[ self::PARAM ] ) || ! current_user_can( 'edit_products' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$value = '1' === sanitize_key( wp_unslash( $_GET[ self::PARAM ] ) ) ? '1' : '0'; // phpcs:ignore WordPress.Security.NonceVerification
		update_option( self::OPTION, $value );
	}

	public static function enabled() {
		return '1' === get_option( self::OPTION, '0' );
	}

	/** Adds the switch to the status links (All | Published | Trash | Sorting), after the last one. */
	public static function add_view( $views ) {
		$zero = html_entity_decode( wp_strip_all_tags( wc_price( 0 ) ), ENT_QUOTES, 'UTF-8' );
		/* translators: %s: a zero price, for example $0.00 */
		$label = sprintf( __( 'Hide %s Product', 'keylion-hide-free' ), $zero );
		$title = __( 'Hides these products from this list and from the shop. Product pages and direct links still work.', 'keylion-hide-free' );
		$html  = '<span class="kl-wcfilter" title="' . esc_attr( $title ) . '"><label class="kl-wcfilter__toggle" for="kl-wcfilter-free">';
		$html .= '<input type="checkbox" role="switch" id="kl-wcfilter-free"' . checked( self::enabled(), true, false ) . ' />';
		$html .= '<span class="kl-wcfilter__track" aria-hidden="true"><span class="kl-wcfilter__thumb"></span></span>';
		$html .= '<span class="kl-wcfilter__label">' . esc_html( $label ) . '</span></label></span>';
		$views['kl_hide_free'] = $html;
		return $views;
	}

	/** Keeps products whose price is not zero. A product with no price set stays visible. */
	private static function clause() {
		return array(
			'relation' => 'OR',
			array(
				'key'     => '_price',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => '_price',
				'value'   => '',
				'compare' => '=',
			),
			array(
				'key'     => '_price',
				'value'   => 0,
				'type'    => 'NUMERIC',
				'compare' => '>',
			),
		);
	}

	/** Admin product list. */
	public static function filter_query( $query ) {
		if ( ! $query->is_main_query() || 'product' !== $query->get( 'post_type' ) || ! self::enabled() ) {
			return;
		}
		$meta   = (array) $query->get( 'meta_query' );
		$meta[] = self::clause();
		$query->set( 'meta_query', $meta );
	}

	/** Storefront: shop, category, tag and search listings. */
	public static function filter_shop( $query ) {
		if ( is_admin() || ! self::enabled() ) {
			return;
		}
		$meta   = (array) $query->get( 'meta_query' );
		$meta[] = self::clause();
		$query->set( 'meta_query', $meta );
	}

	/** Storefront: [products] and other WooCommerce shortcodes. */
	public static function filter_args( $args ) {
		if ( is_admin() || ! self::enabled() ) {
			return $args;
		}
		$args['meta_query']   = isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array();
		$args['meta_query'][] = self::clause();
		return $args;
	}

	/** Storefront: product blocks (Product Collection, Query Loop). */
	public static function filter_block( $vars ) {
		if ( is_admin() || ! self::enabled() || ! isset( $vars['post_type'] ) || 'product' !== $vars['post_type'] ) {
			return $vars;
		}
		return self::filter_args( $vars );
	}

	public static function assets() {
		wp_enqueue_style( 'keylion-hide-free', KEYLION_HF_URL . 'assets/css/hide-free.css', array(), KEYLION_HF_VERSION );
		wp_enqueue_script( 'keylion-hide-free', KEYLION_HF_URL . 'assets/js/hide-free.js', array(), KEYLION_HF_VERSION, true );
		wp_localize_script( 'keylion-hide-free', 'keylionHideFree', array( 'param' => self::PARAM ) );
	}
}
