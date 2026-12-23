<?php
/**
 * Full requests to the MCP endpoint, the way an AI app sends them.
 *
 * @package SiteReins
 */

use SiteReins\Agents;
use SiteReins\Approvals;
use SiteReins\Log;

/**
 * Tests the MCP endpoint.
 */
class McpServerTest extends WP_UnitTestCase {

	/**
	 * Sends one JSON-RPC message.
	 *
	 * @param string $key    Access key, or an empty string.
	 * @param string $method JSON-RPC method.
	 * @param array  $params Parameters.
	 * @return WP_REST_Response
	 */
	private function send( $key, $method, array $params = array() ) {
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'POST', '/sitereins/v1/mcp' );
		$request->set_header( 'Content-Type', 'application/json' );
		if ( '' !== $key ) {
			$request->set_header( 'Authorization', 'Bearer ' . $key );
		}
		$request->set_body(
			wp_json_encode(
				array(
					'jsonrpc' => '2.0',
					'id'      => 1,
					'method'  => $method,
					'params'  => (object) $params,
				)
			)
		);
		return rest_do_request( $request );
	}

	/**
	 * Calls a tool and returns the JSON-RPC result.
	 *
	 * @param string $key  Access key.
	 * @param string $tool Tool name.
	 * @param array  $args Arguments.
	 * @return array
	 */
	private function call( $key, $tool, array $args = array() ) {
		$response = $this->send(
			$key,
			'tools/call',
			array(
				'name'      => $tool,
				'arguments' => $args,
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertArrayHasKey( 'result', $data, wp_json_encode( $data ) );
		return $data['result'];
	}

	/**
	 * Creates an agent and returns its key.
	 *
	 * @param string $preset   Permission preset.
	 * @param string $approval Approval mode.
	 * @param string $role     Role of the user it acts as.
	 * @return string
	 */
	private function connect( $preset = 'admin', $approval = 'none', $role = 'administrator' ) {
		$id = Agents::create(
			array(
				'name'     => 'Test agent',
				'user_id'  => self::factory()->user->create( array( 'role' => $role ) ),
				'access'   => Agents::presets()[ $preset ]['access'],
				'approval' => $approval,
			)
		);
		return Agents::issue_key( $id );
	}

	/**
	 * No key, or a wrong one, gets a 401.
	 */
	public function test_a_valid_key_is_required() {
		$this->assertSame( 401, $this->send( '', 'tools/list' )->get_status() );
		$this->assertSame( 401, $this->send( Agents::make_token( 'srk_' ), 'tools/list' )->get_status() );
		$this->assertSame( 200, $this->send( $this->connect(), 'tools/list' )->get_status() );
	}

	/**
	 * The most powerful agent is offered no tool that administers the site.
	 */
	public function test_no_administration_tools_are_offered() {
		$tools = $this->send( $this->connect(), 'tools/list' )->get_data()['result']['tools'];
		$names = wp_list_pluck( $tools, 'name' );

		$this->assertContains( 'create_post', $names );
		$this->assertContains( 'list_updates', $names );
		$this->assertSame( array(), array_values( array_intersect( array( 'run_updates', 'toggle_extension', 'switch_theme' ), $names ) ) );
		foreach ( SiteReins\Tools::all() as $name => $tool ) {
			if ( in_array( $tool['group'], array( 'site', 'users', 'extensions', 'abilities' ), true ) ) {
				$this->assertSame( 'read', $tool['level'], $name );
			}
		}
	}

	/**
	 * Users cannot be created, changed or deleted, with every permission given,
	 * approvals off and an administrator behind the agent.
	 */
	public function test_users_cannot_be_managed() {
		$key    = $this->connect();
		$victim = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$before = count_users()['total_users'];

		$create = $this->call(
			$key,
			'wp_api_write',
			array(
				'route'  => '/wp/v2/users',
				'params' => array(
					'username' => 'intruder',
					'email'    => 'intruder@example.org',
					'password' => 'secret',
					'roles'    => array( 'administrator' ),
				),
			)
		);
		$promote = $this->call(
			$key,
			'wp_api_write',
			array(
				'method' => 'PUT',
				'route'  => '/wp/v2/users/' . $victim,
				'params' => array( 'roles' => array( 'administrator' ) ),
			)
		);
		$delete = $this->call(
			$key,
			'wp_api_delete',
			array(
				'route'  => '/wp/v2/users/' . $victim,
				'params' => array(
					'force'    => true,
					'reassign' => 1,
				),
			)
		);

		$this->assertTrue( $create['isError'] );
		$this->assertTrue( $promote['isError'] );
		$this->assertTrue( $delete['isError'] );
		$this->assertFalse( username_exists( 'intruder' ) );
		$this->assertSame( $before, count_users()['total_users'] );
		clean_user_cache( $victim );
		$this->assertSame( array( 'subscriber' ), get_userdata( $victim )->roles );
	}

	/**
	 * Only display settings change, through either way in.
	 */
	public function test_critical_settings_cannot_be_changed() {
		$key  = $this->connect();
		$urls = array( get_option( 'siteurl' ), get_option( 'admin_email' ) );

		$result = $this->call(
			$key,
			'update_settings',
			array(
				'settings' => array(
					'blogdescription'    => 'New tagline',
					'siteurl'            => 'https://evil.example',
					'admin_email'        => 'evil@example.org',
					'users_can_register' => 1,
					'default_role'       => 'administrator',
				),
			)
		);
		$this->assertFalse( $result['isError'] );
		$rest = $this->call(
			$key,
			'wp_api_write',
			array(
				'route'  => '/wp/v2/settings',
				'params' => array( 'email' => 'evil@example.org' ),
			)
		);
		$this->assertTrue( $rest['isError'] );

		$this->assertSame( 'New tagline', get_option( 'blogdescription' ) );
		$this->assertSame( $urls, array( get_option( 'siteurl' ), get_option( 'admin_email' ) ) );
		$this->assertSame( '0', (string) get_option( 'users_can_register' ) );
		$this->assertSame( 'subscriber', get_option( 'default_role' ) );
	}

	/**
	 * Allowed content work goes through, and is logged.
	 */
	public function test_content_can_be_created() {
		$result = $this->call( $this->connect( 'editor' ), 'create_post', array( 'title' => 'Made by an agent' ) );
		$this->assertFalse( $result['isError'], $result['content'][0]['text'] );

		$posts = get_posts(
			array(
				'title'       => 'Made by an agent',
				'post_status' => 'any',
			)
		);
		$this->assertCount( 1, $posts );
		$this->assertSame( 'draft', $posts[0]->post_status );

		$log = Log::query(
			array(
				'page'     => 1,
				'per_page' => 1,
			)
		);
		$this->assertSame( array( 'create_post', 'ok' ), array( $log['rows'][0]->tool, $log['rows'][0]->status ) );
	}

	/**
	 * An agent is limited by its own permissions and by its user's role.
	 */
	public function test_both_agent_and_user_must_be_allowed() {
		$args      = array( 'title' => 'Should not exist' );
		$read_only = $this->call( $this->connect( 'read' ), 'create_post', $args );
		$low_role  = $this->call( $this->connect( 'admin', 'none', 'subscriber' ), 'create_post', $args );

		$this->assertTrue( $read_only['isError'] );
		$this->assertTrue( $low_role['isError'] );
		$this->assertCount(
			0,
			get_posts(
				array(
					'title'       => 'Should not exist',
					'post_status' => 'any',
				)
			)
		);
	}

	/**
	 * A held delete runs only after an admin approves it, and only once.
	 */
	public function test_delete_waits_for_approval() {
		$key  = $this->connect( 'admin', 'high' );
		$post = self::factory()->post->create();

		$this->assertFalse( $this->call( $key, 'delete_post', array( 'id' => $post ) )['isError'] );
		$this->assertSame( 'publish', get_post_status( $post ) );

		$waiting = Approvals::list_requests( 'pending' );
		$this->assertCount( 1, $waiting );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 'approved', Approvals::approve( $waiting[0]->id ) );
		$this->assertSame( 'trash', get_post_status( $post ) );
		$this->assertWPError( Approvals::approve( $waiting[0]->id ) );
	}

	/**
	 * A rejected call never runs.
	 */
	public function test_rejected_delete_does_not_run() {
		$post = self::factory()->post->create();
		$this->call( $this->connect( 'admin', 'high' ), 'delete_post', array( 'id' => $post ) );

		$id = Approvals::list_requests( 'pending' )[0]->id;
		Approvals::reject( $id );
		$this->assertSame( 'rejected', Approvals::get( $id )->status );
		$this->assertWPError( Approvals::approve( $id ) );
		$this->assertSame( 'publish', get_post_status( $post ) );
	}

	/**
	 * An approval does not outlive the agent that asked for it.
	 */
	public function test_approving_a_revoked_agents_request_fails() {
		$post = self::factory()->post->create();
		$this->call( $this->connect( 'admin', 'high' ), 'delete_post', array( 'id' => $post ) );

		$request = Approvals::list_requests( 'pending' )[0];
		Agents::revoke( $request->agent_id );
		$this->assertSame( 'failed', Approvals::approve( $request->id ) );
		$this->assertSame( 'publish', get_post_status( $post ) );
	}

	/**
	 * Password-protected posts need a user who may edit them.
	 */
	public function test_protected_posts_need_edit_rights() {
		$post = self::factory()->post->create(
			array(
				'post_password' => 'letmein',
				'post_content'  => 'Hidden words',
			)
		);
		$reader = $this->call( $this->connect( 'read', 'none', 'subscriber' ), 'get_post', array( 'id' => $post ) );
		$editor = $this->call( $this->connect( 'read', 'none', 'editor' ), 'get_post', array( 'id' => $post ) );

		$this->assertTrue( $reader['isError'] );
		$this->assertStringNotContainsString( 'Hidden words', $reader['content'][0]['text'] );
		$this->assertFalse( $editor['isError'] );
		$this->assertStringContainsString( 'Hidden words', $editor['content'][0]['text'] );
	}
}
