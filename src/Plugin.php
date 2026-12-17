<?php
/**
 * Wires the plugin into WordPress.
 *
 * @package Octohand
 */

namespace Octohand;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	public static function boot() {
		Install::maybe_upgrade();

		Mcp\Endpoint::hooks();
		Diagnostics::hooks();

		add_action( Install::CRON_HOOK, array( Install::class, 'cleanup' ) );

		if ( is_admin() ) {
			Admin\Admin::hooks();
		}
	}
}
