<?php
define( 'ABSPATH', '/' );
$f = 0;
function ok( $c, $m ) { global $f; echo ( $c ? 'PASS ' : 'FAIL ' ) . $m . "\n"; if ( ! $c ) { $f++; } }
function __( $s ) { return $s; }
require __DIR__ . '/../includes/class-keylion-rp.php';

ok( '30' === KeyLion_RP::range_key( 'junk' ), 'bad range -> 30' );
ok( '7' === KeyLion_RP::range_key( '7' ), 'good range kept' );
ok( '365' === KeyLion_RP::range_key( 365 ), 'int range accepted' );
$now = gmmktime( 12, 0, 0, 6, 15, 2026 );
list( $a, $b ) = KeyLion_RP::range_bounds( '7', $now );
ok( '2026-06-08 12:00:00' === $a && '2026-06-15 12:00:00' === $b, 'range bounds 7 days' );
ok( 25.0 === KeyLion_RP::pct( 1, 4 ), 'pct 1/4' );
ok( 0.0 === KeyLion_RP::pct( 3, 0 ), 'pct no total' );
ok( 33.3 === KeyLion_RP::pct( 1, 3 ), 'pct one decimal' );
$rows = KeyLion_RP::adoption_rows( array( '1.9.0' => 2, '1.10.0' => 6, '' => 1, '1.2.0' => 1 ) );
ok( '1.10.0' === $rows[0]['version'], 'newest version first (1.10 > 1.9)' );
ok( 'unknown' === $rows[3]['version'], 'blank version last as unknown' );
ok( 60.0 === $rows[0]['percent'], 'share of 10 sites' );
ok( array() === KeyLion_RP::adoption_rows( array() ), 'no sites -> no rows' );
ok( '2026-05-16 12:00:00' === KeyLion_RP::quiet_cutoff( 30, $now ), 'quiet cutoff 30 days' );
ok( '2026-06-14 12:00:00' === KeyLion_RP::quiet_cutoff( 0, $now ), 'quiet cutoff min 1 day' );
exit( $f ? 1 : 0 );
