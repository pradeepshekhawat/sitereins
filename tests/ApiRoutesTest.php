<?php
/**
 * Which REST routes agents may read, change or not touch at all.
 *
 * @package SiteReins
 */

use SiteReins\Tools\Api;

/**
 * Tests Api::classify().
 */
class ApiRoutesTest extends WP_UnitTestCase {

	/**
	 * Routes that run the site. No agent may change them.
	 *
	 * @return array
	 */
	public static function read_only_routes() {
		$routes = array(
			'/wp/v2/users',
			'/wp/v2/users/1',
			'/wp/v2/users/me',
			'/WP/V2/Users/1',
			'/wp-json/wp/v2/users/1',
			'/wp/v2/settings',
			'/wp/v2/plugins',
			'/wp/v2/plugins/akismet/akismet',
			'/wp/v2/themes/twentytwentyfive',
			'/wp/v2/templates',
			'/wp/v2/template-parts/theme//header',
			'/wp/v2/global-styles/1',
			'/wp/v2/sidebars/sidebar-1',
			'/wp/v2/widgets',
			'/wp/v2/font-families',
			'/wc/v3/customers/1',
			'/wc/v3/settings/general/woocommerce_currency',
			'/wc/v3/payment_gateways/bacs',
			'/wc/v3/shipping/zones',
			'/wc/v3/webhooks',
			'/wc-admin/options',
			'/wc-admin/plugins/install',
			'/some-extension/v1/anything',
		);
		return array_combine( $routes, array_chunk( $routes, 1 ) );
	}

	/**
	 * Every kind of write is refused.
	 *
	 * @dataProvider read_only_routes
	 * @param string $route Route.
	 */
	public function test_site_administration_cannot_be_changed( $route ) {
		foreach ( array( 'POST', 'PUT', 'PATCH', 'DELETE' ) as $method ) {
			$place = Api::classify( $method, array( 'route' => $route ) );
			$this->assertWPError( $place, "$method $route" );
			$this->assertSame( 'sitereins_read_only_route', $place->get_error_code(), "$method $route" );
		}
	}

	/**
	 * The same routes can be read, by agents with that area.
	 *
	 * @dataProvider read_only_routes
	 * @param string $route Route.
	 */
	public function test_site_administration_can_be_read( $route ) {
		$place = Api::classify( 'GET', array( 'route' => $route ) );
		$this->assertIsArray( $place );
		$this->assertSame( 'read', $place['level'] );
	}

	/**
	 * Routes that are closed for reading too.
	 *
	 * @return array
	 */
	public static function blocked_routes() {
		$routes = array(
			'/sitereins/v1/mcp',
			'/SiteReins/v1/mcp',
			'/batch/v1',
			'/wp-json/batch/v1',
			'/wp-abilities/v1/abilities',
			'/wp/v2/users/1/application-passwords',
			'/wp/v2/users/me/Application-Passwords',
			'/wp/v2/plugins/sitereins/sitereins',
			'/wp-block-editor/v1/export',
		);
		return array_combine( $routes, array_chunk( $routes, 1 ) );
	}

	/**
	 * Blocked routes are refused for every method.
	 *
	 * @dataProvider blocked_routes
	 * @param string $route Route.
	 */
	public function test_blocked_routes( $route ) {
		foreach ( array( 'GET', 'POST', 'DELETE' ) as $method ) {
			$place = Api::classify( $method, array( 'route' => $route ) );
			$this->assertWPError( $place, "$method $route" );
			$this->assertSame( 'sitereins_blocked_route', $place->get_error_code(), "$method $route" );
		}
	}

	/**
	 * Routes that are not clean.
	 *
	 * @return array
	 */
	public static function malformed_routes() {
		return array(
			'empty'         => array( '' ),
			'not a string'  => array( array( '/wp/v2/posts' ) ),
			'query string'  => array( '/wp/v2/posts?force=true' ),
			'parent folder' => array( '/wp/v2/posts/../users/1' ),
			'encoded'       => array( '/wp/v2/%75sers/1' ),
			'line break'    => array( "/wp/v2/posts\n/wp/v2/users" ),
		);
	}

	/**
	 * Malformed routes are refused.
	 *
	 * @dataProvider malformed_routes
	 * @param mixed $route Route.
	 */
	public function test_malformed_routes( $route ) {
		$place = Api::classify( 'POST', array( 'route' => $route ) );
		$this->assertWPError( $place );
		$this->assertSame( 'sitereins_bad_route', $place->get_error_code() );
	}

	/**
	 * Content and store calls: method, route, params, area, level.
	 *
	 * @return array
	 */
	public static function content_routes() {
		return array(
			'create post'         => array( 'POST', '/wp/v2/posts', array(), 'content', 'write' ),
			'delete post'         => array( 'DELETE', '/wp/v2/posts/1', array(), 'content', 'high' ),
			'edit page'           => array( 'PUT', '/wp/v2/pages/1', array(), 'content', 'write' ),
			'synced pattern'      => array( 'POST', '/wp/v2/blocks', array(), 'content', 'write' ),
			'create category'     => array( 'POST', '/wp/v2/categories', array(), 'taxonomy', 'write' ),
			'edit comment'        => array( 'PUT', '/wp/v2/comments/1', array(), 'comments', 'write' ),
			'edit media'          => array( 'POST', '/wp/v2/media/1', array(), 'media', 'write' ),
			'edit menu'           => array( 'POST', '/wp/v2/menus/1', array(), 'appearance', 'write' ),
			'create product'      => array( 'POST', '/wc/v3/products', array(), 'woocommerce', 'write' ),
			'delete coupon'       => array( 'DELETE', '/wc/v3/coupons/1', array(), 'woocommerce', 'high' ),
			'batch of products'   => array( 'POST', '/wc/v3/products/batch', array(), 'woocommerce', 'high' ),
			'edit order'          => array( 'PUT', '/wc/v3/orders/1', array( 'customer_note' => 'Hi' ), 'woocommerce', 'write' ),
			'change order status' => array( 'PUT', '/wc/v3/orders/1', array( 'status' => 'completed' ), 'woocommerce', 'high' ),
			'mark order paid'     => array( 'POST', '/wc/v3/orders', array( 'Set_Paid' => true ), 'woocommerce', 'high' ),
			'refund order'        => array( 'POST', '/wc/v3/orders/1/refunds', array(), 'woocommerce', 'high' ),
		);
	}

	/**
	 * Content can be changed, and risky changes count as high-impact.
	 *
	 * @dataProvider content_routes
	 * @param string $method Method.
	 * @param string $route  Route.
	 * @param array  $params Parameters.
	 * @param string $group  Expected area.
	 * @param string $level  Expected level.
	 */
	public function test_content_routes( $method, $route, $params, $group, $level ) {
		$this->assertSame(
			array(
				'group' => $group,
				'level' => $level,
			),
			Api::classify(
				$method,
				array(
					'route'  => $route,
					'params' => $params,
				)
			)
		);
	}

	/**
	 * Post types that are not public, such as code stored by a snippets
	 * extension, stay read-only. Public ones can be changed.
	 */
	public function test_only_public_post_types_can_be_changed() {
		register_post_type(
			'sr_snippet',
			array(
				'public'       => false,
				'show_ui'      => true,
				'show_in_rest' => true,
			)
		);
		register_post_type(
			'sr_book',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'rest_base'    => 'books',
			)
		);
		$snippet = Api::classify( 'POST', array( 'route' => '/wp/v2/sr_snippet' ) );
		$book    = Api::classify( 'POST', array( 'route' => '/wp/v2/books' ) );
		unregister_post_type( 'sr_snippet' );
		unregister_post_type( 'sr_book' );

		$this->assertWPError( $snippet );
		$this->assertSame( 'sitereins_read_only_route', $snippet->get_error_code() );
		$this->assertSame( 'write', $book['level'] );
	}
}
