<?php
/**
 * Tools for any custom post type that is exposed to the REST API.
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Tools\Registry;
use Octohand\Tools\Rest;
use Octohand\Tools\S;

defined( 'ABSPATH' ) || exit;

final class CustomTypes {

	public static function register() {
		$base  = array( 'rest_base' => S::str( 'The type\'s rest_base (e.g. "products", "events"), or its post type slug. Call wp_get_post_types to find it.' ) );
		$props = array(
			'title'   => S::str( 'Title.' ),
			'content' => S::str( 'Body as HTML or block markup.' ),
			'status'  => S::str( 'Status (default draft).', array( 'publish', 'draft', 'pending', 'private', 'future' ) ),
			'excerpt' => S::str( 'Excerpt.' ),
			'slug'    => S::str( 'URL slug.' ),
			'date'    => S::str( 'Publish date, ISO 8601.' ),
			'parent'  => S::int( 'Parent item ID, for hierarchical types.' ),
			'meta'    => S::obj( 'Registered meta fields to set.' ),
		);
		$note  = ' Only fields the type supports are saved; others are ignored.';

		Registry::add(
			'wp_list_cpt_items',
			array(
				'group'    => 'cpt',
				'title'    => 'List custom type items',
				'desc'     => 'Lists items of any custom post type. Find the rest_base with wp_get_post_types first.',
				'props'    => $base + Common::listing_props( S::order( array( 'date', 'id', 'title', 'slug', 'modified' ) ) ),
				'required' => array( 'rest_base' ),
				'run'      => static function ( $a ) {
					return Common::listing( Rest::route_for( $a['rest_base'] ), $a, array( 'status', 'search', 'per_page', 'page', 'orderby', 'order' ), 'items' );
				},
			)
		);

		Registry::add(
			'wp_get_cpt_item',
			array(
				'group'    => 'cpt',
				'title'    => 'Get custom type item',
				'desc'     => 'Gets one item of a custom post type with raw content and registered meta. For extra plugin fields, wp_get_post_full shows all meta.',
				'props'    => $base + array( 'item_id' => S::int( 'Item ID.' ) ),
				'required' => array( 'rest_base', 'item_id' ),
				'run'      => static function ( $a ) {
					return Common::read( Rest::route_for( $a['rest_base'] ), $a['item_id'] );
				},
			)
		);

		Registry::add(
			'wp_create_cpt_item',
			array(
				'group'    => 'cpt',
				'level'    => 'write',
				'title'    => 'Create custom type item',
				'desc'     => 'Creates an item of a custom post type, as a draft unless you pass another status.' . $note,
				'props'    => $base + $props,
				'required' => array( 'rest_base', 'title' ),
				'draft'    => true,
				'track'    => array( 'post', 'create', 'id' ),
				'run'      => static function ( $a ) use ( $props ) {
					return Common::create( Rest::route_for( $a['rest_base'] ), Common::fields( $a, $props ) + array( 'status' => 'draft' ) );
				},
			)
		);

		Registry::add(
			'wp_update_cpt_item',
			array(
				'group'    => 'cpt',
				'level'    => 'write',
				'title'    => 'Update custom type item',
				'no_publish' => true,
				'desc'     => 'Changes only the fields you pass; empty strings are ignored.' . $note,
				'props'    => $base + array( 'item_id' => S::int( 'Item ID.' ) ) + $props,
				'required' => array( 'rest_base', 'item_id' ),
				'track'    => array( 'post', 'update', 'item_id' ),
				'run'      => static function ( $a ) use ( $props ) {
					return Common::update( Rest::route_for( $a['rest_base'] ), $a['item_id'], Common::fields( $a, $props ) );
				},
			)
		);

		Registry::add(
			'wp_delete_cpt_item',
			array(
				'group'       => 'cpt',
				'level'       => 'write',
				'title'       => 'Delete custom type item',
				'desc'        => 'Trashes an item, or deletes it permanently with force=true. Types without trash support are always deleted permanently.',
				'props'       => $base + array(
					'item_id' => S::int( 'Item ID.' ),
					'force'   => S::bool( 'Delete permanently (default false).' ),
				),
				'required'    => array( 'rest_base', 'item_id' ),
				'destructive' => true,
				'track'       => array( 'post', 'delete', 'item_id' ),
				'run'         => static function ( $a ) {
					return Common::delete( Rest::route_for( $a['rest_base'] ), $a['item_id'], ! empty( $a['force'] ) );
				},
			)
		);
	}
}
