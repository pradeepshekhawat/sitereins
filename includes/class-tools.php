<?php
/**
 * Tool registry: built-in tools, WooCommerce tools, WordPress abilities
 * and tools added by other code through the sitereins_tools filter.
 *
 * @package SiteReins
 */

namespace SiteReins;

defined( 'ABSPATH' ) || exit;

/**
 * Tool registry.
 */
class Tools {

	/**
	 * Cached tool list.
	 *
	 * @var array|null
	 */
	private static $tools = null;

	/**
	 * All tools, keyed by name, before per-agent filtering.
	 *
	 * Each tool: name, title, description, group, level (read|write|high),
	 * input (JSON Schema properties), required, callback, always (optional).
	 *
	 * @return array
	 */
	public static function all() {
		if ( null !== self::$tools ) {
			return self::$tools;
		}
		$tools = array_merge( Tools\Core::tools(), Tools\Woo::tools(), Tools\Api::tools(), Tools\Update_Tools::tools(), self::ability_tools() );

		/**
		 * Filters the MCP tools. Add your own tool with a unique name:
		 *
		 *     $tools['my_tool'] = array(
		 *         'title'       => 'My tool',
		 *         'description' => 'What it does and when to use it.',
		 *         'group'       => 'content',
		 *         'level'       => 'read',
		 *         'input'       => array( 'id' => array( 'type' => 'integer' ) ),
		 *         'required'    => array( 'id' ),
		 *         'callback'    => function ( array $args ) { return array( 'ok' => true ); },
		 *     );
		 *
		 * @param array $tools Tools keyed by name.
		 */
		$tools = apply_filters( 'sitereins_tools', $tools );

		$clean = array();
		foreach ( (array) $tools as $name => $tool ) {
			if ( ! is_array( $tool ) || empty( $tool['callback'] ) || ! is_callable( $tool['callback'] ) ) {
				continue;
			}
			$name = preg_replace( '/[^A-Za-z0-9_\-]/', '_', (string) $name );
			$name = substr( $name, 0, 64 );
			$clean[ $name ] = wp_parse_args(
				$tool,
				array(
					'name'        => $name,
					'title'       => $name,
					'description' => '',
					'group'       => 'site',
					'level'       => 'read',
					'input'       => array(),
					'required'    => array(),
					'always'      => false,
				)
			);
			$clean[ $name ]['name'] = $name;
			if ( ! in_array( $clean[ $name ]['level'], Agents::LEVELS, true ) ) {
				$clean[ $name ]['level'] = 'high';
			}
		}
		self::$tools = $clean;
		return self::$tools;
	}

	/**
	 * Tools switched on in settings.
	 *
	 * @return array
	 */
	public static function enabled() {
		$disabled = (array) Plugin::setting( 'disabled_tools' );
		return array_diff_key( self::all(), array_flip( $disabled ) );
	}

	/**
	 * Tools one agent may see and call.
	 *
	 * @param object $agent Agent.
	 * @return array
	 */
	public static function for_agent( $agent ) {
		return array_filter(
			self::enabled(),
			static function ( $tool ) use ( $agent ) {
				return Agents::can_use( $agent, $tool );
			}
		);
	}

	/**
	 * The JSON Schema for a tool's input.
	 *
	 * @param array $tool Tool.
	 * @return array
	 */
	public static function schema( array $tool ) {
		$schema = array(
			'type'       => 'object',
			'properties' => $tool['input'] ? $tool['input'] : new \stdClass(),
		);
		if ( $tool['required'] ) {
			$schema['required'] = array_values( $tool['required'] );
		}
		return $schema;
	}

	/**
	 * The MCP description of a tool for tools/list.
	 *
	 * @param array $tool Tool.
	 * @return array
	 */
	public static function describe( array $tool ) {
		return array(
			'name'        => $tool['name'],
			'title'       => $tool['title'],
			'description' => $tool['description'],
			'inputSchema' => self::schema( $tool ),
			'annotations' => array(
				'title'           => $tool['title'],
				'readOnlyHint'    => 'read' === $tool['level'],
				'destructiveHint' => 'high' === $tool['level'],
				'idempotentHint'  => 'read' === $tool['level'],
				'openWorldHint'   => false,
			),
		);
	}

	/**
	 * Settles the area and level of one call. Most tools have fixed ones; a
	 * tool with a "resolve" callback gets them from the arguments. Permission
	 * and approval checks must use the tool this returns.
	 *
	 * @param array $tool Tool.
	 * @param mixed $args Arguments.
	 * @return array|\WP_Error
	 */
	public static function resolve( array $tool, $args ) {
		if ( empty( $tool['resolve'] ) ) {
			return $tool;
		}
		$place = call_user_func( $tool['resolve'], is_array( $args ) ? $args : array() );
		return is_wp_error( $place ) ? $place : array_merge( $tool, $place );
	}

	/**
	 * Validates arguments and runs a tool as the current user.
	 *
	 * @param array $tool Tool.
	 * @param mixed $args Arguments.
	 * @return mixed|\WP_Error
	 */
	public static function run( array $tool, $args ) {
		if ( null === $args || array() === $args ) {
			$args = array();
		}
		if ( ! is_array( $args ) ) {
			return new \WP_Error( 'sitereins_bad_args', __( 'Arguments must be an object.', 'sitereins' ) );
		}
		$schema = self::schema( $tool );
		if ( $schema['properties'] instanceof \stdClass ) {
			$schema['properties'] = array();
		}
		$valid = rest_validate_value_from_schema( $args, $schema, 'arguments' );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$args = rest_sanitize_value_from_schema( $args, $schema, 'arguments' );
		if ( is_wp_error( $args ) ) {
			return $args;
		}
		foreach ( $schema['properties'] as $key => $prop ) {
			if ( ! array_key_exists( $key, $args ) && is_array( $prop ) && array_key_exists( 'default', $prop ) ) {
				$args[ $key ] = $prop['default'];
			}
		}
		try {
			return call_user_func( $tool['callback'], (array) $args );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'sitereins_tool_failed', $e->getMessage() );
		}
	}

	/**
	 * Tools made from abilities registered with the WordPress Abilities API.
	 *
	 * @return array
	 */
	private static function ability_tools() {
		if ( ! function_exists( 'wp_get_abilities' ) || ! Plugin::setting( 'expose_abilities' ) ) {
			return array();
		}
		$tools = array();
		foreach ( wp_get_abilities() as $ability ) {
			$meta   = $ability->get_meta();
			$public = ! empty( $meta['public'] ) || ! empty( $meta['show_in_rest'] ) || ! empty( $meta['mcp']['public'] );
			// WordPress and WooCommerce abilities repeat the built-in and API tools, but
			// would skip their areas: an agent kept out of WooCommerce could read orders.
			if ( preg_match( '#^(core|woocommerce)/#', $ability->get_name() ) ) {
				$public = false;
			}
			/**
			 * Filters whether an ability is offered to AI agents.
			 *
			 * @param bool        $public  Default: abilities marked public or shown in REST.
			 *                              Those of WordPress and WooCommerce are off.
			 * @param \WP_Ability $ability The ability.
			 */
			if ( ! apply_filters( 'sitereins_expose_ability', $public, $ability ) ) {
				continue;
			}
			$notes = isset( $meta['annotations'] ) ? (array) $meta['annotations'] : array();
			$level = 'write';
			if ( ! empty( $notes['readonly'] ) ) {
				$level = 'read';
			} elseif ( ! empty( $notes['destructive'] ) ) {
				$level = 'high';
			}

			$schema  = $ability->get_input_schema();
			$wrapped = false;
			$input   = array();
			$req     = array();
			if ( isset( $schema['type'] ) && 'object' === $schema['type'] ) {
				$input = isset( $schema['properties'] ) ? (array) $schema['properties'] : array();
				$req   = isset( $schema['required'] ) && is_array( $schema['required'] ) ? $schema['required'] : array();
			} elseif ( ! empty( $schema ) ) {
				$wrapped = true;
				$input   = array( 'input' => $schema );
				$req     = array( 'input' );
			}

			$name           = 'ability__' . str_replace( array( '/', '-' ), array( '__', '_' ), $ability->get_name() );
			$ability_name   = $ability->get_name();
			$tools[ $name ] = array(
				'title'       => $ability->get_label(),
				'description' => $ability->get_description() . ' ' . sprintf( '(WordPress ability %s)', $ability_name ),
				'group'       => 'abilities',
				'level'       => $level,
				'input'       => $input,
				'required'    => $req,
				'callback'    => static function ( array $args ) use ( $ability_name, $wrapped ) {
					$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( $ability_name ) : null;
					if ( ! $ability ) {
						return new \WP_Error( 'sitereins_no_ability', __( 'This ability is no longer available.', 'sitereins' ) );
					}
					$input = $wrapped ? ( isset( $args['input'] ) ? $args['input'] : null ) : ( $args ? $args : null );
					return $ability->execute( $input );
				},
			);
		}
		return $tools;
	}
}
