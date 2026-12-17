<?php
/**
 * Dashboard: the connection address, how to connect each AI app, connection checks and
 * the latest activity.
 *
 * @package Octohand
 */

namespace Octohand\Admin;

use Octohand\Activity;
use Octohand\Auth\Tokens;
use Octohand\Diagnostics;
use Octohand\Mcp\Endpoint;
use Octohand\Tools\Registry;

defined( 'ABSPATH' ) || exit;

final class Dashboard {

	public static function handle( $do ) {
		if ( 'diagnose' === $do ) {
			$results = Diagnostics::run();
			$bad     = array_filter(
				$results,
				static function ( $r ) {
					return 'pass' !== $r['status'];
				}
			);
			return $bad
				? array( 'warning', __( 'Checks finished. Some need attention — see below.', 'octohand' ) )
				: array( 'success', __( 'All connection checks passed.', 'octohand' ) );
		}
		return null;
	}

	private static function counts() {
		$tools     = Registry::all();
		$available = 0;
		foreach ( $tools as $spec ) {
			if ( '' === Registry::blocked_reason( $spec ) ) {
				++$available;
			}
		}
		return array(
			'tools'   => $available,
			'total'   => count( $tools ),
			'tokens'  => count( Tokens::list_personal() ),
			'actions' => Activity::query( array( 'per_page' => 1 ) )['total'],
		);
	}

	public static function render() {
		Admin::header( '' );
		$counts = self::counts();
		?>
		<div class="octohand-grid">
			<section class="octohand-card octohand-span-2">
				<h2><?php esc_html_e( 'Your connection address', 'octohand' ); ?></h2>
				<p><?php esc_html_e( 'AI apps connect to your site at this address. Pick your app below for the exact steps.', 'octohand' ); ?></p>
				<?php Admin::copy_field( Endpoint::url() ); ?>
				<ul class="octohand-stats">
					<li><strong><?php echo esc_html( number_format_i18n( $counts['tools'] ) ); ?></strong> <?php esc_html_e( 'tools ready', 'octohand' ); ?></li>
					<li><strong><?php echo esc_html( number_format_i18n( $counts['tokens'] ) ); ?></strong> <?php esc_html_e( 'tokens', 'octohand' ); ?></li>
					<li><strong><?php echo esc_html( number_format_i18n( $counts['actions'] ) ); ?></strong> <?php esc_html_e( 'AI actions logged', 'octohand' ); ?></li>
				</ul>
			</section>

			<section class="octohand-card octohand-span-2">
				<h2><?php esc_html_e( 'Connect an AI app', 'octohand' ); ?></h2>
				<?php Guides::render(); ?>
			</section>

			<section class="octohand-card">
				<h2><?php esc_html_e( 'Connection checks', 'octohand' ); ?></h2>
				<?php
				$cached = get_transient( Diagnostics::CACHE );
				if ( $cached ) {
					echo '<ul class="octohand-checks">';
					foreach ( $cached['results'] as $check ) {
						printf(
							'<li class="is-%1$s"><span class="octohand-dot"></span><strong>%2$s</strong><br>%3$s</li>',
							esc_attr( $check['status'] ),
							esc_html( $check['label'] ),
							esc_html( $check['message'] )
						);
					}
					echo '</ul>';
					/* translators: %s: time ago */
					echo '<p class="description">' . esc_html( sprintf( __( 'Last run %s.', 'octohand' ), human_time_diff( $cached['time'], time() ) . ' ' . __( 'ago', 'octohand' ) ) ) . '</p>';
				} else {
					echo '<p>' . esc_html__( 'Checks whether AI apps can reach this site: HTTPS, the REST API and the Authorization header.', 'octohand' ) . '</p>';
				}
				Admin::button_form( '', 'diagnose', __( 'Run checks', 'octohand' ), array(), 'button button-secondary' );
				?>
			</section>

			<section class="octohand-card">
				<h2><?php esc_html_e( 'Latest AI activity', 'octohand' ); ?></h2>
				<?php
				$recent = Activity::query( array( 'per_page' => 8 ) )['rows'];
				if ( ! $recent ) {
					echo '<p>' . esc_html__( 'Nothing yet. Once an AI app uses your site, every action shows up here.', 'octohand' ) . '</p>';
				} else {
					echo '<ul class="octohand-feed">';
					foreach ( $recent as $row ) {
						printf(
							'<li class="is-%1$s"><code>%2$s</code> <span>%3$s · %4$s</span></li>',
							esc_attr( $row->status ),
							esc_html( $row->tool ),
							esc_html( $row->client ),
							esc_html( Admin::ago( $row->created_at ) )
						);
					}
					echo '</ul>';
					echo '<p><a href="' . esc_url( Admin::url( 'activity' ) ) . '">' . esc_html__( 'See the full activity log →', 'octohand' ) . '</a></p>';
				}
				?>
			</section>
		</div>
		<?php
		Admin::footer();
	}
}
