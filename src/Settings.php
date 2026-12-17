<?php
/**
 * All plugin settings live in one option, with defaults filled in on read.
 *
 * @package Octohand
 */

namespace Octohand;

defined( 'ABSPATH' ) || exit;

final class Settings {

	const OPTION = 'octohand_settings';

	/** @var array|null */
	private static $cache = null;

	public static function defaults() {
		return array(
			'force_draft'          => false,
			'rate_limit'           => 60,
			'ip_allowlist'         => '',
			'ip_source'            => 'remote_addr',
			'activity_enabled'     => true,
			'activity_days'        => 30,
			'history_enabled'      => true,
			'history_days'         => 90,
			'disabled_tools'       => array(),
			'disabled_groups'      => array(),
			'max_upload_mb'        => 0,
		);
	}

	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function update( array $changes ) {
		$all = array_merge( self::all(), $changes );
		$all = array_intersect_key( $all, self::defaults() );
		update_option( self::OPTION, $all, true );
		self::$cache = $all;
	}

	public static function tool_enabled( $name, $group ) {
		return ! in_array( $name, (array) self::get( 'disabled_tools' ), true )
			&& ! in_array( $group, (array) self::get( 'disabled_groups' ), true );
	}
}
