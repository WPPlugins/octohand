<?php
/**
 * Change History: everything an AI changed, what it looked like before and after, and a
 * one-click Undo.
 *
 * @package Octohand
 */

namespace Octohand\Admin;

use Octohand\History\Recorder;
use Octohand\Install;
use Octohand\Settings;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class HistoryPage {

	const PER_PAGE = 30;

	public static function handle( $do ) {
		if ( 'undo' === $do ) {
			try {
				$result = Recorder::revert( (int) Admin::post( 'change_id' ), '1' === Admin::post( 'force' ) );
				$msg    = sprintf( /* translators: %d: change number */ __( 'Change #%d undone.', 'octohand' ), (int) $result['reverted_change'] );
				if ( ! empty( $result['note'] ) ) {
					$msg .= ' ' . $result['note'];
				}
				return array( 'success', esc_html( $msg ) );
			} catch ( ToolError $e ) {
				if ( ! empty( $e->details['later_changes'] ) ) {
					/* translators: %s: list of change numbers */
					return array( 'error', esc_html( sprintf( __( 'The same item was changed again later (#%s). Undo those later changes first, newest first, so nothing is lost.', 'octohand' ), implode( ', #', $e->details['later_changes'] ) ) ) );
				}
				return array( 'error', esc_html( $e->getMessage() ) );
			}
		}
		if ( 'clear' === $do ) {
			global $wpdb;
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Install::table( 'changes' ) ) );
			return array( 'success', __( 'Change history cleared. Earlier changes can no longer be undone.', 'octohand' ) );
		}
		return null;
	}

	/** A readable label for the changed object, with a link to edit it when possible. */
	private static function object_label( array $c ) {
		$id = $c['object_id'];
		switch ( $c['object_type'] ) {
			case 'post':
			case 'aioseo':
				$post = get_post( (int) $id );
				if ( $post ) {
					$link = get_edit_post_link( $post->ID );
					$text = ( $post->post_title ? $post->post_title : __( '(no title)', 'octohand' ) ) . ' (' . $post->post_type . ' #' . $post->ID . ')';
					return $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $text ) . '</a>' : esc_html( $text );
				}
				return esc_html( sprintf( /* translators: %s: id */ __( 'Deleted item #%s', 'octohand' ), $id ) );
			case 'term':
				$term = get_term( (int) $id );
				return $term && ! is_wp_error( $term ) ? esc_html( $term->name . ' (' . $term->taxonomy . ')' ) : esc_html( 'term #' . $id );
			case 'user':
				$user = get_userdata( (int) $id );
				return esc_html( $user ? $user->user_login : 'user #' . $id );
			case 'options':
				return esc_html__( 'Site settings', 'octohand' ) . ': <code>' . esc_html( $id ) . '</code>';
			default:
				return esc_html( $c['object_type'] . ' ' . $id );
		}
	}

	public static function render() {
		Admin::header( 'history' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging.
		$page  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$data  = Recorder::query(
			array(
				'limit'  => self::PER_PAGE,
				'offset' => ( $page - 1 ) * self::PER_PAGE,
			)
		);
		$pages = (int) ceil( $data['total'] / self::PER_PAGE );

		echo '<p class="octohand-lead">' . esc_html__( 'Every change an AI app makes is saved with a copy of how things looked before. "Undo" puts it back. Undoing is itself recorded, so an undo can be undone too.', 'octohand' ) . '</p>';
		if ( ! Settings::get( 'history_enabled' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . wp_kses_post( sprintf( /* translators: %s: settings link */ __( 'Change history is switched off, so new changes cannot be undone. <a href="%s">Turn it on in Settings</a>.', 'octohand' ), esc_url( Admin::url( 'settings' ) ) ) ) . '</p></div>';
		}

		if ( ! $data['changes'] ) {
			echo '<p>' . esc_html__( 'No changes recorded yet.', 'octohand' ) . '</p>';
		} else {
			$actions = array(
				'create' => __( 'Created', 'octohand' ),
				'update' => __( 'Changed', 'octohand' ),
				'delete' => __( 'Deleted', 'octohand' ),
				'revert' => __( 'Undo', 'octohand' ),
			);
			echo '<table class="widefat striped octohand-table"><thead><tr>';
			foreach ( array( '#', __( 'When', 'octohand' ), __( 'What', 'octohand' ), __( 'Item', 'octohand' ), __( 'By', 'octohand' ), __( 'What changed', 'octohand' ), '' ) as $head ) {
				echo '<th>' . esc_html( $head ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $data['changes'] as $summary ) {
				$full = Recorder::get( $summary['id'] );
				$diff = $full ? Recorder::diff( $full['before'], $full['after'] ) : array();
				echo '<tr' . ( $summary['reverted'] ? ' class="is-expired"' : '' ) . '>';
				echo '<td>' . esc_html( $summary['id'] ) . '</td>';
				echo '<td>' . esc_html( human_time_diff( strtotime( $summary['date'] ), time() ) . ' ' . __( 'ago', 'octohand' ) ) . '</td>';
				echo '<td>' . esc_html( $actions[ $summary['action'] ] ?? $summary['action'] ) . '<br><code>' . esc_html( $summary['tool'] ) . '</code></td>';
				echo '<td>' . wp_kses_post( self::object_label( $summary ) ) . '</td>';
				echo '<td>' . esc_html( $summary['user'] ) . '</td>';
				echo '<td>';
				if ( $diff ) {
					/* translators: %d: number of fields */
					echo '<details><summary>' . esc_html( sprintf( _n( '%d field', '%d fields', count( $diff ), 'octohand' ), count( $diff ) ) ) . '</summary><dl class="octohand-diff">';
					foreach ( array_slice( $diff, 0, 25, true ) as $field => $pair ) {
						echo '<dt>' . esc_html( $field ) . '</dt>';
						echo '<dd><del>' . esc_html( self::short( $pair['before'] ) ) . '</del> → <ins>' . esc_html( self::short( $pair['after'] ) ) . '</ins></dd>';
					}
					echo '</dl></details>';
				} else {
					echo '<span class="description">—</span>';
				}
				echo '</td><td>';
				if ( $summary['reverted'] ) {
					echo '<span class="description">' . esc_html__( 'undone', 'octohand' ) . '</span>';
				} else {
					Admin::button_form( 'history', 'undo', __( 'Undo', 'octohand' ), array( 'change_id' => $summary['id'] ), 'button button-small' );
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
			ActivityPage::pagination( $page, $pages );
		}

		echo '<p class="octohand-actions">';
		/* translators: %d: number of days */
		echo '<span class="description">' . esc_html( sprintf( __( 'Changes older than %d days are deleted automatically and can then no longer be undone.', 'octohand' ), (int) Settings::get( 'history_days' ) ) ) . '</span> ';
		Admin::button_form( 'history', 'clear', __( 'Clear history', 'octohand' ), array(), 'button button-link-delete', true );
		echo '</p>';
		Admin::footer();
	}

	private static function short( $value ) {
		if ( null === $value ) {
			return '(none)';
		}
		$text = is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );
		$text = wp_strip_all_tags( $text );
		return mb_strlen( $text ) > 140 ? mb_substr( $text, 0, 140 ) . '…' : ( '' === $text ? '(empty)' : $text );
	}
}
