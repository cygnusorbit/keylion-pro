<?php
/**
 * KeyLion > EDD Sync screen.
 *
 * @package KeyLion_EDD_Sync
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_ES_Admin {

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_filter( 'keylion_notice_messages', array( __CLASS__, 'messages' ) );
		add_action( 'admin_post_keylion_es_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_keylion_es_run', array( __CLASS__, 'handle_run' ) );
	}

	public static function register_page( $pages ) {
		$pages['edd-sync'] = array(
			'title' => __( 'EDD Sync', 'keylion-edd-sync' ),
			'cb'    => array( __CLASS__, 'render' ),
			'order' => 62,
		);
		return $pages;
	}

	public static function messages( $m ) {
		$m['es_saved'] = __( 'Saved. Run a preview before you sync.', 'keylion-edd-sync' );
		$m['es_ran']   = __( 'Run started. Results are below.', 'keylion-edd-sync' );
		return $m;
	}

	/** KeyLion products and tiers as "product:variation" => label. */
	private static function targets() {
		$out = array( '' => __( 'Do not sync', 'keylion-edd-sync' ) );
		foreach ( KeyLion_Products::managed() as $row ) {
			$tiers = KeyLion_Products::tiers_of( $row['product_id'] );
			foreach ( $tiers ? $tiers : array( null ) as $tier ) {
				$id      = $tier ? (int) $tier['product_id'] : (int) $row['product_id'];
				$product = wc_get_product( $id );
				if ( $product ) {
					$out[ (int) $row['product_id'] . ':' . ( $tier ? $id : 0 ) ] = wp_strip_all_tags( $product->get_formatted_name() );
				}
			}
		}
		return $out;
	}

	public static function handle_save() {
		KeyLion_Admin::verify( 'es_save' );
		$s      = KeyLion_ES::settings();
		$url    = isset( $_POST['url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['url'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$secret = isset( $_POST['secret'] ) ? sanitize_text_field( wp_unslash( $_POST['secret'] ) ) : '';
		$map    = array();
		if ( isset( $_POST['map'] ) && is_array( $_POST['map'] ) ) {
			foreach ( wp_unslash( $_POST['map'] ) as $source => $target ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				if ( preg_match( '/^\d+-\d+$/', $source ) && preg_match( '/^\d+:\d+$/', (string) $target ) ) {
					$map[ $source ] = $target;
				}
			}
		}
		// A new store address needs its own secret, so the old one is never sent elsewhere.
		if ( $url !== $s['url'] ) {
			$s['secret'] = '';
			$map         = array();
		}
		$s['url'] = $url;
		if ( '' !== $secret ) {
			$s['secret'] = KeyLion_Crypto::encrypt( $secret );
		}
		$s['map']       = $map;
		$s['auto']      = empty( $_POST['auto'] ) ? 0 : 1;
		$s['previewed'] = 0;
		KeyLion_ES::save_settings( $s );
		delete_option( KeyLion_ES::RUN );

		$products = KeyLion_ES::fetch( 'products' );
		if ( is_wp_error( $products ) ) {
			KeyLion_Admin::redirect( 'edd-sync', array( 'kl_error' => $products->get_error_message() ) );
		}
		$s['products'] = array();
		foreach ( $products as $p ) {
			$s['products'][ sanitize_text_field( $p['source'] ) ] = sanitize_text_field( $p['name'] ) . ' (' . (int) $p['total'] . ')';
		}
		KeyLion_ES::save_settings( $s );
		KeyLion_Admin::redirect( 'edd-sync', array( 'kl_notice' => 'es_saved' ) );
	}

	public static function handle_run() {
		KeyLion_Admin::verify( 'es_run' );
		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
		if ( 'continue' === $mode ) {
			KeyLion_ES::tick();
		} elseif ( ! KeyLion_ES::start( 'apply' === $mode ? 'apply' : 'preview' ) ) {
			KeyLion_Admin::redirect( 'edd-sync', array( 'kl_error' => __( 'Run a preview first.', 'keylion-edd-sync' ) ) );
		}
		KeyLion_Admin::redirect( 'edd-sync', array( 'kl_notice' => 'es_ran' ) );
	}

	private static function button( $mode, $label, $primary = false, $confirm = '' ) {
		echo '<form method="post" style="display:inline-block;margin-right:8px" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'es_run' );
		echo '<input type="hidden" name="mode" value="' . esc_attr( $mode ) . '" />';
		echo '<button type="submit" class="kl-btn' . ( $primary ? ' kl-btn--primary' : '' ) . '"' . ( $confirm ? ' data-kl-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>' . esc_html( $label ) . '</button></form>';
	}

	public static function render() {
		$s   = KeyLion_ES::settings();
		$run = KeyLion_ES::state();

		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Connect your EDD store', 'keylion-edd-sync' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'es_save' );
		KeyLion_UI::input( 'url', $s['url'], __( 'EDD store address', 'keylion-edd-sync' ), '', array( 'type' => 'url', 'placeholder' => 'https://', 'required' => true ) );
		KeyLion_UI::input( 'secret', '', __( 'Secret', 'keylion-edd-sync' ), $s['secret'] ? __( 'Saved. Leave empty to keep it.', 'keylion-edd-sync' ) : __( 'From Tools > KeyLion Export on the EDD store.', 'keylion-edd-sync' ), array( 'type' => 'password' ) );
		$targets = self::targets();
		foreach ( $s['products'] as $source => $name ) {
			KeyLion_UI::select( 'map[' . $source . ']', isset( $s['map'][ $source ] ) ? $s['map'][ $source ] : '', $targets, $name );
		}
		KeyLion_UI::toggle( 'auto', $s['auto'], __( 'Sync every hour', 'keylion-edd-sync' ), __( 'Starts after your first preview. Turn it off when you retire EDD.', 'keylion-edd-sync' ) );
		echo '<button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Save and load products', 'keylion-edd-sync' ) . '</button></form></div>';

		if ( ! $s['products'] ) {
			return;
		}
		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Sync', 'keylion-edd-sync' ) . '</h2>';
		echo '<p class="kl-muted">' . esc_html__( 'One way, EDD to KeyLion. EDD is never changed, and licenses made in KeyLion are never overwritten.', 'keylion-edd-sync' ) . '</p>';
		self::button( 'preview', __( 'Preview', 'keylion-edd-sync' ), ! $s['previewed'] );
		if ( $s['previewed'] ) {
			self::button( 'apply', __( 'Sync now', 'keylion-edd-sync' ), true, __( 'Write these licenses into KeyLion?', 'keylion-edd-sync' ) );
		}
		if ( ! empty( $run['mode'] ) && empty( $run['done'] ) ) {
			self::button( 'continue', __( 'Continue', 'keylion-edd-sync' ) );
		}
		if ( ! empty( $run['mode'] ) ) {
			$labels = array(
				'create'   => __( 'New', 'keylion-edd-sync' ),
				'update'   => __( 'Changed', 'keylion-edd-sync' ),
				'same'     => __( 'Unchanged', 'keylion-edd-sync' ),
				'unmapped' => __( 'Skipped: product not mapped', 'keylion-edd-sync' ),
				'conflict' => __( 'Skipped: key already in KeyLion', 'keylion-edd-sync' ),
				'invalid'  => __( 'Skipped: unusable key', 'keylion-edd-sync' ),
				'failed'   => __( 'Failed to save', 'keylion-edd-sync' ),
			);
			echo '<h3>' . esc_html( 'preview' === $run['mode'] ? __( 'Preview (nothing written)', 'keylion-edd-sync' ) : __( 'Sync result', 'keylion-edd-sync' ) ) . ' &middot; ' . esc_html( $run['done'] ? __( 'finished', 'keylion-edd-sync' ) : __( 'not finished', 'keylion-edd-sync' ) ) . '</h3>';
			if ( $run['error'] ) {
				echo '<p><strong>' . esc_html( $run['error'] ) . '</strong></p>';
			}
			echo '<table class="kl-table"><tbody>';
			foreach ( $labels as $key => $label ) {
				echo '<tr><th>' . esc_html( $label ) . '</th><td>' . (int) ( isset( $run['counts'][ $key ] ) ? $run['counts'][ $key ] : 0 ) . '</td></tr>';
			}
			foreach ( $run['notes'] as $note ) {
				echo '<tr><th>' . esc_html( 'EDD #' . $note['id'] . ' …' . $note['hint'] ) . '</th><td>' . esc_html( $labels[ $note['why'] ] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}
}
