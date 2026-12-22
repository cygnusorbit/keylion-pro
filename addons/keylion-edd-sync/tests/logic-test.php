<?php
// Run: php tests/logic-test.php
define( 'ABSPATH', __DIR__ );
require dirname( __DIR__ ) . '/includes/class-keylion-es-map.php';
$fail = 0;
function check( $name, $ok ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; $fail += $ok ? 0 : 1; }
$item = array( 'id' => 7, 'key' => str_repeat( 'a', 32 ), 'status' => 'active', 'expires' => 1900000000, 'limit' => 0, 'email' => 'a@b.co', 'source' => '1-0' );
$t    = array( 10, 0 );
$new  = KeyLion_ES_Map::plan( $item, null, $t );
check( 'creates', 'create' === $new['action'] && 0 === $new['fields']['activation_limit'] );
check( 'lifetime', null === KeyLion_ES_Map::expiry( 0 ) );
check( 'revoked is disabled', 'disabled' === KeyLion_ES_Map::status( 'revoked' ) );
check( 'unmapped', 'unmapped' === KeyLion_ES_Map::plan( $item, null, null )['action'] );
$row = array_merge( $new['fields'], array( 'status' => 'inactive', 'settings' => json_encode( array( 'edd_sync' => $new['marker'] ) ) ) );
check( 'unchanged', 'same' === KeyLion_ES_Map::plan( $item, $row, $t )['action'] );
check( 'native key untouched', 'conflict' === KeyLion_ES_Map::plan( $item, array_merge( $row, array( 'settings' => '[]' ) ), $t )['action'] );
$p = KeyLion_ES_Map::plan( array_merge( $item, array( 'status' => 'disabled' ) ), $row, $t );
check( 'disable syncs', 'update' === $p['action'] && 'disabled' === $p['fields']['status'] );
$renewed = array_merge( $row, array( 'expires_at' => '2040-01-01 00:00:00' ) );
$p = KeyLion_ES_Map::plan( array_merge( $item, array( 'status' => 'expired' ) ), $renewed, $t );
check( 'KeyLion renewal kept', ! isset( $p['fields']['expires_at'] ) && ! isset( $p['fields']['status'] ) );
exit( $fail ? 1 : 0 );
