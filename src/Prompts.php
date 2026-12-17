<?php
/**
 * MCP prompts: ready-made workflows the user can pick from their AI app's prompt menu.
 * Each one is a short brief that tells the AI which tools to use and what to deliver.
 *
 * @package Octohand
 */

namespace Octohand;

defined( 'ABSPATH' ) || exit;

final class Prompts {

	private static function catalog() {
		return array(
			'seo-audit'         => array(
				'title'       => 'SEO audit of a page',
				'description' => 'Checks one post or page for on-page SEO problems and suggests concrete fixes.',
				'arguments'   => array(
					'post_id' => array( 'ID of the post or page to audit.', true ),
					'keyword' => array( 'The search phrase this page should rank for (optional).', false ),
				),
				'when'        => null,
			),
			'content-review'    => array(
				'title'       => 'Editorial review',
				'description' => 'Reviews a draft for clarity, structure, tone and accuracy before it is published.',
				'arguments'   => array(
					'post_id' => array( 'ID of the post or page to review.', true ),
				),
				'when'        => null,
			),
			'write-post'        => array(
				'title'       => 'Write a new post',
				'description' => 'Drafts a new blog post that matches the voice and structure of the site\'s existing posts.',
				'arguments'   => array(
					'topic'    => array( 'What the post is about.', true ),
					'audience' => array( 'Who it is for (optional).', false ),
				),
				'when'        => null,
			),
			'site-health-check' => array(
				'title'       => 'Site housekeeping check',
				'description' => 'Looks for stale drafts, pending comments, content without categories, missing alt text and other loose ends.',
				'arguments'   => array(),
				'when'        => null,
			),
			'woo-sales-report'  => array(
				'title'       => 'Store sales report',
				'description' => 'Summarises WooCommerce sales, best sellers and low stock for a period.',
				'arguments'   => array(
					'period' => array( 'week, month, last_month or year (default month).', false ),
				),
				'when'        => static function () {
					return class_exists( 'WooCommerce' );
				},
			),
		);
	}

	public static function listing() {
		$out = array();
		foreach ( self::catalog() as $name => $def ) {
			if ( $def['when'] && ! call_user_func( $def['when'] ) ) {
				continue;
			}
			$args = array();
			foreach ( $def['arguments'] as $arg => $info ) {
				$args[] = array(
					'name'        => $arg,
					'description' => $info[0],
					'required'    => $info[1],
				);
			}
			$out[] = array(
				'name'        => $name,
				'title'       => $def['title'],
				'description' => $def['description'],
				'arguments'   => $args,
			);
		}
		return $out;
	}

	public static function get( $name, array $args ) {
		$catalog = self::catalog();
		if ( ! isset( $catalog[ $name ] ) ) {
			return null;
		}
		foreach ( $catalog[ $name ]['arguments'] as $arg => $info ) {
			if ( $info[1] && ( ! isset( $args[ $arg ] ) || '' === $args[ $arg ] ) ) {
				throw new Mcp\RpcError( esc_html( sprintf( 'The "%s" prompt needs the argument "%s".', $name, $arg ) ), Mcp\Server::INVALID_PARAMS ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped; the other argument is an error code or data array, and nothing here is printed as HTML.
			}
		}
		$arg  = static function ( $key, $default = '' ) use ( $args ) {
			return isset( $args[ $key ] ) && '' !== $args[ $key ] ? sanitize_text_field( (string) $args[ $key ] ) : $default;
		};
		$text = call_user_func( array( __CLASS__, 'brief_' . str_replace( '-', '_', $name ) ), $arg );

		return array(
			'description' => $catalog[ $name ]['description'],
			'messages'    => array(
				array(
					'role'    => 'user',
					'content' => array(
						'type' => 'text',
						'text' => $text,
					),
				),
			),
		);
	}

	private static function brief_seo_audit( $arg ) {
		$keyword = $arg( 'keyword' );
		return "Audit the on-page SEO of item {$arg( 'post_id' )} on this WordPress site.\n\n"
			. "1. Read it with wp_get_post_full.\n"
			. "2. If an SEO plugin is active (Yoast, Rank Math, AIOSEO, SEOPress, Slim SEO or The SEO Framework), read its SEO title, meta description and robots settings with that plugin's get tool.\n"
			. '3. Check: title length and wording, meta description (120–160 characters), one H1, a logical H2/H3 outline, image alt text, internal links to related posts (find some with wp_search_posts), and thin or duplicated content.' . ( $keyword ? " Judge everything against the target phrase \"$keyword\"." : '' ) . "\n\n"
			. "Report the problems in order of impact, each with the exact fix. Do not change anything until I confirm.";
	}

	private static function brief_content_review( $arg ) {
		return "Review item {$arg( 'post_id' )} as an editor before it goes live. Read it with wp_get_post.\n\n"
			. "Comment on: whether the opening makes the point quickly, structure and headings, sentences that are hard to follow, claims that need a source, tone consistency, spelling and grammar, and a clear ending or call to action.\n\n"
			. "Quote the passages you would change and give the rewrite. Keep the author's voice. Do not edit the post unless I ask; when I do, use wp_replace_in_post for small fixes.";
	}

	private static function brief_write_post( $arg ) {
		$audience = $arg( 'audience' );
		return "Write a new blog post about: {$arg( 'topic' )}." . ( $audience ? " It is for: $audience." : '' ) . "\n\n"
			. "First read three recent posts (wp_list_posts, then wp_get_post) to learn this site's voice, length and heading style, and check wp_list_categories for the right category.\n"
			. "Then write the post in Gutenberg block markup, with a title, a short excerpt, clear H2 sections and links to one or two related posts on the site.\n"
			. 'Save it with wp_create_post as a draft (never publish), and give me the link.';
	}

	private static function brief_site_health_check( $arg ) {
		unset( $arg );
		return "Do a housekeeping pass over this WordPress site and report what needs attention. Change nothing.\n\n"
			. "- Drafts not touched in 60+ days (wp_list_posts status=draft, orderby=modified).\n"
			. "- Comments waiting for moderation (wp_list_comments status=hold).\n"
			. "- Posts left in \"Uncategorized\" (wp_list_categories, then wp_list_posts by that category).\n"
			. "- Images with no alt text among the recent uploads (wp_list_media media_type=image).\n"
			. "- Scheduled posts, and whether any are in the past.\n\n"
			. 'Group the findings by urgency and suggest the fix for each.';
	}

	private static function brief_woo_sales_report( $arg ) {
		$period = in_array( $arg( 'period', 'month' ), array( 'week', 'month', 'last_month', 'year' ), true ) ? $arg( 'period', 'month' ) : 'month';
		return "Write a sales report for this WooCommerce store for period \"$period\".\n\n"
			. "Use wp_wc_report_sales and wp_wc_report_top_sellers with period=$period, wp_wc_list_orders for recent orders and their statuses, and wp_wc_list_products with stock_status=outofstock and lowstock for inventory problems.\n\n"
			. 'Give totals, the trend, the five best sellers, orders needing attention (on-hold, failed, refunded), and products to restock. Keep it to one screen.';
	}
}
