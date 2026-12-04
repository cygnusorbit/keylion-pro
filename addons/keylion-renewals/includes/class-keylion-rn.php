<?php
/**
 * Renewals: reminder emails, renewal links with a discount, a renewal form and subscription sync.
 *
 * A renewal is an ordinary order line that carries the id of the key it renews. When the order is
 * paid the key's expiry moves forward and no new key is issued.
 *
 * @package KeyLion_Renewals
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_RN {

	const OPT        = 'keylion_rn_settings';
	const DB_VERSION = '1';
	const SLOTS      = 4;
	const META_ID    = '_keylion_renew_license';
	const META_DONE  = '_keylion_renewed';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'keylion_rn_sent';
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
  notice_key varchar(20) NOT NULL,
  expires_at datetime NOT NULL,
  sent_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY once (license_id,notice_key,expires_at)
) {$charset};"
		);
		update_option( 'keylion_rn_db', self::DB_VERSION, false );
	}

	public static function boot() {
		if ( get_option( 'keylion_rn_db' ) !== self::DB_VERSION ) {
			self::install();
		}
		add_action( 'keylion_daily', array( __CLASS__, 'send_due_reminders' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_link' ) );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'price_renewals' ), 25 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'cart_item_label' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'mark_order_line' ), 10, 3 );
		add_filter( 'woocommerce_coupon_is_valid', array( __CLASS__, 'maybe_block_coupon' ), 10, 1 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'process_order' ), 5 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'process_order' ), 5 );
		add_filter( 'keylion_skip_issue_line', array( __CLASS__, 'skip_issue_line' ), 10, 3 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hide_meta' ) );
		add_action( 'keylion_account_license', array( __CLASS__, 'render_account' ) );
		add_action( 'woocommerce_subscription_renewal_payment_complete', array( __CLASS__, 'on_subscription_renewal' ), 10, 2 );
		// Milo Subscriptions fires its own event with the same arguments.
		add_action( 'milo_subscriptions_renewal_payment_complete', array( __CLASS__, 'on_subscription_renewal' ), 10, 2 );
		add_shortcode( 'keylion_renewal_form', array( __CLASS__, 'shortcode_form' ) );
		add_shortcode( 'edd_renewal_form', array( __CLASS__, 'shortcode_form' ) );
		if ( is_admin() ) {
			require_once KEYLION_RN_PATH . 'includes/class-keylion-rn-admin.php';
			KeyLion_RN_Admin::boot();
		}
	}

	/* ---------------------------------------------------------------- config */

	public static function notice_defaults() {
		$subject = __( 'Your {product} license expires on {expires}', 'keylion-renewals' );
		$body    = __( "Hi {name},\n\nYour license for {product} ({key}) expires on {expires}. Renew now to keep receiving updates and support:\n\n{renew_url}\n\nThanks,\n{site}", 'keylion-renewals' );
		return array(
			array( 'enabled' => 1, 'when' => 'before', 'days' => 30, 'subject' => $subject, 'body' => $body ),
			array( 'enabled' => 1, 'when' => 'before', 'days' => 7, 'subject' => $subject, 'body' => $body ),
			array(
				'enabled' => 1,
				'when'    => 'after',
				'days'    => 3,
				'subject' => __( 'Your {product} license has expired', 'keylion-renewals' ),
				'body'    => __( "Hi {name},\n\nYour license for {product} ({key}) expired on {expires}. Renew it to get updates and support again:\n\n{renew_url}\n\nThanks,\n{site}", 'keylion-renewals' ),
			),
			array( 'enabled' => 0, 'when' => 'before', 'days' => 1, 'subject' => $subject, 'body' => $body ),
		);
	}

	public static function defaults() {
		return array(
			'enabled'       => 1,
			'discount'      => 20.0,
			'block_coupons' => 1,
			'require_email' => 0,
			'reminders'     => 1,
			'sub_sync'      => 1,
			'show_days'     => 60,
			'notices'       => self::notice_defaults(),
		);
	}

	public static function sanitize( $raw ) {
		$d   = self::defaults();
		$raw = is_array( $raw ) ? $raw : array();
		$out = array(
			'enabled'       => empty( $raw['enabled'] ) ? 0 : 1,
			'discount'      => (float) min( 100, max( 0, (float) ( isset( $raw['discount'] ) ? $raw['discount'] : $d['discount'] ) ) ),
			'block_coupons' => empty( $raw['block_coupons'] ) ? 0 : 1,
			'require_email' => empty( $raw['require_email'] ) ? 0 : 1,
			'reminders'     => empty( $raw['reminders'] ) ? 0 : 1,
			'sub_sync'      => empty( $raw['sub_sync'] ) ? 0 : 1,
			'show_days'     => min( 365, max( 0, (int) ( isset( $raw['show_days'] ) ? $raw['show_days'] : $d['show_days'] ) ) ),
			'notices'       => array(),
		);
		$in = isset( $raw['notices'] ) && is_array( $raw['notices'] ) ? array_values( $raw['notices'] ) : array();
		for ( $i = 0; $i < self::SLOTS; $i++ ) {
			$n    = isset( $in[ $i ] ) && is_array( $in[ $i ] ) ? $in[ $i ] : $d['notices'][ $i ];
			$when = isset( $n['when'] ) ? (string) $n['when'] : 'before';
			$out['notices'][] = array(
				'enabled' => empty( $n['enabled'] ) ? 0 : 1,
				'when'    => in_array( $when, array( 'before', 'after' ), true ) ? $when : 'before',
				'days'    => min( 365, max( 0, (int) ( isset( $n['days'] ) ? $n['days'] : 7 ) ) ),
				'subject' => sanitize_text_field( isset( $n['subject'] ) ? $n['subject'] : '' ),
				'body'    => sanitize_textarea_field( isset( $n['body'] ) ? $n['body'] : '' ),
			);
		}
		return $out;
	}

	public static function settings() {
		$saved = (array) get_option( self::OPT, array() );
		return $saved ? self::sanitize( wp_parse_args( $saved, self::defaults() ) ) : self::defaults();
	}

	/* ------------------------------------------------------------- helpers */

	/** A key shown without its middle: safe for emails and carts. */
	public static function mask( $key ) {
		return '' === (string) $key ? '' : '••••' . substr( (string) $key, -4 );
	}

	public static function renew_url( $license ) {
		return add_query_arg( 'keylion_renew', rawurlencode( KeyLion_Licenses::key_of( $license ) ), home_url( '/' ) );
	}

	/** Can this key be renewed: it has an end date and is not disabled. */
	public static function is_renewable( $license ) {
		return $license && ! empty( $license['expires_at'] ) && 'disabled' !== $license['status'];
	}

	/** Whole days from now until the key ends; negative once it has ended. */
	public static function days_left( $license ) {
		$ts = strtotime( $license['expires_at'] . ' UTC' );
		return (int) floor( ( $ts - time() ) / DAY_IN_SECONDS );
	}

	private static function product_for( $license ) {
		$id = (int) ( $license['variation_id'] ? $license['variation_id'] : $license['product_id'] );
		return $id ? wc_get_product( $id ) : null;
	}

	/* ----------------------------------------------------------- reminders */

	public static function expand( $text, $license ) {
		$product = self::product_for( $license );
		$user    = ! empty( $license['customer_id'] ) ? get_userdata( (int) $license['customer_id'] ) : null;
		$name    = $user && $user->first_name ? $user->first_name : ( $user ? $user->display_name : strstr( $license['email'] . '@', '@', true ) );
		$map     = array(
			'{name}'      => $name,
			'{key}'       => self::mask( KeyLion_Licenses::key_of( $license ) ),
			'{product}'   => $product ? wp_strip_all_tags( $product->get_name() ) : __( 'your product', 'keylion-renewals' ),
			'{expires}'   => wp_date( get_option( 'date_format' ), strtotime( $license['expires_at'] . ' UTC' ) ),
			'{renew_url}' => self::renew_url( $license ),
			'{site}'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
		return strtr( $text, $map );
	}

	/** Licenses whose end date falls in the window for this notice. */
	private static function candidates( $notice ) {
		global $wpdb;
		$day = DAY_IN_SECONDS;
		$n   = (int) $notice['days'];
		if ( 'before' === $notice['when'] ) {
			$from = time() + ( $n - 1 ) * $day;
			$to   = time() + ( $n + 1 ) * $day;
		} else {
			$from = time() - ( $n + 1 ) * $day;
			$to   = time() - ( $n - 1 ) * $day;
		}
		$sql = 'SELECT * FROM ' . KeyLion_DB::t( 'licenses' ) . " WHERE expires_at IS NOT NULL AND status <> 'disabled' AND email <> '' AND type <> 'stock' AND expires_at >= %s AND expires_at <= %s ORDER BY id ASC LIMIT 200";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, gmdate( 'Y-m-d H:i:s', $from ), gmdate( 'Y-m-d H:i:s', $to ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return is_array( $rows ) ? $rows : array();
	}

	private static function already_sent( $license, $key ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE license_id = %d AND notice_key = %s AND expires_at = %s', (int) $license['id'], $key, $license['expires_at'] ) ); // phpcs:ignore WordPress.DB
	}

	private static function mark_sent( $license, $key ) {
		global $wpdb;
		$wpdb->insert( self::table(), array( 'license_id' => (int) $license['id'], 'notice_key' => $key, 'expires_at' => $license['expires_at'], 'sent_at' => gmdate( 'Y-m-d H:i:s' ) ), array( '%d', '%s', '%s', '%s' ) ); // phpcs:ignore WordPress.DB
	}

	/** Daily job. Returns how many emails were sent. */
	public static function send_due_reminders() {
		$s = self::settings();
		if ( ! $s['enabled'] || ! $s['reminders'] ) {
			return 0;
		}
		$sent = 0;
		foreach ( $s['notices'] as $i => $notice ) {
			if ( empty( $notice['enabled'] ) || '' === trim( $notice['subject'] ) || '' === trim( $notice['body'] ) ) {
				continue;
			}
			$key = $notice['when'] . '-' . (int) $notice['days'] . '-' . $i;
			foreach ( self::candidates( $notice ) as $license ) {
				if ( self::already_sent( $license, $key ) || ! is_email( $license['email'] ) ) {
					continue;
				}
				$subject = wp_strip_all_tags( self::expand( $notice['subject'], $license ) );
				$body    = self::expand( $notice['body'], $license );
				$html    = wpautop( make_clickable( esc_html( $body ) ) );
				$ok      = wp_mail( $license['email'], $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
				if ( $ok ) {
					self::mark_sent( $license, $key );
					++$sent;
					KeyLion_Logger::log( 'info', 'activity', 'Renewal reminder sent', array( 'notice' => $key ), (int) $license['id'] );
				} else {
					KeyLion_Logger::log( 'error', 'activity', 'Renewal reminder could not be sent', array( 'notice' => $key ), (int) $license['id'] );
				}
			}
		}
		return $sent;
	}

	/* ------------------------------------------------------- renewal links */

	private static function notice( $message, $type = 'error' ) {
		if ( function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( $message, $type );
		}
	}

	/** Visit /?keylion_renew=KEY: put that key's renewal in the cart and go to it. */
	public static function handle_link() {
		// phpcs:ignore WordPress.Security.NonceVerification -- a public link; everything is checked against the key itself.
		if ( empty( $_GET['keylion_renew'] ) || ! function_exists( 'WC' ) ) {
			return;
		}
		$s = self::settings();
		// phpcs:ignore WordPress.Security.NonceVerification
		$license = KeyLion_Licenses::find_by_key( sanitize_text_field( wp_unslash( $_GET['keylion_renew'] ) ) );
		$back    = wc_get_page_permalink( 'myaccount' );
		if ( ! $s['enabled'] ) {
			self::notice( __( 'Renewals are not open right now.', 'keylion-renewals' ) );
			wp_safe_redirect( $back );
			exit;
		}
		if ( ! $license || ! self::is_renewable( $license ) ) {
			self::notice( __( 'That license cannot be renewed. Check the key, or contact support.', 'keylion-renewals' ) );
			wp_safe_redirect( $back );
			exit;
		}
		if ( $s['require_email'] ) {
			$user = wp_get_current_user();
			if ( ! $user->exists() || 0 !== strcasecmp( $user->user_email, $license['email'] ) ) {
				self::notice( __( 'Log in with the email address used for this license to renew it.', 'keylion-renewals' ) );
				wp_safe_redirect( $back );
				exit;
			}
		}
		$product = self::product_for( $license );
		if ( ! $product || ! $product->is_purchasable() ) {
			self::notice( __( 'This product is not on sale any more, so it cannot be renewed here.', 'keylion-renewals' ) );
			wp_safe_redirect( $back );
			exit;
		}
		if ( null === WC()->cart ) {
			wc_load_cart();
		}
		foreach ( WC()->cart->get_cart() as $line ) {
			if ( isset( $line['keylion_renew'] ) && (int) $line['keylion_renew'] === (int) $license['id'] ) {
				wp_safe_redirect( wc_get_cart_url() );
				exit;
			}
		}
		$parent  = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
		$varid   = $product->is_type( 'variation' ) ? $product->get_id() : 0;
		$attrs   = $varid ? $product->get_variation_attributes() : array();
		$added = WC()->cart->add_to_cart( $parent, 1, $varid, $attrs, array( 'keylion_renew' => (int) $license['id'] ) );
		if ( ! $added ) {
			self::notice( __( 'The renewal could not be added to your cart.', 'keylion-renewals' ) );
			wp_safe_redirect( $back );
			exit;
		}
		wp_safe_redirect( wc_get_cart_url() );
		exit;
	}

	public static function cart_item_label( $item_data, $cart_item ) {
		if ( ! empty( $cart_item['keylion_renew'] ) ) {
			$license = KeyLion_Licenses::get( (int) $cart_item['keylion_renew'] );
			if ( $license ) {
				$item_data[] = array( 'key' => __( 'Renewal of', 'keylion-renewals' ), 'value' => self::mask( KeyLion_Licenses::key_of( $license ) ) );
			}
		}
		return $item_data;
	}

	public static function price_renewals( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}
		$s = self::settings();
		foreach ( $cart->get_cart() as $line ) {
			if ( empty( $line['keylion_renew'] ) ) {
				continue;
			}
			$product          = $line['data'];
			if ( $s['discount'] > 0 && ! $product->get_meta( '_kl_rn_done' ) ) {
				$product->set_price( round( (float) $product->get_price() * ( 1 - $s['discount'] / 100 ), wc_get_price_decimals() ) );
				$product->add_meta_data( '_kl_rn_done', 1, true );
			}
		}
	}

	private static function cart_has_renewal() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}
		foreach ( WC()->cart->get_cart() as $line ) {
			if ( ! empty( $line['keylion_renew'] ) ) {
				return true;
			}
		}
		return false;
	}

	public static function maybe_block_coupon( $valid ) {
		if ( $valid && self::settings()['block_coupons'] && self::cart_has_renewal() ) {
			throw new Exception( esc_html__( 'Discount codes cannot be used on a license renewal.', 'keylion-renewals' ), 100 ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
		}
		return $valid;
	}

	public static function mark_order_line( $item, $cart_key, $values ) {
		if ( ! empty( $values['keylion_renew'] ) ) {
			$license = KeyLion_Licenses::get( (int) $values['keylion_renew'] );
			$item->add_meta_data( self::META_ID, (int) $values['keylion_renew'], true );
			if ( $license ) {
				$item->add_meta_data( __( 'Renewal of', 'keylion-renewals' ), self::mask( KeyLion_Licenses::key_of( $license ) ), true );
			}
		}
	}

	/* ------------------------------------------------------ paid renewals */

	/** Keep the internal keys out of the order screen; the readable "Renewal of" line stays. */
	public static function hide_meta( $keys ) {
		return array_merge( (array) $keys, array( self::META_ID, self::META_DONE ) );
	}

	public static function skip_issue_line( $skip, $item, $order = null ) {
		if ( $skip || (bool) $item->get_meta( self::META_ID ) ) {
			return true;
		}
		// A renewal order of a subscription extends the existing key, it never sells a new one.
		if ( self::settings()['sub_sync'] && $order && is_object( $order ) && $order->get_meta( '_subscription_renewal' ) ) {
			return true;
		}
		return false;
	}

	/** Extend the key of every renewal line in a paid order. Safe to run more than once. */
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
			if ( ! $license || (int) $license['product_id'] !== (int) $item->get_product_id() || ! self::is_renewable( $license ) ) {
				$order->add_order_note( sprintf( /* translators: %d: license id */ __( 'KeyLion could not renew license #%d: it no longer matches this product.', 'keylion-renewals' ), $id ) );
				continue;
			}
			KeyLion_Licenses::renew( $id );
			$item->update_meta_data( self::META_DONE, time() );
			$item->save();
			$fresh = KeyLion_Licenses::get( $id );
			$order->add_order_note(
				sprintf(
					/* translators: 1: masked key, 2: new expiry date */
					__( 'KeyLion renewed license %1$s until %2$s.', 'keylion-renewals' ),
					self::mask( KeyLion_Licenses::key_of( $license ) ),
					wp_date( get_option( 'date_format' ), strtotime( $fresh['expires_at'] . ' UTC' ) )
				)
			);
			do_action( 'keylion_license_renewed', $id, $order );
		}
	}

	/** WooCommerce Subscriptions: every paid cycle extends the keys of the first order. */
	public static function on_subscription_renewal( $subscription, $last_order = null ) {
		if ( ! self::settings()['sub_sync'] || ! is_object( $subscription ) || ! method_exists( $subscription, 'get_parent_id' ) ) {
			return;
		}
		if ( $last_order && $last_order->get_meta( '_keylion_rn_synced' ) ) {
			return;
		}
		foreach ( KeyLion_Licenses::for_order( (int) $subscription->get_parent_id() ) as $license ) {
			if ( self::is_renewable( $license ) ) {
				KeyLion_Licenses::renew( (int) $license['id'] );
			}
		}
		if ( $last_order ) {
			$last_order->update_meta_data( '_keylion_rn_synced', time() );
			$last_order->save();
		}
	}

	/* ----------------------------------------------------------- My Account */

	public static function render_account( $license ) {
		$s = self::settings();
		if ( ! $s['enabled'] || ! self::is_renewable( $license ) ) {
			return;
		}
		$left = self::days_left( $license );
		if ( $left > (int) $s['show_days'] ) {
			return;
		}
		echo '<div class="kl-account__meta"><span>';
		echo $left < 0 ? esc_html__( 'Expired', 'keylion-renewals' ) : sprintf( /* translators: %d: days */ esc_html( _n( 'Ends in %d day', 'Ends in %d days', $left, 'keylion-renewals' ) ), (int) $left );
		echo '</span> <a class="button" href="' . esc_url( self::renew_url( $license ) ) . '">' . esc_html__( 'Renew', 'keylion-renewals' ) . '</a></div>';
	}

	/* -------------------------------------------------------------- shortcode */

	public static function shortcode_form() {
		$s = self::settings();
		if ( ! $s['enabled'] ) {
			return '';
		}
		ob_start();
		echo '<div class="keylion-renewal-form">';
		if ( is_user_logged_in() ) {
			$user = wp_get_current_user();
			$list = array();
			foreach ( KeyLion_Licenses::for_customer( $user->ID, $user->user_email ) as $license ) {
				if ( self::is_renewable( $license ) ) {
					$list[] = $license;
				}
			}
			if ( $list ) {
				echo '<ul>';
				foreach ( $list as $license ) {
					$product = self::product_for( $license );
					echo '<li>' . esc_html( $product ? wp_strip_all_tags( $product->get_name() ) : '' ) . ' ' . esc_html( self::mask( KeyLion_Licenses::key_of( $license ) ) ) . ' &mdash; <a href="' . esc_url( self::renew_url( $license ) ) . '">' . esc_html__( 'Renew', 'keylion-renewals' ) . '</a></li>';
				}
				echo '</ul>';
			}
		}
		echo '<form method="get" action="' . esc_url( home_url( '/' ) ) . '">';
		echo '<p><label>' . esc_html__( 'License key', 'keylion-renewals' ) . '<br /><input type="text" name="keylion_renew" value="" required="required" autocomplete="off" /></label></p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Renew license', 'keylion-renewals' ) . '</button></p>';
		echo '</form></div>';
		return ob_get_clean();
	}
}
