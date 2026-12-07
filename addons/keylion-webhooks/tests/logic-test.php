<?php
define( 'ABSPATH', '/' );
define( 'KEYLION_WH_VERSION', '0.1.0' );
$f = 0;
function ok( $c, $m ) { global $f; echo ( $c ? 'PASS ' : 'FAIL ' ) . $m . "\n"; if ( ! $c ) { $f++; } }
function __( $s ) { return $s; }
function get_option( $k, $d = false ) { return $d; }
require __DIR__ . '/../includes/class-keylion-wh.php';

ok( KeyLion_WH::valid_url( 'https://example.com/hook' ), 'https ok' );
ok( ! KeyLion_WH::valid_url( 'http://example.com/hook' ), 'http refused by default' );
ok( KeyLion_WH::valid_url( 'http://example.com/hook', true ), 'http allowed when switched on' );
ok( ! KeyLion_WH::valid_url( 'ftp://example.com' ), 'ftp refused' );
ok( ! KeyLion_WH::valid_url( 'https://user:pw@example.com' ), 'login in the address refused' );
ok( ! KeyLion_WH::valid_url( 'not a url' ), 'junk refused' );
ok( ! KeyLion_WH::valid_url( '' ), 'empty refused' );

$e = KeyLion_WH::clean_endpoint( array( 'url' => 'https://a.test/h', 'events' => array( 'license.created' => '1', 'bogus.event' => '1', 'license.renewed' => '0' ) ), false );
ok( array( 'license.created' ) === $e['events'], 'unknown and unticked events dropped' );
ok( 1 === $e['active'], 'new endpoint is active' );
ok( null === KeyLion_WH::clean_endpoint( array( 'url' => 'https://a.test/h', 'events' => array() ), false ), 'no events -> refused' );
ok( null === KeyLion_WH::clean_endpoint( array( 'url' => 'http://a.test/h', 'events' => array( 'license.created' => 1 ) ), false ), 'http endpoint refused' );
ok( null === KeyLion_WH::clean_endpoint( 'junk', false ), 'non-array refused' );

ok( KeyLion_WH::subscribed( array( 'active' => 1, 'events' => array( 'license.created' ) ), 'license.created' ), 'subscribed' );
ok( ! KeyLion_WH::subscribed( array( 'active' => 1, 'events' => array( 'license.created' ) ), 'license.renewed' ), 'other event not sent' );
ok( ! KeyLion_WH::subscribed( array( 'active' => 0, 'events' => array( 'license.created' ) ), 'license.created' ), 'paused not sent' );

$lic = KeyLion_WH::license_fields( array( 'id' => '5', 'email' => 'a@x.com', 'status' => 'active', 'key_enc' => 'SECRET', 'key_hash' => 'H', 'settings' => '{}', 'product_id' => '9' ) );
ok( 5 === $lic['id'] && 9 === $lic['product_id'] && 'a@x.com' === $lic['email'], 'fields kept and typed' );
ok( ! isset( $lic['key_enc'] ) && ! isset( $lic['key_hash'] ) && ! isset( $lic['settings'] ), 'key and internals never leave' );

$p = KeyLion_WH::build_payload( 'd1', 'license.created', array( 'x' => 1 ), gmmktime( 0, 0, 0, 1, 2, 2027 ) );
ok( 'd1' === $p['id'] && 'license.created' === $p['event'] && '2027-01-02T00:00:00+00:00' === $p['created'], 'payload shape' );

$sig = KeyLion_WH::sign( '{"a":1}', 'sec', 1700000000 );
ok( hash_hmac( 'sha256', '1700000000.{"a":1}', 'sec' ) === $sig, 'signature is HMAC of timestamp.body' );
ok( $sig !== KeyLion_WH::sign( '{"a":2}', 'sec', 1700000000 ), 'body change changes signature' );
ok( $sig !== KeyLion_WH::sign( '{"a":1}', 'sec', 1700000001 ), 'time change changes signature' );
$h = KeyLion_WH::headers( 'license.created', 'd1', '{"a":1}', 'sec', 1700000000 );
ok( 't=1700000000,v1=' . $sig === $h['X-KeyLion-Signature'] && 'license.created' === $h['X-KeyLion-Event'] && 'd1' === $h['X-KeyLion-Delivery'], 'headers carry event, id and signature' );

ok( 60 === KeyLion_WH::retry_delay( 2 ) && 21600 === KeyLion_WH::retry_delay( 6 ), 'retry delays 1 minute .. 6 hours' );
ok( null === KeyLion_WH::retry_delay( 7 ), 'gives up after six tries' );
ok( KeyLion_WH::is_success( 200 ) && KeyLion_WH::is_success( 204 ), '2xx is success' );
ok( ! KeyLion_WH::is_success( 301 ) && ! KeyLion_WH::is_success( 500 ) && ! KeyLion_WH::is_success( 0 ), '3xx, 5xx and no answer are failures' );
ok( 0 === KeyLion_WH::sanitize_settings( array() )['allow_http'] && 1 === KeyLion_WH::sanitize_settings( array( 'allow_http' => 1 ) )['allow_http'], 'settings toggle' );
exit( $f ? 1 : 0 );
