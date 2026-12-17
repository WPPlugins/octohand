<?php
/**
 * Blog post tools.
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Tools\Registry;
use Octohand\Tools\Rest;
use Octohand\Tools\S;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class Posts {

	const ROUTE = '/wp/v2/posts';

	public static function register() {
		$post_props = Common::post_props();

		Registry::add(
			'wp_list_posts',
			array(
				'group' => 'posts',
				'title' => 'List posts',
				'desc'  => 'Lists blog posts, newest first, with paging totals. Filter by status, search text, categories, tags, author or date range. Returns summaries; use wp_get_post for the full content.',
				'props' => Common::listing_props(
					array_merge(
						array(
							'categories'     => S::ints( 'Only posts in these category IDs.' ),
							'tags'           => S::ints( 'Only posts with these tag IDs.' ),
							'author'         => S::int( 'Only posts by this user ID.' ),
							'author_exclude' => S::ints( 'Leave out posts by these user IDs.' ),
						),
						S::dates(),
						S::order( array( 'date', 'id', 'title', 'slug', 'modified', 'author' ) )
					)
				),
				'run'   => static function ( $a ) {
					return Common::listing( self::ROUTE, $a, array( 'status', 'search', 'per_page', 'page', 'categories', 'tags', 'author', 'author_exclude', 'after', 'before', 'orderby', 'order' ), 'posts' );
				},
			)
		);

		Registry::add(
			'wp_get_post',
			array(
				'group'    => 'posts',
				'title'    => 'Get post',
				'desc'     => 'Gets one post with its raw content (HTML or block markup), excerpt, categories, tags, featured image ID and registered meta.',
				'props'    => array( 'post_id' => S::int( 'Post ID.' ) ),
				'required' => array( 'post_id' ),
				'run'      => static function ( $a ) {
					return Common::read( self::ROUTE, $a['post_id'] );
				},
			)
		);

		Registry::add(
			'wp_create_post',
			array(
				'group'    => 'posts',
				'level'    => 'write',
				'title'    => 'Create post',
				'desc'     => 'Creates a blog post. It is saved as a draft unless you pass another status. Returns the new ID and link.',
				'props'    => $post_props,
				'required' => array( 'title' ),
				'draft'    => true,
				'track'    => array( 'post', 'create', 'id' ),
				'run'      => static function ( $a ) use ( $post_props ) {
					$fields = Common::fields( $a, $post_props );
					$fields += array( 'status' => 'draft' );
					return Common::create( self::ROUTE, $fields );
				},
			)
		);

		Registry::add(
			'wp_update_post',
			array(
				'group'    => 'posts',
				'level'    => 'write',
				'title'    => 'Update post',
				'no_publish' => true,
				'desc'     => 'Changes only the fields you pass. Empty strings are ignored so nothing is blanked by accident. To trash a post use wp_delete_post; for small text edits in a long post, wp_replace_in_post is cheaper.',
				'props'    => array( 'post_id' => S::int( 'Post ID.' ) ) + $post_props,
				'required' => array( 'post_id' ),
				'track'    => array( 'post', 'update', 'post_id' ),
				'run'      => static function ( $a ) use ( $post_props ) {
					return Common::update( self::ROUTE, $a['post_id'], Common::fields( $a, $post_props ) );
				},
			)
		);

		Registry::add(
			'wp_delete_post',
			array(
				'group'       => 'posts',
				'level'       => 'write',
				'title'       => 'Delete post',
				'desc'        => 'Moves a post to the trash. With force=true it is deleted permanently, along with its revisions and meta.',
				'props'       => array(
					'post_id' => S::int( 'Post ID.' ),
					'force'   => S::bool( 'Delete permanently instead of trashing (default false).' ),
				),
				'required'    => array( 'post_id' ),
				'destructive' => true,
				'track'       => array( 'post', 'delete', 'post_id' ),
				'run'         => static function ( $a ) {
					return Common::delete( self::ROUTE, $a['post_id'], ! empty( $a['force'] ) );
				},
			)
		);

		Registry::add(
			'wp_count_posts',
			array(
				'group' => 'posts',
				'title' => 'Count posts by status',
				'desc'  => 'Returns how many items of a post type exist in each status (publish, draft, pending, future, private, trash).',
				'props' => array( 'post_type' => S::str( 'Post type slug (default "post").' ) ),
				'cap'   => 'edit_posts',
				'run'   => static function ( $a ) {
					$type = isset( $a['post_type'] ) ? $a['post_type'] : 'post';
					if ( ! post_type_exists( $type ) ) {
						throw new ToolError( esc_html( sprintf( 'There is no post type "%s".', $type ) ) );
					}
					return array(
						'post_type' => $type,
						'counts'    => array_map( 'intval', (array) wp_count_posts( $type ) ),
					);
				},
			)
		);

		Registry::add(
			'wp_search_posts',
			array(
				'group'    => 'posts',
				'title'    => 'Search content',
				'desc'     => 'Searches published content across all public post types (or one, via subtype). Set snippet=true to get a short text extract around the first match.',
				'props'    => array(
					'query'          => S::str( 'Words to search for.' ),
					'subtype'        => S::str( 'Limit to one post type slug, e.g. "post" or "page".' ),
					'snippet'        => S::bool( 'Include a text extract around the match.' ),
					'snippet_length' => S::int( 'Extract length in characters (default 200).', 20, 1000 ),
				) + S::paging(),
				'required' => array( 'query' ),
				'run'      => static function ( $a ) {
					return self::search( $a, 'post' );
				},
			)
		);

		Registry::add(
			'wp_search',
			array(
				'group'    => 'posts',
				'title'    => 'Search everything',
				'desc'     => 'Searches posts, terms (categories, tags) or post formats. type chooses what to search; subtype narrows it (e.g. "category").',
				'props'    => array(
					'query'          => S::str( 'Words to search for.' ),
					'type'           => S::str( 'What to search (default post).', array( 'post', 'term', 'post-format' ) ),
					'subtype'        => S::str( 'Post type or taxonomy slug to narrow the search.' ),
					'snippet'        => S::bool( 'For posts, include a text extract around the match.' ),
					'snippet_length' => S::int( 'Extract length in characters (default 200).', 20, 1000 ),
				) + S::paging(),
				'required' => array( 'query' ),
				'run'      => static function ( $a ) {
					return self::search( $a, isset( $a['type'] ) ? $a['type'] : 'post' );
				},
			)
		);

		Registry::add(
			'wp_get_post_full',
			array(
				'group'    => 'posts',
				'title'    => 'Get post with everything',
				'desc'     => 'One call for a complete picture of any post, page or custom item: fields, all meta, terms grouped by taxonomy, featured image and author. Use include/exclude to trim it (exclude ["content"] skips a long body).',
				'props'    => array(
					'id'      => S::int( 'Post ID of any type.' ),
					'include' => S::strs( 'Only these parts: meta, terms, thumbnail, author.' ),
					'exclude' => S::strs( 'Leave out these top-level fields, e.g. content.' ),
				),
				'required' => array( 'id' ),
				'run'      => array( __CLASS__, 'full' ),
			)
		);

		Registry::add(
			'wp_replace_in_post',
			array(
				'group'    => 'posts',
				'level'    => 'write',
				'title'    => 'Find and replace in a post',
				'desc'     => 'Replaces text inside one field of a post, page or custom item without resending the whole body. Plain text by default; set regex=true for a PCRE pattern (without delimiters). Creates a revision like any edit.',
				'props'    => array(
					'id'               => S::int( 'Post ID of any type.' ),
					'field'            => S::str( 'Field to edit (default content).', array( 'content', 'excerpt', 'title' ) ),
					'search'           => S::str( 'Text or pattern to find.' ),
					'replace'          => S::str( 'Replacement. With regex, $1 refers to groups.' ),
					'regex'            => S::bool( 'Treat search as a regular expression.' ),
					'max_replacements' => S::int( 'Stop after this many (default: all).', 1 ),
				),
				'required' => array( 'id', 'search', 'replace' ),
				'track'    => array( 'post', 'update', 'id' ),
				'run'      => array( __CLASS__, 'replace' ),
			)
		);

		Registry::add(
			'wp_add_post_terms',
			array(
				'group'    => 'posts',
				'level'    => 'write',
				'title'    => 'Add terms to a post',
				'desc'     => 'Attaches categories, tags or custom-taxonomy terms to any post. Terms can be IDs or slugs; missing slugs are created for non-hierarchical taxonomies. append=false replaces the current set.',
				'props'    => array(
					'post_id'  => S::int( 'Post ID.' ),
					'taxonomy' => S::str( 'Taxonomy slug, e.g. category, post_tag, product_cat.' ),
					'terms'    => S::strs( 'Term IDs or slugs.' ),
					'append'   => S::bool( 'Add to existing terms (default true) instead of replacing them.' ),
				),
				'required' => array( 'post_id', 'taxonomy', 'terms' ),
				'track'    => array( 'post', 'update', 'post_id' ),
				'run'      => array( __CLASS__, 'add_terms' ),
			)
		);
	}

	public static function search( array $a, $type ) {
		$params = array(
			'search'   => $a['query'],
			'type'     => $type,
			'per_page' => isset( $a['per_page'] ) ? $a['per_page'] : 10,
			'page'     => isset( $a['page'] ) ? $a['page'] : 1,
		);
		if ( ! empty( $a['subtype'] ) ) {
			$params['subtype'] = $a['subtype'];
		}
		$with_snippet = ! empty( $a['snippet'] ) && 'post' === $type;
		$length       = isset( $a['snippet_length'] ) ? (int) $a['snippet_length'] : 200;

		$result = Rest::listing(
			'/wp/v2/search',
			$params,
			'results',
			static function ( $r ) use ( $with_snippet, $length, $a ) {
				$item = array(
					'id'      => (int) $r['id'],
					'title'   => html_entity_decode( (string) $r['title'], ENT_QUOTES, 'UTF-8' ),
					'url'     => $r['url'],
					'type'    => $r['type'],
					'subtype' => isset( $r['subtype'] ) ? $r['subtype'] : '',
				);
				if ( $with_snippet ) {
					$item['snippet'] = self::snippet( (int) $r['id'], $a['query'], $length );
				}
				return $item;
			}
		);
		$result['query'] = $a['query'];
		return $result;
	}

	private static function snippet( $post_id, $query, $length ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}
		$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) ) );
		$pos  = false;
		foreach ( array_merge( array( $query ), preg_split( '/\s+/', $query ) ) as $needle ) {
			if ( '' !== $needle && false !== ( $pos = mb_stripos( $text, $needle ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
				break;
			}
		}
		$start = false === $pos ? 0 : max( 0, $pos - (int) ( $length / 3 ) );
		$cut   = mb_substr( $text, $start, $length );
		return ( $start > 0 ? '…' : '' ) . $cut . ( mb_strlen( $text ) > $start + $length ? '…' : '' );
	}

	public static function full( array $a ) {
		$post = get_post( $a['id'] );
		if ( ! $post ) {
			throw new ToolError( 'No post with that ID.' );
		}
		if ( ! current_user_can( 'read_post', $post->ID ) ) {
			throw new ToolError( 'You are not allowed to read this item.' );
		}
		$can_edit = current_user_can( 'edit_post', $post->ID );
		$parts    = ! empty( $a['include'] ) ? $a['include'] : array( 'meta', 'terms', 'thumbnail', 'author' );
		$exclude  = ! empty( $a['exclude'] ) ? $a['exclude'] : array();

		$out = array(
			'id'       => $post->ID,
			'type'     => $post->post_type,
			'title'    => $post->post_title,
			'content'  => $can_edit ? $post->post_content : apply_filters( 'the_content', $post->post_content ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
			'excerpt'  => $post->post_excerpt,
			'status'   => $post->post_status,
			'slug'     => $post->post_name,
			'date'     => $post->post_date,
			'modified' => $post->post_modified,
			'parent'   => $post->post_parent,
			'link'     => get_permalink( $post ),
		);

		// Password-protected content is only returned to users who can edit the item,
		// the same rule core's REST API applies when no password is supplied.
		if ( '' !== $post->post_password && ! $can_edit ) {
			$out['content']            = '';
			$out['excerpt']            = '';
			$out['password_protected'] = true;
			$parts                     = array_diff( $parts, array( 'meta' ) );
		}

		if ( in_array( 'meta', $parts, true ) ) {
			$meta = array();
			$keys = 0;
			foreach ( get_post_meta( $post->ID ) as $key => $values ) {
				if ( ( is_protected_meta( $key, 'post' ) && ! $can_edit ) || ++$keys > 200 ) {
					continue;
				}
				$values       = array_map( 'maybe_unserialize', $values );
				$meta[ $key ] = 1 === count( $values ) ? $values[0] : $values;
			}
			$out['meta'] = $meta;
		}
		if ( in_array( 'terms', $parts, true ) ) {
			$out['terms'] = array();
			foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
				$terms = wp_get_object_terms( $post->ID, $taxonomy, array( 'number' => 100 ) );
				if ( ! is_wp_error( $terms ) && $terms ) {
					$out['terms'][ $taxonomy ] = array_map(
						static function ( $t ) {
							return array(
								'id'   => $t->term_id,
								'name' => $t->name,
								'slug' => $t->slug,
							);
						},
						$terms
					);
				}
			}
		}
		if ( in_array( 'thumbnail', $parts, true ) ) {
			$thumb            = get_post_thumbnail_id( $post );
			$out['thumbnail'] = $thumb ? array(
				'id'  => $thumb,
				'url' => wp_get_attachment_url( $thumb ),
				'alt' => get_post_meta( $thumb, '_wp_attachment_image_alt', true ),
			) : null;
		}
		if ( in_array( 'author', $parts, true ) ) {
			$user          = get_userdata( (int) $post->post_author );
			$out['author'] = $user ? array(
				'id'   => $user->ID,
				'name' => $user->display_name,
				'slug' => $user->user_nicename,
			) : null;
		}
		foreach ( $exclude as $field ) {
			unset( $out[ $field ] );
		}
		return $out;
	}

	public static function replace( array $a ) {
		$post = get_post( $a['id'] );
		if ( ! $post ) {
			throw new ToolError( 'No post with that ID.' );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			throw new ToolError( 'You are not allowed to edit this item.' );
		}
		$field   = isset( $a['field'] ) ? $a['field'] : 'content';
		$column  = 'post_' . $field;
		$subject = (string) $post->$column;
		$limit   = isset( $a['max_replacements'] ) ? (int) $a['max_replacements'] : -1;

		if ( strlen( $subject ) > 2 * MB_IN_BYTES ) {
			throw new ToolError( 'This field is over 2 MB; update it with wp_update_post instead.' );
		}

		if ( ! empty( $a['regex'] ) ) {
			if ( strlen( $a['search'] ) > 1000 ) {
				throw new ToolError( 'The pattern is too long (1000 characters maximum).' );
			}
			$pattern = '~' . str_replace( '~', '\~', $a['search'] ) . '~u';
			$result  = @preg_replace( $pattern, $a['replace'], $subject, $limit, $count ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- an invalid pattern is reported below.
			if ( null === $result ) {
				throw new ToolError( 'The regular expression is invalid or took too long to run.' );
			}
		} else {
			$count  = 0;
			$result = $subject;
			$offset = 0;
			while ( ( $limit < 0 || $count < $limit ) && '' !== $a['search'] && false !== ( $pos = strpos( $result, $a['search'], $offset ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
				$result = substr_replace( $result, $a['replace'], $pos, strlen( $a['search'] ) );
				$offset = $pos + strlen( $a['replace'] );
				++$count;
			}
		}

		if ( $count > 0 ) {
			Rest::post( Rest::route_for( $post->post_type ) . '/' . $post->ID, array( $field => $result ) );
		}
		return array(
			'id'                    => $post->ID,
			'field'                 => $field,
			'replacements'          => $count,
			'content_length_before' => strlen( $subject ),
			'content_length_after'  => strlen( $result ),
		);
	}

	public static function add_terms( array $a ) {
		$post = get_post( $a['post_id'] );
		if ( ! $post ) {
			throw new ToolError( 'No post with that ID.' );
		}
		$taxonomy = get_taxonomy( $a['taxonomy'] );
		if ( ! $taxonomy ) {
			throw new ToolError( esc_html( sprintf( 'There is no taxonomy "%s".', $a['taxonomy'] ) ) );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) || ! current_user_can( $taxonomy->cap->assign_terms ) ) {
			throw new ToolError( 'You are not allowed to change the terms on this item.' );
		}
		if ( ! is_object_in_taxonomy( $post->post_type, $taxonomy->name ) ) {
			throw new ToolError( esc_html( sprintf( 'The taxonomy "%1$s" is not used by %2$s items.', $taxonomy->name, $post->post_type ) ) );
		}
		$terms = array_map(
			static function ( $t ) {
				return is_numeric( $t ) ? (int) $t : (string) $t;
			},
			(array) $a['terms']
		);
		$append = ! isset( $a['append'] ) || $a['append'];
		$ids    = wp_set_object_terms( $post->ID, $terms, $taxonomy->name, $append );
		if ( is_wp_error( $ids ) ) {
			throw ToolError::from_wp_error( $ids ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- tool errors are sent as JSON, not HTML; messages are escaped where they are created.
		}
		$now = wp_get_object_terms( $post->ID, $taxonomy->name );
		return array(
			'post_id'  => $post->ID,
			'taxonomy' => $taxonomy->name,
			'appended' => $append,
			'terms'    => is_wp_error( $now ) ? array() : array_map(
				static function ( $t ) {
					return array(
						'id'   => $t->term_id,
						'name' => $t->name,
						'slug' => $t->slug,
					);
				},
				$now
			),
		);
	}
}
