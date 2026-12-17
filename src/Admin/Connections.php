<?php
/**
 * Connections: personal access tokens for AI apps.
 *
 * @package Octohand
 */

namespace Octohand\Admin;

use Octohand\Auth\Tokens;
use Octohand\Mcp\Endpoint;

defined( 'ABSPATH' ) || exit;

final class Connections {

	const FRESH = 'octohand_fresh_token_';

	public static function handle( $do ) {
		switch ( $do ) {
			case 'create_token':
				$name    = Admin::post( 'token_name', __( 'AI app', 'octohand' ) );
				$user_id = (int) Admin::post( 'token_user', (string) get_current_user_id() );
				$user    = get_userdata( $user_id );
				if ( ! $user || ! user_can( $user, 'edit_posts' ) ) {
					return array( 'error', __( 'Pick a user who can at least write posts.', 'octohand' ) );
				}
				$scopes = Tokens::clean_scopes( array_merge( array( 'read' ), Admin::post_list( 'token_scopes' ) ) );
				$days  = (int) Admin::post( 'token_days', '0' );
				$token = Tokens::issue(
					'personal',
					$user_id,
					array(
						'name'   => '' !== $name ? $name : __( 'AI app', 'octohand' ),
						'scopes' => $scopes,
						'ttl'    => $days > 0 ? $days * DAY_IN_SECONDS : 0,
					)
				);
				// Kept for five minutes so the next page load can show it once. Never stored in plain text otherwise.
				set_transient( self::FRESH . get_current_user_id(), $token['token'], 5 * MINUTE_IN_SECONDS );
				return array( 'success', __( 'Token created. Copy it now — for your security it is shown only once.', 'octohand' ) );

			case 'revoke_token':
				Tokens::revoke( (int) Admin::post( 'token_id' ) );
				return array( 'success', __( 'Token revoked. Apps using it are disconnected immediately.', 'octohand' ) );

		}
		return null;
	}

	public static function render() {
		Admin::header( 'connections' );
		$fresh = get_transient( self::FRESH . get_current_user_id() );
		if ( $fresh ) {
			delete_transient( self::FRESH . get_current_user_id() );
			self::fresh_token( $fresh );
		}
		?>
		<div class="octohand-grid">
			<section class="octohand-card">
				<h2><?php esc_html_e( 'Create a token', 'octohand' ); ?></h2>
				<p><?php esc_html_e( 'A token is a password for one AI app. The app acts as the WordPress user you pick and can never do more than that user can.', 'octohand' ); ?></p>
				<?php Admin::form_open( 'connections', 'create_token', 'octohand-form' ); ?>
					<p>
						<label for="octohand-token-name"><strong><?php esc_html_e( 'Name', 'octohand' ); ?></strong></label><br>
						<input type="text" id="octohand-token-name" name="token_name" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Cursor on my laptop', 'octohand' ); ?>" required>
					</p>
					<p>
						<label for="octohand-token-user"><strong><?php esc_html_e( 'Acts as user', 'octohand' ); ?></strong></label><br>
						<?php
						wp_dropdown_users(
							array(
								'name'       => 'token_user',
								'id'         => 'octohand-token-user',
								'selected'   => get_current_user_id(),
								'capability' => 'edit_posts',
							)
						);
						?>
						<br><span class="description"><?php esc_html_e( 'Tip: an Editor or Author account limits the AI to the content that user may edit.', 'octohand' ); ?></span>
					</p>
					<fieldset>
						<legend><strong><?php esc_html_e( 'Allowed to', 'octohand' ); ?></strong></legend>
						<label><input type="checkbox" checked disabled> <?php esc_html_e( 'Read content and settings', 'octohand' ); ?></label><br>
						<label><input type="checkbox" name="token_scopes[]" value="write" checked> <?php esc_html_e( 'Create, edit and delete content', 'octohand' ); ?></label>
					</fieldset>
					<p>
						<label for="octohand-token-days"><strong><?php esc_html_e( 'Expires', 'octohand' ); ?></strong></label><br>
						<select name="token_days" id="octohand-token-days">
							<option value="0"><?php esc_html_e( 'Never', 'octohand' ); ?></option>
							<option value="30"><?php esc_html_e( 'In 30 days', 'octohand' ); ?></option>
							<option value="90" selected><?php esc_html_e( 'In 90 days', 'octohand' ); ?></option>
							<option value="365"><?php esc_html_e( 'In a year', 'octohand' ); ?></option>
						</select>
					</p>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Create token', 'octohand' ); ?></button></p>
				</form>
			</section>

			<section class="octohand-card">
				<h2><?php esc_html_e( 'Connection address', 'octohand' ); ?></h2>
				<p><?php esc_html_e( 'Give your AI app this address and a token. The app sends the token in the Authorization header ("Bearer" followed by the token).', 'octohand' ); ?></p>
				<?php Admin::copy_field( Endpoint::url() ); ?>
				<p class="description"><?php esc_html_e( 'An AI connection never gets administrator powers, even when an administrator creates the token: it cannot manage plugins, themes, users, site settings or files. It works with content only.', 'octohand' ); ?></p>
			</section>

			<section class="octohand-card octohand-span-2">
				<h2><?php esc_html_e( 'Tokens', 'octohand' ); ?></h2>
				<?php self::tokens_table(); ?>
			</section>
		</div>
		<?php
		Admin::footer();
	}

	private static function fresh_token( $token ) {
		?>
		<section class="octohand-card octohand-fresh">
			<h2><?php esc_html_e( 'Your new token', 'octohand' ); ?></h2>
			<p><strong><?php esc_html_e( 'Copy it now. It will not be shown again; if you lose it, revoke it and create another.', 'octohand' ); ?></strong></p>
			<?php Admin::copy_field( $token ); ?>
			<h3><?php esc_html_e( 'Settings for your app, with the token filled in', 'octohand' ); ?></h3>
			<?php Guides::render( $token ); ?>
		</section>
		<?php
	}

	private static function tokens_table() {
		$tokens = Tokens::list_personal();
		if ( ! $tokens ) {
			echo '<p>' . esc_html__( 'No tokens yet.', 'octohand' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped octohand-table"><thead><tr>';
		foreach ( array( __( 'Name', 'octohand' ), __( 'Acts as', 'octohand' ), __( 'Allowed', 'octohand' ), __( 'Created', 'octohand' ), __( 'Last used', 'octohand' ), __( 'Expires', 'octohand' ), '' ) as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $tokens as $t ) {
			$user    = get_userdata( (int) $t->user_id );
			$expired = $t->expires_at && strtotime( $t->expires_at . ' UTC' ) < time();
			echo '<tr' . ( $expired ? ' class="is-expired"' : '' ) . '>';
			echo '<td><strong>' . esc_html( $t->name ) . '</strong><br><code>…' . esc_html( $t->hint ) . '</code></td>';
			echo '<td>' . esc_html( $user ? $user->user_login : __( '(deleted user)', 'octohand' ) ) . '</td>';
			echo '<td>' . esc_html( str_replace( ' ', ', ', $t->scopes ) ) . '</td>';
			echo '<td>' . esc_html( Admin::ago( $t->created_at ) ) . '</td>';
			echo '<td>' . esc_html( Admin::ago( $t->last_used_at ) ) . ( $t->last_ip ? '<br><span class="description">' . esc_html( $t->last_ip ) . '</span>' : '' ) . '</td>';
			echo '<td>' . esc_html( $t->expires_at ? ( $expired ? __( 'Expired', 'octohand' ) : wp_date( get_option( 'date_format' ), strtotime( $t->expires_at . ' UTC' ) ) ) : __( 'Never', 'octohand' ) ) . '</td>';
			echo '<td>';
			Admin::button_form( 'connections', 'revoke_token', __( 'Revoke', 'octohand' ), array( 'token_id' => $t->id ), 'button button-link-delete', true );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
