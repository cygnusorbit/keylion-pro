<?php
/**
 * Webhooks admin page: add, pause, test and remove endpoints.
 *
 * @package KeyLion_Webhooks
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_WH_Admin {

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_filter( 'keylion_notice_messages', array( __CLASS__, 'messages' ) );
		add_action( 'admin_post_keylion_wh_add', array( __CLASS__, 'handle_add' ) );
		add_action( 'admin_post_keylion_wh_settings', array( __CLASS__, 'handle_settings' ) );
		add_action( 'admin_post_keylion_wh_toggle', array( __CLASS__, 'handle_toggle' ) );
		add_action( 'admin_post_keylion_wh_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_keylion_wh_test', array( __CLASS__, 'handle_test' ) );
	}

	public static function messages( $m ) {
		$m['wh_added']    = __( 'Webhook added.', 'keylion-webhooks' );
		$m['wh_bad']      = __( 'That webhook was not saved. Use a full https address and pick at least one event.', 'keylion-webhooks' );
		$m['wh_saved']    = __( 'Webhook settings saved.', 'keylion-webhooks' );
		$m['wh_toggled']  = __( 'Webhook updated.', 'keylion-webhooks' );
		$m['wh_deleted']  = __( 'Webhook deleted.', 'keylion-webhooks' );
		$m['wh_tested']   = __( 'A test message is queued. It is sent by WP-Cron within a minute; see KeyLion > Logs for the result.', 'keylion-webhooks' );
		return $m;
	}

	public static function register_page( $pages ) {
		$pages['webhooks'] = array(
			'title' => __( 'Webhooks', 'keylion-webhooks' ),
			'cb'    => array( __CLASS__, 'render_page' ),
			'order' => 61,
		);
		return $pages;
	}

	public static function render_page() {
		$s   = KeyLion_WH::settings();
		$all = KeyLion_WH::endpoints();

		echo '<div class="kl-card kl-card--table"><h2 class="kl-card__title">' . esc_html__( 'Webhooks', 'keylion-webhooks' ) . '</h2>';
		if ( ! $all ) {
			KeyLion_UI::empty_state( __( 'No webhooks yet. Add one below.', 'keylion-webhooks' ) );
		} else {
			echo '<div class="kl-table-wrap"><table class="kl-table"><thead><tr><th>' . esc_html__( 'Address', 'keylion-webhooks' ) . '</th><th>' . esc_html__( 'Events', 'keylion-webhooks' ) . '</th><th>' . esc_html__( 'Signing secret', 'keylion-webhooks' ) . '</th><th>' . esc_html__( 'Status', 'keylion-webhooks' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $all as $id => $e ) {
				$names = array();
				foreach ( $e['events'] as $ev ) {
					$names[] = KeyLion_WH::events()[ $ev ] ?? $ev;
				}
				echo '<tr><td>' . esc_html( $e['url'] ) . '</td><td>' . esc_html( implode( ', ', $names ) ) . '</td><td><code>' . esc_html( $e['secret'] ) . '</code></td>';
				echo '<td>' . esc_html( $e['active'] ? __( 'Active', 'keylion-webhooks' ) : __( 'Paused', 'keylion-webhooks' ) ) . '</td><td>';
				echo '<a class="kl-btn kl-btn--sm" href="' . esc_url( KeyLion_Admin::action_url( 'wh_test', array( 'id' => $id ) ) ) . '">' . esc_html__( 'Send test', 'keylion-webhooks' ) . '</a> ';
				echo '<a class="kl-btn kl-btn--sm" href="' . esc_url( KeyLion_Admin::action_url( 'wh_toggle', array( 'id' => $id ) ) ) . '">' . esc_html( $e['active'] ? __( 'Pause', 'keylion-webhooks' ) : __( 'Resume', 'keylion-webhooks' ) ) . '</a> ';
				echo '<a class="kl-btn kl-btn--sm kl-btn--danger" data-kl-confirm="' . esc_attr__( 'Delete this webhook? Messages still waiting to be sent to it are dropped.', 'keylion-webhooks' ) . '" href="' . esc_url( KeyLion_Admin::action_url( 'wh_delete', array( 'id' => $id ) ) ) . '">' . esc_html__( 'Delete', 'keylion-webhooks' ) . '</a>';
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</div>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'wh_add' );
		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Add a webhook', 'keylion-webhooks' ) . '</h2>';
		KeyLion_UI::input( 'e[url]', '', __( 'Address', 'keylion-webhooks' ), __( 'Where KeyLion sends the message, for example https://example.com/keylion-hook', 'keylion-webhooks' ), array( 'type' => 'url', 'required' => true, 'placeholder' => 'https://' ) );
		echo '<div class="kl-toggle-grid__label">' . esc_html__( 'Send a message when', 'keylion-webhooks' ) . '</div><div class="kl-toggle-grid">';
		foreach ( KeyLion_WH::events() as $event => $label ) {
			KeyLion_UI::toggle( 'e[events][' . $event . ']', 0, $label, $event );
		}
		echo '</div>';
		echo '</div><div class="kl-actions-end"><button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Add webhook', 'keylion-webhooks' ) . '</button></div></form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		KeyLion_Admin::nonce_fields( 'wh_settings' );
		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Settings', 'keylion-webhooks' ) . '</h2>';
		KeyLion_UI::toggle( 's[allow_http]', $s['allow_http'], __( 'Allow plain http addresses', 'keylion-webhooks' ), __( 'Off by default. Messages carry customer emails, so use https on a live store.', 'keylion-webhooks' ) );
		echo '</div><div class="kl-actions-end"><button type="submit" class="kl-btn kl-btn--primary">' . esc_html__( 'Save changes', 'keylion-webhooks' ) . '</button></div></form>';

		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Checking a message', 'keylion-webhooks' ) . '</h2>';
		echo '<p>' . esc_html__( 'Every message is JSON with headers X-KeyLion-Event, X-KeyLion-Delivery and X-KeyLion-Signature. The signature reads t=TIMESTAMP,v1=HASH, where HASH is the HMAC-SHA256 of "TIMESTAMP.BODY" with your signing secret. Reject messages with an old timestamp. Reply with any 2xx code; anything else is retried up to six times over about nine hours.', 'keylion-webhooks' ) . '</p>';
		echo '<p class="kl-muted">' . esc_html__( 'License keys are never sent.', 'keylion-webhooks' ) . '</p></div>';
	}

	public static function handle_add() {
		KeyLion_Admin::verify( 'wh_add' );
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- verified above; clean_endpoint() validates every value.
		$raw = isset( $_POST['e'] ) && is_array( $_POST['e'] ) ? wp_unslash( $_POST['e'] ) : array();
		// phpcs:enable
		if ( isset( $raw['url'] ) ) {
			$raw['url'] = esc_url_raw( (string) $raw['url'] );
		}
		$clean = KeyLion_WH::clean_endpoint( $raw, (bool) KeyLion_WH::settings()['allow_http'] );
		if ( ! $clean ) {
			KeyLion_Admin::redirect( 'webhooks', array( 'kl_notice' => 'wh_bad' ) );
		}
		$clean['secret'] = wp_generate_password( 40, false );
		$all             = KeyLion_WH::endpoints();
		$all[ wp_generate_uuid4() ] = $clean;
		KeyLion_WH::save_endpoints( $all );
		KeyLion_Admin::redirect( 'webhooks', array( 'kl_notice' => 'wh_added' ) );
	}

	public static function handle_settings() {
		KeyLion_Admin::verify( 'wh_settings' );
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- verified above; sanitize_settings() cleans every value.
		$raw = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array();
		// phpcs:enable
		update_option( KeyLion_WH::OPT_SETTINGS, KeyLion_WH::sanitize_settings( $raw ), false );
		KeyLion_Admin::redirect( 'webhooks', array( 'kl_notice' => 'wh_saved' ) );
	}

	private static function id_from_request() {
		return isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- verify() ran first.
	}

	public static function handle_toggle() {
		KeyLion_Admin::verify( 'wh_toggle' );
		$id  = self::id_from_request();
		$all = KeyLion_WH::endpoints();
		if ( isset( $all[ $id ] ) ) {
			$all[ $id ]['active'] = $all[ $id ]['active'] ? 0 : 1;
			KeyLion_WH::save_endpoints( $all );
		}
		KeyLion_Admin::redirect( 'webhooks', array( 'kl_notice' => 'wh_toggled' ) );
	}

	public static function handle_delete() {
		KeyLion_Admin::verify( 'wh_delete' );
		$id  = self::id_from_request();
		$all = KeyLion_WH::endpoints();
		unset( $all[ $id ] );
		KeyLion_WH::save_endpoints( $all );
		KeyLion_Admin::redirect( 'webhooks', array( 'kl_notice' => 'wh_deleted' ) );
	}

	public static function handle_test() {
		KeyLion_Admin::verify( 'wh_test' );
		$id  = self::id_from_request();
		$all = KeyLion_WH::endpoints();
		if ( isset( $all[ $id ] ) ) {
			KeyLion_WH::queue( $id, 'ping', array( 'message' => 'Test message from KeyLion.' ) );
		}
		KeyLion_Admin::redirect( 'webhooks', array( 'kl_notice' => 'wh_tested' ) );
	}
}
