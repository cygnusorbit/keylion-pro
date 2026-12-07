<?php
/**
 * Reports page.
 *
 * @package KeyLion_Reports
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_RP_Admin {

	public static function boot() {
		add_filter( 'keylion_admin_pages', array( __CLASS__, 'register_page' ) );
	}

	public static function register_page( $pages ) {
		$pages['reports'] = array(
			'title' => __( 'Reports', 'keylion-reports' ),
			'cb'    => array( __CLASS__, 'render_page' ),
			'order' => 58,
		);
		return $pages;
	}

	private static function product_name( $id ) {
		$p = wc_get_product( (int) $id );
		return $p ? wp_strip_all_tags( $p->get_name() ) : '#' . (int) $id;
	}

	private static function card( $label, $value ) {
		echo '<div class="kl-stat"><span class="kl-stat__value">' . esc_html( number_format_i18n( (int) $value ) ) . '</span><span class="kl-stat__label">' . esc_html( $label ) . '</span></div>';
	}

	public static function render_page() {
		// phpcs:ignore WordPress.Security.NonceVerification -- a read-only filter.
		$key        = KeyLion_RP::range_key( isset( $_GET['range'] ) ? sanitize_text_field( wp_unslash( $_GET['range'] ) ) : '30' );
		$now        = time();
		list( $from, $to ) = KeyLion_RP::range_bounds( $key, $now );
		$stats      = KeyLion_Licenses::stats();
		$sold       = KeyLion_RP::sold_by_product( $from, $to );
		$sold_total = 0;
		foreach ( $sold as $row ) {
			$sold_total += (int) $row['n'];
		}

		echo '<div class="kl-toolbar"><form method="get"><input type="hidden" name="page" value="' . esc_attr( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' ) . '" />'; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<select class="kl-select" name="range" onchange="this.form.submit()">';
		foreach ( KeyLion_RP::ranges() as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $key, (string) $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></form></div>';

		echo '<div class="kl-grid">';
		self::card( __( 'Active licenses', 'keylion-reports' ), $stats['active'] );
		self::card( __( 'Active sites', 'keylion-reports' ), $stats['activations'] );
		self::card( __( 'Sold in range', 'keylion-reports' ), $sold_total );
		self::card( __( 'Renewed in range', 'keylion-reports' ), KeyLion_RP::log_count( 'License renewed', $from, $to ) );
		self::card( __( 'Upgraded in range', 'keylion-reports' ), KeyLion_RP::log_count( 'License upgraded', $from, $to ) );
		self::card( __( 'Expiring in 30 days', 'keylion-reports' ), $stats['expiring'] );
		echo '</div>';

		echo '<div class="kl-card kl-card--table"><h2 class="kl-card__title">' . esc_html__( 'Licenses sold', 'keylion-reports' ) . '</h2>';
		if ( ! $sold ) {
			KeyLion_UI::empty_state( __( 'No licenses sold in this range.', 'keylion-reports' ) );
		} else {
			echo '<div class="kl-table-wrap"><table class="kl-table"><thead><tr><th>' . esc_html__( 'Product', 'keylion-reports' ) . '</th><th>' . esc_html__( 'Sold', 'keylion-reports' ) . '</th><th>%</th></tr></thead><tbody>';
			foreach ( $sold as $row ) {
				echo '<tr><td>' . esc_html( self::product_name( $row['product_id'] ) ) . '</td><td>' . (int) $row['n'] . '</td><td>' . esc_html( KeyLion_RP::pct( $row['n'], $sold_total ) ) . '%</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</div>';

		echo '<div class="kl-card kl-card--table"><h2 class="kl-card__title">' . esc_html__( 'Version adoption', 'keylion-reports' ) . '</h2>';
		$any = false;
		foreach ( KeyLion_Products::managed() as $p ) {
			if ( (int) $p['parent_id'] || 'archived' === $p['status'] ) {
				continue;
			}
			$rows = KeyLion_RP::adoption_rows( KeyLion_RP::version_counts( (int) $p['product_id'] ) );
			if ( ! $rows ) {
				continue;
			}
			$any = true;
			echo '<h3>' . esc_html( self::product_name( $p['product_id'] ) ) . '</h3><div class="kl-table-wrap"><table class="kl-table"><thead><tr><th>' . esc_html__( 'Version', 'keylion-reports' ) . '</th><th>' . esc_html__( 'Sites', 'keylion-reports' ) . '</th><th>%</th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				echo '<tr><td>' . esc_html( $r['version'] ) . '</td><td>' . (int) $r['count'] . '</td><td>' . esc_html( $r['percent'] ) . '%</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		if ( ! $any ) {
			KeyLion_UI::empty_state( __( 'No active sites yet.', 'keylion-reports' ) );
		}
		echo '</div>';

		$quiet = KeyLion_RP::quiet_sites( KeyLion_RP::quiet_cutoff( 30, $now ) );
		echo '<div class="kl-card kl-card--table"><h2 class="kl-card__title">' . esc_html__( 'Sites not seen for 30 days', 'keylion-reports' ) . '</h2>';
		if ( ! $quiet ) {
			KeyLion_UI::empty_state( __( 'Every active site has checked in lately.', 'keylion-reports' ) );
		} else {
			echo '<div class="kl-table-wrap"><table class="kl-table"><thead><tr><th>' . esc_html__( 'Site', 'keylion-reports' ) . '</th><th>' . esc_html__( 'Version', 'keylion-reports' ) . '</th><th>' . esc_html__( 'Last seen', 'keylion-reports' ) . '</th></tr></thead><tbody>';
			foreach ( $quiet as $r ) {
				echo '<tr><td>' . esc_html( $r['site_url'] ) . '</td><td>' . esc_html( $r['software_version'] ) . '</td><td>' . esc_html( $r['last_check_at'] ? $r['last_check_at'] : __( 'never', 'keylion-reports' ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</div>';
	}
}
