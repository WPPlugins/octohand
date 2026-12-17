<?php
/**
 * Plugin Name:       Octohand – MCP Server for Claude, Cursor & AI Agents, with Undo
 * Description:       Turn your site into an MCP server so Claude, Cursor and other AI agents can manage your content, WooCommerce store and SEO fields, with undo.
 * Version:           1.0.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Syed Shahzaib Hassan
 * Author URI:        https://helpmywp.com/about/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       octohand
 * Domain Path:       /languages
 *
 * @package Octohand
 */

defined( 'ABSPATH' ) || exit;

define( 'OCTOHAND_VERSION', '1.0.1' );
define( 'OCTOHAND_FILE', __FILE__ );
define( 'OCTOHAND_DIR', plugin_dir_path( __FILE__ ) );
define( 'OCTOHAND_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class ) {
		if ( 0 !== strpos( $class, 'Octohand\\' ) ) {
			return;
		}
		$file = OCTOHAND_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( 'Octohand\\' ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'Octohand\\Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Octohand\\Install', 'deactivate' ) );

// Signs MCP requests in as soon as WordPress first asks who the user is. This has to be
// hooked now, not on plugins_loaded, because some plugins (BuddyPress, for one) look up
// and cache the current user before plugins_loaded finishes.
add_filter( 'determine_current_user', array( 'Octohand\\Mcp\\Endpoint', 'current_user' ), 30 );

add_action( 'plugins_loaded', array( 'Octohand\\Plugin', 'boot' ) );
