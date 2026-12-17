<?php
/**
 * The activity log: one row per tool call, with who, what, and whether it worked.
 *
 * @package Octohand
 */

namespace Octohand;

use Octohand\Auth\Caller;

defined( 'ABSPATH' ) || exit;

final class Activity {

	/** Argument names whose values are never written to the log. */
	const SECRET_KEYS = array( 'password', 'user_pass', 'secret', 'api_key', 'token', 'content_base64', 'consumer_secret' );

	/** @return int Row ID, or 0 when logging is off. */
	public static function log( $tool, array $args, $status, $message, $duration_ms ) {
		global $wpdb;
		if ( ! Settings::get( 'activity_enabled' ) ) {
			return 0;
		}
		$wpdb->insert(
			Install::table( 'activity' ),
			array(
				'created_at'  => current_time( 'mysql', true ),
				'user_id'     => get_current_user_id(),
				'token_id'    => Caller::token_id(),
				'client'      => substr( Caller::client(), 0, 191 ),
				'tool'        => substr( (string) $tool, 0, 100 ),
				'arguments'   => wp_json_encode( self::redact( $args ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
				'status'      => $status,
				'message'     => substr( (string) $message, 0, 2000 ),
				'duration_ms' => max( 0, (int) $duration_ms ),
				'ip'          => Caller::ip(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/** Hides secrets and shortens long values so one call cannot bloat the table. */
	public static function redact( $value, $key = '' ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				$out[ $k ] = self::redact( $v, is_string( $k ) ? $k : $key );
			}
			return $out;
		}
		if ( in_array( strtolower( (string) $key ), self::SECRET_KEYS, true ) ) {
			return '[hidden]';
		}
		if ( is_string( $value ) && strlen( $value ) > 500 ) {
			return substr( $value, 0, 500 ) . '… (' . strlen( $value ) . ' characters)';
		}
		return $value;
	}

	/**
	 * @param array $filters tool, status, search, user_id, page, per_page.
	 * @return array{rows:array,total:int}
	 */
	public static function query( array $filters ) {
		global $wpdb;
		$table  = Install::table( 'activity' );
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $filters['tool'] ) ) {
			$where[]  = 'tool = %s';
			$params[] = $filters['tool'];
		}
		if ( ! empty( $filters['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = $filters['status'];
		}
		if ( ! empty( $filters['user_id'] ) ) {
			$where[]  = 'user_id = %d';
			$params[] = (int) $filters['user_id'];
		}
		if ( ! empty( $filters['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $filters['search'] ) . '%';
			$where[]  = '(tool LIKE %s OR arguments LIKE %s OR message LIKE %s OR client LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$per_page = isset( $filters['per_page'] ) ? max( 1, min( 200, (int) $filters['per_page'] ) ) : 50;
		$page     = isset( $filters['page'] ) ? max( 1, (int) $filters['page'] ) : 1;
		$sql      = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql only holds fixed placeholder clauses built above; every value is passed to prepare() in $params.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $sql", array_merge( array( $table ), $params ) ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE $sql ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( array( $table ), $params, array( $per_page, ( $page - 1 ) * $per_page ) ) ) );
		// phpcs:enable

		return array(
			'rows'  => $rows ? $rows : array(),
			'total' => $total,
		);
	}

	public static function clear() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Install::table( 'activity' ) ) );
	}
}
