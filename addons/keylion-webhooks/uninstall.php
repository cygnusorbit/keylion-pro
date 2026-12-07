<?php
// Remove endpoints and settings on uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'keylion_wh_endpoints' );
delete_option( 'keylion_wh_settings' );
