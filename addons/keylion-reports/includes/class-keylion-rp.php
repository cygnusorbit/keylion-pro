<?php
/**
 * Reports: read-only numbers about licenses, sales, versions and sites.
 *
 * @package KeyLion_Reports
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_RP {

	/* ------------------------------------------------------- pure helpers */

	public static function ranges() {
		return array(
			'7'   => __( 'Last 7 days', 'keylion-reports' ),
			'30'  => __( 'Last 30 days', 'keylion-reports' ),
			'90'  => __( 'Last 90 days', 'keylion-reports' ),
			'365' => __( 'Last 12 months', 'keylion-reports' ),
		);
	}

	/** Clean a range key. Anything unknown becomes 30 days. */
	public static function range_key( $key ) {
		$key = (string) $key;
		return in_array( $key, array( '7', '30', '90', '365' ), true ) ? $key : '30';
	}

	/** Start and end (GMT, "Y-m-d H:i:s") of a range that ends at $now. */
	public static function range_bounds( $key, $now ) {
		$days = (int) self::range_key( $key );
		return array( gmdate( 'Y-m-d H:i:s', $now - $days * 86400 ), gmdate( 'Y-m-d H:i:s', $now ) );
	}

	/** Share of $part in $total, one decimal. 0 when there is no total. */
	public static function pct( $part, $total ) {
		$total = (int) $total;
		return $total <= 0 ? 0.0 : round( ( (int) $part / $total ) * 100, 1 );
	}

	/**
	 * Turn version => count into rows, newest version first, each with its share.
	 * A blank version is shown as "unknown" and sorts last.
	 *
	 * @param array $counts version => number of sites.
	 * @return array Rows of version, count, percent.
	 */
	public static function adoption_rows( $counts ) {
		$total = array_sum( array_map( 'intval', $counts ) );
		$rows  = array();
		foreach ( $counts as $version => $n ) {
			$version = trim( (string) $version );
			$rows[]  = array(
				'version' => '' === $version ? 'unknown' : $version,
				'count'   => (int) $n,
				'percent' => self::pct( $n, $total ),
			);
		}
		usort(
			$rows,
			function ( $a, $b ) {
				if ( 'unknown' === $a['version'] ) {
					return 1;
				}
				if ( 'unknown' === $b['version'] ) {
					return -1;
				}
				return version_compare( $b['version'], $a['version'] );
			}
		);
		return $rows;
	}

	/** Cut-off (GMT) before which a site counts as quiet. */
	public static function quiet_cutoff( $days, $now ) {
		return gmdate( 'Y-m-d H:i:s', $now - max( 1, (int) $days ) * 86400 );
	}

	/* ----------------------------------------------------------- queries */

	public static function sold_by_product( $from, $to ) {
		global $wpdb;
		$l = KeyLion_DB::t( 'licenses' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT product_id, COUNT(*) AS n FROM {$l} WHERE created_at >= %s AND created_at <= %s AND parent_id = 0 GROUP BY product_id ORDER BY n DESC", $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	public static function log_count( $message, $from, $to ) {
		global $wpdb;
		$t = KeyLion_DB::t( 'logs' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE message = %s AND created_at >= %s AND created_at <= %s", $message, $from, $to ) ); // phpcs:ignore WordPress.DB
	}

	/** version => active sites for one product. */
	public static function version_counts( $product_id ) {
		global $wpdb;
		$l   = KeyLion_DB::t( 'licenses' );
		$a   = KeyLion_DB::t( 'activations' );
		$out = array();
		$res = (array) $wpdb->get_results( $wpdb->prepare( "SELECT a.software_version AS v, COUNT(*) AS n FROM {$a} a JOIN {$l} l ON l.id = a.license_id WHERE a.status = 'active' AND l.product_id = %d GROUP BY a.software_version", (int) $product_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		foreach ( $res as $r ) {
			$out[ (string) $r['v'] ] = (int) $r['n'];
		}
		return $out;
	}

	public static function quiet_sites( $cutoff, $limit = 20 ) {
		global $wpdb;
		$l = KeyLion_DB::t( 'licenses' );
		$a = KeyLion_DB::t( 'activations' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT a.site_url, a.software_version, a.last_check_at, a.license_id FROM {$a} a JOIN {$l} l ON l.id = a.license_id WHERE a.status = 'active' AND l.status IN ('inactive','active') AND ( a.last_check_at IS NULL OR a.last_check_at < %s ) ORDER BY a.last_check_at ASC LIMIT %d", $cutoff, (int) $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	/* -------------------------------------------------------------- boot */

	public static function boot() {
		if ( is_admin() ) {
			require_once KEYLION_RP_PATH . 'includes/class-keylion-rp-admin.php';
			KeyLion_RP_Admin::boot();
		}
	}
}
