<?php
/**
 * Sync runner: fetches pages from the EDD store and applies the plan in small batches.
 *
 * @package KeyLion_EDD_Sync
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_ES {

	const SETTINGS = 'keylion_es_settings';
	const RUN      = 'keylion_es_run';
	const TICK     = 'keylion_es_tick';
	const HOURLY   = 'keylion_es_hourly';
	const BUDGET   = 15; // Seconds of work per request.

	public static function boot() {
		add_action( self::TICK, array( __CLASS__, 'tick' ) );
		add_action( self::HOURLY, array( __CLASS__, 'hourly' ) );
		if ( ! wp_next_scheduled( self::HOURLY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::HOURLY );
		}
		if ( is_admin() ) {
			KeyLion_ES_Admin::boot();
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOURLY );
		wp_clear_scheduled_hook( self::TICK );
	}

	public static function settings() {
		return wp_parse_args( (array) get_option( self::SETTINGS, array() ), array( 'url' => '', 'secret' => '', 'auto' => 0, 'map' => array(), 'products' => array(), 'previewed' => 0 ) );
	}

	public static function save_settings( $settings ) {
		update_option( self::SETTINGS, $settings, false );
	}

	public static function state() {
		return (array) get_option( self::RUN, array() );
	}

	/** GET one route on the EDD store. */
	public static function fetch( $route, $args = array() ) {
		$s     = self::settings();
		$https = 'https' === wp_parse_url( $s['url'], PHP_URL_SCHEME );
		if ( '' === $s['url'] || '' === $s['secret'] || ( ! $https && 'local' !== wp_get_environment_type() ) ) {
			return new WP_Error( 'keylion_es_config', __( 'Enter the EDD store address (https) and secret first.', 'keylion-edd-sync' ) );
		}
		$res = wp_remote_get(
			add_query_arg( array_merge( array( 'rest_route' => '/keylion-edd/v1/' . $route ), $args ), trailingslashit( $s['url'] ) ),
			array(
				'timeout'     => 20,
				'redirection' => 0, // Never carry the secret to another address.
				'headers'     => array( 'X-KeyLion-Secret' => KeyLion_Crypto::decrypt( $s['secret'] ) ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! isset( $data['items'] ) || ! is_array( $data['items'] ) ) {
			$why = isset( $data['message'] ) ? sanitize_text_field( $data['message'] ) : __( 'Unexpected answer. Check the address and that the exporter plugin is active.', 'keylion-edd-sync' );
			return new WP_Error( 'keylion_es_http', sprintf( 'HTTP %d: %s', $code, $why ) );
		}
		return $data['items'];
	}

	/** Start a run. Writing needs a finished preview of the current settings. */
	public static function start( $mode ) {
		if ( 'apply' === $mode && ! self::settings()['previewed'] ) {
			return false;
		}
		update_option( self::RUN, array( 'mode' => $mode, 'cursor' => 0, 'done' => 0, 'error' => '', 'counts' => array(), 'notes' => array(), 'started' => time() ), false );
		self::tick();
		return true;
	}

	public static function tick() {
		$run = self::state();
		if ( empty( $run['mode'] ) || ! empty( $run['done'] ) || get_transient( 'keylion_es_lock' ) ) {
			return;
		}
		set_transient( 'keylion_es_lock', 1, 2 * MINUTE_IN_SECONDS );
		$run['error'] = '';
		$until        = time() + self::BUDGET;
		do {
			$items = self::fetch( 'licenses', array( 'after' => (int) $run['cursor'] ) );
			if ( is_wp_error( $items ) ) {
				$run['error'] = $items->get_error_message();
				break;
			}
			foreach ( $items as $item ) {
				$action = self::handle( $item, 'apply' === $run['mode'] );
				$run['counts'][ $action ] = 1 + ( isset( $run['counts'][ $action ] ) ? $run['counts'][ $action ] : 0 );
				if ( in_array( $action, array( 'conflict', 'unmapped', 'invalid', 'failed' ), true ) && count( $run['notes'] ) < 50 ) {
					$run['notes'][] = array( 'id' => (int) $item['id'], 'hint' => substr( (string) $item['key'], -4 ), 'why' => $action );
				}
				$run['cursor'] = max( (int) $run['cursor'], (int) $item['id'] );
			}
			if ( count( $items ) < 100 ) {
				$run['done'] = 1;
			}
		} while ( ! $run['done'] && time() < $until );
		update_option( self::RUN, $run, false );
		delete_transient( 'keylion_es_lock' );

		if ( ! $run['done'] ) {
			if ( ! wp_next_scheduled( self::TICK ) ) {
				wp_schedule_single_event( time() + 30, self::TICK );
			}
			return;
		}
		if ( 'preview' === $run['mode'] ) {
			$s              = self::settings();
			$s['previewed'] = 1;
			self::save_settings( $s );
		}
		KeyLion_Logger::log( 'info', 'activity', 'EDD sync ' . $run['mode'] . ' finished', $run['counts'] );
	}

	private static function handle( $item, $write ) {
		$map    = self::settings()['map'];
		$source = isset( $item['source'] ) ? (string) $item['source'] : '';
		$target = ! empty( $map[ $source ] ) ? array_map( 'intval', explode( ':', $map[ $source ] ) ) : null;
		$row    = KeyLion_Licenses::find_by_key( isset( $item['key'] ) ? $item['key'] : '' );
		$plan   = KeyLion_ES_Map::plan( $item, $row, $target );
		if ( ! $write || ! in_array( $plan['action'], array( 'create', 'update' ), true ) ) {
			return $plan['action'];
		}
		$fields = $plan['fields'];
		if ( isset( $fields['email'] ) ) {
			$fields['email']       = sanitize_email( $fields['email'] );
			$user                  = $fields['email'] ? get_user_by( 'email', $fields['email'] ) : false;
			$fields['customer_id'] = $user ? (int) $user->ID : 0;
		}
		if ( 'create' === $plan['action'] ) {
			$id = KeyLion_Licenses::create( array_merge( $fields, array( 'key' => $item['key'], 'settings' => array( 'edd_sync' => $plan['marker'] ) ) ) );
			return $id && ! is_wp_error( $id ) ? 'create' : 'failed';
		}
		$settings             = (array) json_decode( (string) $row['settings'], true );
		$settings['edd_sync'] = $plan['marker'];
		$fields['settings']   = wp_json_encode( $settings );
		return KeyLion_Licenses::update( $row['id'], $fields ) ? 'update' : 'failed';
	}

	/** Automatic sync, when switched on and no run is unfinished. */
	public static function hourly() {
		$run = self::state();
		if ( ! self::settings()['auto'] ) {
			return;
		}
		if ( ! empty( $run['mode'] ) && empty( $run['done'] ) && 'apply' === $run['mode'] ) {
			self::tick();
			return;
		}
		self::start( 'apply' );
	}
}
