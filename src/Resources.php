<?php
/**
 * MCP resources: read-only snapshots of the site an AI can pull into its context
 * without spending a tool call, e.g. "site info" or "drafts waiting".
 *
 * @package Octohand
 */

namespace Octohand;

use Octohand\Auth\Caller;
use Octohand\Tools\Registry;

defined( 'ABSPATH' ) || exit;

final class Resources {

	const SCHEME = 'wordpress://';

	/**
	 * uri path => [ name, description, capability, callable, scope ].
	 *
	 * Every resource needs both the WordPress capability and the token scope. All
	 * resources are read-only, so the scope is "read"; it is still checked, so a token
	 * can never reach a resource its scope does not cover.
	 */
	private static function catalog() {
		return array(
			'site/info'           => array( 'Site information', 'Name, tagline, addresses, language, timezone, WordPress and PHP versions, active theme.', 'read', array( __CLASS__, 'site_info' ), 'read' ),
			'site/stats'          => array( 'Content statistics', 'How many posts, pages, comments, users and media items the site has.', 'edit_posts', array( __CLASS__, 'site_stats' ), 'read' ),
			'site/post-types'     => array( 'Post types', 'Content types with their REST bases.', 'read', array( __CLASS__, 'post_types' ), 'read' ),
			'site/taxonomies'     => array( 'Taxonomies', 'Categories, tags and custom taxonomies.', 'read', array( __CLASS__, 'taxonomies' ), 'read' ),
			'site/theme'          => array( 'Theme and templates', 'The active theme and, for block themes, its templates.', 'edit_theme_options', array( __CLASS__, 'theme' ), 'read' ),
			'site/menus'          => array( 'Menus', 'Navigation menus and their locations.', 'edit_theme_options', array( __CLASS__, 'menus' ), 'read' ),
			'settings/reading'    => array( 'Reading settings', 'Homepage setup, posts per page, search engine visibility.', 'edit_others_posts', array( __CLASS__, 'reading' ), 'read' ),
			'settings/discussion' => array( 'Discussion settings', 'Comment defaults and moderation rules.', 'moderate_comments', array( __CLASS__, 'discussion' ), 'read' ),
			'content/recent'      => array( 'Recent posts', 'The 20 most recently published posts.', 'read', array( __CLASS__, 'recent' ), 'read' ),
			'content/drafts'      => array( 'Drafts', 'Draft and pending posts and pages waiting to be finished.', 'edit_posts', array( __CLASS__, 'drafts' ), 'read' ),
			'content/scheduled'   => array( 'Scheduled posts', 'Posts and pages set to publish in the future.', 'edit_posts', array( __CLASS__, 'scheduled' ), 'read' ),
			'media/recent'        => array( 'Recent media', 'The 20 newest media library uploads.', 'upload_files', array( __CLASS__, 'media' ), 'read' ),
			'tools/catalog'       => array( 'Tool catalog', 'Every tool group and how many tools in it you can use here.', 'read', array( __CLASS__, 'tool_catalog' ), 'read' ),
		);
	}

	/** True when the current token's scope and the user's capabilities both allow this resource. */
	private static function allowed( array $def ) {
		return Caller::has_scope( $def[4] ) && current_user_can( $def[2] );
	}

	public static function listing() {
		$out = array();
		foreach ( self::catalog() as $path => $def ) {
			if ( self::allowed( $def ) ) {
				$out[] = array(
					'uri'         => self::SCHEME . $path,
					'name'        => $def[0],
					'description' => $def[1],
					'mimeType'    => 'application/json',
				);
			}
		}
		return $out;
	}

	public static function templates() {
		return array(
			array(
				'uriTemplate' => self::SCHEME . 'post/{id}',
				'name'        => 'Post by ID',
				'description' => 'Any post, page or custom item with its content and meta.',
				'mimeType'    => 'application/json',
			),
		);
	}

	/** @return array|null MCP content item, or null when the URI is unknown or not allowed. */
	public static function read( $uri ) {
		if ( 0 !== strpos( $uri, self::SCHEME ) ) {
			return null;
		}
		$path = substr( $uri, strlen( self::SCHEME ) );

		if ( preg_match( '#^post/(\d+)$#', $path, $m ) ) {
			if ( ! Caller::has_scope( 'read' ) || ! current_user_can( 'read_post', (int) $m[1] ) ) {
				return null;
			}
			try {
				$data = Tools\Catalog\Posts::full( array( 'id' => (int) $m[1] ) );
			} catch ( Tools\ToolError $e ) {
				return null;
			}
		} else {
			$catalog = self::catalog();
			if ( ! isset( $catalog[ $path ] ) || ! self::allowed( $catalog[ $path ] ) ) {
				return null;
			}
			$data = call_user_func( $catalog[ $path ][3] );
		}

		return array(
			'uri'      => $uri,
			'mimeType' => 'application/json',
			'text'     => wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
		);
	}

	/* ---------- readers ---------- */

	public static function site_info() {
		$theme = wp_get_theme();
		return array(
			'name'              => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'tagline'           => wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES ),
			'home_url'          => home_url( '/' ),
			'admin_url'         => admin_url(),
			'language'          => get_locale(),
			'timezone'          => wp_timezone_string(),
			'date_format'       => get_option( 'date_format' ),
			'wordpress_version' => get_bloginfo( 'version' ),
			'php_version'       => PHP_VERSION,
			'theme'             => $theme->get( 'Name' ),
			'block_theme'       => $theme->is_block_theme(),
			'multisite'         => is_multisite(),
			'woocommerce'       => class_exists( 'WooCommerce' ),
		);
	}

	public static function site_stats() {
		$posts    = wp_count_posts( 'post' );
		$pages    = wp_count_posts( 'page' );
		$comments = wp_count_comments();
		$users    = count_users();
		return array(
			'posts'    => array(
				'published' => (int) $posts->publish,
				'drafts'    => (int) $posts->draft,
				'scheduled' => (int) $posts->future,
			),
			'pages'    => array(
				'published' => (int) $pages->publish,
				'drafts'    => (int) $pages->draft,
			),
			'comments' => array(
				'approved' => (int) $comments->approved,
				'pending'  => (int) $comments->moderated,
				'spam'     => (int) $comments->spam,
			),
			'users'    => array(
				'total'   => (int) $users['total_users'],
				'by_role' => $users['avail_roles'],
			),
			'media'    => (int) array_sum( array_diff_key( (array) wp_count_attachments(), array( 'trash' => 0 ) ) ),
		);
	}

	private static function tool_data( $name ) {
		$spec = Registry::get( $name );
		return call_user_func( $spec['run'], array() );
	}

	public static function post_types() {
		return self::tool_data( 'wp_get_post_types' );
	}

	public static function taxonomies() {
		return self::tool_data( 'wp_get_taxonomies' );
	}

	public static function theme() {
		$theme = wp_get_theme();
		$out   = array(
			'name'        => $theme->get( 'Name' ),
			'version'     => $theme->get( 'Version' ),
			'block_theme' => $theme->is_block_theme(),
			'templates'   => array(),
		);
		if ( $theme->is_block_theme() ) {
			foreach ( get_block_templates() as $template ) {
				$out['templates'][] = array(
					'id'     => $template->id,
					'title'  => $template->title,
					'source' => $template->source,
				);
			}
		}
		return $out;
	}

	public static function menus() {
		$locations = get_nav_menu_locations();
		$out       = array();
		foreach ( wp_get_nav_menus() as $menu ) {
			$out[] = array(
				'id'        => $menu->term_id,
				'name'      => $menu->name,
				'items'     => (int) $menu->count,
				'locations' => array_keys( $locations, $menu->term_id, true ),
			);
		}
		return array(
			'menus'     => $out,
			'locations' => get_registered_nav_menus(),
		);
	}

	public static function reading() {
		return array(
			'show_on_front'  => get_option( 'show_on_front' ),
			'page_on_front'  => (int) get_option( 'page_on_front' ),
			'page_for_posts' => (int) get_option( 'page_for_posts' ),
			'posts_per_page' => (int) get_option( 'posts_per_page' ),
			'posts_per_rss'  => (int) get_option( 'posts_per_rss' ),
			'search_visible' => (bool) get_option( 'blog_public' ),
		);
	}

	public static function discussion() {
		$keys = array( 'default_comment_status', 'default_ping_status', 'comment_registration', 'comment_moderation', 'comment_previously_approved', 'close_comments_for_old_posts', 'close_comments_days_old', 'thread_comments', 'thread_comments_depth', 'comments_per_page', 'moderation_keys', 'comment_max_links', 'show_avatars' );
		$out  = array();
		foreach ( $keys as $key ) {
			$out[ $key ] = get_option( $key );
		}
		return $out;
	}

	/**
	 * Lists posts the current user may see. Published items need read_post; anything else
	 * (drafts, pending, scheduled) needs edit_post on that exact item, so an Author never
	 * sees the titles of other people's unpublished work.
	 */
	private static function posts( array $query ) {
		$allowed = array_filter(
			get_posts( $query + array( 'suppress_filters' => false ) ),
			static function ( $p ) {
				return 'publish' === $p->post_status ? current_user_can( 'read_post', $p->ID ) : current_user_can( 'edit_post', $p->ID );
			}
		);
		return array_values( array_map(
			static function ( $p ) {
				return array(
					'id'     => $p->ID,
					'type'   => $p->post_type,
					'title'  => $p->post_title,
					'status' => $p->post_status,
					'date'   => $p->post_date,
					'link'   => get_permalink( $p ),
				);
			},
			$allowed
		) );
	}

	public static function recent() {
		return array(
			'posts' => self::posts(
				array(
					'numberposts' => 20,
					'post_status' => 'publish',
				)
			),
		);
	}

	public static function drafts() {
		return array(
			'drafts' => self::posts(
				array(
					'numberposts' => 50,
					'post_type'   => array( 'post', 'page' ),
					'post_status' => array( 'draft', 'pending' ),
					'orderby'     => 'modified',
				)
			),
		);
	}

	public static function scheduled() {
		return array(
			'scheduled' => self::posts(
				array(
					'numberposts' => 50,
					'post_type'   => array( 'post', 'page' ),
					'post_status' => 'future',
					'order'       => 'ASC',
				)
			),
		);
	}

	public static function media() {
		return array(
			'media' => array_map(
				static function ( $p ) {
					return array(
						'id'        => $p->ID,
						'title'     => $p->post_title,
						'mime_type' => $p->post_mime_type,
						'url'       => wp_get_attachment_url( $p->ID ),
						'alt'       => get_post_meta( $p->ID, '_wp_attachment_image_alt', true ),
						'date'      => $p->post_date,
					);
				},
				get_posts(
					array(
						'post_type'   => 'attachment',
						'post_status' => 'inherit',
						'numberposts' => 20,
					)
				)
			),
		);
	}

	public static function tool_catalog() {
		$groups = array();
		foreach ( Registry::all() as $spec ) {
			$group = $spec['group'];
			if ( ! isset( $groups[ $group ] ) ) {
				$groups[ $group ] = array(
					'group'     => Registry::GROUPS[ $group ] ?? $group,
					'available' => 0,
					'total'     => 0,
				);
			}
			++$groups[ $group ]['total'];
			if ( '' === Registry::blocked_reason( $spec ) ) {
				++$groups[ $group ]['available'];
			}
		}
		return array( 'groups' => array_values( $groups ) );
	}
}
