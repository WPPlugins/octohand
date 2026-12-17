<?php
/**
 * Who is calling the MCP endpoint on this request: the token, its user, its scopes.
 *
 * @package Octohand
 */

namespace Octohand\Auth;

use Octohand\Settings;

defined( 'ABSPATH' ) || exit;

final class Caller {

	/** @var object|null Token row. */
	private static $token = null;

	/** @var string */
	private static $client = '';

	public static function set( $token, $client_label ) {
		self::$token  = $token;
		self::$client = (string) $client_label;
	}

	public static function token() {
		return self::$token;
	}

	public static function token_id() {
		return self::$token ? (int) self::$token->id : 0;
	}

	public static function client() {
		return self::$client;
	}

	public static function scopes() {
		return self::$token ? self::$token->scope_list : Tokens::SCOPES;
	}

	public static function has_scope( $scope ) {
		return in_array( $scope, self::scopes(), true );
	}

	/**
	 * The visitor's IP address. Behind a proxy or Cloudflare the real address arrives in a
	 * header; the site owner picks which one to trust, because any client can forge them.
	 */
	public static function ip() {
		$source  = Settings::get( 'ip_source' );
		$headers = array(
			'cloudflare' => 'HTTP_CF_CONNECTING_IP',
			'forwarded'  => 'HTTP_X_FORWARDED_FOR',
			'real_ip'    => 'HTTP_X_REAL_IP',
		);
		$raw = '';
		if ( isset( $headers[ $source ] ) && ! empty( $_SERVER[ $headers[ $source ] ] ) ) {
			$raw = sanitize_text_field( wp_unslash( $_SERVER[ $headers[ $source ] ] ) );
			$raw = trim( explode( ',', $raw )[0] );
		} elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$raw = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		return filter_var( $raw, FILTER_VALIDATE_IP ) ? $raw : '';
	}

	/**
	 * Checks the IP against the allowlist. Entries are single addresses or CIDR ranges,
	 * one per line. An empty list allows everyone.
	 */
	public static function ip_allowed( $ip ) {
		$lines = preg_split( '/[\s,]+/', (string) Settings::get( 'ip_allowlist' ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! $lines ) {
			return true;
		}
		foreach ( $lines as $entry ) {
			if ( self::ip_matches( $ip, $entry ) ) {
				return true;
			}
		}
		return false;
	}

	public static function ip_matches( $ip, $entry ) {
		if ( false === strpos( $entry, '/' ) ) {
			return $ip === $entry;
		}
		list( $subnet, $bits ) = explode( '/', $entry, 2 );
		$ip_bin     = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- invalid input just fails the match.
		$subnet_bin = @inet_pton( $subnet ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( false === $ip_bin || false === $subnet_bin || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
			return false;
		}
		$bits  = max( 0, min( (int) $bits, strlen( $ip_bin ) * 8 ) );
		$bytes = intdiv( $bits, 8 );
		if ( substr( $ip_bin, 0, $bytes ) !== substr( $subnet_bin, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = chr( ( 0xff << ( 8 - $rest ) ) & 0xff );
		return ( $ip_bin[ $bytes ] & $mask ) === ( $subnet_bin[ $bytes ] & $mask );
	}

	/**
	 * Counts one request against the token's per-minute budget. Returns false when the
	 * budget is spent.
	 */
	public static function within_rate_limit( $token_id ) {
		$limit = (int) Settings::get( 'rate_limit' );
		if ( $limit <= 0 ) {
			return true;
		}
		$key   = 'octohand_rl_' . $token_id . '_' . gmdate( 'YmdHi' );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, 2 * MINUTE_IN_SECONDS );
		return true;
	}
}
