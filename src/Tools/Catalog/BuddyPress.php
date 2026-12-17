<?php
/**
 * BuddyPress community tools, through BuddyPress's REST API (buddypress/v1).
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Tools\Registry;
use Octohand\Tools\Rest;
use Octohand\Tools\S;

defined( 'ABSPATH' ) || exit;

final class BuddyPress {

	const NS = '/buddypress/v1';

	private static function add( $name, $component, array $spec ) {
		Registry::add(
			$name,
			$spec + array(
				'group' => 'buddypress',
				'when'  => static function () use ( $component ) {
					return function_exists( 'bp_is_active' ) && bp_is_active( $component );
				},
			)
		);
	}

	private static function listing( $path, array $a, array $keys, $key, $shape ) {
		$params = Rest::pick( $a, $keys ) + array( 'per_page' => 20 );
		$items  = Rest::get( self::NS . $path, $params );
		return array(
			$key    => array_map( $shape, (array) $items ),
			'total' => isset( Rest::$headers['X-WP-Total'] ) ? (int) Rest::$headers['X-WP-Total'] : count( (array) $items ),
			'page'  => (int) ( $params['page'] ?? 1 ),
		);
	}

	public static function member( $m ) {
		return array(
			'id'            => (int) $m['id'],
			'name'          => $m['name'],
			'user_login'    => $m['user_login'] ?? '',
			'profile_url'   => $m['link'] ?? '',
			'last_activity' => $m['last_activity']['date'] ?? ( $m['last_activity'] ?? null ),
			'avatar'        => $m['avatar_urls']['thumb'] ?? '',
		);
	}

	public static function group( $g ) {
		return array(
			'id'           => (int) $g['id'],
			'name'         => $g['name'],
			'slug'         => $g['slug'],
			'status'       => $g['status'],
			'description'  => Rest::text( $g['description'] ?? '' ),
			'members'      => (int) ( $g['total_member_count'] ?? 0 ),
			'date_created' => $g['date_created'] ?? '',
			'link'         => $g['link'] ?? '',
		);
	}

	public static function activity( $a ) {
		return array(
			'id'        => (int) $a['id'],
			'type'      => $a['type'],
			'component' => $a['component'],
			'user_id'   => (int) $a['user_id'],
			'content'   => wp_strip_all_tags( Rest::text( $a['content'] ?? '' ) ),
			'date'      => $a['date'],
			'link'      => $a['link'] ?? '',
		);
	}

	public static function register() {
		$paging = S::paging( 20 );

		self::add(
			'wp_bp_list_members',
			'members',
			array(
				'title' => 'List community members',
				'desc'  => 'Lists community members. type orders them: active (recently active), newest, alphabetical, random, online or popular.',
				'props' => array(
					'search'  => S::str( 'Search text.' ),
					'type'    => S::str( 'Order (default newest).', array( 'active', 'newest', 'alphabetical', 'random', 'online', 'popular' ) ),
					'include' => S::ints( 'Only these user IDs.' ),
				) + $paging,
				'run'   => static function ( $a ) {
					return self::listing( '/members', $a + array( 'type' => 'newest', 'populate_extras' => true ), array( 'search', 'type', 'include', 'populate_extras', 'per_page', 'page' ), 'members', array( __CLASS__, 'member' ) );
				},
			)
		);
		self::add(
			'wp_bp_get_member',
			'members',
			array(
				'title'    => 'Get community member',
				'desc'     => 'Gets one member\'s community profile, including extended profile fields.',
				'props'    => array( 'id' => S::int( 'User ID.' ) ),
				'required' => array( 'id' ),
				'run'      => static function ( $a ) {
					$m   = Rest::get( self::NS . '/members/' . $a['id'], array( 'populate_extras' => true ) );
					$out = self::member( $m );
					if ( ! empty( $m['xprofile']['groups'] ) ) {
						foreach ( $m['xprofile']['groups'] as $group ) {
							foreach ( (array) $group['fields'] as $field ) {
								$out['profile'][ $field['name'] ] = Rest::text( $field['value'] ?? '' );
							}
						}
					}
					return $out;
				},
			)
		);
		self::add(
			'wp_bp_list_groups',
			'groups',
			array(
				'title' => 'List groups',
				'desc'  => 'Lists community groups with member counts. Private and hidden groups appear only if you can see them.',
				'props' => array(
					'search' => S::str( 'Search text.' ),
					'status' => S::strs( 'Group statuses: public, private, hidden.' ),
					'type'   => S::str( 'Order (default newest).', array( 'active', 'newest', 'alphabetical', 'random', 'popular' ) ),
				) + $paging,
				'run'   => static function ( $a ) {
					return self::listing( '/groups', $a + array( 'type' => 'newest' ), array( 'search', 'status', 'type', 'per_page', 'page' ), 'groups', array( __CLASS__, 'group' ) );
				},
			)
		);
		self::add(
			'wp_bp_get_group',
			'groups',
			array(
				'title'    => 'Get group',
				'desc'     => 'Gets one community group with its description, status and admins.',
				'props'    => array( 'id' => S::int( 'Group ID.' ) ),
				'required' => array( 'id' ),
				'run'      => static function ( $a ) {
					$g   = Rest::get( self::NS . '/groups/' . $a['id'], array( 'populate_extras' => true ) );
					$out = self::group( $g );
					$out['admins'] = array_map( array( __CLASS__, 'member' ), (array) ( $g['admins'] ?? array() ) );
					return $out;
				},
			)
		);
		self::add(
			'wp_bp_list_group_members',
			'groups',
			array(
				'title'    => 'List group members',
				'desc'     => 'Lists the members of a group with their role in it (member, mod, admin).',
				'props'    => array( 'group_id' => S::int( 'Group ID.' ) ) + $paging,
				'required' => array( 'group_id' ),
				'run'      => static function ( $a ) {
					return self::listing(
						'/groups/' . (int) $a['group_id'] . '/members',
						$a,
						array( 'per_page', 'page' ),
						'members',
						static function ( $m ) {
							$out         = self::member( $m );
							$out['role'] = ! empty( $m['is_admin'] ) ? 'admin' : ( ! empty( $m['is_mod'] ) ? 'mod' : 'member' );
							return $out;
						}
					);
				},
			)
		);
		self::add(
			'wp_bp_list_activity',
			'activity',
			array(
				'title' => 'List activity',
				'desc'  => 'Lists the community activity stream, newest first. Filter by user, component (activity, groups, friends…), type, group or search text.',
				'props' => array(
					'user_id'    => S::int( 'Only this user\'s activity.' ),
					'component'  => S::str( 'Component, e.g. activity or groups.' ),
					'type'       => S::strs( 'Activity types, e.g. activity_update.' ),
					'primary_id' => S::int( 'Group ID (with component=groups).' ),
					'search'     => S::str( 'Search text.' ),
				) + $paging,
				'run'   => static function ( $a ) {
					return self::listing( '/activity', $a, array( 'user_id', 'component', 'type', 'primary_id', 'search', 'per_page', 'page' ), 'activity', array( __CLASS__, 'activity' ) );
				},
			)
		);
		self::add(
			'wp_bp_create_activity',
			'activity',
			array(
				'level'    => 'write',
				'title'    => 'Post activity update',
				'desc'     => 'Posts a status update to the activity stream as your account. To post inside a group pass group_id.',
				'props'    => array(
					'content'  => S::str( 'Update text.' ),
					'group_id' => S::int( 'Post in this group.' ),
					'hidden'   => S::bool( 'Hide from the sitewide stream.' ),
				),
				'required' => array( 'content' ),
				'run'      => static function ( $a ) {
					$body = array(
						'content' => $a['content'],
						'type'    => 'activity_update',
						'user_id' => get_current_user_id(),
					);
					if ( ! empty( $a['group_id'] ) ) {
						$body['component']       = 'groups';
						$body['primary_item_id'] = (int) $a['group_id'];
					}
					if ( isset( $a['hidden'] ) ) {
						$body['hidden'] = (bool) $a['hidden'];
					}
					$result = Rest::post( self::NS . '/activity', $body );
					return self::activity( isset( $result[0] ) ? $result[0] : $result );
				},
			)
		);
		self::add(
			'wp_bp_delete_activity',
			'activity',
			array(
				'level'       => 'write',
				'title'       => 'Delete activity',
				'desc'        => 'Permanently deletes an activity item and its replies.',
				'props'       => array( 'id' => S::int( 'Activity ID.' ) ),
				'required'    => array( 'id' ),
				'destructive' => true,
				'run'         => static function ( $a ) {
					Rest::delete( self::NS . '/activity/' . $a['id'] );
					return array(
						'deleted' => true,
						'id'      => (int) $a['id'],
					);
				},
			)
		);
		self::add(
			'wp_bp_list_message_threads',
			'messages',
			array(
				'title' => 'List my message threads',
				'desc'  => 'Lists your own private message threads (inbox, sent or starred) with unread counts.',
				'props' => array( 'box' => S::str( 'Mailbox (default inbox).', array( 'inbox', 'sentbox', 'starred' ) ) ) + $paging,
				'run'   => static function ( $a ) {
					return self::listing(
						'/messages',
						$a + array( 'user_id' => get_current_user_id() ),
						array( 'box', 'user_id', 'per_page', 'page' ),
						'threads',
						static function ( $t ) {
							return array(
								'id'      => (int) $t['id'],
								'subject' => Rest::text( $t['subject'] ),
								'excerpt' => wp_strip_all_tags( Rest::text( $t['excerpt'] ) ),
								'date'    => $t['date'],
								'unread'  => (int) $t['unread_count'],
								'with'    => wp_list_pluck( (array) $t['recipients'], 'name' ),
							);
						}
					);
				},
			)
		);
		self::add(
			'wp_bp_get_message_thread',
			'messages',
			array(
				'title'    => 'Get message thread',
				'desc'     => 'Reads one of your private message threads, message by message.',
				'props'    => array( 'id' => S::int( 'Thread ID.' ) ),
				'required' => array( 'id' ),
				'run'      => static function ( $a ) {
					$t = Rest::get( self::NS . '/messages/' . $a['id'], array( 'user_id' => get_current_user_id() ) );
					return array(
						'id'       => (int) $t['id'],
						'subject'  => Rest::text( $t['subject'] ),
						'messages' => array_map(
							static function ( $m ) {
								return array(
									'id'        => (int) $m['id'],
									'sender_id' => (int) $m['sender_id'],
									'date'      => $m['date_sent'],
									'message'   => wp_strip_all_tags( Rest::text( $m['message'] ) ),
								);
							},
							(array) $t['messages']
						),
					);
				},
			)
		);
	}
}
