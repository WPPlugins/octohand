<?php
/**
 * Change history: records the before and after state of everything an AI changes, and
 * undoes a change by restoring its before state.
 *
 * A tool opts in with 'track' => array( type, action, id ):
 *   type   post | term | comment | options | template | wc_order | aioseo
 *   action create | update | delete
 *   id     the argument that holds the object ID; for "create", the key in the result
 *          that holds the new ID. A callable( $args, $result ) also works.
 *
 * @package Octohand
 */

namespace Octohand\History;

use Octohand\Auth\Caller;
use Octohand\Install;
use Octohand\Settings;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class Recorder {

	public static function enabled() {
		return (bool) Settings::get( 'history_enabled' );
	}

	/** Captures the before state. Returns null when the tool is not tracked. */
	public static function begin( array $spec, array $args ) {
		if ( empty( $spec['track'] ) || ! self::enabled() ) {
			return null;
		}
		list( $type, $action, $id_source ) = array_pad( (array) $spec['track'], 3, 'id' );

		$id = 'create' === $action ? null : self::resolve_id( $id_source, $args, null );
		return array(
			'tool'   => $spec['name'],
			'type'   => $type,
			'action' => $action,
			'source' => $id_source,
			'id'     => $id,
			'before' => null === $id ? null : Snapshots::take( $type, $id ),
		);
	}

	/**
	 * Captures the after state and writes the history row. Adds change_id to the result so
	 * the AI can undo its own work later.
	 */
	public static function finish( array $change, array $args, $result, $activity_id ) {
		$id = $change['id'];
		if ( 'create' === $change['action'] ) {
			$id = self::resolve_id( $change['source'], $args, $result );
		}
		if ( null === $id || '' === $id ) {
			return $result;
		}
		$after = Snapshots::take( $change['type'], $id );

		$change_id = self::insert(
			array(
				'activity_id'  => $activity_id,
				'tool'         => $change['tool'],
				'object_type'  => $change['type'],
				'object_id'    => (string) $id,
				'action'       => $change['action'],
				'before_state' => $change['before'],
				'after_state'  => $after,
			)
		);
		if ( $change_id && is_array( $result ) && ! wp_is_numeric_array( $result ) ) {
			$result['change_id'] = $change_id;
		}
		return $result;
	}

	private static function resolve_id( $source, array $args, $result ) {
		if ( is_callable( $source ) ) {
			return call_user_func( $source, $args, $result );
		}
		$from = null === $result ? $args : (array) $result;
		return isset( $from[ $source ] ) ? $from[ $source ] : null;
	}

	private static function insert( array $row ) {
		global $wpdb;
		$wpdb->insert(
			Install::table( 'changes' ),
			array(
				'created_at'   => current_time( 'mysql', true ),
				'activity_id'  => (int) $row['activity_id'],
				'user_id'      => get_current_user_id(),
				'token_id'     => Caller::token_id(),
				'tool'         => $row['tool'],
				'object_type'  => $row['object_type'],
				'object_id'    => $row['object_id'],
				'action'       => $row['action'],
				'before_state' => null === $row['before_state'] ? null : wp_json_encode( $row['before_state'] ),
				'after_state'  => null === $row['after_state'] ? null : wp_json_encode( $row['after_state'] ),
			),
			// Explicit formats: core maps any column named object_id to %d, which would
			// turn template IDs like "theme//single" into 0.
			array( '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/* ---------- reading ---------- */

	/**
	 * Administrators see everyone's history; other users only their own. Viewing the log
	 * changes nothing, so it follows the user's real role even on an AI connection.
	 */
	private static function sees_all() {
		return \Octohand\Auth\Lockdown::real_can( 'manage_options' );
	}

	/** Admins see everyone's history; other users only their own. */
	private static function scope_sql( array &$where, array &$params ) {
		if ( ! self::sees_all() ) {
			$where[]  = 'user_id = %d';
			$params[] = get_current_user_id();
		}
	}

	public static function query( array $filters ) {
		global $wpdb;
		$table  = Install::table( 'changes' );
		$where  = array( '1=1' );
		$params = array();
		self::scope_sql( $where, $params );

		$map = array(
			'object_type' => 'object_type = %s',
			'object_id'   => 'object_id = %s',
			'tool'        => 'tool = %s',
			'user_id'     => 'user_id = %d',
			'action'      => 'action = %s',
			'since'       => 'created_at >= %s',
			'until'       => 'created_at <= %s',
		);
		foreach ( $map as $key => $clause ) {
			if ( isset( $filters[ $key ] ) && '' !== $filters[ $key ] ) {
				$where[]  = $clause;
				$value    = $filters[ $key ];
				$params[] = in_array( $key, array( 'since', 'until' ), true ) ? gmdate( 'Y-m-d H:i:s', strtotime( $value ) ) : $value;
			}
		}
		if ( ! empty( $filters['revertible'] ) ) {
			$where[] = 'reverted_at IS NULL';
		}

		$limit  = isset( $filters['limit'] ) ? max( 1, min( 200, (int) $filters['limit'] ) ) : 20;
		$offset = isset( $filters['offset'] ) ? max( 0, (int) $filters['offset'] ) : 0;
		$sql    = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql only holds fixed placeholder clauses built above; every value is passed to prepare() in $params.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE $sql", array_merge( array( $table ), $params ) ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, created_at, user_id, token_id, tool, object_type, object_id, action, reverted_at FROM %i WHERE $sql ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( array( $table ), $params, array( $limit, $offset ) ) ), ARRAY_A );
		// phpcs:enable

		return array(
			'changes' => array_map( array( __CLASS__, 'summary' ), $rows ? $rows : array() ),
			'total'   => $total,
		);
	}

	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Install::table( 'changes' ), (int) $id ), ARRAY_A );
		if ( ! $row || ( ! self::sees_all() && (int) $row['user_id'] !== get_current_user_id() ) ) {
			return null;
		}
		$row['before_state'] = null === $row['before_state'] ? null : json_decode( $row['before_state'], true );
		$row['after_state']  = null === $row['after_state'] ? null : json_decode( $row['after_state'], true );
		return self::summary( $row ) + array(
			'before' => $row['before_state'],
			'after'  => $row['after_state'],
		);
	}

	private static function summary( array $row ) {
		$user = get_userdata( (int) $row['user_id'] );
		return array(
			'id'          => (int) $row['id'],
			'date'        => mysql_to_rfc3339( $row['created_at'] ),
			'tool'        => $row['tool'],
			'object_type' => $row['object_type'],
			'object_id'   => $row['object_id'],
			'action'      => $row['action'],
			'user'        => $user ? $user->user_login : '',
			'reverted'    => ! empty( $row['reverted_at'] ),
		);
	}

	/**
	 * Field-by-field differences between two states. Nested values (meta, terms) are
	 * compared key by key so the output shows exactly which meta key changed.
	 */
	public static function diff( $before, $after ) {
		$before = (array) $before;
		$after  = (array) $after;
		$out    = array();
		foreach ( array_unique( array_merge( array_keys( $before ), array_keys( $after ) ) ) as $key ) {
			$a = array_key_exists( $key, $before ) ? $before[ $key ] : null;
			$b = array_key_exists( $key, $after ) ? $after[ $key ] : null;
			if ( in_array( $key, array( 'meta', 'terms' ), true ) && ( is_array( $a ) || is_array( $b ) ) ) {
				foreach ( self::diff( $a, $b ) as $sub => $pair ) {
					$out[ $key . '.' . $sub ] = $pair;
				}
				continue;
			}
			if ( wp_json_encode( $a ) !== wp_json_encode( $b ) ) {
				$out[ $key ] = array(
					'before' => $a,
					'after'  => $b,
				);
			}
		}
		return $out;
	}

	/* ---------- undo ---------- */

	/** Undo writes directly, so it re-checks that the user may edit the object. */
	private static function can_restore( array $change ) {
		$id = (int) $change['object_id'];
		switch ( $change['object_type'] ) {
			case 'post':
				if ( get_post( $id ) ) {
					return current_user_can( 'edit_post', $id );
				}
				$state = $change['before'] ? $change['before'] : $change['after'];
				$type  = $state ? get_post_type_object( $state['post_type'] ) : null;
				return $type && current_user_can( $type->cap->edit_others_posts );
			case 'term':
				return get_term( $id ) ? current_user_can( 'edit_term', $id ) : current_user_can( 'manage_categories' );
			case 'comment':
				return current_user_can( 'moderate_comments' );
			case 'options':
				return current_user_can( 'manage_options' );
			case 'template':
				return current_user_can( 'edit_theme_options' );
			case 'wc_order':
				return current_user_can( 'edit_shop_orders' );
			case 'aioseo':
				return current_user_can( 'edit_post', $id );
		}
		/** An add-on that restores an object type of its own must also say who may restore it. */
		return (bool) apply_filters( 'octohand_can_restore', false, $change );
	}

	/**
	 * Restores the object to its state before change $id. Refuses when later changes to
	 * the same object would be silently overwritten, unless $force is set.
	 */
	public static function revert( $id, $force = false ) {
		global $wpdb;
		$change = self::get( $id );
		if ( ! $change ) {
			throw new ToolError( 'No change with that ID, or it belongs to another user.' );
		}
		if ( $change['reverted'] ) {
			throw new ToolError( 'This change has already been undone.' );
		}

		$table = Install::table( 'changes' );
		$later = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE object_type = %s AND object_id = %s AND id > %d AND reverted_at IS NULL AND action <> 'revert'", $table, $change['object_type'], $change['object_id'], $change['id'] ) );
		if ( $later && ! $force ) {
			throw new ToolError(
				esc_html( sprintf( 'Later changes to the same item (IDs %s) would be overwritten. Undo those first, or pass force=true to go back to the state before this change anyway.', implode( ', ', $later ) ) ),
				array( 'later_changes' => array_map( 'intval', $later ) )
			);
		}

		if ( ! self::can_restore( $change ) ) {
			throw new ToolError( 'Your account is not allowed to change this item, so the change cannot be undone by you.' );
		}

		$current = Snapshots::take( $change['object_type'], $change['object_id'] );
		$new_id  = Snapshots::restore( $change['object_type'], $change['object_id'], $change['before'] );
		$now     = current_time( 'mysql', true );

		$wpdb->update(
			$table,
			array(
				'reverted_at' => $now,
				'reverted_by' => get_current_user_id(),
			),
			array( 'id' => (int) $change['id'] )
		);
		if ( $later && $force ) {
			foreach ( $later as $later_id ) {
				$wpdb->update(
					$table,
					array(
						'reverted_at' => $now,
						'reverted_by' => get_current_user_id(),
					),
					array( 'id' => (int) $later_id )
				);
			}
		}

		$revert_id = self::insert(
			array(
				'activity_id'  => 0,
				'tool'         => 'undo #' . $change['id'],
				'object_type'  => $change['object_type'],
				'object_id'    => (string) $new_id,
				'action'       => 'revert',
				'before_state' => $current,
				'after_state'  => Snapshots::take( $change['object_type'], $new_id ),
			)
		);

		$result = array(
			'reverted_change' => (int) $change['id'],
			'object_type'     => $change['object_type'],
			'object_id'       => (string) $new_id,
			'revert_change'   => $revert_id,
		);
		if ( (string) $new_id !== (string) $change['object_id'] ) {
			$result['note'] = 'The item had been permanently deleted, so it was recreated with a new ID.';
		}
		return $result;
	}
}
