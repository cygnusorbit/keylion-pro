<?php
// Remove sync settings only. Synced licenses stay: customers depend on them.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'keylion_es_settings' );
delete_option( 'keylion_es_run' );
delete_transient( 'keylion_es_lock' );
wp_clear_scheduled_hook( 'keylion_es_hourly' );
wp_clear_scheduled_hook( 'keylion_es_tick' );
