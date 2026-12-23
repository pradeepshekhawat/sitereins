<?php
/**
 * Read-only tools about WordPress, plugin and theme updates. Agents cannot
 * install updates.
 *
 * @package SiteReins
 */

namespace SiteReins\Tools;

use SiteReins\Updates;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Update tools.
 */
class Update_Tools {

	const CAPS = array(
		'core'   => 'update_core',
		'plugin' => 'update_plugins',
		'theme'  => 'update_themes',
	);

	/**
	 * Tool definitions.
	 *
	 * @return array
	 */
	public static function tools() {
		$c = __CLASS__;
		return array(
			'list_updates'        => array(
				'title'       => 'List available updates',
				'description' => 'Lists available WordPress, plugin and theme updates with the installed and the new version. Installing them is up to a site admin in wp-admin.',
				'group'       => 'extensions',
				'level'       => 'read',
				'callback'    => array( $c, 'list_updates' ),
			),
			'list_update_history' => array(
				'title'       => 'Update history',
				'description' => 'Past WordPress, plugin and theme updates, newest first: old and new version, date, result and who ran them.',
				'group'       => 'extensions',
				'level'       => 'read',
				'input'       => array(
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 20,
					),
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
				),
				'callback'    => array( $c, 'history' ),
			),
		);
	}

	/**
	 * Whether the user may update a type.
	 *
	 * @param string $type Type.
	 * @return bool
	 */
	private static function may( $type ) {
		return isset( self::CAPS[ $type ] ) && current_user_can( self::CAPS[ $type ] );
	}

	/**
	 * Error for a user who may not see updates.
	 *
	 * @return WP_Error
	 */
	private static function refused() {
		return new WP_Error( 'sitereins_forbidden', __( 'The connected user may not manage updates, or file changes are switched off on this site.', 'sitereins' ) );
	}

	/**
	 * Available updates.
	 *
	 * @return array|WP_Error
	 */
	public static function list_updates() {
		if ( ! array_filter( array_keys( self::CAPS ), array( __CLASS__, 'may' ) ) ) {
			return self::refused();
		}
		$rows = array();
		foreach ( Updates::available() as $row ) {
			if ( self::may( $row['type'] ) ) {
				$row['php_ok'] = '' === $row['requires_php'] || is_php_version_compatible( $row['requires_php'] );
				$rows[]        = $row;
			}
		}
		return array(
			'count'   => count( $rows ),
			'updates' => $rows,
		);
	}

	/**
	 * Update history.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function history( array $a ) {
		if ( ! array_filter( array_keys( self::CAPS ), array( __CLASS__, 'may' ) ) ) {
			return self::refused();
		}
		$data = Updates::history( $a['page'], $a['per_page'] );
		foreach ( $data['rows'] as $row ) {
			unset( $row->id );
			$row->created .= ' UTC';
		}
		return array(
			'total'   => $data['total'],
			'history' => $data['rows'],
		);
	}
}
