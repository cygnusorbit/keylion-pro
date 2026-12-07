<?php
define( 'ABSPATH', '/' );
$f = 0;
function ok( $c, $m ) { global $f; echo ( $c ? 'PASS ' : 'FAIL ' ) . $m . "\n"; if ( ! $c ) { $f++; } }
function __( $s ) { return $s; }
function get_option( $k, $d = false ) { return $d; }
function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( $s ) ); }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
require __DIR__ . '/../includes/class-keylion-re.php';

ok( 'Hi Ann, Pro 2.0' === KeyLion_RE::expand( 'Hi {name}, {product} {version}', array( 'name' => 'Ann', 'product' => 'Pro', 'version' => '2.0' ) ), 'expand fills placeholders' );
ok( 'x {unknown}' === KeyLion_RE::expand( 'x {unknown}', array( 'a' => 1 ) ), 'unknown placeholder kept' );
$t = KeyLion_RE::token( 'A@x.com ', 'salt' );
ok( KeyLion_RE::token_ok( 'a@x.com', $t, 'salt' ), 'token ignores case and spaces' );
ok( ! KeyLion_RE::token_ok( 'b@x.com', $t, 'salt' ), 'token fails for another email' );
ok( ! KeyLion_RE::token_ok( 'a@x.com', $t, 'other' ), 'token fails with another salt' );
ok( ! KeyLion_RE::token_ok( 'a@x.com', '', 'salt' ), 'empty token fails' );
$list = KeyLion_RE::clean_recipients( array( 'A@x.com', 'a@x.com', 'b@x.com', 'bad', '', 'c@x.com', 'd@x.com' ), array( 'B@x.com' ), array( 'c@x.com' ) );
ok( array( 'a@x.com', 'd@x.com' ) === $list, 'dedupe, opt-out and already-sent removed' );
ok( 3 === count( KeyLion_RE::batches( range( 1, 120 ), 50 ) ), '120 in batches of 50 -> 3' );
ok( 20 === count( KeyLion_RE::batches( range( 1, 120 ), 50 )[2] ), 'last batch has 20' );
ok( 1 === count( KeyLion_RE::batches( array( 1, 2 ), 0 )[0] ) , 'batch size min 1' );
ok( KeyLion_RE::is_newest( '1.10.0', array( '1.9.0', '1.2.0' ) ), '1.10 is newer than 1.9' );
ok( ! KeyLion_RE::is_newest( '1.0.0', array( '1.1.0' ) ), 'rollback is not newest' );
ok( ! KeyLion_RE::is_newest( '1.1.0', array( '1.1.0' ) ), 'same version is not newest' );
ok( KeyLion_RE::is_newest( '0.1.0', array() ), 'first version is newest' );
ok( 'Fix<b>' !== KeyLion_RE::brief_changelog( 'Fix<b>' ) && 'Fix' === KeyLion_RE::brief_changelog( 'Fix<b>' ), 'changelog tags removed' );
ok( strlen( KeyLion_RE::brief_changelog( str_repeat( 'a', 2000 ), 100 ) ) <= 103, 'changelog trimmed' );
$s = KeyLion_RE::sanitize( array( 'auto' => '1', 'subject' => '', 'body' => '  ', 'batch' => '9999' ) );
ok( 1 === $s['auto'] && 500 === $s['batch'], 'sanitize: auto on, batch capped' );
ok( KeyLion_RE::default_subject() === $s['subject'] && KeyLion_RE::default_body() === $s['body'], 'sanitize: blanks fall back' );
ok( 5 === KeyLion_RE::sanitize( array( 'batch' => 1 ) )['batch'], 'sanitize: batch min 5' );
ok( 0 === KeyLion_RE::sanitize( array() )['auto'], 'sanitize: unticked = off' );
ok( 0 === KeyLion_RE::defaults()['auto'], 'default is off' );
exit( $f ? 1 : 0 );
