<?php
/**
 * Plugin Name:       SiteReins – MCP Server & AI Agent Control
 * Plugin URI:        https://github.com/pradeepshekhawat/sitereins
 * Description:       Turns your site into an MCP server that Claude, ChatGPT, Cursor, VS Code, Gemini and any other MCP client can use, with per-agent permissions, an approval queue for risky actions and a full activity log.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            robustdecoders
 * Author URI:        https://robustdecoders.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sitereins
 *
 * @package SiteReins
 */

defined( 'ABSPATH' ) || exit;

define( 'SITEREINS_VERSION', '0.1.0' );
define( 'SITEREINS_FILE', __FILE__ );
define( 'SITEREINS_DIR', plugin_dir_path( __FILE__ ) );
define( 'SITEREINS_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'SiteReins\\' ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( 'SiteReins\\' ) );
		$parts    = explode( '\\', $relative );
		$base     = array_pop( $parts );
		$file     = 'class-' . strtolower( str_replace( '_', '-', $base ) ) . '.php';
		$dir      = $parts ? strtolower( implode( '/', $parts ) ) . '/' : '';
		$path     = SITEREINS_DIR . 'includes/' . $dir . $file;
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);

register_activation_hook( __FILE__, array( 'SiteReins\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SiteReins\\Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'SiteReins\\Plugin', 'boot' ) );
