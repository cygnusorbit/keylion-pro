<?php
/**
 * Pure rules: how one EDD license becomes a KeyLion license. No database access.
 *
 * @package KeyLion_EDD_Sync
 */

defined( 'ABSPATH' ) || exit;

class KeyLion_ES_Map {

	public static function status( $edd ) {
		if ( in_array( $edd, array( 'disabled', 'revoked' ), true ) ) {
			return 'disabled';
		}
		return in_array( $edd, array( 'expired', 'active' ), true ) ? $edd : 'inactive';
	}

	/** Unix time to KeyLion's UTC datetime. 0 means lifetime. */
	public static function expiry( $unix ) {
		return (int) $unix > 0 ? gmdate( 'Y-m-d H:i:s', (int) $unix ) : null;
	}

	/**
	 * Decide what to do with one license.
	 *
	 * @param array      $item   Exported EDD license.
	 * @param array|null $row    KeyLion row with the same key, if any.
	 * @param array|null $target array( product_id, variation_id ) from the product map.
	 * @return array action (create|update|same|conflict|unmapped|invalid), fields, marker.
	 */
	public static function plan( $item, $row, $target ) {
		$key = isset( $item['key'] ) ? trim( (string) $item['key'] ) : '';
		if ( strlen( $key ) < 4 || strlen( $key ) > 190 || empty( $item['id'] ) ) {
			return array( 'action' => 'invalid' );
		}
		$settings = $row ? json_decode( (string) $row['settings'], true ) : array();
		$old      = isset( $settings['edd_sync'] ) ? $settings['edd_sync'] : null;
		// A KeyLion license that did not come from this sync is never touched.
		if ( $row && ( ! $old || (int) $old['id'] !== (int) $item['id'] ) ) {
			return array( 'action' => 'conflict' );
		}
		if ( ! $target ) {
			return array( 'action' => 'unmapped' );
		}
		$fields = array(
			'product_id'       => (int) $target[0],
			'variation_id'     => (int) $target[1],
			'status'           => self::status( isset( $item['status'] ) ? $item['status'] : '' ),
			'activation_limit' => max( 0, (int) $item['limit'] ),
			'expires_at'       => self::expiry( $item['expires'] ),
			'email'            => (string) $item['email'],
		);
		$marker = array( 'id' => (int) $item['id'], 'expires' => $fields['expires_at'] );
		if ( ! $row ) {
			return array( 'action' => 'create', 'fields' => $fields, 'marker' => $marker );
		}
		// Renewed in KeyLion since the last sync: keep KeyLion's date.
		if ( (string) $row['expires_at'] !== (string) $old['expires'] ) {
			unset( $fields['expires_at'] );
			$marker['expires'] = $old['expires'];
			if ( 'expired' === $fields['status'] ) {
				unset( $fields['status'] );
			}
		}
		// "active" and "inactive" only record whether a site is using the key.
		if ( isset( $fields['status'] ) && in_array( $fields['status'], array( 'active', 'inactive' ), true ) && in_array( $row['status'], array( 'active', 'inactive' ), true ) ) {
			unset( $fields['status'] );
		}
		foreach ( $fields as $name => $value ) {
			if ( (string) $row[ $name ] === (string) $value ) {
				unset( $fields[ $name ] );
			}
		}
		return array( 'action' => $fields || $marker['expires'] !== $old['expires'] ? 'update' : 'same', 'fields' => $fields, 'marker' => $marker );
	}
}
