<?php
/**
 * Release Emails: tell customers with a valid license that a new version is out.
 *
 * Recipients are put in a queue table (one row per version and email, so nobody gets the same
 * version twice) and sent in small batches by single cron events.
 *
 * @package KeyLion_Release_Emails
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_RE {

	const OPT     = 'keylion_re_settings';
	const OPTOUT  = 'keylion_re_optout';
	const DB_OPT  = 'keylion_re_db';
	const DB_VER  = '1';
	const CRON    = 'keylion_re_batch';

	/* ---------------------------------------------------------------- config */

	public static function default_subject() {
		return __( '{product} {version} is out', 'keylion-release-emails' );
	}

	public static function default_body() {
		return __( "Hi {name},\n\n{product} {version} is ready.\n\nWhat's new:\n{changelog}\n\nUpdate from your WordPress dashboard (Plugins), or see your license: {update_url}\n\n{site}\n\nStop these emails: {unsubscribe_url}", 'keylion-release-emails' );
	}

	public static function defaults() {
		return array(
			'auto'    => 0,
			'subject' => self::default_subject(),
			'body'    => self::default_body(),
			'batch'   => 50,
		);
	}

	public static function settings() {
		return array_merge( self::defaults(), (array) get_option( self::OPT, array() ) );
	}

	public static function sanitize( $raw ) {
		$d       = self::defaults();
		$raw     = is_array( $raw ) ? $raw : array();
		$subject = isset( $raw['subject'] ) ? trim( sanitize_text_field( $raw['subject'] ) ) : '';
		$body    = isset( $raw['body'] ) ? trim( sanitize_textarea_field( $raw['body'] ) ) : '';
		return array(
			'auto'    => empty( $raw['auto'] ) ? 0 : 1,
			'subject' => '' === $subject ? $d['subject'] : $subject,
			'body'    => '' === $body ? $d['body'] : $body,
			'batch'   => (int) min( 500, max( 5, isset( $raw['batch'] ) ? (int) $raw['batch'] : $d['batch'] ) ),
		);
	}

	/* ---------------------------------------------------------- pure helpers */

	/** Replace {placeholders}. Unknown ones are left as they are. */
	public static function expand( $template, $vars ) {
		$map = array();
		foreach ( (array) $vars as $k => $v ) {
			$map[ '{' . $k . '}' ] = (string) $v;
		}
		return strtr( (string) $template, $map );
	}

	/** Signed token for an unsubscribe link. */
	public static function token( $email, $salt ) {
		return substr( hash_hmac( 'sha256', strtolower( trim( (string) $email ) ), (string) $salt ), 0, 24 );
	}

	public static function token_ok( $email, $token, $salt ) {
		return is_string( $token ) && '' !== $token && hash_equals( self::token( $email, $salt ), $token );
	}

	/** Lowercase, drop blanks and bad addresses, remove duplicates and anyone who opted out or already got it. */
	public static function clean_recipients( $emails, $optout, $already ) {
		$skip = array_flip( array_map( 'strtolower', array_merge( (array) $optout, (array) $already ) ) );
		$out  = array();
		foreach ( (array) $emails as $email ) {
			$email = strtolower( trim( (string) $email ) );
			if ( '' === $email || false === strpos( $email, '@' ) || isset( $skip[ $email ] ) || isset( $out[ $email ] ) ) {
				continue;
			}
			$out[ $email ] = $email;
		}
		return array_values( $out );
	}

	public static function batches( $list, $size ) {
		return array_chunk( array_values( (array) $list ), max( 1, (int) $size ) );
	}

	/** True when $version is higher than every version in $others. Stops old versions or rollbacks from emailing everyone. */
	public static function is_newest( $version, $others ) {
		foreach ( (array) $others as $other ) {
			if ( version_compare( (string) $other, (string) $version, '>=' ) ) {
				return false;
			}
		}
		return true;
	}

	/** Short plain-text changelog: tags removed, trimmed to $max characters. */
	public static function brief_changelog( $text, $max = 1200 ) {
		$text = trim( preg_replace( "/\n{3,}/", "\n\n", wp_strip_all_tags( (string) $text ) ) );
		return strlen( $text ) > $max ? rtrim( substr( $text, 0, $max ) ) . '...' : $text;
	}

	/* --------------------------------------------------------------- storage */

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'keylion_re_sent';
	}

	public static function ensure_table() {
		if ( get_option( self::DB_OPT ) === self::DB_VER ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  version_id bigint(20) unsigned NOT NULL,
  email varchar(190) NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'queued',
  sent_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY version_email (version_id,email),
  KEY status (status)
) {$charset};" );
		update_option( self::DB_OPT, self::DB_VER, false );
	}

	public static function optout_list() {
		return array_map( 'strtolower', (array) get_option( self::OPTOUT, array() ) );
	}

	public static function opt_out( $email ) {
		$list   = self::optout_list();
		$list[] = strtolower( trim( $email ) );
		update_option( self::OPTOUT, array_values( array_unique( $list ) ), false );
	}

	/** Emails with a valid license for the product. */
	public static function license_emails( $product_id ) {
		global $wpdb;
		$l   = KeyLion_DB::t( 'licenses' );
		$res = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT email FROM {$l} WHERE product_id = %d AND status IN ('inactive','active') AND (expires_at IS NULL OR expires_at > %s) AND email <> ''", (int) $product_id, KeyLion_DB::now() ) ); // phpcs:ignore WordPress.DB
		return $res;
	}

	private static function already_queued( $version_id ) {
		global $wpdb;
		return (array) $wpdb->get_col( $wpdb->prepare( 'SELECT email FROM ' . self::table() . ' WHERE version_id = %d', (int) $version_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Number of people a send for this version would reach right now. */
	public static function audience( $version_id ) {
		$v = KeyLion_Releases::get( (int) $version_id );
		return $v ? self::clean_recipients( self::license_emails( (int) $v['product_id'] ), self::optout_list(), self::already_queued( $version_id ) ) : array();
	}

	/** Put everyone in the queue and start sending. Returns how many were queued. */
	public static function queue( $version_id ) {
		global $wpdb;
		self::ensure_table();
		$list = self::audience( $version_id );
		foreach ( $list as $email ) {
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . self::table() . " (version_id,email,status) VALUES (%d,%s,'queued')", (int) $version_id, $email ) ); // phpcs:ignore WordPress.DB
		}
		if ( $list && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + 5, self::CRON );
		}
		KeyLion_Logger::log( 'info', 'activity', 'Release email queued', array( 'version_id' => (int) $version_id, 'count' => count( $list ) ) );
		return count( $list );
	}

	/* ---------------------------------------------------------------- boot */

	public static function boot() {
		self::ensure_table();
		add_action( 'keylion_release_published', array( __CLASS__, 'on_published' ), 10, 2 );
		add_action( self::CRON, array( __CLASS__, 'send_batch' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_unsubscribe' ) );
		if ( is_admin() ) {
			require_once KEYLION_RE_PATH . 'includes/class-keylion-re-admin.php';
			KeyLion_RE_Admin::boot();
		}
	}

	/** Automatic send, when it is on and the new version is the highest one for the product. */
	public static function on_published( $version_id, $product_id ) {
		if ( ! self::settings()['auto'] ) {
			return;
		}
		$v = KeyLion_Releases::get( (int) $version_id );
		if ( ! $v ) {
			return;
		}
		$others = array();
		foreach ( KeyLion_Releases::history( (int) $product_id ) as $row ) {
			if ( (int) $row['id'] !== (int) $version_id ) {
				$others[] = $row['version'];
			}
		}
		if ( self::is_newest( $v['version'], $others ) ) {
			self::queue( (int) $version_id );
		}
	}

	public static function unsubscribe_url( $email ) {
		return add_query_arg(
			array(
				'keylion_unsub' => rawurlencode( strtolower( $email ) ),
				't'             => self::token( $email, wp_salt( 'auth' ) ),
			),
			home_url( '/' )
		);
	}

	public static function handle_unsubscribe() {
		// phpcs:disable WordPress.Security.NonceVerification -- a public link, protected by a signed token.
		if ( empty( $_GET['keylion_unsub'] ) || empty( $_GET['t'] ) ) {
			return;
		}
		$email = sanitize_email( rawurldecode( wp_unslash( $_GET['keylion_unsub'] ) ) );
		$token = sanitize_text_field( wp_unslash( $_GET['t'] ) );
		// phpcs:enable
		if ( ! $email || ! self::token_ok( $email, $token, wp_salt( 'auth' ) ) ) {
			wp_die( esc_html__( 'This link is not valid.', 'keylion-release-emails' ), '', array( 'response' => 400 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification -- the signed token is the proof.
		if ( empty( $_POST['keylion_unsub_confirm'] ) ) {
			// Mail scanners open links, so a plain visit only shows a button.
			$form  = '<form method="post"><p>' . esc_html__( 'Stop release emails for this address?', 'keylion-release-emails' ) . '</p>';
			$form .= '<input type="hidden" name="keylion_unsub_confirm" value="1" /><button type="submit" class="button button-primary">' . esc_html__( 'Unsubscribe', 'keylion-release-emails' ) . '</button></form>';
			wp_die( $form, esc_html__( 'Unsubscribe', 'keylion-release-emails' ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		}
		self::opt_out( $email );
		wp_die( esc_html__( 'You will not get release emails any more.', 'keylion-release-emails' ), esc_html__( 'Unsubscribed', 'keylion-release-emails' ), array( 'response' => 200 ) );
	}

	/** Send one batch from the queue, then plan the next one when anything is left. */
	public static function send_batch() {
		global $wpdb;
		self::ensure_table();
		// Two cron runs at once would email the same people twice.
		if ( get_transient( 'keylion_re_lock' ) ) {
			if ( ! wp_next_scheduled( self::CRON ) ) {
				wp_schedule_single_event( time() + 60, self::CRON );
			}
			return;
		}
		set_transient( 'keylion_re_lock', 1, 5 * MINUTE_IN_SECONDS );
		$s    = self::settings();
		$t    = self::table();
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE status = 'queued' ORDER BY id ASC LIMIT %d", (int) $s['batch'] ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out  = self::optout_list();
		foreach ( $rows as $row ) {
			$status = 'skipped';
			if ( ! in_array( strtolower( $row['email'] ), $out, true ) ) {
				$status = self::send_one( (int) $row['version_id'], $row['email'], $s ) ? 'sent' : 'failed';
			}
			$wpdb->update( $t, array( 'status' => $status, 'sent_at' => KeyLion_DB::now() ), array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB
		}
		delete_transient( 'keylion_re_lock' );
		$left = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE status = 'queued'" ); // phpcs:ignore WordPress.DB
		if ( $left && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + 60, self::CRON );
		}
	}

	private static function send_one( $version_id, $email, $s ) {
		$v = KeyLion_Releases::get( $version_id );
		if ( ! $v ) {
			return false;
		}
		$product = wc_get_product( (int) $v['product_id'] );
		$user    = get_user_by( 'email', $email );
		$vars    = array(
			'name'            => $user ? $user->display_name : __( 'there', 'keylion-release-emails' ),
			'product'         => $product ? wp_strip_all_tags( $product->get_name() ) : '',
			'version'         => $v['version'],
			'changelog'       => self::brief_changelog( $v['changelog'] ),
			'update_url'      => wc_get_page_permalink( 'myaccount' ),
			'site'            => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'unsubscribe_url' => self::unsubscribe_url( $email ),
		);
		return (bool) wp_mail( $email, self::expand( $s['subject'], $vars ), self::expand( $s['body'], $vars ) );
	}
}
