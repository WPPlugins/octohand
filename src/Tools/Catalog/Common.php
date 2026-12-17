<?php
/**
 * Shared building blocks for post-like tools (posts, pages, custom types, blocks).
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Tools\Rest;
use Octohand\Tools\S;
use Octohand\Tools\Shape;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class Common {

	/** "edit" context returns raw content, but only users who can edit get it. */
	public static function context( $post_type = 'post' ) {
		$object = get_post_type_object( $post_type );
		$cap    = $object ? $object->cap->edit_posts : 'edit_posts';
		return current_user_can( $cap ) ? 'edit' : 'view';
	}

	public static function listing( $route, array $args, array $allowed, $key ) {
		$params            = Rest::pick( $args, $allowed );
		$params['context'] = self::context( Rest::type_for( basename( $route ) ) );
		if ( ! isset( $params['per_page'] ) ) {
			$params['per_page'] = 10;
		}
		return Rest::listing( $route, $params, $key, array( Shape::class, 'post_summary' ) );
	}

	public static function read( $route, $id ) {
		return Shape::post_full( Rest::get( $route . '/' . (int) $id, array( 'context' => self::context( Rest::type_for( basename( $route ) ) ) ) ) );
	}

	public static function create( $route, array $fields ) {
		$p = Rest::post( $route, $fields );
		return array(
			'id'     => (int) $p['id'],
			'title'  => Rest::text( isset( $p['title'] ) ? $p['title'] : '' ),
			'status' => isset( $p['status'] ) ? $p['status'] : '',
			'link'   => isset( $p['link'] ) ? $p['link'] : '',
			'date'   => isset( $p['date'] ) ? $p['date'] : '',
		);
	}

	public static function update( $route, $id, array $fields ) {
		if ( ! $fields ) {
			throw new ToolError( 'Nothing to update: pass at least one field to change.' );
		}
		$p = Rest::post( $route . '/' . (int) $id, $fields );
		return array(
			'id'       => (int) $p['id'],
			'title'    => Rest::text( isset( $p['title'] ) ? $p['title'] : '' ),
			'status'   => isset( $p['status'] ) ? $p['status'] : '',
			'modified' => isset( $p['modified'] ) ? $p['modified'] : '',
			'link'     => isset( $p['link'] ) ? $p['link'] : '',
		);
	}

	public static function delete( $route, $id, $force ) {
		$result = Rest::delete( $route . '/' . (int) $id, array( 'force' => (bool) $force ) );
		$item   = isset( $result['previous'] ) ? $result['previous'] : $result;
		return array(
			'id'      => (int) $id,
			'title'   => Rest::text( isset( $item['title'] ) ? $item['title'] : '' ),
			'deleted' => true,
			'trashed' => ! $force,
		);
	}

	/** Properties shared by create and update tools for posts and pages. */
	public static function post_props( $for_page = false ) {
		$props = array(
			'title'          => S::str( 'Title.' ),
			'content'        => S::str( 'Body as HTML or Gutenberg block markup.' ),
			'status'         => S::str( 'Publication status. Use "future" together with date to schedule.', array( 'publish', 'draft', 'pending', 'private', 'future' ) ),
			'date'           => S::str( 'Publish date in the site timezone, ISO 8601 (e.g. 2026-06-01T09:00:00).' ),
			'excerpt'        => S::str( 'Excerpt.' ),
			'slug'           => S::str( 'URL slug.' ),
			'author'         => S::int( 'Author user ID.' ),
			'featured_media' => S::int( 'Attachment ID of the featured image (0 to remove).' ),
			'template'       => S::str( 'Theme template slug.' ),
			'comment_status' => S::str( 'Whether comments are open.', array( 'open', 'closed' ) ),
			'ping_status'    => S::str( 'Whether pingbacks are open.', array( 'open', 'closed' ) ),
			'password'       => S::str( 'Password to protect the content. Empty string removes it.' ),
			'meta'           => S::obj( 'Registered meta fields to set, as key → value.' ),
		);
		if ( $for_page ) {
			$props['parent']     = S::int( 'Parent page ID (0 for top level).' );
			$props['menu_order'] = S::int( 'Order among sibling pages.' );
		} else {
			$props['categories'] = S::ints( 'Category IDs. Replaces the current categories.' );
			$props['tags']       = S::ints( 'Tag IDs. Replaces the current tags.' );
			$props['format']     = S::str( 'Post format.', array( 'standard', 'aside', 'chat', 'gallery', 'link', 'image', 'quote', 'status', 'video', 'audio' ) );
			$props['sticky']     = S::bool( 'Pin to the top of the blog.' );
		}
		return $props;
	}

	/** Fields that accept an empty string on purpose (clearing them is meaningful). */
	public static function fields( array $args, array $props ) {
		$fields = Rest::pick_filled( $args, array_keys( $props ) );
		foreach ( array( 'password' ) as $clearable ) {
			if ( isset( $args[ $clearable ] ) && '' === $args[ $clearable ] ) {
				$fields[ $clearable ] = '';
			}
		}
		return $fields;
	}

	public static function listing_props( array $extra = array() ) {
		return array_merge(
			array(
				'status' => S::str( 'Status filter (default publish). "any" returns every status except trash.', array( 'publish', 'draft', 'pending', 'private', 'future', 'trash', 'any' ) ),
				'search' => S::str( 'Search text.' ),
			),
			S::paging(),
			$extra
		);
	}
}
