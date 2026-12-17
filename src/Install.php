<?php
/**
 * Database tables, activation and scheduled clean-up.
 *
 * @package Octohand
 */

namespace Octohand;

defined( 'ABSPATH' ) || exit;

final class Install {

	const DB_VERSION = 1;
	const CRON_HOOK  = 'octohand_daily_cleanup';

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'octohand_' . $name;
	}

	public static function activate() {
		self::create_tables();
		if ( ! get_option( 'octohand_secret' ) ) {
			add_option( 'octohand_secret', wp_generate_password( 64, true, true ), '', false );
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
		add_option( 'octohand_activated', time(), '', false );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Creates missing tables when the stored schema version is behind, e.g. after an
	 * update that skipped the activation hook.
	 */
	public static function maybe_upgrade() {
		if ( (int) get_option( 'octohand_db_version' ) < self::DB_VERSION ) {
			self::activate();
		}
	}

	private static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			'CREATE TABLE ' . self::table( 'tokens' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			kind varchar(10) NOT NULL DEFAULT 'personal',
			name varchar(191) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			token_hash char(64) NOT NULL,
			hint varchar(12) NOT NULL DEFAULT '',
			scopes varchar(100) NOT NULL DEFAULT '',
			expires_at datetime NULL DEFAULT NULL,
			last_used_at datetime NULL DEFAULT NULL,
			last_ip varchar(45) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY user_kind (user_id,kind)
			) $charset;"
		);

		dbDelta(
			'CREATE TABLE ' . self::table( 'activity' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			token_id bigint(20) unsigned NOT NULL DEFAULT 0,
			client varchar(191) NOT NULL DEFAULT '',
			tool varchar(100) NOT NULL DEFAULT '',
			arguments longtext NULL,
			status varchar(10) NOT NULL DEFAULT 'ok',
			message text NULL,
			duration_ms int(10) unsigned NOT NULL DEFAULT 0,
			ip varchar(45) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY tool (tool)
			) $charset;"
		);

		dbDelta(
			'CREATE TABLE ' . self::table( 'changes' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			activity_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			token_id bigint(20) unsigned NOT NULL DEFAULT 0,
			tool varchar(100) NOT NULL DEFAULT '',
			object_type varchar(40) NOT NULL DEFAULT '',
			object_id varchar(64) NOT NULL DEFAULT '',
			action varchar(10) NOT NULL DEFAULT 'update',
			before_state longtext NULL,
			after_state longtext NULL,
			reverted_at datetime NULL DEFAULT NULL,
			reverted_by bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY object (object_type,object_id),
			KEY created_at (created_at)
			) $charset;"
		);

		update_option( 'octohand_db_version', self::DB_VERSION, false );
	}

	/**
	 * Daily clean-up: log rows older than their retention window.
	 */
	public static function cleanup() {
		global $wpdb;

		$activity_days = max( 1, (int) Settings::get( 'activity_days' ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::table( 'activity' ), gmdate( 'Y-m-d H:i:s', time() - $activity_days * DAY_IN_SECONDS ) ) );

		$history_days = max( 1, (int) Settings::get( 'history_days' ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::table( 'changes' ), gmdate( 'Y-m-d H:i:s', time() - $history_days * DAY_IN_SECONDS ) ) );
	}
}
