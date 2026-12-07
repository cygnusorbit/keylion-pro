<?php
define( 'ABSPATH', '/' );
$f = 0;
function ok( $c, $m ) { global $f; echo ( $c ? 'PASS ' : 'FAIL ' ) . $m . "\n"; if ( ! $c ) { $f++; } }
function __( $s ) { return $s; }
function get_option( $k, $d = false ) { return $d; }
require __DIR__ . '/../includes/class-keylion-up.php';

$year = 365 * 86400;
$half = $year / 2;
$q = KeyLion_UP::calc( 49, 99, 'time', $half, $year, 0 );
ok( 25.0 === $q['pay'] && ! $q['fresh_term'], 'time: half the year left -> half the difference' );
$q = KeyLion_UP::calc( 49, 99, 'cost', $half, $year, 0 );
ok( 50.0 === $q['pay'] && ! $q['fresh_term'], 'cost: full difference' );
$q = KeyLion_UP::calc( 49, 99, 'credit', $half, $year, 0 );
ok( 74.5 === $q['pay'] && $q['fresh_term'], 'credit: new price minus unused credit, fresh term' );
ok( 0.0 === KeyLion_UP::calc( 49, 99, 'time', 0, $year, 0 )['pay'], 'time: nothing left -> free' );
ok( 50.0 === KeyLion_UP::calc( 49, 99, 'cost', 0, $year, 0 )['pay'], 'cost: ignores time' );
ok( 99.0 === KeyLion_UP::calc( 49, 99, 'credit', 0, $year, 0 )['pay'], 'credit: no time left -> full price' );
ok( 50.0 === KeyLion_UP::calc( 49, 99, 'time', 5 * $year, $year, 0 )['pay'], 'time: more than a term left is capped at one term' );
ok( 50.0 === KeyLion_UP::calc( 49, 99, 'time', 0, 0, 0 )['pay'], 'lifetime license: no time scaling' );
ok( 0.0 === KeyLion_UP::calc( 99, 49, 'time', $half, $year, 0 )['pay'], 'cheaper target never pays negative' );
ok( 0.0 === KeyLion_UP::calc( 99, 49, 'credit', $year, $year, 0 )['pay'], 'credit larger than price -> 0' );
ok( 45.0 === KeyLion_UP::calc( 49, 99, 'cost', $half, $year, 10 )['pay'], 'extra discount 10% off $50' );
ok( 0.0 === KeyLion_UP::calc( 49, 99, 'cost', $half, $year, 500 )['pay'], 'extra discount capped at 100%' );
ok( 50.0 === KeyLion_UP::calc( 49, 99, 'cost', $half, $year, -5 )['pay'], 'negative extra discount ignored' );

$d = KeyLion_UP::defaults();
ok( 'time' === $d['method'] && 1 === $d['enabled'], 'defaults: time method, on' );
$s = KeyLion_UP::sanitize( array( 'method' => 'sideways', 'extra_discount' => '250', 'enabled' => '1' ) );
ok( 'time' === $s['method'], 'bad method falls back' );
ok( 100.0 === $s['extra_discount'], 'extra discount capped at 100' );
ok( 0 === $s['block_coupons'] && 0 === $s['require_email'], 'unticked = off' );
ok( 'credit' === KeyLion_UP::sanitize( array( 'method' => 'credit' ) )['method'], 'valid method kept' );
ok( '••••MNOP' === KeyLion_UP::mask( 'ABCD-EFGH-IJKL-MNOP' ), 'key masked to last four' );
exit( $f ? 1 : 0 );
