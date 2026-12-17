<?php
/**
 * Model Context Protocol message handling (JSON-RPC 2.0), independent of HTTP.
 *
 * @package Octohand
 */

namespace Octohand\Mcp;

use Octohand\Prompts;
use Octohand\Resources;
use Octohand\Tools\Registry;

defined( 'ABSPATH' ) || exit;

final class Server {

	/** Newest first. */
	const VERSIONS = array( '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05' );

	const PARSE_ERROR      = -32700;
	const INVALID_REQUEST  = -32600;
	const METHOD_NOT_FOUND = -32601;
	const INVALID_PARAMS   = -32602;
	const INTERNAL_ERROR   = -32603;

	/** @var string Protocol version agreed during initialize. */
	public static $negotiated = '';

	/**
	 * Handles one decoded JSON-RPC payload: a single message or a batch.
	 *
	 * @return array|null The response, or null when nothing should be sent back
	 *                    (the payload held only notifications).
	 */
	public static function handle( $payload ) {
		if ( is_array( $payload ) && wp_is_numeric_array( $payload ) && $payload ) {
			$responses = array();
			foreach ( $payload as $message ) {
				$response = self::handle_one( $message );
				if ( null !== $response ) {
					$responses[] = $response;
				}
			}
			return $responses ? $responses : null;
		}
		return self::handle_one( $payload );
	}

	private static function handle_one( $message ) {
		if ( ! is_array( $message ) || ! isset( $message['jsonrpc'] ) || '2.0' !== $message['jsonrpc'] ) {
			return self::error( null, self::INVALID_REQUEST, 'Not a JSON-RPC 2.0 message.' );
		}

		$has_id = array_key_exists( 'id', $message );
		$id     = $has_id ? $message['id'] : null;

		// Responses from the client (to requests we never send) and notifications need no reply.
		if ( ! isset( $message['method'] ) ) {
			return null;
		}
		if ( ! $has_id ) {
			return null;
		}

		$params = isset( $message['params'] ) && is_array( $message['params'] ) ? $message['params'] : array();

		try {
			$result = self::dispatch( (string) $message['method'], $params );
		} catch ( RpcError $e ) {
			return self::error( $id, $e->getCode(), $e->getMessage() );
		} catch ( \Throwable $e ) {
			return self::error( $id, self::INTERNAL_ERROR, 'Internal error: ' . $e->getMessage() );
		}

		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	private static function dispatch( $method, array $params ) {
		switch ( $method ) {
			case 'initialize':
				return self::initialize( $params );

			case 'ping':
			case 'logging/setLevel':
				return new \stdClass();

			case 'tools/list':
				return array( 'tools' => Registry::listing() );

			case 'tools/call':
				if ( empty( $params['name'] ) || ! is_string( $params['name'] ) ) {
					throw new RpcError( 'tools/call needs a tool name.', self::INVALID_PARAMS ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped; the other argument is an error code or data array, and nothing here is printed as HTML.
				}
				$result = Registry::call( $params['name'], isset( $params['arguments'] ) ? $params['arguments'] : array() );
				if ( null === $result ) {
					throw new RpcError( esc_html( sprintf( 'Unknown tool: %s', $params['name'] ) ), self::INVALID_PARAMS ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped; the other argument is an error code or data array, and nothing here is printed as HTML.
				}
				return $result;

			case 'resources/list':
				return array( 'resources' => Resources::listing() );

			case 'resources/templates/list':
				return array( 'resourceTemplates' => Resources::templates() );

			case 'resources/read':
				if ( empty( $params['uri'] ) ) {
					throw new RpcError( 'resources/read needs a uri.', self::INVALID_PARAMS ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped; the other argument is an error code or data array, and nothing here is printed as HTML.
				}
				$contents = Resources::read( (string) $params['uri'] );
				if ( null === $contents ) {
					throw new RpcError( esc_html( 'Resource not found: ' . $params['uri'] ), -32002 );
				}
				return array( 'contents' => array( $contents ) );

			case 'prompts/list':
				return array( 'prompts' => Prompts::listing() );

			case 'prompts/get':
				if ( empty( $params['name'] ) ) {
					throw new RpcError( 'prompts/get needs a prompt name.', self::INVALID_PARAMS ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped; the other argument is an error code or data array, and nothing here is printed as HTML.
				}
				$prompt = Prompts::get( (string) $params['name'], isset( $params['arguments'] ) ? (array) $params['arguments'] : array() );
				if ( null === $prompt ) {
					throw new RpcError( esc_html( 'Unknown prompt: ' . $params['name'] ), self::INVALID_PARAMS ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped; the other argument is an error code or data array, and nothing here is printed as HTML.
				}
				return $prompt;

			case 'completion/complete':
				return array(
					'completion' => array(
						'values'  => array(),
						'hasMore' => false,
					),
				);
		}
		throw new RpcError( esc_html( 'Method not found: ' . $method ), self::METHOD_NOT_FOUND ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped; the other argument is an error code or data array, and nothing here is printed as HTML.
	}

	private static function initialize( array $params ) {
		$asked            = isset( $params['protocolVersion'] ) ? (string) $params['protocolVersion'] : '';
		self::$negotiated = in_array( $asked, self::VERSIONS, true ) ? $asked : self::VERSIONS[0];

		return array(
			'protocolVersion' => self::$negotiated,
			'capabilities'    => array(
				'tools'     => array( 'listChanged' => false ),
				'resources' => array(
					'listChanged' => false,
					'subscribe'   => false,
				),
				'prompts'   => array( 'listChanged' => false ),
				'logging'   => new \stdClass(),
			),
			'serverInfo'      => array(
				'name'    => 'octohand',
				'title'   => 'Octohand — ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'version' => OCTOHAND_VERSION,
			),
			'instructions'    => self::instructions(),
		);
	}

	private static function instructions() {
		return sprintf(
			'You are connected to the WordPress site "%1$s" (%2$s). Use the tools to read and change its content. '
			. 'New posts and pages are drafts unless the user asks to publish. Deletes move items to the trash unless force=true. '
			. 'Every change you make is recorded: tool results include a change_id, and wp_rollback_change undoes it. '
			. 'To find custom post types and their rest_base, call wp_get_post_types first.',
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			home_url( '/' )
		);
	}

	public static function error( $id, $code, $message ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => (int) $code,
				'message' => (string) $message,
			),
		);
	}
}
