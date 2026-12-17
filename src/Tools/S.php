<?php
/**
 * Short builders for JSON Schema fragments used in tool definitions.
 *
 * Schemas stay deliberately plain — one type per field, no oneOf, no type arrays — so
 * that every MCP client, including Gemini's stricter validator, accepts them.
 *
 * @package Octohand
 */

namespace Octohand\Tools;

defined( 'ABSPATH' ) || exit;

final class S {

	public static function str( $description, ?array $enum = null ) {
		$schema = array(
			'type'        => 'string',
			'description' => $description,
		);
		if ( $enum ) {
			$schema['enum'] = $enum;
		}
		return $schema;
	}

	public static function int( $description, $min = null, $max = null ) {
		$schema = array(
			'type'        => 'integer',
			'description' => $description,
		);
		if ( null !== $min ) {
			$schema['minimum'] = $min;
		}
		if ( null !== $max ) {
			$schema['maximum'] = $max;
		}
		return $schema;
	}

	public static function num( $description ) {
		return array(
			'type'        => 'number',
			'description' => $description,
		);
	}

	public static function bool( $description ) {
		return array(
			'type'        => 'boolean',
			'description' => $description,
		);
	}

	public static function arr( $description, ?array $items = null ) {
		return array(
			'type'        => 'array',
			'description' => $description,
			'items'       => $items ? $items : array( 'type' => 'string' ),
		);
	}

	public static function ints( $description ) {
		return self::arr( $description, array( 'type' => 'integer' ) );
	}

	public static function strs( $description ) {
		return self::arr( $description, array( 'type' => 'string' ) );
	}

	public static function obj( $description, ?array $properties = null ) {
		$schema = array(
			'type'        => 'object',
			'description' => $description,
		);
		if ( $properties ) {
			$schema['properties'] = $properties;
		}
		return $schema;
	}

	/** The usual paging pair. */
	public static function paging( $default = 10, $max = 100 ) {
		return array(
			'per_page' => self::int( "Items per page (default $default, max $max).", 1, $max ),
			'page'     => self::int( 'Page number, starting at 1.', 1 ),
		);
	}

	public static function order( array $orderby ) {
		return array(
			'orderby' => self::str( 'Sort field.', $orderby ),
			'order'   => self::str( 'Sort direction.', array( 'asc', 'desc' ) ),
		);
	}

	public static function dates() {
		return array(
			'after'  => self::str( 'Only items dated after this ISO 8601 date-time.' ),
			'before' => self::str( 'Only items dated before this ISO 8601 date-time.' ),
		);
	}
}
