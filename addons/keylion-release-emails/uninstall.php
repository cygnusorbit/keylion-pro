<?php
// Remove settings, the opt-out list and the sent log on uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
global $wpdb;
delete_option( 'keylion_re_settings' );
delete_option( 'keylion_re_optout' );
delete_option( 'keylion_re_db' );
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'keylion_re_sent' ); // phpcs:ignore WordPress.DB
wp_clear_scheduled_hook( 'keylion_re_batch' );
