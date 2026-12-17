<?php
/**
 * SEO plugin tools: read and set titles, descriptions, robots and social data for
 * Yoast SEO, Rank Math, All in One SEO, SEOPress, Slim SEO and The SEO Framework.
 *
 * Each plugin keeps its settings in post meta under its own key names (All in One SEO
 * uses its own table); the maps below translate plain field names to those keys.
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Tools\Guard;
use Octohand\Tools\Registry;
use Octohand\Tools\Rest;
use Octohand\Tools\S;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class Seo {

	private static function add( $name, $active, array $spec ) {
		Registry::add(
			$name,
			$spec + array(
				'group' => 'seo',
				'when'  => $active,
				'cap'   => 'read' === ( $spec['level'] ?? 'read' ) ? 'edit_posts' : 'edit_posts',
			)
		);
	}

	/**
	 * SEO settings (including target keywords) are editing data, not public content, so
	 * reading them needs the same right as changing them: edit_post on that item. This also
	 * keeps the settings of another user's password-protected or private post out of reach.
	 * $edit is kept so call sites still say which they mean.
	 */
	private static function post( $id, $edit = false ) {
		$post = get_post( (int) $id );
		if ( ! $post ) {
			throw new ToolError( 'No post with that ID.' );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			throw new ToolError( esc_html( $edit ? 'You are not allowed to edit this item.' : 'You are not allowed to read the SEO settings of this item. That needs permission to edit it.' ) );
		}
		return $post;
	}

	/** A term whose SEO settings the current user may read: it must exist and be editable by them. */
	private static function term( $id, $taxonomy ) {
		$term = Guard::term( $id, $taxonomy );
		if ( ! current_user_can( 'edit_term', $term->term_id ) ) {
			throw new ToolError( 'You are not allowed to read the SEO settings of this term. That needs permission to edit it.' );
		}
		return $term;
	}

	/** Reads meta keys into friendly names. $map: name => meta_key. */
	private static function read_meta( $post_id, array $map, $type = 'post' ) {
		$out = array( $type . '_id' => (int) $post_id );
		foreach ( $map as $name => $key ) {
			$out[ $name ] = get_metadata( $type, $post_id, $key, true );
		}
		return $out;
	}

	/**
	 * These fields bypass the plugins' own save screens, so they are cleaned here the way
	 * those screens would: addresses as URLs, everything else as a single line of text.
	 */
	private static function clean( $name, $value ) {
		if ( ! is_string( $value ) ) {
			return $value;
		}
		if ( preg_match( '/(canonical|image|_url|_uri)$/', $name ) ) {
			return esc_url_raw( $value );
		}
		return sanitize_text_field( $value );
	}

	/** Writes the supplied friendly fields; an empty string clears a field. */
	private static function write_meta( $post_id, array $args, array $map, $type = 'post' ) {
		$changed = array();
		foreach ( $map as $name => $key ) {
			if ( ! array_key_exists( $name, $args ) || null === $args[ $name ] ) {
				continue;
			}
			if ( '' === $args[ $name ] ) {
				delete_metadata( $type, $post_id, $key );
			} else {
				update_metadata( $type, $post_id, $key, wp_slash( self::clean( $name, $args[ $name ] ) ) );
			}
			$changed[] = $name;
		}
		if ( ! $changed ) {
			throw new ToolError( 'Pass at least one field to change.' );
		}
		return $changed;
	}

	/** Fetches a URL's <head> output from a plugin's headless REST route. */
	private static function head( $route, $url ) {
		self::same_site( $url );
		return Rest::get( $route, array( 'url' => $url ) );
	}

	private static function same_site( $url ) {
		if ( wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			throw new ToolError( 'The URL must be on this site.' );
		}
	}

	public static function register() {
		self::yoast();
		self::rank_math();
		self::aioseo();
		self::seopress();
		self::slim_seo();
		self::tsf();
	}

	/* ---------- Yoast SEO ---------- */

	private static function yoast() {
		$active = static function () {
			return defined( 'WPSEO_VERSION' );
		};
		$map = array(
			'seo_title'           => '_yoast_wpseo_title',
			'meta_description'    => '_yoast_wpseo_metadesc',
			'focus_keyword'       => '_yoast_wpseo_focuskw',
			'canonical'           => '_yoast_wpseo_canonical',
			'breadcrumb_title'    => '_yoast_wpseo_bctitle',
			'og_title'            => '_yoast_wpseo_opengraph-title',
			'og_description'      => '_yoast_wpseo_opengraph-description',
			'og_image'            => '_yoast_wpseo_opengraph-image',
			'twitter_title'       => '_yoast_wpseo_twitter-title',
			'twitter_description' => '_yoast_wpseo_twitter-description',
			'twitter_image'       => '_yoast_wpseo_twitter-image',
			'primary_category'    => '_yoast_wpseo_primary_category',
		);

		self::add(
			'wp_yoast_get_post_seo',
			$active,
			array(
				'title'    => 'Yoast: get SEO data',
				'desc'     => 'Reads a post\'s Yoast SEO settings (title template, meta description, focus keyphrase, robots, social) and the final title and description Yoast outputs.',
				'props'    => array( 'post_id' => S::int( 'Post ID of any type.' ) ),
				'required' => array( 'post_id' ),
				'run'      => static function ( $a ) use ( $map ) {
					self::post( $a['post_id'] );
					$out                   = self::read_meta( $a['post_id'], $map );
					$out['noindex']        = '1' === get_post_meta( $a['post_id'], '_yoast_wpseo_meta-robots-noindex', true );
					$out['nofollow']       = '1' === get_post_meta( $a['post_id'], '_yoast_wpseo_meta-robots-nofollow', true );
					$out['is_cornerstone'] = '1' === get_post_meta( $a['post_id'], '_yoast_wpseo_is_cornerstone', true );
					if ( function_exists( 'YoastSEO' ) ) {
						$meta = YoastSEO()->meta->for_post( (int) $a['post_id'] );
						if ( $meta ) {
							$out['rendered'] = array(
								'title'       => $meta->title,
								'description' => $meta->description,
								'canonical'   => $meta->canonical,
								'robots'      => $meta->robots,
							);
						}
					}
					return $out;
				},
			)
		);
		self::add(
			'wp_yoast_update_post_seo',
			$active,
			array(
				'level'    => 'write',
				'title'    => 'Yoast: update SEO data',
				'desc'     => 'Sets a post\'s Yoast SEO fields. Only the fields you pass change; an empty string resets a field to Yoast\'s default. Titles may use Yoast variables like %%title%% %%sep%% %%sitename%%.',
				'props'    => array(
					'post_id'             => S::int( 'Post ID of any type.' ),
					'seo_title'           => S::str( 'SEO title.' ),
					'meta_description'    => S::str( 'Meta description (about 120–160 characters).' ),
					'focus_keyword'       => S::str( 'Focus keyphrase.' ),
					'canonical'           => S::str( 'Canonical URL.' ),
					'breadcrumb_title'    => S::str( 'Title used in breadcrumbs.' ),
					'og_title'            => S::str( 'Facebook / Open Graph title.' ),
					'og_description'      => S::str( 'Open Graph description.' ),
					'og_image'            => S::str( 'Open Graph image URL.' ),
					'twitter_title'       => S::str( 'X (Twitter) title.' ),
					'twitter_description' => S::str( 'X (Twitter) description.' ),
					'twitter_image'       => S::str( 'X (Twitter) image URL.' ),
					'primary_category'    => S::int( 'Primary category ID.' ),
					'noindex'             => S::bool( 'Hide from search engines.' ),
					'nofollow'            => S::bool( 'Tell search engines not to follow links.' ),
					'is_cornerstone'      => S::bool( 'Mark as cornerstone content.' ),
				),
				'required' => array( 'post_id' ),
				'track'    => array( 'post', 'update', 'post_id' ),
				'run'      => static function ( $a ) use ( $map ) {
					self::post( $a['post_id'], true );
					$flags = array(
						'noindex'        => '_yoast_wpseo_meta-robots-noindex',
						'nofollow'       => '_yoast_wpseo_meta-robots-nofollow',
						'is_cornerstone' => '_yoast_wpseo_is_cornerstone',
					);
					foreach ( $flags as $name => $key ) {
						if ( isset( $a[ $name ] ) ) {
							$a[ $name ] = $a[ $name ] ? '1' : '0';
							$map[ $name ] = $key;
						}
					}
					$changed = self::write_meta( $a['post_id'], $a, $map );
					clean_post_cache( (int) $a['post_id'] );
					return array(
						'post_id' => (int) $a['post_id'],
						'updated' => $changed,
					);
				},
			)
		);
		self::add(
			'wp_yoast_get_head',
			$active,
			array(
				'title'    => 'Yoast: get page head',
				'desc'     => 'Returns the full SEO <head> Yoast outputs for any URL on this site (title, meta, canonical, Open Graph, schema JSON-LD), as search engines see it.',
				'props'    => array( 'url' => S::str( 'Full URL on this site.' ) ),
				'required' => array( 'url' ),
				'run'      => static function ( $a ) {
					self::same_site( $a['url'] );
					list( $status, $data ) = Rest::raw_get( '/yoast/v1/get_head', array( 'url' => $a['url'] ) );
					$out = array(
						'url'    => $a['url'],
						'status' => (int) ( $data['status'] ?? $status ),
						'head'   => $data['html'] ?? '',
						'json'   => $data['json'] ?? null,
					);
					if ( 404 === $out['status'] ) {
						$out['note'] = 'Yoast answered as if this URL does not exist. If the page is live, Yoast has probably not indexed it yet: run Yoast SEO → Tools → Optimize SEO data, then try again.';
					}
					return $out;
				},
			)
		);
	}

	/* ---------- Rank Math ---------- */

	private static function rank_math() {
		$active = static function () {
			return class_exists( 'RankMath' );
		};
		$map = array(
			'title'               => 'rank_math_title',
			'description'         => 'rank_math_description',
			'focus_keyword'       => 'rank_math_focus_keyword',
			'canonical_url'       => 'rank_math_canonical_url',
			'facebook_title'      => 'rank_math_facebook_title',
			'facebook_description' => 'rank_math_facebook_description',
			'facebook_image'      => 'rank_math_facebook_image',
			'twitter_title'       => 'rank_math_twitter_title',
			'twitter_description' => 'rank_math_twitter_description',
			'twitter_image'       => 'rank_math_twitter_image',
			'primary_category'    => 'rank_math_primary_category',
		);

		self::add(
			'wp_rm_get_post_seo',
			$active,
			array(
				'title'    => 'Rank Math: get SEO data',
				'desc'     => 'Reads a post\'s Rank Math settings: title, description, focus keywords, canonical, robots, social and the SEO score.',
				'props'    => array( 'post_id' => S::int( 'Post ID of any type.' ) ),
				'required' => array( 'post_id' ),
				'run'      => static function ( $a ) use ( $map ) {
					self::post( $a['post_id'] );
					$out                   = self::read_meta( $a['post_id'], $map );
					$out['robots']         = array_values( (array) get_post_meta( $a['post_id'], 'rank_math_robots', true ) );
					$out['pillar_content'] = 'on' === get_post_meta( $a['post_id'], 'rank_math_pillar_content', true );
					$out['seo_score']      = (int) get_post_meta( $a['post_id'], 'rank_math_seo_score', true );
					return $out;
				},
			)
		);
		self::add(
			'wp_rm_update_post_seo',
			$active,
			array(
				'level'    => 'write',
				'title'    => 'Rank Math: update SEO data',
				'desc'     => 'Sets a post\'s Rank Math fields. Only the fields you pass change; an empty string resets a field. focus_keyword takes several keywords separated by commas, the first being the main one.',
				'props'    => array(
					'post_id'              => S::int( 'Post ID of any type.' ),
					'title'                => S::str( 'SEO title. Variables like %title% %sep% %sitename% work.' ),
					'description'          => S::str( 'Meta description.' ),
					'focus_keyword'        => S::str( 'Focus keywords, comma separated.' ),
					'canonical_url'        => S::str( 'Canonical URL.' ),
					'robots'               => S::strs( 'Robots directives, e.g. ["index","follow"] or ["noindex"]. Replaces the current list.' ),
					'facebook_title'       => S::str( 'Facebook title.' ),
					'facebook_description' => S::str( 'Facebook description.' ),
					'facebook_image'       => S::str( 'Facebook image URL.' ),
					'twitter_title'        => S::str( 'X (Twitter) title. Also sets the X card to use its own data.' ),
					'twitter_description'  => S::str( 'X (Twitter) description.' ),
					'twitter_image'        => S::str( 'X (Twitter) image URL.' ),
					'primary_category'     => S::int( 'Primary category ID.' ),
					'pillar_content'       => S::bool( 'Mark as pillar content.' ),
				),
				'required' => array( 'post_id' ),
				'track'    => array( 'post', 'update', 'post_id' ),
				'run'      => static function ( $a ) use ( $map ) {
					self::post( $a['post_id'], true );
					$extra = array();
					if ( isset( $a['robots'] ) ) {
						$allowed = array( 'index', 'noindex', 'follow', 'nofollow', 'noarchive', 'noimageindex', 'nosnippet' );
						update_post_meta( $a['post_id'], 'rank_math_robots', array_values( array_intersect( $a['robots'], $allowed ) ) );
						$extra[] = 'robots';
					}
					if ( isset( $a['pillar_content'] ) ) {
						$a['pillar_content'] ? update_post_meta( $a['post_id'], 'rank_math_pillar_content', 'on' ) : delete_post_meta( $a['post_id'], 'rank_math_pillar_content' );
						$extra[] = 'pillar_content';
					}
					if ( ! empty( $a['twitter_title'] ) || ! empty( $a['twitter_description'] ) || ! empty( $a['twitter_image'] ) ) {
						update_post_meta( $a['post_id'], 'rank_math_twitter_use_facebook', 'off' );
					}
					$changed = $extra;
					try {
						$changed = array_merge( self::write_meta( $a['post_id'], $a, $map ), $extra );
					} catch ( ToolError $e ) {
						if ( ! $extra ) {
							throw $e; // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- tool errors are sent as JSON, not HTML; messages are escaped where they are created.
						}
					}
					return array(
						'post_id' => (int) $a['post_id'],
						'updated' => $changed,
					);
				},
			)
		);
		self::add(
			'wp_rm_get_head',
			$active,
			array(
				'title'    => 'Rank Math: get page head',
				'desc'     => 'Returns the SEO <head> Rank Math outputs for any URL on this site. Needs Rank Math → General Settings → Others → "Headless CMS Support" switched on.',
				'props'    => array( 'url' => S::str( 'Full URL on this site.' ) ),
				'required' => array( 'url' ),
				'run'      => static function ( $a ) {
					try {
						$data = self::head( '/rankmath/v1/getHead', $a['url'] );
					} catch ( ToolError $e ) {
						if ( 404 === ( $e->details['status'] ?? 0 ) ) {
							throw new ToolError( 'Rank Math\'s head endpoint is off. Turn on Rank Math → General Settings → Others → "Headless CMS Support", then try again.' );
						}
						throw $e; // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- tool errors are sent as JSON, not HTML; messages are escaped where they are created.
					}
					return array(
						'url'  => $a['url'],
						'head' => $data['head'] ?? '',
					);
				},
			)
		);
	}

	/* ---------- All in One SEO ---------- */

	const AIOSEO_FIELDS = array( 'title', 'description', 'canonical_url', 'og_title', 'og_description', 'og_object_type', 'og_image_type', 'og_image_custom_url', 'og_article_section', 'twitter_title', 'twitter_description', 'twitter_use_og', 'robots_default', 'robots_noindex', 'robots_nofollow', 'pillar_content' );

	/** AIOSEO returns JSON columns either as strings or already decoded; normalise to an array. */
	private static function decode( $value ) {
		if ( is_string( $value ) ) {
			$value = json_decode( $value, true );
		}
		return is_array( $value ) || is_object( $value ) ? json_decode( wp_json_encode( $value ), true ) : array();
	}

	public static function aioseo_active() {
		return function_exists( 'aioseo' ) && class_exists( '\AIOSEO\Plugin\Common\Models\Post' );
	}

	/** All in One SEO data for a post as a plain array (also used by the change history). */
	public static function aioseo_state( $post_id ) {
		$model = \AIOSEO\Plugin\Common\Models\Post::getPost( (int) $post_id );
		$out   = array();
		foreach ( self::AIOSEO_FIELDS as $field ) {
			$out[ $field ] = isset( $model->$field ) ? $model->$field : null;
		}
		$phrases              = self::decode( $model->keyphrases ?? '' );
		$out['focus_keyword'] = $phrases['focus']['keyphrase'] ?? '';
		return $out;
	}

	public static function aioseo_save( $post_id, array $data ) {
		if ( isset( $data['focus_keyword'] ) ) {
			$model              = \AIOSEO\Plugin\Common\Models\Post::getPost( (int) $post_id );
			$phrases            = self::decode( $model->keyphrases ?? '' );
			$phrases            = is_array( $phrases ) ? $phrases : array( 'focus' => array(), 'additional' => array() );
			$phrases['focus']   = array( 'keyphrase' => $data['focus_keyword'] );
			$data['keyphrases'] = $phrases;
			unset( $data['focus_keyword'] );
		}
		$error = \AIOSEO\Plugin\Common\Models\Post::savePost( (int) $post_id, $data );
		if ( is_string( $error ) && '' !== $error ) {
			throw new ToolError( esc_html( 'All in One SEO could not save: ' . $error ) );
		}
	}

	private static function aioseo() {
		$active = array( __CLASS__, 'aioseo_active' );

		self::add(
			'wp_aioseo_get_post_seo',
			$active,
			array(
				'title'    => 'All in One SEO: get SEO data',
				'desc'     => 'Reads a post\'s All in One SEO settings: title, description, focus keyphrase, canonical, robots and social.',
				'props'    => array( 'post_id' => S::int( 'Post ID of any type.' ) ),
				'required' => array( 'post_id' ),
				'run'      => static function ( $a ) {
					self::post( $a['post_id'] );
					return array( 'post_id' => (int) $a['post_id'] ) + self::aioseo_state( $a['post_id'] );
				},
			)
		);
		self::add(
			'wp_aioseo_update_post_seo',
			$active,
			array(
				'level'    => 'write',
				'title'    => 'All in One SEO: update SEO data',
				'desc'     => 'Sets a post\'s All in One SEO fields. Only the fields you pass change. For robots_noindex and robots_nofollow to apply, set robots_default=false.',
				'props'    => array(
					'post_id'             => S::int( 'Post ID of any type.' ),
					'title'               => S::str( 'SEO title. Smart tags like #post_title #separator_sa #site_title work.' ),
					'description'         => S::str( 'Meta description.' ),
					'focus_keyword'       => S::str( 'Focus keyphrase.' ),
					'canonical_url'       => S::str( 'Canonical URL.' ),
					'og_title'            => S::str( 'Facebook title.' ),
					'og_description'      => S::str( 'Facebook description.' ),
					'og_object_type'      => S::str( 'Open Graph type, e.g. article.' ),
					'og_image_type'       => S::str( 'Image source, e.g. default, featured, custom_image.' ),
					'og_image_custom_url' => S::str( 'Custom Open Graph image URL (with og_image_type=custom_image).' ),
					'og_article_section'  => S::str( 'Article section.' ),
					'twitter_title'       => S::str( 'X (Twitter) title.' ),
					'twitter_description' => S::str( 'X (Twitter) description.' ),
					'twitter_use_og'      => S::bool( 'Reuse the Facebook data for X.' ),
					'robots_default'      => S::bool( 'Use the default robots settings.' ),
					'robots_noindex'      => S::bool( 'Hide from search engines.' ),
					'robots_nofollow'     => S::bool( 'Do not follow links.' ),
					'pillar_content'      => S::bool( 'Mark as cornerstone content.' ),
				),
				'required' => array( 'post_id' ),
				'track'    => array( 'aioseo', 'update', 'post_id' ),
				'run'      => static function ( $a ) {
					self::post( $a['post_id'], true );
					$data = Rest::pick( $a, array_merge( self::AIOSEO_FIELDS, array( 'focus_keyword' ) ) );
					if ( ! $data ) {
						throw new ToolError( 'Pass at least one field to change.' );
					}
					self::aioseo_save( $a['post_id'], $data );
					return array(
						'post_id' => (int) $a['post_id'],
						'updated' => array_keys( $data ),
					);
				},
			)
		);
		self::add(
			'wp_aioseo_get_breadcrumb',
			$active,
			array(
				'title'    => 'All in One SEO: get breadcrumb trail',
				'desc'     => 'Returns the breadcrumb trail All in One SEO builds for a post or page (label and link of each step).',
				'props'    => array( 'post_id' => S::int( 'Post ID of any type.' ) ),
				'required' => array( 'post_id' ),
				'run'      => static function ( $a ) {
					$post   = self::post( $a['post_id'] );
					$crumbs = aioseo()->breadcrumbs->buildBreadcrumbs( 'page' === $post->post_type ? 'page' : 'single', $post );
					return array(
						'post_id' => $post->ID,
						'trail'   => array_values(
							array_map(
								static function ( $c ) {
									return array(
										'label' => wp_strip_all_tags( (string) ( $c['label'] ?? '' ) ),
										'link'  => $c['link'] ?? '',
									);
								},
								array_filter( (array) $crumbs, 'is_array' )
							)
						),
					);
				},
			)
		);
	}

	/* ---------- SEOPress ---------- */

	private static function seopress() {
		$active = static function () {
			return defined( 'SEOPRESS_VERSION' );
		};
		$main   = array(
			'title'       => '_seopress_titles_title',
			'description' => '_seopress_titles_desc',
		);
		$robots = array(
			'canonical'   => '_seopress_robots_canonical',
			'primary_cat' => '_seopress_robots_primary_cat',
			'breadcrumbs' => '_seopress_robots_breadcrumbs',
		);
		$flags  = array(
			'noindex'        => '_seopress_robots_index',
			'nofollow'       => '_seopress_robots_follow',
			'no_image_index' => '_seopress_robots_imageindex',
			'no_snippet'     => '_seopress_robots_snippet',
		);
		$social = array(
			'og_title'            => '_seopress_social_fb_title',
			'og_description'      => '_seopress_social_fb_desc',
			'og_image'            => '_seopress_social_fb_img',
			'twitter_title'       => '_seopress_social_twitter_title',
			'twitter_description' => '_seopress_social_twitter_desc',
			'twitter_image'       => '_seopress_social_twitter_img',
		);
		$read = static function ( $id, $type ) use ( $main, $robots, $flags, $social ) {
			$out = self::read_meta( $id, $main + $robots + $social, $type );
			foreach ( $flags as $name => $key ) {
				$out[ $name ] = 'yes' === get_metadata( $type, $id, $key, true );
			}
			if ( 'post' === $type ) {
				$out['target_keywords'] = get_post_meta( $id, '_seopress_analysis_target_kw', true );
			}
			return $out;
		};
		$post_id = array( 'post_id' => S::int( 'Post ID of any type.' ) );

		self::add(
			'wp_seopress_get_post_seo',
			$active,
			array(
				'title'    => 'SEOPress: get SEO data',
				'desc'     => 'Reads a post\'s SEOPress settings: title, description, robots, canonical, social and target keywords.',
				'props'    => $post_id,
				'required' => array( 'post_id' ),
				'run'      => static function ( $a ) use ( $read ) {
					self::post( $a['post_id'] );
					return $read( (int) $a['post_id'], 'post' );
				},
			)
		);
		self::add(
			'wp_seopress_get_term_seo',
			$active,
			array(
				'title'    => 'SEOPress: get term SEO data',
				'desc'     => 'Reads the SEOPress settings of a category, tag or custom term.',
				'props'    => array(
					'term_id'  => S::int( 'Term ID.' ),
					'taxonomy' => S::str( 'Taxonomy slug.' ),
				),
				'required' => array( 'term_id', 'taxonomy' ),
				'run'      => static function ( $a ) use ( $read ) {
					$term = self::term( $a['term_id'], $a['taxonomy'] );
					return $read( (int) $term->term_id, 'term' );
				},
			)
		);
		self::add(
			'wp_seopress_get_content_analysis',
			$active,
			array(
				'title'    => 'SEOPress: get content analysis',
				'desc'     => 'Returns SEOPress\'s content analysis for a post: keyword use, headings, images, links, readability checks.',
				'props'    => $post_id,
				'required' => array( 'post_id' ),
				'run'      => static function ( $a ) {
					self::post( $a['post_id'] );
					return WooCommerce::clean( (array) Rest::get( '/seopress/v1/posts/' . (int) $a['post_id'] . '/content-analysis' ) );
				},
			)
		);
		self::add(
			'wp_seopress_update_post_title_desc',
			$active,
			array(
				'level'    => 'write',
				'title'    => 'SEOPress: update title and description',
				'desc'     => 'Sets a post\'s SEOPress title and meta description. An empty string resets to the default.',
				'props'    => $post_id + array(
					'title'       => S::str( 'SEO title. Variables like %%post_title%% %%sep%% %%sitetitle%% work.' ),
					'description' => S::str( 'Meta description.' ),
				),
				'required' => array( 'post_id' ),
				'track'    => array( 'post', 'update', 'post_id' ),
				'run'      => static function ( $a ) use ( $main ) {
					self::post( $a['post_id'], true );
					return array(
						'post_id' => (int) $a['post_id'],
						'updated' => self::write_meta( $a['post_id'], $a, $main ),
					);
				},
			)
		);
		self::add(
			'wp_seopress_update_post_robots',
			$active,
			array(
				'level'    => 'write',
				'title'    => 'SEOPress: update robots and canonical',
				'desc'     => 'Sets a post\'s SEOPress robots flags, canonical URL, primary category and breadcrumb title.',
				'props'    => $post_id + array(
					'noindex'        => S::bool( 'Hide from search engines.' ),
					'nofollow'       => S::bool( 'Do not follow links.' ),
					'no_image_index' => S::bool( 'Do not index images.' ),
					'no_snippet'     => S::bool( 'No text snippet in results.' ),
					'canonical'      => S::str( 'Canonical URL.' ),
					'primary_cat'    => S::int( 'Primary category ID.' ),
					'breadcrumbs'    => S::str( 'Custom breadcrumb title.' ),
				),
				'required' => array( 'post_id' ),
				'track'    => array( 'post', 'update', 'post_id' ),
				'run'      => static function ( $a ) use ( $robots, $flags ) {
					self::post( $a['post_id'], true );
					foreach ( $flags as $name => $key ) {
						if ( isset( $a[ $name ] ) ) {
							$a[ $name ]     = $a[ $name ] ? 'yes' : '';
							$robots[ $name ] = $key;
						}
					}
					return array(
						'post_id' => (int) $a['post_id'],
						'updated' => self::write_meta( $a['post_id'], $a, $robots ),
					);
				},
			)
		);
		self::add(
			'wp_seopress_update_post_social',
			$active,
			array(
				'level'    => 'write',
				'title'    => 'SEOPress: update social data',
				'desc'     => 'Sets a post\'s Facebook and X (Twitter) title, description and image in SEOPress.',
				'props'    => $post_id + array(
					'og_title'            => S::str( 'Facebook title.' ),
					'og_description'      => S::str( 'Facebook description.' ),
					'og_image'            => S::str( 'Facebook image URL.' ),
					'twitter_title'       => S::str( 'X title.' ),
					'twitter_description' => S::str( 'X description.' ),
					'twitter_image'       => S::str( 'X image URL.' ),
				),
				'required' => array( 'post_id' ),
				'track'    => array( 'post', 'update', 'post_id' ),
				'run'      => static function ( $a ) use ( $social ) {
					self::post( $a['post_id'], true );
					return array(
						'post_id' => (int) $a['post_id'],
						'updated' => self::write_meta( $a['post_id'], $a, $social ),
					);
				},
			)
		);
		self::add(
			'wp_seopress_update_post_keywords',
			$active,
			array(
				'level'    => 'write',
				'title'    => 'SEOPress: update target keywords',
				'desc'     => 'Sets the target keywords SEOPress analyses a post against, comma separated.',
				'props'    => $post_id + array( 'target_keywords' => S::str( 'Keywords, comma separated.' ) ),
				'required' => array( 'post_id', 'target_keywords' ),
				'track'    => array( 'post', 'update', 'post_id' ),
				'run'      => static function ( $a ) {
					self::post( $a['post_id'], true );
					return array(
						'post_id' => (int) $a['post_id'],
						'updated' => self::write_meta( $a['post_id'], $a, array( 'target_keywords' => '_seopress_analysis_target_kw' ) ),
					);
				},
			)
		);
	}

	/* ---------- Slim SEO ---------- */

	private static function slim_seo() {
		$active = static function () {
			return defined( 'SLIM_SEO_VER' ) || class_exists( '\SlimSEO\Plugin' );
		};
		$fields = array( 'title', 'description', 'canonical', 'facebook_image', 'twitter_image' );

		self::add(
			'wp_slimseo_get_post_seo',
			$active,
			array(
				'title'    => 'Slim SEO: get SEO data',
				'desc'     => 'Reads a post\'s Slim SEO title, description, canonical, noindex and social images.',
				'props'    => array( 'post_id' => S::int( 'Post ID of any type.' ) ),
				'required' => array( 'post_id' ),
				'run'      => static function ( $a ) use ( $fields ) {
					self::post( $a['post_id'] );
					$data = (array) get_post_meta( $a['post_id'], 'slim_seo', true );
					$out  = array( 'post_id' => (int) $a['post_id'] );
					foreach ( $fields as $f ) {
						$out[ $f ] = $data[ $f ] ?? '';
					}
					$out['noindex'] = ! empty( $data['noindex'] );
					return $out;
				},
			)
		);
		self::add(
			'wp_slimseo_update_post_seo',
			$active,
			array(
				'level'    => 'write',
				'title'    => 'Slim SEO: update SEO data',
				'desc'     => 'Sets a post\'s Slim SEO fields. Only the fields you pass change; an empty string clears one.',
				'props'    => array(
					'post_id'        => S::int( 'Post ID of any type.' ),
					'title'          => S::str( 'SEO title.' ),
					'description'    => S::str( 'Meta description.' ),
					'canonical'      => S::str( 'Canonical URL.' ),
					'facebook_image' => S::str( 'Facebook image URL.' ),
					'twitter_image'  => S::str( 'X (Twitter) image URL.' ),
					'noindex'        => S::bool( 'Hide from search engines.' ),
				),
				'required' => array( 'post_id' ),
				'track'    => array( 'post', 'update', 'post_id' ),
				'run'      => static function ( $a ) use ( $fields ) {
					self::post( $a['post_id'], true );
					$data    = array_filter( (array) get_post_meta( $a['post_id'], 'slim_seo', true ) );
					$changed = array();
					foreach ( $fields as $f ) {
						if ( isset( $a[ $f ] ) ) {
							$data[ $f ] = $a[ $f ];
							$changed[]  = $f;
						}
					}
					if ( isset( $a['noindex'] ) ) {
						$data['noindex'] = $a['noindex'] ? 1 : 0;
						$changed[]       = 'noindex';
					}
					if ( ! $changed ) {
						throw new ToolError( 'Pass at least one field to change.' );
					}
					update_post_meta( $a['post_id'], 'slim_seo', array_filter( $data ) );
					return array(
						'post_id' => (int) $a['post_id'],
						'updated' => $changed,
					);
				},
			)
		);
	}

	/* ---------- The SEO Framework ---------- */

	private static function tsf() {
		$active = static function () {
			return function_exists( 'tsf' ) || function_exists( 'the_seo_framework' );
		};
		$map    = array(
			'title'               => '_genesis_title',
			'description'         => '_genesis_description',
			'canonical'           => '_genesis_canonical_uri',
			'og_title'            => '_open_graph_title',
			'og_description'      => '_open_graph_description',
			'twitter_title'       => '_twitter_title',
			'twitter_description' => '_twitter_description',
			'social_image_url'    => '_social_image_url',
		);
		$robots = array(
			'noindex'   => '_genesis_noindex',
			'nofollow'  => '_genesis_nofollow',
			'noarchive' => '_genesis_noarchive',
		);

		self::add(
			'wp_tsf_get_post_seo',
			$active,
			array(
				'title'    => 'The SEO Framework: get SEO data',
				'desc'     => 'Reads a post\'s The SEO Framework settings. Robots values: 1 = on (e.g. noindex), -1 = forced off, 0 = site default.',
				'props'    => array( 'post_id' => S::int( 'Post ID of any type.' ) ),
				'required' => array( 'post_id' ),
				'run'      => static function ( $a ) use ( $map, $robots ) {
					self::post( $a['post_id'] );
					$out = self::read_meta( $a['post_id'], $map );
					foreach ( $robots as $name => $key ) {
						$out[ $name ] = (int) get_post_meta( $a['post_id'], $key, true );
					}
					return $out;
				},
			)
		);
		self::add(
			'wp_tsf_update_post_seo',
			$active,
			array(
				'level'    => 'write',
				'title'    => 'The SEO Framework: update SEO data',
				'desc'     => 'Sets a post\'s The SEO Framework fields. Only the fields you pass change. Robots fields take 1 (on), -1 (forced off) or 0 (site default).',
				'props'    => array(
					'post_id'             => S::int( 'Post ID of any type.' ),
					'title'               => S::str( 'SEO title.' ),
					'description'         => S::str( 'Meta description.' ),
					'canonical'           => S::str( 'Canonical URL.' ),
					'og_title'            => S::str( 'Open Graph title.' ),
					'og_description'      => S::str( 'Open Graph description.' ),
					'twitter_title'       => S::str( 'X (Twitter) title.' ),
					'twitter_description' => S::str( 'X (Twitter) description.' ),
					'social_image_url'    => S::str( 'Social image URL.' ),
					'noindex'             => S::int( 'noindex: 1, -1 or 0.', -1, 1 ),
					'nofollow'            => S::int( 'nofollow: 1, -1 or 0.', -1, 1 ),
					'noarchive'           => S::int( 'noarchive: 1, -1 or 0.', -1, 1 ),
				),
				'required' => array( 'post_id' ),
				'track'    => array( 'post', 'update', 'post_id' ),
				'run'      => static function ( $a ) use ( $map, $robots ) {
					self::post( $a['post_id'], true );
					foreach ( $robots as $name => $key ) {
						if ( isset( $a[ $name ] ) ) {
							$a[ $name ] = 0 === (int) $a[ $name ] ? '' : (string) (int) $a[ $name ];
						}
					}
					return array(
						'post_id' => (int) $a['post_id'],
						'updated' => self::write_meta( $a['post_id'], $a, $map + $robots ),
					);
				},
			)
		);
	}
}
