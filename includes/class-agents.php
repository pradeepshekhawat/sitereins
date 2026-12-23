<?php
/**
 * Agents: who may connect, as which user, with which permissions.
 *
 * @package SiteReins
 */

namespace SiteReins;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables.

/**
 * Agent storage and permission checks.
 */
class Agents {

	const LEVELS = array( 'read', 'write', 'high' );

	/**
	 * Areas agents can only read, whatever is saved for them. Running the site
	 * itself (extensions, themes, updates, users) stays in wp-admin.
	 */
	const READ_ONLY_AREAS = array( 'site', 'users', 'extensions', 'abilities' );

	/**
	 * Tool groups with labels.
	 *
	 * @return array
	 */
	public static function groups() {
		$groups = array(
			'site'        => __( 'Site info', 'sitereins' ),
			'content'     => __( 'Posts and pages', 'sitereins' ),
			'taxonomy'    => __( 'Categories and tags', 'sitereins' ),
			'comments'    => __( 'Comments', 'sitereins' ),
			'media'       => __( 'Media', 'sitereins' ),
			'users'       => __( 'Users', 'sitereins' ),
			'settings'    => __( 'Display settings', 'sitereins' ),
			'appearance'  => __( 'Menus, widgets and templates', 'sitereins' ),
			'extensions'  => __( 'Extensions, themes and updates', 'sitereins' ),
			'woocommerce' => __( 'WooCommerce', 'sitereins' ),
			'abilities'   => __( 'Abilities from other extensions', 'sitereins' ),
		);
		/**
		 * Filters the tool groups an agent can be given.
		 *
		 * @param array $groups Slug => label.
		 */
		return apply_filters( 'sitereins_tool_groups', $groups );
	}

	/**
	 * Access levels with labels.
	 *
	 * @return array
	 */
	public static function level_labels() {
		return array(
			'read'  => __( 'Read', 'sitereins' ),
			'write' => __( 'Create and edit', 'sitereins' ),
			'high'  => __( 'Delete and high-impact changes', 'sitereins' ),
		);
	}

	/**
	 * Permission presets.
	 *
	 * @return array
	 */
	public static function presets() {
		$all     = array_keys( self::groups() );
		$edit    = array( 'read', 'write' );
		$presets = array(
			'read'   => array(
				'label'  => __( 'Read only', 'sitereins' ),
				'access' => array_fill_keys( $all, array( 'read' ) ),
			),
			'editor' => array(
				'label'  => __( 'Content editor', 'sitereins' ),
				'access' => array_fill_keys( array( 'site', 'content', 'taxonomy', 'comments', 'media' ), $edit ),
			),
		);
		if ( class_exists( 'WooCommerce' ) ) {
			$presets['store'] = array(
				'label'  => __( 'WooCommerce only', 'sitereins' ),
				'access' => array( 'woocommerce' => self::LEVELS ),
			);
		}
		$presets['admin'] = array(
			'label'  => __( 'All areas', 'sitereins' ),
			'access' => array_fill_keys( $all, self::LEVELS ),
		);
		return $presets;
	}

	/**
	 * Approval modes.
	 *
	 * @return array
	 */
	public static function approval_modes() {
		return array(
			'none'  => __( 'Never ask: run every allowed action at once', 'sitereins' ),
			'high'  => __( 'Ask me before deletes and high-impact changes', 'sitereins' ),
			'write' => __( 'Ask me before any change', 'sitereins' ),
		);
	}

	/**
	 * Hashes a token for storage.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	public static function hash( $token ) {
		return hash( 'sha256', (string) $token );
	}

	/**
	 * Makes a random token.
	 *
	 * @param string $prefix Prefix.
	 * @return string
	 */
	public static function make_token( $prefix ) {
		return $prefix . bin2hex( random_bytes( 24 ) );
	}

	/**
	 * Normalises a stored row.
	 *
	 * @param object|null $row DB row.
	 * @return object|null
	 */
	private static function hydrate( $row ) {
		if ( ! $row ) {
			return null;
		}
		$row->id          = (int) $row->id;
		$row->user_id     = (int) $row->user_id;
		$row->access      = self::clean_access( json_decode( (string) $row->tool_groups, true ), explode( ',', (string) $row->levels ) );
		$row->tool_groups = array_keys( $row->access );
		$row->levels      = self::all_levels( $row->access );
		return $row;
	}

	/**
	 * One agent by id.
	 *
	 * @param int $id Agent id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		return self::hydrate( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Plugin::table( 'agents' ), $id ) ) );
	}

	/**
	 * All agents, newest first.
	 *
	 * @param bool $include_revoked Include revoked agents.
	 * @return array
	 */
	public static function all( $include_revoked = false ) {
		global $wpdb;
		if ( $include_revoked ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC', Plugin::table( 'agents' ) ) );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'active' ORDER BY id DESC", Plugin::table( 'agents' ) ) );
		}
		return array_map( array( __CLASS__, 'hydrate' ), (array) $rows );
	}

	/**
	 * Creates an agent.
	 *
	 * @param array $data name, type, user_id, access (area => levels), approval, client_id.
	 * @return int Agent id.
	 */
	public static function create( array $data ) {
		global $wpdb;
		$access = self::clean_access( $data['access'] );
		$wpdb->insert(
			Plugin::table( 'agents' ),
			array(
				'name'        => mb_substr( sanitize_text_field( $data['name'] ), 0, 190 ),
				'type'        => isset( $data['type'] ) ? $data['type'] : 'key',
				'user_id'     => (int) $data['user_id'],
				'tool_groups' => wp_json_encode( $access ),
				'levels'      => implode( ',', self::all_levels( $access ) ),
				'approval'    => self::clean_approval( $data['approval'] ),
				'client_id'   => isset( $data['client_id'] ) ? (string) $data['client_id'] : '',
				'status'      => 'active',
				'created'     => current_time( 'mysql', true ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Updates permissions or name.
	 *
	 * @param int   $id   Agent id.
	 * @param array $data Fields.
	 */
	public static function update( $id, array $data ) {
		global $wpdb;
		$row = array();
		if ( isset( $data['name'] ) ) {
			$row['name'] = mb_substr( sanitize_text_field( $data['name'] ), 0, 190 );
		}
		if ( isset( $data['access'] ) ) {
			$access             = self::clean_access( $data['access'] );
			$row['tool_groups'] = wp_json_encode( $access );
			$row['levels']      = implode( ',', self::all_levels( $access ) );
		}
		if ( isset( $data['approval'] ) ) {
			$row['approval'] = self::clean_approval( $data['approval'] );
		}
		if ( $row ) {
			$wpdb->update( Plugin::table( 'agents' ), $row, array( 'id' => (int) $id ) );
		}
	}

	/**
	 * Revokes an agent: its tokens stop working at once.
	 *
	 * @param int $id Agent id.
	 */
	public static function revoke( $id ) {
		global $wpdb;
		$wpdb->update(
			Plugin::table( 'agents' ),
			array(
				'status'       => 'revoked',
				'token_hash'   => '',
				'refresh_hash' => '',
			),
			array( 'id' => (int) $id )
		);
	}

	/**
	 * Deletes a revoked agent row.
	 *
	 * @param int $id Agent id.
	 */
	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( Plugin::table( 'agents' ), array( 'id' => (int) $id ) );
	}

	/**
	 * Issues a new permanent access key for a key agent.
	 *
	 * @param int $id Agent id.
	 * @return string The key, shown once.
	 */
	public static function issue_key( $id ) {
		global $wpdb;
		$key = self::make_token( 'srk_' );
		$wpdb->update(
			Plugin::table( 'agents' ),
			array(
				'token_hash'    => self::hash( $key ),
				'token_hint'    => substr( $key, 0, 10 ) . '…' . substr( $key, -4 ),
				'token_expires' => null,
			),
			array( 'id' => (int) $id )
		);
		return $key;
	}

	/**
	 * Issues an OAuth access and refresh token pair.
	 *
	 * @param int $id Agent id.
	 * @return array access_token, refresh_token, expires_in.
	 */
	public static function issue_oauth_tokens( $id ) {
		global $wpdb;
		$access  = self::make_token( 'sro_' );
		$refresh = self::make_token( 'srr_' );
		$ttl     = (int) apply_filters( 'sitereins_access_token_ttl', HOUR_IN_SECONDS );
		$wpdb->update(
			Plugin::table( 'agents' ),
			array(
				'token_hash'      => self::hash( $access ),
				'token_hint'      => substr( $access, 0, 10 ) . '…' . substr( $access, -4 ),
				'token_expires'   => gmdate( 'Y-m-d H:i:s', time() + $ttl ),
				'refresh_hash'    => self::hash( $refresh ),
				'refresh_expires' => gmdate( 'Y-m-d H:i:s', time() + (int) apply_filters( 'sitereins_refresh_token_ttl', 90 * DAY_IN_SECONDS ) ),
			),
			array( 'id' => (int) $id )
		);
		return array(
			'access_token'  => $access,
			'refresh_token' => $refresh,
			'expires_in'    => $ttl,
		);
	}

	/**
	 * Finds the active agent for a bearer token.
	 *
	 * @param string $token Token.
	 * @return object|null
	 */
	public static function find_by_token( $token ) {
		global $wpdb;
		if ( ! is_string( $token ) || strlen( $token ) < 20 ) {
			return null;
		}
		$row = self::hydrate( $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE token_hash = %s AND status = 'active'", Plugin::table( 'agents' ), self::hash( $token ) ) ) );
		if ( ! $row || ! hash_equals( $row->token_hash, self::hash( $token ) ) ) {
			return null;
		}
		if ( $row->token_expires && strtotime( $row->token_expires . ' UTC' ) < time() ) {
			return null;
		}
		return $row;
	}

	/**
	 * Finds the active agent for a refresh token.
	 *
	 * @param string $token Refresh token.
	 * @return object|null
	 */
	public static function find_by_refresh( $token ) {
		global $wpdb;
		if ( ! is_string( $token ) || strlen( $token ) < 20 ) {
			return null;
		}
		$row = self::hydrate( $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE refresh_hash = %s AND status = 'active'", Plugin::table( 'agents' ), self::hash( $token ) ) ) );
		if ( ! $row || ( $row->refresh_expires && strtotime( $row->refresh_expires . ' UTC' ) < time() ) ) {
			return null;
		}
		return $row;
	}

	/**
	 * Records the last use, at most once a minute.
	 *
	 * @param object $agent Agent.
	 */
	public static function touch( $agent ) {
		global $wpdb;
		if ( $agent->last_used && strtotime( $agent->last_used . ' UTC' ) > time() - MINUTE_IN_SECONDS ) {
			return;
		}
		$wpdb->update(
			Plugin::table( 'agents' ),
			array(
				'last_used' => current_time( 'mysql', true ),
				'last_ip'   => Plugin::ip(),
			),
			array( 'id' => $agent->id )
		);
	}

	/**
	 * Counts a request against the per-minute limit.
	 *
	 * @param object $agent Agent.
	 * @return bool True when the agent is still under its limit.
	 */
	public static function within_rate_limit( $agent ) {
		$limit = (int) Plugin::setting( 'rate_limit' );
		if ( $limit <= 0 ) {
			return true;
		}
		$key   = 'sitereins_rl_' . $agent->id . '_' . gmdate( 'YmdHi' );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, 2 * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Whether the agent's permissions allow a tool. The linked user's
	 * capabilities are checked again when the tool runs.
	 *
	 * @param object $agent Agent.
	 * @param array  $tool  Tool definition.
	 * @return bool
	 */
	public static function can_use( $agent, array $tool ) {
		if ( ! empty( $tool['always'] ) ) {
			return true;
		}
		if ( '*' === $tool['group'] ) {
			// Works across areas: shown to any agent with the level. Each call is
			// checked again with its real area and level, see Tools::resolve().
			return ( in_array( $tool['level'], $agent->levels, true ) || ( 'write' === $tool['level'] && in_array( 'high', $agent->levels, true ) ) );
		}
		return isset( $agent->access[ $tool['group'] ] ) && in_array( $tool['level'], $agent->access[ $tool['group'] ], true );
	}

	/**
	 * Whether a call to this tool must wait for an admin.
	 *
	 * @param object $agent Agent.
	 * @param array  $tool  Tool definition.
	 * @return bool
	 */
	public static function needs_approval( $agent, array $tool ) {
		if ( 'read' === $tool['level'] || ! empty( $tool['always'] ) ) {
			return false;
		}
		$needs = ! empty( $tool['ask'] ) || ( 'write' === $agent->approval ) || ( 'high' === $agent->approval && 'high' === $tool['level'] );
		/**
		 * Filters whether a tool call needs an admin's approval.
		 *
		 * @param bool   $needs Whether approval is needed.
		 * @param object $agent The agent.
		 * @param array  $tool  The tool definition.
		 */
		return (bool) apply_filters( 'sitereins_needs_approval', $needs, $agent, $tool );
	}

	/**
	 * Keeps only known areas and levels, and drops areas without a level.
	 *
	 * @param mixed $access     Area => levels, or a plain list of areas as
	 *                          stored by early versions.
	 * @param array $all_levels Levels for every area of a plain list.
	 * @return array
	 */
	private static function clean_access( $access, array $all_levels = array() ) {
		$clean = array();
		foreach ( (array) $access as $group => $levels ) {
			if ( is_int( $group ) ) {
				$group  = is_string( $levels ) ? $levels : '';
				$levels = $all_levels;
			}
			$levels = array_values( array_intersect( self::LEVELS, array_filter( (array) $levels, 'is_string' ) ) );
			if ( in_array( $group, self::READ_ONLY_AREAS, true ) ) {
				$levels = array_values( array_intersect( $levels, array( 'read' ) ) );
			}
			if ( $levels && array_key_exists( $group, self::groups() ) ) {
				$clean[ $group ] = $levels;
			}
		}
		return $clean;
	}

	/**
	 * Every level used in any area.
	 *
	 * @param array $access Area => levels.
	 * @return array
	 */
	private static function all_levels( array $access ) {
		return array_values( array_intersect( self::LEVELS, $access ? array_merge( ...array_values( $access ) ) : array() ) );
	}
	/**
	 * Keeps a known approval mode.
	 *
	 * @param mixed $mode Mode.
	 * @return string
	 */
	private static function clean_approval( $mode ) {
		$mode = sanitize_key( (string) $mode );
		return array_key_exists( $mode, self::approval_modes() ) ? $mode : 'high';
	}
}
