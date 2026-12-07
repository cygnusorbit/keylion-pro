<?php
define( 'ABSPATH', '/' );
$f = 0;
function ok( $c, $m ) { global $f; echo ( $c ? 'PASS ' : 'FAIL ' ) . $m . "\n"; if ( ! $c ) { $f++; } }
function __( $s ) { return $s; }
function get_option( $k, $d = false ) { return $d; }
function sanitize_textarea_field( $s ) { return trim( strip_tags( $s ) ); }
require __DIR__ . '/../includes/class-keylion-mc.php';

ok( array( 12, 7 ) === KeyLion_MC::parse_ids( '12, 7 ,x,12,0,-3' ), 'parse_ids cleans and dedupes' );
ok( array() === KeyLion_MC::parse_ids( '' ), 'parse_ids empty' );
ok( array( 5 ) === KeyLion_MC::parse_ids( array( '5', 'a' ) ), 'parse_ids from array' );
ok( 'off' === KeyLion_MC::clean_rule( 'products', '' )['mode'], 'products with no ids -> not protected' );
ok( 'off' === KeyLion_MC::clean_rule( 'weird', '5' )['mode'], 'unknown mode -> not protected' );
ok( 'any' === KeyLion_MC::clean_rule( 'any', '5' )['mode'] && array() === KeyLion_MC::clean_rule( 'any', '5' )['products'], 'any mode ignores ids' );
$any = KeyLion_MC::clean_rule( 'any', '' );
$p12 = KeyLion_MC::clean_rule( 'products', '12' );
$off = KeyLion_MC::clean_rule( 'off', '' );
ok( KeyLion_MC::passes( $off, array() ), 'unprotected: everyone passes' );
ok( ! KeyLion_MC::passes( $any, array() ), 'any: no license fails' );
ok( KeyLion_MC::passes( $any, array( array( 3 ) ) ), 'any: one license passes' );
ok( KeyLion_MC::passes( $p12, array( array( 3 ), array( 12 ) ) ), 'products: matching license passes' );
ok( ! KeyLion_MC::passes( $p12, array( array( 3 ), array( 4 ) ) ), 'products: wrong product fails' );
ok( KeyLion_MC::passes( $p12, array( array( 12, 13, 14 ) ) ), 'products: All Access style cover passes' );
ok( ! KeyLion_MC::passes( $p12, array() ), 'products: no license fails' );
ok( KeyLion_MC::passes( $p12, array( array( '12' ) ) ), 'products: string ids compared as numbers' );
ok( KeyLion_MC::passes( array(), array() ), 'broken rule fails open to unprotected' );
$s = KeyLion_MC::sanitize( array( 'message' => ' ', 'show_login' => '1' ) );
ok( KeyLion_MC::default_message() === $s['message'] && 1 === $s['show_login'], 'sanitize: blank message falls back' );
ok( 0 === KeyLion_MC::sanitize( array() )['show_login'], 'sanitize: unticked = off' );
exit( $f ? 1 : 0 );
