<?php
/**
 * Post revision tools.
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Tools\Registry;
use Octohand\Tools\Rest;
use Octohand\Tools\S;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class Revisions {

	public static function register() {
		Registry::add(
			'wp_list_revisions',
			array(
				'group'    => 'revisions',
				'title'    => 'List revisions',
				'desc'     => 'Lists saved revisions of a post or page, newest first, without their content. Use wp_get_revision to read one.',
				'props'    => array( 'post_id' => S::int( 'Post or page ID.' ) ) + S::paging(),
				'required' => array( 'post_id' ),
				'cap'      => 'edit_posts',
				'run'      => static function ( $a ) {
					$route = self::route( $a['post_id'] );
					return Rest::listing(
						$route,
						Rest::pick( $a, array( 'per_page', 'page' ) ) + array( 'per_page' => 10 ),
						'revisions',
						static function ( $r ) {
							return array(
								'id'     => (int) $r['id'],
								'date'   => $r['date'],
								'author' => (int) $r['author'],
								'title'  => Rest::text( $r['title'] ),
							);
						}
					);
				},
			)
		);

		Registry::add(
			'wp_get_revision',
			array(
				'group'    => 'revisions',
				'title'    => 'Get revision',
				'desc'     => 'Reads one revision of a post or page, including its title, content and excerpt at that point in time.',
				'props'    => array(
					'post_id'     => S::int( 'Parent post or page ID.' ),
					'revision_id' => S::int( 'Revision ID.' ),
				),
				'required' => array( 'post_id', 'revision_id' ),
				'cap'      => 'edit_posts',
				'run'      => static function ( $a ) {
					$r = Rest::get( self::route( $a['post_id'] ) . '/' . $a['revision_id'], array( 'context' => 'edit' ) );
					return array(
						'id'      => (int) $r['id'],
						'parent'  => (int) $r['parent'],
						'date'    => $r['date'],
						'author'  => (int) $r['author'],
						'title'   => Rest::text( $r['title'] ),
						'content' => Rest::text( $r['content'] ),
						'excerpt' => Rest::text( $r['excerpt'] ),
					);
				},
			)
		);

		Registry::add(
			'wp_restore_revision',
			array(
				'group'    => 'revisions',
				'level'    => 'write',
				'title'    => 'Restore revision',
				'desc'     => 'Rolls a post or page back to an earlier revision. The current version is kept as a new revision, so this can be reversed.',
				'props'    => array( 'revision_id' => S::int( 'Revision ID.' ) ),
				'required' => array( 'revision_id' ),
				'track'    => array(
					'post',
					'update',
					static function ( $a ) {
						$revision = wp_get_post_revision( $a['revision_id'] );
						return $revision ? $revision->post_parent : null;
					},
				),
				'run'      => static function ( $a ) {
					$revision = wp_get_post_revision( $a['revision_id'] );
					if ( ! $revision ) {
						throw new ToolError( 'No revision with that ID.' );
					}
					if ( ! current_user_can( 'edit_post', $revision->post_parent ) ) {
						throw new ToolError( 'You are not allowed to edit this post.' );
					}
					$restored = wp_restore_post_revision( $revision->ID );
					if ( ! $restored || is_wp_error( $restored ) ) {
						throw new ToolError( 'WordPress could not restore this revision.' );
					}
					return array(
						'post_id'     => (int) $restored,
						'revision_id' => (int) $revision->ID,
						'restored'    => true,
					);
				},
			)
		);

		Registry::add(
			'wp_delete_revision',
			array(
				'group'       => 'revisions',
				'level'       => 'write',
				'title'       => 'Delete revision',
				'desc'        => 'Permanently deletes one revision. The live post is not affected. This cannot be undone.',
				'props'       => array(
					'post_id'     => S::int( 'Parent post or page ID.' ),
					'revision_id' => S::int( 'Revision ID.' ),
				),
				'required'    => array( 'post_id', 'revision_id' ),
				'destructive' => true,
				'run'         => static function ( $a ) {
					Rest::delete( self::route( $a['post_id'] ) . '/' . $a['revision_id'], array( 'force' => true ) );
					return array(
						'deleted'     => true,
						'revision_id' => (int) $a['revision_id'],
						'post_id'     => (int) $a['post_id'],
					);
				},
			)
		);
	}

	private static function route( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			throw new ToolError( 'No post with that ID.' );
		}
		return Rest::route_for( $post->post_type ) . '/' . $post->ID . '/revisions';
	}
}
