<?php
// Remove settings on uninstall. Keys already upgraded keep their new tier.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'keylion_up_settings' );
