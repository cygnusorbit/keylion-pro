<?php
// Remove settings and the opt-in list on uninstall. Versions already uploaded stay.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'keylion_bt_settings' );
delete_option( 'keylion_bt_optin' );
