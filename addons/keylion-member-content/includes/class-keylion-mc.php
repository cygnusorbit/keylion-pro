<?php
/**
 * Member Content: show content only to people with a valid license.
 *
 * A rule is either "any valid license" or "a valid license for one of these products". A license
 * that covers more than its own product (All Access) counts through the keylion_license_covers filter.
 *
 * @package KeyLion_Member_Content
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_MC {

	const OPT      = 'keylion_mc_settings';
	const META     = '_keylion_mc_rule';
	const SHORTCODE = 'keylion_members';

	/* ----------------------------------------------------------------- config */

	public static function default_message() {
		return __( 'This content is for customers with a valid license.', 'keylion-member-content' );
	}

	public static function defaults() {
		return array(
			'message'    => self::default_message(),
			'show_login' => 1,
		);
	}

	public static function settings() {
		return array_merge( self::defaults(), (array) get_option( self::OPT, array() ) );
	}

	public static function sanitize( $raw ) {
		$raw     = is_array( $raw ) ? $raw : array();
		$message = isset( $raw['message'] ) ? trim( sanitize_textarea_field( $raw['message'] ) ) : '';
		return array(
			'message'    => '' === $message ? self::default_message() : $message,
			'show_login' => empty( $raw['show_login'] ) ? 0 : 1,
		);
	}

	/* ---------------------------------------------------------- pure helpers */

	/** "12, 7 ,x,12" -> array(12, 7). */
	public static function parse_ids( $value ) {
		$parts = is_array( $value ) ? $value : preg_split( '/[\s,]+/', (string) $value );
		$ids   = array();
		foreach ( $parts as $p ) {
			$n = (int) $p;
			if ( $n > 0 ) {
				$ids[ $n ] = $n;
			}
		}
		return array_values( $ids );
	}

	/** A saved rule: mode any or products, plus the product ids. Anything else means "not protected". */
	public static function clean_rule( $mode, $ids ) {
		$mode = (string) $mode;
		if ( 'any' === $mode ) {
			return array( 'mode' => 'any', 'products' => array() );
		}
		$ids = self::parse_ids( $ids );
		if ( 'products' === $mode && $ids ) {
			return array( 'mode' => 'products', 'products' => $ids );
		}
		return array( 'mode' => 'off', 'products' => array() );
	}

	/**
	 * Does somebody holding these licenses pass the rule?
	 *
	 * @param array $rule    Output of clean_rule().
	 * @param array $covered One list of covered product ids per valid license.
	 */
	public static function passes( $rule, $covered ) {
		if ( ! is_array( $rule ) || empty( $rule['mode'] ) || 'off' === $rule['mode'] ) {
			return true;
		}
		if ( 'any' === $rule['mode'] ) {
			return count( $covered ) > 0;
		}
		foreach ( $covered as $ids ) {
			if ( array_intersect( array_map( 'intval', (array) $ids ), array_map( 'intval', $rule['products'] ) ) ) {
				return true;
			}
		}
		return false;
	}

	/* ----------------------------------------------------------------- access */

	/** Covered product ids of every valid license the current visitor holds. */
	public static function covered_lists() {
		if ( ! is_user_logged_in() ) {
			return array();
		}
		$user = wp_get_current_user();
		$out  = array();
		foreach ( KeyLion_Licenses::for_customer( (int) $user->ID, $user->user_email ) as $license ) {
			if ( ! KeyLion_Licenses::is_valid( $license ) ) {
				continue;
			}
			$out[] = (array) apply_filters( 'keylion_license_covers', array( (int) $license['product_id'] ), $license );
		}
		return $out;
	}

	public static function can_view( $rule ) {
		if ( current_user_can( 'edit_others_posts' ) ) {
			return true;
		}
		return self::passes( $rule, self::covered_lists() );
	}

	public static function rule_of( $post_id ) {
		$saved = get_post_meta( (int) $post_id, self::META, true );
		return is_array( $saved ) ? self::clean_rule( isset( $saved['mode'] ) ? $saved['mode'] : '', isset( $saved['products'] ) ? $saved['products'] : array() ) : self::clean_rule( 'off', array() );
	}

	public static function notice_html() {
		$s    = self::settings();
		$html = '<div class="keylion-members-notice"><p>' . esc_html( $s['message'] ) . '</p>';
		if ( $s['show_login'] && ! is_user_logged_in() ) {
			$html .= '<p><a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'Log in', 'keylion-member-content' ) . '</a></p>';
		}
		return $html . '</div>';
	}

	/* ------------------------------------------------------------------- boot */

	public static function boot() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_filter( 'the_content', array( __CLASS__, 'gate_content' ), 20 );
		add_filter( 'get_the_excerpt', array( __CLASS__, 'gate_excerpt' ), 20, 2 );
		if ( is_admin() ) {
			require_once KEYLION_MC_PATH . 'includes/class-keylion-mc-admin.php';
			KeyLion_MC_Admin::boot();
		}
	}

	/** [keylion_members product="12,15"]secret[/keylion_members]. No product means any valid license. */
	public static function shortcode( $atts, $content = '' ) {
		$atts = shortcode_atts( array( 'product' => '' ), $atts, self::SHORTCODE );
		$ids  = self::parse_ids( $atts['product'] );
		$rule = self::clean_rule( $ids ? 'products' : 'any', $ids );
		return self::can_view( $rule ) ? do_shortcode( $content ) : self::notice_html();
	}

	public static function gate_content( $content ) {
		$post_id = (int) get_the_ID();
		if ( ! $post_id ) {
			return $content;
		}
		$rule = self::rule_of( $post_id );
		return self::can_view( $rule ) ? $content : self::notice_html();
	}

	/** Do not leak a protected page through its excerpt. */
	public static function gate_excerpt( $excerpt, $post = null ) {
		$post = get_post( $post );
		return ( $post && ! self::can_view( self::rule_of( $post->ID ) ) ) ? '' : $excerpt;
	}
}
