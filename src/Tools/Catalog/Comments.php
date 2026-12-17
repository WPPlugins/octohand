<?php
/**
 * Comment tools.
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Tools\Registry;
use Octohand\Tools\Rest;
use Octohand\Tools\S;
use Octohand\Tools\Shape;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class Comments {

	const ROUTE = '/wp/v2/comments';

	/** Tool status names → the REST API's own names. */
	const STATUS = array(
		'approve' => 'approved',
		'hold'    => 'hold',
		'spam'    => 'spam',
		'trash'   => 'trash',
	);

	public static function register() {
		$status = S::str( 'Moderation status.', array( 'approve', 'hold', 'spam', 'trash' ) );

		Registry::add(
			'wp_list_comments',
			array(
				'group' => 'comments',
				'title' => 'List comments',
				'desc'  => 'Lists comments, newest first. status=hold shows the moderation queue; status=all shows every status. Filter by post, author or date.',
				'props' => array_merge(
					array(
						'post_id'        => S::int( 'Only comments on this post.' ),
						'status'         => S::str( 'Status filter (default approve).', array( 'approve', 'hold', 'spam', 'trash', 'all' ) ),
						'search'         => S::str( 'Search text.' ),
						'author'         => S::int( 'Only comments by this registered user ID.' ),
						'author_exclude' => S::ints( 'Leave out comments by these user IDs.' ),
						'parent'         => S::int( 'Only replies to this comment ID.' ),
					),
					S::paging(),
					S::dates()
				),
				'cap'   => 'moderate_comments',
				'run'   => static function ( $a ) {
					$params = Rest::pick( $a, array( 'post_id' => 'post', 'search', 'author', 'author_exclude', 'parent', 'per_page', 'page', 'after', 'before' ) );
					$wanted = isset( $a['status'] ) ? $a['status'] : 'approve';
					$params['status']  = 'all' === $wanted ? 'all' : self::STATUS[ $wanted ];
					$params['context'] = 'edit';
					return Rest::listing( self::ROUTE, $params + array( 'per_page' => 10 ), 'comments', array( Shape::class, 'comment' ) );
				},
			)
		);

		Registry::add(
			'wp_get_comment',
			array(
				'group'    => 'comments',
				'title'    => 'Get comment',
				'desc'     => 'Gets one comment with its author, raw content, status and parent.',
				'props'    => array( 'comment_id' => S::int( 'Comment ID.' ) ),
				'required' => array( 'comment_id' ),
				'cap'      => 'moderate_comments',
				'run'      => static function ( $a ) {
					return Shape::comment( Rest::get( self::ROUTE . '/' . $a['comment_id'], array( 'context' => 'edit' ) ) );
				},
			)
		);

		Registry::add(
			'wp_create_comment',
			array(
				'group'    => 'comments',
				'level'    => 'write',
				'title'    => 'Create comment',
				'desc'     => 'Adds a comment or, with parent, a reply. It is posted as your account unless author_name and author_email are given.',
				'props'    => array(
					'post'         => S::int( 'Post ID to comment on.' ),
					'content'      => S::str( 'Comment text.' ),
					'parent'       => S::int( 'Comment ID this replies to.' ),
					'author_name'  => S::str( 'Name to show instead of your account.' ),
					'author_email' => S::str( 'Email for that name.' ),
					'status'       => $status,
				),
				'required' => array( 'post', 'content' ),
				'track'    => array( 'comment', 'create', 'id' ),
				'run'      => static function ( $a ) {
					$fields = Rest::pick_filled( $a, array( 'post', 'content', 'parent', 'author_name', 'author_email' ) );
					if ( isset( $a['status'] ) ) {
						$fields['status'] = self::STATUS[ $a['status'] ];
					}
					if ( empty( $fields['author_name'] ) ) {
						$fields['author'] = get_current_user_id();
					}
					$c = Rest::post( self::ROUTE, $fields );
					return array(
						'id'      => (int) $c['id'],
						'post_id' => (int) $c['post'],
						'status'  => $c['status'],
						'link'    => $c['link'],
					);
				},
			)
		);

		Registry::add(
			'wp_update_comment',
			array(
				'group'    => 'comments',
				'level'    => 'write',
				'title'    => 'Update or moderate comment',
				'desc'     => 'Edits a comment or changes its status: approve, hold (back to moderation), spam, or trash.',
				'props'    => array(
					'comment_id' => S::int( 'Comment ID.' ),
					'content'    => S::str( 'New text.' ),
					'status'     => $status,
				),
				'required' => array( 'comment_id' ),
				'cap'      => 'moderate_comments',
				'track'    => array( 'comment', 'update', 'comment_id' ),
				'run'      => static function ( $a ) {
					$fields = Rest::pick_filled( $a, array( 'content' ) );
					if ( isset( $a['status'] ) ) {
						$fields['status'] = self::STATUS[ $a['status'] ];
					}
					if ( ! $fields ) {
						throw new ToolError( 'Pass content or status.' );
					}
					$c = Rest::post( self::ROUTE . '/' . $a['comment_id'], $fields );
					return array(
						'id'     => (int) $c['id'],
						'status' => $c['status'],
					);
				},
			)
		);

		Registry::add(
			'wp_delete_comment',
			array(
				'group'       => 'comments',
				'level'       => 'write',
				'title'       => 'Delete comment',
				'desc'        => 'Moves a comment to the trash, or deletes it permanently with force=true. Replies are kept and move up a level.',
				'props'       => array(
					'comment_id' => S::int( 'Comment ID.' ),
					'force'      => S::bool( 'Delete permanently (default false).' ),
				),
				'required'    => array( 'comment_id' ),
				'destructive' => true,
				'cap'         => 'moderate_comments',
				'track'       => array( 'comment', 'delete', 'comment_id' ),
				'run'         => static function ( $a ) {
					Rest::delete( self::ROUTE . '/' . $a['comment_id'], array( 'force' => ! empty( $a['force'] ) ) );
					return array(
						'deleted' => true,
						'id'      => (int) $a['comment_id'],
						'trashed' => empty( $a['force'] ),
					);
				},
			)
		);
	}
}
