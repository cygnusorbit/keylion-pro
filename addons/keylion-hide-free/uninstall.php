<?php
// Remove the one setting this add-on saved.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'keylion_hide_free_products' );
