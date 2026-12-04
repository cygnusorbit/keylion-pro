<?php
/**
 * All Access: passes that cover many products with one master key.
 *
 * A pass is an ordinary KeyLion license on a product that has "All-access pass" switched on here.
 * Coverage is worked out live, so products added later are included unless the pass says otherwise.
 *
 * @package KeyLion_All_Access
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_AA {

	const OPT_PASSES   = 'keylion_aa_passes';
	const OPT_SETTINGS = 'keylion_aa_settings';
	const DB_VERSION   = '1';

	/** Why the last download was refused: limit or expired. Read by the message filter. */
	private static $reason = '';
	/** @var array Covered ids per license, for this request. */
	private static $cache = array();

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'keylion_aa_downloads';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t       = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$t} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  license_id bigint(20) unsigned NOT NULL,
  product_id bigint(20) unsigned NOT NULL,
  version_id bigint(20) unsigned NOT NULL DEFAULT 0,
  downloaded_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY license_time (license_id,downloaded_at)
) {$charset};"
		);
		update_option( 'keylion_aa_db', self::DB_VERSION, false );
	}

	public static function boot() {
		if ( get_option( 'keylion_aa_db' ) !== self::DB_VERSION ) {
			self::install();
		}
		add_filter( 'keylion_license_covers', array( __CLASS__, 'filter_covers' ), 10, 2 );
		add_filter( 'keylion_may_download', array( __CLASS__, 'filter_may_download' ), 10, 3 );
		add_filter( 'keylion_denied_message', array( __CLASS__, 'filter_message' ), 10, 3 );
		add_action( 'keylion_download_served', array( __CLASS__, 'record_download' ), 10, 3 );
		add_action( 'keylion_account_license', array( __CLASS__, 'render_account' ) );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'member_pricing' ), 20 );
		if ( is_admin() ) {
			require_once KEYLION_AA_PATH . 'includes/class-keylion-aa-admin.php';
			KeyLion_AA_Admin::boot();
		}
	}

	/* ---------------------------------------------------------------- config */

	public static function pass_defaults() {
		return array(
			'enabled'         => 0,
			'mode'            => 'products', // all | categories | products.
			'categories'      => array(),
			'products'        => array(),
			'future'          => 1,
			'limit'           => 0,
			'period'          => 'month', // day | week | month | year | total.
			'redownload'      => 0,
			'member_discount' => 0,
		);
	}

	public static function sanitize_pass( $raw ) {
		$d    = self::pass_defaults();
		$raw  = is_array( $raw ) ? $raw : array();
		$ids  = static function ( $list ) {
			$out = array();
			foreach ( (array) $list as $id => $on ) {
				if ( $on && absint( $id ) ) {
					$out[] = absint( $id );
				}
			}
			return $out;
		};
		$mode   = isset( $raw['mode'] ) ? (string) $raw['mode'] : $d['mode'];
		$period = isset( $raw['period'] ) ? (string) $raw['period'] : $d['period'];
		return array(
			'enabled'         => empty( $raw['enabled'] ) ? 0 : 1,
			'mode'            => in_array( $mode, array( 'all', 'categories', 'products' ), true ) ? $mode : $d['mode'],
			'categories'      => $ids( isset( $raw['categories'] ) ? $raw['categories'] : array() ),
			'products'        => $ids( isset( $raw['products'] ) ? $raw['products'] : array() ),
			'future'          => empty( $raw['future'] ) ? 0 : 1,
			'limit'           => min( 100000, max( 0, (int) ( isset( $raw['limit'] ) ? $raw['limit'] : 0 ) ) ),
			'period'          => in_array( $period, array( 'day', 'week', 'month', 'year', 'total' ), true ) ? $period : $d['period'],
			'redownload'      => empty( $raw['redownload'] ) ? 0 : 1,
			'member_discount' => (float) min( 100, max( 0, (float) ( isset( $raw['member_discount'] ) ? $raw['member_discount'] : 0 ) ) ),
		);
	}

	public static function passes() {
		return (array) get_option( self::OPT_PASSES, array() );
	}

	/** Settings of the pass a license belongs to, or null when it is not a pass. */
	public static function pass_of( $license ) {
		$all = self::passes();
		foreach ( array( (int) $license['variation_id'], (int) $license['product_id'] ) as $id ) {
			if ( $id && isset( $all[ $id ] ) && ! empty( $all[ $id ]['enabled'] ) ) {
				return wp_parse_args( $all[ $id ], self::pass_defaults() );
			}
		}
		return null;
	}

	public static function settings() {
		return wp_parse_args(
			(array) get_option( self::OPT_SETTINGS, array() ),
			array(
				'msg_expired'     => __( 'Your all-access pass has expired. Renew it to download this.', 'keylion-all-access' ),
				'url_expired'     => '',
				'msg_not_covered' => __( 'Your pass does not include this product.', 'keylion-all-access' ),
				'url_not_covered' => '',
				'msg_limit'       => __( 'You have reached the download limit of your pass for this period.', 'keylion-all-access' ),
				'url_limit'       => '',
			)
		);
	}

	/** One of the six pass states: active, expired, awaiting, renewed, upgraded, invalid. */
	public static function pass_state( $license ) {
		$flags = (array) json_decode( (string) $license['settings'], true );
		if ( ! empty( $flags['aa_state'] ) && in_array( $flags['aa_state'], array( 'renewed', 'upgraded', 'awaiting' ), true ) ) {
			return $flags['aa_state'];
		}
		$status = KeyLion_Licenses::effective_status( $license );
		if ( 'disabled' === $status ) {
			return 'invalid';
		}
		return 'expired' === $status ? 'expired' : 'active';
	}

	/* -------------------------------------------------------------- coverage */

	/** Product IDs a pass covers right now. */
	public static function covered_for( $license, $pass ) {
		if ( isset( self::$cache[ $license['id'] ] ) ) {
			return self::$cache[ $license['id'] ];
		}
		$ids = array();
		if ( 'all' === $pass['mode'] ) {
			foreach ( KeyLion_Products::managed() as $row ) {
				$ids[] = (int) $row['product_id'];
			}
		} elseif ( 'categories' === $pass['mode'] && $pass['categories'] ) {
			$slugs = array();
			foreach ( $pass['categories'] as $term_id ) {
				$term = get_term( (int) $term_id, 'product_cat' );
				if ( $term && ! is_wp_error( $term ) ) {
					$slugs[] = $term->slug;
				}
			}
			if ( $slugs ) {
				$ids = array_map( 'intval', wc_get_products( array( 'category' => $slugs, 'limit' => -1, 'return' => 'ids', 'status' => 'publish' ) ) );
			}
		} elseif ( 'products' === $pass['mode'] ) {
			$ids = array_map( 'intval', $pass['products'] );
		}
		$own = array( (int) $license['product_id'], (int) $license['variation_id'] );
		$out = array();
		foreach ( array_unique( $ids ) as $id ) {
			if ( in_array( $id, $own, true ) || ! KeyLion_Products::is_licensed( $id ) ) {
				continue;
			}
			if ( ! $pass['future'] && 'products' !== $pass['mode'] ) {
				$made = get_post_field( 'post_date_gmt', $id );
				if ( $made && strtotime( $made . ' UTC' ) > strtotime( $license['created_at'] . ' UTC' ) ) {
					continue;
				}
			}
			$out[] = $id;
		}
		self::$cache[ $license['id'] ] = $out;
		return $out;
	}

	public static function filter_covers( $ids, $license ) {
		$pass = self::pass_of( $license );
		if ( ! $pass ) {
			return $ids;
		}
		return array_merge( (array) $ids, self::covered_for( $license, $pass ) );
	}

	/* ------------------------------------------------------------- downloads */

	private static function window_start( $period ) {
		$map = array( 'day' => DAY_IN_SECONDS, 'week' => WEEK_IN_SECONDS, 'month' => 30 * DAY_IN_SECONDS, 'year' => YEAR_IN_SECONDS );
		return isset( $map[ $period ] ) ? gmdate( 'Y-m-d H:i:s', time() - $map[ $period ] ) : '1970-01-01 00:00:00';
	}

	public static function used( $license, $pass ) {
		global $wpdb;
		$count = $pass['redownload'] ? 'COUNT(*)' : 'COUNT(DISTINCT product_id, version_id)';
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT {$count} FROM " . self::table() . ' WHERE license_id = %d AND downloaded_at >= %s', (int) $license['id'], self::window_start( $pass['period'] ) ) ); // phpcs:ignore WordPress.DB
	}

	private static function seen_before( $license, $pass, $version ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE license_id = %d AND product_id = %d AND version_id = %d AND downloaded_at >= %s LIMIT 1', (int) $license['id'], (int) $version['product_id'], (int) $version['id'], self::window_start( $pass['period'] ) ) ); // phpcs:ignore WordPress.DB
	}

	public static function filter_may_download( $allowed, $license, $version ) {
		self::$reason = '';
		$pass         = self::pass_of( $license );
		if ( ! $pass ) {
			return $allowed;
		}
		if ( ! $allowed ) {
			self::$reason = 'expired';
			return false;
		}
		if ( $pass['limit'] > 0 && self::used( $license, $pass ) >= $pass['limit'] ) {
			if ( ! $pass['redownload'] && self::seen_before( $license, $pass, $version ) ) {
				return true; // A repeat of something already counted is free.
			}
			self::$reason = 'limit';
			return false;
		}
		return true;
	}

	public static function filter_message( $message, $license, $version ) {
		if ( ! self::pass_of( $license ) || ( null !== $version && '' === self::$reason ) ) {
			return $message;
		}
		$s    = self::settings();
		$key  = null === $version ? 'not_covered' : ( 'limit' === self::$reason ? 'limit' : 'expired' );
		$text = $s[ 'msg_' . $key ];
		return $s[ 'url_' . $key ] ? $text . ' ' . esc_url_raw( $s[ 'url_' . $key ] ) : $text;
	}

	public static function record_download( $license, $version, $activation ) {
		global $wpdb;
		if ( ! self::pass_of( $license ) ) {
			return;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB
			self::table(),
			array(
				'license_id'    => (int) $license['id'],
				'product_id'    => (int) $version['product_id'],
				'version_id'    => (int) $version['id'],
				'downloaded_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%d', '%d', '%s' )
		);
	}

	/* ------------------------------------------------------------ My Account */

	public static function render_account( $license ) {
		$pass = self::pass_of( $license );
		if ( ! $pass ) {
			return;
		}
		$state   = self::pass_state( $license );
		$covered = self::covered_for( $license, $pass );
		echo '<div class="kl-account__meta"><span>' . esc_html__( 'All-access pass', 'keylion-all-access' ) . ': <strong>' . esc_html( ucfirst( $state ) ) . '</strong></span>';
		echo '<span>' . esc_html__( 'Products included', 'keylion-all-access' ) . ': <strong>' . (int) count( $covered ) . '</strong></span>';
		if ( $pass['limit'] > 0 ) {
			$periods = array( 'day' => __( 'per day', 'keylion-all-access' ), 'week' => __( 'per week', 'keylion-all-access' ), 'month' => __( 'per month', 'keylion-all-access' ), 'year' => __( 'per year', 'keylion-all-access' ), 'total' => __( 'in total', 'keylion-all-access' ) );
			echo '<span>' . esc_html__( 'Downloads', 'keylion-all-access' ) . ': <strong>' . (int) self::used( $license, $pass ) . ' / ' . (int) $pass['limit'] . ' ' . esc_html( $periods[ $pass['period'] ] ) . '</strong></span>';
		}
		echo '</div>';
		if ( $covered ) {
			$names = array();
			foreach ( array_slice( $covered, 0, 12 ) as $id ) {
				$p = wc_get_product( $id );
				if ( $p ) {
					$names[] = esc_html( wp_strip_all_tags( $p->get_name() ) );
				}
			}
			echo '<p class="kl-muted">' . implode( ', ', $names ) . ( count( $covered ) > 12 ? '&hellip;' : '' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	/* --------------------------------------------------------- member pricing */

	/** Best discount among the logged-in customer's valid passes, with the products it applies to. */
	private static function member_deal() {
		if ( ! is_user_logged_in() ) {
			return null;
		}
		$user = wp_get_current_user();
		$best = null;
		foreach ( KeyLion_Licenses::for_customer( $user->ID, $user->user_email ) as $license ) {
			$pass = self::pass_of( $license );
			if ( ! $pass || $pass['member_discount'] <= 0 || ! KeyLion_Licenses::is_valid( $license ) ) {
				continue;
			}
			if ( ! $best || $pass['member_discount'] > $best['percent'] ) {
				$best = array( 'percent' => (float) $pass['member_discount'], 'products' => self::covered_for( $license, $pass ) );
			}
		}
		return $best;
	}

	public static function member_pricing( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}
		if ( did_action( 'woocommerce_before_calculate_totals' ) >= 2 ) {
			return;
		}
		$deal = self::member_deal();
		if ( ! $deal ) {
			return;
		}
		foreach ( $cart->get_cart() as $item ) {
			$product = $item['data'];
			$base_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
			if ( in_array( (int) $base_id, $deal['products'], true ) ) {
				$product->set_price( round( (float) $product->get_price() * ( 1 - $deal['percent'] / 100 ), wc_get_price_decimals() ) );
			}
		}
	}
}
