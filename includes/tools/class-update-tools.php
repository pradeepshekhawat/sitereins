<?php
/**
 * Tools for WordPress, plugin and theme updates.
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
				'description' => 'Lists available WordPress, plugin and theme updates with the installed and the new version. Set refresh=true to ask WordPress.org again first.',
				'group'       => 'extensions',
				'level'       => 'read',
				'input'       => array(
					'refresh' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'callback'    => array( $c, 'list_updates' ),
			),
			'run_updates'         => array(
				'title'       => 'Install updates',
				'description' => 'Updates WordPress itself, or plugins or themes from list_updates. Always waits for a site admin\'s approval. Put items of the same type in one call. Before you ask, tell the user what will change and suggest a backup, above all for WordPress itself and for big version jumps.',
				'group'       => 'extensions',
				'level'       => 'high',
				'ask'         => true,
				'input'       => array(
					'type'  => array(
						'type' => 'string',
						'enum' => array_keys( self::CAPS ),
					),
					'items' => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'maxItems'    => 20,
						'description' => 'The item values from list_updates: plugin files or theme slugs. Not needed for core.',
					),
				),
				'required'    => array( 'type' ),
				'check'       => array( $c, 'check' ),
				'callback'    => array( $c, 'run_updates' ),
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
	 * Error for a user, or a site, that may not update.
	 *
	 * @return WP_Error
	 */
	private static function refused() {
		return new WP_Error( 'sitereins_forbidden', __( 'The connected user may not run these updates, or file changes are switched off on this site.', 'sitereins' ) );
	}

	/**
	 * Available updates.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function list_updates( array $a ) {
		if ( ! array_filter( array_keys( self::CAPS ), array( __CLASS__, 'may' ) ) ) {
			return self::refused();
		}
		if ( $a['refresh'] ) {
			Updates::refresh();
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
	 * Checks a call before it is queued and again before it runs.
	 *
	 * @param array $a Args.
	 * @return true|WP_Error
	 */
	public static function check( array $a ) {
		$type = isset( $a['type'] ) && is_string( $a['type'] ) ? $a['type'] : '';
		if ( ! self::may( $type ) ) {
			return self::refused();
		}
		$wanted = Updates::wanted( $a );
		if ( ! $wanted ) {
			return new WP_Error( 'sitereins_bad_args', __( 'Send at least one item from list_updates.', 'sitereins' ) );
		}
		if ( in_array( 'plugin:' . plugin_basename( SITEREINS_FILE ), $wanted, true ) ) {
			return new WP_Error( 'sitereins_self', __( 'SiteReins cannot update itself. Update it in wp-admin.', 'sitereins' ) );
		}
		$available = Updates::available();
		foreach ( $wanted as $key ) {
			$item = substr( $key, strpos( $key, ':' ) + 1 );
			if ( ! isset( $available[ $key ] ) ) {
				/* translators: %s: plugin file, theme slug or "wordpress". */
				return new WP_Error( 'sitereins_no_update', sprintf( __( 'There is no update for "%s". Nothing was changed. Check list_updates.', 'sitereins' ), $item ) );
			}
			$php = $available[ $key ]['requires_php'];
			if ( '' !== $php && ! is_php_version_compatible( $php ) ) {
				/* translators: 1: name, 2: PHP version. */
				return new WP_Error( 'sitereins_php', sprintf( __( 'The update of %1$s needs PHP %2$s or newer. Nothing was changed.', 'sitereins' ), $available[ $key ]['name'], $php ) );
			}
		}
		return true;
	}

	/**
	 * Installs updates and checks that the site still loads.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function run_updates( array $a ) {
		$ready = self::check( $a );
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$type      = $a['type'];
		$available = array_intersect_key( Updates::available(), array_flip( Updates::wanted( $a ) ) );
		$items     = array_column( $available, 'item' );
		$before    = Updates::site_status();

		Updates::$recorded = array();
		ignore_user_abort( true );
		$errors = Updates::install( $type, $items );

		$rows = array();
		$done = 0;
		foreach ( $available as $key => $row ) {
			$error = $errors[ $row['item'] ];
			if ( '' !== $error && ! isset( Updates::$recorded[ $key ] ) ) {
				// It failed before WordPress touched any file, for example on download.
				Updates::record( $type, $row['item'], $row['name'], $row['from'], $row['from'], 'failed', $error );
			}
			$done  += '' === $error ? 1 : 0;
			$rows[] = array(
				'name'   => $row['name'],
				'from'   => $row['from'],
				'to'     => '' === $error ? $row['to'] : $row['from'],
				'result' => '' === $error ? 'updated' : 'failed: ' . $error,
			);
		}
		if ( ! $done ) {
			return new WP_Error( 'sitereins_update_failed', implode( ' ', array_column( $rows, 'result' ) ) );
		}

		$after = Updates::site_status();
		$check = 'The home page still loads.';
		if ( ! $after || $before >= 500 ) {
			$check = 'The home page could not be checked. Please open the site and look.';
		} elseif ( $after >= 500 ) {
			/* translators: %d: HTTP status. */
			$warning = sprintf( __( 'The home page answers with error %d since this update.', 'sitereins' ), $after );
			Updates::warn( $warning );
			$check = $warning . ' Tell the user at once. Deactivating the updated plugin, or restoring a backup, usually helps.';
		}
		return array(
			'updates'    => $rows,
			'site_check' => $check,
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
