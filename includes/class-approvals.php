<?php
/**
 * Approval queue for risky actions.
 *
 * @package SiteReins
 */

namespace SiteReins;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom tables.

/**
 * Approval requests.
 */
class Approvals {

	/**
	 * The agent of the current MCP request, used by the status tool.
	 *
	 * @var object|null
	 */
	public static $current_agent = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		// Nothing to hook yet; the admin screens call the methods below.
	}

	/**
	 * Queues a call.
	 *
	 * @param object $agent Agent.
	 * @param array  $tool  Tool.
	 * @param array  $args  Arguments.
	 * @return int Request id.
	 */
	public static function queue( $agent, array $tool, array $args ) {
		global $wpdb;
		$wpdb->insert(
			Plugin::table( 'requests' ),
			array(
				'created'  => current_time( 'mysql', true ),
				'agent_id' => $agent->id,
				'tool'     => $tool['name'],
				'args'     => wp_json_encode( $args ),
				'status'   => 'pending',
			)
		);
		$id = (int) $wpdb->insert_id;
		self::notify( $agent, $tool, $id );
		return $id;
	}

	/**
	 * Emails the site admin about a waiting request.
	 *
	 * @param object $agent Agent.
	 * @param array  $tool  Tool.
	 * @param int    $id    Request id.
	 */
	private static function notify( $agent, array $tool, $id ) {
		if ( ! Plugin::setting( 'notify_email' ) ) {
			return;
		}
		$to = get_option( 'admin_email' );
		/* translators: 1: site name, 2: agent name. */
		$subject = sprintf( __( '[%1$s] %2$s is waiting for your approval', 'sitereins' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $agent->name );
		$body    = sprintf(
			/* translators: 1: agent name, 2: tool title, 3: review URL. */
			__( "The AI agent \"%1\$s\" wants to run: %2\$s\n\nReview it here:\n%3\$s", 'sitereins' ),
			$agent->name,
			$tool['title'],
			admin_url( 'admin.php?page=sitereins-approvals#request-' . $id )
		);
		wp_mail( $to, $subject, $body );
	}

	/**
	 * One request.
	 *
	 * @param int $id Request id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Plugin::table( 'requests' ), $id ) );
	}

	/**
	 * Requests by status.
	 *
	 * @param string $status pending or anything else for decided ones.
	 * @param int    $limit  Max rows.
	 * @return array
	 */
	public static function list_requests( $status, $limit = 50 ) {
		global $wpdb;
		if ( 'pending' === $status ) {
			return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'pending' ORDER BY id ASC LIMIT %d", Plugin::table( 'requests' ), $limit ) );
		}
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status <> 'pending' ORDER BY id DESC LIMIT %d", Plugin::table( 'requests' ), $limit ) );
	}

	/**
	 * Number of waiting requests.
	 *
	 * @return int
	 */
	public static function pending_count() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'pending'", Plugin::table( 'requests' ) ) );
	}

	/**
	 * Takes a waiting request, so a double click cannot run it twice.
	 *
	 * @param int $id Request id.
	 * @return bool
	 */
	private static function claim( $id ) {
		global $wpdb;
		return 1 === $wpdb->update(
			Plugin::table( 'requests' ),
			array(
				'status'     => 'running',
				'decided_by' => get_current_user_id(),
				'decided_at' => current_time( 'mysql', true ),
			),
			array(
				'id'     => (int) $id,
				'status' => 'pending',
			)
		);
	}

	/**
	 * Approves a request and runs it as the agent's user.
	 *
	 * @param int $id Request id.
	 * @return string|\WP_Error New status.
	 */
	public static function approve( $id ) {
		$request = self::get( $id );
		if ( ! $request || 'pending' !== $request->status ) {
			return new \WP_Error( 'sitereins_not_pending', __( 'This request is no longer waiting.', 'sitereins' ) );
		}
		if ( ! self::claim( $id ) ) {
			return new \WP_Error( 'sitereins_not_pending', __( 'This request is no longer waiting.', 'sitereins' ) );
		}
		$agent = Agents::get( $request->agent_id );
		$tools = Tools::enabled();
		$args  = json_decode( (string) $request->args, true );
		$tool  = isset( $tools[ $request->tool ] ) ? Tools::resolve( $tools[ $request->tool ], $args ) : null;
		if ( ! $agent || 'active' !== $agent->status || ! $tool || is_wp_error( $tool ) || ! Agents::can_use( $agent, $tool ) ) {
			self::decide( $id, 'failed', array( 'error' => __( 'The agent or tool is no longer allowed.', 'sitereins' ) ) );
			return 'failed';
		}

		$approver = get_current_user_id();
		$start    = microtime( true );
		Updates::$context = array(
			'agent'       => $agent->name,
			'approved_by' => wp_get_current_user()->user_login,
		);
		wp_set_current_user( $agent->user_id );
		$result = Tools::run( $tool, $args );
		wp_set_current_user( $approver );
		Updates::$context = null;

		$ms = (int) ( ( microtime( true ) - $start ) * 1000 );
		if ( is_wp_error( $result ) ) {
			self::decide( $id, 'failed', array( 'error' => $result->get_error_message() ) );
			Log::add( $agent, $request->tool, 'error', $result->get_error_message(), $args, $ms );
			return 'failed';
		}
		self::decide( $id, 'approved', $result );
		/* translators: %d: request id. */
		Log::add( $agent, $request->tool, 'ok', sprintf( __( 'Approved request #%d', 'sitereins' ), $id ), $args, $ms );
		return 'approved';
	}

	/**
	 * Rejects a request.
	 *
	 * @param int $id Request id.
	 */
	public static function reject( $id ) {
		$request = self::get( $id );
		if ( $request && 'pending' === $request->status ) {
			self::decide( $id, 'rejected', null );
			$agent = Agents::get( $request->agent_id );
			/* translators: %d: request id. */
			Log::add( $agent, $request->tool, 'denied', sprintf( __( 'Rejected request #%d', 'sitereins' ), $id ) );
		}
	}

	/**
	 * Stores a decision.
	 *
	 * @param int    $id     Request id.
	 * @param string $status New status.
	 * @param mixed  $result Result.
	 */
	private static function decide( $id, $status, $result ) {
		global $wpdb;
		$request = self::get( $id );
		$wpdb->update(
			Plugin::table( 'requests' ),
			array(
				// The call is settled, so passwords in it are no longer needed.
				'args'       => $request ? wp_json_encode( Log::redact( json_decode( (string) $request->args, true ) ) ) : '',
				'status'     => $status,
				'result'     => null === $result ? null : wp_json_encode( $result ),
				'decided_by' => get_current_user_id(),
				'decided_at' => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $id )
		);
	}

	/**
	 * The sitereins_request_status tool.
	 *
	 * @param array $args Args.
	 * @return array|\WP_Error
	 */
	public static function status_tool( array $args ) {
		$request = self::get( $args['id'] );
		if ( ! $request || ! self::$current_agent || (int) $request->agent_id !== (int) self::$current_agent->id ) {
			return new \WP_Error( 'sitereins_not_found', __( 'No request with that id belongs to this connection.', 'sitereins' ) );
		}
		$messages = array(
			'pending'  => __( 'Still waiting for a site admin. Check again later.', 'sitereins' ),
			'running'  => __( 'Approved and started. If it stays like this for more than a few minutes, the server stopped it: check the site.', 'sitereins' ),
			'approved' => __( 'Approved and run. The result is included.', 'sitereins' ),
			'rejected' => __( 'A site admin rejected this action. Do not retry it unless the user asks.', 'sitereins' ),
			'failed'   => __( 'Approved, but running it failed. See the error.', 'sitereins' ),
			'expired'  => __( 'Nobody decided within 7 days, so the request expired.', 'sitereins' ),
		);
		return array(
			'id'      => (int) $request->id,
			'tool'    => $request->tool,
			'status'  => $request->status,
			'message' => isset( $messages[ $request->status ] ) ? $messages[ $request->status ] : '',
			'result'  => $request->result ? json_decode( $request->result, true ) : null,
		);
	}
}
