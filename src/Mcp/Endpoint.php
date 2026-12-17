<?php
/**
 * The HTTP side of the MCP server: the REST route, authentication, and the
 * Streamable HTTP transport rules (POST for messages, 405 for GET streams).
 *
 * Authentication is a personal access token sent in the Authorization header. A
 * request made with a token never has administrative capabilities (see Auth\Lockdown).
 *
 * @package Octohand
 */

namespace Octohand\Mcp;

use Octohand\Auth\Caller;
use Octohand\Auth\Lockdown;
use Octohand\Auth\Tokens;

defined( 'ABSPATH' ) || exit;

final class Endpoint {

	const NS    = 'octohand/v1';
	const ROUTE = '/mcp';

	/** @var object|false|null Token resolved for this request; false once looked up and not found. */
	private static $token = null;

	/** @var bool True when determine_current_user was answered from an MCP token. */
	private static $early_user = false;

	public static function url() {
		return rest_url( self::NS . self::ROUTE );
	}

	public static function hooks() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'guard_dispatch' ), 0, 3 );
		add_filter( 'rest_allowed_cors_headers', array( __CLASS__, 'cors_headers' ) );
		add_filter( 'rest_exposed_cors_headers', array( __CLASS__, 'cors_exposed' ) );
	}

	public static function routes() {
		register_rest_route(
			self::NS,
			self::ROUTE,
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'post' ),
					'permission_callback' => array( __CLASS__, 'authenticate' ),
				),
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'get' ),
					'permission_callback' => array( __CLASS__, 'authenticate' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( __CLASS__, 'end_session' ),
					'permission_callback' => array( __CLASS__, 'authenticate' ),
				),
			)
		);
	}

	/**
	 * True when this HTTP request is aimed exactly at the MCP route through the site's
	 * front controller. Anything else, including the route appearing in a query string,
	 * a longer path, or any file under wp-admin, returns false.
	 */
	private static function is_mcp_request() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$want = '#^/' . preg_quote( self::NS . self::ROUTE, '#' ) . '/?$#';
		$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' ) . '/';

		// Pretty permalinks: /wp-json/octohand/v1/mcp (the site may live in a subfolder).
		$prefix = '/' . trim( rest_get_url_prefix(), '/' ) . '/';
		$at     = strpos( $path, $prefix );
		if ( false !== $at ) {
			$route = '/' . substr( $path, $at + strlen( $prefix ) );
			$lead  = substr( $path, 0, $at + 1 );
			if ( ( $lead === $home || $lead === $home . 'index.php/' ) && preg_match( $want, $route ) ) {
				return true;
			}
		}

		// Plain permalinks: /?rest_route=/octohand/v1/mcp, only on the front controller.
		if ( $path !== $home && $path !== $home . 'index.php' ) {
			return false;
		}
		$route = self::rest_route_param();
		return '' !== $route && (bool) preg_match( $want, $route );
	}

	/**
	 * The rest_route query parameter. It is a routing value, not form input: nothing is
	 * saved or changed from it, and the request it names is authenticated by its token.
	 */
	private static function rest_route_param() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing value only, see above.
		return isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ? sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ) : '';
	}

	/** The bearer token from the Authorization header, wherever the server put it. */
	public static function bearer() {
		$header = '';
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$header = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
				break;
			}
		}
		if ( '' === $header && function_exists( 'getallheaders' ) ) {
			foreach ( (array) getallheaders() as $name => $value ) {
				if ( 'authorization' === strtolower( $name ) ) {
					$header = sanitize_text_field( $value );
				}
			}
		}
		if ( preg_match( '/^Bearer\s+(\S+)$/i', $header, $m ) ) {
			return $m[1];
		}
		// Fallback header for hosts that strip Authorization before PHP sees it.
		if ( ! empty( $_SERVER['HTTP_X_OCTOHAND_TOKEN'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_OCTOHAND_TOKEN'] ) );
		}
		return '';
	}

	/** Resolves the token once per request. */
	private static function resolve_token() {
		if ( null === self::$token ) {
			$plain       = self::bearer();
			$token       = '' !== $plain ? Tokens::find( $plain ) : null;
			self::$token = $token ? $token : false;
		}
		return self::$token;
	}

	/**
	 * Logs the token's user in early, so security plugins that block the REST API for
	 * anonymous visitors let authenticated MCP calls through.
	 */
	public static function current_user( $user_id ) {
		if ( $user_id ) {
			return $user_id;
		}
		// Never inside wp-admin (admin-post.php and admin-ajax.php included), whatever the URL says.
		if ( is_admin() || ( defined( 'WP_ADMIN' ) && WP_ADMIN ) ) {
			return $user_id;
		}
		if ( ! self::is_mcp_request() ) {
			return $user_id;
		}
		$token = self::resolve_token();
		if ( ! $token ) {
			return $user_id;
		}
		self::$early_user = true;
		Lockdown::engage();
		return (int) $token->user_id;
	}

	/**
	 * Second line of defence for the early login above: if WordPress ends up dispatching
	 * any route other than the MCP one, the token's user is logged out again and the
	 * request is refused. An MCP token can never be used on another REST endpoint.
	 */
	public static function guard_dispatch( $result, $server, $request ) {
		// Only the outer HTTP request is checked. Once the MCP route is running, its tools
		// may dispatch core routes internally with rest_do_request(); those are expected.
		if ( ! self::$early_user ) {
			return $result;
		}
		self::$early_user = false;
		if ( '/' . self::NS . self::ROUTE !== untrailingslashit( $request->get_route() ) ) {
			wp_set_current_user( 0 );
			return new \WP_Error( 'octohand_wrong_route', 'Octohand tokens only work on the MCP address.', array( 'status' => 401 ) );
		}
		return $result;
	}

	/** Permission callback for the MCP route. */
	public static function authenticate() {
		$token = self::resolve_token();

		if ( ! $token ) {
			return new \WP_Error( 'octohand_unauthorized', 'Missing or invalid access token. Create one under Octohand → Connections and send it as "Authorization: Bearer <token>".', array( 'status' => 401 ) );
		}

		$ip = Caller::ip();
		if ( ! Caller::ip_allowed( $ip ) ) {
			return new \WP_Error( 'octohand_ip_blocked', sprintf( 'Requests from %s are not on this site\'s IP allowlist.', $ip ? $ip : 'your address' ), array( 'status' => 403 ) );
		}
		if ( ! Caller::within_rate_limit( (int) $token->id ) ) {
			return new \WP_Error( 'octohand_rate_limited', 'Too many requests. Wait a minute and try again, or raise the limit under Octohand → Settings.', array( 'status' => 429 ) );
		}

		// From here on the request acts for the token's user, but never with that user's
		// administrative capabilities. See Auth\Lockdown.
		Lockdown::engage();
		wp_set_current_user( (int) $token->user_id );
		Caller::set( $token, 'Token: ' . $token->name );
		Tokens::touch( (int) $token->id, $ip );
		return true;
	}

	public static function post( \WP_REST_Request $request ) {
		$body    = $request->get_body();
		$payload = json_decode( $body, true );
		if ( null === $payload && JSON_ERROR_NONE !== json_last_error() ) {
			return new \WP_REST_Response( Server::error( null, Server::PARSE_ERROR, 'The request body is not valid JSON.' ), 400 );
		}

		// Other plugins sometimes echo during hooks (notices, stray "0"s). Anything printed
		// here would corrupt the JSON reply, so it is caught and thrown away.
		ob_start();
		$response = Server::handle( $payload );
		ob_end_clean();
		if ( null === $response ) {
			return new \WP_REST_Response( null, 202 );
		}
		$out = new \WP_REST_Response( $response, 200 );
		if ( '' !== Server::$negotiated ) {
			$out->header( 'MCP-Protocol-Version', Server::$negotiated );
		}
		return $out;
	}

	/** This server does not push server-initiated messages, so there is no stream to open. */
	public static function get() {
		$response = new \WP_REST_Response(
			array(
				'message' => 'This MCP endpoint takes JSON-RPC messages by POST. It does not open event streams.',
			),
			405
		);
		$response->header( 'Allow', 'POST, DELETE' );
		return $response;
	}

	/** Sessions are stateless here; ending one needs no clean-up. */
	public static function end_session() {
		return new \WP_REST_Response( null, 204 );
	}

	public static function cors_headers( $headers ) {
		return array_merge( $headers, array( 'Mcp-Session-Id', 'Mcp-Protocol-Version', 'X-Octohand-Token' ) );
	}

	public static function cors_exposed( $headers ) {
		return array_merge( $headers, array( 'Mcp-Session-Id', 'Mcp-Protocol-Version' ) );
	}
}
