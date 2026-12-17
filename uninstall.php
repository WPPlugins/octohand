<?php
/**
 * Runs when the plugin is deleted from the Plugins screen: removes its tables, options,
 * transients and scheduled event. Deactivating alone keeps everything.
 *
 * @package Octohand
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes everything Octohand stored on one site.
 */
function octohand_uninstall_site() {
	global $wpdb;

	foreach ( array( 'tokens', 'activity', 'changes' ) as $name ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'octohand_' . $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing this plugin's own tables.
	}

	foreach ( array( 'octohand_settings', 'octohand_secret', 'octohand_db_version', 'octohand_activated' ) as $option ) {
		delete_option( $option );
	}

	// Transients: rate-limit counters, diagnostics, notices.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_octohand\_%' OR option_name LIKE '\_transient\_timeout\_octohand\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	wp_clear_scheduled_hook( 'octohand_daily_cleanup' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $octohand_site_id ) {
		switch_to_blog( $octohand_site_id );
		octohand_uninstall_site();
		restore_current_blog();
	}
} else {
	octohand_uninstall_site();
}
