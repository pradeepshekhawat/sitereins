<?php
/**
 * Activity log.
 *
 * @package SiteReins
 */

namespace SiteReins;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom table.

/**
 * Writes and reads the activity log.
 */
class Log {

	/**
	 * Adds a row.
	 *
	 * @param object|null $agent    Agent.
	 * @param string      $tool     Tool or event name.
	 * @param string      $status   ok|error|denied|pending|connect.
	 * @param string      $message  Short message.
	 * @param array|null  $args     Call arguments.
	 * @param int         $duration Duration in ms.
	 */
	public static function add( $agent, $tool, $status, $message = '', $args = null, $duration = 0 ) {
		global $wpdb;
		$args_json = '';
		if ( null !== $args && Plugin::setting( 'log_args' ) ) {
			$args_json = (string) wp_json_encode( self::redact( $args ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			if ( strlen( $args_json ) > 4000 ) {
				$args_json = substr( $args_json, 0, 4000 ) . '…';
			}
		}
		$wpdb->insert(
			Plugin::table( 'log' ),
			array(
				'created'     => current_time( 'mysql', true ),
				'agent_id'    => $agent ? (int) $agent->id : 0,
				'agent_name'  => $agent ? $agent->name : '',
				'tool'        => mb_substr( (string) $tool, 0, 190 ),
				'status'      => $status,
				'message'     => mb_substr( (string) $message, 0, 1000 ),
				'args'        => $args_json,
				'duration_ms' => max( 0, (int) $duration ),
				'ip'          => Plugin::ip(),
			)
		);
	}

	/**
	 * Hides values of keys that look secret.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function redact( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		foreach ( $value as $key => $item ) {
			if ( is_string( $key ) && preg_match( '/pass|secret|token|api_?key/i', $key ) ) {
				$value[ $key ] = '[hidden]';
			} else {
				$value[ $key ] = self::redact( $item );
			}
		}
		return $value;
	}

	/**
	 * Reads a page of rows.
	 *
	 * @param array $args agent_id, status, page, per_page.
	 * @return array rows, total.
	 */
	public static function query( array $args ) {
		global $wpdb;
		$table    = Plugin::table( 'log' );
		$agent_id = empty( $args['agent_id'] ) ? 0 : (int) $args['agent_id'];
		$status   = empty( $args['status'] ) ? '' : (string) $args['status'];
		$per_page = max( 1, (int) $args['per_page'] );
		$offset   = ( max( 1, (int) $args['page'] ) - 1 ) * $per_page;

		// A zero agent id or an empty status means "any".
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE ( %d = 0 OR agent_id = %d ) AND ( %s = '' OR status = %s )",
				$table,
				$agent_id,
				$agent_id,
				$status,
				$status
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ( %d = 0 OR agent_id = %d ) AND ( %s = '' OR status = %s ) ORDER BY id DESC LIMIT %d OFFSET %d",
				$table,
				$agent_id,
				$agent_id,
				$status,
				$status,
				$per_page,
				$offset
			)
		);

		return array(
			'rows'  => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * Empties the log.
	 */
	public static function clear() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', Plugin::table( 'log' ) ) );
	}
}
