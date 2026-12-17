<?php
/**
 * Shared read checks for tools that return a post's or a term's stored fields
 * (custom fields, ACF values, SEO settings) directly from the database rather than
 * through core's REST API, which applies these rules on its own.
 *
 * @package Octohand
 */

namespace Octohand\Tools;

defined( 'ABSPATH' ) || exit;

final class Guard {

	/**
	 * A post whose stored fields the current user may read.
	 *
	 * read_post lets any logged-in user view a published post, but it ignores the post
	 * password. Fields of a password-protected post are therefore returned only to users
	 * who can edit it, the same rule core's REST API applies to protected content.
	 *
	 * @return \WP_Post
	 */
	public static function post_fields( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post ) {
			throw new ToolError( 'No post with that ID.' );
		}
		if ( ! current_user_can( 'read_post', $post->ID ) ) {
			throw new ToolError( 'You are not allowed to read this item.' );
		}
		if ( '' !== $post->post_password && ! current_user_can( 'edit_post', $post->ID ) ) {
			throw new ToolError( 'This item is password-protected. Only users who can edit it may read its fields.' );
		}
		return $post;
	}

	/**
	 * A term the current user may see.
	 *
	 * Terms of a public taxonomy are visible to everyone, as on the front end. Terms of a
	 * non-public taxonomy need that taxonomy's manage_terms capability, the same rule the
	 * term listing tools use. With $taxonomy given, the term must belong to it.
	 *
	 * @return \WP_Term
	 */
	public static function term( $id, $taxonomy = '' ) {
		if ( '' !== (string) $taxonomy && ! taxonomy_exists( $taxonomy ) ) {
			throw new ToolError( esc_html( sprintf( 'There is no taxonomy "%s". Call wp_get_taxonomies to see the available ones.', $taxonomy ) ) );
		}
		$term = '' !== (string) $taxonomy ? get_term( (int) $id, $taxonomy ) : get_term( (int) $id );
		if ( ! $term || is_wp_error( $term ) ) {
			throw new ToolError( 'No term with that ID in that taxonomy.' );
		}
		$tax = get_taxonomy( $term->taxonomy );
		if ( ! $tax || ( ! $tax->public && ! current_user_can( $tax->cap->manage_terms ) ) ) {
			throw new ToolError( 'You are not allowed to view this taxonomy.' );
		}
		return $term;
	}
}
