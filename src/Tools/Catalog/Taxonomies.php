<?php
/**
 * Category, tag and custom taxonomy term tools.
 *
 * Categories and tags get their own named tools because AIs reach for those names
 * first; they share one implementation with the generic term tools.
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Tools\Guard;
use Octohand\Tools\Registry;
use Octohand\Tools\S;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class Taxonomies {

	public static function register() {
		$fields = array(
			'name'        => S::str( 'Display name.' ),
			'slug'        => S::str( 'URL slug (made from the name when left out).' ),
			'description' => S::str( 'Description.' ),
		);
		$parent = array( 'parent' => S::int( 'Parent term ID (0 for top level). Hierarchical taxonomies only.' ) );
		$list   = array(
			'search'     => S::str( 'Search text.' ),
			'hide_empty' => S::bool( 'Leave out terms with no posts (default false).' ),
		) + S::paging( 100, 100 ) + S::order( array( 'name', 'slug', 'count', 'id', 'term_group' ) );

		foreach ( array(
			'category' => array( 'category', 'Category', 'categories', $fields + $parent ),
			'tag'      => array( 'post_tag', 'Tag', 'tags', $fields ),
		) as $short => $def ) {
			list( $taxonomy, $label, $plural, $props ) = $def;
			$id_arg                                    = $short . '_id';

			Registry::add(
				"wp_list_$plural",
				array(
					'group' => 'taxonomies',
					'title' => "List $plural",
					'desc'  => "Lists post $plural with their IDs, slugs and post counts." . ( 'category' === $taxonomy ? ' Pass parent to list sub-categories.' : '' ),
					'props' => $list + ( 'category' === $taxonomy ? $parent : array() ),
					'run'   => static function ( $a ) use ( $taxonomy, $plural ) {
						return self::listing( $taxonomy, $a, $plural );
					},
				)
			);
			Registry::add(
				"wp_get_$short",
				array(
					'group'    => 'taxonomies',
					'title'    => "Get $short",
					'desc'     => "Gets one $short by ID.",
					'props'    => array( $id_arg => S::int( "$label ID." ) ),
					'required' => array( $id_arg ),
					'run'      => static function ( $a ) use ( $taxonomy, $id_arg ) {
						Guard::term( $a[ $id_arg ], $taxonomy );
						return self::read( $taxonomy, $a[ $id_arg ] );
					},
				)
			);
			Registry::add(
				"wp_create_$short",
				array(
					'group'    => 'taxonomies',
					'level'    => 'write',
					'title'    => "Create $short",
					'desc'     => "Creates a $short. Fails if one with the same name already exists at that level.",
					'props'    => $props,
					'required' => array( 'name' ),
					'track'    => array( 'term', 'create', 'id' ),
					'run'      => static function ( $a ) use ( $taxonomy ) {
						return self::create( $taxonomy, $a );
					},
				)
			);
			Registry::add(
				"wp_update_$short",
				array(
					'group'    => 'taxonomies',
					'level'    => 'write',
					'title'    => "Update $short",
					'desc'     => "Renames a $short or changes its slug or description. Only the fields you pass change.",
					'props'    => array( $id_arg => S::int( "$label ID." ) ) + $props,
					'required' => array( $id_arg ),
					'track'    => array( 'term', 'update', $id_arg ),
					'run'      => static function ( $a ) use ( $taxonomy, $id_arg ) {
						return self::update( $taxonomy, $a[ $id_arg ], $a );
					},
				)
			);
			Registry::add(
				"wp_delete_$short",
				array(
					'group'       => 'taxonomies',
					'level'       => 'write',
					'title'       => "Delete $short",
					'desc'        => "Permanently deletes a $short. Posts keep existing; pass reassign to move posts that would be left without any $short to another one." . ( 'category' === $taxonomy ? ' The default category cannot be deleted.' : '' ),
					'props'       => array(
						$id_arg    => S::int( "$label ID." ),
						'reassign' => S::int( "Move affected posts to this $short ID." ),
					),
					'required'    => array( $id_arg ),
					'destructive' => true,
					'track'       => array( 'term', 'delete', $id_arg ),
					'run'         => static function ( $a ) use ( $taxonomy, $id_arg ) {
						return self::delete( $taxonomy, $a[ $id_arg ], isset( $a['reassign'] ) ? $a['reassign'] : 0 );
					},
				)
			);
		}

		$tax_arg = array( 'taxonomy' => S::str( 'Taxonomy slug, e.g. category, post_tag, product_cat. See wp_get_taxonomies.' ) );

		Registry::add(
			'wp_list_terms',
			array(
				'group'    => 'taxonomies',
				'title'    => 'List terms',
				'desc'     => 'Lists the terms of any taxonomy, such as product categories or custom taxonomies.',
				'props'    => $tax_arg + $list + $parent,
				'required' => array( 'taxonomy' ),
				'run'      => static function ( $a ) {
					return self::listing( $a['taxonomy'], $a, 'terms' );
				},
			)
		);
		Registry::add(
			'wp_get_term',
			array(
				'group'    => 'taxonomies',
				'title'    => 'Get term',
				'desc'     => 'Gets one term of any taxonomy.',
				'props'    => array( 'term_id' => S::int( 'Term ID.' ) ) + $tax_arg,
				'required' => array( 'term_id', 'taxonomy' ),
				'run'      => static function ( $a ) {
					Guard::term( $a['term_id'], $a['taxonomy'] );
					return self::read( $a['taxonomy'], $a['term_id'] );
				},
			)
		);
		Registry::add(
			'wp_create_term',
			array(
				'group'    => 'taxonomies',
				'level'    => 'write',
				'title'    => 'Create term',
				'desc'     => 'Creates a term in any taxonomy.',
				'props'    => $tax_arg + $fields + $parent,
				'required' => array( 'taxonomy', 'name' ),
				'track'    => array( 'term', 'create', 'id' ),
				'run'      => static function ( $a ) {
					return self::create( $a['taxonomy'], $a );
				},
			)
		);
		Registry::add(
			'wp_update_term',
			array(
				'group'    => 'taxonomies',
				'level'    => 'write',
				'title'    => 'Update term',
				'desc'     => 'Changes a term in any taxonomy. Only the fields you pass change.',
				'props'    => array( 'term_id' => S::int( 'Term ID.' ) ) + $tax_arg + $fields + $parent,
				'required' => array( 'term_id', 'taxonomy' ),
				'track'    => array( 'term', 'update', 'term_id' ),
				'run'      => static function ( $a ) {
					return self::update( $a['taxonomy'], $a['term_id'], $a );
				},
			)
		);
		Registry::add(
			'wp_delete_term',
			array(
				'group'       => 'taxonomies',
				'level'       => 'write',
				'title'       => 'Delete term',
				'desc'        => 'Permanently deletes a term from any taxonomy.',
				'props'       => array( 'term_id' => S::int( 'Term ID.' ) ) + $tax_arg,
				'required'    => array( 'term_id', 'taxonomy' ),
				'destructive' => true,
				'track'       => array( 'term', 'delete', 'term_id' ),
				'run'         => static function ( $a ) {
					return self::delete( $a['taxonomy'], $a['term_id'], 0 );
				},
			)
		);
		Registry::add(
			'wp_count_terms',
			array(
				'group'    => 'taxonomies',
				'title'    => 'Count terms',
				'desc'     => 'Counts the terms in a taxonomy, including empty ones.',
				'props'    => $tax_arg,
				'required' => array( 'taxonomy' ),
				'run'      => static function ( $a ) {
					self::taxonomy( $a['taxonomy'] );
					return array(
						'taxonomy' => $a['taxonomy'],
						'count'    => (int) wp_count_terms(
							array(
								'taxonomy'   => $a['taxonomy'],
								'hide_empty' => false,
							)
						),
					);
				},
			)
		);

		$term_id = array( 'term_id' => S::int( 'Term ID.' ) );
		Registry::add(
			'wp_get_term_meta',
			array(
				'group'    => 'taxonomies',
				'title'    => 'Get term meta',
				'desc'     => 'Reads custom fields of a term. Pass key for one field, or omit it for all.',
				'props'    => $term_id + array( 'key' => S::str( 'One meta key.' ) ),
				'required' => array( 'term_id' ),
				'run'      => static function ( $a ) {
					Guard::term( $a['term_id'] );
					return Meta::read( 'term', $a['term_id'], isset( $a['key'] ) ? $a['key'] : '', current_user_can( 'edit_term', $a['term_id'] ) );
				},
			)
		);
		Registry::add(
			'wp_update_term_meta',
			array(
				'group'    => 'taxonomies',
				'level'    => 'write',
				'title'    => 'Update term meta',
				'desc'     => 'Sets one custom field on a term.',
				'props'    => $term_id + array(
					'key'   => S::str( 'Meta key.' ),
					'value' => S::str( 'Value to store.' ),
				),
				'required' => array( 'term_id', 'key', 'value' ),
				'track'    => array( 'term', 'update', 'term_id' ),
				'run'      => static function ( $a ) {
					Meta::require_object( 'term', $a['term_id'] );
					return Meta::write( 'term', $a['term_id'], array( $a['key'] => $a['value'] ) );
				},
			)
		);
		Registry::add(
			'wp_delete_term_meta',
			array(
				'group'       => 'taxonomies',
				'level'       => 'write',
				'title'       => 'Delete term meta',
				'desc'        => 'Removes a custom field from a term. Pass value to remove only matching rows.',
				'props'       => $term_id + array(
					'key'   => S::str( 'Meta key.' ),
					'value' => S::str( 'Only delete rows with this value.' ),
				),
				'required'    => array( 'term_id', 'key' ),
				'destructive' => true,
				'track'       => array( 'term', 'update', 'term_id' ),
				'run'         => static function ( $a ) {
					Meta::require_object( 'term', $a['term_id'] );
					return Meta::remove( 'term', $a['term_id'], $a['key'], isset( $a['value'] ) ? $a['value'] : null );
				},
			)
		);
	}

	private static function taxonomy( $name ) {
		$taxonomy = get_taxonomy( $name );
		if ( ! $taxonomy ) {
			throw new ToolError( esc_html( sprintf( 'There is no taxonomy "%s". Call wp_get_taxonomies to see the available ones.', $name ) ) );
		}
		return $taxonomy;
	}

	public static function shape( $term ) {
		return array(
			'id'          => (int) $term->term_id,
			'name'        => $term->name,
			'slug'        => $term->slug,
			'taxonomy'    => $term->taxonomy,
			'description' => $term->description,
			'parent'      => (int) $term->parent,
			'count'       => (int) $term->count,
			'link'        => get_term_link( $term ),
		);
	}

	private static function listing( $taxonomy, array $a, $key ) {
		$tax = self::taxonomy( $taxonomy );
		if ( ! $tax->public && ! current_user_can( $tax->cap->manage_terms ) ) {
			throw new ToolError( 'You are not allowed to view this taxonomy.' );
		}
		$per_page = isset( $a['per_page'] ) ? (int) $a['per_page'] : 100;
		$page     = isset( $a['page'] ) ? (int) $a['page'] : 1;
		$query    = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => ! empty( $a['hide_empty'] ),
			'search'     => isset( $a['search'] ) ? $a['search'] : '',
			'orderby'    => isset( $a['orderby'] ) ? $a['orderby'] : 'name',
			'order'      => isset( $a['order'] ) ? strtoupper( $a['order'] ) : 'ASC',
		);
		if ( isset( $a['parent'] ) ) {
			$query['parent'] = (int) $a['parent'];
		}
		$total = (int) wp_count_terms( $query );
		$terms = get_terms( $query + array( 'number' => $per_page, 'offset' => ( $page - 1 ) * $per_page ) );
		if ( is_wp_error( $terms ) ) {
			throw ToolError::from_wp_error( $terms ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- tool errors are sent as JSON, not HTML; messages are escaped where they are created.
		}
		return array(
			$key          => array_map( array( __CLASS__, 'shape' ), $terms ),
			'total'       => $total,
			'total_pages' => (int) ceil( $total / max( 1, $per_page ) ),
			'page'        => $page,
			'per_page'    => $per_page,
		);
	}

	private static function read( $taxonomy, $id ) {
		self::taxonomy( $taxonomy );
		$term = get_term( (int) $id, $taxonomy );
		if ( ! $term || is_wp_error( $term ) ) {
			throw new ToolError( esc_html( sprintf( 'No term with ID %d in "%s".', $id, $taxonomy ) ) );
		}
		return self::shape( $term );
	}

	private static function args( array $a ) {
		$args = array();
		foreach ( array( 'name', 'slug', 'description' ) as $key ) {
			if ( isset( $a[ $key ] ) && '' !== $a[ $key ] ) {
				$args[ $key ] = $a[ $key ];
			}
		}
		if ( isset( $a['parent'] ) ) {
			$args['parent'] = (int) $a['parent'];
		}
		return $args;
	}

	private static function create( $taxonomy, array $a ) {
		$tax = self::taxonomy( $taxonomy );
		if ( ! current_user_can( $tax->cap->edit_terms ) ) {
			throw new ToolError( 'You are not allowed to add terms to this taxonomy.' );
		}
		$result = wp_insert_term( wp_slash( $a['name'] ), $taxonomy, wp_slash( self::args( $a ) ) );
		if ( is_wp_error( $result ) ) {
			throw ToolError::from_wp_error( $result ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- tool errors are sent as JSON, not HTML; messages are escaped where they are created.
		}
		return self::read( $taxonomy, $result['term_id'] );
	}

	private static function update( $taxonomy, $id, array $a ) {
		self::read( $taxonomy, $id );
		if ( ! current_user_can( 'edit_term', (int) $id ) ) {
			throw new ToolError( 'You are not allowed to edit this term.' );
		}
		$args = self::args( $a );
		if ( ! $args ) {
			throw new ToolError( 'Nothing to update: pass name, slug, description or parent.' );
		}
		$result = wp_update_term( (int) $id, $taxonomy, wp_slash( $args ) );
		if ( is_wp_error( $result ) ) {
			throw ToolError::from_wp_error( $result ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- tool errors are sent as JSON, not HTML; messages are escaped where they are created.
		}
		return self::read( $taxonomy, $id );
	}

	private static function delete( $taxonomy, $id, $reassign ) {
		$term = self::read( $taxonomy, $id );
		if ( ! current_user_can( 'delete_term', (int) $id ) ) {
			throw new ToolError( 'You are not allowed to delete this term.' );
		}
		$args = array();
		if ( $reassign ) {
			self::read( $taxonomy, $reassign );
			$args = array(
				'default'       => (int) $reassign,
				'force_default' => true,
			);
		}
		$result = wp_delete_term( (int) $id, $taxonomy, $args );
		if ( is_wp_error( $result ) ) {
			throw ToolError::from_wp_error( $result ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- tool errors are sent as JSON, not HTML; messages are escaped where they are created.
		}
		if ( ! $result ) {
			throw new ToolError( 'WordPress refused to delete this term. The default category cannot be deleted.' );
		}
		return array(
			'deleted' => true,
			'id'      => (int) $id,
			'name'    => $term['name'],
		);
	}
}
