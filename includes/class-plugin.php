<?php
/**
 * Bootstrap, settings and database schema.
 *
 * @package SiteReins
 */

namespace SiteReins;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
class Plugin {

	const DB_VERSION   = '2';
	const SETTINGS_KEY = 'sitereins_settings';
	const CRON_HOOK    = 'sitereins_daily_cleanup';

	/**
	 * Hooks everything up.
	 */
	public static function boot() {
		if ( get_option( 'sitereins_db_version' ) !== self::DB_VERSION ) {
			self::install_tables();
		}

		Server::init();
		OAuth::init();
		Approvals::init();
		Updates::init();

		if ( is_admin() ) {
			Admin::init();
		}

		add_action( self::CRON_HOOK, array( __CLASS__, 'cleanup' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule_cleanup' ) );
	}

	/**
	 * Activation: tables and default settings. Nothing external is contacted.
	 */
	public static function activate() {
		self::install_tables();
		if ( false === get_option( self::SETTINGS_KEY ) ) {
			add_option( self::SETTINGS_KEY, self::default_settings(), '', false );
		}
	}

	/**
	 * Deactivation: stop the cleanup job.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Schedules the local log cleanup once an admin visits wp-admin.
	 */
	public static function schedule_cleanup() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'enabled'          => 1,
			'oauth'            => 1,
			'expose_abilities' => 1,
			'rate_limit'       => 120,
			'log_retention'    => 30,
			'log_args'         => 1,
			'notify_email'     => 1,
			'disabled_tools'   => array(),
		);
	}

	/**
	 * Reads one setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function setting( $key ) {
		$settings = wp_parse_args( (array) get_option( self::SETTINGS_KEY, array() ), self::default_settings() );
		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/**
	 * Saves settings.
	 *
	 * @param array $values New values.
	 */
	public static function save_settings( array $values ) {
		$settings = wp_parse_args( (array) get_option( self::SETTINGS_KEY, array() ), self::default_settings() );
		update_option( self::SETTINGS_KEY, array_merge( $settings, $values ), false );
	}

	/**
	 * Table names.
	 *
	 * @param string $name agents|log|requests|updates.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'sitereins_' . $name;
	}

	/**
	 * Creates or updates the tables.
	 */
	public static function install_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset  = $wpdb->get_charset_collate();
		$agents   = self::table( 'agents' );
		$log      = self::table( 'log' );
		$requests = self::table( 'requests' );
		$updates  = self::table( 'updates' );

		dbDelta(
			"CREATE TABLE {$agents} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(190) NOT NULL DEFAULT '',
				type varchar(20) NOT NULL DEFAULT 'key',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				token_hash char(64) NOT NULL DEFAULT '',
				token_hint varchar(24) NOT NULL DEFAULT '',
				token_expires datetime NULL DEFAULT NULL,
				refresh_hash char(64) NOT NULL DEFAULT '',
				refresh_expires datetime NULL DEFAULT NULL,
				client_id varchar(64) NOT NULL DEFAULT '',
				tool_groups text NULL,
				levels varchar(64) NOT NULL DEFAULT '',
				approval varchar(20) NOT NULL DEFAULT 'high',
				status varchar(20) NOT NULL DEFAULT 'active',
				created datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				last_used datetime NULL DEFAULT NULL,
				last_ip varchar(45) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY token_hash (token_hash),
				KEY refresh_hash (refresh_hash)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$log} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				agent_id bigint(20) unsigned NOT NULL DEFAULT 0,
				agent_name varchar(190) NOT NULL DEFAULT '',
				tool varchar(190) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT '',
				message text NULL,
				args longtext NULL,
				duration_ms int(10) unsigned NOT NULL DEFAULT 0,
				ip varchar(45) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY created (created),
				KEY agent_id (agent_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$requests} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				agent_id bigint(20) unsigned NOT NULL DEFAULT 0,
				tool varchar(190) NOT NULL DEFAULT '',
				args longtext NULL,
				status varchar(20) NOT NULL DEFAULT 'pending',
				result longtext NULL,
				decided_by bigint(20) unsigned NOT NULL DEFAULT 0,
				decided_at datetime NULL DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY status (status),
				KEY agent_id (agent_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$updates} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				type varchar(20) NOT NULL DEFAULT '',
				item varchar(190) NOT NULL DEFAULT '',
				name varchar(190) NOT NULL DEFAULT '',
				from_version varchar(50) NOT NULL DEFAULT '',
				to_version varchar(50) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT '',
				message text NULL,
				source varchar(20) NOT NULL DEFAULT '',
				actor varchar(190) NOT NULL DEFAULT '',
				approved_by varchar(60) NOT NULL DEFAULT '',
				PRIMARY KEY  (id)
			) {$charset};"
		);

		update_option( 'sitereins_db_version', self::DB_VERSION, false );
	}

	/**
	 * Deletes old log rows and expired approval requests.
	 */
	public static function cleanup() {
		global $wpdb;
		$days = max( 1, (int) self::setting( 'log_retention' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created < %s', self::table( 'log' ), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'expired' WHERE status = 'pending' AND created < %s", self::table( 'requests' ), gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) );
		// phpcs:enable
	}

	/**
	 * The visitor IP, for the log only.
	 *
	 * @return string
	 */
	public static function ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return (string) filter_var( $ip, FILTER_VALIDATE_IP );
	}

	/**
	 * MCP endpoint URL.
	 *
	 * @return string
	 */
	public static function endpoint() {
		return rest_url( 'sitereins/v1/mcp' );
	}
}
