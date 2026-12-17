<?php
/**
 * WooCommerce tools, built on WooCommerce's own REST API (wc/v3) so its validation,
 * stock handling and hooks all run as they would in the dashboard.
 *
 * @package Octohand
 */

namespace Octohand\Tools\Catalog;

use Octohand\Tools\Registry;
use Octohand\Tools\Rest;
use Octohand\Tools\S;
use Octohand\Tools\ToolError;

defined( 'ABSPATH' ) || exit;

final class WooCommerce {

	const NS = '/wc/v3';

	public static function active() {
		return class_exists( 'WooCommerce' );
	}

	/** Adds a WooCommerce tool with the shared defaults. */
	private static function add( $name, array $spec ) {
		Registry::add(
			$name,
			$spec + array(
				'group' => 'woocommerce',
				'when'  => array( __CLASS__, 'active' ),
				'cap'   => 'read' === ( $spec['level'] ?? 'read' ) ? 'edit_shop_orders' : 'manage_woocommerce',
			)
		);
	}

	/** Strips hypermedia links and merges an "extra" object of raw REST fields. */
	private static function body( array $a, array $keys ) {
		$fields = Rest::pick_filled( $a, $keys );
		if ( ! empty( $a['extra'] ) && is_array( $a['extra'] ) ) {
			$fields = array_merge( $a['extra'], $fields );
		}
		return $fields;
	}

	public static function clean( $data ) {
		if ( is_array( $data ) ) {
			unset( $data['_links'] );
			foreach ( $data as $k => $v ) {
				if ( is_array( $v ) ) {
					$data[ $k ] = self::clean( $v );
				}
			}
		}
		return $data;
	}

	private static function listing( $path, array $a, array $keys, $key, $shape = null ) {
		$params = Rest::pick( $a, $keys ) + array( 'per_page' => 20 );
		return Rest::listing( self::NS . $path, $params, $key, $shape ? $shape : array( __CLASS__, 'clean' ) );
	}

	public static function product_summary( $p ) {
		return array(
			'id'             => (int) $p['id'],
			'name'           => $p['name'],
			'type'           => $p['type'],
			'status'         => $p['status'],
			'sku'            => $p['sku'],
			'price'          => $p['price'],
			'regular_price'  => $p['regular_price'],
			'sale_price'     => $p['sale_price'],
			'on_sale'        => $p['on_sale'],
			'stock_status'   => $p['stock_status'],
			'stock_quantity' => $p['stock_quantity'],
			'total_sales'    => isset( $p['total_sales'] ) ? (int) $p['total_sales'] : 0,
			'categories'     => wp_list_pluck( (array) $p['categories'], 'name' ),
			'permalink'      => $p['permalink'],
		);
	}

	public static function order_summary( $o ) {
		return array(
			'id'            => (int) $o['id'],
			'number'        => $o['number'],
			'status'        => $o['status'],
			'date_created'  => $o['date_created'],
			'total'         => $o['total'],
			'currency'      => $o['currency'],
			'customer_id'   => (int) $o['customer_id'],
			'customer'      => trim( $o['billing']['first_name'] . ' ' . $o['billing']['last_name'] ),
			'email'         => $o['billing']['email'],
			'items'         => count( (array) $o['line_items'] ),
			'payment'       => $o['payment_method_title'],
		);
	}

	public static function register() {
		self::products();
		self::variations();
		self::orders();
		self::coupons();
		self::store();
		self::reports();
	}

	private static function product_props() {
		return array(
			'name'              => S::str( 'Product name.' ),
			'type'              => S::str( 'Product type.', array( 'simple', 'variable', 'grouped', 'external' ) ),
			'status'            => S::str( 'Status.', array( 'draft', 'pending', 'private', 'publish' ) ),
			'regular_price'     => S::str( 'Regular price as a string, e.g. "19.99".' ),
			'sale_price'        => S::str( 'Sale price. Empty string removes the sale.' ),
			'description'       => S::str( 'Long description (HTML).' ),
			'short_description' => S::str( 'Short description (HTML).' ),
			'sku'               => S::str( 'Stock-keeping unit. Must be unique.' ),
			'manage_stock'      => S::bool( 'Track stock quantity.' ),
			'stock_quantity'    => S::int( 'Units in stock (needs manage_stock).' ),
			'stock_status'      => S::str( 'Stock status.', array( 'instock', 'outofstock', 'onbackorder' ) ),
			'featured'          => S::bool( 'Featured product.' ),
			'catalog_visibility' => S::str( 'Where it shows.', array( 'visible', 'catalog', 'search', 'hidden' ) ),
			'weight'            => S::str( 'Weight.' ),
			'virtual'           => S::bool( 'Virtual (no shipping).' ),
			'downloadable'      => S::bool( 'Downloadable.' ),
			'categories'        => S::arr( 'Categories as [{"id": 12}].', array( 'type' => 'object' ) ),
			'tags'              => S::arr( 'Tags as [{"id": 5}].', array( 'type' => 'object' ) ),
			'images'            => S::arr( 'Images as [{"id": 99}] or [{"src": "https://…"}]. The first is the main image.', array( 'type' => 'object' ) ),
			'extra'             => S::obj( 'Any other WooCommerce product field, e.g. {"dimensions": {...}, "meta_data": [...]}.' ),
		);
	}

	private static function products() {
		$props = self::product_props();
		$id    = array( 'id' => S::int( 'Product ID.' ) );

		self::add(
			'wp_wc_list_products',
			array(
				'title' => 'List products',
				'desc'  => 'Lists products with price, stock and sales. Filter by search text, status, category ID, stock status, type, SKU, sale, price range or date.',
				'props' => array(
					'search'       => S::str( 'Search text.' ),
					'status'       => S::str( 'Status.', array( 'any', 'draft', 'pending', 'private', 'publish' ) ),
					'category'     => S::str( 'Category ID.' ),
					'stock_status' => S::str( 'Stock status. "lowstock" is not a status; use wp_wc_report_products instead.', array( 'instock', 'outofstock', 'onbackorder' ) ),
					'type'         => S::str( 'Product type.', array( 'simple', 'grouped', 'external', 'variable' ) ),
					'sku'          => S::str( 'Exact SKU.' ),
					'on_sale'      => S::bool( 'Only products on sale.' ),
					'featured'     => S::bool( 'Only featured products.' ),
					'min_price'    => S::str( 'Minimum price.' ),
					'max_price'    => S::str( 'Maximum price.' ),
				) + S::dates() + S::paging( 20 ) + S::order( array( 'date', 'id', 'title', 'slug', 'price', 'popularity', 'rating', 'menu_order' ) ),
				'run'   => static function ( $a ) {
					return self::listing( '/products', $a, array( 'search', 'status', 'category', 'stock_status', 'type', 'sku', 'on_sale', 'featured', 'min_price', 'max_price', 'after', 'before', 'per_page', 'page', 'orderby', 'order' ), 'products', array( __CLASS__, 'product_summary' ) );
				},
			)
		);
		self::add(
			'wp_wc_get_product',
			array(
				'title'    => 'Get product',
				'desc'     => 'Gets everything about one product: prices, stock, descriptions, images, categories, attributes, variation IDs and meta.',
				'props'    => $id,
				'required' => array( 'id' ),
				'run'      => static function ( $a ) {
					return self::clean( Rest::get( self::NS . '/products/' . $a['id'] ) );
				},
			)
		);
		self::add(
			'wp_wc_create_product',
			array(
				'level'    => 'write',
				'title'    => 'Create product',
				'desc'     => 'Creates a product (draft unless you pass status). For a variable product, create it with type=variable, set attributes with wp_wc_set_product_attributes, then add variations.',
				'props'    => $props,
				'required' => array( 'name' ),
				'draft'    => true,
				'track'    => array( 'post', 'create', 'id' ),
				'run'      => static function ( $a ) use ( $props ) {
					$body = self::body( $a, array_keys( $props ) ) + array( 'status' => 'draft' );
					return self::product_summary( Rest::post( self::NS . '/products', $body ) );
				},
			)
		);
		self::add(
			'wp_wc_update_product',
			array(
				'level'    => 'write',
				'title'    => 'Update product',
				'no_publish' => true,
				'desc'     => 'Changes only the product fields you pass (price, stock, descriptions, status…). sale_price accepts "" to end a sale.',
				'props'    => $id + $props,
				'required' => array( 'id' ),
				'track'    => array( 'post', 'update', 'id' ),
				'run'      => static function ( $a ) use ( $props ) {
					$body = self::body( $a, array_keys( $props ) );
					if ( isset( $a['sale_price'] ) && '' === $a['sale_price'] ) {
						$body['sale_price'] = '';
					}
					if ( ! $body ) {
						throw new ToolError( 'Nothing to update.' );
					}
					return self::product_summary( Rest::post( self::NS . '/products/' . $a['id'], $body ) );
				},
			)
		);
		self::add(
			'wp_wc_delete_product',
			array(
				'level'       => 'write',
				'title'       => 'Delete product',
				'desc'        => 'Moves a product to the trash, or deletes it permanently with force=true.',
				'props'       => $id + array( 'force' => S::bool( 'Delete permanently (default false).' ) ),
				'required'    => array( 'id' ),
				'destructive' => true,
				'track'       => array( 'post', 'delete', 'id' ),
				'run'         => static function ( $a ) {
					$p = Rest::delete( self::NS . '/products/' . $a['id'], array( 'force' => ! empty( $a['force'] ) ) );
					return array(
						'deleted' => true,
						'id'      => (int) $a['id'],
						'name'    => $p['name'],
						'trashed' => empty( $a['force'] ),
					);
				},
			)
		);
		self::add(
			'wp_wc_batch_update_products',
			array(
				'level'       => 'write',
				'title'       => 'Batch update products',
				'no_publish'  => true,
				'desc'        => 'Creates, updates and deletes up to 100 products in one call. Each update needs an id; deletes are a list of IDs (permanent).',
				'props'       => array(
					'create' => S::arr( 'Products to create.', array( 'type' => 'object' ) ),
					'update' => S::arr( 'Products to update, each with id.', array( 'type' => 'object' ) ),
					'delete' => S::ints( 'Product IDs to delete permanently.' ),
				),
				'destructive' => true,
				'run'         => static function ( $a ) {
					return self::batch( '/products/batch', $a );
				},
			)
		);
		self::add(
			'wp_wc_list_product_categories',
			array(
				'title' => 'List product categories',
				'desc'  => 'Lists product categories with IDs, parents and product counts.',
				'props' => array(
					'search'     => S::str( 'Search text.' ),
					'parent'     => S::int( 'Only children of this category.' ),
					'hide_empty' => S::bool( 'Leave out empty categories.' ),
				) + S::paging( 100 ),
				'run'   => static function ( $a ) {
					return self::listing(
						'/products/categories',
						$a + array( 'per_page' => 100 ),
						array( 'search', 'parent', 'hide_empty', 'per_page', 'page' ),
						'categories',
						static function ( $c ) {
							return array(
								'id'     => (int) $c['id'],
								'name'   => $c['name'],
								'slug'   => $c['slug'],
								'parent' => (int) $c['parent'],
								'count'  => (int) $c['count'],
							);
						}
					);
				},
			)
		);
		self::add(
			'wp_wc_list_product_attributes',
			array(
				'title' => 'List product attributes',
				'desc'  => 'Lists global product attributes (like Color or Size) with their terms. Use these IDs when setting attributes on a product.',
				'run'   => static function () {
					$out = array();
					foreach ( (array) Rest::get( self::NS . '/products/attributes' ) as $attr ) {
						$terms = Rest::get( self::NS . '/products/attributes/' . $attr['id'] . '/terms', array( 'per_page' => 100 ) );
						$out[] = array(
							'id'    => (int) $attr['id'],
							'name'  => $attr['name'],
							'slug'  => $attr['slug'],
							'terms' => wp_list_pluck( (array) $terms, 'name' ),
						);
					}
					return array( 'attributes' => $out );
				},
			)
		);
		self::add(
			'wp_wc_create_product_attribute',
			array(
				'level'    => 'write',
				'title'    => 'Create product attribute',
				'desc'     => 'Creates a global product attribute such as Size, optionally with its terms (e.g. S, M, L).',
				'props'    => array(
					'name'         => S::str( 'Attribute name.' ),
					'slug'         => S::str( 'Slug (made from the name when left out).' ),
					'order_by'     => S::str( 'Term order.', array( 'menu_order', 'name', 'name_num', 'id' ) ),
					'has_archives' => S::bool( 'Give the attribute its own archive pages.' ),
					'terms'        => S::strs( 'Terms to create, e.g. ["S","M","L"].' ),
				),
				'required' => array( 'name' ),
				'run'      => static function ( $a ) {
					$attr = Rest::post( self::NS . '/products/attributes', Rest::pick_filled( $a, array( 'name', 'slug', 'order_by', 'has_archives' ) ) );
					// WooCommerce registers attribute taxonomies on the next page load; register it
					// for the rest of this request so its terms can be added straight away.
					$taxonomy = wc_attribute_taxonomy_name_by_id( (int) $attr['id'] );
					if ( $taxonomy && ! taxonomy_exists( $taxonomy ) ) {
						register_taxonomy(
							$taxonomy,
							array( 'product' ),
							array(
								'hierarchical' => false,
								'show_ui'      => false,
								'rewrite'      => false,
							)
						);
					}
					$made = array();
					foreach ( (array) ( $a['terms'] ?? array() ) as $term ) {
						$made[] = Rest::post( self::NS . '/products/attributes/' . $attr['id'] . '/terms', array( 'name' => $term ) )['name'];
					}
					return array(
						'id'    => (int) $attr['id'],
						'name'  => $attr['name'],
						'slug'  => $attr['slug'],
						'terms' => $made,
					);
				},
			)
		);
		self::add(
			'wp_wc_set_product_attributes',
			array(
				'level'    => 'write',
				'title'    => 'Set product attributes',
				'desc'     => 'Replaces a product\'s attributes. Each item: {"id": global attribute ID} or {"name": "Custom"}, plus "options": ["Red","Blue"], "visible": true, and "variation": true to use it for variations.',
				'props'    => array(
					'product_id' => S::int( 'Product ID.' ),
					'attributes' => S::arr( 'Attribute list.', array( 'type' => 'object' ) ),
				),
				'required' => array( 'product_id', 'attributes' ),
				'track'    => array( 'post', 'update', 'product_id' ),
				'run'      => static function ( $a ) {
					$p = Rest::post( self::NS . '/products/' . $a['product_id'], array( 'attributes' => $a['attributes'] ) );
					return array(
						'id'         => (int) $p['id'],
						'attributes' => self::clean( $p['attributes'] ),
					);
				},
			)
		);
	}

	private static function variations() {
		$ids   = array(
			'product_id' => S::int( 'Parent product ID.' ),
			'id'         => S::int( 'Variation ID.' ),
		);
		$props = array(
			'attributes'     => S::arr( 'Which options this variation is, e.g. [{"id": 1, "option": "Red"}] or [{"name": "Size", "option": "M"}].', array( 'type' => 'object' ) ),
			'regular_price'  => S::str( 'Regular price.' ),
			'sale_price'     => S::str( 'Sale price.' ),
			'sku'            => S::str( 'SKU.' ),
			'manage_stock'   => S::bool( 'Track stock.' ),
			'stock_quantity' => S::int( 'Units in stock.' ),
			'stock_status'   => S::str( 'Stock status.', array( 'instock', 'outofstock', 'onbackorder' ) ),
			'status'         => S::str( 'Status.', array( 'draft', 'pending', 'private', 'publish' ) ),
			'description'    => S::str( 'Description.' ),
			'weight'         => S::str( 'Weight.' ),
			'virtual'        => S::bool( 'Virtual.' ),
			'downloadable'   => S::bool( 'Downloadable.' ),
			'image'          => S::obj( 'Image as {"id": 99}.' ),
			'extra'          => S::obj( 'Any other variation field.' ),
		);
		$shape = static function ( $v ) {
			return array(
				'id'             => (int) $v['id'],
				'sku'            => $v['sku'],
				'price'          => $v['price'],
				'regular_price'  => $v['regular_price'],
				'sale_price'     => $v['sale_price'],
				'stock_status'   => $v['stock_status'],
				'stock_quantity' => $v['stock_quantity'],
				'status'         => $v['status'],
				'attributes'     => self::clean( $v['attributes'] ),
			);
		};
		$base = static function ( $a ) {
			return self::NS . '/products/' . (int) $a['product_id'] . '/variations';
		};

		self::add(
			'wp_wc_list_product_variations',
			array(
				'title'    => 'List variations',
				'desc'     => 'Lists the variations of a variable product with price, stock and attributes.',
				'props'    => array( 'product_id' => $ids['product_id'] ) + S::paging( 100 ),
				'required' => array( 'product_id' ),
				'run'      => static function ( $a ) use ( $base, $shape ) {
					return Rest::listing( $base( $a ), Rest::pick( $a, array( 'per_page', 'page' ) ) + array( 'per_page' => 100 ), 'variations', $shape );
				},
			)
		);
		self::add(
			'wp_wc_get_product_variation',
			array(
				'title'    => 'Get variation',
				'desc'     => 'Gets one variation in full.',
				'props'    => $ids,
				'required' => array( 'product_id', 'id' ),
				'run'      => static function ( $a ) use ( $base ) {
					return self::clean( Rest::get( $base( $a ) . '/' . $a['id'] ) );
				},
			)
		);
		self::add(
			'wp_wc_create_product_variation',
			array(
				'level'    => 'write',
				'title'    => 'Create variation',
				'draft'    => true,
				'desc'     => 'Adds a variation to a variable product. The product must already have the attributes (with variation=true).',
				'props'    => array( 'product_id' => $ids['product_id'] ) + $props,
				'required' => array( 'product_id' ),
				'track'    => array( 'post', 'create', 'id' ),
				'run'      => static function ( $a ) use ( $base, $props, $shape ) {
					return $shape( Rest::post( $base( $a ), self::body( $a, array_keys( $props ) ) ) );
				},
			)
		);
		self::add(
			'wp_wc_update_product_variation',
			array(
				'level'    => 'write',
				'title'    => 'Update variation',
				'no_publish' => true,
				'desc'     => 'Changes only the variation fields you pass.',
				'props'    => $ids + $props,
				'required' => array( 'product_id', 'id' ),
				'track'    => array( 'post', 'update', 'id' ),
				'run'      => static function ( $a ) use ( $base, $props, $shape ) {
					$body = self::body( $a, array_keys( $props ) );
					if ( ! $body ) {
						throw new ToolError( 'Nothing to update.' );
					}
					return $shape( Rest::post( $base( $a ) . '/' . $a['id'], $body ) );
				},
			)
		);
		self::add(
			'wp_wc_delete_product_variation',
			array(
				'level'       => 'write',
				'title'       => 'Delete variation',
				'desc'        => 'Permanently deletes a variation.',
				'props'       => $ids,
				'required'    => array( 'product_id', 'id' ),
				'destructive' => true,
				'track'       => array( 'post', 'delete', 'id' ),
				'run'         => static function ( $a ) use ( $base ) {
					Rest::delete( $base( $a ) . '/' . $a['id'], array( 'force' => true ) );
					return array(
						'deleted' => true,
						'id'      => (int) $a['id'],
					);
				},
			)
		);
		self::add(
			'wp_wc_batch_update_variations',
			array(
				'level'       => 'write',
				'title'       => 'Batch update variations',
				'no_publish'  => true,
				'desc'        => 'Creates, updates and deletes many variations of one product in a single call (up to 100).',
				'props'       => array(
					'product_id' => $ids['product_id'],
					'create'     => S::arr( 'Variations to create.', array( 'type' => 'object' ) ),
					'update'     => S::arr( 'Variations to update, each with id.', array( 'type' => 'object' ) ),
					'delete'     => S::ints( 'Variation IDs to delete.' ),
				),
				'required'    => array( 'product_id' ),
				'destructive' => true,
				'run'         => static function ( $a ) {
					return self::batch( '/products/' . (int) $a['product_id'] . '/variations/batch', $a );
				},
			)
		);
	}

	private static function batch( $path, array $a ) {
		$body = Rest::pick( $a, array( 'create', 'update', 'delete' ) );
		if ( ! $body ) {
			throw new ToolError( 'Pass create, update or delete.' );
		}
		if ( array_sum( array_map( 'count', $body ) ) > 100 ) {
			throw new ToolError( 'A batch can hold at most 100 items in total.' );
		}
		$result = Rest::post( self::NS . $path, $body );
		$out    = array();
		foreach ( array( 'create', 'update', 'delete' ) as $kind ) {
			if ( isset( $result[ $kind ] ) ) {
				$out[ $kind ] = array_map(
					static function ( $item ) {
						return isset( $item['error'] ) ? array(
							'id'    => $item['id'] ?? 0,
							'error' => $item['error']['message'] ?? 'failed',
						) : array(
							'id'   => (int) $item['id'],
							'name' => $item['name'] ?? ( $item['sku'] ?? '' ),
						);
					},
					$result[ $kind ]
				);
			}
		}
		return $out;
	}

	private static function orders() {
		$address = array(
			'billing'  => S::obj( 'Billing address: first_name, last_name, company, address_1, address_2, city, state, postcode, country, email, phone.' ),
			'shipping' => S::obj( 'Shipping address: same fields as billing, without email.' ),
		);
		$id      = array( 'id' => S::int( 'Order ID.' ) );
		$status  = S::str( 'Order status.', array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed', 'checkout-draft' ) );

		self::add(
			'wp_wc_list_orders',
			array(
				'title' => 'List orders',
				'desc'  => 'Lists orders, newest first, with status, total and customer. Filter by status, customer ID, product, date or search text.',
				'props' => array(
					'status'   => S::strs( 'Statuses to include, e.g. ["processing","on-hold"]. Default: all.' ),
					'customer' => S::int( 'Customer user ID.' ),
					'product'  => S::int( 'Only orders containing this product ID.' ),
					'search'   => S::str( 'Search text (name, email, order number).' ),
				) + S::dates() + S::paging( 20 ) + S::order( array( 'date', 'id', 'include', 'title', 'slug' ) ),
				'run'   => static function ( $a ) {
					return self::listing( '/orders', $a, array( 'status', 'customer', 'product', 'search', 'after', 'before', 'per_page', 'page', 'orderby', 'order' ), 'orders', array( __CLASS__, 'order_summary' ) );
				},
			)
		);
		self::add(
			'wp_wc_get_order',
			array(
				'title'    => 'Get order',
				'desc'     => 'Gets one order in full: items, totals, taxes, shipping, addresses, payment, notes from the customer and meta.',
				'props'    => $id,
				'required' => array( 'id' ),
				'run'      => static function ( $a ) {
					return self::clean( Rest::get( self::NS . '/orders/' . $a['id'] ) );
				},
			)
		);
		self::add(
			'wp_wc_create_order',
			array(
				'level'    => 'write',
				'title'    => 'Create order',
				'desc'     => 'Creates an order manually, e.g. a phone order. line_items: [{"product_id": 12, "quantity": 2}] (add variation_id for variations). Set set_paid=true to mark it paid and reduce stock.',
				'props'    => array(
					'line_items'     => S::arr( 'Products and quantities.', array( 'type' => 'object' ) ),
					'status'         => $status,
					'customer_id'    => S::int( 'Customer user ID (0 for a guest).' ),
					'set_paid'       => S::bool( 'Mark as paid.' ),
					'payment_method' => S::str( 'Payment method ID, e.g. bacs.' ),
					'customer_note'  => S::str( 'Note from the customer.' ),
					'coupon_lines'   => S::arr( 'Coupons, e.g. [{"code": "SAVE10"}].', array( 'type' => 'object' ) ),
					'shipping_lines' => S::arr( 'Shipping, e.g. [{"method_id": "flat_rate", "method_title": "Flat", "total": "5.00"}].', array( 'type' => 'object' ) ),
					'fee_lines'      => S::arr( 'Fees, e.g. [{"name": "Gift wrap", "total": "3.00"}].', array( 'type' => 'object' ) ),
					'currency'       => S::str( 'Currency code (default: store currency).' ),
					'extra'          => S::obj( 'Any other order field, e.g. meta_data.' ),
				) + $address,
				'required' => array( 'line_items' ),
				'track'    => array( 'wc_order', 'create', 'id' ),
				'run'      => static function ( $a ) {
					$body = self::body( $a, array( 'line_items', 'status', 'customer_id', 'set_paid', 'payment_method', 'customer_note', 'coupon_lines', 'shipping_lines', 'fee_lines', 'currency', 'billing', 'shipping' ) );
					return self::order_summary( Rest::post( self::NS . '/orders', $body ) );
				},
			)
		);
		self::add(
			'wp_wc_update_order',
			array(
				'level'    => 'write',
				'title'    => 'Update order',
				'desc'     => 'Changes an order\'s status, addresses or customer note. Setting status to completed or cancelled sends the usual customer emails.',
				'props'    => $id + array(
					'status'        => $status,
					'customer_note' => S::str( 'Note from the customer.' ),
					'extra'         => S::obj( 'Any other order field.' ),
				) + $address,
				'required' => array( 'id' ),
				'track'    => array( 'wc_order', 'update', 'id' ),
				'run'      => static function ( $a ) {
					$body = self::body( $a, array( 'status', 'customer_note', 'billing', 'shipping' ) );
					if ( ! $body ) {
						throw new ToolError( 'Nothing to update.' );
					}
					return self::order_summary( Rest::post( self::NS . '/orders/' . $a['id'], $body ) );
				},
			)
		);
		self::add(
			'wp_wc_batch_update_orders',
			array(
				'level'       => 'write',
				'title'       => 'Batch update orders',
				'desc'        => 'Updates many orders at once, e.g. marking a list as completed: update=[{"id": 1, "status": "completed"}, …]. Up to 100 items.',
				'props'       => array(
					'create' => S::arr( 'Orders to create.', array( 'type' => 'object' ) ),
					'update' => S::arr( 'Orders to update, each with id.', array( 'type' => 'object' ) ),
					'delete' => S::ints( 'Order IDs to delete permanently.' ),
				),
				'destructive' => true,
				'run'         => static function ( $a ) {
					return self::batch( '/orders/batch', $a );
				},
			)
		);
		self::add(
			'wp_wc_list_order_notes',
			array(
				'title'    => 'List order notes',
				'desc'     => 'Lists the notes on an order: private notes and notes sent to the customer.',
				'props'    => array( 'order_id' => S::int( 'Order ID.' ) ),
				'required' => array( 'order_id' ),
				'run'      => static function ( $a ) {
					return array(
						'notes' => array_map(
							static function ( $n ) {
								return array(
									'id'            => (int) $n['id'],
									'date'          => $n['date_created'],
									'note'          => $n['note'],
									'customer_note' => (bool) $n['customer_note'],
									'author'        => $n['author'] ?? '',
								);
							},
							(array) Rest::get( self::NS . '/orders/' . $a['order_id'] . '/notes' )
						),
					);
				},
			)
		);
		self::add(
			'wp_wc_create_order_note',
			array(
				'level'    => 'write',
				'title'    => 'Add order note',
				'desc'     => 'Adds a note to an order. With customer_note=true the customer is emailed the note.',
				'props'    => array(
					'order_id'      => S::int( 'Order ID.' ),
					'note'          => S::str( 'Note text.' ),
					'customer_note' => S::bool( 'Send it to the customer (default false: private).' ),
				),
				'required' => array( 'order_id', 'note' ),
				'run'      => static function ( $a ) {
					$n = Rest::post( self::NS . '/orders/' . $a['order_id'] . '/notes', Rest::pick( $a, array( 'note', 'customer_note' ) ) );
					return array(
						'id'            => (int) $n['id'],
						'order_id'      => (int) $a['order_id'],
						'customer_note' => (bool) $n['customer_note'],
					);
				},
			)
		);
		self::add(
			'wp_wc_list_order_refunds',
			array(
				'title'    => 'List order refunds',
				'desc'     => 'Lists the refunds made on an order with amounts and reasons.',
				'props'    => array( 'order_id' => S::int( 'Order ID.' ) ),
				'required' => array( 'order_id' ),
				'run'      => static function ( $a ) {
					return array(
						'refunds' => array_map(
							static function ( $r ) {
								return array(
									'id'     => (int) $r['id'],
									'date'   => $r['date_created'],
									'amount' => $r['amount'],
									'reason' => $r['reason'],
								);
							},
							(array) Rest::get( self::NS . '/orders/' . $a['order_id'] . '/refunds' )
						),
					);
				},
			)
		);
	}

	private static function coupons() {
		$props = array(
			'code'                   => S::str( 'Coupon code customers type.' ),
			'discount_type'          => S::str( 'Kind of discount.', array( 'percent', 'fixed_cart', 'fixed_product' ) ),
			'amount'                 => S::str( 'Discount amount, e.g. "10".' ),
			'date_expires'           => S::str( 'Expiry date, ISO 8601.' ),
			'usage_limit'            => S::int( 'Total uses allowed.' ),
			'usage_limit_per_user'   => S::int( 'Uses allowed per customer.' ),
			'minimum_amount'         => S::str( 'Minimum cart total.' ),
			'maximum_amount'         => S::str( 'Maximum cart total.' ),
			'free_shipping'          => S::bool( 'Grants free shipping.' ),
			'individual_use'         => S::bool( 'Cannot be combined with other coupons.' ),
			'exclude_sale_items'     => S::bool( 'Does not apply to items on sale.' ),
			'product_ids'            => S::ints( 'Only these products.' ),
			'excluded_product_ids'   => S::ints( 'Not these products.' ),
			'product_categories'     => S::ints( 'Only these product categories.' ),
			'email_restrictions'     => S::strs( 'Only these customer emails.' ),
			'description'            => S::str( 'Private description.' ),
		);
		$shape = static function ( $c ) {
			return array(
				'id'            => (int) $c['id'],
				'code'          => $c['code'],
				'discount_type' => $c['discount_type'],
				'amount'        => $c['amount'],
				'usage_count'   => (int) $c['usage_count'],
				'usage_limit'   => $c['usage_limit'],
				'date_expires'  => $c['date_expires'],
				'free_shipping' => $c['free_shipping'],
			);
		};
		$id = array( 'id' => S::int( 'Coupon ID.' ) );

		self::add(
			'wp_wc_list_coupons',
			array(
				'title' => 'List coupons',
				'desc'  => 'Lists coupons with their discount, usage and expiry.',
				'props' => array(
					'search' => S::str( 'Search text.' ),
					'code'   => S::str( 'Exact coupon code.' ),
				) + S::paging( 20 ),
				'run'   => static function ( $a ) use ( $shape ) {
					return self::listing( '/coupons', $a, array( 'search', 'code', 'per_page', 'page' ), 'coupons', $shape );
				},
			)
		);
		self::add(
			'wp_wc_get_coupon',
			array(
				'title'    => 'Get coupon',
				'desc'     => 'Gets one coupon with all its restrictions.',
				'props'    => $id,
				'required' => array( 'id' ),
				'run'      => static function ( $a ) {
					return self::clean( Rest::get( self::NS . '/coupons/' . $a['id'] ) );
				},
			)
		);
		self::add(
			'wp_wc_create_coupon',
			array(
				'level'    => 'write',
				'title'    => 'Create coupon',
				'desc'     => 'Creates a discount coupon.',
				'props'    => $props,
				'required' => array( 'code', 'discount_type', 'amount' ),
				'track'    => array( 'post', 'create', 'id' ),
				'run'      => static function ( $a ) use ( $props, $shape ) {
					return $shape( Rest::post( self::NS . '/coupons', Rest::pick_filled( $a, array_keys( $props ) ) ) );
				},
			)
		);
		self::add(
			'wp_wc_update_coupon',
			array(
				'level'    => 'write',
				'title'    => 'Update coupon',
				'desc'     => 'Changes only the coupon fields you pass.',
				'props'    => $id + $props,
				'required' => array( 'id' ),
				'track'    => array( 'post', 'update', 'id' ),
				'run'      => static function ( $a ) use ( $props, $shape ) {
					$body = Rest::pick_filled( $a, array_keys( $props ) );
					if ( ! $body ) {
						throw new ToolError( 'Nothing to update.' );
					}
					return $shape( Rest::post( self::NS . '/coupons/' . $a['id'], $body ) );
				},
			)
		);
		self::add(
			'wp_wc_delete_coupon',
			array(
				'level'       => 'write',
				'title'       => 'Delete coupon',
				'desc'        => 'Moves a coupon to the trash, or deletes it permanently with force=true.',
				'props'       => $id + array( 'force' => S::bool( 'Delete permanently.' ) ),
				'required'    => array( 'id' ),
				'destructive' => true,
				'track'       => array( 'post', 'delete', 'id' ),
				'run'         => static function ( $a ) {
					Rest::delete( self::NS . '/coupons/' . $a['id'], array( 'force' => ! empty( $a['force'] ) ) );
					return array(
						'deleted' => true,
						'id'      => (int) $a['id'],
					);
				},
			)
		);
	}

	private static function store() {
		self::add(
			'wp_wc_list_shipping_zones',
			array(
				'title' => 'List shipping zones',
				'desc'  => 'Lists shipping zones with the regions they cover. Use the ID with wp_wc_list_shipping_methods.',
				'cap'   => 'manage_woocommerce',
				'run'   => static function () {
					$out = array();
					foreach ( (array) Rest::get( self::NS . '/shipping/zones' ) as $zone ) {
						$regions = 0 === (int) $zone['id'] ? array() : Rest::get( self::NS . '/shipping/zones/' . $zone['id'] . '/locations' );
						$out[]   = array(
							'id'      => (int) $zone['id'],
							'name'    => $zone['name'],
							'regions' => wp_list_pluck( (array) $regions, 'code' ),
						);
					}
					return array( 'zones' => $out );
				},
			)
		);
		self::add(
			'wp_wc_list_shipping_methods',
			array(
				'title'    => 'List shipping methods in a zone',
				'desc'     => 'Lists the shipping methods (flat rate, free shipping…) set up in a zone, with their costs.',
				'props'    => array( 'zone_id' => S::int( 'Shipping zone ID (0 = "Locations not covered").' ) ),
				'required' => array( 'zone_id' ),
				'cap'      => 'manage_woocommerce',
				'run'      => static function ( $a ) {
					return array(
						'methods' => array_map(
							static function ( $m ) {
								$settings = array();
								foreach ( (array) $m['settings'] as $key => $setting ) {
									$settings[ $key ] = $setting['value'];
								}
								return array(
									'instance_id' => (int) $m['instance_id'],
									'method_id'   => $m['method_id'],
									'title'       => $m['title'],
									'enabled'     => $m['enabled'],
									'settings'    => $settings,
								);
							},
							(array) Rest::get( self::NS . '/shipping/zones/' . $a['zone_id'] . '/methods' )
						),
					);
				},
			)
		);
		self::add(
			'wp_wc_list_tax_rates',
			array(
				'title' => 'List tax rates',
				'desc'  => 'Lists tax rates. Filter by tax class or location.',
				'props' => array(
					'class'    => S::str( 'Tax class slug, e.g. standard, reduced-rate.' ),
					'country'  => S::str( 'Two-letter country code.' ),
					'state'    => S::str( 'State code.' ),
					'postcode' => S::str( 'Postcode.' ),
					'city'     => S::str( 'City.' ),
				) + S::paging( 100 ),
				'cap'   => 'manage_woocommerce',
				'run'   => static function ( $a ) {
					$rates = self::listing( '/taxes', $a + array( 'per_page' => 100 ), array( 'class', 'per_page', 'page' ), 'rates' );
					foreach ( array( 'country', 'state', 'postcode', 'city' ) as $key ) {
						if ( ! empty( $a[ $key ] ) ) {
							$want            = strtoupper( $a[ $key ] );
							$rates['rates']  = array_values(
								array_filter(
									$rates['rates'],
									static function ( $r ) use ( $key, $want ) {
										$have = $r[ $key ] ?? ( $r[ $key . 's' ] ?? '' );
										return '' === $have || array() === $have || in_array( $want, array_map( 'strtoupper', (array) $have ), true );
									}
								)
							);
						}
					}
					return $rates;
				},
			)
		);
	}

	private static function reports() {
		$range = array(
			'period'   => S::str( 'Preset period.', array( 'week', 'month', 'last_month', 'year' ) ),
			'date_min' => S::str( 'Start date YYYY-MM-DD (instead of period).' ),
			'date_max' => S::str( 'End date YYYY-MM-DD.' ),
		);
		self::add(
			'wp_wc_report_sales',
			array(
				'title' => 'Sales report',
				'desc'  => 'Sales totals for a period: gross and net sales, orders, items, refunds, discounts, shipping and a per-day breakdown.',
				'props' => $range,
				'cap'   => 'view_woocommerce_reports',
				'run'   => static function ( $a ) {
					$data = Rest::get( self::NS . '/reports/sales', Rest::pick( $a, array( 'period', 'date_min', 'date_max' ) ) );
					return self::clean( is_array( $data ) && isset( $data[0] ) ? $data[0] : $data );
				},
			)
		);
		self::add(
			'wp_wc_report_top_sellers',
			array(
				'title' => 'Top sellers report',
				'desc'  => 'Best-selling products for a period, by quantity sold.',
				'props' => $range,
				'cap'   => 'view_woocommerce_reports',
				'run'   => static function ( $a ) {
					return array( 'top_sellers' => self::clean( Rest::get( self::NS . '/reports/top_sellers', Rest::pick( $a, array( 'period', 'date_min', 'date_max' ) ) ) ) );
				},
			)
		);
		foreach ( array(
			'orders'    => array( 'Orders by status', 'How many orders are in each status.' ),
			'products'  => array( 'Products by type', 'How many products of each type; includes stock status counts.' ),
			'customers' => array( 'Customer totals', 'How many customers have and have not ordered.' ),
		) as $kind => $label ) {
			self::add(
				"wp_wc_report_$kind",
				array(
					'title' => $label[0],
					'desc'  => $label[1],
					'cap'   => 'view_woocommerce_reports',
					'run'   => static function () use ( $kind ) {
						$out = array( 'totals' => self::clean( Rest::get( self::NS . "/reports/$kind/totals" ) ) );
						if ( 'products' === $kind ) {
							$out['stock'] = array(
								'outofstock'  => (int) ( new \WP_Query( array( 'post_type' => 'product', 'fields' => 'ids', 'posts_per_page' => 1, 'meta_key' => '_stock_status', 'meta_value' => 'outofstock' ) ) )->found_posts, // phpcs:ignore WordPress.DB.SlowDBQuery
								'onbackorder' => (int) ( new \WP_Query( array( 'post_type' => 'product', 'fields' => 'ids', 'posts_per_page' => 1, 'meta_key' => '_stock_status', 'meta_value' => 'onbackorder' ) ) )->found_posts, // phpcs:ignore WordPress.DB.SlowDBQuery
							);
						}
						return $out;
					},
				)
			);
		}
	}
}
