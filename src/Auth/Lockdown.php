<?php
/**
 * Takes every administrative capability away for the rest of a request that was
 * authenticated with an Octohand token.
 *
 * An AI app connected through Octohand works with content and data only. Even when the
 * token belongs to an administrator (or a multisite super admin), nothing it runs can
 * manage plugins, themes, users, site options, files or updates, because WordPress
 * itself answers "no" to those capabilities while the token is in use. This covers our
 * own tools, internal REST calls they make, and any other plugin's code that checks
 * capabilities during the request.
 *
 * @package Octohand
 */

namespace Octohand\Auth;

defined( 'ABSPATH' ) || exit;

final class Lockdown {

	/** Capabilities an AI connection never has, whoever owns the token. */
	const DENIED = array(
		// Site settings.
		'manage_options',
		'manage_privacy_options',
		// Plugins.
		'activate_plugins',
		'install_plugins',
		'update_plugins',
		'delete_plugins',
		'edit_plugins',
		'upload_plugins',
		'resume_plugins',
		// Themes.
		'switch_themes',
		'install_themes',
		'update_themes',
		'delete_themes',
		'edit_themes',
		'upload_themes',
		'resume_themes',
		// Users.
		'create_users',
		'edit_users',
		'delete_users',
		'promote_users',
		'remove_users',
		'add_users',
		// Meta capabilities for user accounts. edit_user is listed because WordPress lets
		// anyone edit their *own* profile without edit_users, and that profile holds the
		// email and password: a connection must not be able to change either.
		'edit_user',
		'delete_user',
		'remove_user',
		'promote_user',
		// Code, files and updates.
		'edit_files',
		'unfiltered_html',
		'unfiltered_upload',
		'update_core',
		'update_php',
		'update_https',
		'install_languages',
		'update_languages',
		'import',
		'export',
		'export_others_personal_data',
		'erase_others_personal_data',
		'view_site_health_checks',
		// Multisite.
		'manage_network',
		'manage_network_options',
		'manage_network_plugins',
		'manage_network_themes',
		'manage_network_users',
		'manage_sites',
		'create_sites',
		'delete_sites',
		'delete_site',
		'upgrade_network',
		'setup_network',
	);

	/** @var bool */
	private static $on = false;

	/** @var int Nesting depth of pause(); while above zero the real capabilities apply. */
	private static $paused = 0;

	/** Switches the lockdown on for the rest of this request. It cannot be switched off. */
	public static function engage() {
		if ( self::$on ) {
			return;
		}
		self::$on = true;
		// map_meta_cap runs for every capability check, including primitive ones and
		// including super admins, so answering do_not_allow here cannot be bypassed by role.
		add_filter( 'map_meta_cap', array( __CLASS__, 'filter' ), PHP_INT_MAX, 2 );
	}

	public static function active() {
		return self::$on;
	}

	public static function filter( $caps, $cap ) {
		if ( self::$paused > 0 ) {
			return $caps;
		}
		if ( in_array( $cap, self::DENIED, true ) || array_intersect( (array) $caps, self::DENIED ) ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	}

	/**
	 * Checks the user's real role, ignoring the lockdown. Only for deciding what someone may
	 * *see* in Octohand's own records (an administrator sees everyone's change history),
	 * never to perform an action.
	 */
	public static function real_can( $cap ) {
		++self::$paused;
		try {
			return current_user_can( $cap );
		} finally {
			--self::$paused;
		}
	}
}
