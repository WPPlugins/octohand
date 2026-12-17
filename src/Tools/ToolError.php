<?php
/**
 * A failure that should reach the AI as a readable tool error, not a protocol error.
 *
 * @package Octohand
 */

namespace Octohand\Tools;

defined( 'ABSPATH' ) || exit;

class ToolError extends \RuntimeException {

	/** @var array */
	public $details;

	/**
	 * Messages arrive HTML-escaped (they are built with esc_html() where they are thrown).
	 * They are sent to AI apps as JSON, so the entities are turned back into plain text here.
	 */
	public function __construct( $message, array $details = array() ) {
		parent::__construct( html_entity_decode( (string) $message, ENT_QUOTES, 'UTF-8' ) );
		$this->details = $details;
	}

	public static function from_wp_error( \WP_Error $error ) {
		$data    = $error->get_error_data();
		$details = array( 'code' => $error->get_error_code() );
		if ( is_array( $data ) && isset( $data['status'] ) ) {
			$details['status'] = (int) $data['status'];
		}
		if ( is_array( $data ) && isset( $data['params'] ) ) {
			$details['params'] = $data['params'];
		}
		return new self( wp_strip_all_tags( $error->get_error_message() ), $details );
	}
}
