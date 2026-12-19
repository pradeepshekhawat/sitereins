<?php
/**
 * Built-in WordPress tools.
 *
 * Every tool runs as the agent's linked user and checks that user's
 * capabilities, so an agent can never do more than its user could.
 *
 * @package SiteReins
 */

namespace SiteReins\Tools;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Core tools.
 */
class Core {

	/**
	 * Settings agents may read.
	 */
	const READABLE_OPTIONS = array( 'blogname', 'blogdescription', 'siteurl', 'home', 'admin_email', 'timezone_string', 'gmt_offset', 'date_format', 'time_format', 'start_of_week', 'posts_per_page', 'default_comment_status', 'comment_moderation', 'permalink_structure', 'show_on_front', 'page_on_front', 'page_for_posts', 'blog_public', 'WPLANG' );

	/**
	 * Settings agents may change.
	 */
	const WRITABLE_OPTIONS = array( 'blogname', 'blogdescription', 'timezone_string', 'date_format', 'time_format', 'start_of_week', 'posts_per_page', 'default_comment_status', 'comment_moderation', 'show_on_front', 'page_on_front', 'page_for_posts', 'blog_public' );

	/**
	 * Post types and taxonomies that belong to the store.
	 */
	const STORE_TYPES = '/^(product|shop_|pa_)/i';

	/**
	 * Tool definitions.
	 *
	 * @return array
	 */
	public static function tools() {
		$c = __CLASS__;

		$paging = array(
			'per_page' => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => 100,
				'default'     => 20,
				'description' => 'Results per page (1-100).',
			),
			'page'     => array(
				'type'    => 'integer',
				'minimum' => 1,
				'default' => 1,
			),
		);

		$post_fields = array(
			'title'          => array( 'type' => 'string' ),
			'content'        => array(
				'type'        => 'string',
				'description' => 'HTML or block markup.',
			),
			'excerpt'        => array( 'type' => 'string' ),
			'status'         => array(
				'type' => 'string',
				'enum' => array( 'draft', 'pending', 'publish', 'private', 'future' ),
			),
			'slug'           => array( 'type' => 'string' ),
			'date'           => array(
				'type'        => 'string',
				'description' => 'Publish date in site time, Y-m-d H:i:s. Use with status "future" to schedule.',
			),
			'categories'     => array(
				'type'        => 'array',
				'items'       => array( 'type' => array( 'integer', 'string' ) ),
				'description' => 'Category ids or names. Missing names are created.',
			),
			'tags'           => array(
				'type'  => 'array',
				'items' => array( 'type' => 'string' ),
			),
			'featured_media' => array(
				'type'        => 'integer',
				'description' => 'Attachment id for the featured image.',
			),
			'parent'         => array( 'type' => 'integer' ),
		);

		$tools = array(
			'sitereins_request_status' => array(
				'title'       => 'Check an approval request',
				'description' => 'Returns the status of an action that was queued for a site admin\'s approval, and its result once approved. Use the request id that the queued tool returned.',
				'group'       => 'site',
				'level'       => 'read',
				'always'      => true,
				'input'       => array( 'id' => array( 'type' => 'integer' ) ),
				'required'    => array( 'id' ),
				'callback'    => array( 'SiteReins\\Approvals', 'status_tool' ),
			),
			'get_site_info'            => array(
				'title'       => 'Get site info',
				'description' => 'Site name, URL, WordPress version, language, timezone, theme, content counts and the user this connection acts as. Call this first to learn about the site.',
				'group'       => 'site',
				'level'       => 'read',
				'always'      => true,
				'callback'    => array( $c, 'site_info' ),
			),
			'list_post_types'          => array(
				'title'       => 'List post types',
				'description' => 'Public post types (posts, pages, products, custom types) with their labels.',
				'group'       => 'content',
				'level'       => 'read',
				'callback'    => array( $c, 'list_post_types' ),
			),
			'list_posts'               => array(
				'title'       => 'List posts',
				'description' => 'Lists posts, pages or any public post type, with filters. Returns ids, titles, status, dates and links, not full content.',
				'group'       => 'content',
				'level'       => 'read',
				'input'       => array_merge(
					array(
						'post_type' => array(
							'type'    => 'string',
							'default' => 'post',
						),
						'status'    => array(
							'type'        => 'string',
							'enum'        => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash', 'any' ),
							'default'     => 'publish',
							'description' => 'Non-published statuses need edit rights.',
						),
						'search'    => array( 'type' => 'string' ),
						'category'  => array(
							'type'        => 'string',
							'description' => 'Category slug.',
						),
						'tag'       => array(
							'type'        => 'string',
							'description' => 'Tag slug.',
						),
						'author'    => array( 'type' => 'integer' ),
						'orderby'   => array(
							'type'    => 'string',
							'enum'    => array( 'date', 'modified', 'title', 'menu_order', 'ID' ),
							'default' => 'date',
						),
						'order'     => array(
							'type'    => 'string',
							'enum'    => array( 'ASC', 'DESC' ),
							'default' => 'DESC',
						),
					),
					$paging
				),
				'callback'    => array( $c, 'list_posts' ),
			),
			'get_post'                 => array(
				'title'       => 'Get a post',
				'description' => 'Full post or page by id: title, raw content, excerpt, status, categories, tags, featured image, link.',
				'group'       => 'content',
				'level'       => 'read',
				'input'       => array( 'id' => array( 'type' => 'integer' ) ),
				'required'    => array( 'id' ),
				'callback'    => array( $c, 'get_post' ),
			),
			'search_content'           => array(
				'title'       => 'Search content',
				'description' => 'Searches published content across all public post types.',
				'group'       => 'content',
				'level'       => 'read',
				'input'       => array(
					'query'    => array( 'type' => 'string' ),
					'per_page' => $paging['per_page'],
				),
				'required'    => array( 'query' ),
				'callback'    => array( $c, 'search_content' ),
			),
			'create_post'              => array(
				'title'       => 'Create a post',
				'description' => 'Creates a post, a page (post_type "page") or another post type. Saved as a draft unless status is given.',
				'group'       => 'content',
				'level'       => 'write',
				'input'       => array_merge(
					array(
						'post_type' => array(
							'type'    => 'string',
							'default' => 'post',
						),
					),
					$post_fields
				),
				'required'    => array( 'title' ),
				'callback'    => array( $c, 'create_post' ),
			),
			'update_post'              => array(
				'title'       => 'Update a post',
				'description' => 'Changes fields of an existing post or page. Only the fields you send change.',
				'group'       => 'content',
				'level'       => 'write',
				'input'       => array_merge( array( 'id' => array( 'type' => 'integer' ) ), $post_fields ),
				'required'    => array( 'id' ),
				'callback'    => array( $c, 'update_post' ),
			),
			'delete_post'              => array(
				'title'       => 'Delete a post',
				'description' => 'Moves a post or page to the trash, or deletes it for good with force=true.',
				'group'       => 'content',
				'level'       => 'high',
				'input'       => array(
					'id'    => array( 'type' => 'integer' ),
					'force' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'required'    => array( 'id' ),
				'callback'    => array( $c, 'delete_post' ),
			),
			'list_terms'               => array(
				'title'       => 'List categories, tags or terms',
				'description' => 'Lists terms of a taxonomy (category, post_tag, product_cat and others).',
				'group'       => 'taxonomy',
				'level'       => 'read',
				'input'       => array(
					'taxonomy'   => array(
						'type'    => 'string',
						'default' => 'category',
					),
					'search'     => array( 'type' => 'string' ),
					'hide_empty' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'per_page'   => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 200,
						'default' => 100,
					),
				),
				'callback'    => array( $c, 'list_terms' ),
			),
			'create_term'              => array(
				'title'       => 'Create a category, tag or term',
				'description' => 'Adds a term to a taxonomy.',
				'group'       => 'taxonomy',
				'level'       => 'write',
				'input'       => array(
					'taxonomy'    => array(
						'type'    => 'string',
						'default' => 'category',
					),
					'name'        => array( 'type' => 'string' ),
					'slug'        => array( 'type' => 'string' ),
					'description' => array( 'type' => 'string' ),
					'parent'      => array( 'type' => 'integer' ),
				),
				'required'    => array( 'name' ),
				'callback'    => array( $c, 'create_term' ),
			),
			'list_comments'            => array(
				'title'       => 'List comments',
				'description' => 'Lists comments, filtered by status or post. Status other than approve needs moderation rights.',
				'group'       => 'comments',
				'level'       => 'read',
				'input'       => array_merge(
					array(
						'status'  => array(
							'type'    => 'string',
							'enum'    => array( 'approve', 'hold', 'spam', 'trash', 'all' ),
							'default' => 'approve',
						),
						'post_id' => array( 'type' => 'integer' ),
						'search'  => array( 'type' => 'string' ),
					),
					$paging
				),
				'callback'    => array( $c, 'list_comments' ),
			),
			'moderate_comment'         => array(
				'title'       => 'Moderate a comment',
				'description' => 'Approves, unapproves, marks as spam or trashes a comment.',
				'group'       => 'comments',
				'level'       => 'write',
				'input'       => array(
					'id'     => array( 'type' => 'integer' ),
					'action' => array(
						'type' => 'string',
						'enum' => array( 'approve', 'unapprove', 'spam', 'trash' ),
					),
				),
				'required'    => array( 'id', 'action' ),
				'callback'    => array( $c, 'moderate_comment' ),
			),
			'reply_to_comment'         => array(
				'title'       => 'Reply to a comment',
				'description' => 'Posts an approved reply to a comment as the connected user.',
				'group'       => 'comments',
				'level'       => 'write',
				'input'       => array(
					'id'      => array( 'type' => 'integer' ),
					'content' => array( 'type' => 'string' ),
				),
				'required'    => array( 'id', 'content' ),
				'callback'    => array( $c, 'reply_to_comment' ),
			),
			'list_media'               => array(
				'title'       => 'List media',
				'description' => 'Lists media library items with URLs, sizes and alt text.',
				'group'       => 'media',
				'level'       => 'read',
				'input'       => array_merge(
					array(
						'search'    => array( 'type' => 'string' ),
						'mime_type' => array(
							'type'        => 'string',
							'description' => 'For example image, image/png, application/pdf.',
						),
					),
					$paging
				),
				'callback'    => array( $c, 'list_media' ),
			),
			'upload_media_from_url'    => array(
				'title'       => 'Upload media from a URL',
				'description' => 'Downloads a public image or file from a URL into the media library. Returns the new attachment id for use as featured_media.',
				'group'       => 'media',
				'level'       => 'write',
				'input'       => array(
					'url'     => array(
						'type'   => 'string',
						'format' => 'uri',
					),
					'title'   => array( 'type' => 'string' ),
					'alt'     => array( 'type' => 'string' ),
					'post_id' => array(
						'type'        => 'integer',
						'description' => 'Attach to this post.',
					),
				),
				'required'    => array( 'url' ),
				'callback'    => array( $c, 'upload_media' ),
			),
			'list_users'               => array(
				'title'       => 'List users',
				'description' => 'Lists users with roles. Needs the list_users capability.',
				'group'       => 'users',
				'level'       => 'read',
				'input'       => array_merge(
					array(
						'role'   => array( 'type' => 'string' ),
						'search' => array( 'type' => 'string' ),
					),
					$paging
				),
				'callback'    => array( $c, 'list_users' ),
			),
			'get_settings'             => array(
				'title'       => 'Get site settings',
				'description' => 'Reads general, reading and discussion settings.',
				'group'       => 'settings',
				'level'       => 'read',
				'callback'    => array( $c, 'get_settings' ),
			),
			'update_settings'          => array(
				'title'       => 'Update site settings',
				'description' => 'Changes allowed site settings: ' . implode( ', ', self::WRITABLE_OPTIONS ) . '.',
				'group'       => 'settings',
				'level'       => 'high',
				'input'       => array(
					'settings' => array(
						'type'        => 'object',
						'description' => 'Option name => new value.',
					),
				),
				'required'    => array( 'settings' ),
				'callback'    => array( $c, 'update_settings' ),
			),
			'list_extensions'          => array(
				'title'       => 'List installed extensions',
				'description' => 'Lists installed plugins with version, active state and available updates.',
				'group'       => 'extensions',
				'level'       => 'read',
				'callback'    => array( $c, 'list_extensions' ),
			),
			'toggle_extension'         => array(
				'title'       => 'Activate or deactivate an extension',
				'description' => 'Activates or deactivates an installed plugin by its file (for example akismet/akismet.php, from list_extensions).',
				'group'       => 'extensions',
				'level'       => 'high',
				'input'       => array(
					'file'   => array( 'type' => 'string' ),
					'active' => array( 'type' => 'boolean' ),
				),
				'required'    => array( 'file', 'active' ),
				'callback'    => array( $c, 'toggle_extension' ),
			),
			'list_themes'              => array(
				'title'       => 'List themes',
				'description' => 'Lists installed themes and the active one.',
				'group'       => 'extensions',
				'level'       => 'read',
				'callback'    => array( $c, 'list_themes' ),
			),
			'switch_theme'             => array(
				'title'       => 'Switch the theme',
				'description' => 'Activates an installed theme by its slug from list_themes. This changes how the whole site looks.',
				'group'       => 'extensions',
				'level'       => 'high',
				'input'       => array( 'stylesheet' => array( 'type' => 'string' ) ),
				'required'    => array( 'stylesheet' ),
				'callback'    => array( $c, 'switch_theme' ),
			),
		);
		foreach ( array( 'list_posts', 'get_post', 'create_post', 'update_post', 'delete_post', 'list_terms', 'create_term' ) as $name ) {
			$tools[ $name ]['resolve'] = array( $c, 'area_of' );
		}
		return $tools;
	}

	/**
	 * Moves calls about products, orders, coupons and their categories to the
	 * WooCommerce area, so an agent limited to posts cannot reach the store.
	 *
	 * @param array $args Tool arguments.
	 * @return array Empty to keep the area of the tool.
	 */
	public static function area_of( array $args ) {
		$names = array();
		foreach ( array( 'post_type', 'taxonomy' ) as $key ) {
			if ( isset( $args[ $key ] ) && is_string( $args[ $key ] ) ) {
				$names[] = $args[ $key ];
			}
		}
		if ( isset( $args['id'] ) && is_numeric( $args['id'] ) ) {
			$names[] = (string) get_post_type( (int) $args['id'] );
		}
		return preg_grep( self::STORE_TYPES, $names ) ? array( 'group' => 'woocommerce' ) : array();
	}

	/**
	 * Error when the user lacks a capability.
	 *
	 * @param string   $cap Capability.
	 * @param int|null $id  Object id.
	 * @return WP_Error|null
	 */
	private static function need( $cap, $id = null ) {
		$ok = null === $id ? current_user_can( $cap ) : current_user_can( $cap, $id );
		if ( $ok ) {
			return null;
		}
		$user = wp_get_current_user();
		return new WP_Error(
			'sitereins_forbidden',
			/* translators: 1: user login, 2: capability. */
			sprintf( __( 'The connected user %1$s does not have the "%2$s" capability.', 'sitereins' ), $user->user_login, $cap )
		);
	}

	/**
	 * Short post data.
	 *
	 * @param \WP_Post $post Post.
	 * @return array
	 */
	private static function post_summary( $post ) {
		return array(
			'id'       => $post->ID,
			'type'     => $post->post_type,
			'title'    => get_the_title( $post ),
			'status'   => $post->post_status,
			'date'     => $post->post_date,
			'modified' => $post->post_modified,
			'author'   => get_the_author_meta( 'display_name', $post->post_author ),
			'link'     => get_permalink( $post ),
		);
	}

	/**
	 * Site info.
	 *
	 * @return array
	 */
	public static function site_info() {
		$user   = wp_get_current_user();
		$theme  = wp_get_theme();
		$counts = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue;
			}
			$count                  = wp_count_posts( $type->name );
			$counts[ $type->name ] = isset( $count->publish ) ? (int) $count->publish : 0;
		}
		return array(
			'name'              => get_bloginfo( 'name' ),
			'description'       => get_bloginfo( 'description' ),
			'url'               => home_url( '/' ),
			'admin_url'         => admin_url(),
			'wordpress_version' => get_bloginfo( 'version' ),
			'language'          => get_locale(),
			'timezone'          => wp_timezone_string(),
			'site_time'         => current_time( 'mysql' ),
			'theme'             => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'block_theme'       => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
			'multisite'         => is_multisite(),
			'woocommerce'       => class_exists( 'WooCommerce' ),
			'published_counts'  => $counts,
			'connected_as'      => array(
				'id'           => $user->ID,
				'login'        => $user->user_login,
				'display_name' => $user->display_name,
				'roles'        => array_values( $user->roles ),
			),
		);
	}

	/**
	 * Post types.
	 *
	 * @return array
	 */
	public static function list_post_types() {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			$out[] = array(
				'name'         => $type->name,
				'label'        => $type->label,
				'hierarchical' => (bool) $type->hierarchical,
				'supports'     => array_keys( get_all_post_type_supports( $type->name ) ),
				'taxonomies'   => get_object_taxonomies( $type->name ),
			);
		}
		return array( 'post_types' => $out );
	}

	/**
	 * Lists posts.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function list_posts( array $a ) {
		$type = get_post_type_object( $a['post_type'] );
		if ( ! $type ) {
			return new WP_Error( 'sitereins_bad_type', __( 'Unknown post type.', 'sitereins' ) );
		}
		if ( 'publish' !== $a['status'] ) {
			$err = self::need( $type->cap->edit_posts );
			if ( $err ) {
				return $err;
			}
		}
		$query = new \WP_Query(
			array(
				'post_type'           => $type->name,
				'post_status'         => $a['status'],
				's'                   => isset( $a['search'] ) ? $a['search'] : '',
				'category_name'       => isset( $a['category'] ) ? $a['category'] : '',
				'tag'                 => isset( $a['tag'] ) ? $a['tag'] : '',
				'author'              => isset( $a['author'] ) ? (int) $a['author'] : 0,
				'orderby'             => $a['orderby'],
				'order'               => $a['order'],
				'posts_per_page'      => $a['per_page'],
				'paged'               => $a['page'],
				'perm'                => 'readable',
				'ignore_sticky_posts' => true,
			)
		);
		return array(
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
			'page'        => $a['page'],
			'posts'       => array_map( array( __CLASS__, 'post_summary' ), $query->posts ),
		);
	}

	/**
	 * One post.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function get_post( array $a ) {
		$post = get_post( $a['id'] );
		if ( ! $post ) {
			return new WP_Error( 'sitereins_not_found', __( 'Post not found.', 'sitereins' ) );
		}
		if ( 'publish' !== $post->post_status || post_password_required( $post ) ) {
			$err = self::need( 'read_post', $post->ID );
			if ( $err ) {
				return $err;
			}
		}
		$data              = self::post_summary( $post );
		$data['slug']      = $post->post_name;
		$data['content']   = $post->post_content;
		$data['excerpt']   = $post->post_excerpt;
		$data['parent']    = $post->post_parent;
		$data['template']  = get_page_template_slug( $post );
		$data['featured']  = get_post_thumbnail_id( $post ) ? (int) get_post_thumbnail_id( $post ) : null;
		$data['terms']     = array();
		foreach ( get_object_taxonomies( $post->post_type ) as $tax ) {
			$terms = get_the_terms( $post, $tax );
			if ( $terms && ! is_wp_error( $terms ) ) {
				$data['terms'][ $tax ] = wp_list_pluck( $terms, 'name', 'term_id' );
			}
		}
		return $data;
	}

	/**
	 * Search.
	 *
	 * @param array $a Args.
	 * @return array
	 */
	public static function search_content( array $a ) {
		$types = get_post_types( array( 'exclude_from_search' => false ) );
		$agent = \SiteReins\Approvals::$current_agent;
		$store = array(
			'group' => 'woocommerce',
			'level' => 'read',
		);
		if ( ! $agent || ! \SiteReins\Agents::can_use( $agent, $store ) ) {
			$types = preg_grep( self::STORE_TYPES, $types, PREG_GREP_INVERT );
		}
		$query = new \WP_Query(
			array(
				's'              => $a['query'],
				'post_type'      => array_values( $types ),
				'post_status'    => 'publish',
				'posts_per_page' => $a['per_page'],
			)
		);
		return array(
			'total'   => (int) $query->found_posts,
			'results' => array_map( array( __CLASS__, 'post_summary' ), $query->posts ),
		);
	}

	/**
	 * Builds wp_insert_post data from tool args.
	 *
	 * @param array  $a    Args.
	 * @param string $type Post type.
	 * @return array|WP_Error
	 */
	private static function post_data( array $a, $type ) {
		$data = array();
		$map  = array(
			'title'   => 'post_title',
			'content' => 'post_content',
			'excerpt' => 'post_excerpt',
			'status'  => 'post_status',
			'slug'    => 'post_name',
			'date'    => 'post_date',
			'parent'  => 'post_parent',
		);
		foreach ( $map as $key => $field ) {
			if ( isset( $a[ $key ] ) ) {
				$data[ $field ] = $a[ $key ];
			}
		}
		$type_obj = get_post_type_object( $type );
		if ( isset( $data['post_status'] ) && in_array( $data['post_status'], array( 'publish', 'future', 'private' ), true ) ) {
			$err = self::need( $type_obj->cap->publish_posts );
			if ( $err ) {
				return $err;
			}
		}
		if ( isset( $a['categories'] ) && is_object_in_taxonomy( $type, 'category' ) ) {
			$ids = array();
			foreach ( (array) $a['categories'] as $cat ) {
				if ( is_numeric( $cat ) ) {
					$ids[] = (int) $cat;
					continue;
				}
				$term = term_exists( (string) $cat, 'category' );
				if ( ! $term && current_user_can( 'manage_categories' ) ) {
					$term = wp_insert_term( (string) $cat, 'category' );
				}
				if ( $term && ! is_wp_error( $term ) ) {
					$ids[] = (int) $term['term_id'];
				}
			}
			$data['post_category'] = $ids;
		}
		if ( isset( $a['tags'] ) && is_object_in_taxonomy( $type, 'post_tag' ) ) {
			$data['tags_input'] = array_map( 'strval', (array) $a['tags'] );
		}
		return $data;
	}

	/**
	 * Creates a post.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function create_post( array $a ) {
		$type = get_post_type_object( $a['post_type'] );
		if ( ! $type || ! $type->show_ui ) {
			return new WP_Error( 'sitereins_bad_type', __( 'Unknown post type.', 'sitereins' ) );
		}
		$err = self::need( $type->cap->create_posts );
		if ( $err ) {
			return $err;
		}
		$data = self::post_data( $a, $type->name );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$data['post_type'] = $type->name;
		if ( empty( $data['post_status'] ) ) {
			$data['post_status'] = 'draft';
		}
		$data['post_author'] = get_current_user_id();
		$id                  = wp_insert_post( wp_slash( $data ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( ! empty( $a['featured_media'] ) ) {
			set_post_thumbnail( $id, (int) $a['featured_media'] );
		}
		$post             = get_post( $id );
		$result           = self::post_summary( $post );
		$result['edit']   = get_edit_post_link( $id, 'raw' );
		$result['created'] = true;
		return $result;
	}

	/**
	 * Updates a post.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function update_post( array $a ) {
		$post = get_post( $a['id'] );
		if ( ! $post ) {
			return new WP_Error( 'sitereins_not_found', __( 'Post not found.', 'sitereins' ) );
		}
		$err = self::need( 'edit_post', $post->ID );
		if ( $err ) {
			return $err;
		}
		$data = self::post_data( $a, $post->post_type );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$data['ID'] = $post->ID;
		$id         = wp_update_post( wp_slash( $data ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( isset( $a['featured_media'] ) ) {
			if ( $a['featured_media'] ) {
				set_post_thumbnail( $id, (int) $a['featured_media'] );
			} else {
				delete_post_thumbnail( $id );
			}
		}
		$result            = self::post_summary( get_post( $id ) );
		$result['updated'] = true;
		return $result;
	}

	/**
	 * Deletes or trashes a post.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function delete_post( array $a ) {
		$post = get_post( $a['id'] );
		if ( ! $post ) {
			return new WP_Error( 'sitereins_not_found', __( 'Post not found.', 'sitereins' ) );
		}
		$err = self::need( 'delete_post', $post->ID );
		if ( $err ) {
			return $err;
		}
		$title = get_the_title( $post );
		$done  = $a['force'] ? wp_delete_post( $post->ID, true ) : wp_trash_post( $post->ID );
		if ( ! $done ) {
			return new WP_Error( 'sitereins_delete_failed', __( 'The post could not be deleted.', 'sitereins' ) );
		}
		return array(
			'id'      => $post->ID,
			'title'   => $title,
			'deleted' => (bool) $a['force'],
			'trashed' => ! $a['force'],
		);
	}

	/**
	 * Lists terms.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function list_terms( array $a ) {
		$tax = get_taxonomy( $a['taxonomy'] );
		if ( ! $tax || ( ! $tax->public && ! current_user_can( $tax->cap->manage_terms ) ) ) {
			return new WP_Error( 'sitereins_bad_taxonomy', __( 'Unknown taxonomy.', 'sitereins' ) );
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $tax->name,
				'search'     => isset( $a['search'] ) ? $a['search'] : '',
				'hide_empty' => $a['hide_empty'],
				'number'     => $a['per_page'],
			)
		);
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		$out = array();
		foreach ( $terms as $term ) {
			$out[] = array(
				'id'     => $term->term_id,
				'name'   => $term->name,
				'slug'   => $term->slug,
				'parent' => $term->parent,
				'count'  => $term->count,
			);
		}
		return array(
			'taxonomy' => $tax->name,
			'terms'    => $out,
		);
	}

	/**
	 * Creates a term.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function create_term( array $a ) {
		$tax = get_taxonomy( $a['taxonomy'] );
		if ( ! $tax ) {
			return new WP_Error( 'sitereins_bad_taxonomy', __( 'Unknown taxonomy.', 'sitereins' ) );
		}
		$err = self::need( $tax->cap->edit_terms );
		if ( $err ) {
			return $err;
		}
		$term = wp_insert_term(
			$a['name'],
			$tax->name,
			array(
				'slug'        => isset( $a['slug'] ) ? $a['slug'] : '',
				'description' => isset( $a['description'] ) ? $a['description'] : '',
				'parent'      => isset( $a['parent'] ) ? (int) $a['parent'] : 0,
			)
		);
		if ( is_wp_error( $term ) ) {
			return $term;
		}
		return array(
			'id'       => (int) $term['term_id'],
			'taxonomy' => $tax->name,
			'name'     => $a['name'],
		);
	}

	/**
	 * Lists comments.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function list_comments( array $a ) {
		$moderator = current_user_can( 'moderate_comments' );
		if ( 'approve' !== $a['status'] && ! $moderator ) {
			return self::need( 'moderate_comments' );
		}
		$args = array(
			'status' => $a['status'],
			'search' => isset( $a['search'] ) ? $a['search'] : '',
			'number' => $a['per_page'],
			'offset' => ( $a['page'] - 1 ) * $a['per_page'],
		);
		if ( ! empty( $a['post_id'] ) ) {
			$args['post_id'] = (int) $a['post_id'];
		}
		$out = array();
		foreach ( get_comments( $args ) as $comment ) {
			$row = array(
				'id'      => (int) $comment->comment_ID,
				'post_id' => (int) $comment->comment_post_ID,
				'post'    => get_the_title( $comment->comment_post_ID ),
				'author'  => $comment->comment_author,
				'date'    => $comment->comment_date,
				'status'  => wp_get_comment_status( $comment ),
				'parent'  => (int) $comment->comment_parent,
				'content' => $comment->comment_content,
			);
			if ( $moderator ) {
				$row['author_email'] = $comment->comment_author_email;
			}
			$out[] = $row;
		}
		return array( 'comments' => $out );
	}

	/**
	 * Moderates a comment.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function moderate_comment( array $a ) {
		$comment = get_comment( $a['id'] );
		if ( ! $comment ) {
			return new WP_Error( 'sitereins_not_found', __( 'Comment not found.', 'sitereins' ) );
		}
		$err = self::need( 'edit_comment', (int) $comment->comment_ID );
		if ( $err ) {
			return $err;
		}
		switch ( $a['action'] ) {
			case 'approve':
				$ok = wp_set_comment_status( $comment, 'approve' );
				break;
			case 'unapprove':
				$ok = wp_set_comment_status( $comment, 'hold' );
				break;
			case 'spam':
				$ok = wp_spam_comment( $comment );
				break;
			default:
				$ok = wp_trash_comment( $comment );
		}
		return array(
			'id'     => (int) $comment->comment_ID,
			'action' => $a['action'],
			'done'   => (bool) $ok,
		);
	}

	/**
	 * Replies to a comment.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function reply_to_comment( array $a ) {
		$parent = get_comment( $a['id'] );
		if ( ! $parent ) {
			return new WP_Error( 'sitereins_not_found', __( 'Comment not found.', 'sitereins' ) );
		}
		$err = self::need( 'moderate_comments' );
		if ( $err ) {
			return $err;
		}
		$user = wp_get_current_user();
		$id   = wp_new_comment(
			wp_slash(
				array(
					'comment_post_ID'      => (int) $parent->comment_post_ID,
					'comment_parent'       => (int) $parent->comment_ID,
					'comment_content'      => $a['content'],
					'user_id'              => $user->ID,
					'comment_author'       => $user->display_name,
					'comment_author_email' => $user->user_email,
					'comment_author_url'   => $user->user_url,
					'comment_approved'     => 1,
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return array(
			'id'   => (int) $id,
			'link' => get_comment_link( $id ),
		);
	}

	/**
	 * Lists media.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function list_media( array $a ) {
		$err = self::need( 'upload_files' );
		if ( $err ) {
			return $err;
		}
		$query = new \WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				's'              => isset( $a['search'] ) ? $a['search'] : '',
				'post_mime_type' => isset( $a['mime_type'] ) ? $a['mime_type'] : '',
				'posts_per_page' => $a['per_page'],
				'paged'          => $a['page'],
			)
		);
		$out   = array();
		foreach ( $query->posts as $post ) {
			$meta  = wp_get_attachment_metadata( $post->ID );
			$out[] = array(
				'id'     => $post->ID,
				'title'  => get_the_title( $post ),
				'url'    => wp_get_attachment_url( $post->ID ),
				'mime'   => $post->post_mime_type,
				'alt'    => get_post_meta( $post->ID, '_wp_attachment_image_alt', true ),
				'width'  => isset( $meta['width'] ) ? (int) $meta['width'] : null,
				'height' => isset( $meta['height'] ) ? (int) $meta['height'] : null,
				'date'   => $post->post_date,
			);
		}
		return array(
			'total' => (int) $query->found_posts,
			'media' => $out,
		);
	}

	/**
	 * Sideloads a file from a URL.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function upload_media( array $a ) {
		$err = self::need( 'upload_files' );
		if ( $err ) {
			return $err;
		}
		if ( ! wp_http_validate_url( $a['url'] ) ) {
			return new WP_Error( 'sitereins_bad_url', __( 'The URL must be a public http or https address.', 'sitereins' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $a['url'], 60 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		$name = basename( (string) wp_parse_url( $a['url'], PHP_URL_PATH ) );
		if ( ! $name || false === strpos( $name, '.' ) ) {
			$name = 'sitereins-upload';
		}
		$file = array(
			'name'     => sanitize_file_name( $name ),
			'tmp_name' => $tmp,
		);
		$id   = media_handle_sideload( $file, isset( $a['post_id'] ) ? (int) $a['post_id'] : 0, isset( $a['title'] ) ? $a['title'] : null );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return $id;
		}
		if ( ! empty( $a['alt'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $a['alt'] ) );
		}
		return array(
			'id'  => (int) $id,
			'url' => wp_get_attachment_url( $id ),
		);
	}

	/**
	 * Lists users.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function list_users( array $a ) {
		$err = self::need( 'list_users' );
		if ( $err ) {
			return $err;
		}
		$args = array(
			'number' => $a['per_page'],
			'paged'  => $a['page'],
		);
		if ( ! empty( $a['role'] ) ) {
			$args['role'] = $a['role'];
		}
		if ( ! empty( $a['search'] ) ) {
			$args['search'] = '*' . $a['search'] . '*';
		}
		$out = array();
		foreach ( get_users( $args ) as $user ) {
			$out[] = array(
				'id'           => $user->ID,
				'login'        => $user->user_login,
				'display_name' => $user->display_name,
				'email'        => $user->user_email,
				'roles'        => array_values( $user->roles ),
				'registered'   => $user->user_registered,
			);
		}
		return array( 'users' => $out );
	}

	/**
	 * Reads settings.
	 *
	 * @return array|WP_Error
	 */
	public static function get_settings() {
		$err = self::need( 'manage_options' );
		if ( $err ) {
			return $err;
		}
		$out = array();
		foreach ( self::READABLE_OPTIONS as $name ) {
			$out[ $name ] = get_option( $name );
		}
		return array(
			'settings' => $out,
			'writable' => self::WRITABLE_OPTIONS,
		);
	}

	/**
	 * Updates settings.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function update_settings( array $a ) {
		$err = self::need( 'manage_options' );
		if ( $err ) {
			return $err;
		}
		$changed = array();
		$skipped = array();
		foreach ( (array) $a['settings'] as $name => $value ) {
			if ( ! in_array( $name, self::WRITABLE_OPTIONS, true ) || ! is_scalar( $value ) ) {
				$skipped[] = $name;
				continue;
			}
			$old = get_option( $name );
			update_option( $name, sanitize_option( $name, $value ) );
			$changed[ $name ] = array(
				'from' => $old,
				'to'   => get_option( $name ),
			);
		}
		return array(
			'changed' => $changed,
			'skipped' => $skipped,
		);
	}

	/**
	 * Lists plugins.
	 *
	 * @return array|WP_Error
	 */
	public static function list_extensions() {
		$err = self::need( 'activate_plugins' );
		if ( $err ) {
			return $err;
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$updates = get_site_transient( 'update_plugins' );
		$out     = array();
		foreach ( get_plugins() as $file => $data ) {
			$out[] = array(
				'file'             => $file,
				'name'             => $data['Name'],
				'version'          => $data['Version'],
				'active'           => is_plugin_active( $file ),
				'update_available' => isset( $updates->response[ $file ] ) ? $updates->response[ $file ]->new_version : null,
			);
		}
		return array( 'extensions' => $out );
	}

	/**
	 * Activates or deactivates a plugin.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function toggle_extension( array $a ) {
		$err = self::need( 'activate_plugins' );
		if ( $err ) {
			return $err;
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$file = $a['file'];
		if ( ! array_key_exists( $file, get_plugins() ) ) {
			return new WP_Error( 'sitereins_not_found', __( 'No installed extension has that file.', 'sitereins' ) );
		}
		if ( plugin_basename( SITEREINS_FILE ) === $file ) {
			return new WP_Error( 'sitereins_self', __( 'SiteReins cannot change its own state.', 'sitereins' ) );
		}
		if ( $a['active'] ) {
			$result = activate_plugin( $file );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		} else {
			deactivate_plugins( $file );
		}
		return array(
			'file'   => $file,
			'active' => is_plugin_active( $file ),
		);
	}

	/**
	 * Activates a theme.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function switch_theme( array $a ) {
		$err = self::need( 'switch_themes' );
		if ( $err ) {
			return $err;
		}
		$theme = wp_get_theme( $a['stylesheet'] );
		if ( ! $theme->exists() || ! $theme->is_allowed() ) {
			return new WP_Error( 'sitereins_not_found', __( 'No installed theme has that slug.', 'sitereins' ) );
		}
		$ready = validate_theme_requirements( $theme->get_stylesheet() );
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$old = get_stylesheet();
		switch_theme( $theme->get_stylesheet() );
		return array(
			'from' => $old,
			'to'   => get_stylesheet(),
		);
	}

	/**
	 * Lists themes.
	 *
	 * @return array|WP_Error
	 */
	public static function list_themes() {
		$err = self::need( 'switch_themes' );
		if ( $err ) {
			return $err;
		}
		$active = get_stylesheet();
		$out    = array();
		foreach ( wp_get_themes() as $slug => $theme ) {
			$out[] = array(
				'slug'    => $slug,
				'name'    => $theme->get( 'Name' ),
				'version' => $theme->get( 'Version' ),
				'active'  => $slug === $active,
			);
		}
		return array( 'themes' => $out );
	}
}
