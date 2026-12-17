<?php
/**
 * Site structure and settings tools: post types, statuses, taxonomies, general
 * settings, plugins and themes.
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Tools\Registry;
use Octohand\Tools\S;

defined( 'ABSPATH' ) || exit;

final class Site {

	/**
	 * General and reading settings the AI may read, mapped to the option each one is
	 * stored in. Connections cannot change any site setting; the admin email, site
	 * address, registration and default role are not even shown.
	 */
	const SETTINGS = array(
		'title'                  => 'blogname',
		'description'            => 'blogdescription',
		'timezone'               => 'timezone_string',
		'date_format'            => 'date_format',
		'time_format'            => 'time_format',
		'start_of_week'          => 'start_of_week',
		'posts_per_page'         => 'posts_per_page',
		'default_category'       => 'default_category',
		'default_post_format'    => 'default_post_format',
		'show_on_front'          => 'show_on_front',
		'page_on_front'          => 'page_on_front',
		'page_for_posts'         => 'page_for_posts',
		'default_comment_status' => 'default_comment_status',
		'default_ping_status'    => 'default_ping_status',
		'site_icon'              => 'site_icon',
		'site_logo'              => 'site_logo',
	);

	public static function register() {
		Registry::add(
			'wp_get_post_types',
			array(
				'group' => 'site',
				'title' => 'List post types',
				'desc'  => 'Lists the content types on this site (posts, pages, products, events…) with the rest_base needed by the custom type tools, and the taxonomies each uses.',
				'run'   => static function () {
					$out = array();
					foreach ( get_post_types( array( 'show_in_rest' => true ), 'objects' ) as $type ) {
						if ( in_array( $type->name, array( 'wp_navigation', 'wp_font_family', 'wp_font_face' ), true ) ) {
							continue;
						}
						$out[] = array(
							'slug'         => $type->name,
							'name'         => $type->label,
							'rest_base'    => $type->rest_base ? $type->rest_base : $type->name,
							'hierarchical' => (bool) $type->hierarchical,
							'public'       => (bool) $type->public,
							'taxonomies'   => get_object_taxonomies( $type->name ),
							'supports'     => array_keys( get_all_post_type_supports( $type->name ) ),
						);
					}
					return array( 'post_types' => $out );
				},
			)
		);

		Registry::add(
			'wp_get_post_statuses',
			array(
				'group' => 'site',
				'title' => 'List post statuses',
				'desc'  => 'Lists the post statuses this site uses (publish, draft, pending, private, future, and any custom ones).',
				'run'   => static function () {
					$out = array();
					foreach ( get_post_stati( array( 'internal' => false ), 'objects' ) as $status ) {
						$out[] = array(
							'slug'   => $status->name,
							'name'   => $status->label,
							'public' => (bool) $status->public,
						);
					}
					return array( 'statuses' => $out );
				},
			)
		);

		Registry::add(
			'wp_get_taxonomies',
			array(
				'group' => 'site',
				'title' => 'List taxonomies',
				'desc'  => 'Lists taxonomies (categories, tags, product categories and custom ones) and which post types use each.',
				'run'   => static function () {
					$out = array();
					foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $tax ) {
						$out[] = array(
							'slug'         => $tax->name,
							'name'         => $tax->label,
							'hierarchical' => (bool) $tax->hierarchical,
							'post_types'   => $tax->object_type,
							'rest_base'    => $tax->show_in_rest ? ( $tax->rest_base ? $tax->rest_base : $tax->name ) : null,
						);
					}
					return array( 'taxonomies' => $out );
				},
			)
		);

		Registry::add(
			'wp_get_site_settings',
			array(
				'group' => 'site',
				'level' => 'read',
				'title' => 'Get site settings',
				'desc'  => 'Gets general and reading settings: title, tagline, address, timezone, date format, homepage setup, posts per page, comment defaults, and WordPress and PHP versions.',
				'cap'   => 'edit_others_posts',
				'run'   => static function () {
					// Read straight from the options, so no settings-management capability is needed.
					// The admin email and other sensitive options are left out on purpose.
					$settings = array();
					foreach ( self::SETTINGS as $field => $option ) {
						$value              = get_option( $option );
						$settings[ $field ] = is_numeric( $value ) && in_array( $field, array( 'start_of_week', 'posts_per_page', 'default_category', 'page_on_front', 'page_for_posts', 'site_icon', 'site_logo' ), true ) ? (int) $value : $value;
					}
					return array_merge(
						$settings,
						array(
							'language'          => get_locale(),
							'gmt_offset'        => (float) get_option( 'gmt_offset' ),
							'home_url'          => home_url(),
							'site_url'          => site_url(),
							'wordpress_version' => get_bloginfo( 'version' ),
							'php_version'       => PHP_VERSION,
							'search_visible'    => (bool) get_option( 'blog_public' ),
							'permalinks'        => get_option( 'permalink_structure' ),
							'multisite'         => is_multisite(),
						)
					);
				},
			)
		);

		Registry::add(
			'wp_get_active_theme',
			array(
				'group' => 'site',
				'title' => 'Get active theme',
				'desc'  => 'Gets the active theme: name, version, parent theme, whether it is a block theme, and the menu locations and features it supports.',
				'run'   => static function () {
					$theme = wp_get_theme();
					return array(
						'stylesheet'     => get_stylesheet(),
						'name'           => $theme->get( 'Name' ),
						'version'        => $theme->get( 'Version' ),
						'author'         => wp_strip_all_tags( $theme->get( 'Author' ) ),
						'description'    => $theme->get( 'Description' ),
						'parent'         => $theme->parent() ? $theme->parent()->get( 'Name' ) : null,
						'block_theme'    => $theme->is_block_theme(),
						'menu_locations' => get_registered_nav_menus(),
						'supports'       => array_values(
							array_filter(
								array( 'post-thumbnails', 'custom-logo', 'title-tag', 'html5', 'align-wide', 'editor-styles', 'widgets', 'menus', 'woocommerce' ),
								'current_theme_supports'
							)
						),
					);
				},
			)
		);
	}
}
