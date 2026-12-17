<?php
/**
 * Trims REST responses down to the fields an AI actually needs. Smaller results mean
 * fewer tokens spent per call.
 *
 * @package Octohand
 */

namespace Octohand\Tools;

defined( 'ABSPATH' ) || exit;

final class Shape {

	/** A post-like item in a list. */
	public static function post_summary( $p ) {
		$out = array(
			'id'       => (int) $p['id'],
			'title'    => Rest::text( isset( $p['title'] ) ? $p['title'] : '' ),
			'status'   => isset( $p['status'] ) ? $p['status'] : '',
			'date'     => isset( $p['date'] ) ? $p['date'] : '',
			'modified' => isset( $p['modified'] ) ? $p['modified'] : '',
			'slug'     => isset( $p['slug'] ) ? $p['slug'] : '',
			'link'     => isset( $p['link'] ) ? $p['link'] : '',
		);
		foreach ( array( 'author', 'parent', 'menu_order', 'categories', 'tags', 'featured_media', 'type' ) as $key ) {
			if ( isset( $p[ $key ] ) ) {
				$out[ $key ] = $p[ $key ];
			}
		}
		if ( isset( $p['excerpt'] ) ) {
			$out['excerpt'] = wp_trim_words( Rest::text( $p['excerpt'] ), 40 );
		}
		return $out;
	}

	/** A single post-like item in full, with raw (editable) content. */
	public static function post_full( $p ) {
		$out = self::post_summary( $p );
		unset( $out['excerpt'] );
		$out['content'] = Rest::text( isset( $p['content'] ) ? $p['content'] : '' );
		$out['excerpt'] = Rest::text( isset( $p['excerpt'] ) ? $p['excerpt'] : '' );
		foreach ( array( 'format', 'sticky', 'template', 'comment_status', 'ping_status', 'password', 'meta', 'date_gmt' ) as $key ) {
			if ( isset( $p[ $key ] ) && '' !== $p[ $key ] ) {
				$out[ $key ] = $p[ $key ];
			}
		}
		foreach ( $p as $key => $value ) {
			// Custom taxonomies show up as extra arrays of term IDs.
			if ( ! isset( $out[ $key ] ) && is_array( $value ) && wp_is_numeric_array( $value ) && isset( $value[0] ) && is_int( $value[0] ) && ! in_array( $key, array( 'class_list' ), true ) ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	public static function term( $t ) {
		$out = array(
			'id'          => (int) $t['id'],
			'name'        => isset( $t['name'] ) ? $t['name'] : '',
			'slug'        => isset( $t['slug'] ) ? $t['slug'] : '',
			'description' => isset( $t['description'] ) ? $t['description'] : '',
			'count'       => isset( $t['count'] ) ? (int) $t['count'] : 0,
			'link'        => isset( $t['link'] ) ? $t['link'] : '',
		);
		if ( isset( $t['parent'] ) ) {
			$out['parent'] = (int) $t['parent'];
		}
		if ( isset( $t['taxonomy'] ) ) {
			$out['taxonomy'] = $t['taxonomy'];
		}
		if ( ! empty( $t['meta'] ) ) {
			$out['meta'] = $t['meta'];
		}
		return $out;
	}

	public static function media( $m ) {
		$out = array(
			'id'          => (int) $m['id'],
			'title'       => Rest::text( $m['title'] ),
			'alt_text'    => isset( $m['alt_text'] ) ? $m['alt_text'] : '',
			'caption'     => Rest::text( isset( $m['caption'] ) ? $m['caption'] : '' ),
			'description' => Rest::text( isset( $m['description'] ) ? $m['description'] : '' ),
			'mime_type'   => isset( $m['mime_type'] ) ? $m['mime_type'] : '',
			'media_type'  => isset( $m['media_type'] ) ? $m['media_type'] : '',
			'source_url'  => isset( $m['source_url'] ) ? $m['source_url'] : '',
			'date'        => isset( $m['date'] ) ? $m['date'] : '',
			'post'        => isset( $m['post'] ) ? (int) $m['post'] : 0,
		);
		if ( ! empty( $m['media_details']['width'] ) ) {
			$out['width']  = (int) $m['media_details']['width'];
			$out['height'] = (int) $m['media_details']['height'];
		}
		if ( ! empty( $m['media_details']['filesize'] ) ) {
			$out['file_size'] = (int) $m['media_details']['filesize'];
		}
		return $out;
	}

	public static function comment( $c ) {
		return array(
			'id'           => (int) $c['id'],
			'post'         => (int) $c['post'],
			'parent'       => (int) $c['parent'],
			'author'       => isset( $c['author'] ) ? (int) $c['author'] : 0,
			'author_name'  => isset( $c['author_name'] ) ? $c['author_name'] : '',
			'author_email' => isset( $c['author_email'] ) ? $c['author_email'] : '',
			'content'      => Rest::text( $c['content'] ),
			'status'       => $c['status'],
			'date'         => $c['date'],
			'link'         => isset( $c['link'] ) ? $c['link'] : '',
		);
	}

	public static function user( $u ) {
		$out = array(
			'id'       => (int) $u['id'],
			'name'     => isset( $u['name'] ) ? $u['name'] : '',
			'slug'     => isset( $u['slug'] ) ? $u['slug'] : '',
			'username' => isset( $u['username'] ) ? $u['username'] : '',
			'email'    => isset( $u['email'] ) ? $u['email'] : '',
			'roles'    => isset( $u['roles'] ) ? $u['roles'] : array(),
			'url'      => isset( $u['url'] ) ? $u['url'] : '',
			'link'     => isset( $u['link'] ) ? $u['link'] : '',
		);
		foreach ( array( 'first_name', 'last_name', 'nickname', 'description', 'registered_date', 'locale' ) as $key ) {
			if ( isset( $u[ $key ] ) && '' !== $u[ $key ] ) {
				$out[ $key ] = $u[ $key ];
			}
		}
		return $out;
	}
}
