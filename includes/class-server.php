<?php
/**
 * The MCP server: Streamable HTTP transport over the REST API.
 *
 * Stateless: every POST carries its own bearer token, so it works behind
 * caches, load balancers and with any MCP client.
 *
 * @package SiteReins
 */

namespace SiteReins;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * MCP endpoint.
 */
class Server {

	const PROTOCOL_VERSIONS = array( '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'rest_allowed_cors_headers', array( __CLASS__, 'cors_allowed' ) );
		add_filter( 'rest_exposed_cors_headers', array( __CLASS__, 'cors_exposed' ) );
		add_filter( 'rest_pre_serve_request', array( __CLASS__, 'serve_empty' ), 10, 4 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'challenge' ), 10, 3 );
	}

	/**
	 * Registers the endpoint.
	 */
	public static function routes() {
		register_rest_route(
			'sitereins/v1',
			'/mcp',
			array(
				'methods'             => array( 'GET', 'POST', 'DELETE' ),
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => array( __CLASS__, 'permission' ),
			)
		);
	}

	/**
	 * Lets a request in only with the valid token of an active agent. What the
	 * agent may do is checked for each tool call, see call_tool().
	 *
	 * WordPress also calls this to build the Allow header, so it must not
	 * change anything.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function permission( WP_REST_Request $request ) {
		if ( ! Plugin::setting( 'enabled' ) ) {
			return new WP_Error( 'sitereins_off', __( 'The MCP server is switched off on this site.', 'sitereins' ), array( 'status' => 503 ) );
		}
		if ( '' === self::token( $request ) ) {
			return new WP_Error( 'missing_token', __( 'Send a SiteReins access key as "Authorization: Bearer <key>".', 'sitereins' ), array( 'status' => 401 ) );
		}
		$agent = self::agent( $request );
		if ( ! $agent ) {
			return new WP_Error( 'invalid_token', __( 'The access key is wrong, expired or revoked.', 'sitereins' ), array( 'status' => 401 ) );
		}
		if ( ! get_userdata( $agent->user_id ) ) {
			return new WP_Error( 'sitereins_no_user', __( 'The user this agent acts as no longer exists.', 'sitereins' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * The agent a request's token belongs to.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return object|null
	 */
	private static function agent( WP_REST_Request $request ) {
		static $known = array();
		$token = self::token( $request );
		if ( ! array_key_exists( $token, $known ) ) {
			$known[ $token ] = Agents::find_by_token( $token );
		}
		return $known[ $token ];
	}

	/**
	 * Adds the header that tells MCP clients where to sign in to a 401 reply.
	 *
	 * @param mixed           $response Response.
	 * @param mixed           $server   REST server.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function challenge( $response, $server, $request ) {
		if ( $response instanceof WP_REST_Response && 401 === $response->get_status() && '/sitereins/v1/mcp' === strtolower( $request->get_route() ) ) {
			$value = 'Bearer resource_metadata="' . OAuth::resource_metadata_url() . '"';
			if ( '' !== self::token( $request ) ) {
				$value .= ', error="invalid_token"';
			}
			$response->header( 'WWW-Authenticate', $value );
			$response->header( 'Cache-Control', 'no-store' );
		}
		return $response;
	}

	/**
	 * Lets browser-based MCP clients send the headers they need.
	 *
	 * @param array $headers Headers.
	 * @return array
	 */
	public static function cors_allowed( $headers ) {
		return array_merge( (array) $headers, array( 'Mcp-Session-Id', 'Mcp-Protocol-Version', 'X-SiteReins-Key', 'Last-Event-ID' ) );
	}

	/**
	 * Lets browser-based MCP clients read the auth challenge.
	 *
	 * @param array $headers Headers.
	 * @return array
	 */
	public static function cors_exposed( $headers ) {
		return array_merge( (array) $headers, array( 'Mcp-Session-Id', 'WWW-Authenticate' ) );
	}

	/**
	 * Sends 202 responses with an empty body, as MCP expects.
	 *
	 * @param bool             $served  Whether served.
	 * @param WP_REST_Response $result  Result.
	 * @param WP_REST_Request  $request Request.
	 * @return bool
	 */
	public static function serve_empty( $served, $result, $request ) {
		if ( '/sitereins/v1/mcp' === $request->get_route() && $result instanceof WP_REST_Response && 202 === $result->get_status() ) {
			return true;
		}
		return $served;
	}

	/**
	 * Reads the token from Authorization or X-SiteReins-Key.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	public static function token( WP_REST_Request $request ) {
		$header = (string) $request->get_header( 'authorization' );
		if ( '' === $header ) {
			foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $key ) {
				if ( ! empty( $_SERVER[ $key ] ) ) {
					$header = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
					break;
				}
			}
		}
		if ( preg_match( '/^\s*Bearer\s+(\S+)\s*$/i', $header, $m ) ) {
			return $m[1];
		}
		return trim( (string) $request->get_header( 'x_sitereins_key' ) );
	}

	/**
	 * JSON response helper.
	 *
	 * @param mixed $data    Body.
	 * @param int   $status  HTTP status.
	 * @param array $headers Headers.
	 * @return WP_REST_Response
	 */
	private static function respond( $data, $status = 200, array $headers = array() ) {
		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store' );
		foreach ( $headers as $name => $value ) {
			$response->header( $name, $value );
		}
		return $response;
	}

	/**
	 * Handles one HTTP request. permission() has already checked the token.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle( WP_REST_Request $request ) {
		if ( 'POST' !== $request->get_method() ) {
			// No server-initiated stream and no sessions: GET and DELETE are not offered.
			return self::respond( array( 'error' => 'method_not_allowed' ), 405, array( 'Allow' => 'POST' ) );
		}
		$agent = self::agent( $request );
		if ( ! Agents::within_rate_limit( $agent ) ) {
			return self::respond( self::error( null, -32002, __( 'Too many requests. Wait a minute and try again.', 'sitereins' ) ), 429, array( 'Retry-After' => '60' ) );
		}

		wp_set_current_user( $agent->user_id );
		Approvals::$current_agent = $agent;
		Agents::touch( $agent );

		$body = json_decode( $request->get_body(), true );
		if ( null === $body || ! is_array( $body ) ) {
			return self::respond( self::error( null, -32700, 'Parse error' ), 400 );
		}

		$is_batch = array_keys( $body ) === range( 0, count( $body ) - 1 ) && count( $body ) > 0;
		if ( $is_batch ) {
			$out = array();
			foreach ( $body as $message ) {
				$reply = self::dispatch( $agent, $message, $request );
				if ( null !== $reply ) {
					$out[] = $reply;
				}
			}
			return $out ? self::respond( $out ) : self::respond( null, 202 );
		}

		$reply = self::dispatch( $agent, $body, $request );
		return null === $reply ? self::respond( null, 202 ) : self::respond( $reply );
	}

	/**
	 * JSON-RPC error object.
	 *
	 * @param mixed  $id      Request id.
	 * @param int    $code    Code.
	 * @param string $message Message.
	 * @return array
	 */
	private static function error( $id, $code, $message ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => $code,
				'message' => $message,
			),
		);
	}

	/**
	 * JSON-RPC result object.
	 *
	 * @param mixed $id     Request id.
	 * @param mixed $result Result.
	 * @return array
	 */
	private static function result( $id, $result ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	/**
	 * Handles one JSON-RPC message.
	 *
	 * @param object          $agent   Agent.
	 * @param mixed           $message Message.
	 * @param WP_REST_Request $request HTTP request.
	 * @return array|null Reply, or null for notifications and responses.
	 */
	private static function dispatch( $agent, $message, WP_REST_Request $request ) {
		if ( ! is_array( $message ) || ! isset( $message['jsonrpc'] ) || '2.0' !== $message['jsonrpc'] ) {
			return self::error( null, -32600, 'Invalid Request' );
		}
		if ( ! isset( $message['method'] ) ) {
			return null; // A response from the client: nothing to do.
		}
		$has_id = array_key_exists( 'id', $message );
		$id     = $has_id ? $message['id'] : null;
		$params = isset( $message['params'] ) && is_array( $message['params'] ) ? $message['params'] : array();
		$method = (string) $message['method'];

		if ( ! $has_id ) {
			return null; // Notifications (initialized, cancelled, progress) need no reply.
		}

		switch ( $method ) {
			case 'initialize':
				return self::result( $id, self::initialize( $agent, $params ) );
			case 'ping':
				return self::result( $id, new \stdClass() );
			case 'tools/list':
				$tools = array_values( array_map( array( 'SiteReins\\Tools', 'describe' ), Tools::for_agent( $agent ) ) );
				return self::result( $id, array( 'tools' => $tools ) );
			case 'tools/call':
				return self::call_tool( $agent, $id, $params );
			case 'resources/list':
				return self::result( $id, array( 'resources' => Resources::all() ) );
			case 'resources/templates/list':
				return self::result( $id, array( 'resourceTemplates' => Resources::templates() ) );
			case 'resources/read':
				$read = Resources::read( isset( $params['uri'] ) ? (string) $params['uri'] : '', $agent );
				if ( is_wp_error( $read ) ) {
					return self::error( $id, -32002, $read->get_error_message() );
				}
				return self::result( $id, array( 'contents' => $read ) );
			case 'prompts/list':
				return self::result( $id, array( 'prompts' => Resources::prompts() ) );
			case 'prompts/get':
				$prompt = Resources::get_prompt( isset( $params['name'] ) ? (string) $params['name'] : '', isset( $params['arguments'] ) ? (array) $params['arguments'] : array() );
				if ( is_wp_error( $prompt ) ) {
					return self::error( $id, -32602, $prompt->get_error_message() );
				}
				return self::result( $id, $prompt );
			case 'logging/setLevel':
				return self::result( $id, new \stdClass() );
			case 'completion/complete':
				return self::result(
					$id,
					array(
						'completion' => array(
							'values'  => array(),
							'hasMore' => false,
						),
					)
				);
		}
		return self::error( $id, -32601, 'Method not found: ' . $method );
	}

	/**
	 * The initialize reply.
	 *
	 * @param object $agent  Agent.
	 * @param array  $params Params.
	 * @return array
	 */
	private static function initialize( $agent, array $params ) {
		$asked   = isset( $params['protocolVersion'] ) ? (string) $params['protocolVersion'] : '';
		$version = in_array( $asked, self::PROTOCOL_VERSIONS, true ) ? $asked : self::PROTOCOL_VERSIONS[0];
		$client  = isset( $params['clientInfo']['name'] ) ? sanitize_text_field( $params['clientInfo']['name'] ) : 'unknown';
		Log::add( $agent, 'initialize', 'connect', $client . ' (' . $version . ')' );

		$user = wp_get_current_user();
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$instructions = sprintf(
			/* translators: 1: site name, 2: site URL, 3: user login. */
			__( 'You are connected to the WordPress site "%1$s" (%2$s) through SiteReins. Every action runs as the user "%3$s" and is logged. Call get_site_info first. Some changes need a site admin\'s approval: when a tool says a request was queued, tell the user, and check it later with sitereins_request_status. Create posts and products as drafts unless the user asks to publish. Prefer the dedicated tools; for anything they do not cover, use wp_api_find and the other wp_api tools. You cannot install, update, activate or remove extensions and themes, manage users or change critical settings: tell the user to do that in wp-admin.', 'sitereins' ),
			$site,
			home_url( '/' ),
			$user->user_login
		);
		/**
		 * Filters the instructions sent to AI agents when they connect.
		 *
		 * @param string $instructions Instructions.
		 * @param object $agent        The agent.
		 */
		$instructions = apply_filters( 'sitereins_instructions', $instructions, $agent );

		return array(
			'protocolVersion' => $version,
			'capabilities'    => array(
				'tools'     => array( 'listChanged' => false ),
				'resources' => array(
					'subscribe'   => false,
					'listChanged' => false,
				),
				'prompts'   => array( 'listChanged' => false ),
				'logging'   => new \stdClass(),
			),
			'serverInfo'      => array(
				'name'    => 'sitereins',
				'title'   => $site . ' (SiteReins)',
				'version' => SITEREINS_VERSION,
			),
			'instructions'    => $instructions,
		);
	}

	/**
	 * Handles tools/call.
	 *
	 * @param object $agent  Agent.
	 * @param mixed  $id     Request id.
	 * @param array  $params Params.
	 * @return array
	 */
	private static function call_tool( $agent, $id, array $params ) {
		$name  = isset( $params['name'] ) ? (string) $params['name'] : '';
		$args  = isset( $params['arguments'] ) ? $params['arguments'] : array();
		$tools = Tools::enabled();

		if ( ! isset( $tools[ $name ] ) ) {
			return self::error( $id, -32602, 'Unknown tool: ' . $name );
		}
		$tool = Tools::resolve( $tools[ $name ], $args );
		if ( is_wp_error( $tool ) ) {
			Log::add( $agent, $name, 'denied', $tool->get_error_message(), $args );
			return self::result( $id, self::tool_text( $tool->get_error_message(), true ) );
		}

		if ( ! Agents::can_use( $agent, $tool ) ) {
			Log::add( $agent, $name, 'denied', __( 'Not allowed for this agent', 'sitereins' ), $args );
			return self::result( $id, self::tool_text( __( 'This connection is not allowed to use this tool. A site admin can change its permissions in SiteReins.', 'sitereins' ), true ) );
		}

		if ( Agents::needs_approval( $agent, $tool ) ) {
			if ( ! is_array( $args ) ) {
				$args = array();
			}
			// Do not bother an admin with a call that cannot work.
			$ready = empty( $tool['check'] ) ? true : call_user_func( $tool['check'], $args );
			if ( is_wp_error( $ready ) ) {
				Log::add( $agent, $name, 'error', $ready->get_error_message(), $args );
				return self::result( $id, self::tool_text( $ready->get_error_message(), true ) );
			}
			$request_id = Approvals::queue( $agent, $tool, $args );
			/* translators: %d: request id. */
			Log::add( $agent, $name, 'pending', sprintf( __( 'Queued as request #%d', 'sitereins' ), $request_id ), $args );
			$text = sprintf(
				/* translators: %1$d: request id. */
				__( 'This action needs a site admin\'s approval, so it has not run yet. It is queued as request %1$d. Tell the user it is waiting for approval in WordPress (SiteReins > Approvals), then check the outcome later with sitereins_request_status and id %1$d.', 'sitereins' ),
				$request_id
			);
			return self::result( $id, self::tool_text( $text, false ) );
		}

		$start  = microtime( true );
		$result = Tools::run( $tool, $args );
		$ms     = (int) ( ( microtime( true ) - $start ) * 1000 );

		if ( is_wp_error( $result ) ) {
			Log::add( $agent, $name, 'error', $result->get_error_message(), $args, $ms );
			return self::result( $id, self::tool_text( $result->get_error_message(), true ) );
		}
		if ( 'sitereins_request_status' !== $name ) {
			Log::add( $agent, $name, 'ok', '', $args, $ms );
		}
		return self::result( $id, self::tool_text( wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), false ) );
	}

	/**
	 * A tool result with one text block.
	 *
	 * @param string $text     Text.
	 * @param bool   $is_error Whether it is an error.
	 * @return array
	 */
	private static function tool_text( $text, $is_error ) {
		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => (string) $text,
				),
			),
			'isError' => (bool) $is_error,
		);
	}
}
