<?php
/**
 * Navigation menu tools (classic menus, the ones themes assign to locations).
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Tools\Registry;
use Octohand\Tools\Rest;
use Octohand\Tools\S;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class Menus {

	const MENUS = '/wp/v2/menus';
	const ITEMS = '/wp/v2/menu-items';

	public static function register() {
		$cap       = 'edit_theme_options';
		$menu_id   = array( 'menu_id' => S::int( 'Menu ID (see wp_list_menus).' ) );
		$menu_body = array(
			'name'        => S::str( 'Menu name. Must be unique.' ),
			'slug'        => S::str( 'Slug.' ),
			'description' => S::str( 'Description.' ),
			'locations'   => S::strs( 'Theme locations to show this menu in, e.g. ["primary"]. See wp_list_menus for the available locations.' ),
		);
		$item_body = array(
			'title'       => S::str( 'Link text.' ),
			'url'         => S::str( 'Address, for custom links.' ),
			'object_type' => S::str( 'What the item links to: custom (a URL), post_type (a post or page), taxonomy (a category or term), or post_type_archive.', array( 'custom', 'post_type', 'taxonomy', 'post_type_archive' ) ),
			'object'      => S::str( 'The post type or taxonomy slug, e.g. page, post, category.' ),
			'object_id'   => S::int( 'ID of the linked post or term.' ),
			'parent'      => S::int( 'Parent menu item ID to nest under (0 = top level).' ),
			'position'    => S::int( 'Position in the menu, starting at 1.' ),
			'target'      => S::str( 'Open in a new tab with "_blank".', array( '', '_blank' ) ),
			'classes'     => S::strs( 'CSS classes.' ),
			'description' => S::str( 'Description (some themes show it).' ),
			'attr_title'  => S::str( 'Title attribute (tooltip).' ),
		);

		Registry::add(
			'wp_list_menus',
			array(
				'group' => 'menus',
				'title' => 'List menus',
				'desc'  => 'Lists navigation menus and the theme locations each one is assigned to, plus every location the theme offers.',
				'cap'   => $cap,
				'run'   => static function () {
					$menus = Rest::get( self::MENUS, array( 'per_page' => 100, 'context' => 'edit' ) );
					$slots = array();
					foreach ( get_registered_nav_menus() as $slug => $label ) {
						$slots[] = array(
							'location' => $slug,
							'label'    => $label,
							'menu_id'  => (int) ( get_nav_menu_locations()[ $slug ] ?? 0 ),
						);
					}
					return array(
						'menus'     => array_map( array( __CLASS__, 'menu' ), (array) $menus ),
						'locations' => $slots,
					);
				},
			)
		);

		Registry::add(
			'wp_get_menu',
			array(
				'group'    => 'menus',
				'title'    => 'Get menu',
				'desc'     => 'Gets one menu\'s name, slug, description and locations. Use wp_list_menu_items for its links.',
				'props'    => $menu_id,
				'required' => array( 'menu_id' ),
				'cap'      => $cap,
				'run'      => static function ( $a ) {
					return self::menu( Rest::get( self::MENUS . '/' . $a['menu_id'], array( 'context' => 'edit' ) ) );
				},
			)
		);

		Registry::add(
			'wp_create_menu',
			array(
				'group'    => 'menus',
				'level'    => 'write',
				'title'    => 'Create menu',
				'desc'     => 'Creates an empty navigation menu. Add links with wp_create_menu_item.',
				'props'    => $menu_body,
				'required' => array( 'name' ),
				'cap'      => $cap,
				'track'    => array( 'term', 'create', 'id' ),
				'run'      => static function ( $a ) use ( $menu_body ) {
					return self::menu( Rest::post( self::MENUS, Rest::pick_filled( $a, array_keys( $menu_body ) ) ) );
				},
			)
		);

		Registry::add(
			'wp_update_menu',
			array(
				'group'    => 'menus',
				'level'    => 'write',
				'title'    => 'Update menu',
				'desc'     => 'Renames a menu or changes its theme locations. Pass locations: [] to remove it from every location.',
				'props'    => $menu_id + $menu_body,
				'required' => array( 'menu_id' ),
				'cap'      => $cap,
				'track'    => array( 'term', 'update', 'menu_id' ),
				'run'      => static function ( $a ) use ( $menu_body ) {
					$fields = Rest::pick_filled( $a, array_keys( $menu_body ) );
					if ( isset( $a['locations'] ) ) {
						$fields['locations'] = $a['locations'];
					}
					return self::menu( Rest::post( self::MENUS . '/' . $a['menu_id'], $fields ) );
				},
			)
		);

		Registry::add(
			'wp_delete_menu',
			array(
				'group'       => 'menus',
				'level'       => 'write',
				'title'       => 'Delete menu',
				'desc'        => 'Permanently deletes a menu and all its items. The pages and posts it linked to are not touched.',
				'props'       => $menu_id,
				'required'    => array( 'menu_id' ),
				'destructive' => true,
				'cap'         => $cap,
				'run'         => static function ( $a ) {
					Rest::delete( self::MENUS . '/' . $a['menu_id'], array( 'force' => true ) );
					return array(
						'deleted' => true,
						'id'      => (int) $a['menu_id'],
					);
				},
			)
		);

		Registry::add(
			'wp_list_menu_items',
			array(
				'group'    => 'menus',
				'title'    => 'List menu items',
				'desc'     => 'Lists the links in a menu in display order, with what each one points to and its parent (for sub-menus).',
				'props'    => $menu_id + S::paging( 100, 100 ),
				'required' => array( 'menu_id' ),
				'cap'      => $cap,
				'run'      => static function ( $a ) {
					$params = array(
						'menus'    => $a['menu_id'],
						'per_page' => isset( $a['per_page'] ) ? $a['per_page'] : 100,
						'page'     => isset( $a['page'] ) ? $a['page'] : 1,
						'orderby'  => 'menu_order',
						'order'    => 'asc',
						'context'  => 'edit',
					);
					return Rest::listing( self::ITEMS, $params, 'items', array( __CLASS__, 'item' ) );
				},
			)
		);

		Registry::add(
			'wp_create_menu_item',
			array(
				'group'    => 'menus',
				'level'    => 'write',
				'title'    => 'Add menu item',
				'desc'     => 'Adds a link to a menu. For a page: object_type=post_type, object=page, object_id=the page ID. For a custom link: object_type=custom and url. Goes to the end unless position is given.',
				'props'    => $menu_id + $item_body,
				'required' => array( 'menu_id', 'title' ),
				'cap'      => $cap,
				'track'    => array( 'post', 'create', 'id' ),
				'run'      => static function ( $a ) {
					$fields = self::item_fields( $a );
					if ( ! isset( $fields['type'] ) ) {
						$fields['type'] = empty( $a['object_id'] ) ? 'custom' : 'post_type';
					}
					$fields['menus']  = $a['menu_id'];
					$fields['status'] = 'publish';
					if ( ! isset( $fields['menu_order'] ) ) {
						$count                = Rest::get( self::ITEMS, array( 'menus' => $a['menu_id'], 'per_page' => 1 ) );
						$fields['menu_order'] = ( isset( Rest::$headers['X-WP-Total'] ) ? (int) Rest::$headers['X-WP-Total'] : count( (array) $count ) ) + 1;
					}
					return self::item( Rest::post( self::ITEMS, $fields ) );
				},
			)
		);

		Registry::add(
			'wp_update_menu_item',
			array(
				'group'    => 'menus',
				'level'    => 'write',
				'title'    => 'Update menu item',
				'desc'     => 'Changes a menu link: its text, target, position, parent, or what it points to. Pass menu_id to move it to another menu.',
				'props'    => array( 'item_id' => S::int( 'Menu item ID (not the linked page ID).' ) ) + array( 'menu_id' => S::int( 'Move to this menu.' ) ) + $item_body,
				'required' => array( 'item_id' ),
				'cap'      => $cap,
				'track'    => array( 'post', 'update', 'item_id' ),
				'run'      => static function ( $a ) {
					$fields = self::item_fields( $a );
					if ( isset( $a['menu_id'] ) ) {
						$fields['menus'] = $a['menu_id'];
					}
					if ( ! $fields ) {
						throw new ToolError( 'Nothing to update.' );
					}
					return self::item( Rest::post( self::ITEMS . '/' . $a['item_id'], $fields ) );
				},
			)
		);

		Registry::add(
			'wp_delete_menu_item',
			array(
				'group'       => 'menus',
				'level'       => 'write',
				'title'       => 'Delete menu item',
				'desc'        => 'Removes one link from a menu. Its sub-items move up to the top level. The linked page is not touched.',
				'props'       => array( 'item_id' => S::int( 'Menu item ID.' ) ),
				'required'    => array( 'item_id' ),
				'destructive' => true,
				'cap'         => $cap,
				'track'       => array( 'post', 'delete', 'item_id' ),
				'run'         => static function ( $a ) {
					Rest::delete( self::ITEMS . '/' . $a['item_id'], array( 'force' => true ) );
					return array(
						'deleted' => true,
						'id'      => (int) $a['item_id'],
					);
				},
			)
		);
	}

	private static function item_fields( array $a ) {
		$fields = Rest::pick_filled(
			$a,
			array(
				'title',
				'url',
				'object_type' => 'type',
				'object',
				'object_id',
				'parent',
				'position'    => 'menu_order',
				'classes',
				'description',
				'attr_title',
			)
		);
		if ( isset( $a['target'] ) ) {
			$fields['target'] = $a['target'];
		}
		return $fields;
	}

	public static function menu( $m ) {
		return array(
			'id'          => (int) $m['id'],
			'name'        => $m['name'],
			'slug'        => $m['slug'],
			'description' => $m['description'],
			'locations'   => isset( $m['locations'] ) ? $m['locations'] : array(),
		);
	}

	public static function item( $i ) {
		return array(
			'id'          => (int) $i['id'],
			'title'       => Rest::text( $i['title'] ),
			'url'         => $i['url'],
			'type'        => $i['type'],
			'object'      => $i['object'],
			'object_id'   => (int) $i['object_id'],
			'parent'      => (int) $i['parent'],
			'menu_order'  => (int) $i['menu_order'],
			'target'      => $i['target'],
			'classes'     => array_values( array_filter( (array) $i['classes'] ) ),
			'description' => isset( $i['description'] ) ? $i['description'] : '',
			'menu_id'     => isset( $i['menus'] ) ? (int) $i['menus'] : 0,
		);
	}
}
