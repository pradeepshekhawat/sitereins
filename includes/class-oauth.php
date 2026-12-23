<?php
/**
 * OAuth 2.1 for MCP clients that connect through a browser sign-in
 * (claude.ai and Claude Desktop connectors, ChatGPT, and others).
 *
 * Implements protected resource metadata (RFC 9728), authorization server
 * metadata (RFC 8414), dynamic client registration (RFC 7591), the
 * authorization code grant with PKCE S256, and rotating refresh tokens.
 * Signing in and consenting happens in wp-admin, so only a logged-in
 * admin can grant access.
 *
 * @package SiteReins
 */

namespace SiteReins;

use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * OAuth server.
 */
class OAuth {

	const CLIENTS_OPTION = 'sitereins_oauth_clients';
	const MAX_CLIENTS    = 200;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'well_known' ), 0 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_action_sitereins_authorize', array( __CLASS__, 'authorize' ) );
	}

	/**
	 * Whether OAuth sign-in is on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) Plugin::setting( 'oauth' );
	}

	/**
	 * The issuer identifier.
	 *
	 * @return string
	 */
	public static function issuer() {
		return untrailingslashit( home_url() );
	}

	/**
	 * Protected resource metadata URL.
	 *
	 * @return string
	 */
	public static function resource_metadata_url() {
		return rest_url( 'sitereins/v1/oauth-protected-resource' );
	}

	/**
	 * Capability needed to connect an agent through OAuth.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters the capability a user needs to connect an AI app with OAuth.
		 * Agents act as the user who approves them.
		 *
		 * @param string $capability Default manage_options.
		 */
		return (string) apply_filters( 'sitereins_connect_capability', 'manage_options' );
	}

	/**
	 * Protected resource metadata.
	 *
	 * @return array
	 */
	public static function resource_metadata() {
		return array(
			'resource'                 => Plugin::endpoint(),
			'authorization_servers'    => array( self::issuer() ),
			'bearer_methods_supported' => array( 'header' ),
			'scopes_supported'         => array( 'mcp' ),
			'resource_name'            => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
	}

	/**
	 * Authorization server metadata.
	 *
	 * @return array
	 */
	public static function server_metadata() {
		return array(
			'issuer'                                => self::issuer(),
			'authorization_endpoint'                => admin_url( 'admin.php?action=sitereins_authorize' ),
			'token_endpoint'                        => rest_url( 'sitereins/v1/oauth/token' ),
			'registration_endpoint'                 => rest_url( 'sitereins/v1/oauth/register' ),
			'response_types_supported'              => array( 'code' ),
			'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
			'code_challenge_methods_supported'      => array( 'S256' ),
			'token_endpoint_auth_methods_supported' => array( 'none' ),
			'scopes_supported'                      => array( 'mcp' ),
			'authorization_response_iss_parameter_supported' => true,
			'client_id_metadata_document_supported' => false,
		);
	}

	/**
	 * Serves /.well-known documents when the request reaches WordPress.
	 */
	public static function well_known() {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$uri  = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		if ( false === strpos( $path, '/.well-known/' ) ) {
			return;
		}
		if ( false !== strpos( $path, '/.well-known/oauth-protected-resource' ) ) {
			$data = self::resource_metadata();
		} elseif ( self::enabled() && ( false !== strpos( $path, '/.well-known/oauth-authorization-server' ) || false !== strpos( $path, '/.well-known/openid-configuration' ) ) ) {
			$data = self::server_metadata();
		} else {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'get';
		status_header( 'options' === $method ? 204 : 200 );
		header( 'Access-Control-Allow-Origin: *' );
		header( 'Access-Control-Allow-Methods: GET, OPTIONS' );
		header( 'Access-Control-Allow-Headers: Content-Type, Mcp-Protocol-Version' );
		header( 'Cache-Control: public, max-age=300' );
		if ( 'options' !== $method ) {
			header( 'Content-Type: application/json; charset=utf-8' );
			echo wp_json_encode( $data, JSON_UNESCAPED_SLASHES );
		}
		exit;
	}

	/**
	 * REST routes.
	 */
	public static function routes() {
		$open = '__return_true'; // Public OAuth endpoints: they authenticate with codes and tokens, not cookies.

		register_rest_route(
			'sitereins/v1',
			'/oauth-protected-resource',
			array(
				'methods'             => 'GET',
				'callback'            => static function () {
					return new WP_REST_Response( self::resource_metadata() );
				},
				'permission_callback' => $open,
			)
		);
		register_rest_route(
			'sitereins/v1',
			'/oauth/metadata',
			array(
				'methods'             => 'GET',
				'callback'            => static function () {
					return new WP_REST_Response( self::server_metadata() );
				},
				'permission_callback' => $open,
			)
		);
		register_rest_route(
			'sitereins/v1',
			'/oauth/register',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'register_client' ),
				'permission_callback' => $open,
			)
		);
		register_rest_route(
			'sitereins/v1',
			'/oauth/token',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'token' ),
				'permission_callback' => $open,
			)
		);
	}

	/**
	 * OAuth error response.
	 *
	 * @param string $code        Error code.
	 * @param string $description Description.
	 * @param int    $status      HTTP status.
	 * @return WP_REST_Response
	 */
	private static function oauth_error( $code, $description, $status = 400 ) {
		$response = new WP_REST_Response(
			array(
				'error'             => $code,
				'error_description' => $description,
			),
			$status
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Whether a redirect URI is acceptable.
	 *
	 * @param string $uri URI.
	 * @return bool
	 */
	private static function valid_redirect_uri( $uri ) {
		if ( ! is_string( $uri ) || strlen( $uri ) > 2000 || preg_match( '/\s/', $uri ) || false !== strpos( $uri, '#' ) ) {
			return false;
		}
		$parts  = wp_parse_url( $uri );
		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';
		if ( '' === $scheme || in_array( $scheme, array( 'javascript', 'data', 'vbscript', 'file' ), true ) ) {
			return false;
		}
		if ( 'https' === $scheme ) {
			return ! empty( $parts['host'] );
		}
		if ( 'http' === $scheme ) {
			$host = isset( $parts['host'] ) ? strtolower( trim( $parts['host'], '[]' ) ) : '';
			return in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true );
		}
		// Private-use schemes of desktop apps: reverse-domain ones (RFC 8252)
		// such as com.example.app:/, and a known list such as cursor://.
		if ( ! preg_match( '/^[a-z][a-z0-9+.\-]*$/', $scheme ) ) {
			return false;
		}
		if ( false !== strpos( $scheme, '.' ) ) {
			return true;
		}
		/**
		 * Filters the app URL schemes OAuth may return to.
		 *
		 * @param array $schemes Schemes.
		 */
		$schemes = (array) apply_filters( 'sitereins_allowed_redirect_schemes', array( 'cursor', 'vscode', 'vscode-insiders', 'windsurf', 'claude', 'zed' ) );
		return in_array( $scheme, $schemes, true );
	}

	/**
	 * Sanitizes a redirect URI for storage and comparison.
	 *
	 * @param mixed $uri     URI.
	 * @param array $schemes Schemes to keep.
	 * @return string
	 */
	private static function clean_redirect_uri( $uri, array $schemes ) {
		return is_string( $uri ) ? sanitize_url( $uri, $schemes ) : '';
	}

	/**
	 * The scheme of a URI.
	 *
	 * @param string $uri URI.
	 * @return string
	 */
	private static function scheme( $uri ) {
		return strtolower( (string) wp_parse_url( $uri, PHP_URL_SCHEME ) );
	}

	/**
	 * All registered clients.
	 *
	 * @return array
	 */
	public static function clients() {
		return (array) get_option( self::CLIENTS_OPTION, array() );
	}

	/**
	 * One client.
	 *
	 * @param string $client_id Client id.
	 * @return array|null
	 */
	public static function client( $client_id ) {
		$clients = self::clients();
		return isset( $clients[ $client_id ] ) ? $clients[ $client_id ] : null;
	}

	/**
	 * Dynamic client registration (RFC 7591).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function register_client( WP_REST_Request $request ) {
		if ( ! self::enabled() ) {
			return self::oauth_error( 'access_denied', __( 'OAuth sign-in is switched off on this site.', 'sitereins' ), 403 );
		}
		$ip_key = 'sitereins_reg_' . md5( Plugin::ip() );
		$count  = (int) get_transient( $ip_key );
		if ( $count >= 20 ) {
			return self::oauth_error( 'temporarily_unavailable', __( 'Too many registrations. Try again later.', 'sitereins' ), 429 );
		}
		set_transient( $ip_key, $count + 1, HOUR_IN_SECONDS );

		$body = json_decode( $request->get_body(), true );
		if ( ! is_array( $body ) ) {
			$body = $request->get_params();
		}
		$uris = isset( $body['redirect_uris'] ) ? (array) $body['redirect_uris'] : array();
		if ( ! $uris || count( $uris ) > 10 ) {
			return self::oauth_error( 'invalid_redirect_uri', __( 'Send between 1 and 10 redirect_uris.', 'sitereins' ) );
		}
		foreach ( $uris as $uri ) {
			// Redirect URIs are compared exactly, so one that sanitizing would change is refused.
			if ( ! self::valid_redirect_uri( $uri ) || self::clean_redirect_uri( $uri, array( self::scheme( $uri ) ) ) !== $uri ) {
				return self::oauth_error( 'invalid_redirect_uri', __( 'Redirect URIs must use https, a loopback http address or an app scheme.', 'sitereins' ) );
			}
		}
		$name = isset( $body['client_name'] ) ? mb_substr( sanitize_text_field( (string) $body['client_name'] ), 0, 100 ) : '';
		if ( '' === $name ) {
			$name = __( 'AI app', 'sitereins' );
		}

		$client_id = 'agc_' . bin2hex( random_bytes( 16 ) );
		$clients   = self::clients();
		if ( count( $clients ) >= self::MAX_CLIENTS ) {
			uasort(
				$clients,
				static function ( $a, $b ) {
					return $a['last_used'] <=> $b['last_used'];
				}
			);
			$clients = array_slice( $clients, count( $clients ) - self::MAX_CLIENTS + 1, null, true );
		}
		$clients[ $client_id ] = array(
			'name'          => $name,
			'redirect_uris' => array_values( array_map( 'strval', $uris ) ),
			'created'       => time(),
			'last_used'     => time(),
		);
		update_option( self::CLIENTS_OPTION, $clients, false );

		$response = new WP_REST_Response(
			array(
				'client_id'                  => $client_id,
				'client_id_issued_at'        => time(),
				'client_name'                => $name,
				'redirect_uris'              => $clients[ $client_id ]['redirect_uris'],
				'grant_types'                => array( 'authorization_code', 'refresh_token' ),
				'response_types'             => array( 'code' ),
				'token_endpoint_auth_method' => 'none',
			),
			201
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Adds query args to a redirect URI, keeping custom schemes intact.
	 *
	 * @param string $uri  URI.
	 * @param array  $args Args.
	 * @return string
	 */
	private static function with_args( $uri, array $args ) {
		$args = array_filter(
			$args,
			static function ( $v ) {
				return null !== $v && '' !== $v;
			}
		);
		return $uri . ( false === strpos( $uri, '?' ) ? '?' : '&' ) . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Sends the browser back to the client.
	 *
	 * @param string $uri URI.
	 */
	private static function redirect_to_client( $uri ) {
		// The URI was checked against the client's registered redirect_uris, and
		// may be another host or an app scheme, so wp_safe_redirect() cannot be used.
		wp_redirect( $uri ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * The authorization endpoint: a consent screen inside wp-admin.
	 * WordPress has already made sure the visitor is logged in.
	 */
	public static function authorize() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- OAuth parameters arrive by GET from the client; the decision POST is nonce-checked below.
		$p = array();
		foreach ( array( 'response_type', 'client_id', 'state', 'code_challenge', 'code_challenge_method', 'scope', 'resource' ) as $key ) {
			$p[ $key ] = isset( $_REQUEST[ $key ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) ) : '';
		}
		// Only the schemes this client registered survive. The result must then
		// equal one of its registered URIs, which is checked below.
		$client            = self::client( $p['client_id'] );
		$schemes           = $client ? array_map( array( __CLASS__, 'scheme' ), $client['redirect_uris'] ) : array( 'https' );
		$p['redirect_uri'] = isset( $_REQUEST['redirect_uri'] ) ? sanitize_url( wp_unslash( $_REQUEST['redirect_uri'] ), $schemes ) : '';
		// phpcs:enable

		if ( ! self::enabled() ) {
			self::error_page( __( 'OAuth sign-in is switched off on this site. An admin can turn it on in SiteReins > Settings.', 'sitereins' ) );
		}
		if ( ! $client ) {
			self::error_page( __( 'This app is not registered with the site. Remove the connection in your AI app and add it again.', 'sitereins' ) );
		}
		if ( '' === $p['redirect_uri'] && 1 === count( $client['redirect_uris'] ) ) {
			$p['redirect_uri'] = $client['redirect_uris'][0];
		}
		if ( ! in_array( $p['redirect_uri'], $client['redirect_uris'], true ) ) {
			self::error_page( __( 'The app sent a return address it did not register. For your safety the connection was stopped.', 'sitereins' ) );
		}
		$back = array(
			'state' => $p['state'],
			'iss'   => self::issuer(),
		);
		if ( 'code' !== $p['response_type'] ) {
			self::redirect_to_client( self::with_args( $p['redirect_uri'], array_merge( $back, array( 'error' => 'unsupported_response_type' ) ) ) );
		}
		if ( '' === $p['code_challenge'] || 'S256' !== $p['code_challenge_method'] ) {
			self::redirect_to_client(
				self::with_args(
					$p['redirect_uri'],
					array_merge(
						$back,
						array(
							'error'             => 'invalid_request',
							'error_description' => 'PKCE with S256 is required',
						)
					)
				)
			);
		}
		if ( ! current_user_can( self::capability() ) ) {
			self::error_page( __( 'Your account cannot connect AI apps to this site. Ask a site administrator.', 'sitereins' ) );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'get';
		if ( 'post' === $method ) {
			check_admin_referer( 'sitereins_authorize_' . $p['client_id'] );
			if ( empty( $_POST['allow'] ) ) {
				self::redirect_to_client( self::with_args( $p['redirect_uri'], array_merge( $back, array( 'error' => 'access_denied' ) ) ) );
			}
			$presets  = Agents::presets();
			$preset   = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : 'read';
			$preset   = isset( $presets[ $preset ] ) ? $preset : 'read';
			$approval = isset( $_POST['approval'] ) ? sanitize_key( wp_unslash( $_POST['approval'] ) ) : 'high';
			$name     = isset( $_POST['agent_name'] ) ? sanitize_text_field( wp_unslash( $_POST['agent_name'] ) ) : $client['name'];

			// The agent is created only when the app redeems the code, so an
			// abandoned sign-in leaves nothing behind.
			$code = Agents::make_token( 'srcode_' );
			set_transient(
				'sitereins_code_' . Agents::hash( $code ),
				array(
					'agent'          => array(
						'name'        => '' !== $name ? $name : $client['name'],
						'type'        => 'oauth',
						'user_id'     => get_current_user_id(),
						'access'      => $presets[ $preset ]['access'],
						'approval'    => $approval,
						'client_id'   => $p['client_id'],
					),
					'client_id'      => $p['client_id'],
					'redirect_uri'   => $p['redirect_uri'],
					'code_challenge' => $p['code_challenge'],
				),
				10 * MINUTE_IN_SECONDS
			);
			self::redirect_to_client( self::with_args( $p['redirect_uri'], array_merge( array( 'code' => $code ), $back ) ) );
		}

		self::consent_page( $p, $client );
	}

	/**
	 * Prints the consent screen.
	 *
	 * @param array $p      OAuth params.
	 * @param array $client Client.
	 */
	private static function consent_page( array $p, array $client ) {
		$host = wp_parse_url( $p['redirect_uri'], PHP_URL_HOST );
		if ( ! $host ) {
			$host = wp_parse_url( $p['redirect_uri'], PHP_URL_SCHEME ) . '://';
		}
		$user = wp_get_current_user();
		self::page_start( __( 'Connect an AI app', 'sitereins' ) );
		?>
		<h1><?php esc_html_e( 'Connect an AI app', 'sitereins' ); ?></h1>
		<p class="sitereins-lead">
			<?php
			printf(
				/* translators: 1: app name, 2: site name. */
				esc_html__( '%1$s wants to connect to %2$s.', 'sitereins' ),
				'<strong>' . esc_html( $client['name'] ) . '</strong>',
				'<strong>' . esc_html( get_bloginfo( 'name' ) ) . '</strong>'
			);
			?>
		</p>
		<p>
			<?php
			printf(
				/* translators: 1: user login, 2: host the browser returns to. */
				esc_html__( 'It will act as you (%1$s), only within the permissions you pick, and every action is logged. After you allow it, your browser returns to %2$s.', 'sitereins' ),
				'<strong>' . esc_html( $user->user_login ) . '</strong>',
				'<code>' . esc_html( $host ) . '</code>'
			);
			?>
		</p>
		<form method="post">
			<?php wp_nonce_field( 'sitereins_authorize_' . $p['client_id'] ); ?>
			<?php foreach ( $p as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
			<p>
				<label for="sitereins-name"><strong><?php esc_html_e( 'Name for this connection', 'sitereins' ); ?></strong></label><br>
				<input type="text" id="sitereins-name" name="agent_name" class="regular-text" value="<?php echo esc_attr( $client['name'] ); ?>" maxlength="100">
			</p>
			<fieldset>
				<legend><strong><?php esc_html_e( 'What may it do?', 'sitereins' ); ?></strong></legend>
				<?php foreach ( Agents::presets() as $key => $preset ) : ?>
					<label class="sitereins-choice"><input type="radio" name="preset" value="<?php echo esc_attr( $key ); ?>" <?php checked( 'read', $key ); ?>> <?php echo esc_html( $preset['label'] ); ?></label>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'You can fine-tune this later in SiteReins > Agents.', 'sitereins' ); ?></p>
			</fieldset>
			<fieldset>
				<legend><strong><?php esc_html_e( 'When should it ask you first?', 'sitereins' ); ?></strong></legend>
				<?php foreach ( Agents::approval_modes() as $key => $label ) : ?>
					<label class="sitereins-choice"><input type="radio" name="approval" value="<?php echo esc_attr( $key ); ?>" <?php checked( 'high', $key ); ?>> <?php echo esc_html( $label ); ?></label>
				<?php endforeach; ?>
			</fieldset>
			<p class="sitereins-actions">
				<button type="submit" name="allow" value="1" class="button button-primary button-hero"><?php esc_html_e( 'Allow', 'sitereins' ); ?></button>
				<button type="submit" name="deny" value="1" class="button button-hero"><?php esc_html_e( 'Deny', 'sitereins' ); ?></button>
			</p>
		</form>
		<?php
		self::page_end();
	}

	/**
	 * Prints an error page and stops.
	 *
	 * @param string $message Message.
	 */
	private static function error_page( $message ) {
		self::page_start( __( 'Connection stopped', 'sitereins' ) );
		echo '<h1>' . esc_html__( 'Connection stopped', 'sitereins' ) . '</h1><p>' . esc_html( $message ) . '</p>';
		self::page_end();
	}

	/**
	 * Opens a standalone page.
	 *
	 * @param string $title Title.
	 */
	private static function page_start( $title ) {
		nocache_headers();
		header( 'X-Frame-Options: DENY' );
		wp_enqueue_style( 'sitereins-authorize', SITEREINS_URL . 'assets/authorize.css', array( 'common', 'buttons', 'forms' ), SITEREINS_VERSION );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<meta name="robots" content="noindex, nofollow">
			<title><?php echo esc_html( $title ); ?></title>
			<?php wp_print_styles( array( 'sitereins-authorize' ) ); ?>
		</head>
		<body class="wp-core-ui sitereins-authorize">
		<main class="sitereins-card">
		<?php
	}

	/**
	 * Closes a standalone page and stops.
	 */
	private static function page_end() {
		echo '</main></body></html>';
		exit;
	}

	/**
	 * The token endpoint.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function token( WP_REST_Request $request ) {
		if ( ! self::enabled() ) {
			return self::oauth_error( 'access_denied', __( 'OAuth sign-in is switched off on this site.', 'sitereins' ), 403 );
		}
		$grant     = (string) $request->get_param( 'grant_type' );
		$client_id = (string) $request->get_param( 'client_id' );

		if ( 'authorization_code' === $grant ) {
			$code = (string) $request->get_param( 'code' );
			$key  = 'sitereins_code_' . Agents::hash( $code );
			$data = $code ? get_transient( $key ) : false;
			delete_transient( $key );
			if ( ! is_array( $data ) ) {
				return self::oauth_error( 'invalid_grant', __( 'The code is wrong, used or expired.', 'sitereins' ) );
			}
			if ( '' !== $client_id && ! hash_equals( $data['client_id'], $client_id ) ) {
				return self::oauth_error( 'invalid_grant', __( 'The code belongs to another client.', 'sitereins' ) );
			}
			$redirect = (string) $request->get_param( 'redirect_uri' );
			if ( '' !== $redirect && $redirect !== $data['redirect_uri'] ) {
				return self::oauth_error( 'invalid_grant', __( 'redirect_uri does not match.', 'sitereins' ) );
			}
			$verifier  = (string) $request->get_param( 'code_verifier' );
			$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE needs base64url.
			if ( strlen( $verifier ) < 43 || ! hash_equals( $data['code_challenge'], $challenge ) ) {
				return self::oauth_error( 'invalid_grant', __( 'PKCE verification failed.', 'sitereins' ) );
			}
			if ( ! get_userdata( $data['agent']['user_id'] ) ) {
				return self::oauth_error( 'invalid_grant', __( 'The approving user no longer exists.', 'sitereins' ) );
			}
			$agent = Agents::get( Agents::create( $data['agent'] ) );
			Log::add( $agent, 'oauth_consent', 'connect', __( 'Connected through OAuth sign-in', 'sitereins' ) );
		} elseif ( 'refresh_token' === $grant ) {
			$agent = Agents::find_by_refresh( (string) $request->get_param( 'refresh_token' ) );
			if ( ! $agent || ( '' !== $client_id && ! hash_equals( $agent->client_id, $client_id ) ) ) {
				return self::oauth_error( 'invalid_grant', __( 'The refresh token is wrong, expired or revoked.', 'sitereins' ) );
			}
		} else {
			return self::oauth_error( 'unsupported_grant_type', __( 'Use authorization_code or refresh_token.', 'sitereins' ) );
		}

		if ( ! $agent || 'active' !== $agent->status ) {
			return self::oauth_error( 'invalid_grant', __( 'This connection was revoked.', 'sitereins' ) );
		}

		$clients = self::clients();
		if ( isset( $clients[ $agent->client_id ] ) ) {
			$clients[ $agent->client_id ]['last_used'] = time();
			update_option( self::CLIENTS_OPTION, $clients, false );
		}

		$tokens   = Agents::issue_oauth_tokens( $agent->id );
		$response = new WP_REST_Response(
			array(
				'access_token'  => $tokens['access_token'],
				'token_type'    => 'Bearer',
				'expires_in'    => $tokens['expires_in'],
				'refresh_token' => $tokens['refresh_token'],
				'scope'         => 'mcp',
			)
		);
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}
}
