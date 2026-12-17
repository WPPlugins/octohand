<?php
/**
 * Media library tools.
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Settings;
use Octohand\Tools\Registry;
use Octohand\Tools\Rest;
use Octohand\Tools\S;
use Octohand\Tools\Shape;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class Media {

	const ROUTE = '/wp/v2/media';

	public static function register() {
		$text = array(
			'title'       => S::str( 'Title.' ),
			'alt_text'    => S::str( 'Alternative text for screen readers and search engines.' ),
			'caption'     => S::str( 'Caption.' ),
			'description' => S::str( 'Description.' ),
		);

		Registry::add(
			'wp_list_media',
			array(
				'group' => 'media',
				'title' => 'List media',
				'desc'  => 'Lists media library items, newest first. Filter by type (image, video, audio, application), exact MIME type, uploader or upload date.',
				'props' => array_merge(
					array(
						'search'         => S::str( 'Search text.' ),
						'media_type'     => S::str( 'Kind of file.', array( 'image', 'video', 'audio', 'application', 'text' ) ),
						'mime_type'      => S::str( 'Exact MIME type, e.g. image/png.' ),
						'author'         => S::int( 'Only files uploaded by this user ID.' ),
						'author_exclude' => S::ints( 'Leave out files by these user IDs.' ),
						'parent'         => S::int( 'Only files attached to this post ID.' ),
					),
					S::paging(),
					S::dates(),
					S::order( array( 'date', 'id', 'title', 'modified' ) )
				),
				'run'   => static function ( $a ) {
					$params = Rest::pick( $a, array( 'search', 'media_type', 'mime_type', 'author', 'author_exclude', 'parent', 'per_page', 'page', 'after', 'before', 'orderby', 'order' ) );
					return Rest::listing( self::ROUTE, $params + array( 'per_page' => 10 ), 'media', array( Shape::class, 'media' ) );
				},
			)
		);

		Registry::add(
			'wp_get_media',
			array(
				'group'    => 'media',
				'title'    => 'Get media item',
				'desc'     => 'Gets one media item: URL, title, alt text, caption, MIME type, and for images the width, height and file size.',
				'props'    => array( 'media_id' => S::int( 'Attachment ID.' ) ),
				'required' => array( 'media_id' ),
				'run'      => static function ( $a ) {
					$m = Shape::media( Rest::get( self::ROUTE . '/' . $a['media_id'], array( 'context' => current_user_can( 'upload_files' ) ? 'edit' : 'view' ) ) );
					$m['sizes'] = array();
					foreach ( (array) wp_get_attachment_metadata( $a['media_id'] ) as $key => $value ) {
						if ( 'sizes' === $key && is_array( $value ) ) {
							foreach ( $value as $size => $info ) {
								$src               = wp_get_attachment_image_src( $a['media_id'], $size );
								$m['sizes'][ $size ] = $src ? $src[0] : '';
							}
						}
					}
					return $m;
				},
			)
		);

		Registry::add(
			'wp_update_media',
			array(
				'group'    => 'media',
				'level'    => 'write',
				'title'    => 'Update media details',
				'desc'     => 'Changes the title, alt text, caption or description of a media item. The file itself is not replaced. Empty strings are ignored.',
				'props'    => array( 'media_id' => S::int( 'Attachment ID.' ) ) + $text + array( 'post' => S::int( 'Attach the file to this post ID.' ) ),
				'required' => array( 'media_id' ),
				'track'    => array( 'post', 'update', 'media_id' ),
				'run'      => static function ( $a ) use ( $text ) {
					$fields = Rest::pick_filled( $a, array_merge( array_keys( $text ), array( 'post' ) ) );
					if ( ! $fields ) {
						throw new ToolError( 'Nothing to update: pass at least one field.' );
					}
					return Shape::media( Rest::post( self::ROUTE . '/' . $a['media_id'], $fields ) );
				},
			)
		);

		Registry::add(
			'wp_delete_media',
			array(
				'group'       => 'media',
				'level'       => 'write',
				'title'       => 'Delete media item',
				'desc'        => 'Permanently deletes a media item and its files from the server. Posts that use it will show a broken image. This cannot be undone.',
				'props'       => array( 'media_id' => S::int( 'Attachment ID.' ) ),
				'required'    => array( 'media_id' ),
				'destructive' => true,
				'run'         => static function ( $a ) {
					Rest::delete( self::ROUTE . '/' . $a['media_id'], array( 'force' => true ) );
					return array(
						'deleted' => true,
						'id'      => (int) $a['media_id'],
					);
				},
			)
		);

		Registry::add(
			'wp_upload_media',
			array(
				'group'    => 'media',
				'level'    => 'write',
				'title'    => 'Upload media (base64)',
				'desc'     => 'Uploads a file sent as base64. The filename extension decides the file type, and only types the site allows are accepted. For files already online, wp_upload_media_from_url is faster.',
				'props'    => array(
					'filename'       => S::str( 'File name with extension, e.g. photo.jpg.' ),
					'content_base64' => S::str( 'The file bytes, base64 encoded.' ),
					'post_id'        => S::int( 'Attach to this post ID.' ),
				) + $text,
				'required' => array( 'filename', 'content_base64' ),
				'cap'      => 'upload_files',
				'track'    => array( 'post', 'create', 'id' ),
				'run'      => static function ( $a ) {
					$data = base64_decode( preg_replace( '/^data:[^;]+;base64,/', '', $a['content_base64'] ), true );
					if ( false === $data || '' === $data ) {
						throw new ToolError( 'content_base64 is not valid base64.' );
					}
					require_once ABSPATH . 'wp-admin/includes/file.php';
					$tmp = wp_tempnam( $a['filename'] );
					file_put_contents( $tmp, $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- temp file handed straight to media_handle_sideload().
					return self::sideload( $tmp, $a );
				},
			)
		);

		Registry::add(
			'wp_upload_media_from_url',
			array(
				'group'    => 'media',
				'level'    => 'write',
				'title'    => 'Upload media from a URL',
				'desc'     => 'Downloads a public file and adds it to the media library. Only public HTTPS addresses are fetched; private and local network addresses are refused.',
				'props'    => array(
					'url'      => S::str( 'Public https:// address of the file.' ),
					'filename' => S::str( 'File name to save as (default: taken from the URL).' ),
					'post_id'  => S::int( 'Attach to this post ID.' ),
				) + $text,
				'required' => array( 'url' ),
				'cap'      => 'upload_files',
				'track'    => array( 'post', 'create', 'id' ),
				'run'      => static function ( $a ) {
					$scheme = wp_parse_url( $a['url'], PHP_URL_SCHEME );
					if ( 'https' !== $scheme && ! ( 'http' === $scheme && apply_filters( 'octohand_allow_http_media_url', false ) ) ) {
						throw new ToolError( 'Only https:// addresses can be fetched.' );
					}
					if ( ! wp_http_validate_url( $a['url'] ) ) {
						throw new ToolError( 'That address points to a private or local network, or is not a valid URL.' );
					}
					require_once ABSPATH . 'wp-admin/includes/file.php';
					$tmp = download_url( $a['url'], 60 );
					if ( is_wp_error( $tmp ) ) {
						throw new ToolError( esc_html( 'Could not download the file: ' . $tmp->get_error_message() ) );
					}
					if ( empty( $a['filename'] ) ) {
						$a['filename'] = sanitize_file_name( basename( (string) wp_parse_url( $a['url'], PHP_URL_PATH ) ) );
					}
					return self::sideload( $tmp, $a );
				},
			)
		);

		Registry::add(
			'wp_count_media',
			array(
				'group' => 'media',
				'title' => 'Count media',
				'desc'  => 'Counts media library items by MIME type (e.g. image/jpeg: 12). Pass mime_type to count one kind, such as "image".',
				'props' => array( 'mime_type' => S::str( 'MIME type or its first part, e.g. image or image/png.' ) ),
				'run'   => static function ( $a ) {
					$counts = array_map( 'intval', (array) wp_count_attachments( isset( $a['mime_type'] ) ? $a['mime_type'] : '' ) );
					return array(
						'counts' => $counts,
						'total'  => array_sum( array_diff_key( $counts, array( 'trash' => 0 ) ) ),
					);
				},
			)
		);
	}

	/** Moves a downloaded temp file into the media library, cleaning up on failure. */
	private static function sideload( $tmp, array $a ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$limit = (int) Settings::get( 'max_upload_mb' ) > 0 ? (int) Settings::get( 'max_upload_mb' ) * MB_IN_BYTES : wp_max_upload_size();
		if ( filesize( $tmp ) > $limit ) {
			wp_delete_file( $tmp );
			throw new ToolError( esc_html( sprintf( 'The file is larger than the %s upload limit.', size_format( $limit ) ) ) );
		}

		$name = sanitize_file_name( $a['filename'] );
		$type = wp_check_filetype( $name );
		if ( ! $type['type'] ) {
			wp_delete_file( $tmp );
			throw new ToolError( 'This file type is not allowed on this site. Check the filename extension.' );
		}

		$post_id = isset( $a['post_id'] ) ? (int) $a['post_id'] : 0;
		if ( $post_id && ( ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) ) {
			wp_delete_file( $tmp );
			throw new ToolError( 'You can only attach media to a post you are allowed to edit.' );
		}
		$data    = array();
		if ( ! empty( $a['title'] ) ) {
			$data['post_title'] = $a['title'];
		}
		if ( isset( $a['caption'] ) ) {
			$data['post_excerpt'] = $a['caption'];
		}
		if ( isset( $a['description'] ) ) {
			$data['post_content'] = $a['description'];
		}

		$id = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $tmp,
			),
			$post_id,
			null,
			$data
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			throw ToolError::from_wp_error( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- tool errors are sent as JSON, not HTML; messages are escaped where they are created.
		}
		if ( isset( $a['alt_text'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $a['alt_text'] ) );
		}
		return array(
			'id'         => (int) $id,
			'title'      => get_the_title( $id ),
			'source_url' => wp_get_attachment_url( $id ),
			'mime_type'  => get_post_mime_type( $id ),
			'file_size'  => (int) filesize( get_attached_file( $id ) ),
		);
	}
}
