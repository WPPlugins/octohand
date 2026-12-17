<?php
/**
 * The Octohand screens in wp-admin: menu, styles, notices, and the form handler
 * every screen posts to.
 *
 * @package Octohand
 */

namespace Octohand\Admin;

defined( 'ABSPATH' ) || exit;

final class Admin {

	const CAP = 'manage_options';

	/** slug suffix => page class. */
	const PAGES = array(
		''            => Dashboard::class,
		'connections' => Connections::class,
		'tools'       => ToolsPage::class,
		'activity'    => ActivityPage::class,
		'history'     => HistoryPage::class,
		'settings'    => SettingsPage::class,
	);

	public static function titles() {
		return array(
			''            => __( 'Dashboard', 'octohand' ),
			'connections' => __( 'Connections', 'octohand' ),
			'tools'       => __( 'Tools', 'octohand' ),
			'activity'    => __( 'Activity Log', 'octohand' ),
			'history'     => __( 'Change History', 'octohand' ),
			'settings'    => __( 'Settings', 'octohand' ),
		);
	}

	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_octohand_action', array( __CLASS__, 'handle' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( OCTOHAND_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function slug( $page = '' ) {
		return '' === $page ? 'octohand' : 'octohand-' . $page;
	}

	public static function url( $page = '', array $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::slug( $page ) ) );
	}

	public static function menu() {
		add_menu_page(
			__( 'Octohand', 'octohand' ),
			__( 'Octohand', 'octohand' ),
			self::CAP,
			self::slug(),
			array( Dashboard::class, 'render' ),
			'dashicons-rest-api',
			80
		);
		foreach ( self::titles() as $page => $title ) {
			add_submenu_page( self::slug(), $title . ' ‹ Octohand', $title, self::CAP, self::slug( $page ), array( self::PAGES[ $page ], 'render' ) );
		}
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Connect an AI app', 'octohand' ) . '</a>' );
		return $links;
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'octohand' ) ) {
			return;
		}
		wp_enqueue_style( 'octohand-admin', OCTOHAND_URL . 'assets/admin.css', array(), OCTOHAND_VERSION );
		wp_enqueue_script( 'octohand-admin', OCTOHAND_URL . 'assets/admin.js', array(), OCTOHAND_VERSION, true );
		wp_localize_script(
			'octohand-admin',
			'octohandAdmin',
			array(
				'copied' => __( 'Copied', 'octohand' ),
				'copy'   => __( 'Copy', 'octohand' ),
				'sure'   => __( 'Are you sure? This cannot be undone.', 'octohand' ),
			)
		);
	}

	/**
	 * One entry point for every form. Checks the nonce and capability, lets the page class
	 * do the work, then redirects back with a notice (post/redirect/get).
	 */
	public static function handle() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'octohand' ), '', array( 'response' => 403 ) );
		}
		$page = isset( $_POST['octohand_page'] ) ? sanitize_key( wp_unslash( $_POST['octohand_page'] ) ) : '';
		$do   = isset( $_POST['octohand_do'] ) ? sanitize_key( wp_unslash( $_POST['octohand_do'] ) ) : '';
		check_admin_referer( 'octohand_' . $page . '_' . $do );

		if ( ! isset( self::PAGES[ $page ] ) ) {
			wp_die( esc_html__( 'Unknown screen.', 'octohand' ) );
		}
		$class  = self::PAGES[ $page ];
		$notice = $class::handle( $do );
		if ( is_array( $notice ) ) {
			self::notice( $notice[0], $notice[1] );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : self::url( $page ) );
		exit;
	}

	/** Stores a one-time notice for the current user. */
	public static function notice( $type, $message ) {
		set_transient( 'octohand_notice_' . get_current_user_id(), array( $type, $message ), 60 );
	}

	/** Opening markup shared by every screen: title, tabs, one-time notice. */
	public static function header( $page ) {
		$titles = self::titles();
		echo '<div class="wrap octohand-wrap">';
		echo '<h1 class="octohand-title">Octohand <span>' . esc_html( $titles[ $page ] ) . '</span></h1>';
		echo '<nav class="nav-tab-wrapper octohand-tabs">';
		foreach ( $titles as $slug => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s">%3$s</a>',
				esc_url( self::url( $slug ) ),
				$slug === $page ? ' nav-tab-active' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		$key    = 'octohand_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( $notice ) {
			delete_transient( $key );
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $notice[0] ), wp_kses_post( $notice[1] ) );
		}
	}

	public static function footer() {
		echo '</div>';
	}

	/** Hidden fields every form needs. */
	public static function form_fields( $page, $do ) {
		echo '<input type="hidden" name="action" value="octohand_action">';
		echo '<input type="hidden" name="octohand_page" value="' . esc_attr( $page ) . '">';
		echo '<input type="hidden" name="octohand_do" value="' . esc_attr( $do ) . '">';
		wp_nonce_field( 'octohand_' . $page . '_' . $do );
	}

	public static function form_open( $page, $do, $class = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>';
		self::form_fields( $page, $do );
	}

	/** A single-button form, e.g. "Revoke" in a table row. */
	public static function button_form( $page, $do, $label, array $fields = array(), $class = 'button', $confirm = false ) {
		self::form_open( $page, $do, 'octohand-inline-form' );
		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		printf( '<button type="submit" class="%1$s"%2$s>%3$s</button>', esc_attr( $class ), $confirm ? ' data-octohand-confirm="1"' : '', esc_html( $label ) );
		echo '</form>';
	}

	/** Shows a value with a Copy button. */
	public static function copy_field( $value, $multiline = false ) {
		$id = 'octohand-copy-' . wp_rand( 100000, 999999 );
		echo '<div class="octohand-copy' . ( $multiline ? ' is-block' : '' ) . '">';
		if ( $multiline ) {
			echo '<pre id="' . esc_attr( $id ) . '">' . esc_html( $value ) . '</pre>';
		} else {
			echo '<code id="' . esc_attr( $id ) . '">' . esc_html( $value ) . '</code>';
		}
		echo '<button type="button" class="button button-small" data-octohand-copy="' . esc_attr( $id ) . '">' . esc_html__( 'Copy', 'octohand' ) . '</button>';
		echo '</div>';
	}

	/** "3 hours ago" from a UTC MySQL date. */
	public static function ago( $mysql_gmt ) {
		if ( ! $mysql_gmt ) {
			return __( 'never', 'octohand' );
		}
		/* translators: %s: time span like "3 hours" */
		return sprintf( __( '%s ago', 'octohand' ), human_time_diff( strtotime( $mysql_gmt . ' UTC' ), time() ) );
	}

	/** Reads a posted text field. */
	public static function post( $key, $default = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in handle().
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $default;
	}

	/** Reads a posted array of keys/slugs. */
	public static function post_list( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in handle().
		return isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ? array_values( array_map( 'sanitize_text_field', wp_unslash( $_POST[ $key ] ) ) ) : array();
	}
}
