<?php
/**
 * Holds every tool definition and runs tool calls.
 *
 * A tool is a plain array:
 *
 *   group       Where it appears on the Tools screen, e.g. "posts".
 *   level       read | write — which token scope may call it.
 *   title       Short human name.
 *   desc        What the AI reads to decide when to use it.
 *   props       Input properties (see S), and 'required' lists the mandatory ones.
 *   run         callable( array $args ) returning the result.
 *   cap         Capability the user needs to see it. Defaults by level.
 *   when        Optional callable; the tool only exists while it returns true
 *               (e.g. WooCommerce is active).
 *   destructive Marks deletes, so clients can ask before running them.
 *   draft       Forces status=draft when the "force draft" setting is on.
 *   no_publish  With that setting on, refuses status publish/future, and in a batch
 *               saves every created item as a draft (see drafts_only()).
 *   track       array( type, action, id ) for change history — see History\Recorder.
 *
 * @package Octohand
 */

namespace Octohand\Tools;

use Octohand\Activity;
use Octohand\Auth\Caller;
use Octohand\History\Recorder;
use Octohand\Settings;

defined( 'ABSPATH' ) || exit;

final class Registry {

	const CATALOGS = array(
		Catalog\Posts::class,
		Catalog\Pages::class,
		Catalog\CustomTypes::class,
		Catalog\Revisions::class,
		Catalog\Meta::class,
		Catalog\Media::class,
		Catalog\Taxonomies::class,
		Catalog\Comments::class,
		Catalog\Menus::class,
		Catalog\Design::class,
		Catalog\Site::class,
		Catalog\History::class,
		Catalog\WooCommerce::class,
		Catalog\CustomFields::class,
		Catalog\Events::class,
		Catalog\BuddyPress::class,
		Catalog\Seo::class,
	);

	const GROUPS = array(
		'posts'       => 'Posts',
		'pages'       => 'Pages',
		'cpt'         => 'Custom post types',
		'revisions'   => 'Revisions',
		'meta'        => 'Custom fields (meta)',
		'media'       => 'Media library',
		'taxonomies'  => 'Categories, tags & terms',
		'comments'    => 'Comments',
		'menus'       => 'Menus',
		'design'      => 'Blocks, templates & styles',
		'site'        => 'Site & theme',
		'history'     => 'Change history & undo',
		'woocommerce' => 'WooCommerce',
		'acf'         => 'Advanced Custom Fields',
		'events'      => 'The Events Calendar',
		'buddypress'  => 'BuddyPress',
		'seo'         => 'SEO plugins',
	);

	/** @var array<string,array>|null */
	private static $tools = null;

	public static function add( $name, array $spec ) {
		$spec['name'] = $name;
		$spec        += array(
			'level'       => 'read',
			'props'       => array(),
			'required'    => array(),
			'destructive' => false,
		);
		self::$tools[ $name ] = $spec;
	}

	/** Every defined tool, whether or not it is currently usable. */
	public static function all() {
		if ( null === self::$tools ) {
			self::$tools = array();
			foreach ( self::CATALOGS as $catalog ) {
				$catalog::register();
			}
			do_action( 'octohand_register_tools' );
		}
		return self::$tools;
	}

	public static function get( $name ) {
		$all = self::all();
		return isset( $all[ $name ] ) ? $all[ $name ] : null;
	}

	/** True when the tool's plugin or service is present on this site. */
	public static function available( array $spec ) {
		return empty( $spec['when'] ) || (bool) call_user_func( $spec['when'] );
	}

	public static function capability( array $spec ) {
		if ( ! empty( $spec['cap'] ) ) {
			return $spec['cap'];
		}
		$defaults = array(
			'read'  => 'read',
			'write' => 'edit_posts',
		);
		return $defaults[ $spec['level'] ];
	}

	private static function user_can_use( array $spec ) {
		return current_user_can( self::capability( $spec ) );
	}

	/** Why a tool cannot be used right now, or '' when it can. */
	public static function blocked_reason( array $spec ) {
		if ( ! Settings::tool_enabled( $spec['name'], $spec['group'] ) ) {
			return 'This tool is turned off in Octohand → Tools.';
		}
		if ( ! self::available( $spec ) ) {
			return 'The plugin or service this tool needs is not set up on this site.';
		}
		if ( ! Caller::has_scope( $spec['level'] ) ) {
			return sprintf( 'This connection was not granted "%s" access.', $spec['level'] );
		}
		if ( ! self::user_can_use( $spec ) ) {
			return 'Your WordPress account does not have permission to use this tool.';
		}
		return '';
	}

	/** Tools the current caller may see, in MCP tools/list format. */
	public static function listing() {
		$out = array();
		foreach ( self::all() as $spec ) {
			if ( '' === self::blocked_reason( $spec ) ) {
				$out[] = self::describe( $spec );
			}
		}
		return $out;
	}

	public static function describe( array $spec ) {
		$schema = array(
			'type'       => 'object',
			'properties' => $spec['props'] ? $spec['props'] : new \stdClass(),
		);
		if ( $spec['required'] ) {
			$schema['required'] = array_values( $spec['required'] );
		}
		return array(
			'name'        => $spec['name'],
			'title'       => $spec['title'],
			'description' => $spec['desc'],
			'inputSchema' => $schema,
			'annotations' => array(
				'title'           => $spec['title'],
				'readOnlyHint'    => 'read' === $spec['level'],
				'destructiveHint' => (bool) $spec['destructive'],
				'openWorldHint'   => false,
			),
		);
	}

	/**
	 * Runs one tool call and returns the MCP result object. Failures come back as a result
	 * with isError set, which is what the MCP spec asks for, so the AI can read and react.
	 */
	public static function call( $name, $args ) {
		$spec = self::get( $name );
		if ( ! $spec ) {
			return null;
		}
		$args    = is_array( $args ) ? $args : array();
		$started = microtime( true );
		$change  = null;

		try {
			$reason = self::blocked_reason( $spec );
			if ( '' !== $reason ) {
				throw new ToolError( esc_html( $reason ) );
			}
			$args = self::validate( $spec, $args );
			$args = self::drafts_only( $spec, $args );

			$change = Recorder::begin( $spec, $args );
			$result = call_user_func( $spec['run'], $args );
			$status = 'ok';
			$error  = '';
		} catch ( ToolError $e ) {
			$status = 'error';
			$error  = $e->getMessage();
			$result = array( 'error' => $error ) + $e->details;
		} catch ( \Throwable $e ) {
			$status = 'error';
			$error  = 'The tool failed unexpectedly: ' . $e->getMessage();
			$result = array( 'error' => $error );
		}

		$activity_id = Activity::log( $name, $args, $status, $error, (int) round( ( microtime( true ) - $started ) * 1000 ) );
		if ( $change && 'ok' === $status ) {
			$result = Recorder::finish( $change, $args, $result, $activity_id );
		}

		return self::result( $result, 'error' === $status );
	}

	/**
	 * Drafts-only mode. New items are saved as drafts, and no tool can publish or
	 * schedule anything: not a single create, not an update of an existing draft,
	 * and not the items of a batch call.
	 */
	private static function drafts_only( array $spec, array $args ) {
		if ( ! Settings::get( 'force_draft' ) ) {
			return $args;
		}
		if ( ! empty( $spec['draft'] ) ) {
			$args['status'] = 'draft';
		}
		if ( empty( $spec['no_publish'] ) ) {
			return $args;
		}
		self::refuse_publish( $args );
		if ( isset( $args['create'] ) && is_array( $args['create'] ) ) {
			foreach ( $args['create'] as $i => $item ) {
				if ( is_array( $item ) ) {
					$args['create'][ $i ]['status'] = 'draft';
				}
			}
		}
		if ( isset( $args['update'] ) && is_array( $args['update'] ) ) {
			foreach ( $args['update'] as $item ) {
				if ( is_array( $item ) ) {
					self::refuse_publish( $item );
				}
			}
		}
		return $args;
	}

	private static function refuse_publish( array $item ) {
		if ( isset( $item['status'] ) && in_array( $item['status'], array( 'publish', 'future' ), true ) ) {
			throw new ToolError( 'Drafts-only mode is on (Octohand > Settings), so nothing can be published or scheduled from your AI app. Save it as a draft and publish it yourself in WordPress.' );
		}
	}

	public static function result( $data, $is_error = false ) {
		$json   = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR );
		$result = array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => false === $json ? '' : $json,
				),
			),
			'isError' => $is_error,
		);
		if ( is_array( $data ) && ! wp_is_numeric_array( $data ) && $data ) {
			$result['structuredContent'] = $data;
		}
		return $result;
	}

	/**
	 * Checks arguments against the tool's schema with WordPress's own JSON Schema
	 * validator, then coerces them ("5" → 5, "true" → true) the same way.
	 */
	private static function validate( array $spec, array $args ) {
		foreach ( $spec['required'] as $key ) {
			if ( ! array_key_exists( $key, $args ) || null === $args[ $key ] || '' === $args[ $key ] ) {
				throw new ToolError( esc_html( sprintf( 'Missing required argument "%s".', $key ) ) );
			}
		}
		foreach ( $spec['props'] as $key => $schema ) {
			if ( ! array_key_exists( $key, $args ) || null === $args[ $key ] ) {
				continue;
			}
			$valid = rest_validate_value_from_schema( $args[ $key ], $schema, $key );
			if ( is_wp_error( $valid ) ) {
				throw new ToolError( esc_html( wp_strip_all_tags( $valid->get_error_message() ) ) );
			}
			$args[ $key ] = self::coerce( $args[ $key ], $schema );
		}
		return $args;
	}

	private static function coerce( $value, array $schema ) {
		switch ( $schema['type'] ) {
			case 'integer':
				return (int) $value;
			case 'number':
				return (float) $value;
			case 'boolean':
				return rest_sanitize_boolean( $value );
			case 'array':
				$items = isset( $schema['items'] ) ? $schema['items'] : array( 'type' => 'string' );
				$value = wp_is_numeric_array( $value ) ? $value : (array) $value;
				return array_map(
					static function ( $item ) use ( $items ) {
						return isset( $items['type'] ) && in_array( $items['type'], array( 'integer', 'number', 'boolean' ), true ) ? self::coerce( $item, $items ) : $item;
					},
					$value
				);
			default:
				return $value;
		}
	}
}
