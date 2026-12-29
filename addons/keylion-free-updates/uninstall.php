<?php
// Remove settings on uninstall. Release files and versions stay in KeyLion.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'keylion_fu_settings' );
