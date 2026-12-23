<?php
/**
 * WooCommerce tools, loaded only when WooCommerce is active.
 *
 * @package SiteReins
 */

namespace SiteReins\Tools;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce tools.
 */
class Woo {

	/**
	 * Tool definitions.
	 *
	 * @return array
	 */
	public static function tools() {
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_products' ) ) {
			return array();
		}
		$c = __CLASS__;

		$paging         = array(
			'per_page' => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 100,
				'default' => 20,
			),
			'page'     => array(
				'type'    => 'integer',
				'minimum' => 1,
				'default' => 1,
			),
		);
		$product_fields = array(
			'name'              => array( 'type' => 'string' ),
			'description'       => array( 'type' => 'string' ),
			'short_description' => array( 'type' => 'string' ),
			'sku'               => array( 'type' => 'string' ),
			'regular_price'     => array( 'type' => 'string' ),
			'sale_price'        => array(
				'type'        => 'string',
				'description' => 'Empty string removes the sale price.',
			),
			'stock_quantity'    => array( 'type' => 'integer' ),
			'stock_status'      => array(
				'type' => 'string',
				'enum' => array( 'instock', 'outofstock', 'onbackorder' ),
			),
			'status'            => array(
				'type' => 'string',
				'enum' => array( 'publish', 'draft', 'pending', 'private' ),
			),
			'category_ids'      => array(
				'type'        => 'array',
				'items'       => array( 'type' => 'integer' ),
				'description' => 'Replaces the categories. Get ids with wp_api_read on /wc/v3/products/categories.',
			),
			'image_id'          => array(
				'type'        => 'integer',
				'description' => 'Attachment id of the main image.',
			),
		);
		$order_fields   = array(
			'customer_id'   => array( 'type' => 'integer' ),
			'billing'       => array(
				'type'        => 'object',
				'description' => 'first_name, last_name, company, address_1, address_2, city, state, postcode, country (2 letters), email, phone.',
			),
			'shipping'      => array(
				'type'        => 'object',
				'description' => 'Same fields as billing, without email.',
			),
			'customer_note' => array( 'type' => 'string' ),
			'coupon_codes'  => array(
				'type'        => 'array',
				'items'       => array( 'type' => 'string' ),
				'description' => 'Replaces the coupons of the order.',
			),
		);

		return array(
			'woo_list_products'       => array(
				'title'       => 'List products',
				'description' => 'Lists WooCommerce products with price, stock and status.',
				'group'       => 'woocommerce',
				'level'       => 'read',
				'input'       => array(
					'search'       => array( 'type' => 'string' ),
					'status'       => array(
						'type'    => 'string',
						'enum'    => array( 'publish', 'draft', 'pending', 'private', 'any' ),
						'default' => 'publish',
					),
					'category'     => array(
						'type'        => 'string',
						'description' => 'Product category slug.',
					),
					'sku'          => array( 'type' => 'string' ),
					'stock_status' => array(
						'type' => 'string',
						'enum' => array( 'instock', 'outofstock', 'onbackorder' ),
					),
					'per_page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 20,
					),
					'page'         => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
				),
				'callback'    => array( $c, 'list_products' ),
			),
			'woo_get_product'         => array(
				'title'       => 'Get a product',
				'description' => 'Full product details by id, including variations.',
				'group'       => 'woocommerce',
				'level'       => 'read',
				'input'       => array( 'id' => array( 'type' => 'integer' ) ),
				'required'    => array( 'id' ),
				'callback'    => array( $c, 'get_product' ),
			),
			'woo_update_product'      => array(
				'title'       => 'Update a product',
				'description' => 'Changes price, sale price, stock, SKU, categories, image, status or text of a product or a variation. Only the fields you send change.',
				'group'       => 'woocommerce',
				'level'       => 'write',
				'input'       => array_merge( array( 'id' => array( 'type' => 'integer' ) ), $product_fields ),
				'required'    => array( 'id' ),
				'callback'    => array( $c, 'update_product' ),
			),
			'woo_list_orders'         => array(
				'title'       => 'List orders',
				'description' => 'Lists WooCommerce orders with status, total and customer name.',
				'group'       => 'woocommerce',
				'level'       => 'read',
				'input'       => array(
					'status'    => array(
						'type'        => 'string',
						'description' => 'pending, processing, on-hold, completed, cancelled, refunded, failed or any.',
						'default'     => 'any',
					),
					'customer'  => array(
						'type'        => 'string',
						'description' => 'Customer id or billing email.',
					),
					'date_from' => array(
						'type'        => 'string',
						'description' => 'Y-m-d in site time.',
					),
					'date_to'   => array(
						'type'        => 'string',
						'description' => 'Y-m-d in site time, included.',
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 20,
					),
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
				),
				'callback'    => array( $c, 'list_orders' ),
			),
			'woo_get_order'           => array(
				'title'       => 'Get an order',
				'description' => 'Order details: items, totals, billing and shipping, notes.',
				'group'       => 'woocommerce',
				'level'       => 'read',
				'input'       => array( 'id' => array( 'type' => 'integer' ) ),
				'required'    => array( 'id' ),
				'callback'    => array( $c, 'get_order' ),
			),
			'woo_update_order_status' => array(
				'title'       => 'Change an order status',
				'description' => 'Sets an order status and adds an optional note.',
				'group'       => 'woocommerce',
				'level'       => 'high',
				'input'       => array(
					'id'     => array( 'type' => 'integer' ),
					'status' => array( 'type' => 'string' ),
					'note'   => array( 'type' => 'string' ),
				),
				'required'    => array( 'id', 'status' ),
				'callback'    => array( $c, 'update_order_status' ),
			),
			'woo_create_product'      => array(
				'title'       => 'Create a product',
				'description' => 'Creates a WooCommerce product. Saved as a draft unless status is given. For variations and attributes use wp_api_write on /wc/v3/products/{id}/variations.',
				'group'       => 'woocommerce',
				'level'       => 'write',
				'input'       => array_merge(
					array(
						'type' => array(
							'type'    => 'string',
							'enum'    => array( 'simple', 'variable', 'grouped', 'external' ),
							'default' => 'simple',
						),
					),
					$product_fields,
					array(
						'image_urls' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Public image URLs. The first one is the main image.',
						),
					)
				),
				'required'    => array( 'name' ),
				'callback'    => array( $c, 'create_product' ),
			),
			'woo_delete_product'      => array(
				'title'       => 'Delete a product',
				'description' => 'Moves a product to the trash, or deletes it for good with force=true.',
				'group'       => 'woocommerce',
				'level'       => 'high',
				'input'       => array(
					'id'    => array( 'type' => 'integer' ),
					'force' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'required'    => array( 'id' ),
				'callback'    => static function ( array $a ) {
					return self::product_reply( Api::dispatch( 'DELETE', '/wc/v3/products/' . $a['id'], array( 'force' => $a['force'] ) ) );
				},
			),
			'woo_create_order'        => array(
				'title'       => 'Create an order',
				'description' => 'Creates an unpaid order with status pending. Prices come from the products. Change the status afterwards with woo_update_order_status.',
				'group'       => 'woocommerce',
				'level'       => 'write',
				'input'       => array_merge(
					array(
						'items' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'product_id'   => array( 'type' => 'integer' ),
									'variation_id' => array( 'type' => 'integer' ),
									'quantity'     => array(
										'type'    => 'integer',
										'minimum' => 1,
									),
								),
								'required'   => array( 'product_id', 'quantity' ),
							),
						),
					),
					$order_fields
				),
				'required'    => array( 'items' ),
				'callback'    => array( $c, 'create_order' ),
			),
			'woo_update_order'        => array(
				'title'       => 'Update an order',
				'description' => 'Changes the customer, addresses, customer note or coupons of an order. Only the fields you send change. Use woo_update_order_status for the status.',
				'group'       => 'woocommerce',
				'level'       => 'write',
				'input'       => array_merge( array( 'id' => array( 'type' => 'integer' ) ), $order_fields ),
				'required'    => array( 'id' ),
				'callback'    => array( $c, 'update_order' ),
			),
			'woo_add_order_note'      => array(
				'title'       => 'Add an order note',
				'description' => 'Adds a private note to an order. With customer_note=true the customer sees it and gets it by email.',
				'group'       => 'woocommerce',
				'level'       => 'write',
				'input'       => array(
					'id'            => array( 'type' => 'integer' ),
					'note'          => array( 'type' => 'string' ),
					'customer_note' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'required'    => array( 'id', 'note' ),
				'callback'    => static function ( array $a ) {
					return Api::dispatch(
						'POST',
						'/wc/v3/orders/' . $a['id'] . '/notes',
						array(
							'note'          => $a['note'],
							'customer_note' => $a['customer_note'],
						)
					);
				},
			),
			'woo_refund_order'        => array(
				'title'       => 'Refund an order',
				'description' => 'Records a refund on an order. By default no money moves. With refund_payment=true the payment gateway sends the money back to the customer. To refund and restock single items, use wp_api_write on /wc/v3/orders/{id}/refunds.',
				'group'       => 'woocommerce',
				'level'       => 'high',
				'input'       => array(
					'id'             => array( 'type' => 'integer' ),
					'amount'         => array(
						'type'        => 'string',
						'description' => 'For example "12.50".',
					),
					'reason'         => array( 'type' => 'string' ),
					'refund_payment' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'required'    => array( 'id', 'amount' ),
				'callback'    => static function ( array $a ) {
					return Api::dispatch(
						'POST',
						'/wc/v3/orders/' . $a['id'] . '/refunds',
						array(
							'amount'     => $a['amount'],
							'reason'     => isset( $a['reason'] ) ? $a['reason'] : '',
							'api_refund' => $a['refund_payment'],
						)
					);
				},
			),
			'woo_list_customers'      => array(
				'title'       => 'List customers',
				'description' => 'Lists store customers with email, order count and total spent.',
				'group'       => 'woocommerce',
				'level'       => 'read',
				'input'       => array_merge(
					array(
						'search' => array( 'type' => 'string' ),
						'email'  => array( 'type' => 'string' ),
					),
					$paging
				),
				'callback'    => array( $c, 'list_customers' ),
			),
			'woo_list_coupons'        => array(
				'title'       => 'List coupons',
				'description' => 'Lists coupons with type, amount, usage and expiry.',
				'group'       => 'woocommerce',
				'level'       => 'read',
				'input'       => array_merge( array( 'search' => array( 'type' => 'string' ) ), $paging ),
				'callback'    => static function ( array $a ) {
					return Api::dispatch( 'GET', '/wc/v3/coupons', $a + array( '_fields' => 'id,code,status,discount_type,amount,usage_count,usage_limit,date_expires,minimum_amount' ) );
				},
			),
			'woo_create_coupon'       => array(
				'title'       => 'Create a coupon',
				'description' => 'Creates a discount coupon that customers can use at once.',
				'group'       => 'woocommerce',
				'level'       => 'write',
				'input'       => array(
					'code'           => array( 'type' => 'string' ),
					'discount_type'  => array(
						'type'    => 'string',
						'enum'    => array( 'percent', 'fixed_cart', 'fixed_product' ),
						'default' => 'percent',
					),
					'amount'         => array( 'type' => 'string' ),
					'date_expires'   => array(
						'type'        => 'string',
						'description' => 'Y-m-d in site time.',
					),
					'usage_limit'    => array( 'type' => 'integer' ),
					'minimum_amount' => array( 'type' => 'string' ),
					'description'    => array( 'type' => 'string' ),
				),
				'required'    => array( 'code', 'amount' ),
				'callback'    => static function ( array $a ) {
					return Api::dispatch( 'POST', '/wc/v3/coupons', $a );
				},
			),
			'woo_sales_summary'       => array(
				'title'       => 'Sales report',
				'description' => 'Sales report for the last N days or a date range: paid orders, gross and net sales, refunds, tax, shipping, average order, best-selling products, and totals per day, week or month.',
				'group'       => 'woocommerce',
				'level'       => 'read',
				'input'       => array(
					'days'      => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 730,
						'default' => 30,
					),
					'date_from' => array(
						'type'        => 'string',
						'description' => 'Y-m-d in site time. Replaces days.',
					),
					'date_to'   => array(
						'type'        => 'string',
						'description' => 'Y-m-d in site time, included in the report. Default today.',
					),
					'interval'  => array(
						'type'    => 'string',
						'enum'    => array( 'day', 'week', 'month' ),
						'default' => 'day',
					),
				),
				'callback'    => array( $c, 'sales_summary' ),
			),
			'woo_stock_report'        => array(
				'title'       => 'Stock report',
				'description' => 'Lists products that are low in stock, out of stock or on backorder.',
				'group'       => 'woocommerce',
				'level'       => 'read',
				'input'       => array_merge(
					array(
						'type' => array(
							'type'    => 'string',
							'enum'    => array( 'lowstock', 'outofstock', 'onbackorder' ),
							'default' => 'lowstock',
						),
					),
					$paging
				),
				'callback'    => static function ( array $a ) {
					return Api::dispatch( 'GET', '/wc-analytics/reports/stock', $a + array( '_fields' => 'id,name,sku,stock_status,stock_quantity,low_stock_amount' ) );
				},
			),
		);
	}
	/**
	 * Capability check.
	 *
	 * @param string $cap Capability.
	 * @param int    $id  Optional object id.
	 * @return WP_Error|null
	 */
	private static function need( $cap, $id = 0 ) {
		if ( $id ? current_user_can( $cap, $id ) : current_user_can( $cap ) ) {
			return null;
		}
		/* translators: %s: capability. */
		return new WP_Error( 'sitereins_forbidden', sprintf( __( 'The connected user does not have the "%s" capability.', 'sitereins' ), $cap ) );
	}

	/**
	 * Short product data.
	 *
	 * @param \WC_Product $p Product.
	 * @return array
	 */
	private static function product_summary( $p ) {
		return array(
			'id'             => $p->get_id(),
			'name'           => $p->get_name(),
			'type'           => $p->get_type(),
			'status'         => $p->get_status(),
			'sku'            => $p->get_sku(),
			'price'          => $p->get_price(),
			'regular_price'  => $p->get_regular_price(),
			'sale_price'     => $p->get_sale_price(),
			'stock_status'   => $p->get_stock_status(),
			'stock_quantity' => $p->get_stock_quantity(),
			'link'           => $p->get_permalink(),
		);
	}

	/**
	 * Lists products.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function list_products( array $a ) {
		if ( 'publish' !== $a['status'] ) {
			$err = self::need( 'edit_products' );
			if ( $err ) {
				return $err;
			}
		}
		$args = array(
			'status'   => $a['status'],
			'limit'    => $a['per_page'],
			'page'     => $a['page'],
			'paginate' => true,
		);
		foreach ( array( 'sku', 'stock_status' ) as $key ) {
			if ( ! empty( $a[ $key ] ) ) {
				$args[ $key ] = $a[ $key ];
			}
		}
		if ( ! empty( $a['category'] ) ) {
			$args['category'] = array( $a['category'] );
		}
		if ( ! empty( $a['search'] ) ) {
			$args['s'] = $a['search'];
		}
		$result = wc_get_products( $args );
		return array(
			'total'    => (int) $result->total,
			'products' => array_map( array( __CLASS__, 'product_summary' ), $result->products ),
		);
	}

	/**
	 * One product.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function get_product( array $a ) {
		$p = wc_get_product( $a['id'] );
		if ( ! $p ) {
			return new WP_Error( 'sitereins_not_found', __( 'Product not found.', 'sitereins' ) );
		}
		$post = get_post( $p->get_id() );
		if ( ! $post || ! Core::can_read( $post ) ) {
			return new WP_Error( 'sitereins_forbidden', __( 'The connected user may not read this product.', 'sitereins' ) );
		}
		$data                      = self::product_summary( $p );
		$data['description']       = $p->get_description();
		$data['short_description'] = $p->get_short_description();
		$data['categories']        = wp_list_pluck( array_filter( (array) get_the_terms( $p->get_id(), 'product_cat' ), 'is_object' ), 'name' );
		$data['image']             = wp_get_attachment_url( $p->get_image_id() );
		$data['variations']        = array();
		if ( $p->is_type( 'variable' ) ) {
			foreach ( $p->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child ) {
					$row                  = self::product_summary( $child );
					$row['attributes']    = $child->get_attributes();
					$data['variations'][] = $row;
				}
			}
		}
		return $data;
	}

	/**
	 * Updates a product.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function update_product( array $a ) {
		$p = wc_get_product( $a['id'] );
		if ( ! $p ) {
			return new WP_Error( 'sitereins_not_found', __( 'Product not found.', 'sitereins' ) );
		}
		$err = self::need( 'edit_product', $p->get_id() );
		if ( $err ) {
			return $err;
		}
		if ( isset( $a['name'] ) ) {
			$p->set_name( $a['name'] );
		}
		if ( isset( $a['description'] ) ) {
			$p->set_description( wp_kses_post( $a['description'] ) );
		}
		if ( isset( $a['short_description'] ) ) {
			$p->set_short_description( wp_kses_post( $a['short_description'] ) );
		}
		if ( isset( $a['regular_price'] ) ) {
			$p->set_regular_price( wc_format_decimal( $a['regular_price'] ) );
		}
		if ( isset( $a['sale_price'] ) ) {
			$p->set_sale_price( '' === $a['sale_price'] ? '' : wc_format_decimal( $a['sale_price'] ) );
		}
		if ( isset( $a['stock_quantity'] ) ) {
			$p->set_manage_stock( true );
			$p->set_stock_quantity( (int) $a['stock_quantity'] );
		}
		if ( isset( $a['stock_status'] ) ) {
			$p->set_stock_status( $a['stock_status'] );
		}
		if ( isset( $a['status'] ) ) {
			if ( in_array( $a['status'], array( 'publish', 'private' ), true ) && $a['status'] !== $p->get_status() ) {
				$err = self::need( 'publish_products' );
				if ( $err ) {
					return $err;
				}
			}
			$p->set_status( $a['status'] );
		}
		if ( isset( $a['sku'] ) ) {
			$p->set_sku( wc_clean( $a['sku'] ) );
		}
		if ( isset( $a['category_ids'] ) && ! $p->is_type( 'variation' ) ) {
			$p->set_category_ids( $a['category_ids'] );
		}
		if ( isset( $a['image_id'] ) ) {
			$p->set_image_id( $a['image_id'] );
		}
		$p->save();
		return self::product_summary( wc_get_product( $p->get_id() ) );
	}

	/**
	 * Lists orders.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function list_orders( array $a ) {
		$err = self::need( 'edit_shop_orders' );
		if ( $err ) {
			return $err;
		}
		$query = array(
			'status'   => 'any' === $a['status'] ? array_keys( wc_get_order_statuses() ) : $a['status'],
			'limit'    => $a['per_page'],
			'page'     => $a['page'],
			'paginate' => true,
			'type'     => 'shop_order',
		);
		if ( ! empty( $a['customer'] ) ) {
			$query['customer'] = is_numeric( $a['customer'] ) ? (int) $a['customer'] : $a['customer'];
		}
		if ( isset( $a['date_from'] ) || isset( $a['date_to'] ) ) {
			$from = isset( $a['date_from'] ) ? $a['date_from'] : '2000-01-01';
			$to   = isset( $a['date_to'] ) ? $a['date_to'] : current_datetime()->format( 'Y-m-d' );
			if ( null === self::day_start( $from ) || null === self::day_start( $to ) ) {
				return new WP_Error( 'sitereins_bad_dates', __( 'Send dates as Y-m-d, with date_from before date_to.', 'sitereins' ) );
			}
			$query['date_created'] = $from . '...' . $to;
		}
		$result = wc_get_orders( $query );
		$out    = array();
		foreach ( $result->orders as $order ) {
			$out[] = array(
				'id'       => $order->get_id(),
				'number'   => $order->get_order_number(),
				'status'   => $order->get_status(),
				'total'    => $order->get_total(),
				'currency' => $order->get_currency(),
				'date'     => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i:s' ) : null,
				'customer' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
				'items'    => $order->get_item_count(),
			);
		}
		return array(
			'total'  => (int) $result->total,
			'orders' => $out,
		);
	}

	/**
	 * One order.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function get_order( array $a ) {
		$err = self::need( 'edit_shop_orders' );
		if ( $err ) {
			return $err;
		}
		$order = wc_get_order( $a['id'] );
		if ( ! $order ) {
			return new WP_Error( 'sitereins_not_found', __( 'Order not found.', 'sitereins' ) );
		}
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = array(
				'product_id' => $item->get_product_id(),
				'name'       => $item->get_name(),
				'quantity'   => $item->get_quantity(),
				'total'      => $item->get_total(),
			);
		}
		$notes = array();
		foreach ( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ) as $note ) {
			$notes[] = array(
				'date'     => $note->date_created ? $note->date_created->date( 'Y-m-d H:i:s' ) : null,
				'content'  => $note->content,
				'customer' => (bool) $note->customer_note,
			);
		}
		return array(
			'id'             => $order->get_id(),
			'number'         => $order->get_order_number(),
			'status'         => $order->get_status(),
			'currency'       => $order->get_currency(),
			'total'          => $order->get_total(),
			'subtotal'       => $order->get_subtotal(),
			'shipping_total' => $order->get_shipping_total(),
			'tax_total'      => $order->get_total_tax(),
			'payment_method' => $order->get_payment_method_title(),
			'date'           => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i:s' ) : null,
			'billing'        => $order->get_address( 'billing' ),
			'shipping'       => $order->get_address( 'shipping' ),
			'customer_note'  => $order->get_customer_note(),
			'items'          => $items,
			'notes'          => $notes,
		);
	}

	/**
	 * Changes an order status.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function update_order_status( array $a ) {
		$err = self::need( 'edit_shop_orders' );
		if ( $err ) {
			return $err;
		}
		$order = wc_get_order( $a['id'] );
		if ( ! $order ) {
			return new WP_Error( 'sitereins_not_found', __( 'Order not found.', 'sitereins' ) );
		}
		$status = 'wc-' === substr( $a['status'], 0, 3 ) ? substr( $a['status'], 3 ) : $a['status'];
		if ( ! array_key_exists( 'wc-' . $status, wc_get_order_statuses() ) ) {
			return new WP_Error( 'sitereins_bad_status', __( 'Unknown order status.', 'sitereins' ) );
		}
		$order->update_status( $status, isset( $a['note'] ) ? sanitize_textarea_field( $a['note'] ) : '', true );
		return array(
			'id'     => $order->get_id(),
			'status' => $order->get_status(),
		);
	}

	/**
	 * Short form of a product reply from the API.
	 *
	 * @param array|WP_Error $reply Reply.
	 * @return array|WP_Error
	 */
	private static function product_reply( $reply ) {
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		return array_intersect_key( $reply['data'], array_flip( array( 'id', 'name', 'type', 'status', 'sku', 'price', 'regular_price', 'sale_price', 'stock_status', 'stock_quantity', 'permalink' ) ) );
	}

	/**
	 * Creates a product.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function create_product( array $a ) {
		$data = $a;
		unset( $data['category_ids'], $data['image_id'], $data['image_urls'] );
		$data['status'] = isset( $a['status'] ) ? $a['status'] : 'draft';
		if ( isset( $a['stock_quantity'] ) ) {
			$data['manage_stock'] = true;
		}
		foreach ( isset( $a['category_ids'] ) ? $a['category_ids'] : array() as $id ) {
			$data['categories'][] = array( 'id' => $id );
		}
		if ( ! empty( $a['image_id'] ) ) {
			$data['images'][] = array( 'id' => $a['image_id'] );
		}
		foreach ( isset( $a['image_urls'] ) ? $a['image_urls'] : array() as $url ) {
			if ( ! wp_http_validate_url( $url ) ) {
				return new WP_Error( 'sitereins_bad_url', __( 'The URL must be a public http or https address.', 'sitereins' ) );
			}
			$data['images'][] = array( 'src' => $url );
		}
		return self::product_reply( Api::dispatch( 'POST', '/wc/v3/products', $data ) );
	}

	/**
	 * Order fields for the API from tool args.
	 *
	 * @param array $a Args.
	 * @return array
	 */
	private static function order_data( array $a ) {
		$data = array_intersect_key( $a, array_flip( array( 'customer_id', 'billing', 'shipping', 'customer_note' ) ) );
		if ( isset( $a['coupon_codes'] ) ) {
			$data['coupon_lines'] = array();
			foreach ( $a['coupon_codes'] as $code ) {
				$data['coupon_lines'][] = array( 'code' => $code );
			}
		}
		return $data;
	}

	/**
	 * Creates an order.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function create_order( array $a ) {
		foreach ( $a['items'] as $item ) {
			if ( ! wc_get_product( $item['product_id'] ) ) {
				/* translators: %d: product id. */
				return new WP_Error( 'sitereins_not_found', sprintf( __( 'Product %d not found.', 'sitereins' ), $item['product_id'] ) );
			}
		}
		$reply = Api::dispatch( 'POST', '/wc/v3/orders', self::order_data( $a ) + array( 'line_items' => $a['items'] ) );
		return is_wp_error( $reply ) ? $reply : self::get_order( array( 'id' => $reply['data']['id'] ) );
	}

	/**
	 * Updates an order.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function update_order( array $a ) {
		$reply = Api::dispatch( 'PUT', '/wc/v3/orders/' . $a['id'], self::order_data( $a ) );
		return is_wp_error( $reply ) ? $reply : self::get_order( array( 'id' => $a['id'] ) );
	}

	/**
	 * Lists customers.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function list_customers( array $a ) {
		$reply = Api::dispatch( 'GET', '/wc/v3/customers', $a + array( '_fields' => 'id,email,first_name,last_name,date_created,billing' ) );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		foreach ( $reply['data'] as $i => $row ) {
			$customer                         = new \WC_Customer( $row['id'] );
			$reply['data'][ $i ]['orders']      = $customer->get_order_count();
			$reply['data'][ $i ]['total_spent'] = $customer->get_total_spent();
		}
		return $reply;
	}

	/**
	 * A day in site time as a timestamp.
	 *
	 * @param string $day Y-m-d.
	 * @return int|null
	 */
	private static function day_start( $day ) {
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $day, wp_timezone() );
		return $date && $date->format( 'Y-m-d' ) === $day ? $date->getTimestamp() : null;
	}

	/**
	 * Sales report, read from the orders themselves so it is always current.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function sales_summary( array $a ) {
		$err = self::need( 'view_woocommerce_reports' );
		if ( $err ) {
			return $err;
		}
		$today = current_datetime()->format( 'Y-m-d' );
		$to    = isset( $a['date_to'] ) ? $a['date_to'] : $today;
		$from  = isset( $a['date_from'] ) ? $a['date_from'] : gmdate( 'Y-m-d', strtotime( $to . ' 12:00 UTC' ) - ( (int) $a['days'] - 1 ) * DAY_IN_SECONDS );
		$start = self::day_start( $from );
		$end   = self::day_start( $to );
		if ( null === $start || null === $end || $start > $end ) {
			return new WP_Error( 'sitereins_bad_dates', __( 'Send dates as Y-m-d, with date_from before date_to.', 'sitereins' ) );
		}
		// The last second of the last day; days can be 23 or 25 hours long.
		$end = ( new \DateTimeImmutable( '@' . $end ) )->setTimezone( wp_timezone() )->modify( '+1 day' )->getTimestamp() - 1;

		$query    = array(
			// Fully refunded orders were sales too; the refund is taken off below.
			'status'       => array_merge( wc_get_is_paid_statuses(), array( 'refunded' ) ),
			'date_created' => $start . '...' . $end,
			'type'         => 'shop_order',
			'orderby'      => 'ID',
			'order'        => 'ASC',
			'limit'        => 200,
		);
		$formats  = array(
			'day'   => 'Y-m-d',
			'week'  => 'o-\WW',
			'month' => 'Y-m',
		);
		$sum      = array_fill_keys( array( 'orders', 'items_sold', 'gross_sales', 'refunds', 'tax', 'shipping', 'discounts' ), 0 );
		$periods  = array();
		$products = array();
		$page     = 0;
		$complete = true;
		do {
			++$page;
			$orders = wc_get_orders( $query + array( 'page' => $page ) );
			foreach ( $orders as $order ) {
				$total  = (float) $order->get_total();
				$refund = (float) $order->get_total_refunded();
				$period = wp_date( $formats[ $a['interval'] ], $order->get_date_created()->getTimestamp() );
				if ( ! isset( $periods[ $period ] ) ) {
					$periods[ $period ] = array(
						'period'    => $period,
						'orders'    => 0,
						'net_sales' => 0,
					);
				}
				++$periods[ $period ]['orders'];
				$periods[ $period ]['net_sales'] += $total - $refund;
				++$sum['orders'];
				$sum['gross_sales'] += $total;
				$sum['refunds']     += $refund;
				$sum['tax']         += (float) $order->get_total_tax();
				$sum['shipping']    += (float) $order->get_shipping_total();
				$sum['discounts']   += (float) $order->get_discount_total();
				foreach ( $order->get_items() as $item ) {
					$id = $item->get_product_id();
					if ( ! isset( $products[ $id ] ) ) {
						$products[ $id ] = array(
							'product_id' => $id,
							'name'       => $item->get_name(),
							'quantity'   => 0,
							'sales'      => 0,
						);
					}
					$products[ $id ]['quantity'] += $item->get_quantity();
					$products[ $id ]['sales']    += (float) $item->get_total();
					$sum['items_sold']           += $item->get_quantity();
				}
			}
			$more = 200 === count( $orders );
			if ( $more && $page >= 100 ) {
				$complete = false;
				$more     = false;
			}
		} while ( $more );

		$places = wc_get_price_decimals();
		$net    = $sum['gross_sales'] - $sum['refunds'];
		ksort( $periods );
		usort(
			$products,
			static function ( $x, $y ) {
				return $y['quantity'] <=> $x['quantity'];
			}
		);
		$round = static function ( $row ) use ( $places ) {
			return array_map(
				static function ( $value ) use ( $places ) {
					return is_float( $value ) ? round( $value, $places ) : $value;
				},
				$row
			);
		};
		return array(
			'from'                => $from,
			'to'                  => $to,
			'currency'            => get_woocommerce_currency(),
			'complete'            => $complete,
			'totals'              => $round( $sum ) + array(
				'net_sales'           => round( $net, $places ),
				'average_order_value' => $sum['orders'] ? round( $net / $sum['orders'], $places ) : 0,
			),
			'best_sellers'        => array_map( $round, array_slice( $products, 0, 10 ) ),
			$a['interval'] . 's' => array_map( $round, array_values( $periods ) ),
			'notes'               => 'Gross and net sales include tax and shipping. Refunds count on the day of their order. Best sellers are before refunds.' . ( $complete ? '' : ' Only the first 20000 orders were counted: use a shorter range.' ),
		);
	}
}
