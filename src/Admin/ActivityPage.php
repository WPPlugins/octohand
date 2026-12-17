<?php
/**
 * Activity Log: every tool call an AI made, searchable.
 *
 * @package Octohand
 */

namespace Octohand\Admin;

use Octohand\Activity;
use Octohand\Settings;

defined( 'ABSPATH' ) || exit;

final class ActivityPage {

	const PER_PAGE = 50;

	public static function handle( $do ) {
		if ( 'clear' === $do ) {
			Activity::clear();
			return array( 'success', __( 'Activity log cleared.', 'octohand' ) );
		}
		return null;
	}

	public static function render() {
		Admin::header( 'activity' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$filters = array(
			'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'status'   => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
			'page'     => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
			'per_page' => self::PER_PAGE,
		);
		// phpcs:enable
		$data  = Activity::query( $filters );
		$pages = (int) ceil( $data['total'] / self::PER_PAGE );

		if ( ! Settings::get( 'activity_enabled' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . wp_kses_post( sprintf( /* translators: %s: settings link */ __( 'Logging is switched off, so new AI actions are not recorded. <a href="%s">Turn it on in Settings</a>.', 'octohand' ), esc_url( Admin::url( 'settings' ) ) ) ) . '</p></div>';
		}
		?>
		<form method="get" class="octohand-filters">
			<input type="hidden" name="page" value="<?php echo esc_attr( Admin::slug( 'activity' ) ); ?>">
			<input type="search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'Search tool, app or details…', 'octohand' ); ?>">
			<select name="status">
				<option value=""><?php esc_html_e( 'All results', 'octohand' ); ?></option>
				<option value="ok" <?php selected( 'ok', $filters['status'] ); ?>><?php esc_html_e( 'Succeeded', 'octohand' ); ?></option>
				<option value="error" <?php selected( 'error', $filters['status'] ); ?>><?php esc_html_e( 'Failed', 'octohand' ); ?></option>
			</select>
			<button class="button"><?php esc_html_e( 'Filter', 'octohand' ); ?></button>
			<span class="octohand-count">
				<?php
				/* translators: %s: number of entries */
				echo esc_html( sprintf( _n( '%s entry', '%s entries', $data['total'], 'octohand' ), number_format_i18n( $data['total'] ) ) );
				?>
			</span>
		</form>
		<?php
		if ( ! $data['rows'] ) {
			echo '<p>' . esc_html__( 'No activity recorded yet.', 'octohand' ) . '</p>';
		} else {
			echo '<table class="widefat striped octohand-table"><thead><tr>';
			foreach ( array( __( 'When', 'octohand' ), __( 'Tool', 'octohand' ), __( 'App', 'octohand' ), __( 'User', 'octohand' ), __( 'Result', 'octohand' ), __( 'Details', 'octohand' ) ) as $head ) {
				echo '<th>' . esc_html( $head ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $data['rows'] as $row ) {
				$user = get_userdata( (int) $row->user_id );
				echo '<tr>';
				echo '<td title="' . esc_attr( $row->created_at . ' UTC' ) . '">' . esc_html( Admin::ago( $row->created_at ) ) . '</td>';
				echo '<td><code>' . esc_html( $row->tool ) . '</code></td>';
				echo '<td>' . esc_html( $row->client ) . '<br><span class="description">' . esc_html( $row->ip ) . '</span></td>';
				echo '<td>' . esc_html( $user ? $user->user_login : '—' ) . '</td>';
				echo '<td>' . ( 'ok' === $row->status ? '<span class="octohand-badge is-read">' . esc_html__( 'OK', 'octohand' ) . '</span>' : '<span class="octohand-badge is-danger">' . esc_html__( 'Failed', 'octohand' ) . '</span><br>' . esc_html( $row->message ) ) . ' <span class="description">' . esc_html( $row->duration_ms ) . ' ms</span></td>';
				echo '<td><details><summary>' . esc_html__( 'Arguments', 'octohand' ) . '</summary><pre>' . esc_html( (string) wp_json_encode( json_decode( (string) $row->arguments ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</pre></details></td>';
				echo '</tr>';
			}
			echo '</tbody></table>';
			self::pagination( $filters['page'], $pages );
		}
		echo '<p class="octohand-actions">';
		/* translators: %d: number of days */
		echo '<span class="description">' . esc_html( sprintf( __( 'Entries older than %d days are deleted automatically.', 'octohand' ), (int) Settings::get( 'activity_days' ) ) ) . '</span> ';
		Admin::button_form( 'activity', 'clear', __( 'Clear the log', 'octohand' ), array(), 'button button-link-delete', true );
		echo '</p>';
		Admin::footer();
	}

	public static function pagination( $current, $pages ) {
		if ( $pages < 2 ) {
			return;
		}
		echo '<div class="tablenav"><div class="tablenav-pages">';
		echo wp_kses_post(
			paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $current,
					'total'   => $pages,
				)
			)
		);
		echo '</div></div>';
	}
}
