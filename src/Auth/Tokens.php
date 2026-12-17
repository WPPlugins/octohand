<?php
/**
 * Issues, checks and revokes bearer tokens.
 *
 * Personal access tokens, made on the Connections screen and pasted into an AI app.
 * Only a keyed hash of each token is stored,
 * so a database leak does not leak working tokens.
 *
 * @package Octohand
 */

namespace Octohand\Auth;

use Octohand\Install;

defined( 'ABSPATH' ) || exit;

final class Tokens {

	const PREFIX = array(
		'personal' => 'och_',
	);

	/**
	 * Every scope a token can carry. There is deliberately no admin scope: connections never
	 * get administrative capabilities (see Lockdown). Older tokens that still list "admin"
	 * simply lose it here.
	 */
	const SCOPES = array( 'read', 'write' );

	public static function hash( $token ) {
		return hash_hmac( 'sha256', $token, (string) get_option( 'octohand_secret', AUTH_SALT ) );
	}

	/**
	 * Creates a token and returns the plain value, which is shown once and never stored.
	 *
	 * @return array{token:string,id:int}
	 */
	public static function issue( $kind, $user_id, array $args = array() ) {
		global $wpdb;
		$plain = self::PREFIX[ $kind ] . bin2hex( random_bytes( 24 ) );
		$ttl   = isset( $args['ttl'] ) ? (int) $args['ttl'] : 0;

		$wpdb->insert(
			Install::table( 'tokens' ),
			array(
				'kind'       => $kind,
				'name'       => isset( $args['name'] ) ? substr( (string) $args['name'], 0, 191 ) : '',
				'user_id'    => (int) $user_id,
				'token_hash' => self::hash( $plain ),
				'hint'       => substr( $plain, -4 ),
				'scopes'     => implode( ' ', self::clean_scopes( isset( $args['scopes'] ) ? $args['scopes'] : self::SCOPES ) ),
				'expires_at' => $ttl > 0 ? gmdate( 'Y-m-d H:i:s', time() + $ttl ) : null,
				'created_at' => current_time( 'mysql', true ),
			)
		);

		return array(
			'token' => $plain,
			'id'    => (int) $wpdb->insert_id,
		);
	}

	/**
	 * Looks up a live token by its plain value. Returns the row, or null when the token is
	 * unknown, expired, or its user no longer exists.
	 */
	public static function find( $plain, $kind = null ) {
		global $wpdb;
		if ( ! is_string( $plain ) || strlen( $plain ) < 20 || strlen( $plain ) > 200 ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token_hash = %s', Install::table( 'tokens' ), self::hash( $plain ) ) );
		if ( ! $row || 'personal' !== $row->kind || ( $kind && $row->kind !== $kind ) ) {
			return null;
		}
		if ( $row->expires_at && strtotime( $row->expires_at . ' UTC' ) < time() ) {
			return null;
		}
		if ( ! get_userdata( (int) $row->user_id ) ) {
			return null;
		}
		$row->scope_list = self::clean_scopes( explode( ' ', $row->scopes ) );
		return $row;
	}

	public static function touch( $id, $ip ) {
		global $wpdb;
		$wpdb->update(
			Install::table( 'tokens' ),
			array(
				'last_used_at' => current_time( 'mysql', true ),
				'last_ip'      => substr( (string) $ip, 0, 45 ),
			),
			array( 'id' => (int) $id )
		);
	}

	public static function revoke( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( Install::table( 'tokens' ), array( 'id' => (int) $id ) );
	}

	public static function list_personal() {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE kind = %s ORDER BY id DESC', Install::table( 'tokens' ), 'personal' ) );
	}

	public static function clean_scopes( $scopes ) {
		$scopes = array_map( 'trim', (array) $scopes );
		return array_values( array_intersect( self::SCOPES, $scopes ) );
	}
}
