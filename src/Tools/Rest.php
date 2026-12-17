<?php
/**
 * Runs WordPress REST API requests inside the current PHP process.
 *
 * Most content tools are thin layers over core's own REST controllers. Going through
 * them, rather than calling wp_insert_post() and friends directly, means every request
 * gets the same validation, sanitising and capability checks as the block editor.
 *
 * @package Octohand
 */

namespace Octohand\Tools;

defined( 'ABSPATH' ) || exit;

final class Rest {

	/** @var array Headers from the most recent call (X-WP-Total and friends). */
	public static $headers = array();

	/**
	 * @return mixed Decoded response data.
	 * @throws ToolError When the request fails.
	 */
	public static function call( $method, $route, array $params = array() ) {
		$request = new \WP_REST_Request( $method, $route );
		if ( 'GET' === $method || 'DELETE' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body_params( $params );
		}

		$response = rest_do_request( $request );
		$server   = rest_get_server();
		$data     = $server->response_to_data( $response, false );

		self::$headers = $response->get_headers();

		if ( $response->is_error() ) {
			throw ToolError::from_wp_error( $response->as_error() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- tool errors are sent as JSON, not HTML; messages are escaped where they are created.
		}
		return $data;
	}

	/**
	 * Like call() for GET, but hands back the status and data even for 4xx answers, for
	 * endpoints whose error responses still carry useful content.
	 *
	 * @return array{0:int,1:mixed}
	 */
	public static function raw_get( $route, array $params = array() ) {
		$request = new \WP_REST_Request( 'GET', $route );
		$request->set_query_params( $params );
		$response = rest_do_request( $request );
		$data = rest_get_server()->response_to_data( $response, false );
		return array( $response->get_status(), json_decode( wp_json_encode( $data ), true ) );
	}

	public static function get( $route, array $params = array() ) {
		return self::call( 'GET', $route, $params );
	}

	public static function post( $route, array $params = array() ) {
		return self::call( 'POST', $route, $params );
	}

	public static function delete( $route, array $params = array() ) {
		return self::call( 'DELETE', $route, $params );
	}

	/**
	 * Fetches a collection and wraps it with paging totals.
	 *
	 * @param string        $route  REST route.
	 * @param array         $params Query parameters.
	 * @param string        $key    Name of the list in the result.
	 * @param callable|null $shape  Optional per-item reducer.
	 */
	public static function listing( $route, array $params, $key, $shape = null ) {
		$items = self::get( $route, $params );
		$items = is_array( $items ) ? $items : array();
		if ( $shape ) {
			$items = array_map( $shape, $items );
		}
		$total = isset( self::$headers['X-WP-Total'] ) ? (int) self::$headers['X-WP-Total'] : count( $items );
		$pages = isset( self::$headers['X-WP-TotalPages'] ) ? (int) self::$headers['X-WP-TotalPages'] : 1;
		return array(
			$key          => array_values( $items ),
			'total'       => $total,
			'total_pages' => $pages,
			'page'        => isset( $params['page'] ) ? (int) $params['page'] : 1,
			'per_page'    => isset( $params['per_page'] ) ? (int) $params['per_page'] : count( $items ),
		);
	}

	/**
	 * Copies the named keys from tool arguments into REST parameters, renaming where the
	 * map gives a different REST name. Keys that were not supplied are left out.
	 *
	 * @param array $args Tool arguments.
	 * @param array $map  List of names, or name => rest_name pairs.
	 */
	public static function pick( array $args, array $map ) {
		$out = array();
		foreach ( $map as $from => $to ) {
			if ( is_int( $from ) ) {
				$from = $to;
			}
			if ( array_key_exists( $from, $args ) && null !== $args[ $from ] ) {
				$out[ $to ] = $args[ $from ];
			}
		}
		return $out;
	}

	/**
	 * Like pick(), but drops empty strings so "update" calls never blank a field by
	 * accident when a client sends "" for everything it did not mean to change.
	 */
	public static function pick_filled( array $args, array $map ) {
		return array_filter(
			self::pick( $args, $map ),
			static function ( $value ) {
				return '' !== $value;
			}
		);
	}

	/** Reads the plain text of a REST field that may be {raw, rendered} or a string. */
	public static function text( $value ) {
		if ( is_array( $value ) ) {
			if ( isset( $value['raw'] ) ) {
				return (string) $value['raw'];
			}
			if ( isset( $value['rendered'] ) ) {
				return html_entity_decode( wp_strip_all_tags( (string) $value['rendered'] ), ENT_QUOTES, 'UTF-8' );
			}
			return '';
		}
		return (string) $value;
	}

	/** Turns a REST base (or a post type slug) into a full route like /wp/v2/pages. */
	public static function route_for( $base_or_type ) {
		foreach ( get_post_types( array( 'show_in_rest' => true ), 'objects' ) as $type ) {
			$rest_base = ! empty( $type->rest_base ) ? $type->rest_base : $type->name;
			if ( $rest_base === $base_or_type || $type->name === $base_or_type ) {
				$namespace = ! empty( $type->rest_namespace ) ? $type->rest_namespace : 'wp/v2';
				return '/' . $namespace . '/' . $rest_base;
			}
		}
		throw new ToolError( esc_html( sprintf( 'No REST-enabled post type matches "%s". Call wp_get_post_types to see the valid rest_base values.', $base_or_type ) ) );
	}

	/** The post type slug behind a REST base. */
	public static function type_for( $base_or_type ) {
		foreach ( get_post_types( array( 'show_in_rest' => true ), 'objects' ) as $type ) {
			$rest_base = ! empty( $type->rest_base ) ? $type->rest_base : $type->name;
			if ( $rest_base === $base_or_type || $type->name === $base_or_type ) {
				return $type->name;
			}
		}
		return $base_or_type;
	}
}
