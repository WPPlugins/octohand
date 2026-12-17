<?php
/**
 * Tools: switch tool groups and single tools on or off.
 *
 * @package Octohand
 */

namespace Octohand\Admin;

use Octohand\Settings;
use Octohand\Tools\Registry;

defined( 'ABSPATH' ) || exit;

final class ToolsPage {

	/** What a group needs before its tools appear. */
	private static function requirement( $group ) {
		$needs = array(
			'woocommerce' => __( 'Appears when WooCommerce is active.', 'octohand' ),
			'acf'         => __( 'Appears when Advanced Custom Fields (or Secure Custom Fields) is active.', 'octohand' ),
			'events'      => __( 'Appears when The Events Calendar is active.', 'octohand' ),
			'buddypress'  => __( 'Appears when BuddyPress is active.', 'octohand' ),
			'seo'         => __( 'Tools appear for whichever SEO plugin is active: Yoast SEO, Rank Math, All in One SEO, SEOPress, Slim SEO or The SEO Framework.', 'octohand' ),
			'design'      => __( 'Template and global style tools need a block theme.', 'octohand' ),
		);
		return $needs[ $group ] ?? '';
	}

	public static function handle( $do ) {
		if ( 'save' !== $do ) {
			return null;
		}
		$enabled_groups = Admin::post_list( 'groups' );
		$enabled_tools  = Admin::post_list( 'tools' );
		$disabled_tools = array();
		foreach ( Registry::all() as $name => $spec ) {
			if ( ! in_array( $name, $enabled_tools, true ) ) {
				$disabled_tools[] = $name;
			}
		}
		Settings::update(
			array(
				'disabled_groups' => array_values( array_diff( array_keys( Registry::GROUPS ), $enabled_groups ) ),
				'disabled_tools'  => $disabled_tools,
			)
		);
		return array( 'success', __( 'Tool choices saved. AI apps see the change on their next connection.', 'octohand' ) );
	}

	public static function render() {
		Admin::header( 'tools' );
		$by_group = array();
		foreach ( Registry::all() as $spec ) {
			$by_group[ $spec['group'] ][] = $spec;
		}
		$disabled_groups = (array) Settings::get( 'disabled_groups' );
		$disabled_tools  = (array) Settings::get( 'disabled_tools' );
		$levels          = array(
			'read'  => __( 'read', 'octohand' ),
			'write' => __( 'write', 'octohand' ),
		);
		?>
		<p class="octohand-lead"><?php esc_html_e( 'Fewer tools make AI apps faster and more accurate. Switch off anything you will not use. Tools marked "write" can change your site; every change they make is logged and can be undone under Change History.', 'octohand' ); ?></p>
		<?php Admin::form_open( 'tools', 'save', 'octohand-form' ); ?>
		<div class="octohand-groups">
		<?php
		foreach ( Registry::GROUPS as $group => $label ) {
			$tools     = $by_group[ $group ] ?? array();
			$available = array_filter( $tools, array( Registry::class, 'available' ) );
			$on        = ! in_array( $group, $disabled_groups, true );
			?>
			<details class="octohand-group<?php echo $available ? '' : ' is-unavailable'; ?>">
				<summary>
					<label class="octohand-switch">
						<input type="checkbox" name="groups[]" value="<?php echo esc_attr( $group ); ?>" <?php checked( $on ); ?>>
						<span><?php echo esc_html( $label ); ?></span>
					</label>
					<span class="octohand-count">
						<?php
						/* translators: 1: tools available now, 2: tools in the group */
						echo esc_html( sprintf( __( '%1$d of %2$d available', 'octohand' ), count( $available ), count( $tools ) ) );
						?>
					</span>
				</summary>
				<?php if ( count( $available ) < count( $tools ) && self::requirement( $group ) ) : ?>
					<p class="description"><?php echo esc_html( self::requirement( $group ) ); ?></p>
				<?php endif; ?>
				<ul class="octohand-tool-list">
					<?php foreach ( $tools as $spec ) : ?>
						<li>
							<label>
								<input type="checkbox" name="tools[]" value="<?php echo esc_attr( $spec['name'] ); ?>" <?php checked( ! in_array( $spec['name'], $disabled_tools, true ) ); ?>>
								<code><?php echo esc_html( $spec['name'] ); ?></code>
								<span class="octohand-badge is-<?php echo esc_attr( $spec['level'] ); ?>"><?php echo esc_html( $levels[ $spec['level'] ] ); ?></span>
								<?php if ( $spec['destructive'] ) : ?>
									<span class="octohand-badge is-danger"><?php esc_html_e( 'deletes', 'octohand' ); ?></span>
								<?php endif; ?>
								<span class="octohand-tool-desc"><?php echo esc_html( $spec['title'] ); ?></span>
							</label>
						</li>
					<?php endforeach; ?>
				</ul>
			</details>
			<?php
		}
		?>
		</div>

		<p class="submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save tool choices', 'octohand' ); ?></button></p>
		</form>
		<?php
		Admin::footer();
	}
}
