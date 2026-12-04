<?php
// Remove settings on uninstall. Download history stays in its table.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'keylion_aa_passes' );
delete_option( 'keylion_aa_settings' );
delete_option( 'keylion_aa_db' );
