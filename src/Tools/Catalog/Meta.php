<?php
/**
 * Custom field (meta) tools for posts, terms and users.
 *
 * Reads and writes go through WordPress's meta capability checks (edit_post_meta and
 * friends), so keys that start with "_" stay protected unless a plugin explicitly lets
 * the user edit them.
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Tools\Guard;
use Octohand\Tools\Registry;
use Octohand\Tools\S;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class Meta {

	public static function register() {
		Registry::add(
			'wp_get_post_meta',
			array(
				'group'    => 'meta',
				'title'    => 'Get post meta',
				'desc'     => 'Reads custom fields of any post, page or custom item. Pass key for one field; omit it for all fields. Hidden fields (starting with "_") are included only when you can edit the post.',
				'props'    => array(
					'post_id' => S::int( 'Post ID of any type.' ),
					'key'     => S::str( 'One meta key to read.' ),
				),
				'required' => array( 'post_id' ),
				'run'      => static function ( $a ) {
					Guard::post_fields( $a['post_id'] );
					return self::read( 'post', $a['post_id'], isset( $a['key'] ) ? $a['key'] : '', current_user_can( 'edit_post', $a['post_id'] ) );
				},
			)
		);

		Registry::add(
			'wp_update_post_meta',
			array(
				'group'    => 'meta',
				'level'    => 'write',
				'title'    => 'Update post meta',
				'desc'     => 'Sets one or more custom fields on a post, page or custom item. Pass meta as key → value; arrays and objects are stored as-is. A null value deletes that key.',
				'props'    => array(
					'post_id' => S::int( 'Post ID of any type.' ),
					'meta'    => S::obj( 'Fields to set, as key → value.' ),
				),
				'required' => array( 'post_id', 'meta' ),
				'track'    => array( 'post', 'update', 'post_id' ),
				'run'      => static function ( $a ) {
					self::require_object( 'post', $a['post_id'] );
					return self::write( 'post', $a['post_id'], (array) $a['meta'] );
				},
			)
		);

		Registry::add(
			'wp_delete_post_meta',
			array(
				'group'       => 'meta',
				'level'       => 'write',
				'title'       => 'Delete post meta',
				'desc'        => 'Removes a custom field from a post. Pass value to remove only rows with that value; omit it to remove the key entirely.',
				'props'       => array(
					'post_id' => S::int( 'Post ID of any type.' ),
					'key'     => S::str( 'Meta key.' ),
					'value'   => S::str( 'Only delete rows with this value.' ),
				),
				'required'    => array( 'post_id', 'key' ),
				'destructive' => true,
				'track'       => array( 'post', 'update', 'post_id' ),
				'run'         => static function ( $a ) {
					self::require_object( 'post', $a['post_id'] );
					return self::remove( 'post', $a['post_id'], $a['key'], isset( $a['value'] ) ? $a['value'] : null );
				},
			)
		);
	}

	public static function require_object( $type, $id ) {
		$exists = array(
			'post' => get_post( $id ),
			'term' => 'term' === $type ? get_term( $id ) : null,
			'user' => 'user' === $type ? get_userdata( $id ) : null,
		);
		if ( empty( $exists[ $type ] ) || is_wp_error( $exists[ $type ] ) ) {
			throw new ToolError( esc_html( sprintf( 'No %s with ID %d.', $type, $id ) ) );
		}
	}

	public static function read( $type, $id, $key, $show_hidden ) {
		if ( '' !== $key ) {
			if ( is_protected_meta( $key, $type ) && ! $show_hidden ) {
				throw new ToolError( 'That field is protected.' );
			}
			$values = get_metadata( $type, $id, $key );
			return array(
				$type . '_id' => (int) $id,
				'key'         => $key,
				'value'       => 1 === count( $values ) ? $values[0] : $values,
				'exists'      => metadata_exists( $type, $id, $key ),
			);
		}
		$meta = array();
		foreach ( (array) get_metadata( $type, $id ) as $name => $values ) {
			if ( is_protected_meta( $name, $type ) && ! $show_hidden ) {
				continue;
			}
			if ( 'user' === $type && preg_match( '/(session_tokens|capabilities|user_level|password|secret)/i', $name ) ) {
				continue;
			}
			$values        = array_map( 'maybe_unserialize', $values );
			$meta[ $name ] = 1 === count( $values ) ? $values[0] : $values;
		}
		return array(
			$type . '_id' => (int) $id,
			'meta'        => $meta,
		);
	}

	public static function write( $type, $id, array $pairs ) {
		if ( ! $pairs ) {
			throw new ToolError( 'Pass at least one field in meta.' );
		}
		$done = array();
		foreach ( $pairs as $key => $value ) {
			$key = (string) $key;
			if ( ! current_user_can( 'edit_' . $type . '_meta', $id, $key ) ) {
				throw new ToolError( esc_html( sprintf( 'You are not allowed to change the field "%s".', $key ) ) );
			}
			if ( null === $value ) {
				delete_metadata( $type, $id, $key );
				$done[ $key ] = 'deleted';
				continue;
			}
			update_metadata( $type, $id, $key, wp_slash( $value ) );
			$done[ $key ] = 'saved';
		}
		return array(
			$type . '_id' => (int) $id,
			'updated'     => $done,
		);
	}

	public static function remove( $type, $id, $key, $value ) {
		if ( ! current_user_can( 'delete_' . $type . '_meta', $id, $key ) ) {
			throw new ToolError( esc_html( sprintf( 'You are not allowed to delete the field "%s".', $key ) ) );
		}
		$deleted = null === $value ? delete_metadata( $type, $id, $key ) : delete_metadata( $type, $id, $key, wp_slash( $value ) );
		return array(
			$type . '_id' => (int) $id,
			'key'         => $key,
			'deleted'     => (bool) $deleted,
		);
	}
}
