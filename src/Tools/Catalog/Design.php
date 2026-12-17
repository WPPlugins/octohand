<?php
/**
 * Block editor design tools: reusable blocks (synced patterns), block theme templates,
 * and global styles.
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Tools\Registry;
use Octohand\Tools\Rest;
use Octohand\Tools\S;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class Design {

	const BLOCKS = '/wp/v2/blocks';

	public static function register() {
		self::blocks();
		self::templates();
		self::styles();
	}

	private static function blocks() {
		$block_id = array( 'block_id' => S::int( 'Reusable block ID.' ) );
		$body     = array(
			'title'   => S::str( 'Title.' ),
			'content' => S::str( 'Block markup, e.g. <!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->.' ),
			'status'  => S::str( 'Status (default publish).', array( 'publish', 'draft' ) ),
			'slug'    => S::str( 'Slug.' ),
		);
		$shape = static function ( $b ) {
			return array(
				'id'      => (int) $b['id'],
				'title'   => Rest::text( $b['title'] ),
				'content' => Rest::text( $b['content'] ),
				'status'  => $b['status'],
				'slug'    => $b['slug'],
				'date'    => $b['date'],
			);
		};

		Registry::add(
			'wp_list_blocks',
			array(
				'group' => 'design',
				'title' => 'List reusable blocks',
				'desc'  => 'Lists reusable blocks (synced patterns). Editing one changes it everywhere it is used.',
				'props' => array(
					'search' => S::str( 'Search text.' ),
					'status' => S::str( 'Status (default publish).', array( 'publish', 'draft', 'trash' ) ),
				) + S::paging(),
				'cap'   => 'edit_posts',
				'run'   => static function ( $a ) use ( $shape ) {
					$params = Rest::pick( $a, array( 'search', 'status', 'per_page', 'page' ) ) + array(
						'per_page' => 10,
						'context'  => 'edit',
					);
					return Rest::listing( self::BLOCKS, $params, 'blocks', $shape );
				},
			)
		);
		Registry::add(
			'wp_get_block',
			array(
				'group'    => 'design',
				'title'    => 'Get reusable block',
				'desc'     => 'Gets one reusable block with its raw block markup.',
				'props'    => $block_id,
				'required' => array( 'block_id' ),
				'cap'      => 'edit_posts',
				'run'      => static function ( $a ) use ( $shape ) {
					return $shape( Rest::get( self::BLOCKS . '/' . $a['block_id'], array( 'context' => 'edit' ) ) );
				},
			)
		);
		Registry::add(
			'wp_create_block',
			array(
				'group'    => 'design',
				'level'    => 'write',
				'title'    => 'Create reusable block',
				'desc'     => 'Creates a reusable block (synced pattern) from block markup. Plain HTML is kept but shows as a Classic block.',
				'props'    => $body,
				'required' => array( 'title', 'content' ),
				'draft'    => true,
				'track'    => array( 'post', 'create', 'id' ),
				'run'      => static function ( $a ) use ( $body, $shape ) {
					return $shape( Rest::post( self::BLOCKS, Rest::pick_filled( $a, array_keys( $body ) ) + array( 'status' => 'publish' ) ) );
				},
			)
		);
		Registry::add(
			'wp_update_block',
			array(
				'group'    => 'design',
				'level'    => 'write',
				'title'    => 'Update reusable block',
				'no_publish' => true,
				'desc'     => 'Changes a reusable block. The change shows up at once in every post that uses it.',
				'props'    => $block_id + $body,
				'required' => array( 'block_id' ),
				'track'    => array( 'post', 'update', 'block_id' ),
				'run'      => static function ( $a ) use ( $body, $shape ) {
					$fields = Rest::pick_filled( $a, array_keys( $body ) );
					if ( ! $fields ) {
						throw new ToolError( 'Nothing to update.' );
					}
					return $shape( Rest::post( self::BLOCKS . '/' . $a['block_id'], $fields ) );
				},
			)
		);
		Registry::add(
			'wp_delete_block',
			array(
				'group'       => 'design',
				'level'       => 'write',
				'title'       => 'Delete reusable block',
				'desc'        => 'Trashes a reusable block, or deletes it permanently with force=true. Posts that embed it will show a "block has been deleted" notice.',
				'props'       => $block_id + array( 'force' => S::bool( 'Delete permanently (default false).' ) ),
				'required'    => array( 'block_id' ),
				'destructive' => true,
				'track'       => array( 'post', 'delete', 'block_id' ),
				'run'         => static function ( $a ) {
					return Common::delete( self::BLOCKS, $a['block_id'], ! empty( $a['force'] ) );
				},
			)
		);
	}

	private static function templates() {
		$type  = array( 'type' => S::str( 'Templates or template parts (header, footer…). Default wp_template.', array( 'wp_template', 'wp_template_part' ) ) );
		$route = static function ( $a ) {
			return isset( $a['type'] ) && 'wp_template_part' === $a['type'] ? '/wp/v2/template-parts' : '/wp/v2/templates';
		};
		$when  = static function () {
			return wp_is_block_theme();
		};

		Registry::add(
			'wp_list_templates',
			array(
				'group' => 'design',
				'title' => 'List templates',
				'desc'  => 'Lists the block theme\'s templates (or template parts) with their IDs, e.g. "twentytwentyfive//single". Only on block themes.',
				'props' => $type + array( 'search' => S::str( 'Filter by text in the title or slug.' ) ),
				'cap'   => 'edit_theme_options',
				'when'  => $when,
				'run'   => static function ( $a ) use ( $route ) {
					$items = (array) Rest::get( $route( $a ), array( 'context' => 'edit' ) );
					$out   = array();
					foreach ( $items as $t ) {
						$title = Rest::text( $t['title'] );
						if ( ! empty( $a['search'] ) && false === stripos( $title . ' ' . $t['slug'], $a['search'] ) ) {
							continue;
						}
						$out[] = array(
							'id'          => $t['id'],
							'slug'        => $t['slug'],
							'title'       => $title,
							'description' => isset( $t['description'] ) ? $t['description'] : '',
							'source'      => $t['source'],
							'area'        => isset( $t['area'] ) ? $t['area'] : null,
						);
					}
					return array(
						'templates' => $out,
						'total'     => count( $out ),
					);
				},
			)
		);
		Registry::add(
			'wp_get_template',
			array(
				'group'    => 'design',
				'title'    => 'Get template',
				'desc'     => 'Gets a template\'s block markup. source "theme" means it comes from the theme files; "custom" means it was edited on this site.',
				'props'    => array( 'template_id' => S::str( 'Template ID, e.g. "twentytwentyfive//single".' ) ) + $type,
				'required' => array( 'template_id' ),
				'cap'      => 'edit_theme_options',
				'when'     => $when,
				'run'      => static function ( $a ) use ( $route ) {
					$t = Rest::get( $route( $a ) . '/' . $a['template_id'], array( 'context' => 'edit' ) );
					return array(
						'id'      => $t['id'],
						'slug'    => $t['slug'],
						'title'   => Rest::text( $t['title'] ),
						'source'  => $t['source'],
						'content' => Rest::text( $t['content'] ),
					);
				},
			)
		);
		Registry::add(
			'wp_update_template',
			array(
				'group'    => 'design',
				'level'    => 'write',
				'title'    => 'Update template',
				'desc'     => 'Replaces a template\'s block markup. The theme file is not changed; the edit is saved on the site and can be undone with wp_rollback_change.',
				'props'    => array(
					'template_id' => S::str( 'Template ID, e.g. "twentytwentyfive//single".' ),
					'content'     => S::str( 'New block markup.' ),
				) + $type,
				'required' => array( 'template_id', 'content' ),
				'cap'      => 'edit_theme_options',
				'when'     => $when,
				'track'    => array( 'template', 'update', 'template_id' ),
				'run'      => static function ( $a ) use ( $route ) {
					$t = Rest::post( $route( $a ) . '/' . $a['template_id'], array( 'content' => $a['content'] ) );
					return array(
						'id'     => $t['id'],
						'source' => $t['source'],
						'saved'  => true,
					);
				},
			)
		);
	}

	private static function styles() {
		$id = static function () {
			if ( ! class_exists( 'WP_Theme_JSON_Resolver' ) ) {
				throw new ToolError( 'Global styles need a block theme.' );
			}
			return \WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
		};

		Registry::add(
			'wp_get_global_styles',
			array(
				'group' => 'design',
				'title' => 'Get global styles',
				'desc'  => 'Gets the site-wide style customisations (colours, typography, spacing) saved over the block theme\'s defaults, plus the theme\'s default palette and font sizes for reference.',
				'cap'   => 'edit_theme_options',
				'when'  => static function () {
					return wp_is_block_theme();
				},
				'run'   => static function () use ( $id ) {
					$post_id = $id();
					$user    = Rest::get( '/wp/v2/global-styles/' . $post_id, array( 'context' => 'edit' ) );
					$theme   = wp_get_global_settings( array(), array( 'origin' => 'theme' ) );
					return array(
						'id'             => (int) $post_id,
						'styles'         => isset( $user['styles'] ) ? $user['styles'] : new \stdClass(),
						'settings'       => isset( $user['settings'] ) ? $user['settings'] : new \stdClass(),
						'theme_palette'  => isset( $theme['color']['palette'] ) ? $theme['color']['palette'] : array(),
						'theme_fontSize' => isset( $theme['typography']['fontSizes'] ) ? $theme['typography']['fontSizes'] : array(),
					);
				},
			)
		);
		Registry::add(
			'wp_update_global_styles',
			array(
				'group' => 'design',
				'level' => 'write',
				'title' => 'Update global styles',
				'desc'  => 'Replaces the site-wide styles and/or settings (theme.json format). Read them first with wp_get_global_styles and send back the full object you want, since each part you pass replaces the old one.',
				'props' => array(
					'styles'   => S::obj( 'theme.json "styles" object.' ),
					'settings' => S::obj( 'theme.json "settings" object.' ),
				),
				'cap'   => 'edit_theme_options',
				'when'  => static function () {
					return wp_is_block_theme();
				},
				'track' => array(
					'post',
					'update',
					static function () use ( $id ) {
						return $id();
					},
				),
				'run'   => static function ( $a ) use ( $id ) {
					$fields = Rest::pick( $a, array( 'styles', 'settings' ) );
					if ( ! $fields ) {
						throw new ToolError( 'Pass styles, settings, or both.' );
					}
					$post_id = $id();
					Rest::post( '/wp/v2/global-styles/' . $post_id, $fields );
					return array(
						'id'    => (int) $post_id,
						'saved' => array_keys( $fields ),
					);
				},
			)
		);
	}
}
