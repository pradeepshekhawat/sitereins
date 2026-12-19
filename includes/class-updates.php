<?php
/**
 * Update history: every WordPress, plugin and theme update on the site,
 * whoever started it, with the old and the new version.
 *
 * @package SiteReins
 */

namespace SiteReins;

use WP_Error;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom table.

/**
 * Records updates as WordPress installs them.
 */
class Updates {

	/**
	 * Who runs the current update: agent and approved_by. Set around a run.
	 *
	 * @var array|null
	 */
	public static $context = null;

	/**
	 * Ids of the history rows added in this request, by "type:item".
	 *
	 * @var array
	 */
	public static $recorded = array();

	/**
	 * Versions before the update, by "type:item".
	 *
	 * @var array
	 */
	private static $before = array();

	/**
	 * The WordPress version this request started with.
	 *
	 * @var string
	 */
	private static $core_before = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		self::$core_before = (string) $GLOBALS['wp_version'];
		add_filter( 'upgrader_pre_install', array( __CLASS__, 'remember' ), 1, 2 );
		add_filter( 'upgrader_install_package_result', array( __CLASS__, 'package_done' ), PHP_INT_MAX, 2 );
		add_action( '_core_updated_successfully', array( __CLASS__, 'core_done' ) );
	}

	/**
	 * The plugin or theme an upgrader run is about. Fresh installs have none.
	 *
	 * @param mixed $extra Upgrader hook data.
	 * @return array type and item, or empty.
	 */
	private static function target( $extra ) {
		foreach ( array( 'plugin', 'theme' ) as $type ) {
			if ( is_array( $extra ) && ! empty( $extra[ $type ] ) && is_string( $extra[ $type ] ) ) {
				return array( $type, $extra[ $type ] );
			}
		}
		return array();
	}

	/**
	 * Name and version from the file header, never from a cache.
	 *
	 * @param string $type plugin or theme.
	 * @param string $item Plugin file or theme slug.
	 * @return array name, version.
	 */
	public static function installed( $type, $item ) {
		if ( 'core' === $type ) {
			return array(
				'name'    => 'WordPress',
				'version' => (string) $GLOBALS['wp_version'],
			);
		}
		$file = 'plugin' === $type ? WP_PLUGIN_DIR . '/' . $item : get_theme_root( $item ) . '/' . $item . '/style.css';
		$data = array(
			'name'    => '',
			'version' => '',
		);
		if ( 0 === validate_file( $item ) && is_readable( $file ) ) {
			$data = get_file_data(
				$file,
				array(
					'name'    => 'plugin' === $type ? 'Plugin Name' : 'Theme Name',
					'version' => 'Version',
				)
			);
		}
		$data['name'] = '' !== $data['name'] ? $data['name'] : $item;
		return $data;
	}

	/**
	 * Notes the version before files are replaced.
	 *
	 * @param mixed $response Passed through.
	 * @param mixed $extra    Upgrader hook data.
	 * @return mixed
	 */
	public static function remember( $response, $extra ) {
		$target = self::target( $extra );
		if ( $target ) {
			self::$before[ implode( ':', $target ) ] = self::installed( $target[0], $target[1] );
		}
		return $response;
	}

	/**
	 * Adds a plugin or theme update to the history.
	 *
	 * @param mixed $result Result or WP_Error, passed through.
	 * @param mixed $extra  Upgrader hook data.
	 * @return mixed
	 */
	public static function package_done( $result, $extra ) {
		$target = self::target( $extra );
		$key    = implode( ':', $target );
		if ( $target && isset( self::$before[ $key ] ) ) {
			$old    = self::$before[ $key ];
			$failed = is_wp_error( $result );
			$new    = $failed ? $old : self::installed( $target[0], $target[1] );
			self::record( $target[0], $target[1], $new['name'], $old['version'], $new['version'], $failed ? 'failed' : 'ok', $failed ? $result->get_error_message() : '' );
			unset( self::$before[ $key ] );
		}
		return $result;
	}

	/**
	 * Adds a WordPress update to the history.
	 *
	 * @param string $version New version.
	 */
	public static function core_done( $version ) {
		self::record( 'core', 'wordpress', 'WordPress', self::$core_before, (string) $version, 'ok' );
	}

	/**
	 * Who started the update.
	 *
	 * @return array source, actor, approved_by.
	 */
	private static function who() {
		if ( self::$context ) {
			return array( 'agent', self::$context['agent'], self::$context['approved_by'] );
		}
		if ( Approvals::$current_agent ) {
			return array( 'agent', Approvals::$current_agent->name, '' );
		}
		if ( wp_doing_cron() || doing_action( 'wp_maybe_auto_update' ) ) {
			return array( 'auto', '', '' );
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return array( 'cli', '', '' );
		}
		return array( 'user', wp_get_current_user()->user_login, '' );
	}

	/**
	 * Adds a history row.
	 *
	 * @param string $type    core, plugin or theme.
	 * @param string $item    Plugin file, theme slug or "wordpress".
	 * @param string $name    Name.
	 * @param string $from    Old version.
	 * @param string $to      New version.
	 * @param string $status  ok, warning or failed.
	 * @param string $message Message.
	 */
	public static function record( $type, $item, $name, $from, $to, $status, $message = '' ) {
		global $wpdb;
		list( $source, $actor, $approved_by ) = self::who();
		$wpdb->insert(
			Plugin::table( 'updates' ),
			array(
				'created'      => current_time( 'mysql', true ),
				'type'         => $type,
				'item'         => mb_substr( $item, 0, 190 ),
				'name'         => mb_substr( wp_strip_all_tags( $name ), 0, 190 ),
				'from_version' => mb_substr( $from, 0, 50 ),
				'to_version'   => mb_substr( $to, 0, 50 ),
				'status'       => $status,
				'message'      => mb_substr( wp_strip_all_tags( $message ), 0, 1000 ),
				'source'       => $source,
				'actor'        => mb_substr( (string) $actor, 0, 190 ),
				'approved_by'  => mb_substr( (string) $approved_by, 0, 60 ),
			)
		);
		self::$recorded[ $type . ':' . $item ] = (int) $wpdb->insert_id;
	}

	/**
	 * Marks updates of this request after a failed site check.
	 *
	 * @param string $message Message.
	 */
	public static function warn( $message ) {
		global $wpdb;
		foreach ( self::$recorded as $id ) {
			$wpdb->update(
				Plugin::table( 'updates' ),
				array(
					'status'  => 'warning',
					'message' => $message,
				),
				array(
					'id'     => $id,
					'status' => 'ok',
				)
			);
		}
	}

	/**
	 * A page of the history, newest first.
	 *
	 * @param int $page     Page.
	 * @param int $per_page Rows per page.
	 * @return array rows, total.
	 */
	public static function history( $page, $per_page ) {
		global $wpdb;
		$table = Plugin::table( 'updates' );
		return array(
			'rows'  => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $per_page, ( max( 1, $page ) - 1 ) * $per_page ) ),
			'total' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ),
		);
	}

	/**
	 * Updates WordPress knows about, from its own stored checks.
	 *
	 * @return array Rows keyed by "type:item": type, item, name, from, to, requires_php.
	 */
	public static function available() {
		$out  = array();
		$core = self::core_offer();
		if ( $core ) {
			$out['core:wordpress'] = array(
				'type'         => 'core',
				'item'         => 'wordpress',
				'name'         => 'WordPress',
				'from'         => (string) $GLOBALS['wp_version'],
				'to'           => (string) $core->current,
				'requires_php' => isset( $core->php_version ) ? (string) $core->php_version : '',
			);
		}
		foreach ( array( 'plugin', 'theme' ) as $type ) {
			$known = get_site_transient( 'update_' . $type . 's' );
			foreach ( isset( $known->response ) ? (array) $known->response : array() as $item => $offer ) {
				$offer = (array) $offer;
				$now   = self::installed( $type, $item );
				if ( '' === $now['version'] || empty( $offer['new_version'] ) || version_compare( $now['version'], $offer['new_version'], '>=' ) ) {
					continue;
				}
				$out[ $type . ':' . $item ] = array(
					'type'         => $type,
					'item'         => $item,
					'name'         => $now['name'],
					'from'         => $now['version'],
					'to'           => (string) $offer['new_version'],
					'requires_php' => ! empty( $offer['requires_php'] ) ? (string) $offer['requires_php'] : '',
				);
			}
		}
		return $out;
	}

	/**
	 * The WordPress update on offer.
	 *
	 * @return object|null
	 */
	public static function core_offer() {
		$known = get_site_transient( 'update_core' );
		foreach ( isset( $known->updates ) ? (array) $known->updates : array() as $offer ) {
			if ( isset( $offer->response, $offer->current ) && 'upgrade' === $offer->response && version_compare( $GLOBALS['wp_version'], $offer->current, '<' ) ) {
				return $offer;
			}
		}
		return null;
	}

	/**
	 * Asks WordPress.org for new versions, the way WordPress itself does.
	 */
	public static function refresh() {
		require_once ABSPATH . 'wp-admin/includes/update.php';
		wp_version_check();
		wp_update_plugins();
		wp_update_themes();
	}

	/**
	 * The keys a call asks for.
	 *
	 * @param array $args type, items.
	 * @return array
	 */
	public static function wanted( array $args ) {
		$type = isset( $args['type'] ) && is_string( $args['type'] ) ? $args['type'] : '';
		if ( 'core' === $type ) {
			return array( 'core:wordpress' );
		}
		$keys = array();
		foreach ( isset( $args['items'] ) ? (array) $args['items'] : array() as $item ) {
			if ( is_string( $item ) ) {
				$keys[] = $type . ':' . $item;
			}
		}
		return array_values( array_unique( $keys ) );
	}

	/**
	 * HTTP status of the home page, or 0 when the site cannot reach itself.
	 *
	 * @return int
	 */
	public static function site_status() {
		$reply = wp_remote_get(
			add_query_arg( 'sitereins_check', wp_rand(), home_url( '/' ) ),
			array(
				'timeout'   => 20,
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
			)
		);
		return is_wp_error( $reply ) ? 0 : (int) wp_remote_retrieve_response_code( $reply );
	}

	/**
	 * Installs updates.
	 *
	 * @param string $type  core, plugin or theme.
	 * @param array  $items Plugin files or theme slugs.
	 * @return array Error messages by item; empty string means no error.
	 */
	public static function install( $type, array $items ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		// This would print progress text into the reply. WordPress updates the
		// translations on its own schedule instead.
		remove_action( 'upgrader_process_complete', array( 'Language_Pack_Upgrader', 'async_upgrade' ), 20 );

		$skin = new \WP_Ajax_Upgrader_Skin();
		ob_start();
		if ( 'core' === $type ) {
			$offer   = self::core_offer();
			$results = array( 'wordpress' => $offer ? ( new \Core_Upgrader( $skin ) )->upgrade( $offer ) : true );
		} else {
			$upgrader = 'plugin' === $type ? new \Plugin_Upgrader( $skin ) : new \Theme_Upgrader( $skin );
			$results  = $upgrader->bulk_upgrade( $items );
		}
		ob_end_clean();

		$errors = array();
		foreach ( $items as $item ) {
			$result = is_array( $results ) && isset( $results[ $item ] ) ? $results[ $item ] : $results;
			if ( is_wp_error( $result ) ) {
				$errors[ $item ] = $result->get_error_message();
			} elseif ( false === $results ) {
				$errors[ $item ] = __( 'WordPress cannot write to its files on this server. Update from wp-admin, where you can enter FTP details.', 'sitereins' );
			} elseif ( true === $result ) {
				$errors[ $item ] = __( 'Already up to date.', 'sitereins' );
			} elseif ( ! $result || is_array( $results ) && ! isset( $results[ $item ] ) ) {
				$text            = $skin->get_error_messages();
				$errors[ $item ] = $text ? $text : __( 'The update failed.', 'sitereins' );
			} else {
				$errors[ $item ] = '';
			}
		}
		return $errors;
	}
}
