<?php
/**
 * Upgrades: a customer pays to move a license to a bigger tier of the same product.
 *
 * An upgrade is an ordinary order line that carries the id of the key it upgrades. When the order is paid
 * the same key moves to the new tier (activation limit and settings), and no new key is issued.
 *
 * @package KeyLion_Upgrades
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_UP {

	const OPT        = 'keylion_up_settings';
	const META_ID    = '_keylion_upgrade_license';
	const META_FRESH = '_keylion_upgrade_fresh';
	const META_DONE  = '_keylion_upgraded';

	/* ---------------------------------------------------------------- config */

	public static function methods() {
		return array(
			'time'   => __( 'Price difference scaled by the time left (the end date stays)', 'keylion-upgrades' ),
			'cost'   => __( 'Full price difference (the end date stays)', 'keylion-upgrades' ),
			'credit' => __( 'Credit for the unused time, then a fresh term from today', 'keylion-upgrades' ),
		);
	}

	public static function defaults() {
		return array(
			'enabled'        => 1,
			'method'         => 'time',
			'extra_discount' => 0.0,
			'block_coupons'  => 1,
			'require_email'  => 0,
		);
	}

	public static function settings() {
		return array_merge( self::defaults(), (array) get_option( self::OPT, array() ) );
	}

	public static function sanitize( $raw ) {
		$d      = self::defaults();
		$raw    = is_array( $raw ) ? $raw : array();
		$method = isset( $raw['method'] ) ? (string) $raw['method'] : $d['method'];
		return array(
			'enabled'        => empty( $raw['enabled'] ) ? 0 : 1,
			'method'         => in_array( $method, array( 'time', 'cost', 'credit' ), true ) ? $method : $d['method'],
			'extra_discount' => (float) min( 100, max( 0, (float) ( isset( $raw['extra_discount'] ) ? $raw['extra_discount'] : $d['extra_discount'] ) ) ),
			'block_coupons'  => empty( $raw['block_coupons'] ) ? 0 : 1,
			'require_email'  => empty( $raw['require_email'] ) ? 0 : 1,
		);
	}

	public static function mask( $key ) {
		$key = (string) $key;
		return '' === $key ? '' : '••••' . substr( $key, -4 );
	}

	/* ---------------------------------------------------------------- pricing */

	/**
	 * What an upgrade costs.
	 *
	 * @param float  $old_price Price of the tier the customer has.
	 * @param float  $new_price Price of the tier they move to.
	 * @param string $method    time, cost or credit.
	 * @param int    $remaining Seconds left on the license (0 when ended).
	 * @param int    $term      Seconds in a full term of the old tier; 0 for a lifetime license.
	 * @param float  $extra     Extra discount, in percent.
	 * @return array pay (the amount), fresh_term (true when a new term starts today), fraction (share of the term left).
	 */
	public static function calc( $old_price, $new_price, $method, $remaining, $term, $extra = 0.0 ) {
		$old       = max( 0.0, (float) $old_price );
		$new       = max( 0.0, (float) $new_price );
		$term      = (int) $term;
		$remaining = max( 0, (int) $remaining );
		$fraction  = $term <= 0 ? 1.0 : min( 1.0, $remaining / $term );
		$fresh     = false;
		if ( 'credit' === $method ) {
			$pay   = max( 0.0, $new - $old * $fraction );
			$fresh = true;
		} elseif ( 'cost' === $method ) {
			$pay = max( 0.0, $new - $old );
		} else {
			$pay = max( 0.0, $new - $old ) * $fraction;
		}
		$extra = min( 100.0, max( 0.0, (float) $extra ) );
		$pay   = $pay * ( 1 - $extra / 100 );
		return array(
			'pay'        => round( $pay, 2 ),
			'fresh_term' => $fresh,
			'fraction'   => $fraction,
		);
	}

	/** Seconds in one full term of a license, from its saved settings. 0 for lifetime. */
	private static function term_of( $license, $now ) {
		$settings = json_decode( (string) $license['settings'], true );
		$expires  = KeyLion_Licenses::expiry_for( is_array( $settings ) ? $settings : array(), $now );
		return $expires ? max( 0, (int) strtotime( $expires . ' UTC' ) - $now ) : 0;
	}

	/** Quote for upgrading $license to the tier $target (a WC_Product). */
	public static function quote( $license, $target ) {
		$s    = self::settings();
		$from = wc_get_product( (int) ( $license['variation_id'] ? $license['variation_id'] : $license['product_id'] ) );
		$now  = time();
		$left = empty( $license['expires_at'] ) ? 0 : max( 0, (int) strtotime( $license['expires_at'] . ' UTC' ) - $now );
		$q    = self::calc( $from ? (float) $from->get_price() : 0.0, (float) $target->get_price(), $s['method'], $left, self::term_of( $license, $now ), $s['extra_discount'] );
		$q['pay'] = round( $q['pay'], wc_get_price_decimals() );
		return $q;
	}

	/* ------------------------------------------------------------------ paths */

	/** Tiers of the same product that cost more than the tier $from_id. Returns id => WC_Product. */
	public static function targets_for_tier( $from_id ) {
		$from = wc_get_product( (int) $from_id );
		if ( ! $from || ! $from->is_type( 'variation' ) ) {
			return array();
		}
		$parent = wc_get_product( (int) $from->get_parent_id() );
		if ( ! $parent || ! $parent->is_type( 'variable' ) ) {
			return array();
		}
		$out = array();
		foreach ( $parent->get_children() as $child_id ) {
			$child_id = (int) $child_id;
			if ( $child_id === (int) $from_id ) {
				continue;
			}
			$child = wc_get_product( $child_id );
			if ( ! $child || ! $child->is_purchasable() ) {
				continue;
			}
			$row = KeyLion_Products::row( KeyLion_Products::original_id( $child_id ) );
			if ( ! $row || in_array( $row['status'], array( 'needs_settings', 'archived' ), true ) ) {
				continue;
			}
			$settings = KeyLion_Products::get_settings( $child_id );
			if ( empty( $settings['enabled'] ) || (float) $child->get_price() <= (float) $from->get_price() ) {
				continue;
			}
			$out[ $child_id ] = $child;
		}
		return $out;
	}

	public static function is_upgradable( $license ) {
		return $license && KeyLion_Licenses::is_valid( $license ) && ! empty( $license['variation_id'] );
	}

	public static function targets( $license ) {
		return self::is_upgradable( $license ) ? self::targets_for_tier( KeyLion_Products::original_id( (int) $license['variation_id'] ) ) : array();
	}

	public static function upgrade_url( $license, $target_id ) {
		return add_query_arg(
			array(
				'keylion_upgrade' => rawurlencode( KeyLion_Licenses::key_of( $license ) ),
				'to'              => (int) $target_id,
			),
			home_url( '/' )
		);
	}

	/* ------------------------------------------------------------------- boot */

	public static function boot() {
		add_action( 'template_redirect', array( __CLASS__, 'handle_link' ) );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'price_upgrades' ), 26 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'cart_item_label' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'mark_order_line' ), 10, 3 );
		add_filter( 'woocommerce_coupon_is_valid', array( __CLASS__, 'maybe_block_coupon' ), 10, 1 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'process_order' ), 6 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'process_order' ), 6 );
		add_filter( 'keylion_skip_issue_line', array( __CLASS__, 'skip_issue_line' ), 10, 3 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hide_meta' ) );
		add_action( 'keylion_account_license', array( __CLASS__, 'render_account' ) );
		if ( is_admin() ) {
			require_once KEYLION_UP_PATH . 'includes/class-keylion-up-admin.php';
			KeyLion_UP_Admin::boot();
		}
	}

	/* ------------------------------------------------------------------- cart */

	private static function notice( $message, $type = 'error' ) {
		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( $message, $type );
		}
	}

	/** Visit /?keylion_upgrade=KEY&to=TIER_ID: put that upgrade in the cart and go to it. */
	public static function handle_link() {
		// phpcs:ignore WordPress.Security.NonceVerification -- a public link; everything is checked against the key itself.
		if ( empty( $_GET['keylion_upgrade'] ) || empty( $_GET['to'] ) || ! function_exists( 'WC' ) ) {
			return;
		}
		$s = self::settings();
		// phpcs:disable WordPress.Security.NonceVerification
		$license = KeyLion_Licenses::find_by_key( sanitize_text_field( wp_unslash( $_GET['keylion_upgrade'] ) ) );
		$to      = absint( wp_unslash( $_GET['to'] ) );
		// phpcs:enable
		$back = wc_get_page_permalink( 'myaccount' );
		if ( ! $s['enabled'] ) {
			self::notice( __( 'Upgrades are not open right now.', 'keylion-upgrades' ) );
			wp_safe_redirect( $back );
			exit;
		}
		$targets = $license ? self::targets( $license ) : array();
		if ( ! $license || ! isset( $targets[ $to ] ) ) {
			self::notice( __( 'That license cannot be upgraded to this plan. Check the key, or contact support.', 'keylion-upgrades' ) );
			wp_safe_redirect( $back );
			exit;
		}
		if ( $s['require_email'] ) {
			$user = wp_get_current_user();
			if ( ! $user->exists() || 0 !== strcasecmp( $user->user_email, $license['email'] ) ) {
				self::notice( __( 'Log in with the email address used for this license to upgrade it.', 'keylion-upgrades' ) );
				wp_safe_redirect( $back );
				exit;
			}
		}
		if ( null === WC()->cart ) {
			wc_load_cart();
		}
		foreach ( WC()->cart->get_cart() as $line ) {
			if ( isset( $line['keylion_upgrade'] ) && (int) $line['keylion_upgrade'] === (int) $license['id'] ) {
				wp_safe_redirect( wc_get_cart_url() );
				exit;
			}
		}
		$product = $targets[ $to ];
		$added   = WC()->cart->add_to_cart( (int) $product->get_parent_id(), 1, (int) $product->get_id(), $product->get_variation_attributes(), array( 'keylion_upgrade' => (int) $license['id'] ) );
		if ( ! $added ) {
			self::notice( __( 'The upgrade could not be added to your cart.', 'keylion-upgrades' ) );
			wp_safe_redirect( $back );
			exit;
		}
		wp_safe_redirect( wc_get_cart_url() );
		exit;
	}

	public static function cart_item_label( $item_data, $cart_item ) {
		if ( ! empty( $cart_item['keylion_upgrade'] ) ) {
			$license = KeyLion_Licenses::get( (int) $cart_item['keylion_upgrade'] );
			if ( $license ) {
				$item_data[] = array( 'key' => __( 'Upgrade of', 'keylion-upgrades' ), 'value' => self::mask( KeyLion_Licenses::key_of( $license ) ) );
			}
		}
		return $item_data;
	}

	/** Set the price of every upgrade line. It is worked out from fresh product data, so running it twice is safe. */
	public static function price_upgrades( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}
		foreach ( $cart->get_cart() as $key => $line ) {
			if ( empty( $line['keylion_upgrade'] ) ) {
				continue;
			}
			$license = KeyLion_Licenses::get( (int) $line['keylion_upgrade'] );
			$fresh   = wc_get_product( (int) $line['variation_id'] );
			if ( ! $license || ! $fresh || ! self::is_upgradable( $license ) ) {
				$cart->remove_cart_item( $key );
				continue;
			}
			if ( (int) $line['quantity'] > 1 ) {
				$cart->set_quantity( $key, 1, false );
			}
			$quote = self::quote( $license, $fresh );
			$line['data']->set_price( $quote['pay'] );
		}
	}

	private static function cart_has_upgrade() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}
		foreach ( WC()->cart->get_cart() as $line ) {
			if ( ! empty( $line['keylion_upgrade'] ) ) {
				return true;
			}
		}
		return false;
	}

	public static function maybe_block_coupon( $valid ) {
		$s = self::settings();
		if ( $valid && $s['block_coupons'] && self::cart_has_upgrade() ) {
			return false;
		}
		return $valid;
	}

	public static function mark_order_line( $item, $cart_key, $values ) {
		if ( empty( $values['keylion_upgrade'] ) ) {
			return;
		}
		$license = KeyLion_Licenses::get( (int) $values['keylion_upgrade'] );
		if ( ! $license ) {
			return;
		}
		$fresh = wc_get_product( (int) $values['variation_id'] );
		$quote = $fresh ? self::quote( $license, $fresh ) : array( 'fresh_term' => false );
		$item->add_meta_data( self::META_ID, (int) $license['id'], true );
		$item->add_meta_data( self::META_FRESH, $quote['fresh_term'] ? 1 : 0, true );
		$item->add_meta_data( __( 'Upgrade of', 'keylion-upgrades' ), self::mask( KeyLion_Licenses::key_of( $license ) ), true );
	}

	/* ------------------------------------------------------ paid upgrades */

	public static function hide_meta( $keys ) {
		return array_merge( (array) $keys, array( self::META_ID, self::META_FRESH, self::META_DONE ) );
	}

	public static function skip_issue_line( $skip, $item, $order = null ) {
		return $skip || (bool) $item->get_meta( self::META_ID );
	}

	/** Move the key of every upgrade line in a paid order to its new tier. Safe to run more than once. */
	public static function process_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$delivery = KeyLion_Settings::get( 'delivery_status', 'completed' );
		if ( 'completed' === $delivery && 'completed' !== $order->get_status() ) {
			return;
		}
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$id = (int) $item->get_meta( self::META_ID );
			if ( ! $id || $item->get_meta( self::META_DONE ) ) {
				continue;
			}
			$license = KeyLion_Licenses::get( $id );
			$to_id   = KeyLion_Products::original_id( (int) $item->get_variation_id() );
			$targets = $license ? self::targets( $license ) : array();
			if ( ! $license || ! isset( $targets[ $to_id ] ) ) {
				$order->add_order_note( sprintf( /* translators: %d: license id */ __( 'KeyLion could not upgrade license #%d: it no longer matches this plan.', 'keylion-upgrades' ), $id ) );
				continue;
			}
			$from_id  = (int) $license['variation_id'];
			$settings = KeyLion_Products::get_settings( $to_id );
			$fields   = array(
				'product_id'       => KeyLion_Products::original_id( (int) $item->get_product_id() ),
				'variation_id'     => $to_id,
				'activation_limit' => (int) $settings['activation_limit'],
				'settings'         => wp_json_encode( $settings ),
			);
			if ( $item->get_meta( self::META_FRESH ) ) {
				$fields['expires_at'] = KeyLion_Licenses::expiry_for( $settings );
			}
			KeyLion_Licenses::update( $id, $fields );
			$item->update_meta_data( self::META_DONE, time() );
			$item->save();
			KeyLion_Logger::log( 'info', 'activity', 'License upgraded', array( 'from' => $from_id, 'to' => $to_id, 'order' => $order->get_id() ), $id );
			$order->add_order_note(
				sprintf(
					/* translators: 1: masked key, 2: new plan name */
					__( 'KeyLion upgraded license %1$s to %2$s.', 'keylion-upgrades' ),
					self::mask( KeyLion_Licenses::key_of( $license ) ),
					wp_strip_all_tags( $targets[ $to_id ]->get_name() )
				)
			);
			do_action( 'keylion_license_upgraded', $id, $from_id, $to_id, $order );
		}
	}

	/* ------------------------------------------------------------ My Account */

	public static function render_account( $license ) {
		if ( ! self::settings()['enabled'] ) {
			return;
		}
		$targets = self::targets( $license );
		if ( ! $targets ) {
			return;
		}
		echo '<div class="keylion-upgrade"><strong>' . esc_html__( 'Upgrade this license', 'keylion-upgrades' ) . '</strong><ul>';
		foreach ( $targets as $id => $product ) {
			$quote = self::quote( $license, $product );
			$label = wc_get_formatted_variation( $product, true, false, false );
			echo '<li>' . esc_html( wp_strip_all_tags( $label ? $label : $product->get_name() ) );
			echo ' &mdash; ' . wp_kses_post( wc_price( $quote['pay'] ) ) . ' <a class="woocommerce-button wp-element-button button" href="' . esc_url( self::upgrade_url( $license, $id ) ) . '">' . esc_html__( 'Upgrade', 'keylion-upgrades' ) . '</a></li>';
		}
		echo '</ul></div>';
	}
}
