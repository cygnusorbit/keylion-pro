<?php
/**
 * Add-on manager: list the add-ons this license covers, install and update them.
 *
 * Safety rules: install_plugins capability, nonces, HTTPS downloads from the store's own host only,
 * SHA-256 checked against a signed answer, and a manual download when the server cannot install.
 *
 * @package KeyLion_Pro
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_Pro_Addons {

	const CACHE = 'keylion_pro_addons';

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
		add_filter( 'keylion_own_nav_pages', array( __CLASS__, 'pro_license_tab' ) );
		add_filter( 'keylion_notice_messages', array( __CLASS__, 'messages' ) );
		add_action( 'admin_head', array( __CLASS__, 'inactive_style' ) );
		add_action( 'admin_notices', array( __CLASS__, 'inactive_notice' ) );
		add_action( 'keylion_before_notices', array( __CLASS__, 'inactive_notice' ) );
		add_action( 'admin_post_keylion_pro_install', array( __CLASS__, 'handle_install' ) );
		add_action( 'admin_post_keylion_pro_manual', array( __CLASS__, 'handle_manual' ) );
		add_action( 'admin_post_keylion_pro_activate', array( __CLASS__, 'handle_activate' ) );
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject_updates' ) );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'pre_download' ), 10, 3 );
	}

	/** Keeps Pro license in the main tab row, next to Settings, instead of the add-ons row. */
	public static function pro_license_tab( $slugs ) {
		$slugs[] = 'pro-license';
		return $slugs;
	}

	public static function messages( $m ) {
		$m['pro_installed'] = __( 'Add-on installed. You can activate it now.', 'keylion-pro' );
		$m['pro_activated'] = __( 'Add-on activated.', 'keylion-pro' );
		return $m;
	}

	public static function register_page( $pages ) {
		// Always a tab, right after Settings, whether or not a license is active.
		$pages['pro-license'] = array(
			'title' => __( 'Pro license', 'keylion-pro' ),
			'cb'    => array( __CLASS__, 'render_license' ),
			'order' => 95,
		);
		$pages['addons'] = array(
			'title' => __( 'Add-ons', 'keylion-pro' ),
			'cb'    => array( __CLASS__, 'render_page' ),
			'order' => 50,
		);
		return $pages;
	}

	/* ------------------------------------------------------------ activation nudge */

	/** True when Pro is configured but this site has no active license yet. */
	private static function needs_activation() {
		$client = KeyLion_Pro::client();
		return $client && ! $client->is_valid() && current_user_can( KeyLion_Admin::cap() );
	}

	/** Orange "Activate Pro" entry (KeyLion sidebar and the WordPress menu) until a license is active. */
	public static function inactive_style() {
		if ( ! self::needs_activation() ) {
			return;
		}
		echo '<style id="keylion-pro-nudge">'
			. 'a.kl-side-link[href*="page=keylion-pro-license"],a.kl-side-link[href*="page=keylion-pro-license"] .kl-side-link__icon{color:#f97316!important;font-weight:600}'
			. 'a.kl-side-link[href*="page=keylion-pro-license"]{background:rgba(249,115,22,.14)}'
			. '#adminmenu .wp-submenu a[href*="page=keylion-pro-license"]{color:#f97316!important;font-weight:600}'
			. '.kl-pro-bar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;box-sizing:border-box;padding:12px 16px;background:#fff7ed;border:1px solid #fdba74;border-left:4px solid #f97316;border-radius:6px;color:#9a3412;font-size:14px;line-height:1.5}'
			. '.kl-pro-bar a.kl-pro-bar__btn{display:inline-block;padding:6px 14px;background:#f97316;color:#fff;border-radius:6px;text-decoration:none;font-weight:600;white-space:nowrap}'
			. '.kl-pro-bar a.kl-pro-bar__btn:hover,.kl-pro-bar a.kl-pro-bar__btn:focus{background:#ea580c;color:#fff}'
			. '</style>';
	}

	/** Bar on top of every admin screen (and inside KeyLion screens) asking to activate Pro. */
	public static function inactive_notice() {
		if ( ! self::needs_activation() ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'keylion-pro-license' === $page ) {
			return;
		}
		$margin = 'keylion_before_notices' === current_filter() ? '0 0 16px' : '15px 20px 5px 2px';
		echo '<div class="kl-pro-bar" role="status" style="margin:' . esc_attr( $margin ) . '"><span><strong>' . esc_html__( 'KeyLion Pro is not activated yet.', 'keylion-pro' ) . '</strong> ' . esc_html__( 'Enter your license key to unlock Pro features and updates.', 'keylion-pro' ) . '</span>';
		echo '<a class="kl-pro-bar__btn" href="' . esc_url( KeyLion_Admin::url( 'pro-license' ) ) . '">' . esc_html__( 'Activate Pro', 'keylion-pro' ) . '</a></div>';
	}

	/* ------------------------------------------------------------------ data */

	/** Add-ons this license covers, cached for five minutes. */
	private static function addons( $refresh = false ) {
		$client = KeyLion_Pro::client();
		if ( ! $client || ! $client->is_valid() ) {
			return array();
		}
		$cached = get_site_transient( self::CACHE );
		if ( ! $refresh && is_array( $cached ) ) {
			return $cached;
		}
		$data = $client->request( 'check' );
		if ( is_wp_error( $data ) || empty( $data['success'] ) ) {
			return is_array( $cached ) ? $cached : array();
		}
		$list = isset( $data['addons'] ) && is_array( $data['addons'] ) ? $data['addons'] : array();
		set_site_transient( self::CACHE, $list, 5 * MINUTE_IN_SECONDS );
		return $list;
	}

	private static function installed() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return get_plugins();
	}

	/**
	 * Fetch and verify an add-on package.
	 *
	 * @return array|WP_Error file (temporary path), version, data.
	 */
	private static function fetch( $product_id, $installed_version = '0' ) {
		$client = KeyLion_Pro::client();
		if ( ! $client || ! $client->is_valid() ) {
			return new WP_Error( 'keylion_pro_license', __( 'Activate your KeyLion Pro license first.', 'keylion-pro' ) );
		}
		$data = $client->request( 'version', array( 'product_id' => (int) $product_id, 'version' => $installed_version ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['success'] ) || empty( $data['download_url'] ) || empty( $data['checksum'] ) ) {
			return new WP_Error( 'keylion_pro_denied', ! empty( $data['message'] ) ? $data['message'] : __( 'Your license does not include this download.', 'keylion-pro' ) );
		}
		$url   = $data['download_url'];
		$store = wp_parse_url( $client->store_url(), PHP_URL_HOST );
		$host  = wp_parse_url( $url, PHP_URL_HOST );
		$local = in_array( $store, array( 'localhost', '127.0.0.1' ), true );
		if ( ! $store || $host !== $store || ( ! $local && 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) ) {
			return new WP_Error( 'keylion_pro_host', __( 'The download link did not come from your store over HTTPS, so it was refused.', 'keylion-pro' ) );
		}
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$file = download_url( $url, 300 );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( ! hash_equals( (string) $data['checksum'], hash_file( 'sha256', $file ) ) ) {
			wp_delete_file( $file );
			return new WP_Error( 'keylion_pro_checksum', __( 'The download did not match its checksum and was discarded.', 'keylion-pro' ) );
		}
		return array( 'file' => $file, 'version' => $data['version'], 'data' => $data );
	}

	/* ------------------------------------------------------------------ page */

	public static function render_license() {
		$client = KeyLion_Pro::client();
		if ( ! $client ) {
			KeyLion_UI::notice( esc_html__( 'This copy of KeyLion Pro has no store details built in.', 'keylion-pro' ), 'warn' );
			return;
		}
		if ( ! empty( $_GET['kl_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			KeyLion_UI::notice( esc_html( sanitize_text_field( rawurldecode( wp_unslash( $_GET['kl_msg'] ) ) ) ), ! empty( $_GET['kl_ok'] ) ? 'success' : 'error' ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'KeyLion Pro license', 'keylion-pro' ) . '</h2>';
		if ( ! $client->is_valid() ) {
			echo '<p class="kl-muted">' . esc_html__( 'Enter the license key from your purchase email to unlock Pro and its add-ons.', 'keylion-pro' ) . '</p>';
		}
		$client->form( KeyLion_Admin::url( 'pro-license' ) );
		echo '</div>';
	}

	public static function render_page() {
		$client = KeyLion_Pro::client();
		if ( ! $client ) {
			KeyLion_UI::notice( esc_html__( 'Finish the KeyLion Pro setup in wp-config.php to manage add-ons.', 'keylion-pro' ), 'warn' );
			return;
		}
		if ( ! $client->is_valid() ) {
			echo '<div class="kl-card"><h2 class="kl-card__title">' . esc_html__( 'Activate KeyLion Pro', 'keylion-pro' ) . '</h2><p class="kl-muted">' . esc_html__( 'Enter your Pro license key to see the add-ons it includes.', 'keylion-pro' ) . '</p>';
			echo '<a class="kl-btn kl-btn--primary" href="' . esc_url( KeyLion_Admin::url( 'pro-license' ) ) . '">' . esc_html__( 'Enter license key', 'keylion-pro' ) . '</a></div>';
			return;
		}
		$addons    = self::addons( ! empty( $_GET['refresh'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$installed = self::installed();
		$can       = current_user_can( 'install_plugins' ) && ! ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );

		echo '<div class="kl-card kl-card--table"><div class="kl-toolbar"><h2 class="kl-card__title" style="margin:0">' . esc_html__( 'Included with your license', 'keylion-pro' ) . '</h2>';
		echo '<span><a class="kl-btn kl-btn--sm" href="' . esc_url( KeyLion_Admin::url( 'pro-license' ) ) . '">' . esc_html__( 'Manage license', 'keylion-pro' ) . '</a> ';
		echo '<a class="kl-btn kl-btn--sm" href="' . esc_url( KeyLion_Admin::url( 'addons', array( 'refresh' => 1 ) ) ) . '">' . esc_html__( 'Refresh', 'keylion-pro' ) . '</a></span></div>';
		if ( ! $addons ) {
			KeyLion_UI::empty_state( __( 'No add-ons are published for your license yet.', 'keylion-pro' ) );
			echo '</div>';
			return;
		}
		if ( ! $can ) {
			KeyLion_UI::notice( esc_html__( 'This site does not allow installing plugins from the dashboard. Use Download, then upload the zip on the Plugins page.', 'keylion-pro' ), 'warn' );
		}
		// Installed and active add-ons go in their own box below; everything else stays in the first box.
		$waiting = array();
		$running = array();
		foreach ( $addons as $addon ) {
			if ( isset( $installed[ $addon['slug'] ] ) && is_plugin_active( $addon['slug'] ) ) {
				$running[] = $addon;
			} else {
				$waiting[] = $addon;
			}
		}
		if ( $waiting ) {
			self::render_table( $waiting, $installed, $can );
		} else {
			KeyLion_UI::empty_state( __( 'Every add-on included with your license is installed and active.', 'keylion-pro' ) );
		}
		echo '</div>';

		if ( $running ) {
			echo '<div class="kl-card kl-card--table"><div class="kl-toolbar"><h2 class="kl-card__title" style="margin:0">' . esc_html__( 'Active add-ons', 'keylion-pro' ) . '</h2></div>';
			self::render_table( $running, $installed, $can );
			echo '</div>';
		}
	}

	/** One table of add-ons with the Install, Update, Activate and Download buttons. */
	private static function render_table( $list, $installed, $can ) {
		echo '<div class="kl-table-wrap"><table class="kl-table"><thead><tr><th>' . esc_html__( 'Add-on', 'keylion-pro' ) . '</th><th>' . esc_html__( 'Latest', 'keylion-pro' ) . '</th><th>' . esc_html__( 'Installed', 'keylion-pro' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $list as $addon ) {
			$slug = $addon['slug'];
			$have = isset( $installed[ $slug ] ) ? $installed[ $slug ]['Version'] : '';
			echo '<tr><td><strong>' . esc_html( $addon['name'] ) . '</strong></td><td>' . esc_html( $addon['version'] ) . '</td><td>' . ( $have ? esc_html( $have ) : '&mdash;' ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			$needs = ! $have || version_compare( $addon['version'], $have, '>' );
			if ( $needs && $can ) {
				echo '<a class="kl-btn kl-btn--sm kl-btn--primary" href="' . esc_url( self::link( 'keylion_pro_install', $addon['product_id'] ) ) . '">' . esc_html( $have ? __( 'Update', 'keylion-pro' ) : __( 'Install', 'keylion-pro' ) ) . '</a> ';
			}
			if ( $have && ! is_plugin_active( $slug ) && current_user_can( 'activate_plugins' ) ) {
				echo '<a class="kl-btn kl-btn--sm" href="' . esc_url( self::link( 'keylion_pro_activate', $addon['product_id'] ) ) . '">' . esc_html__( 'Activate', 'keylion-pro' ) . '</a> ';
			}
			if ( $have && ! $needs ) {
				echo '<span class="kl-btn kl-btn--sm is-disabled" aria-disabled="true">' . esc_html__( 'Updated', 'keylion-pro' ) . '</span> ';
			}
			// Download stays only for sites that cannot install from the dashboard.
			if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS && current_user_can( 'install_plugins' ) ) {
				echo '<a class="kl-btn kl-btn--sm" href="' . esc_url( self::link( 'keylion_pro_manual', $addon['product_id'] ) ) . '">' . esc_html__( 'Download', 'keylion-pro' ) . '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function link( $action, $product_id ) {
		return wp_nonce_url( add_query_arg( array( 'action' => $action, 'product' => (int) $product_id ), admin_url( 'admin-post.php' ) ), $action . '_' . (int) $product_id, '_kl_nonce' );
	}

	private static function check_request( $action ) {
		$product = isset( $_GET['product'] ) ? (int) $_GET['product'] : 0;
		if ( ! current_user_can( 'install_plugins' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'keylion-pro' ), 403 );
		}
		if ( ! isset( $_GET['_kl_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_kl_nonce'] ) ), $action . '_' . $product ) ) {
			wp_die( esc_html__( 'This link has expired. Go back and try again.', 'keylion-pro' ), 403 );
		}
		return $product;
	}

	private static function covered( $product_id ) {
		foreach ( self::addons() as $addon ) {
			if ( (int) $addon['product_id'] === (int) $product_id ) {
				return $addon;
			}
		}
		return null;
	}

	/* -------------------------------------------------------------- handlers */

	public static function handle_install() {
		$product = self::check_request( 'keylion_pro_install' );
		$back    = static function ( $args ) {
			wp_safe_redirect( KeyLion_Admin::url( 'addons', $args ) );
			exit;
		};
		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			$back( array( 'kl_error' => __( 'This site does not allow plugin installs. Use Download instead.', 'keylion-pro' ) ) );
		}
		$addon = self::covered( $product );
		if ( ! $addon ) {
			$back( array( 'kl_error' => __( 'Your license does not include that add-on.', 'keylion-pro' ) ) );
		}
		$package = self::fetch( $product );
		if ( is_wp_error( $package ) ) {
			$back( array( 'kl_error' => $package->get_error_message() ) );
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		// Only write to disk directly. If the server would ask for FTP details, stop and offer the manual download.
		if ( 'direct' !== get_filesystem_method() ) {
			wp_delete_file( $package['file'] );
			$back( array( 'kl_error' => __( 'WordPress cannot write to this server directly, so it cannot install add-ons from the dashboard.', 'keylion-pro' ) ) );
		}
		// Run silently: the normal upgrader skin prints progress text, which stops the redirect back to this page.
		if ( ! class_exists( 'Automatic_Upgrader_Skin', false ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-automatic-upgrader-skin.php';
		}
		ob_start();
		$upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
		$result   = $upgrader->install( $package['file'], array( 'overwrite_package' => isset( self::installed()[ $addon['slug'] ] ) ) );
		ob_end_clean();
		if ( is_wp_error( $result ) || ! $result ) {
			$back( array( 'kl_error' => is_wp_error( $result ) ? $result->get_error_message() : __( 'The install did not finish.', 'keylion-pro' ) ) );
		}
		wp_clean_plugins_cache( true );
		delete_site_transient( self::CACHE );
		$back( array( 'kl_notice' => 'pro_installed' ) );
	}

	/** Activate an installed add-on and come back to the Add-ons page with a notice. */
	public static function handle_activate() {
		$product = isset( $_GET['product'] ) ? (int) $_GET['product'] : 0;
		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'keylion-pro' ), 403 );
		}
		if ( ! isset( $_GET['_kl_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_kl_nonce'] ) ), 'keylion_pro_activate_' . $product ) ) {
			wp_die( esc_html__( 'This link has expired. Go back and try again.', 'keylion-pro' ), 403 );
		}
		$back = static function ( $args ) {
			wp_safe_redirect( KeyLion_Admin::url( 'addons', $args ) );
			exit;
		};
		$addon = self::covered( $product );
		if ( ! $addon || ! isset( self::installed()[ $addon['slug'] ] ) ) {
			$back( array( 'kl_error' => __( 'Install the add-on first.', 'keylion-pro' ) ) );
		}
		$result = activate_plugin( $addon['slug'] );
		if ( is_wp_error( $result ) ) {
			$back( array( 'kl_error' => $result->get_error_message() ) );
		}
		$back( array( 'kl_notice' => 'pro_activated' ) );
	}

	/** A one-off download for hosts that cannot install: stream the checked zip to the browser. */
	public static function handle_manual() {
		$product = self::check_request( 'keylion_pro_manual' );
		if ( ! self::covered( $product ) ) {
			wp_die( esc_html__( 'Your license does not include that add-on.', 'keylion-pro' ), 403 );
		}
		$package = self::fetch( $product );
		if ( is_wp_error( $package ) ) {
			wp_die( esc_html( $package->get_error_message() ), 403 );
		}
		$addon = self::covered( $product );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( dirname( $addon['slug'] ) . '-' . $package['version'] . '.zip' ) . '"' );
		header( 'Content-Length: ' . (int) filesize( $package['file'] ) );
		readfile( $package['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $package['file'] );
		exit;
	}

	/* ---------------------------------------------------------- updates screen */

	/** Offer add-on updates on the normal Plugins and Updates screens while the Pro license is valid. */
	public static function inject_updates( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}
		$installed = self::installed();
		foreach ( self::addons() as $addon ) {
			$slug = $addon['slug'];
			if ( ! isset( $installed[ $slug ] ) || ! version_compare( $addon['version'], $installed[ $slug ]['Version'], '>' ) ) {
				continue;
			}
			$transient->response[ $slug ] = (object) array(
				'id'          => $slug,
				'slug'        => dirname( $slug ),
				'plugin'      => $slug,
				'new_version' => $addon['version'],
				'package'     => 'keylion-pro://' . (int) $addon['product_id'],
			);
		}
		return $transient;
	}

	public static function pre_download( $reply, $package, $upgrader ) {
		if ( 0 !== strpos( (string) $package, 'keylion-pro://' ) ) {
			return $reply;
		}
		$product = (int) substr( $package, strlen( 'keylion-pro://' ) );
		if ( ! self::covered( $product ) ) {
			return new WP_Error( 'keylion_pro_denied', __( 'Your KeyLion Pro license does not include this update.', 'keylion-pro' ) );
		}
		$fetched = self::fetch( $product );
		return is_wp_error( $fetched ) ? $fetched : $fetched['file'];
	}
}
