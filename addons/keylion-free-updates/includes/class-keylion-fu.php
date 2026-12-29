<?php
/**
 * Keyless update service for free plugins: keylion/v1/free-version and keylion/v1/free-download.
 *
 * Only products the owner marked as free are served. Answers are signed like every KeyLion answer.
 * Download links are signed, expire, and are rate limited per address.
 *
 * @package KeyLion_FU
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_FU {

	const OPT      = 'keylion_fu_settings';
	const LINK_TTL = 3600;

	public static function boot() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/* -------------------------------------------------------------- settings */

	public static function defaults() {
		return array(
			'enabled'  => 0,
			'products' => array(),
			'per_hour' => 30,
		);
	}

	public static function settings() {
		return array_merge( self::defaults(), (array) get_option( self::OPT, array() ) );
	}

	public static function sanitize( $raw ) {
		$out            = self::defaults();
		$out['enabled'] = ! empty( $raw['enabled'] ) ? 1 : 0;
		$ids            = array();
		if ( isset( $raw['products'] ) && is_array( $raw['products'] ) ) {
			foreach ( $raw['products'] as $id => $on ) {
				if ( ! empty( $on ) && (int) $id > 0 ) {
					$ids[] = (int) $id;
				}
			}
		}
		$out['products'] = array_values( array_unique( $ids ) );
		$out['per_hour'] = isset( $raw['per_hour'] ) ? min( 1000, max( 1, (int) $raw['per_hour'] ) ) : 30;
		return $out;
	}

	public static function is_free( $product_id ) {
		$s = self::settings();
		return ! empty( $s['enabled'] ) && in_array( (int) $product_id, array_map( 'intval', (array) $s['products'] ), true );
	}

	/* ---------------------------------------------------------------- routes */

	public static function register_routes() {
		register_rest_route(
			KeyLion_Rest::NS,
			'/free-version',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true', // Public by design: only products marked free are answered.
				'callback'            => array( __CLASS__, 'version' ),
			)
		);
		register_rest_route(
			KeyLion_Rest::NS,
			'/free-download',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true', // The signed, expiring token is the credential.
				'callback'            => array( __CLASS__, 'download' ),
			)
		);
	}

	private static function param( $request, $key ) {
		$value = $request->get_param( $key );
		return is_scalar( $value ) ? trim( sanitize_text_field( (string) $value ) ) : '';
	}

	private static function is_local() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true )
			|| ( function_exists( 'wp_get_environment_type' ) && in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) );
	}

	private static function reply( array $data, $request, $status = 200 ) {
		$nonce = substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', self::param( $request, 'nonce' ) ), 0, 64 );
		if ( '' !== $nonce ) {
			$data['nonce'] = $nonce;
		}
		$response = new WP_REST_Response( KeyLion_Crypto::sign_response( $data ), $status );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/** Same rules as the licensed routes: HTTPS only, blocked addresses, and a per-address hourly limit. */
	private static function gate( $bucket, $limit ) {
		if ( KeyLion_Settings::on( 'https_only' ) && ! is_ssl() && ! self::is_local() ) {
			return new WP_Error( 'https_required', __( 'HTTPS is required.', 'keylion-free-updates' ), array( 'status' => 403 ) );
		}
		if ( KeyLion_Abuse::ip_blocked() ) {
			return new WP_Error( 'rate_limited', __( 'Too many failed attempts. Try again later.', 'keylion-free-updates' ), array( 'status' => 429 ) );
		}
		$addr = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$key  = 'keylion_fu_' . $bucket . '_' . md5( $addr );
		$hits = (int) get_transient( $key ) + 1;
		set_transient( $key, $hits, HOUR_IN_SECONDS );
		if ( $hits > $limit ) {
			return new WP_Error( 'rate_limited', __( 'Too many requests. Try again later.', 'keylion-free-updates' ), array( 'status' => 429 ) );
		}
		return true;
	}

	/* --------------------------------------------------------------- version */

	public static function version( $request ) {
		$s    = self::settings();
		$gate = self::gate( 'v', max( 20, (int) $s['per_hour'] * 4 ) );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$pid     = (int) self::param( $request, 'product_id' );
		$current = self::is_free( $pid ) ? KeyLion_Releases::current_version( $pid ) : null;
		if ( ! $pid || ! self::is_free( $pid ) ) {
			return self::reply( array( 'success' => false, 'code' => 'not_free', 'message' => __( 'This product is not available.', 'keylion-free-updates' ) ), $request, 404 );
		}
		if ( ! $current ) {
			return self::reply( array( 'success' => true, 'update' => false ), $request );
		}
		$settings = KeyLion_Products::get_settings( $pid );
		$data     = array(
			'success'       => true,
			'update'        => version_compare( $current['version'], self::param( $request, 'version' ), '>' ),
			'version'       => $current['version'],
			'slug'          => $settings['software_slug'],
			'requires'      => $current['requires_wp'],
			'requires_php'  => $current['requires_php'],
			'tested'        => $current['tested_wp'],
			'changelog'     => wp_kses_post( (string) $current['changelog'] ),
			'checksum'      => $current['checksum'],
			'cache_minutes' => KeyLion_Releases::update_wait(),
			'free'          => true,
			'download_url'  => self::download_url( $current ),
		);
		KeyLion_Logger::log( 'debug', 'api', 'free version ok', array( 'product' => $pid ), 0, 'free-version' );
		return self::reply( $data, $request );
	}

	/* -------------------------------------------------------------- download */

	private static function b64( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	private static function sign( $payload ) {
		return self::b64( hash_hmac( 'sha256', 'fdl|' . $payload, KeyLion_Crypto::secret(), true ) );
	}

	public static function download_url( $version ) {
		$payload = self::b64(
			wp_json_encode(
				array(
					'v' => (int) $version['id'],
					'p' => (int) $version['product_id'],
					'e' => time() + self::LINK_TTL,
				)
			)
		);
		return add_query_arg( 'token', $payload . '.' . self::sign( $payload ), rest_url( KeyLion_Rest::NS . '/free-download' ) );
	}

	public static function download( $request ) {
		$s    = self::settings();
		$gate = self::gate( 'd', max( 1, (int) $s['per_hour'] ) );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$deny  = static function ( $code, $message ) {
			return new WP_Error( $code, $message, array( 'status' => 403 ) );
		};
		$parts = explode( '.', self::param( $request, 'token' ) );
		if ( 2 !== count( $parts ) || ! hash_equals( self::sign( $parts[0] ), $parts[1] ) ) {
			KeyLion_Abuse::record_failure( 0, 'free-download', 'bad_link' );
			return $deny( 'bad_link', __( 'This download link is not valid.', 'keylion-free-updates' ) );
		}
		$data = json_decode( (string) base64_decode( strtr( $parts[0], '-_', '+/' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( ! is_array( $data ) || empty( $data['e'] ) || $data['e'] < time() ) {
			return $deny( 'link_expired', __( 'This download link has expired. Check for updates again.', 'keylion-free-updates' ) );
		}
		$version = KeyLion_Releases::get( (int) $data['v'] );
		if ( ! $version || (int) $version['product_id'] !== (int) $data['p'] || ! self::is_free( $data['p'] ) ) {
			return $deny( 'gone', __( 'This download is no longer available.', 'keylion-free-updates' ) );
		}
		if ( ! is_file( KeyLion_Releases::file_of( $version ) ) ) {
			KeyLion_Logger::log( 'error', 'release', 'Release file is missing', array( 'version' => $version['version'] ), 0, 'free-download' );
			return $deny( 'missing_file', __( 'The file could not be found.', 'keylion-free-updates' ) );
		}
		KeyLion_Logger::log( 'info', 'api', 'free download ' . $version['version'], array( 'product' => (int) $version['product_id'] ), 0, 'free-download' );
		do_action( 'keylion_free_download_served', $version );
		return KeyLion_Releases::send( $version, array( 'id' => 0 ) ); // Streams and exits; returns only when the file is missing.
	}
}
