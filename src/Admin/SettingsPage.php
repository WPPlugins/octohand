<?php
/**
 * Settings: safety limits, logging, sign-in and access rules.
 *
 * @package Octohand
 */

namespace Octohand\Admin;

use Octohand\Auth\Caller;
use Octohand\Settings;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {

	public static function handle( $do ) {
		if ( 'save' !== $do ) {
			return null;
		}
		$flag = static function ( $key ) {
			return '1' === Admin::post( $key );
		};
		$num  = static function ( $key, $min, $max ) {
			return max( $min, min( $max, (int) Admin::post( $key ) ) );
		};

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in Admin::handle().
		$allowlist = isset( $_POST['ip_allowlist'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ip_allowlist'] ) ) : '';
		$bad       = array();
		foreach ( preg_split( '/[\s,]+/', $allowlist, -1, PREG_SPLIT_NO_EMPTY ) as $entry ) {
			$ip = explode( '/', $entry )[0];
			if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				$bad[] = $entry;
			}
		}
		if ( $bad ) {
			/* translators: %s: invalid entries */
			return array( 'error', esc_html( sprintf( __( 'These IP allowlist entries are not valid addresses: %s. Nothing was saved.', 'octohand' ), implode( ', ', $bad ) ) ) );
		}
		if ( $allowlist && ! Caller::ip_allowed( Caller::ip() ) ) {
			// Warn, but still save: the admin may be setting it up for a remote AI server on purpose.
			Admin::notice( 'warning', esc_html__( 'Note: your own current IP address is not on the allowlist.', 'octohand' ) );
		}

		Settings::update(
			array(
				'force_draft'         => $flag( 'force_draft' ),
				'rate_limit'          => $num( 'rate_limit', 0, 10000 ),
				'ip_allowlist'        => $allowlist,
				'ip_source'           => in_array( Admin::post( 'ip_source' ), array( 'remote_addr', 'cloudflare', 'forwarded', 'real_ip' ), true ) ? Admin::post( 'ip_source' ) : 'remote_addr',
				'activity_enabled'    => $flag( 'activity_enabled' ),
				'activity_days'       => $num( 'activity_days', 1, 3650 ),
				'history_enabled'     => $flag( 'history_enabled' ),
				'history_days'        => $num( 'history_days', 1, 3650 ),
				'max_upload_mb'       => $num( 'max_upload_mb', 0, 1024 ),
			)
		);
		return array( 'success', __( 'Settings saved.', 'octohand' ) );
	}

	private static function checkbox( $key, $label, $help = '' ) {
		printf(
			'<label><input type="checkbox" name="%1$s" value="1" %2$s> %3$s</label>%4$s',
			esc_attr( $key ),
			checked( (bool) Settings::get( $key ), true, false ),
			esc_html( $label ),
			$help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
		);
	}

	private static function number( $key, $value, $suffix, $help = '' ) {
		printf(
			'<input type="number" name="%1$s" value="%2$d" class="small-text" min="0"> %3$s%4$s',
			esc_attr( $key ),
			(int) $value,
			esc_html( $suffix ),
			$help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
		);
	}

	public static function render() {
		Admin::header( 'settings' );
		Admin::form_open( 'settings', 'save', 'octohand-form' );
		?>
		<h2><?php esc_html_e( 'Safety', 'octohand' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'New content', 'octohand' ); ?></th>
				<td><?php self::checkbox( 'force_draft', __( 'Always save new posts, pages and products as drafts', 'octohand' ), __( 'The AI can still write, but nothing goes live until you publish it yourself.', 'octohand' ) ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Request limit', 'octohand' ); ?></th>
				<td><?php self::number( 'rate_limit', Settings::get( 'rate_limit' ), __( 'requests per minute, per connection', 'octohand' ), __( 'Stops a runaway AI loop from hammering your server. 0 means no limit.', 'octohand' ) ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="octohand-ip"><?php esc_html_e( 'IP allowlist', 'octohand' ); ?></label></th>
				<td>
					<textarea id="octohand-ip" name="ip_allowlist" rows="3" class="large-text code" placeholder="203.0.113.5&#10;198.51.100.0/24"><?php echo esc_textarea( Settings::get( 'ip_allowlist' ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One address or range per line. Leave empty to allow connections from anywhere. Only use this when your AI app always connects from the same address, such as an app on your own computer or server.', 'octohand' ); ?></p>
					<p>
						<label for="octohand-ip-source"><?php esc_html_e( 'Read the visitor address from:', 'octohand' ); ?></label>
						<select id="octohand-ip-source" name="ip_source">
							<option value="remote_addr" <?php selected( Settings::get( 'ip_source' ), 'remote_addr' ); ?>><?php esc_html_e( 'The connection itself (default, safest)', 'octohand' ); ?></option>
							<option value="cloudflare" <?php selected( Settings::get( 'ip_source' ), 'cloudflare' ); ?>><?php esc_html_e( 'Cloudflare (CF-Connecting-IP)', 'octohand' ); ?></option>
							<option value="forwarded" <?php selected( Settings::get( 'ip_source' ), 'forwarded' ); ?>><?php esc_html_e( 'A proxy or load balancer (X-Forwarded-For)', 'octohand' ); ?></option>
							<option value="real_ip" <?php selected( Settings::get( 'ip_source' ), 'real_ip' ); ?>><?php esc_html_e( 'Nginx proxy (X-Real-IP)', 'octohand' ); ?></option>
						</select>
					</p>
					<p class="description"><?php esc_html_e( 'Only change this if your site really sits behind that service; otherwise anyone could fake their address.', 'octohand' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Uploads', 'octohand' ); ?></th>
				<td><?php self::number( 'max_upload_mb', Settings::get( 'max_upload_mb' ), __( 'MB largest file an AI may upload', 'octohand' ), __( '0 uses your site\'s normal upload limit.', 'octohand' ) ); ?></td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Logs', 'octohand' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Activity log', 'octohand' ); ?></th>
				<td>
					<?php self::checkbox( 'activity_enabled', __( 'Record every action AI apps take', 'octohand' ) ); ?><br>
					<?php esc_html_e( 'Keep for', 'octohand' ); ?> <?php self::number( 'activity_days', Settings::get( 'activity_days' ), __( 'days', 'octohand' ) ); ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Change history', 'octohand' ); ?></th>
				<td>
					<?php self::checkbox( 'history_enabled', __( 'Save a copy before every change so it can be undone', 'octohand' ) ); ?><br>
					<?php esc_html_e( 'Keep for', 'octohand' ); ?> <?php self::number( 'history_days', Settings::get( 'history_days' ), __( 'days', 'octohand' ) ); ?>
				</td>
			</tr>
		</table>

		<p class="submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save settings', 'octohand' ); ?></button></p>
		</form>
		<?php
		Admin::footer();
	}
}
