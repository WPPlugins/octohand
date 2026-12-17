<?php
/**
 * A JSON-RPC protocol error with its numeric code.
 *
 * @package Octohand
 */

namespace Octohand\Mcp;

defined( 'ABSPATH' ) || exit;

class RpcError extends \RuntimeException {

	/** Messages are escaped where thrown; JSON-RPC wants them as plain text. */
	public function __construct( $message, $code = 0 ) {
		parent::__construct( html_entity_decode( (string) $message, ENT_QUOTES, 'UTF-8' ), (int) $code );
	}
}
