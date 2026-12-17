<?php
/**
 * Step-by-step connection instructions for each AI app, with copy-ready settings.
 *
 * @package Octohand
 */

namespace Octohand\Admin;

use Octohand\Mcp\Endpoint;

defined( 'ABSPATH' ) || exit;

final class Guides {

	/**
	 * @param string $token A freshly created token to fill in, or '' for a placeholder.
	 * @return array<string,array{label:string,steps:array,snippet:string}>
	 */
	public static function all( $token = '' ) {
		$url   = Endpoint::url();
		$tok   = '' !== $token ? $token : 'YOUR_TOKEN';
		$json  = static function ( $data ) {
			return (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		};

		$guides = array(
			'desktop' => array(
				'label'   => 'Claude desktop app',
				'steps'   => array(
					__( 'Install Node.js from nodejs.org if you do not have it.', 'octohand' ),
					__( 'In the Claude desktop app open Settings → Developer → Edit Config. This opens claude_desktop_config.json.', 'octohand' ),
					__( 'Paste the settings below (merge into "mcpServers" if it already has some), save, and restart Claude.', 'octohand' ),
				),
				'snippet' => $json(
					array(
						'mcpServers' => array(
							'wordpress' => array(
								'command' => 'npx',
								'args'    => array( '-y', 'mcp-remote', $url, '--header', 'Authorization:${AUTH_HEADER}' ),
								'env'     => array( 'AUTH_HEADER' => 'Bearer ' . $tok ),
							),
						),
					)
				),
			),
			'code'    => array(
				'label'   => 'Claude Code',
				'steps'   => array(
					__( 'Open a terminal in any folder.', 'octohand' ),
					__( 'Run the command below. It saves the connection for all your projects.', 'octohand' ),
					__( 'Start Claude Code and type /mcp to check that "wordpress" shows as connected.', 'octohand' ),
				),
				'snippet' => sprintf( 'claude mcp add --transport http --scope user wordpress %s --header "Authorization: Bearer %s"', $url, $tok ),
			),
			'cursor'  => array(
				'label'   => 'Cursor',
				'steps'   => array(
					__( 'In Cursor, open Settings → MCP → Add new MCP server. This opens the file mcp.json.', 'octohand' ),
					__( 'Paste the settings below (merge them into "mcpServers" if the file already has servers) and save.', 'octohand' ),
					__( 'Back in Settings → MCP, "wordpress" should show a green dot.', 'octohand' ),
				),
				'snippet' => $json(
					array(
						'mcpServers' => array(
							'wordpress' => array(
								'url'     => $url,
								'headers' => array( 'Authorization' => 'Bearer ' . $tok ),
							),
						),
					)
				),
			),
			'vscode'  => array(
				'label'   => 'VS Code (GitHub Copilot)',
				'steps'   => array(
					__( 'In your project, create the file .vscode/mcp.json.', 'octohand' ),
					__( 'Paste the settings below and save.', 'octohand' ),
					__( 'Click "Start" above the server entry, then use Copilot Chat in Agent mode.', 'octohand' ),
				),
				'snippet' => $json(
					array(
						'servers' => array(
							'wordpress' => array(
								'type'    => 'http',
								'url'     => $url,
								'headers' => array( 'Authorization' => 'Bearer ' . $tok ),
							),
						),
					)
				),
			),
			'gemini'  => array(
				'label'   => 'Gemini CLI',
				'steps'   => array(
					__( 'Open the file .gemini/settings.json in your home folder (create it if it does not exist).', 'octohand' ),
					__( 'Paste the settings below (merge into "mcpServers" if it already has some) and save.', 'octohand' ),
					__( 'Start Gemini CLI and type /mcp to see the tools.', 'octohand' ),
				),
				'snippet' => $json(
					array(
						'mcpServers' => array(
							'wordpress' => array(
								'httpUrl' => $url,
								'headers' => array( 'Authorization' => 'Bearer ' . $tok ),
							),
						),
					)
				),
			),
			'other'   => array(
				'label'   => 'Any other MCP app',
				'steps'   => array(
					__( 'Use "Streamable HTTP" as the transport and the address below as the URL.', 'octohand' ),
					__( 'Send your token in the header Authorization: Bearer YOUR_TOKEN.', 'octohand' ),
				),
				'snippet' => $url,
			),
		);

		return $guides;
	}

	/** Renders the guides as tabs. */
	public static function render( $token = '' ) {
		$guides = self::all( $token );
		echo '<div class="octohand-guides" data-octohand-tabs>';
		echo '<div class="octohand-guide-tabs" role="tablist">';
		$first = true;
		foreach ( $guides as $key => $guide ) {
			printf( '<button type="button" role="tab" class="octohand-guide-tab%1$s" data-octohand-tab="%2$s" aria-selected="%3$s">%4$s</button>', $first ? ' is-active' : '', esc_attr( $key ), $first ? 'true' : 'false', esc_html( $guide['label'] ) );
			$first = false;
		}
		echo '</div>';
		$first = true;
		foreach ( $guides as $key => $guide ) {
			printf( '<div class="octohand-guide-panel%1$s" data-octohand-panel="%2$s" role="tabpanel">', $first ? ' is-active' : '', esc_attr( $key ) );
			if ( '' === $token ) {
				echo '<p class="octohand-hint">' . wp_kses_post( sprintf( /* translators: %s: link to Connections screen */ __( 'This app needs a token. <a href="%s">Create one on the Connections screen</a>; the settings below then fill it in for you.', 'octohand' ), esc_url( Admin::url( 'connections' ) ) ) ) . '</p>';
			}
			echo '<ol>';
			foreach ( $guide['steps'] as $step ) {
				echo '<li>' . esc_html( $step ) . '</li>';
			}
			echo '</ol>';
			Admin::copy_field( $guide['snippet'], false !== strpos( $guide['snippet'], "\n" ) );
			echo '</div>';
			$first = false;
		}
		echo '</div>';
	}
}
