<?php
/**
 * Page tools.
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Tools\Registry;
use Octohand\Tools\S;

defined( 'ABSPATH' ) || exit;

final class Pages {

	const ROUTE = '/wp/v2/pages';

	public static function register() {
		$props = Common::post_props( true );

		Registry::add(
			'wp_list_pages',
			array(
				'group' => 'pages',
				'title' => 'List pages',
				'desc'  => 'Lists pages with paging totals. Pages form a tree: pass parent=0 for top-level pages, or a page ID for its children.',
				'props' => Common::listing_props(
					array_merge(
						array(
							'parent'         => S::int( 'Only children of this page ID (0 = top level).' ),
							'author'         => S::int( 'Only pages by this user ID.' ),
							'author_exclude' => S::ints( 'Leave out pages by these user IDs.' ),
						),
						S::dates(),
						S::order( array( 'date', 'id', 'title', 'slug', 'modified', 'menu_order', 'parent' ) )
					)
				),
				'run'   => static function ( $a ) {
					return Common::listing( self::ROUTE, $a, array( 'status', 'search', 'per_page', 'page', 'parent', 'author', 'author_exclude', 'after', 'before', 'orderby', 'order' ), 'pages' );
				},
			)
		);

		Registry::add(
			'wp_get_page',
			array(
				'group'    => 'pages',
				'title'    => 'Get page',
				'desc'     => 'Gets one page with its raw content, parent, menu order, template and registered meta.',
				'props'    => array( 'page_id' => S::int( 'Page ID.' ) ),
				'required' => array( 'page_id' ),
				'run'      => static function ( $a ) {
					return Common::read( self::ROUTE, $a['page_id'] );
				},
			)
		);

		Registry::add(
			'wp_create_page',
			array(
				'group'    => 'pages',
				'level'    => 'write',
				'title'    => 'Create page',
				'desc'     => 'Creates a page, saved as a draft unless you pass another status. Set parent to nest it under another page.',
				'props'    => $props,
				'required' => array( 'title' ),
				'draft'    => true,
				'track'    => array( 'post', 'create', 'id' ),
				'run'      => static function ( $a ) use ( $props ) {
					return Common::create( self::ROUTE, Common::fields( $a, $props ) + array( 'status' => 'draft' ) );
				},
			)
		);

		Registry::add(
			'wp_update_page',
			array(
				'group'    => 'pages',
				'level'    => 'write',
				'title'    => 'Update page',
				'no_publish' => true,
				'desc'     => 'Changes only the fields you pass; empty strings are ignored. To trash a page use wp_delete_page.',
				'props'    => array( 'page_id' => S::int( 'Page ID.' ) ) + $props,
				'required' => array( 'page_id' ),
				'track'    => array( 'post', 'update', 'page_id' ),
				'run'      => static function ( $a ) use ( $props ) {
					return Common::update( self::ROUTE, $a['page_id'], Common::fields( $a, $props ) );
				},
			)
		);

		Registry::add(
			'wp_delete_page',
			array(
				'group'       => 'pages',
				'level'       => 'write',
				'title'       => 'Delete page',
				'desc'        => 'Moves a page to the trash, or deletes it permanently with force=true. Child pages are kept; on a permanent delete they move up to the deleted page\'s parent.',
				'props'       => array(
					'page_id' => S::int( 'Page ID.' ),
					'force'   => S::bool( 'Delete permanently instead of trashing (default false).' ),
				),
				'required'    => array( 'page_id' ),
				'destructive' => true,
				'track'       => array( 'post', 'delete', 'page_id' ),
				'run'         => static function ( $a ) {
					return Common::delete( self::ROUTE, $a['page_id'], ! empty( $a['force'] ) );
				},
			)
		);
	}
}
