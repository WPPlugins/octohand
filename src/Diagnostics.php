<?php
/**
 * Connection checks: finds the hosting problems that stop AI apps from connecting
 * (stripped Authorization headers, blocked REST API, missing HTTPS…) and says how to fix
 * each one. Shown on the Dashboard and in Tools → Site Health.
 *
 * @package Octohand
 */

namespace Octohand;

use Octohand\Auth\Tokens;
use Octohand\Mcp\Endpoint;

defined( 'ABSPATH' ) || exit;

final class Diagnostics {

	const CACHE = 'octohand_diagnostics';

	/** Plugins known to switch off or lock down the REST API. */
	const REST_BLOCKERS = array(
		'disable-json-api/disable-json-api.php'               => 'Disable REST API',
		'disable-wp-rest-api/disable-wp-rest-api.php'         => 'Disable WP REST API',
		'disable-rest-api-and-require-jwt-oauth-authentication/disable-rest-api-and-require-jwt-oauth-authentication.php' => 'Disable REST API and Require JWT / OAuth Authentication',
		'wp-rest-api-controller/wp-rest-api-controller.php'   => 'WP REST API Controller',
		'wp-hide-security-enhancer/wp-hide.php'                => 'WP Hide & Security Enhancer',
	);

	public static function hooks() {
		add_filter( 'site_status_tests', array( __CLASS__, 'site_health' ) );
	}

	public static function site_health( $tests ) {
		$tests['direct']['octohand_connection'] = array(
			'label' => __( 'Octohand connection', 'octohand' ),
			'test'  => array( __CLASS__, 'site_health_result' ),
		);
		return $tests;
	}

	public static function site_health_result() {
		$results = self::run( false );
		$worst   = 'good';
		$lines   = array();
		foreach ( $results as $check ) {
			if ( 'fail' === $check['status'] ) {
				$worst = 'critical';
			} elseif ( 'warn' === $check['status'] && 'good' === $worst ) {
				$worst = 'recommended';
			}
			if ( 'pass' !== $check['status'] ) {
				$lines[] = '<li><strong>' . esc_html( $check['label'] ) . ':</strong> ' . esc_html( $check['message'] ) . '</li>';
			}
		}
		return array(
			'label'       => 'good' === $worst ? __( 'AI apps can connect to this site', 'octohand' ) : __( 'Something may stop AI apps from connecting', 'octohand' ),
			'status'      => $worst,
			'badge'       => array(
				'label' => __( 'Octohand', 'octohand' ),
				'color' => 'good' === $worst ? 'blue' : 'orange',
			),
			'description' => $lines ? '<ul>' . implode( '', $lines ) . '</ul>' : '<p>' . esc_html__( 'All connection checks passed.', 'octohand' ) . '</p>',
			'actions'     => '<p><a href="' . esc_url( admin_url( 'admin.php?page=octohand' ) ) . '">' . esc_html__( 'Open Octohand', 'octohand' ) . '</a></p>',
			'test'        => 'octohand_connection',
		);
	}

	/**
	 * Runs every check. With $network=false the checks that call the site over HTTP are
	 * skipped, so Site Health stays fast; their last results come from the cache.
	 *
	 * @return array<int,array{id:string,label:string,status:string,message:string}>
	 */
	public static function run( $network = true ) {
		$results = array(
			self::check_php(),
			self::check_tables(),
			self::check_https(),
			self::check_permalinks(),
			self::check_blockers(),
			self::check_cron(),
		);
		if ( $network ) {
			$loop = self::check_endpoint();
			$results[] = $loop;
			if ( 'pass' === $loop['status'] ) {
				$results[] = self::check_auth_header();
			}
			set_transient( self::CACHE, array( 'time' => time(), 'results' => $results ), DAY_IN_SECONDS );
		} else {
			$cached = get_transient( self::CACHE );
			if ( $cached ) {
				foreach ( $cached['results'] as $item ) {
					if ( in_array( $item['id'], array( 'endpoint', 'auth_header' ), true ) ) {
						$results[] = $item;
					}
				}
			}
		}
		return $results;
	}

	private static function result( $id, $label, $status, $message ) {
		return compact( 'id', 'label', 'status', 'message' );
	}

	private static function check_php() {
		$missing = array_filter(
			array( 'openssl', 'json' ),
			static function ( $ext ) {
				return ! extension_loaded( $ext );
			}
		);
		if ( $missing ) {
			return self::result( 'php', __( 'PHP extensions', 'octohand' ), 'warn', sprintf( 'PHP is missing: %s. Ask your host to enable it.', implode( ', ', $missing ) ) );
		}
		return self::result( 'php', __( 'PHP', 'octohand' ), 'pass', 'PHP ' . PHP_VERSION . ' with the needed extensions.' );
	}

	private static function check_tables() {
		global $wpdb;
		$missing = array();
		foreach ( array( 'tokens', 'activity', 'changes' ) as $name ) {
			$table = Install::table( $name );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
				$missing[] = $table;
			}
		}
		if ( $missing ) {
			return self::result( 'tables', __( 'Database tables', 'octohand' ), 'fail', 'Missing tables: ' . implode( ', ', $missing ) . '. Deactivate and reactivate Octohand to create them. If that fails, the database user may lack the CREATE permission.' );
		}
		return self::result( 'tables', __( 'Database tables', 'octohand' ), 'pass', 'All tables are present.' );
	}

	private static function check_https() {
		if ( 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) {
			return self::result( 'https', __( 'HTTPS', 'octohand' ), 'warn', 'The site address is not HTTPS. Most AI apps only connect to https:// sites, and tokens would travel unencrypted. Install an SSL certificate (most hosts offer a free one) and switch the site address to https.' );
		}
		return self::result( 'https', __( 'HTTPS', 'octohand' ), 'pass', 'The site uses HTTPS.' );
	}

	private static function check_permalinks() {
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return self::result( 'permalinks', __( 'Permalinks', 'octohand' ), 'pass', 'Plain permalinks are on, so the connection address contains "?rest_route=". That works; "Post name" permalinks (Settings → Permalinks) give a shorter address.' );
		}
		return self::result( 'permalinks', __( 'Permalinks', 'octohand' ), 'pass', 'Pretty permalinks are on.' );
	}

	private static function check_blockers() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$found = array();
		foreach ( self::REST_BLOCKERS as $file => $name ) {
			if ( is_plugin_active( $file ) ) {
				$found[] = $name;
			}
		}
		if ( $found ) {
			return self::result( 'blockers', __( 'Conflicting plugins', 'octohand' ), 'warn', sprintf( 'These plugins can block the REST API that Octohand uses: %s. If connections fail, allow the "octohand/v1" route in their settings.', implode( ', ', $found ) ) );
		}
		return self::result( 'blockers', __( 'Conflicting plugins', 'octohand' ), 'pass', 'No known REST-blocking plugins are active.' );
	}

	private static function check_cron() {
		if ( ! wp_next_scheduled( Install::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Install::CRON_HOOK );
			return self::result( 'cron', __( 'Clean-up schedule', 'octohand' ), 'warn', 'The daily log clean-up was not scheduled; it has been scheduled again now.' );
		}
		return self::result( 'cron', __( 'Clean-up schedule', 'octohand' ), 'pass', 'Old log entries are cleaned up daily.' );
	}

	private static function loopback( $url, array $args = array() ) {
		return wp_remote_request(
			$url,
			$args + array(
				'timeout'   => 15,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
			)
		);
	}

	private static function check_endpoint() {
		$label    = __( 'MCP address reachable', 'octohand' );
		$response = self::loopback(
			Endpoint::url(),
			array(
				'method'  => 'POST',
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => '{"jsonrpc":"2.0","id":1,"method":"ping"}',
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::result( 'endpoint', $label, 'warn', 'The site could not call itself (' . $response->get_error_message() . '). This is often a firewall on the server and may not affect outside apps. Test from your AI app to be sure.' );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 401 === $code && isset( $body['code'] ) && 'octohand_unauthorized' === $body['code'] ) {
			return self::result( 'endpoint', $label, 'pass', 'The MCP address answers and asks for a token, as it should.' );
		}
		if ( 404 === $code ) {
			return self::result( 'endpoint', $label, 'fail', 'The MCP address returned "not found". Go to Settings → Permalinks and click Save to refresh the site\'s address rules.' );
		}
		return self::result( 'endpoint', $label, 'fail', sprintf( 'The MCP address answered with HTTP %d instead of asking for a token. A security plugin, firewall (e.g. Cloudflare, Wordfence) or host rule is probably blocking the REST API. Allow requests to /wp-json/octohand/.', $code ) );
	}

	private static function check_auth_header() {
		$label = __( 'Authorization header', 'octohand' );
		$token = Tokens::issue(
			'personal',
			get_current_user_id() ? get_current_user_id() : self::any_admin(),
			array(
				'name'   => 'Connection check (removed automatically)',
				'ttl'    => 120,
				'scopes' => array( 'read' ),
			)
		);
		$response = self::loopback(
			Endpoint::url(),
			array(
				'method'  => 'POST',
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $token['token'],
				),
				'body'    => '{"jsonrpc":"2.0","id":1,"method":"ping"}',
			)
		);
		Tokens::revoke( $token['id'] );

		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			return self::result( 'auth_header', $label, 'pass', 'Tokens sent in the Authorization header reach WordPress.' );
		}
		return self::result( 'auth_header', $label, 'fail', 'The server removes the Authorization header before WordPress sees it, so token logins fail. Fix: add this line to the top of .htaccess: SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1. If you cannot edit .htaccess, the app can send the token in the X-Octohand-Token header instead.' );
	}

	private static function any_admin() {
		$admins = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		return $admins ? (int) $admins[0] : 0;
	}
}
