<?php
define( 'ABSPATH', '/' );
$f = 0;
function ok( $c, $m ) { global $f; echo ( $c ? 'PASS ' : 'FAIL ' ) . $m . "\n"; if ( ! $c ) { $f++; } }
function __( $s ) { return $s; }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
$GLOBALS['opts'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
class KeyLion_Releases { public static $rows = array(); public static function history( $p ) { return self::$rows; } }
require __DIR__ . '/../includes/class-keylion-bt.php';

foreach ( array( '1.3.0-beta1', '1.3.0-rc2', '2.0-alpha', '1.3.0-beta.2', '1.3.0rc1', '1.3.0-dev', '1.3.0-BETA3' ) as $v ) {
	ok( KeyLion_BT::is_beta( $v ), "is beta: $v" );
}
foreach ( array( '1.3.0', '0.1.10', '2.0', '1.0.0-1', '' ) as $v ) {
	ok( ! KeyLion_BT::is_beta( $v ), "not beta: '$v'" );
}
ok( false === KeyLion_BT::filter_is_current( true, array( 'version' => '1.3.0-beta1' ) ), 'beta is not made current' );
ok( true === KeyLion_BT::filter_is_current( true, array( 'version' => '1.3.0' ) ), 'stable is made current' );
ok( false === KeyLion_BT::filter_is_current( false, array( 'version' => '1.3.0' ) ), 'an earlier "no" is kept' );
ok( true === KeyLion_BT::filter_is_current( true, array() ), 'missing version is left alone' );

$rows = array(
	array( 'id' => 5, 'version' => '1.3.0-beta1' ),
	array( 'id' => 6, 'version' => '1.3.0-beta2' ),
	array( 'id' => 4, 'version' => '1.2.0' ),
	array( 'id' => 7, 'version' => '1.3.0-rc1' ),
);
ok( '1.3.0-rc1' === KeyLion_BT::newest_beta( $rows )['version'], 'newest beta: rc beats beta2' );
ok( null === KeyLion_BT::newest_beta( array( array( 'id' => 1, 'version' => '1.0.0' ) ) ), 'no beta in the list' );
ok( null === KeyLion_BT::newest_beta( array() ), 'empty list' );

$stable = array( 'id' => 4, 'version' => '1.2.0' );
ok( '1.3.0-rc1' === KeyLion_BT::pick( $stable, $rows[3] )['version'], 'beta newer than stable is offered' );
ok( '1.3.0' === KeyLion_BT::pick( array( 'id' => 9, 'version' => '1.3.0' ), $rows[3] )['version'], 'final release beats its own rc' );
ok( '1.2.0' === KeyLion_BT::pick( $stable, array( 'id' => 8, 'version' => '1.1.0-beta1' ) )['version'], 'older beta is ignored' );
ok( '1.2.0' === KeyLion_BT::pick( $stable, null )['version'], 'no beta: stable' );
ok( '1.3.0-rc1' === KeyLion_BT::pick( null, $rows[3] )['version'], 'only a beta exists: offered' );

KeyLion_Releases::$rows = $rows;
$lic = array( 'id' => 11 );
ok( $stable === KeyLion_BT::update_release( $stable, 1, $lic ), 'not opted in: stable' );
KeyLion_BT::set_opt_in( 11, true );
ok( KeyLion_BT::is_opted_in( 11 ) && ! KeyLion_BT::is_opted_in( 12 ), 'opt-in is per license' );
ok( '1.3.0-rc1' === KeyLion_BT::update_release( $stable, 1, $lic )['version'], 'opted in: newest beta' );
ok( $stable === KeyLion_BT::update_release( $stable, 1, array( 'id' => 12 ) ), 'another license still gets stable' );
ok( $stable === KeyLion_BT::update_release( $stable, 1, null ), 'no license: stable' );
update_option( KeyLion_BT::OPT, array( 'enabled' => 0 ) );
ok( $stable === KeyLion_BT::update_release( $stable, 1, $lic ), 'add-on switched off: stable even if opted in' );
update_option( KeyLion_BT::OPT, array() );
KeyLion_BT::set_opt_in( 11, false );
ok( ! KeyLion_BT::is_opted_in( 11 ) && array() === KeyLion_BT::opted_in_ids(), 'leaving removes the license' );
KeyLion_BT::set_opt_in( 3, true ); KeyLion_BT::set_opt_in( 4, true );
ok( array( 3, 4 ) === KeyLion_BT::opted_in_ids(), 'opted in ids listed' );

$d = KeyLion_BT::defaults();
ok( 1 === $d['enabled'] && '' !== $d['warning'], 'defaults: on, with a warning' );
$s = KeyLion_BT::sanitize( array( 'warning' => '  <b>Careful</b> now ' ) );
ok( 0 === $s['enabled'] && 'Careful now' === $s['warning'], 'sanitize: unticked = off, tags stripped' );
ok( $d['warning'] === KeyLion_BT::sanitize( array( 'enabled' => '1', 'warning' => '  ' ) )['warning'], 'blank warning falls back' );
ok( 400 === strlen( KeyLion_BT::sanitize( array( 'warning' => str_repeat( 'a', 900 ) ) )['warning'] ), 'warning capped at 400' );
exit( $f ? 1 : 0 );
