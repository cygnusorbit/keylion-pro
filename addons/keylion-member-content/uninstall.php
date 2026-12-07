<?php
// Remove settings on uninstall. The per-page rules stay on your pages (they do nothing without the add-on).
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'keylion_mc_settings' );
