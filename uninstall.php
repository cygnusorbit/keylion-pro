<?php
// KeyLion Pro keeps its license state in one option; remove it on uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
foreach ( (array) wp_load_alloptions() as $name => $value ) {
	if ( 0 === strpos( $name, 'keylion_sdk_' ) ) {
		delete_option( $name );
	}
}
delete_site_transient( 'keylion_pro_addons' );
