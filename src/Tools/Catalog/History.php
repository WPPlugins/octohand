<?php
/**
 * Change history and undo tools.
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\History\Recorder;
use Octohand\History\Snapshots;
use Octohand\Tools\Registry;
use Octohand\Tools\S;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class History {

	public static function register() {
		$filters = array(
			'object_type' => S::str( 'Kind of object.', array( 'post', 'term', 'user', 'comment', 'options', 'template', 'wc_order', 'aioseo' ) ),
			'object_id'   => S::str( 'Object ID (post ID, term ID, user ID…).' ),
			'tool'        => S::str( 'Only changes made by this tool, e.g. wp_update_post.' ),
			'since'       => S::str( 'Only changes on or after this date-time (ISO 8601).' ),
			'until'       => S::str( 'Only changes on or before this date-time.' ),
			'limit'       => S::int( 'How many to return (default 20, max 200).', 1, 200 ),
			'offset'      => S::int( 'How many to skip.', 0 ),
		);

		Registry::add(
			'wp_history_list',
			array(
				'group' => 'history',
				'title' => 'List changes',
				'desc'  => 'Lists changes made through this connection, newest first: what was changed, by which tool and user, and whether it was undone. Administrators see everyone\'s changes; others see their own.',
				'props' => $filters + array(
					'user_id' => S::int( 'Only changes by this user ID (administrators only).' ),
					'action'  => S::str( 'Kind of change.', array( 'create', 'update', 'delete', 'revert' ) ),
				),
				'cap'   => 'edit_posts',
				'run'   => static function ( $a ) {
					return Recorder::query( $a );
				},
			)
		);

		Registry::add(
			'wp_history_get',
			array(
				'group'    => 'history',
				'title'    => 'Get change',
				'desc'     => 'Gets one change with the full before and after state of the object, and a field-by-field diff.',
				'props'    => array( 'id' => S::int( 'Change ID.' ) ),
				'required' => array( 'id' ),
				'cap'      => 'edit_posts',
				'run'      => static function ( $a ) {
					$change = Recorder::get( $a['id'] );
					if ( ! $change ) {
						throw new ToolError( 'No change with that ID, or it belongs to another user.' );
					}
					$change['diff'] = Recorder::diff( $change['before'], $change['after'] );
					return $change;
				},
			)
		);

		Registry::add(
			'wp_history_diff',
			array(
				'group'    => 'history',
				'title'    => 'Compare changes',
				'desc'     => 'Compares the state after change id_a with the state after change id_b, or with the object as it is right now when id_b is left out. Shows only the fields that differ.',
				'props'    => array(
					'id_a' => S::int( 'First change ID.' ),
					'id_b' => S::int( 'Second change ID (optional).' ),
				),
				'required' => array( 'id_a' ),
				'cap'      => 'edit_posts',
				'run'      => static function ( $a ) {
					$first = Recorder::get( $a['id_a'] );
					if ( ! $first ) {
						throw new ToolError( 'No change with ID id_a, or it belongs to another user.' );
					}
					if ( ! empty( $a['id_b'] ) ) {
						$second = Recorder::get( $a['id_b'] );
						if ( ! $second ) {
							throw new ToolError( 'No change with ID id_b, or it belongs to another user.' );
						}
						if ( $second['object_type'] !== $first['object_type'] || $second['object_id'] !== $first['object_id'] ) {
							throw new ToolError( 'Both changes must be about the same object.' );
						}
						$other = $second['after'];
						$label = 'change #' . $second['id'];
					} else {
						$other = Snapshots::take( $first['object_type'], $first['object_id'] );
						$label = 'current state';
					}
					return array(
						'object_type' => $first['object_type'],
						'object_id'   => $first['object_id'],
						'compared'    => 'after change #' . $first['id'] . ' vs ' . $label,
						'diff'        => Recorder::diff( $first['after'], $other ),
					);
				},
			)
		);

		Registry::add(
			'wp_list_rollback_points',
			array(
				'group' => 'history',
				'title' => 'List changes that can be undone',
				'desc'  => 'Lists recent changes that have not been undone yet, for use with wp_rollback_change.',
				'props' => $filters,
				'cap'   => 'edit_posts',
				'run'   => static function ( $a ) {
					return Recorder::query( $a + array( 'revertible' => true ) );
				},
			)
		);

		Registry::add(
			'wp_rollback_change',
			array(
				'group'       => 'history',
				'level'       => 'write',
				'title'       => 'Undo a change',
				'desc'        => 'Undoes a change by restoring the object to how it was just before it. If the object changed again afterwards, this stops and lists those later changes; pass force=true to roll back anyway. The undo is itself recorded, so it can be reversed.',
				'props'       => array(
					'change_id' => S::int( 'Change ID (from a tool result or wp_history_list).' ),
					'force'     => S::bool( 'Undo even though later changes exist (they are overwritten).' ),
				),
				'required'    => array( 'change_id' ),
				'destructive' => true,
				'run'         => static function ( $a ) {
					return Recorder::revert( $a['change_id'], ! empty( $a['force'] ) );
				},
			)
		);
	}
}
