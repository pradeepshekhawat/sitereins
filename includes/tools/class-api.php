<?php
/**
 * Bridge to the WordPress REST API, so agents can do what the dedicated
 * tools do not cover, such as menus, product variations and reviews.
 *
 * Agents can change content and store data only. Extensions, themes, users,
 * site and store settings, webhooks, templates and routes that SiteReins does
 * not know are read-only, whatever permissions an agent has.
 *
 * Every call is sorted into an area and a level first, so the agent's
 * permissions and approvals apply to it like to any other tool. The REST
 * API then checks the linked user's capabilities.
 *
 * @package SiteReins
 */

namespace SiteReins\Tools;

use SiteReins\Agents;
use SiteReins\Approvals;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * REST API tools.
 */
class Api {

	/**
	 * Largest reply sent to an agent, in bytes.
	 */
	const MAX_BYTES = 150000;

	/**
	 * Keys whose values are never shown to an agent.
	 */
	const SECRET_KEYS = '/secret|password|passwd|private_?key|api_?key|access_?token|auth_?token/i';

	/**
	 * First path part after wp/v2/ => area, for everything that is not a
	 * post type or a taxonomy.
	 */
	const CORE_AREAS = array(
		'comments'                => 'comments',
		'media'                   => 'media',
		'users'                   => 'users',
		'settings'                => 'settings',
		'plugins'                 => 'extensions',
		'themes'                  => 'extensions',
		'menus'                   => 'appearance',
		'menu-items'              => 'appearance',
		'menu-locations'          => 'appearance',
		'navigation'              => 'appearance',
		'templates'               => 'appearance',
		'template-parts'          => 'appearance',
		'global-styles'           => 'appearance',
		'sidebars'                => 'appearance',
		'widgets'                 => 'appearance',
		'widget-types'            => 'appearance',
		'font-families'           => 'appearance',
		'font-collections'        => 'appearance',
		'types'                   => 'content',
		'statuses'                => 'content',
		'taxonomies'              => 'taxonomy',
		'search'                  => 'content',
		'blocks'                  => 'content',
		'block-types'             => 'content',
		'block-renderer'          => 'content',
		'block-patterns'          => 'content',
		'wp_pattern_category'     => 'taxonomy',
	);

	/**
	 * Tool definitions.
	 *
	 * @return array
	 */
	public static function tools() {
		$c      = __CLASS__;
		$route  = array(
			'type'        => 'string',
			'description' => 'REST route with ids filled in, without /wp-json, for example /wp/v2/pages/12 or /wc/v3/orders.',
		);
		$params = array(
			'type'        => 'object',
			'description' => 'Parameters by name.',
		);

		return array(
			'wp_api_find'   => array(
				'title'       => 'Find an API action',
				'description' => 'Finds REST API actions of WordPress, WooCommerce and other extensions by keyword (for example "menu", "shipping zones", "reports"). Use it when no dedicated tool fits. Pass route to get the parameters of one action.',
				'group'       => '*',
				'level'       => 'read',
				'input'       => array(
					'search' => array( 'type' => 'string' ),
					'route'  => array(
						'type'        => 'string',
						'description' => 'A route from the search results, to list its parameters.',
					),
				),
				'callback'    => array( $c, 'find' ),
			),
			'wp_api_read'   => array(
				'title'       => 'Read through the API',
				'description' => 'Runs a GET request on the site\'s REST API. Use _fields (comma separated) and per_page in params to keep replies small.',
				'group'       => '*',
				'level'       => 'read',
				'input'       => array(
					'route'  => $route,
					'params' => $params,
				),
				'required'    => array( 'route' ),
				'resolve'     => static function ( array $args ) {
					return self::classify( 'GET', $args );
				},
				'callback'    => static function ( array $args ) {
					return self::call( 'GET', $args );
				},
			),
			'wp_api_write'  => array(
				'title'       => 'Create or change through the API',
				'description' => 'Creates (POST) or updates (PUT) something through the site\'s REST API. Works for content, categories, comments, media, menus, products, coupons and orders. Users, settings, extensions, themes and templates cannot be changed. Look up the parameters with wp_api_find first. Refunds, order status and batch calls count as high-impact changes.',
				'group'       => '*',
				'level'       => 'write',
				'input'       => array(
					'method' => array(
						'type'    => 'string',
						'enum'    => array( 'POST', 'PUT', 'PATCH' ),
						'default' => 'POST',
					),
					'route'  => $route,
					'params' => $params,
				),
				'required'    => array( 'route' ),
				'resolve'     => static function ( array $args ) {
					return self::classify( self::write_method( $args ), $args );
				},
				'callback'    => static function ( array $args ) {
					return self::call( self::write_method( $args ), $args );
				},
			),
			'wp_api_delete' => array(
				'title'       => 'Delete through the API',
				'description' => 'Runs a DELETE request on the site\'s REST API. Many items go to the trash unless params has force=true.',
				'group'       => '*',
				'level'       => 'high',
				'input'       => array(
					'route'  => $route,
					'params' => $params,
				),
				'required'    => array( 'route' ),
				'resolve'     => static function ( array $args ) {
					return self::classify( 'DELETE', $args );
				},
				'callback'    => static function ( array $args ) {
					return self::call( 'DELETE', $args );
				},
			),
		);
	}

	/**
	 * The method of a write call. Anything unexpected becomes POST, so it can
	 * never turn into a DELETE.
	 *
	 * @param array $args Tool arguments.
	 * @return string
	 */
	private static function write_method( array $args ) {
		$method = isset( $args['method'] ) && is_string( $args['method'] ) ? $args['method'] : 'POST';
		return in_array( $method, array( 'PUT', 'PATCH' ), true ) ? $method : 'POST';
	}

	/**
	 * Cleans a route.
	 *
	 * @param mixed $route Route.
	 * @return string|WP_Error
	 */
	private static function clean_route( $route ) {
		$route = is_string( $route ) ? trim( $route ) : '';
		$route = preg_replace( '#^/?wp-json(?=/)#', '', $route );
		$route = '/' . trim( $route, '/' );
		if ( ! preg_match( '#^/[A-Za-z0-9_\-]+/[A-Za-z0-9_\-./:~]+$#D', $route ) || false !== strpos( $route, '..' ) ) {
			return new WP_Error( 'sitereins_bad_route', __( 'Send a route such as /wp/v2/pages/12, with no query string. Put parameters in params.', 'sitereins' ) );
		}
		return $route;
	}

	/**
	 * Routes no agent may call.
	 *
	 * @param string $path Lower-case route without the leading slash.
	 * @return bool
	 */
	private static function is_blocked( $path ) {
		// SiteReins itself, batches that would hide other routes, abilities
		// (they are separate tools), login secrets, and a route that ends the
		// request by sending a zip file.
		return (bool) preg_match( '#^(sitereins|batch|wp-abilities|wccom-site)(/|$)|application-passwords|^wp-block-editor/v1/export|^wp/v2/plugins/sitereins(/|$)#', $path );
	}

	/**
	 * Finds the area and level of a call.
	 *
	 * @param string $method HTTP method.
	 * @param array  $args   Tool arguments: route, params.
	 * @return array|WP_Error group and level.
	 */
	public static function classify( $method, array $args ) {
		$route = self::clean_route( isset( $args['route'] ) ? $args['route'] : '' );
		if ( is_wp_error( $route ) ) {
			return $route;
		}
		// WordPress matches routes without looking at case, so this must too.
		$path   = strtolower( ltrim( $route, '/' ) );
		$params = isset( $args['params'] ) && is_array( $args['params'] ) ? $args['params'] : array();
		if ( self::is_blocked( $path ) ) {
			return new WP_Error( 'sitereins_blocked_route', __( 'This route is not available to AI agents.', 'sitereins' ) );
		}

		$parts = explode( '/', $path );
		$group = self::area( $path, $parts );
		if ( 'GET' === $method ) {
			$level = 'read';
		} elseif ( ! self::is_content_write( $path, $group, $parts ) ) {
			return new WP_Error( 'sitereins_read_only_route', __( 'AI agents can only read this route. They can change content and store data, not extensions, themes, users or settings.', 'sitereins' ) );
		} elseif ( 'DELETE' === $method || 'batch' === end( $parts ) ) {
			$level = 'high';
		} else {
			$level = self::write_level( $path, $group, $params );
		}

		return array(
			'group' => $group,
			'level' => $level,
		);
	}

	/**
	 * The area a route belongs to.
	 *
	 * @param string $path  Lower-case path.
	 * @param array  $parts Path parts.
	 * @return string
	 */
	private static function area( $path, array $parts ) {
		// Some WooCommerce admin routes install extensions or change site options.
		if ( preg_match( '#^wc-admin/(.*/)?(plugins|themes)(/|$)#', $path ) ) {
			return 'extensions';
		}
		if ( preg_match( '#^wc-admin/options(/|$)#', $path ) ) {
			return 'settings';
		}
		if ( preg_match( '#^wc([/\-])#', $path ) ) {
			return 'woocommerce';
		}
		if ( 0 === strpos( $path, 'wp/v2/' ) ) {
			$base = $parts[2];
			if ( isset( self::CORE_AREAS[ $base ] ) ) {
				return self::CORE_AREAS[ $base ];
			}
			foreach ( get_taxonomies( array( 'show_in_rest' => true ), 'objects' ) as $tax ) {
				if ( strtolower( $tax->rest_base ? $tax->rest_base : $tax->name ) === $base ) {
					return preg_match( '/^(product_|pa_)/', $tax->name ) ? 'woocommerce' : 'taxonomy';
				}
			}
			$type = self::post_type_of( $base );
			if ( $type ) {
				return preg_match( '/^(product|shop_)/', $type ) ? 'woocommerce' : 'content';
			}
		}
		if ( 0 === strpos( $path, 'wp-site-health/' ) ) {
			return 'site';
		}
		if ( preg_match( '#^(oembed|wp-block-editor)/#', $path ) ) {
			return 'content';
		}
		return 'abilities';
	}

	/**
	 * Whether a route changes content or store data. Everything else, also
	 * any route not known here, cannot be changed by an agent.
	 *
	 * @param string $path  Lower-case path.
	 * @param string $group Area.
	 * @param array  $parts Path parts.
	 * @return bool
	 */
	private static function is_content_write( $path, $group, array $parts ) {
		if ( preg_match( '#^wc/v[123]/(products|coupons|orders)(/|$)#', $path ) ) {
			return true;
		}
		if ( 0 !== strpos( $path, 'wp/v2/' ) ) {
			return false;
		}
		if ( 'appearance' === $group ) {
			return in_array( $parts[2], array( 'menus', 'menu-items', 'navigation' ), true );
		}
		if ( ! in_array( $group, array( 'content', 'taxonomy', 'comments', 'media', 'woocommerce' ), true ) ) {
			return false;
		}
		$type = self::post_type_of( $parts[2] );
		return ! $type || Core::is_content_type( $type );
	}

	/**
	 * The post type behind a REST base.
	 *
	 * @param string $base Lower-case REST base.
	 * @return string Empty when there is none.
	 */
	private static function post_type_of( $base ) {
		foreach ( get_post_types( array( 'show_in_rest' => true ), 'objects' ) as $type ) {
			if ( strtolower( $type->rest_base ? $type->rest_base : $type->name ) === $base ) {
				return $type->name;
			}
		}
		return '';
	}

	/**
	 * The level of a create or update call.
	 *
	 * @param string $path   Lower-case path.
	 * @param string $group  Area.
	 * @param array  $params Parameters.
	 * @return string
	 */
	private static function write_level( $path, $group, array $params ) {
		if ( 'woocommerce' !== $group || 0 === strpos( $path, 'wp/v2/' ) || preg_match( '#^wc/v[123]/(products|coupons)(/|$)#', $path ) ) {
			return 'write';
		}
		if ( preg_match( '#^wc/v[123]/orders(/\d+(/notes)?)?$#', $path ) ) {
			$money = array_intersect( array( 'status', 'set_paid', 'transaction_id', 'date_paid' ), array_map( 'strtolower', array_map( 'strval', array_keys( $params ) ) ) );
			return $money ? 'high' : 'write';
		}
		return 'high';
	}

	/**
	 * Runs a call.
	 *
	 * @param string $method HTTP method.
	 * @param array  $args   Tool arguments: route, params.
	 * @return array|WP_Error
	 */
	private static function call( $method, array $args ) {
		$route = self::clean_route( $args['route'] );
		if ( is_wp_error( $route ) ) {
			return $route;
		}
		$place = self::classify( $method, $args );
		if ( is_wp_error( $place ) ) {
			return $place;
		}
		return self::dispatch( $method, $route, isset( $args['params'] ) ? (array) $args['params'] : array() );
	}

	/**
	 * Sends a request to the REST API inside this process, as the current user.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route.
	 * @param array  $params Parameters.
	 * @return array|WP_Error status, data and, for lists, total and total_pages.
	 */
	public static function dispatch( $method, $route, array $params = array() ) {
		$server = rest_get_server();

		// Body values win over ids in the route. Drop doubles, so a call always
		// changes the item its route names, which is what an admin approves.
		foreach ( array_keys( $server->get_routes() ) as $pattern ) {
			if ( preg_match( '@^' . $pattern . '$@i', $route, $found ) ) {
				foreach ( array_keys( $found ) as $name ) {
					if ( is_string( $name ) ) {
						unset( $params[ $name ] );
					}
				}
			}
		}

		$request = new \WP_REST_Request( $method, $route );
		if ( 'GET' === $method || 'DELETE' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $params ? $params : new \stdClass() ) );
		}

		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			$error = $response->as_error();
			$data  = $error->get_error_data();
			$text  = $error->get_error_message();
			if ( ! empty( $data['params'] ) ) {
				$text .= ' ' . wp_json_encode( $data['params'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			}
			return new WP_Error( $error->get_error_code(), $text );
		}
		if ( ! empty( $params['_fields'] ) ) {
			$request->set_param( '_fields', $params['_fields'] );
			$response = rest_filter_response_fields( $response, $server, $request );
		}

		$headers = $response->get_headers();
		$out     = array( 'status' => $response->get_status() );
		foreach ( array(
			'X-WP-Total'      => 'total',
			'X-WP-TotalPages' => 'total_pages',
		) as $header => $key ) {
			if ( isset( $headers[ $header ] ) ) {
				$out[ $key ] = (int) $headers[ $header ];
			}
		}
		$data        = json_decode( (string) wp_json_encode( $response->get_data() ), true );
		$out['data'] = self::hide_secrets( $data );

		if ( strlen( (string) wp_json_encode( $out ) ) > self::MAX_BYTES ) {
			if ( 'GET' === $method ) {
				return new WP_Error( 'sitereins_too_big', __( 'The reply is too long. Ask for less with _fields, per_page or a filter in params.', 'sitereins' ) );
			}
			$out['data'] = array( 'id' => isset( $data['id'] ) ? $data['id'] : null );
			$out['note'] = __( 'Done. The full reply was too long to include.', 'sitereins' );
		}
		return $out;
	}

	/**
	 * Hides secrets such as payment gateway keys.
	 *
	 * @param mixed $value Reply data.
	 * @return mixed
	 */
	private static function hide_secrets( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		// Settings come as { id: "secret_key", type: "password", value: "..." }.
		$id        = isset( $value['id'] ) && is_string( $value['id'] ) ? $value['id'] : '';
		$is_secret = ( isset( $value['type'] ) && 'password' === $value['type'] ) || preg_match( self::SECRET_KEYS, $id );
		foreach ( $value as $key => $item ) {
			$hide = ( is_string( $key ) && preg_match( self::SECRET_KEYS, $key ) ) || ( $is_secret && 'value' === $key );
			if ( $hide && is_scalar( $item ) && '' !== (string) $item && ! is_bool( $item ) ) {
				$value[ $key ] = '[hidden]';
			} else {
				$value[ $key ] = self::hide_secrets( $item );
			}
		}
		return $value;
	}

	/**
	 * Searches routes, or describes one.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function find( array $a ) {
		$agent  = Approvals::$current_agent;
		$wanted = isset( $a['route'] ) ? '/' . trim( $a['route'], "/ \n" ) : '';
		$words  = preg_split( '/[\s\/_\-]+/', strtolower( isset( $a['search'] ) ? $a['search'] : '' ), -1, PREG_SPLIT_NO_EMPTY );
		if ( '/' === $wanted ) {
			$wanted = '';
		}
		if ( ! $wanted && ! $words ) {
			return new WP_Error( 'sitereins_bad_args', __( 'Send search words or a route.', 'sitereins' ) );
		}

		$matches = array();
		foreach ( rest_get_server()->get_routes() as $pattern => $handlers ) {
			$readable = self::readable( $pattern );
			if ( $wanted ) {
				if ( $wanted !== $readable && $wanted !== $pattern && ! preg_match( '@^' . $pattern . '$@i', $wanted ) ) {
					continue;
				}
			} else {
				$text = strtolower( $readable );
				foreach ( $words as $word ) {
					// "categories" also finds "category", "reports" finds "report".
					if ( false === strpos( $text, $word ) && false === strpos( $text, preg_replace( '/(ies|y|s)$/', '', $word ) ) ) {
						continue 2;
					}
				}
			}

			$actions = array();
			foreach ( $handlers as $handler ) {
				foreach ( array_keys( array_filter( (array) $handler['methods'] ) ) as $method ) {
					if ( isset( $actions[ $method ] ) || ! in_array( $method, array( 'GET', 'POST', 'PUT', 'DELETE' ), true ) ) {
						continue;
					}
					$place = self::classify( $method, array( 'route' => preg_replace( '/\{[^}]*\}/', '1', $readable ) ) );
					if ( is_wp_error( $place ) || ! $agent || ! Agents::can_use( $agent, $place ) ) {
						continue;
					}
					$actions[ $method ] = $wanted ? $place + array( 'params' => self::describe_args( $handler ) ) : $place['level'];
				}
			}
			if ( $actions ) {
				$matches[] = array(
					'route'   => $readable,
					'actions' => $actions,
				);
			}
		}

		if ( ! $matches ) {
			return new WP_Error( 'sitereins_not_found', __( 'No API action that this connection may use matches. Try one shorter word.', 'sitereins' ) );
		}
		if ( $wanted ) {
			return array( 'actions' => array_slice( $matches, 0, 3 ) );
		}
		// The newest stable APIs first, then short routes.
		usort(
			$matches,
			static function ( $x, $y ) {
				$rank = static function ( $route ) {
					return ( preg_match( '#^/(wp/v2|wc/v3)/#', $route ) ? 0 : 1000 ) + strlen( $route );
				};
				return $rank( $x['route'] ) - $rank( $y['route'] );
			}
		);
		return array(
			'found'   => count( $matches ),
			'results' => array_slice( $matches, 0, 40 ),
			'next'    => 'Call wp_api_find with one route to see its parameters, then wp_api_read (GET), wp_api_write (POST, PUT) or wp_api_delete (DELETE).',
		);
	}

	/**
	 * Turns a route pattern into text: (?P<id>[\d]+) becomes {id}.
	 *
	 * @param string $pattern Pattern.
	 * @return string
	 */
	private static function readable( $pattern ) {
		return (string) preg_replace( '/(\((?:[^()]|(?1))*\))/', '{}', (string) preg_replace_callback(
			'/\(\?P<(\w+)>((?:[^()]|\((?2)\))*)\)/',
			static function ( $m ) {
				return '{' . $m[1] . '}';
			},
			$pattern
		) );
	}

	/**
	 * Short parameter list of a route handler.
	 *
	 * @param array $handler Handler.
	 * @return array
	 */
	private static function describe_args( array $handler ) {
		$out = array();
		foreach ( isset( $handler['args'] ) ? (array) $handler['args'] : array() as $name => $arg ) {
			$row = array();
			foreach ( array( 'type', 'enum', 'description', 'required' ) as $key ) {
				if ( ! empty( $arg[ $key ] ) ) {
					$row[ $key ] = $arg[ $key ];
				}
			}
			if ( isset( $arg['properties'] ) && is_array( $arg['properties'] ) ) {
				$row['fields'] = array_keys( $arg['properties'] );
			} elseif ( isset( $arg['items']['properties'] ) && is_array( $arg['items']['properties'] ) ) {
				$row['item_fields'] = array_keys( $arg['items']['properties'] );
			}
			$out[ $name ] = $row;
		}
		return $out;
	}
}
