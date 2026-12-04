<?php
// Remove settings on uninstall. The record of sent reminders stays in its table.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'keylion_rn_settings' );
delete_option( 'keylion_rn_db' );
