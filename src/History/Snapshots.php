<?php
/**
 * Captures and restores the state of WordPress objects for the change history.
 *
 * Each object type has a "take" (read the current state into a plain array) and a
 * "restore" (put a captured state back). Undo is simply restore(before).
 *
 * User accounts are not covered: the AI connection cannot change users, so there is
 * nothing of theirs to undo. An add-on that registers tools of its own can handle
 * further object types through the octohand_snapshot_take, octohand_snapshot_restore and
 * octohand_can_restore filters.
 *
 * @package Octohand
 */

namespace Octohand\History;

use Octohand\Tools\Rest;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class Snapshots {

	const POST_FIELDS = array( 'post_title', 'post_content', 'post_excerpt', 'post_status', 'post_name', 'post_parent', 'menu_order', 'post_author', 'post_date', 'post_date_gmt', 'comment_status', 'ping_status', 'post_password', 'post_type', 'post_mime_type' );

	/** Meta that changes on every edit and would only add noise. */
	const SKIP_META = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_encloseme', '_pingme' );

	const COMMENT_FIELDS = array( 'comment_content', 'comment_approved', 'comment_author', 'comment_author_email', 'comment_author_url', 'comment_parent', 'comment_post_ID', 'comment_type', 'user_id', 'comment_date', 'comment_date_gmt' );

	public static function take( $type, $id ) {
		if ( null === $id || '' === $id ) {
			return null;
		}
		switch ( $type ) {
			case 'post':
				return self::take_post( (int) $id );
			case 'term':
				return self::take_term( (int) $id );
			case 'comment':
				return self::take_comment( (int) $id );
			case 'options':
				return self::take_options( $id );
			case 'template':
				return self::take_template( (string) $id );
			case 'wc_order':
				return self::take_order( (int) $id );
			case 'aioseo':
				return \Octohand\Tools\Catalog\Seo::aioseo_active() && get_post( (int) $id ) ? \Octohand\Tools\Catalog\Seo::aioseo_state( (int) $id ) : null;
		}
		/** Lets an add-on capture the state of an object type of its own. */
		return apply_filters( 'octohand_snapshot_take', null, $type, $id );
	}

	/**
	 * Puts $state back onto the object. A null state means the object did not exist
	 * before, so restoring it means removing it again.
	 *
	 * @return string|int The object ID after the restore (it can change when a
	 *                    permanently deleted term or comment is recreated).
	 */
	public static function restore( $type, $id, $state ) {
		switch ( $type ) {
			case 'post':
				return self::restore_post( (int) $id, $state );
			case 'term':
				return self::restore_term( (int) $id, $state );
			case 'comment':
				return self::restore_comment( (int) $id, $state );
			case 'options':
				return self::restore_options( $id, $state );
			case 'template':
				return self::restore_template( (string) $id, $state );
			case 'wc_order':
				return self::restore_order( (int) $id, $state );
			case 'aioseo':
				if ( $state && \Octohand\Tools\Catalog\Seo::aioseo_active() ) {
					\Octohand\Tools\Catalog\Seo::aioseo_save( (int) $id, $state );
				}
				return $id;
		}
		/** Lets an add-on restore an object type of its own. Return the object ID when handled. */
		$handled = apply_filters( 'octohand_snapshot_restore', null, $type, $id, $state );
		if ( null !== $handled ) {
			return $handled;
		}
		throw new ToolError( esc_html( sprintf( 'Changes to "%s" objects cannot be undone.', $type ) ) );
	}

	/* ---------- posts (also pages, custom types, media, menu items, blocks, styles) ---------- */

	private static function take_post( $id ) {
		$post = get_post( $id );
		if ( ! $post ) {
			return null;
		}
		$state = array( 'ID' => $post->ID );
		foreach ( self::POST_FIELDS as $field ) {
			$state[ $field ] = $post->$field;
		}
		$state['meta'] = self::meta_of( 'post', $id );

		$state['terms'] = array();
		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$ids = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $ids ) ) {
				$state['terms'][ $taxonomy ] = array_map( 'intval', $ids );
			}
		}
		if ( 'post' === $post->post_type ) {
			$state['sticky'] = is_sticky( $id );
		}
		return $state;
	}

	private static function restore_post( $id, $state ) {
		$current = get_post( $id );

		if ( null === $state ) {
			if ( ! $current ) {
				return $id;
			}
			$done = 'attachment' === $current->post_type || ! EMPTY_TRASH_DAYS ? wp_delete_post( $id, true ) : wp_trash_post( $id );
			if ( ! $done ) {
				throw new ToolError( 'WordPress refused to remove the item that was created.' );
			}
			return $id;
		}

		$fields = array_intersect_key( $state, array_flip( self::POST_FIELDS ) );
		if ( ! $current ) {
			if ( 'attachment' === $state['post_type'] ) {
				throw new ToolError( 'This media file was permanently deleted, and its file is gone from the server, so it cannot be brought back.' );
			}
			$fields['import_id'] = $id;
			$id                  = wp_insert_post( wp_slash( $fields ), true );
		} else {
			if ( 'trash' === $current->post_status && 'trash' !== $state['post_status'] ) {
				wp_untrash_post( $id );
			}
			$fields['ID'] = $id;
			$id           = wp_update_post( wp_slash( $fields ), true );
		}
		if ( is_wp_error( $id ) ) {
			throw ToolError::from_wp_error( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- tool errors are sent as JSON, not HTML; messages are escaped where they are created.
		}

		self::put_meta( 'post', $id, $state['meta'] );
		foreach ( (array) $state['terms'] as $taxonomy => $term_ids ) {
			if ( taxonomy_exists( $taxonomy ) ) {
				wp_set_object_terms( $id, array_map( 'intval', $term_ids ), $taxonomy );
			}
		}
		if ( isset( $state['sticky'] ) ) {
			$state['sticky'] ? stick_post( $id ) : unstick_post( $id );
		}
		clean_post_cache( $id );
		if ( 'product' === $state['post_type'] && function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( $id );
		}
		return $id;
	}

	/* ---------- terms (categories, tags, custom taxonomies, menus) ---------- */

	private static function take_term( $id ) {
		$term = get_term( $id );
		if ( ! $term || is_wp_error( $term ) ) {
			return null;
		}
		return array(
			'term_id'     => $term->term_id,
			'taxonomy'    => $term->taxonomy,
			'name'        => $term->name,
			'slug'        => $term->slug,
			'description' => $term->description,
			'parent'      => $term->parent,
			'meta'        => self::meta_of( 'term', $id ),
		);
	}

	private static function restore_term( $id, $state ) {
		$current = get_term( $id );
		$exists  = $current && ! is_wp_error( $current );

		if ( null === $state ) {
			if ( $exists ) {
				$done = wp_delete_term( $id, $current->taxonomy );
				if ( is_wp_error( $done ) ) {
					throw ToolError::from_wp_error( $done ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- tool errors are sent as JSON, not HTML; messages are escaped where they are created.
				}
			}
			return $id;
		}

		$args = array(
			'name'        => $state['name'],
			'slug'        => $state['slug'],
			'description' => $state['description'],
			'parent'      => (int) $state['parent'],
		);
		$result = $exists ? wp_update_term( $id, $state['taxonomy'], wp_slash( $args ) ) : wp_insert_term( wp_slash( $state['name'] ), $state['taxonomy'], wp_slash( $args ) );
		if ( is_wp_error( $result ) ) {
			throw ToolError::from_wp_error( $result ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- tool errors are sent as JSON, not HTML; messages are escaped where they are created.
		}
		$id = (int) $result['term_id'];
		self::put_meta( 'term', $id, $state['meta'] );
		return $id;
	}

	/* ---------- comments ---------- */

	private static function take_comment( $id ) {
		$comment = get_comment( $id );
		if ( ! $comment ) {
			return null;
		}
		$state = array( 'comment_ID' => (int) $comment->comment_ID );
		foreach ( self::COMMENT_FIELDS as $field ) {
			$state[ $field ] = $comment->$field;
		}
		$state['meta'] = self::meta_of( 'comment', $id );
		return $state;
	}

	private static function restore_comment( $id, $state ) {
		$current = get_comment( $id );
		if ( null === $state ) {
			if ( $current ) {
				wp_delete_comment( $id, true );
			}
			return $id;
		}
		$fields = array_intersect_key( $state, array_flip( self::COMMENT_FIELDS ) );
		if ( $current ) {
			$fields['comment_ID'] = $id;
			$result               = wp_update_comment( wp_slash( $fields ), true );
			if ( is_wp_error( $result ) ) {
				throw ToolError::from_wp_error( $result ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- tool errors are sent as JSON, not HTML; messages are escaped where they are created.
			}
		} else {
			$id = wp_insert_comment( wp_slash( $fields ) );
			if ( ! $id ) {
				throw new ToolError( 'WordPress could not recreate the deleted comment.' );
			}
		}
		self::put_meta( 'comment', $id, $state['meta'] );
		return $id;
	}

	/* ---------- options (site settings) ---------- */

	/** $names is a comma-separated list of option names. */
	private static function take_options( $names ) {
		$state = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', (string) $names ) ) ) as $name ) {
			$state[ $name ] = get_option( $name );
		}
		return $state;
	}

	private static function restore_options( $names, $state ) {
		// Only presentation and reading settings are ever put back. AI connections have no
		// manage_options (see Auth\Lockdown), so only an administrator in wp-admin gets here.
		$allowed = array_values( \Octohand\Tools\Catalog\Site::SETTINGS );
		foreach ( (array) $state as $name => $value ) {
			if ( in_array( $name, $allowed, true ) ) {
				update_option( $name, $value );
			}
		}
		return $names;
	}

	/* ---------- block templates ---------- */

	private static function take_template( $id ) {
		$template = get_block_template( $id, 'wp_template' );
		if ( ! $template ) {
			$template = get_block_template( $id, 'wp_template_part' );
		}
		if ( ! $template ) {
			return null;
		}
		return array(
			'id'        => $template->id,
			'type'      => $template->type,
			'source'    => $template->source,
			'wp_id'     => $template->wp_id,
			'content'   => $template->content,
			'title'     => $template->title,
		);
	}

	private static function restore_template( $id, $state ) {
		if ( null === $state ) {
			return $id;
		}
		$route = '/wp/v2/' . ( 'wp_template_part' === $state['type'] ? 'template-parts' : 'templates' ) . '/' . $id;
		if ( 'theme' === $state['source'] ) {
			// The theme file was in use before, so drop the customisation to fall back to it.
			$current = self::take_template( $id );
			if ( $current && 'custom' === $current['source'] ) {
				Rest::delete( $route, array( 'force' => true ) );
			}
			return $id;
		}
		Rest::post( $route, array( 'content' => $state['content'] ) );
		return $id;
	}

	/* ---------- WooCommerce orders (may live outside the posts table) ---------- */

	private static function take_order( $id ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		$order = wc_get_order( $id );
		if ( ! $order ) {
			return null;
		}
		return array(
			'id'            => $order->get_id(),
			'status'        => $order->get_status(),
			'customer_note' => $order->get_customer_note(),
			'billing'       => $order->get_address( 'billing' ),
			'shipping'      => $order->get_address( 'shipping' ),
		);
	}

	private static function restore_order( $id, $state ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
		if ( null === $state ) {
			if ( $order ) {
				$order->delete( false );
			}
			return $id;
		}
		if ( ! $order ) {
			throw new ToolError( 'This order was permanently deleted and cannot be restored.' );
		}
		$order->set_customer_note( $state['customer_note'] );
		$order->set_address( $state['billing'], 'billing' );
		$order->set_address( $state['shipping'], 'shipping' );
		$order->set_status( $state['status'] );
		$order->save();
		return $id;
	}

	/* ---------- shared meta helpers ---------- */

	private static function meta_of( $type, $id ) {
		$all = get_metadata( $type, $id );
		$out = array();
		foreach ( (array) $all as $key => $values ) {
			if ( ! in_array( $key, self::SKIP_META, true ) ) {
				$out[ $key ] = array_values( (array) $values );
			}
		}
		return $out;
	}

	/**
	 * Makes the object's meta match $meta exactly: keys missing from the snapshot are
	 * removed, the rest are rewritten.
	 */
	private static function put_meta( $type, $id, $meta ) {
		$meta = (array) $meta;
		foreach ( array_keys( self::meta_of( $type, $id ) ) as $key ) {
			if ( ! array_key_exists( $key, $meta ) ) {
				delete_metadata( $type, $id, $key );
			}
		}
		foreach ( $meta as $key => $values ) {
			$current = get_metadata( $type, $id, $key );
			if ( array_values( (array) $current ) == array_map( 'maybe_unserialize', (array) $values ) ) { // phpcs:ignore Universal.Operators.StrictComparisons -- loose on purpose: "5" and 5 are the same stored value.
				continue;
			}
			delete_metadata( $type, $id, $key );
			foreach ( (array) $values as $value ) {
				add_metadata( $type, $id, $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}
	}
}
