<?php
/**
 * MCP resources and prompts.
 *
 * @package SiteReins
 */

namespace SiteReins;

defined( 'ABSPATH' ) || exit;

/**
 * Resources and prompts.
 */
class Resources {

	/**
	 * Fixed resources.
	 *
	 * @return array
	 */
	public static function all() {
		return array(
			array(
				'uri'         => 'wordpress://site/info',
				'name'        => 'site-info',
				'title'       => __( 'Site info', 'sitereins' ),
				'description' => __( 'Name, URL, versions, theme and content counts of this site.', 'sitereins' ),
				'mimeType'    => 'application/json',
			),
		);
	}

	/**
	 * Resource templates.
	 *
	 * @return array
	 */
	public static function templates() {
		return array(
			array(
				'uriTemplate' => 'wordpress://post/{id}',
				'name'        => 'post',
				'title'       => __( 'Post or page', 'sitereins' ),
				'description' => __( 'A post or page by id, as JSON.', 'sitereins' ),
				'mimeType'    => 'application/json',
			),
		);
	}

	/**
	 * Reads a resource.
	 *
	 * @param string $uri   URI.
	 * @param object $agent Agent.
	 * @return array|\WP_Error
	 */
	public static function read( $uri, $agent ) {
		if ( 'wordpress://site/info' === $uri ) {
			$data = Tools\Core::site_info();
		} elseif ( preg_match( '#^wordpress://post/(\d+)$#', $uri, $m ) ) {
			$place = Tools\Core::area_of( array( 'id' => (int) $m[1] ) ) + array(
				'group' => 'content',
				'level' => 'read',
			);
			if ( ! Agents::can_use( $agent, $place ) ) {
				return new \WP_Error( 'sitereins_forbidden', __( 'This connection may not read content.', 'sitereins' ) );
			}
			$data = Tools\Core::get_post( array( 'id' => (int) $m[1] ) );
		} else {
			return new \WP_Error( 'sitereins_no_resource', __( 'Resource not found.', 'sitereins' ) );
		}
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return array(
			array(
				'uri'      => $uri,
				'mimeType' => 'application/json',
				'text'     => wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			),
		);
	}

	/**
	 * Prompt definitions.
	 *
	 * @return array
	 */
	private static function prompt_defs() {
		return array(
			'write_post'     => array(
				'title'       => __( 'Write a blog post', 'sitereins' ),
				'description' => __( 'Drafts a post in the site\'s voice and saves it as a draft.', 'sitereins' ),
				'arguments'   => array(
					array(
						'name'        => 'topic',
						'description' => __( 'What the post is about.', 'sitereins' ),
						'required'    => true,
					),
				),
				'text'        => 'Read get_site_info and the 5 latest posts with list_posts and get_post to learn the site\'s voice, categories and length. Then write a post about: {topic}. Use existing categories where they fit, and save it with create_post as a draft. Reply with the draft link.',
			),
			'content_review' => array(
				'title'       => __( 'Review site content', 'sitereins' ),
				'description' => __( 'Finds stale, thin or uncategorised content and suggests fixes without changing anything.', 'sitereins' ),
				'arguments'   => array(),
				'text'        => 'Use list_posts (posts and pages, 100 per page) to review published content. List: posts not modified in over a year, posts in Uncategorized, very short posts, and drafts older than 30 days. Suggest a fix for each. Do not change anything.',
			),
			'moderate_comments' => array(
				'title'       => __( 'Moderate pending comments', 'sitereins' ),
				'description' => __( 'Sorts the pending comments into approve, spam and needs-a-human.', 'sitereins' ),
				'arguments'   => array(),
				'text'        => 'Use list_comments with status "hold". Sort each comment into approve, spam or needs a human, with a one-line reason. Show the list and ask before calling moderate_comment.',
			),
		);
	}

	/**
	 * Prompts for prompts/list.
	 *
	 * @return array
	 */
	public static function prompts() {
		$out = array();
		foreach ( self::prompt_defs() as $name => $def ) {
			$out[] = array(
				'name'        => $name,
				'title'       => $def['title'],
				'description' => $def['description'],
				'arguments'   => $def['arguments'],
			);
		}
		return $out;
	}

	/**
	 * One prompt.
	 *
	 * @param string $name Name.
	 * @param array  $args Arguments.
	 * @return array|\WP_Error
	 */
	public static function get_prompt( $name, array $args ) {
		$defs = self::prompt_defs();
		if ( ! isset( $defs[ $name ] ) ) {
			return new \WP_Error( 'sitereins_no_prompt', __( 'Unknown prompt.', 'sitereins' ) );
		}
		$text = $defs[ $name ]['text'];
		foreach ( $defs[ $name ]['arguments'] as $arg ) {
			$value = isset( $args[ $arg['name'] ] ) ? sanitize_text_field( (string) $args[ $arg['name'] ] ) : '';
			if ( '' === $value && ! empty( $arg['required'] ) ) {
				/* translators: %s: argument name. */
				return new \WP_Error( 'sitereins_prompt_arg', sprintf( __( 'Missing argument: %s', 'sitereins' ), $arg['name'] ) );
			}
			$text = str_replace( '{' . $arg['name'] . '}', $value, $text );
		}
		return array(
			'description' => $defs[ $name ]['description'],
			'messages'    => array(
				array(
					'role'    => 'user',
					'content' => array(
						'type' => 'text',
						'text' => $text,
					),
				),
			),
		);
	}
}
