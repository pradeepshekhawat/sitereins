<?php
/**
 * Admin screens.
 *
 * @package SiteReins
 */

namespace SiteReins;

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class Admin {

	const CAP = 'manage_options';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_sitereins_save_agent', array( __CLASS__, 'save_agent' ) );
		add_action( 'admin_post_sitereins_agent_action', array( __CLASS__, 'agent_action' ) );
		add_action( 'admin_post_sitereins_decide', array( __CLASS__, 'decide' ) );
		add_action( 'admin_post_sitereins_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_sitereins_clear_log', array( __CLASS__, 'clear_log' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SITEREINS_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		$pending = Approvals::pending_count();
		$bubble  = $pending ? ' <span class="awaiting-mod count-' . (int) $pending . '"><span class="pending-count">' . (int) $pending . '</span></span>' : '';

		add_menu_page( __( 'SiteReins', 'sitereins' ), __( 'SiteReins', 'sitereins' ) . $bubble, self::CAP, 'sitereins', array( __CLASS__, 'page_connect' ), 'dashicons-shield-alt', 81 );
		add_submenu_page( 'sitereins', __( 'Connect an AI agent', 'sitereins' ), __( 'Connect', 'sitereins' ), self::CAP, 'sitereins', array( __CLASS__, 'page_connect' ) );
		add_submenu_page( 'sitereins', __( 'Agents', 'sitereins' ), __( 'Agents', 'sitereins' ), self::CAP, 'sitereins-agents', array( __CLASS__, 'page_agents' ) );
		add_submenu_page( 'sitereins', __( 'Approvals', 'sitereins' ), __( 'Approvals', 'sitereins' ) . $bubble, self::CAP, 'sitereins-approvals', array( __CLASS__, 'page_approvals' ) );
		add_submenu_page( 'sitereins', __( 'Activity log', 'sitereins' ), __( 'Activity log', 'sitereins' ), self::CAP, 'sitereins-activity', array( __CLASS__, 'page_activity' ) );
		add_submenu_page( 'sitereins', __( 'Update history', 'sitereins' ), __( 'Updates', 'sitereins' ), self::CAP, 'sitereins-updates', array( __CLASS__, 'page_updates' ) );
		add_submenu_page( 'sitereins', __( 'SiteReins settings', 'sitereins' ), __( 'Settings', 'sitereins' ), self::CAP, 'sitereins-settings', array( __CLASS__, 'page_settings' ) );
		add_submenu_page( 'sitereins', __( 'How SiteReins works', 'sitereins' ), __( 'How it works', 'sitereins' ), self::CAP, 'sitereins-guide', array( 'SiteReins\\Guide', 'page' ) );
	}

	/**
	 * Plugins screen links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=sitereins' ) ) . '">' . esc_html__( 'Connect', 'sitereins' ) . '</a>' );
		return $links;
	}

	/**
	 * Scripts and styles on SiteReins screens.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'sitereins' ) ) {
			return;
		}
		wp_enqueue_style( 'sitereins-admin', SITEREINS_URL . 'assets/admin.css', array(), SITEREINS_VERSION );
		wp_enqueue_script( 'sitereins-admin', SITEREINS_URL . 'assets/admin.js', array(), SITEREINS_VERSION, true );
		wp_localize_script(
			'sitereins-admin',
			'sitereinsAdmin',
			array(
				'endpoint' => Plugin::endpoint(),
				'presets'  => Agents::presets(),
				'i18n'     => array(
					'copied'   => __( 'Copied', 'sitereins' ),
					'checking' => __( 'Checking…', 'sitereins' ),
					'ok'       => __( 'The endpoint answers and your server passes the Authorization header through. AI agents can connect.', 'sitereins' ),
					'stripped' => __( 'The endpoint answers, but your server removes the Authorization header. Use the X-SiteReins-Key header in your client configs instead, or ask your host to pass Authorization through to PHP. OAuth apps such as ChatGPT need Authorization to pass.', 'sitereins' ),
					'off'      => __( 'The MCP server is switched off in Settings.', 'sitereins' ),
					'failed'   => __( 'The endpoint did not answer as expected. HTTP status:', 'sitereins' ),
				),
			)
		);
	}

	/**
	 * Stops when the user cannot manage SiteReins.
	 */
	public static function guard() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'sitereins' ), 403 );
		}
	}

	/**
	 * Redirect back with a notice code.
	 *
	 * @param string $page   Page slug.
	 * @param array  $args   Extra args.
	 */
	private static function back( $page, array $args = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Prints a notice from the query string.
	 */
	private static function notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$code     = isset( $_GET['sitereins_notice'] ) ? sanitize_key( wp_unslash( $_GET['sitereins_notice'] ) ) : '';
		$messages = array(
			'saved'    => __( 'Saved.', 'sitereins' ),
			'revoked'  => __( 'The agent was revoked. Its key stopped working at once.', 'sitereins' ),
			'deleted'  => __( 'The agent was deleted.', 'sitereins' ),
			'approved' => __( 'Approved and run.', 'sitereins' ),
			'failed'   => __( 'Approved, but the action failed. The agent can see the error.', 'sitereins' ),
			'rejected' => __( 'Rejected. The agent will be told.', 'sitereins' ),
			'cleared'  => __( 'The activity log was emptied.', 'sitereins' ),
			'rekeyed'  => __( 'A new key was made. The old key stopped working.', 'sitereins' ),
		);
		if ( isset( $messages[ $code ] ) ) {
			$type = 'failed' === $code ? 'warning' : 'success';
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $messages[ $code ] ) . '</p></div>';
		}
	}

	/**
	 * Page header with tabs.
	 *
	 * @param string $title   Title.
	 * @param string $current Current page slug.
	 */
	public static function header( $title, $current ) {
		$tabs    = array(
			'sitereins'           => __( 'Connect', 'sitereins' ),
			'sitereins-agents'    => __( 'Agents', 'sitereins' ),
			'sitereins-approvals' => __( 'Approvals', 'sitereins' ),
			'sitereins-activity'  => __( 'Activity log', 'sitereins' ),
			'sitereins-updates'   => __( 'Updates', 'sitereins' ),
			'sitereins-settings'  => __( 'Settings', 'sitereins' ),
			'sitereins-guide'     => __( 'How it works', 'sitereins' ),
		);
		$pending = Approvals::pending_count();
		echo '<div class="wrap sitereins-wrap"><h1>' . esc_html( $title ) . '</h1>';
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $slug => $label ) {
			$count = ( 'sitereins-approvals' === $slug && $pending ) ? ' <span class="sitereins-count">' . (int) $pending . '</span>' : '';
			printf(
				'<a href="%s" class="nav-tab%s">%s%s</a>',
				esc_url( admin_url( 'admin.php?page=' . $slug ) ),
				$slug === $current ? ' nav-tab-active' : '',
				esc_html( $label ),
				wp_kses_post( $count )
			);
		}
		echo '</nav>';
		if ( ! Plugin::setting( 'enabled' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'The MCP server is switched off. Turn it on in Settings so agents can connect.', 'sitereins' ) . '</p></div>';
		}
		self::notices();
	}

	/**
	 * Short server name for client configs.
	 *
	 * @return string
	 */
	private static function server_slug() {
		$slug = sanitize_title( get_bloginfo( 'name' ) );
		return $slug ? substr( $slug, 0, 30 ) : 'wordpress';
	}

	/**
	 * Ready-to-paste configs for each client.
	 *
	 * @param string $key Access key, or a placeholder.
	 * @return array
	 */
	public static function snippets( $key ) {
		$url    = Plugin::endpoint();
		$name   = self::server_slug();
		$bearer = 'Bearer ' . $key;
		$flags  = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES;

		return array(
			'claude-code'    => array(
				'label' => 'Claude Code',
				'where' => __( 'Run in your terminal:', 'sitereins' ),
				'code'  => sprintf( 'claude mcp add --transport http %s %s --header "Authorization: %s"', $name, $url, $bearer ),
			),
			'claude-desktop' => array(
				'label' => 'Claude Desktop',
				'where' => __( 'Settings > Developer > Edit Config, in claude_desktop_config.json (needs Node.js). Or use Settings > Connectors > Add custom connector with the URL above to sign in with OAuth instead.', 'sitereins' ),
				'code'  => wp_json_encode(
					array(
						'mcpServers' => array(
							$name => array(
								'command' => 'npx',
								'args'    => array( '-y', 'mcp-remote', $url, '--header', 'Authorization:${SITEREINS_AUTH}' ),
								'env'     => array( 'SITEREINS_AUTH' => $bearer ),
							),
						),
					),
					$flags
				),
			),
			'cursor'         => array(
				'label' => 'Cursor',
				'where' => __( 'In ~/.cursor/mcp.json (all projects) or .cursor/mcp.json (one project):', 'sitereins' ),
				'code'  => wp_json_encode(
					array(
						'mcpServers' => array(
							$name => array(
								'url'     => $url,
								'headers' => array( 'Authorization' => $bearer ),
							),
						),
					),
					$flags
				),
			),
			'vscode'         => array(
				'label' => 'VS Code (Copilot)',
				'where' => __( 'In .vscode/mcp.json, or run "MCP: Open User Configuration":', 'sitereins' ),
				'code'  => wp_json_encode(
					array(
						'servers' => array(
							$name => array(
								'type'    => 'http',
								'url'     => $url,
								'headers' => array( 'Authorization' => $bearer ),
							),
						),
					),
					$flags
				),
			),
			'windsurf'       => array(
				'label' => 'Windsurf',
				'where' => __( 'In ~/.codeium/windsurf/mcp_config.json:', 'sitereins' ),
				'code'  => wp_json_encode(
					array(
						'mcpServers' => array(
							$name => array(
								'serverUrl' => $url,
								'headers'   => array( 'Authorization' => $bearer ),
							),
						),
					),
					$flags
				),
			),
			'gemini'         => array(
				'label' => 'Gemini CLI',
				'where' => __( 'In ~/.gemini/settings.json:', 'sitereins' ),
				'code'  => wp_json_encode(
					array(
						'mcpServers' => array(
							$name => array(
								'httpUrl' => $url,
								'headers' => array( 'Authorization' => $bearer ),
							),
						),
					),
					$flags
				),
			),
			'codex'          => array(
				'label' => 'OpenAI Codex',
				'where' => __( 'In ~/.codex/config.toml:', 'sitereins' ),
				'code'  => sprintf( "[mcp_servers.%s]\nurl = \"%s\"\nhttp_headers = { \"Authorization\" = \"%s\" }", str_replace( '-', '_', $name ), $url, $bearer ),
			),
			'other'          => array(
				'label' => __( 'Any other MCP client', 'sitereins' ),
				'where' => __( 'Use the Streamable HTTP transport with these values. If your host strips the Authorization header, send X-SiteReins-Key instead.', 'sitereins' ),
				'code'  => sprintf( "URL:     %s\nHeader:  Authorization: %s\nor:      X-SiteReins-Key: %s", $url, $bearer, $key ),
			),
		);
	}

	/**
	 * Prints the per-client config tabs.
	 *
	 * @param string $key Key or placeholder.
	 */
	private static function print_snippets( $key ) {
		$snippets = self::snippets( $key );
		echo '<div class="sitereins-clients" data-sitereins-tabs>';
		echo '<div class="sitereins-client-tabs" role="tablist">';
		$first = true;
		foreach ( $snippets as $id => $s ) {
			printf(
				'<button type="button" role="tab" class="sitereins-client-tab%s" aria-selected="%s" aria-controls="sitereins-snippet-%s" id="sitereins-tab-%s">%s</button>',
				$first ? ' is-active' : '',
				$first ? 'true' : 'false',
				esc_attr( $id ),
				esc_attr( $id ),
				esc_html( $s['label'] )
			);
			$first = false;
		}
		echo '</div>';
		$first = true;
		foreach ( $snippets as $id => $s ) {
			printf( '<div class="sitereins-snippet" role="tabpanel" id="sitereins-snippet-%1$s" aria-labelledby="sitereins-tab-%1$s"%2$s>', esc_attr( $id ), $first ? '' : ' hidden' );
			echo '<p>' . esc_html( $s['where'] ) . '</p>';
			echo '<div class="sitereins-code"><pre><code>' . esc_html( $s['code'] ) . '</code></pre><button type="button" class="button sitereins-copy">' . esc_html__( 'Copy', 'sitereins' ) . '</button></div>';
			echo '</div>';
			$first = false;
		}
		echo '</div>';
	}

	/**
	 * Connect page.
	 */
	public static function page_connect() {
		self::guard();
		self::header( __( 'Connect an AI agent', 'sitereins' ), 'sitereins' );
		$url      = Plugin::endpoint();
		$is_https = 0 === strpos( $url, 'https://' );
		?>
		<p><?php esc_html_e( 'New here?', 'sitereins' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=sitereins-guide' ) ); ?>"><?php esc_html_e( 'See how it works and how to get the most out of it.', 'sitereins' ); ?></a></p>
		<div class="sitereins-panel">
			<h2><?php esc_html_e( 'Your MCP server URL', 'sitereins' ); ?></h2>
			<div class="sitereins-code sitereins-url"><pre><code><?php echo esc_html( $url ); ?></code></pre><button type="button" class="button sitereins-copy"><?php esc_html_e( 'Copy', 'sitereins' ); ?></button></div>
			<p>
				<button type="button" class="button" id="sitereins-check"><?php esc_html_e( 'Check the connection', 'sitereins' ); ?></button>
				<span id="sitereins-check-result" class="sitereins-check-result" aria-live="polite"></span>
			</p>
		</div>

		<div class="sitereins-columns">
			<div class="sitereins-panel">
				<h2><?php esc_html_e( 'ChatGPT, claude.ai and other web apps', 'sitereins' ); ?></h2>
				<p><?php esc_html_e( 'These apps sign in with OAuth, so you do not need a key:', 'sitereins' ); ?></p>
				<ol>
					<li><?php esc_html_e( 'In the app, add a custom connector or MCP server (claude.ai: Settings > Connectors; ChatGPT: Settings > Apps and Connectors, with developer mode on).', 'sitereins' ); ?></li>
					<li><?php esc_html_e( 'Paste the server URL above.', 'sitereins' ); ?></li>
					<li><?php esc_html_e( 'Sign in to this site when asked, pick what the app may do, and click Allow.', 'sitereins' ); ?></li>
				</ol>
				<?php if ( ! $is_https ) : ?>
					<p class="sitereins-warn"><?php esc_html_e( 'This site does not use https. Web apps such as ChatGPT and claude.ai can only reach a public https site. Desktop and code tools on this computer still work with a key.', 'sitereins' ); ?></p>
				<?php endif; ?>
				<?php if ( ! OAuth::enabled() ) : ?>
					<p class="sitereins-warn"><?php esc_html_e( 'OAuth sign-in is switched off in Settings.', 'sitereins' ); ?></p>
				<?php endif; ?>
			</div>
			<div class="sitereins-panel">
				<h2><?php esc_html_e( 'Claude Code, Cursor, VS Code and other tools', 'sitereins' ); ?></h2>
				<p><?php esc_html_e( 'These tools use an access key. Create an agent, pick its permissions, and you get the key with configs ready to paste.', 'sitereins' ); ?></p>
				<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=sitereins-agents&action=new' ) ); ?>"><?php esc_html_e( 'Create an agent and key', 'sitereins' ); ?></a></p>
			</div>
		</div>

		<div class="sitereins-panel">
			<h2><?php esc_html_e( 'Config for each client', 'sitereins' ); ?></h2>
			<p><?php esc_html_e( 'Replace YOUR_KEY with the key of an agent. When you create an agent, these configs are filled in for you.', 'sitereins' ); ?></p>
			<?php self::print_snippets( 'YOUR_KEY' ); ?>
		</div>

		<div class="sitereins-panel">
			<h2><?php esc_html_e( 'What agents can do here', 'sitereins' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: 1: number of tools, 2: link to settings. */
					esc_html__( '%1$d tools are available, grouped by area. Each agent only sees the groups and levels you give it. Switch single tools off in %2$s.', 'sitereins' ),
					count( Tools::enabled() ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=sitereins-settings' ) ) . '">' . esc_html__( 'Settings', 'sitereins' ) . '</a>'
				);
				?>
			</p>
		</div>
		</div>
		<?php
	}

	/**
	 * Agents page: list, new, edit, and the one-time key view.
	 */
	public static function page_agents() {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display routing only.
		$action  = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$edit_id = isset( $_GET['agent'] ) ? absint( $_GET['agent'] ) : 0;
		$created = isset( $_GET['created'] ) ? absint( $_GET['created'] ) : 0;
		// phpcs:enable

		self::header( __( 'Agents', 'sitereins' ), 'sitereins-agents' );

		if ( $created ) {
			$key = get_transient( 'sitereins_newkey_' . get_current_user_id() );
			delete_transient( 'sitereins_newkey_' . get_current_user_id() );
			$agent = Agents::get( $created );
			if ( $key && $agent ) {
				echo '<div class="sitereins-panel sitereins-newkey">';
				/* translators: %s: agent name. */
				echo '<h2>' . esc_html( sprintf( __( 'Key for %s', 'sitereins' ), $agent->name ) ) . '</h2>';
				echo '<p class="sitereins-warn">' . esc_html__( 'Copy this key now. It is shown only once; if you lose it, make a new one.', 'sitereins' ) . '</p>';
				echo '<div class="sitereins-code"><pre><code>' . esc_html( $key ) . '</code></pre><button type="button" class="button sitereins-copy">' . esc_html__( 'Copy', 'sitereins' ) . '</button></div>';
				echo '<h3>' . esc_html__( 'Paste into your AI tool', 'sitereins' ) . '</h3>';
				self::print_snippets( $key );
				echo '</div>';
			}
		}

		if ( 'new' === $action || $edit_id ) {
			self::agent_form( $edit_id ? Agents::get( $edit_id ) : null );
			echo '</div>';
			return;
		}

		echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=sitereins-agents&action=new' ) ) . '">' . esc_html__( 'Create an agent and key', 'sitereins' ) . '</a></p>';

		$agents = Agents::all( true );
		if ( ! $agents ) {
			echo '<div class="sitereins-panel"><p>' . esc_html__( 'No agents yet. Create one for a desktop or code tool, or connect a web app such as ChatGPT through OAuth from the Connect tab.', 'sitereins' ) . '</p></div></div>';
			return;
		}
		$groups = Agents::groups();
		$levels = Agents::level_labels();
		$modes  = array(
			'none'  => __( 'Never', 'sitereins' ),
			'high'  => __( 'Deletes and high-impact', 'sitereins' ),
			'write' => __( 'Every change', 'sitereins' ),
		);
		?>
		<table class="widefat striped sitereins-table">
			<thead><tr>
				<th><?php esc_html_e( 'Agent', 'sitereins' ); ?></th>
				<th><?php esc_html_e( 'Acts as', 'sitereins' ); ?></th>
				<th><?php esc_html_e( 'May do', 'sitereins' ); ?></th>
				<th><?php esc_html_e( 'Asks first', 'sitereins' ); ?></th>
				<th><?php esc_html_e( 'Last used', 'sitereins' ); ?></th>
				<th><?php esc_html_e( 'Actions', 'sitereins' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $agents as $agent ) : ?>
				<?php
				$user    = get_userdata( $agent->user_id );
				$revoked = 'active' !== $agent->status;
				?>
				<tr class="<?php echo $revoked ? 'sitereins-revoked' : ''; ?>">
					<td>
						<strong><?php echo esc_html( $agent->name ); ?></strong>
						<div class="sitereins-meta">
							<?php echo 'oauth' === $agent->type ? esc_html__( 'OAuth sign-in', 'sitereins' ) : esc_html__( 'Access key', 'sitereins' ); ?>
							<?php if ( $agent->token_hint && 'key' === $agent->type ) : ?>
								· <code><?php echo esc_html( $agent->token_hint ); ?></code>
							<?php endif; ?>
							<?php if ( $revoked ) : ?>
								· <strong><?php esc_html_e( 'Revoked', 'sitereins' ); ?></strong>
							<?php endif; ?>
						</div>
					</td>
					<td><?php echo $user ? esc_html( $user->user_login ) : '<em>' . esc_html__( 'deleted user', 'sitereins' ) . '</em>'; ?></td>
					<td>
						<?php
						// Areas with the same levels share a line.
						$lines = array();
						foreach ( $agent->access as $area => $area_levels ) {
							$lines[ implode( ', ', array_intersect_key( $levels, array_flip( $area_levels ) ) ) ][] = $groups[ $area ];
						}
						foreach ( $lines as $may => $areas ) {
							echo '<div>' . esc_html( $may ) . '</div><div class="sitereins-meta">' . esc_html( count( $areas ) === count( $groups ) ? __( 'All areas', 'sitereins' ) : implode( ', ', $areas ) ) . '</div>';
						}
						echo $lines ? '' : esc_html__( 'Nothing', 'sitereins' );
						?>
					</td>
					<td><?php echo esc_html( isset( $modes[ $agent->approval ] ) ? $modes[ $agent->approval ] : '' ); ?></td>
					<td><?php echo $agent->last_used ? esc_html( self::ago( $agent->last_used ) ) : '—'; ?></td>
					<td class="sitereins-actions-cell">
						<?php if ( ! $revoked ) : ?>
							<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=sitereins-agents&agent=' . $agent->id ) ); ?>"><?php esc_html_e( 'Edit', 'sitereins' ); ?></a>
							<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=sitereins-activity&agent=' . $agent->id ) ); ?>"><?php esc_html_e( 'Activity', 'sitereins' ); ?></a>
							<?php self::action_button( $agent->id, 'revoke', __( 'Revoke', 'sitereins' ), __( 'Revoke this agent? Its key stops working at once.', 'sitereins' ) ); ?>
						<?php else : ?>
							<?php self::action_button( $agent->id, 'delete', __( 'Delete', 'sitereins' ), '' ); ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php
	}

	/**
	 * A small POST form button.
	 *
	 * @param int    $id      Agent id.
	 * @param string $do      Action.
	 * @param string $label   Label.
	 * @param string $confirm Confirm text.
	 */
	private static function action_button( $id, $do, $label, $confirm ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sitereins-inline-form" <?php echo $confirm ? 'data-confirm="' . esc_attr( $confirm ) . '"' : ''; ?>>
			<input type="hidden" name="action" value="sitereins_agent_action">
			<input type="hidden" name="agent" value="<?php echo (int) $id; ?>">
			<input type="hidden" name="do" value="<?php echo esc_attr( $do ); ?>">
			<?php wp_nonce_field( 'sitereins_agent_' . $do . '_' . $id ); ?>
			<button type="submit" class="button button-small <?php echo 'revoke' === $do ? 'sitereins-danger' : ''; ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * The create/edit form.
	 *
	 * @param object|null $agent Agent being edited.
	 */
	private static function agent_form( $agent ) {
		$is_new   = ! $agent;
		$access   = $agent ? $agent->access : Agents::presets()['editor']['access'];
		$approval = $agent ? $agent->approval : 'high';
		?>
		<div class="sitereins-panel">
			<h2><?php echo $is_new ? esc_html__( 'Create an agent', 'sitereins' ) : esc_html__( 'Edit agent', 'sitereins' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="sitereins_save_agent">
				<input type="hidden" name="agent" value="<?php echo $agent ? (int) $agent->id : 0; ?>">
				<?php wp_nonce_field( 'sitereins_save_agent' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="sitereins-agent-name"><?php esc_html_e( 'Name', 'sitereins' ); ?></label></th>
						<td><input type="text" id="sitereins-agent-name" name="name" class="regular-text" required maxlength="100" value="<?php echo esc_attr( $agent ? $agent->name : '' ); ?>" placeholder="<?php esc_attr_e( 'For example: Claude Code on my laptop', 'sitereins' ); ?>"></td>
					</tr>
					<?php if ( $is_new ) : ?>
					<tr>
						<th scope="row"><label for="sitereins-user"><?php esc_html_e( 'Acts as user', 'sitereins' ); ?></label></th>
						<td>
							<?php
							wp_dropdown_users(
								array(
									'name'       => 'user_id',
									'id'         => 'sitereins-user',
									'selected'   => get_current_user_id(),
									'capability' => array( 'edit_posts' ),
								)
							);
							?>
							<p class="description"><?php esc_html_e( 'The agent can never do more than this user can. Pick a user with only the role it needs, such as an Editor.', 'sitereins' ); ?></p>
						</td>
					</tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Quick start', 'sitereins' ); ?></th>
						<td class="sitereins-presets">
							<?php foreach ( Agents::presets() as $key => $preset ) : ?>
								<button type="button" class="button" data-sitereins-preset="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $preset['label'] ); ?></button>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'What it may do', 'sitereins' ); ?></th>
						<td>
							<table class="widefat striped sitereins-access">
								<thead><tr>
									<th scope="col"><?php esc_html_e( 'Area', 'sitereins' ); ?></th>
									<?php foreach ( Agents::level_labels() as $level_label ) : ?>
										<th scope="col"><?php echo esc_html( $level_label ); ?></th>
									<?php endforeach; ?>
								</tr></thead>
								<tbody>
								<?php foreach ( Agents::groups() as $key => $label ) : ?>
									<tr>
										<th scope="row"><?php echo esc_html( $label ); ?></th>
										<?php foreach ( Agents::level_labels() as $level => $level_label ) : ?>
											<?php
											if ( 'read' !== $level && in_array( $key, Agents::READ_ONLY_AREAS, true ) ) {
												echo '<td>—</td>';
												continue;
											}
											?>
											<td><input type="checkbox" name="access[<?php echo esc_attr( $key ); ?>][]" value="<?php echo esc_attr( $level ); ?>" data-sitereins-area="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( $label . ': ' . $level_label ); ?>" <?php checked( isset( $access[ $key ] ) && in_array( $level, $access[ $key ], true ) ); ?>></td>
										<?php endforeach; ?>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
							<p class="description"><?php esc_html_e( 'The agent cannot see or use an area with no ticks. Agents can never install, update, activate or remove extensions and themes, or manage users.', 'sitereins' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Ask me first', 'sitereins' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Ask me first', 'sitereins' ); ?></legend>
								<?php foreach ( Agents::approval_modes() as $key => $label ) : ?>
									<span class="sitereins-check sitereins-block"><input type="radio" id="sitereins-approval-<?php echo esc_attr( $key ); ?>" name="approval" value="<?php echo esc_attr( $key ); ?>" <?php checked( $approval, $key ); ?>><label for="sitereins-approval-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></span>
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'Actions that need approval wait in SiteReins > Approvals. They run only when you approve them.', 'sitereins' ); ?></p>
							</fieldset>
						</td>
					</tr>
				</table>
				<p class="submit">
					<button type="submit" class="button button-primary"><?php echo $is_new ? esc_html__( 'Create agent and show key', 'sitereins' ) : esc_html__( 'Save changes', 'sitereins' ); ?></button>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=sitereins-agents' ) ); ?>"><?php esc_html_e( 'Cancel', 'sitereins' ); ?></a>
				</p>
			</form>
			<?php if ( $agent && 'key' === $agent->type ) : ?>
				<hr>
				<p><?php esc_html_e( 'Lost the key, or think it leaked? Make a new one; the old one stops working.', 'sitereins' ); ?></p>
				<?php self::action_button( $agent->id, 'rekey', __( 'Make a new key', 'sitereins' ), __( 'Make a new key? The old key stops working at once.', 'sitereins' ) ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Whether the current user may get a key that acts as another user. Nobody
	 * can reach an account with more rights, such as a network admin's.
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	private static function may_act_as( $user_id ) {
		if ( get_current_user_id() === $user_id ) {
			return true;
		}
		return get_userdata( $user_id ) && is_user_member_of_blog( $user_id ) && ( is_super_admin() || ! is_super_admin( $user_id ) );
	}

	/**
	 * Saves an agent.
	 */
	public static function save_agent() {
		self::guard();
		check_admin_referer( 'sitereins_save_agent' );
		$id   = isset( $_POST['agent'] ) ? absint( $_POST['agent'] ) : 0;
		$data = array(
			'name'        => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
			'access'      => isset( $_POST['access'] ) ? map_deep( (array) wp_unslash( $_POST['access'] ), 'sanitize_key' ) : array(),
			'approval'    => isset( $_POST['approval'] ) ? sanitize_key( wp_unslash( $_POST['approval'] ) ) : 'high',
		);
		if ( '' === $data['name'] ) {
			$data['name'] = __( 'AI agent', 'sitereins' );
		}

		if ( $id ) {
			Agents::update( $id, $data );
			self::back( 'sitereins-agents', array( 'sitereins_notice' => 'saved' ) );
		}

		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : get_current_user_id();
		if ( ! self::may_act_as( $user_id ) ) {
			wp_die( esc_html__( 'You cannot make an agent that acts as this user.', 'sitereins' ), 403 );
		}
		$data['user_id'] = $user_id;
		$data['type']    = 'key';
		$new_id          = Agents::create( $data );
		$key             = Agents::issue_key( $new_id );
		set_transient( 'sitereins_newkey_' . get_current_user_id(), $key, 5 * MINUTE_IN_SECONDS );
		self::back( 'sitereins-agents', array( 'created' => $new_id ) );
	}

	/**
	 * Revoke, delete or rekey.
	 */
	public static function agent_action() {
		self::guard();
		$id = isset( $_POST['agent'] ) ? absint( $_POST['agent'] ) : 0;
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		check_admin_referer( 'sitereins_agent_' . $do . '_' . $id );
		$agent = Agents::get( $id );
		if ( ! $agent ) {
			self::back( 'sitereins-agents' );
		}
		switch ( $do ) {
			case 'revoke':
				Agents::revoke( $id );
				Log::add( $agent, 'revoked', 'denied', __( 'Revoked by an admin', 'sitereins' ) );
				self::back( 'sitereins-agents', array( 'sitereins_notice' => 'revoked' ) );
				break;
			case 'delete':
				Agents::delete( $id );
				self::back( 'sitereins-agents', array( 'sitereins_notice' => 'deleted' ) );
				break;
			case 'rekey':
				if ( 'key' === $agent->type && 'active' === $agent->status && self::may_act_as( $agent->user_id ) ) {
					$key = Agents::issue_key( $id );
					set_transient( 'sitereins_newkey_' . get_current_user_id(), $key, 5 * MINUTE_IN_SECONDS );
					self::back( 'sitereins-agents', array( 'created' => $id ) );
				}
				break;
		}
		self::back( 'sitereins-agents' );
	}

	/**
	 * Approvals page.
	 */
	public static function page_approvals() {
		self::guard();
		self::header( __( 'Approvals', 'sitereins' ), 'sitereins-approvals' );
		$pending = Approvals::list_requests( 'pending' );
		$tools   = Tools::all();
		echo '<h2>' . esc_html__( 'Waiting for you', 'sitereins' ) . '</h2>';
		if ( ! $pending ) {
			echo '<div class="sitereins-panel"><p>' . esc_html__( 'Nothing is waiting. When an agent tries an action that needs your approval, it appears here.', 'sitereins' ) . '</p></div>';
		}
		foreach ( $pending as $request ) {
			$agent = Agents::get( $request->agent_id );
			$tool  = isset( $tools[ $request->tool ] ) ? $tools[ $request->tool ] : null;
			$args  = json_decode( (string) $request->args, true );
			$tool  = $tool ? Tools::resolve( $tool, $args ) : null;
			$tool  = is_wp_error( $tool ) ? $tools[ $request->tool ] : $tool;
			$args  = Log::redact( $args );
			?>
			<div class="sitereins-panel sitereins-request" id="request-<?php echo (int) $request->id; ?>">
				<h3>
					<?php echo esc_html( $tool ? $tool['title'] : $request->tool ); ?>
					<span class="sitereins-meta">#<?php echo (int) $request->id; ?> · <?php echo esc_html( $agent ? $agent->name : __( 'deleted agent', 'sitereins' ) ); ?> · <?php echo esc_html( self::ago( $request->created ) ); ?></span>
				</h3>
				<?php if ( $tool && 'high' === $tool['level'] ) : ?>
					<p class="sitereins-warn"><?php esc_html_e( 'High-impact action: check the details carefully.', 'sitereins' ); ?></p>
				<?php endif; ?>
				<?php echo self::request_preview( $request->tool, (array) $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?>
				<details><summary><?php esc_html_e( 'All arguments', 'sitereins' ); ?></summary><pre class="sitereins-json"><?php echo esc_html( wp_json_encode( $args, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></pre></details>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sitereins-decide">
					<input type="hidden" name="action" value="sitereins_decide">
					<input type="hidden" name="request" value="<?php echo (int) $request->id; ?>">
					<?php wp_nonce_field( 'sitereins_decide_' . $request->id ); ?>
					<button type="submit" name="decision" value="approve" class="button button-primary"><?php esc_html_e( 'Approve and run', 'sitereins' ); ?></button>
					<button type="submit" name="decision" value="reject" class="button"><?php esc_html_e( 'Reject', 'sitereins' ); ?></button>
				</form>
			</div>
			<?php
		}

		$done = Approvals::list_requests( 'done', 30 );
		if ( $done ) {
			echo '<h2>' . esc_html__( 'Recent decisions', 'sitereins' ) . '</h2>';
			echo '<table class="widefat striped sitereins-table"><thead><tr><th>#</th><th>' . esc_html__( 'Action', 'sitereins' ) . '</th><th>' . esc_html__( 'Agent', 'sitereins' ) . '</th><th>' . esc_html__( 'Outcome', 'sitereins' ) . '</th><th>' . esc_html__( 'Decided by', 'sitereins' ) . '</th><th>' . esc_html__( 'When', 'sitereins' ) . '</th></tr></thead><tbody>';
			foreach ( $done as $request ) {
				$agent   = Agents::get( $request->agent_id );
				$decider = $request->decided_by ? get_userdata( $request->decided_by ) : null;
				printf(
					'<tr><td>%d</td><td>%s</td><td>%s</td><td><span class="sitereins-status sitereins-status-%s">%s</span></td><td>%s</td><td>%s</td></tr>',
					(int) $request->id,
					esc_html( isset( $tools[ $request->tool ] ) ? $tools[ $request->tool ]['title'] : $request->tool ),
					esc_html( $agent ? $agent->name : '—' ),
					esc_attr( $request->status ),
					esc_html( $request->status ),
					esc_html( $decider ? $decider->user_login : '—' ),
					esc_html( $request->decided_at ? self::ago( $request->decided_at ) : self::ago( $request->created ) )
				);
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	/**
	 * A readable summary of a queued call.
	 *
	 * @param string $tool Tool name.
	 * @param array  $args Arguments.
	 * @return string HTML.
	 */
	private static function request_preview( $tool, array $args ) {
		$rows = array();
		if ( ! empty( $args['id'] ) && in_array( $tool, array( 'update_post', 'delete_post' ), true ) ) {
			$post = get_post( (int) $args['id'] );
			if ( $post ) {
				$rows[ __( 'Post', 'sitereins' ) ] = '<a href="' . esc_url( (string) get_edit_post_link( $post->ID ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a> (' . esc_html( $post->post_type . ', ' . $post->post_status ) . ')';
			}
		}
		if ( ! empty( $args['id'] ) && function_exists( 'wc_get_order' ) && 0 === strpos( $tool, 'woo_' ) ) {
			$order   = false !== strpos( $tool, 'order' ) ? wc_get_order( (int) $args['id'] ) : null;
			$product = false !== strpos( $tool, 'product' ) ? wc_get_product( (int) $args['id'] ) : null;
			if ( $order ) {
				$rows[ __( 'Order', 'sitereins' ) ] = '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a> (' . esc_html( $order->get_status() . ', ' . $order->get_total() . ' ' . $order->get_currency() ) . ')';
			}
			if ( $product ) {
				$rows[ __( 'Product', 'sitereins' ) ] = '<a href="' . esc_url( (string) get_edit_post_link( $product->get_id() ) ) . '">' . esc_html( $product->get_name() ) . '</a>';
			}
		}
		if ( isset( $args['params'] ) && is_array( $args['params'] ) ) {
			foreach ( $args['params'] as $name => $value ) {
				$rows[ (string) $name ] = esc_html( is_string( $value ) ? $value : wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			}
		}
		foreach ( array( 'method', 'route', 'amount', 'reason', 'refund_payment', 'note', 'name', 'title', 'status', 'force', 'action', 'url' ) as $key ) {
			if ( isset( $args[ $key ] ) ) {
				$value        = is_bool( $args[ $key ] ) ? ( $args[ $key ] ? 'true' : 'false' ) : (string) ( is_scalar( $args[ $key ] ) ? $args[ $key ] : wp_json_encode( $args[ $key ] ) );
				$rows[ $key ] = esc_html( $value );
			}
		}
		if ( ! empty( $args['settings'] ) && is_array( $args['settings'] ) ) {
			foreach ( $args['settings'] as $name => $value ) {
				$rows[ (string) $name ] = esc_html( (string) get_option( (string) $name ) ) . ' → <strong>' . esc_html( is_scalar( $value ) ? (string) $value : wp_json_encode( $value ) ) . '</strong>';
			}
		}
		if ( ! $rows ) {
			return '';
		}
		$html = '<table class="sitereins-preview">';
		foreach ( $rows as $label => $value ) {
			$html .= '<tr><th>' . esc_html( $label ) . '</th><td>' . $value . '</td></tr>';
		}
		return $html . '</table>';
	}

	/**
	 * Approve or reject.
	 */
	public static function decide() {
		self::guard();
		$id = isset( $_POST['request'] ) ? absint( $_POST['request'] ) : 0;
		check_admin_referer( 'sitereins_decide_' . $id );
		$decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		if ( 'approve' === $decision ) {
			$status = Approvals::approve( $id );
			self::back( 'sitereins-approvals', array( 'sitereins_notice' => 'approved' === $status ? 'approved' : 'failed' ) );
		}
		Approvals::reject( $id );
		self::back( 'sitereins-approvals', array( 'sitereins_notice' => 'rejected' ) );
	}

	/**
	 * Activity log page.
	 */
	public static function page_activity() {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Filters only.
		$agent_id = isset( $_GET['agent'] ) ? absint( $_GET['agent'] ) : 0;
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$per_page = 50;
		$data     = Log::query(
			array(
				'agent_id' => $agent_id,
				'status'   => $status,
				'page'     => $paged,
				'per_page' => $per_page,
			)
		);
		$statuses = array(
			''        => __( 'All', 'sitereins' ),
			'ok'      => __( 'Done', 'sitereins' ),
			'error'   => __( 'Errors', 'sitereins' ),
			'denied'  => __( 'Denied', 'sitereins' ),
			'pending' => __( 'Queued', 'sitereins' ),
			'connect' => __( 'Connections', 'sitereins' ),
		);
		$badges   = array(
			'ok'      => __( 'Done', 'sitereins' ),
			'error'   => __( 'Error', 'sitereins' ),
			'denied'  => __( 'Denied', 'sitereins' ),
			'pending' => __( 'Queued', 'sitereins' ),
			'connect' => __( 'Connected', 'sitereins' ),
		);
		self::header( __( 'Activity log', 'sitereins' ), 'sitereins-activity' );
		?>
		<form method="get" class="sitereins-filters">
			<input type="hidden" name="page" value="sitereins-activity">
			<label for="sitereins-filter-agent" class="screen-reader-text"><?php esc_html_e( 'Agent', 'sitereins' ); ?></label>
			<select name="agent" id="sitereins-filter-agent">
				<option value="0"><?php esc_html_e( 'All agents', 'sitereins' ); ?></option>
				<?php foreach ( Agents::all( true ) as $agent ) : ?>
					<option value="<?php echo (int) $agent->id; ?>" <?php selected( $agent_id, $agent->id ); ?>><?php echo esc_html( $agent->name ); ?></option>
				<?php endforeach; ?>
			</select>
			<label for="sitereins-filter-status" class="screen-reader-text"><?php esc_html_e( 'Status', 'sitereins' ); ?></label>
			<select name="status" id="sitereins-filter-status">
				<?php foreach ( $statuses as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $status, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'sitereins' ); ?></button>
		</form>
		<?php if ( ! $data['rows'] ) : ?>
			<div class="sitereins-panel"><p><?php esc_html_e( 'No activity yet.', 'sitereins' ); ?></p></div>
		<?php else : ?>
			<table class="widefat striped sitereins-table sitereins-log">
				<thead><tr>
					<th><?php esc_html_e( 'When', 'sitereins' ); ?></th>
					<th><?php esc_html_e( 'Agent', 'sitereins' ); ?></th>
					<th><?php esc_html_e( 'Tool', 'sitereins' ); ?></th>
					<th><?php esc_html_e( 'Result', 'sitereins' ); ?></th>
					<th><?php esc_html_e( 'Details', 'sitereins' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $data['rows'] as $row ) : ?>
					<tr>
						<td title="<?php echo esc_attr( get_date_from_gmt( $row->created ) ); ?>"><?php echo esc_html( self::ago( $row->created ) ); ?></td>
						<td><?php echo esc_html( $row->agent_name ); ?></td>
						<td><code><?php echo esc_html( $row->tool ); ?></code></td>
						<td><span class="sitereins-status sitereins-status-<?php echo esc_attr( $row->status ); ?>"><?php echo esc_html( isset( $badges[ $row->status ] ) ? $badges[ $row->status ] : $row->status ); ?></span><?php echo $row->duration_ms ? ' <span class="sitereins-meta">' . (int) $row->duration_ms . ' ms</span>' : ''; ?></td>
						<td>
							<?php echo esc_html( $row->message ); ?>
							<?php if ( $row->args && '[]' !== $row->args ) : ?>
								<details><summary><?php esc_html_e( 'Arguments', 'sitereins' ); ?></summary><pre class="sitereins-json"><?php echo esc_html( $row->args ); ?></pre></details>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php
			$pages = (int) ceil( $data['total'] / $per_page );
			if ( $pages > 1 ) {
				echo '<div class="tablenav"><div class="tablenav-pages">';
				echo wp_kses_post(
					paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%' ),
							'format'  => '',
							'current' => $paged,
							'total'   => $pages,
						)
					)
				);
				echo '</div></div>';
			}
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="<?php esc_attr_e( 'Empty the whole activity log?', 'sitereins' ); ?>" class="sitereins-clear">
				<input type="hidden" name="action" value="sitereins_clear_log">
				<?php wp_nonce_field( 'sitereins_clear_log' ); ?>
				<button type="submit" class="button-link sitereins-danger"><?php esc_html_e( 'Empty the log', 'sitereins' ); ?></button>
			</form>
		<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Update history page.
	 */
	public static function page_updates() {
		self::guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Paging only.
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$data    = Updates::history( $paged, 50 );
		$waiting = count( Updates::available() );
		$types   = array(
			'core'   => __( 'WordPress', 'sitereins' ),
			'plugin' => __( 'Plugin', 'sitereins' ),
			'theme'  => __( 'Theme', 'sitereins' ),
		);
		$badges  = array(
			'ok'      => array( 'ok', __( 'Updated', 'sitereins' ) ),
			'failed'  => array( 'error', __( 'Failed', 'sitereins' ) ),
		);
		self::header( __( 'Update history', 'sitereins' ), 'sitereins-updates' );
		echo '<p>' . esc_html__( 'Every WordPress, plugin and theme update since SiteReins started recording, whether a person, WP-CLI or an automatic update ran it. AI agents can read this list, but they cannot install updates. This history is kept until you delete SiteReins.', 'sitereins' ) . '</p>';
		echo '<p>';
		/* translators: %d: number of updates. */
		echo esc_html( sprintf( _n( '%d update is available now.', '%d updates are available now.', $waiting, 'sitereins' ), $waiting ) );
		echo ' <a href="' . esc_url( self_admin_url( 'update-core.php' ) ) . '">' . esc_html__( 'Open WordPress updates', 'sitereins' ) . '</a></p>';
		if ( ! $data['rows'] ) {
			echo '<div class="sitereins-panel"><p>' . esc_html__( 'No updates recorded yet. Try asking your AI agent: "Which updates are available, and what are the risks?"', 'sitereins' ) . '</p></div></div>';
			return;
		}
		echo '<table class="widefat striped sitereins-table"><thead><tr><th>' . esc_html__( 'When', 'sitereins' ) . '</th><th>' . esc_html__( 'What', 'sitereins' ) . '</th><th>' . esc_html__( 'Version', 'sitereins' ) . '</th><th>' . esc_html__( 'Who', 'sitereins' ) . '</th><th>' . esc_html__( 'Result', 'sitereins' ) . '</th></tr></thead><tbody>';
		foreach ( $data['rows'] as $row ) {
			$badge = isset( $badges[ $row->status ] ) ? $badges[ $row->status ] : array( 'ok', $row->status );
			switch ( $row->source ) {
				case 'agent':
					/* translators: %s: agent name. */
					$who = sprintf( __( 'AI agent: %s', 'sitereins' ), $row->actor );
					break;
				case 'auto':
					$who = __( 'Automatic update', 'sitereins' );
					break;
				case 'cli':
					$who = 'WP-CLI';
					break;
				default:
					$who = $row->actor ? $row->actor : '—';
			}
			echo '<tr><td title="' . esc_attr( self::ago( $row->created ) ) . '">' . esc_html( get_date_from_gmt( $row->created, 'Y-m-d H:i' ) ) . '</td>';
			echo '<td><strong>' . esc_html( $row->name ) . '</strong><div class="sitereins-meta">' . esc_html( isset( $types[ $row->type ] ) ? $types[ $row->type ] : $row->type ) . '</div></td>';
			echo '<td>' . esc_html( $row->from_version === $row->to_version ? $row->from_version : $row->from_version . ' → ' . $row->to_version ) . '</td>';
			echo '<td>' . esc_html( $who );
			if ( $row->approved_by ) {
				/* translators: %s: user login. */
				echo '<div class="sitereins-meta">' . esc_html( sprintf( __( 'Approved by %s', 'sitereins' ), $row->approved_by ) ) . '</div>';
			}
			echo '</td><td><span class="sitereins-status sitereins-status-' . esc_attr( $badge[0] ) . '">' . esc_html( $badge[1] ) . '</span> ' . esc_html( $row->message ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$pages = (int) ceil( $data['total'] / 50 );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				(string) paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $paged,
						'total'   => $pages,
					)
				)
			) . '</div></div>';
		}
		echo '</div>';
	}

	/**
	 * Empties the log.
	 */
	public static function clear_log() {
		self::guard();
		check_admin_referer( 'sitereins_clear_log' );
		Log::clear();
		self::back( 'sitereins-activity', array( 'sitereins_notice' => 'cleared' ) );
	}

	/**
	 * Settings page.
	 */
	public static function page_settings() {
		self::guard();
		self::header( __( 'Settings', 'sitereins' ), 'sitereins-settings' );
		$disabled = (array) Plugin::setting( 'disabled_tools' );
		$groups   = Agents::groups();
		$levels   = Agents::level_labels();
		$by_group = array();
		foreach ( Tools::all() as $name => $tool ) {
			$by_group[ $tool['group'] ][ $name ] = $tool;
		}
		$toggles = array(
			'enabled'          => array( __( 'MCP server', 'sitereins' ), __( 'Let AI agents connect to this site.', 'sitereins' ) ),
			'oauth'            => array( __( 'OAuth sign-in', 'sitereins' ), __( 'Let web apps such as ChatGPT and claude.ai connect by signing in. An admin must approve each one.', 'sitereins' ) ),
			'expose_abilities' => array( __( 'Abilities', 'sitereins' ), __( 'Offer public, read-only abilities that other extensions register with the WordPress Abilities API as tools.', 'sitereins' ) ),
			'notify_email'     => array( __( 'Email alerts', 'sitereins' ), __( 'Email the site admin address when an action waits for approval.', 'sitereins' ) ),
			'log_args'         => array( __( 'Log arguments', 'sitereins' ), __( 'Store what agents sent with each call in the activity log. Values of fields that look like passwords or keys are hidden.', 'sitereins' ) ),
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="sitereins_save_settings">
			<?php wp_nonce_field( 'sitereins_save_settings' ); ?>
			<div class="sitereins-panel">
				<table class="form-table" role="presentation">
					<?php foreach ( $toggles as $key => $text ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $text[0] ); ?></th>
							<td><span class="sitereins-check"><input type="checkbox" id="sitereins-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( (bool) Plugin::setting( $key ) ); ?>><label for="sitereins-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $text[1] ); ?></label></span></td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><label for="sitereins-rate"><?php esc_html_e( 'Rate limit', 'sitereins' ); ?></label></th>
						<td><input type="number" id="sitereins-rate" name="rate_limit" min="0" max="10000" class="small-text" value="<?php echo (int) Plugin::setting( 'rate_limit' ); ?>"> <?php esc_html_e( 'requests per minute per agent (0 = no limit)', 'sitereins' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="sitereins-retention"><?php esc_html_e( 'Keep the log for', 'sitereins' ); ?></label></th>
						<td><input type="number" id="sitereins-retention" name="log_retention" min="1" max="3650" class="small-text" value="<?php echo (int) Plugin::setting( 'log_retention' ); ?>"> <?php esc_html_e( 'days', 'sitereins' ); ?></td>
					</tr>
				</table>
			</div>

			<h2><?php esc_html_e( 'Tools', 'sitereins' ); ?></h2>
			<p><?php esc_html_e( 'Untick a tool to hide it from every agent. The four API tools can do the same work as many single tools, so untick them too if an action must never be possible.', 'sitereins' ); ?></p>
			<?php foreach ( $by_group as $group => $tools ) : ?>
				<div class="sitereins-panel">
					<h3><?php echo esc_html( isset( $groups[ $group ] ) ? $groups[ $group ] : $group ); ?></h3>
					<?php foreach ( $tools as $name => $tool ) : ?>
						<div class="sitereins-tool">
							<span class="sitereins-check"><input type="checkbox" id="sitereins-tool-<?php echo esc_attr( $name ); ?>" name="tools_on[]" value="<?php echo esc_attr( $name ); ?>" <?php checked( ! in_array( $name, $disabled, true ) ); ?> <?php disabled( ! empty( $tool['always'] ) ); ?>><label for="sitereins-tool-<?php echo esc_attr( $name ); ?>"><strong><?php echo esc_html( $tool['title'] ); ?></strong> <code><?php echo esc_html( $name ); ?></code></label></span>
							<span class="sitereins-level sitereins-level-<?php echo esc_attr( $tool['level'] ); ?>"><?php echo esc_html( $levels[ $tool['level'] ] ); ?></span>
							<p class="description"><?php echo esc_html( $tool['description'] ); ?></p>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
			<?php submit_button(); ?>
		</form>
		</div>
		<?php
	}

	/**
	 * Saves settings.
	 */
	public static function save_settings() {
		self::guard();
		check_admin_referer( 'sitereins_save_settings' );
		$values = array();
		foreach ( array( 'enabled', 'oauth', 'expose_abilities', 'notify_email', 'log_args' ) as $key ) {
			$values[ $key ] = empty( $_POST[ $key ] ) ? 0 : 1;
		}
		$values['rate_limit']    = isset( $_POST['rate_limit'] ) ? min( 10000, absint( $_POST['rate_limit'] ) ) : 120;
		$values['log_retention'] = isset( $_POST['log_retention'] ) ? max( 1, min( 3650, absint( $_POST['log_retention'] ) ) ) : 30;

		$on = isset( $_POST['tools_on'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['tools_on'] ) ) : array();
		$disabled = array();
		foreach ( Tools::all() as $name => $tool ) {
			if ( empty( $tool['always'] ) && ! in_array( $name, $on, true ) ) {
				$disabled[] = $name;
			}
		}
		$values['disabled_tools'] = $disabled;
		Plugin::save_settings( $values );
		self::back( 'sitereins-settings', array( 'sitereins_notice' => 'saved' ) );
	}

	/**
	 * "5 minutes ago" from a GMT datetime.
	 *
	 * @param string $gmt GMT datetime.
	 * @return string
	 */
	private static function ago( $gmt ) {
		$time = strtotime( $gmt . ' UTC' );
		if ( ! $time ) {
			return '';
		}
		/* translators: %s: time span such as "5 mins". */
		return sprintf( __( '%s ago', 'sitereins' ), human_time_diff( $time, time() ) );
	}
}
