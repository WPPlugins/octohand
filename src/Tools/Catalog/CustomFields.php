<?php
/**
 * Advanced Custom Fields (and Secure Custom Fields) tools.
 *
 * Uses ACF's own PHP API, so fields work whether or not their group is exposed to the
 * REST API, and values are formatted the way ACF stores them.
 *
 * No part of ACF is bundled with this plugin. Every acf_* / get_fields / update_field
 * call below is a global function provided by the separately installed ACF (or SCF)
 * plugin, and these tools are only registered when that plugin is active.
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Tools\Guard;
use Octohand\Tools\Registry;
use Octohand\Tools\S;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class CustomFields {

	public static function active() {
		return function_exists( 'acf_get_field_groups' ) && function_exists( 'update_field' );
	}

	private static function add( $name, array $spec ) {
		Registry::add(
			$name,
			$spec + array(
				'group' => 'acf',
				'when'  => array( __CLASS__, 'active' ),
			)
		);
	}

	public static function register() {
		$fields = S::obj( 'Field names (or field keys like field_abc123) → values. Repeaters take an array of rows; relationship and image fields take IDs.' );
		$raw    = S::bool( 'Return stored values (IDs) instead of formatted ones (URLs, objects). Default false.' );

		self::add(
			'wp_acf_list_field_groups',
			array(
				'title' => 'List ACF field groups',
				'desc'  => 'Lists ACF field groups with their fields (name, key, label, type) and where each group appears. Call this first to learn the field names.',
				'cap'   => 'edit_posts',
				'run'   => static function () {
					$out = array();
					foreach ( \acf_get_field_groups() as $group ) {
						$out[] = array(
							'key'      => $group['key'],
							'title'    => $group['title'],
							'active'   => (bool) $group['active'],
							'location' => $group['location'],
							'fields'   => array_map( array( __CLASS__, 'describe' ), (array) \acf_get_fields( $group ) ),
						);
					}
					return array( 'field_groups' => $out );
				},
			)
		);

		self::add(
			'wp_acf_get_fields',
			array(
				'title'    => 'Get ACF fields of a post',
				'desc'     => 'Reads all ACF field values of a post, page or custom item, keyed by field name.',
				'props'    => array(
					'post_id' => S::int( 'Post ID of any type.' ),
					'raw'     => $raw,
				),
				'required' => array( 'post_id' ),
				'run'      => static function ( $a ) {
					Guard::post_fields( $a['post_id'] );
					return self::read( (int) $a['post_id'], empty( $a['raw'] ), 'post_id', $a['post_id'] );
				},
			)
		);

		self::add(
			'wp_acf_update_fields',
			array(
				'level'    => 'write',
				'title'    => 'Update ACF fields of a post',
				'desc'     => 'Sets ACF field values on a post, page or custom item. Only the fields you pass change.',
				'props'    => array(
					'post_id' => S::int( 'Post ID of any type.' ),
					'fields'  => $fields,
				),
				'required' => array( 'post_id', 'fields' ),
				'track'    => array( 'post', 'update', 'post_id' ),
				'run'      => static function ( $a ) {
					if ( ! get_post( $a['post_id'] ) || ! current_user_can( 'edit_post', $a['post_id'] ) ) {
						throw new ToolError( 'No post with that ID, or you cannot edit it.' );
					}
					return self::write( (int) $a['post_id'], (array) $a['fields'], 'post_id', $a['post_id'] );
				},
			)
		);

		$term = array(
			'term_id'  => S::int( 'Term ID.' ),
			'taxonomy' => S::str( 'Taxonomy slug, e.g. category.' ),
		);
		self::add(
			'wp_acf_get_term_fields',
			array(
				'title'    => 'Get ACF fields of a term',
				'desc'     => 'Reads the ACF field values attached to a category, tag or custom taxonomy term.',
				'props'    => $term + array( 'raw' => $raw ),
				'required' => array( 'term_id', 'taxonomy' ),
				'run'      => static function ( $a ) {
					self::term( $a );
					return self::read( $a['taxonomy'] . '_' . (int) $a['term_id'], empty( $a['raw'] ), 'term_id', $a['term_id'] );
				},
			)
		);
		self::add(
			'wp_acf_update_term_fields',
			array(
				'level'    => 'write',
				'title'    => 'Update ACF fields of a term',
				'desc'     => 'Sets ACF field values on a taxonomy term.',
				'props'    => $term + array( 'fields' => $fields ),
				'required' => array( 'term_id', 'taxonomy', 'fields' ),
				'track'    => array( 'term', 'update', 'term_id' ),
				'run'      => static function ( $a ) {
					self::term( $a );
					if ( ! current_user_can( 'edit_term', (int) $a['term_id'] ) ) {
						throw new ToolError( 'You cannot edit this term.' );
					}
					return self::write( $a['taxonomy'] . '_' . (int) $a['term_id'], (array) $a['fields'], 'term_id', $a['term_id'] );
				},
			)
		);

	}

	public static function describe( $field ) {
		$out = array(
			'name'  => $field['name'],
			'key'   => $field['key'],
			'label' => $field['label'],
			'type'  => $field['type'],
		);
		if ( ! empty( $field['choices'] ) ) {
			$out['choices'] = $field['choices'];
		}
		if ( ! empty( $field['sub_fields'] ) ) {
			$out['sub_fields'] = array_map( array( __CLASS__, 'describe' ), $field['sub_fields'] );
		}
		if ( ! empty( $field['required'] ) ) {
			$out['required'] = true;
		}
		return $out;
	}

	private static function term( array $a ) {
		Guard::term( $a['term_id'], $a['taxonomy'] );
	}

	private static function read( $acf_id, $formatted, $id_key, $id ) {
		$values = \get_fields( $acf_id, $formatted );
		return array(
			$id_key  => (int) $id,
			'fields' => $values ? $values : new \stdClass(),
		);
	}

	private static function write( $acf_id, array $fields, $id_key, $id ) {
		if ( ! $fields ) {
			throw new ToolError( 'Pass at least one field.' );
		}
		$saved  = array();
		$failed = array();
		foreach ( $fields as $name => $value ) {
			$field = \acf_get_field( $name );
			if ( ! $field ) {
				// A field name only resolves once it is tied to the object; look it up in the groups.
				foreach ( \acf_get_field_groups() as $group ) {
					foreach ( (array) \acf_get_fields( $group ) as $candidate ) {
						if ( $candidate['name'] === $name ) {
							$field = $candidate;
							break 2;
						}
					}
				}
			}
			if ( ! $field ) {
				$failed[ $name ] = 'No ACF field with this name or key.';
				continue;
			}
			// update_field() also returns false when the value was already the same, so its
			// result says nothing about success; an unknown field was caught above.
			\update_field( $field['key'], $value, $acf_id );
			$saved[] = $name;
		}
		$out = array(
			$id_key => (int) $id,
			'saved' => $saved,
		);
		if ( $failed ) {
			$out['failed'] = $failed;
		}
		if ( ! $saved ) {
			throw new ToolError( 'No fields were saved.', array( 'failed' => $failed ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped; the other argument is an error code or data array, and nothing here is printed as HTML.
		}
		return $out;
	}
}
