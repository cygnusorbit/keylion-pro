<?php
/**
 * Webhooks: tell your own systems what happens to licenses and releases.
 *
 * Every message is signed with the endpoint's secret and sent from WP-Cron, so a slow or broken
 * endpoint never slows a checkout or an update check. A failed message is tried again later.
 *
 * @package KeyLion_Webhooks
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_WH {

	const OPT_ENDPOINTS = 'keylion_wh_endpoints';
	const OPT_SETTINGS  = 'keylion_wh_settings';
	const CRON          = 'keylion_wh_deliver';

	/* ---------------------------------------------------------- pure helpers */

	/** Event name => label. */
	public static function events() {
		return array(
			'license.created'     => __( 'License created', 'keylion-webhooks' ),
			'license.updated'     => __( 'License changed', 'keylion-webhooks' ),
			'license.activated'   => __( 'Site activated', 'keylion-webhooks' ),
			'license.deactivated' => __( 'Site deactivated', 'keylion-webhooks' ),
			'license.flagged'     => __( 'License flagged', 'keylion-webhooks' ),
			'license.renewed'     => __( 'License renewed', 'keylion-webhooks' ),
			'license.upgraded'    => __( 'License upgraded', 'keylion-webhooks' ),
			'release.published'   => __( 'Release published', 'keylion-webhooks' ),
		);
	}

	public static function defaults() {
		return array( 'allow_http' => 0 );
	}

	public static function settings() {
		return array_merge( self::defaults(), (array) get_option( self::OPT_SETTINGS, array() ) );
	}

	public static function sanitize_settings( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		return array( 'allow_http' => empty( $raw['allow_http'] ) ? 0 : 1 );
	}

	/** True for a usable address: https (or http when allowed), with a host, no login in it. */
	public static function valid_url( $url, $allow_http = false ) {
		$parts = parse_url( (string) $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		$scheme = strtolower( $parts['scheme'] );
		return 'https' === $scheme || ( $allow_http && 'http' === $scheme );
	}

	/**
	 * Clean an endpoint. Unknown events are dropped.
	 *
	 * @return array|null Null when the address is not usable or no event is chosen.
	 */
	public static function clean_endpoint( $raw, $allow_http ) {
		$raw = is_array( $raw ) ? $raw : array();
		$url = isset( $raw['url'] ) ? trim( (string) $raw['url'] ) : '';
		if ( ! self::valid_url( $url, $allow_http ) ) {
			return null;
		}
		$chosen = array();
		foreach ( (array) ( isset( $raw['events'] ) ? $raw['events'] : array() ) as $event => $on ) {
			if ( $on && isset( self::events()[ $event ] ) ) {
				$chosen[] = $event;
			}
		}
		if ( ! $chosen ) {
			return null;
		}
		return array(
			'url'    => $url,
			'events' => $chosen,
			'active' => isset( $raw['active'] ) ? ( $raw['active'] ? 1 : 0 ) : 1,
		);
	}

	public static function subscribed( $endpoint, $event ) {
		return ! empty( $endpoint['active'] ) && in_array( $event, (array) ( isset( $endpoint['events'] ) ? $endpoint['events'] : array() ), true );
	}

	/** Only these license fields leave the site. The key itself never does. */
	public static function license_fields( $license ) {
		$out = array();
		foreach ( array( 'id', 'product_id', 'variation_id', 'order_id', 'customer_id', 'email', 'status', 'type', 'activation_limit', 'expires_at', 'created_at' ) as $k ) {
			if ( isset( $license[ $k ] ) ) {
				$out[ $k ] = in_array( $k, array( 'email', 'status', 'type', 'expires_at', 'created_at' ), true ) ? $license[ $k ] : (int) $license[ $k ];
			}
		}
		return $out;
	}

	public static function build_payload( $delivery_id, $event, $data, $now ) {
		return array(
			'id'      => (string) $delivery_id,
			'event'   => (string) $event,
			'created' => gmdate( 'c', (int) $now ),
			'data'    => $data,
		);
	}

	/** Signature the receiver can check: HMAC-SHA256 of "timestamp.body". */
	public static function sign( $body, $secret, $timestamp ) {
		return hash_hmac( 'sha256', (int) $timestamp . '.' . $body, (string) $secret );
	}

	public static function headers( $event, $delivery_id, $body, $secret, $timestamp ) {
		return array(
			'Content-Type'          => 'application/json',
			'User-Agent'            => 'KeyLion-Webhooks/' . ( defined( 'KEYLION_WH_VERSION' ) ? KEYLION_WH_VERSION : '0' ),
			'X-KeyLion-Event'       => $event,
			'X-KeyLion-Delivery'    => $delivery_id,
			'X-KeyLion-Timestamp'   => (string) (int) $timestamp,
			'X-KeyLion-Signature'   => 't=' . (int) $timestamp . ',v1=' . self::sign( $body, $secret, $timestamp ),
		);
	}

	/** Seconds to wait before try number $next_attempt (2 to 6). Null means give up. */
	public static function retry_delay( $next_attempt ) {
		$steps = array( 2 => 60, 3 => 300, 4 => 1800, 5 => 7200, 6 => 21600 );
		return isset( $steps[ (int) $next_attempt ] ) ? $steps[ (int) $next_attempt ] : null;
	}

	public static function is_success( $code ) {
		return (int) $code >= 200 && (int) $code < 300;
	}

	/* -------------------------------------------------------------- storage */

	public static function endpoints() {
		$all = get_option( self::OPT_ENDPOINTS, array() );
		return is_array( $all ) ? $all : array();
	}

	public static function save_endpoints( $all ) {
		update_option( self::OPT_ENDPOINTS, $all, false );
	}

	/* ----------------------------------------------------------------- boot */

	public static function boot() {
		add_action( 'keylion_license_created', array( __CLASS__, 'on_created' ), 10, 2 );
		add_action( 'keylion_license_updated', array( __CLASS__, 'on_updated' ), 10, 2 );
		add_action( 'keylion_license_activated', array( __CLASS__, 'on_activated' ), 10, 2 );
		add_action( 'keylion_license_deactivated', array( __CLASS__, 'on_deactivated' ), 10, 2 );
		add_action( 'keylion_license_flagged', array( __CLASS__, 'on_flagged' ), 10, 2 );
		add_action( 'keylion_license_renewed', array( __CLASS__, 'on_renewed' ), 10, 1 );
		add_action( 'keylion_license_upgraded', array( __CLASS__, 'on_upgraded' ), 10, 3 );
		add_action( 'keylion_release_published', array( __CLASS__, 'on_release' ), 10, 2 );
		add_action( self::CRON, array( __CLASS__, 'deliver' ), 10, 5 );
		if ( is_admin() ) {
			require_once KEYLION_WH_PATH . 'includes/class-keylion-wh-admin.php';
			KeyLion_WH_Admin::boot();
		}
	}

	private static function license_data( $id, $extra = array() ) {
		$row = KeyLion_Licenses::get( (int) $id );
		return $row ? array_merge( array( 'license' => self::license_fields( $row ) ), $extra ) : null;
	}

	public static function on_created( $id, $data = array() ) {
		self::dispatch( 'license.created', self::license_data( $id ) );
	}

	public static function on_updated( $id, $fields = array() ) {
		self::dispatch( 'license.updated', self::license_data( $id, array( 'changed' => array_keys( (array) $fields ) ) ) );
	}

	public static function on_activated( $id, $site = '' ) {
		self::dispatch( 'license.activated', self::license_data( $id, array( 'site' => (string) $site ) ) );
	}

	public static function on_deactivated( $id, $site = '' ) {
		self::dispatch( 'license.deactivated', self::license_data( $id, array( 'site' => (string) $site ) ) );
	}

	public static function on_flagged( $id, $reason = '' ) {
		self::dispatch( 'license.flagged', self::license_data( $id, array( 'reason' => (string) $reason ) ) );
	}

	public static function on_renewed( $id ) {
		self::dispatch( 'license.renewed', self::license_data( $id ) );
	}

	public static function on_upgraded( $id, $from = 0, $to = 0 ) {
		self::dispatch( 'license.upgraded', self::license_data( $id, array( 'from_variation_id' => (int) $from, 'to_variation_id' => (int) $to ) ) );
	}

	public static function on_release( $version_id, $product_id ) {
		$v = KeyLion_Releases::get( (int) $version_id );
		self::dispatch( 'release.published', array( 'release' => array( 'id' => (int) $version_id, 'product_id' => (int) $product_id, 'version' => $v ? $v['version'] : '' ) ) );
	}

	/** Queue one message per endpoint that asked for this event. */
	public static function dispatch( $event, $data ) {
		if ( null === $data ) {
			return 0;
		}
		$n = 0;
		foreach ( self::endpoints() as $id => $endpoint ) {
			if ( self::subscribed( $endpoint, $event ) ) {
				self::queue( $id, $event, $data );
				++$n;
			}
		}
		return $n;
	}

	public static function queue( $endpoint_id, $event, $data ) {
		$delivery = wp_generate_uuid4();
		$body     = wp_json_encode( self::build_payload( $delivery, $event, $data, time() ) );
		wp_schedule_single_event( time(), self::CRON, array( (string) $endpoint_id, $delivery, $event, $body, 1 ) );
		return $delivery;
	}

	/** Cron: send one message. A failure plans the next try, up to six in all. */
	public static function deliver( $endpoint_id, $delivery_id, $event, $body, $attempt ) {
		$all = self::endpoints();
		if ( empty( $all[ $endpoint_id ] ) || empty( $all[ $endpoint_id ]['active'] ) ) {
			return;
		}
		$endpoint = $all[ $endpoint_id ];
		$attempt  = max( 1, (int) $attempt );
		$response = wp_remote_post(
			$endpoint['url'],
			array(
				'timeout'            => 8,
				'redirection'        => 0,
				'reject_unsafe_urls' => true,
				'headers'            => self::headers( $event, $delivery_id, $body, $endpoint['secret'], time() ),
				'body'               => $body,
			)
		);
		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		if ( self::is_success( $code ) ) {
			KeyLion_Logger::log( 'info', 'webhook', 'Webhook delivered', array( 'event' => $event, 'endpoint' => $endpoint_id, 'status' => $code, 'attempt' => $attempt ) );
			return;
		}
		$delay = self::retry_delay( $attempt + 1 );
		$note  = is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . $code;
		if ( null === $delay ) {
			KeyLion_Logger::log( 'error', 'webhook', 'Webhook gave up', array( 'event' => $event, 'endpoint' => $endpoint_id, 'error' => $note, 'attempt' => $attempt ) );
			return;
		}
		KeyLion_Logger::log( 'warning', 'webhook', 'Webhook failed, will retry', array( 'event' => $event, 'endpoint' => $endpoint_id, 'error' => $note, 'attempt' => $attempt ) );
		wp_schedule_single_event( time() + $delay, self::CRON, array( (string) $endpoint_id, $delivery_id, $event, $body, $attempt + 1 ) );
	}
}
