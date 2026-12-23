<?php
/**
 * Agent permissions, approvals and keys.
 *
 * @package SiteReins
 */

use SiteReins\Agents;
use SiteReins\Plugin;

/**
 * Tests the Agents class.
 */
class AgentsTest extends WP_UnitTestCase {

	/**
	 * Creates an agent.
	 *
	 * @param array  $access   Area => levels.
	 * @param string $approval Approval mode.
	 * @return object
	 */
	private function agent( array $access, $approval = 'high' ) {
		return Agents::get(
			Agents::create(
				array(
					'name'     => 'Test agent',
					'user_id'  => 1,
					'access'   => $access,
					'approval' => $approval,
				)
			)
		);
	}

	/**
	 * Even the "All areas" preset cannot administer the site.
	 */
	public function test_all_areas_preset_only_reads_administration() {
		$agent = $this->agent( Agents::presets()['admin']['access'] );
		foreach ( array( 'site', 'users', 'extensions', 'abilities' ) as $area ) {
			$this->assertSame( array( 'read' ), $agent->access[ $area ], $area );
		}
		$this->assertSame( Agents::LEVELS, $agent->access['content'] );
	}

	/**
	 * Permissions saved before areas became read-only are limited when loaded.
	 */
	public function test_stored_permissions_are_limited_on_load() {
		global $wpdb;
		$agent = $this->agent( array( 'content' => array( 'read' ) ) );
		$wpdb->update(
			Plugin::table( 'agents' ),
			array( 'tool_groups' => wp_json_encode( array( 'users' => Agents::LEVELS ) ) ),
			array( 'id' => $agent->id )
		);
		$this->assertSame( array( 'users' => array( 'read' ) ), Agents::get( $agent->id )->access );
	}

	/**
	 * Unknown areas, levels and approval modes are not kept.
	 */
	public function test_unknown_values_are_dropped() {
		$agent = $this->agent(
			array(
				'content' => array( 'read', 'root' ),
				'kernel'  => array( 'read' ),
			),
			'whatever'
		);
		$this->assertSame( array( 'content' => array( 'read' ) ), $agent->access );
		$this->assertSame( 'high', $agent->approval );
	}

	/**
	 * Levels count per area, not across areas.
	 */
	public function test_permissions_are_per_area() {
		$agent = $this->agent(
			array(
				'content'  => array( 'read', 'write' ),
				'comments' => array( 'read' ),
			)
		);
		$can   = static function ( $group, $level ) use ( $agent ) {
			return Agents::can_use( $agent, compact( 'group', 'level' ) );
		};
		$this->assertTrue( $can( 'content', 'write' ) );
		$this->assertFalse( $can( 'content', 'high' ) );
		$this->assertTrue( $can( 'comments', 'read' ) );
		$this->assertFalse( $can( 'comments', 'write' ) );
		$this->assertFalse( $can( 'media', 'read' ) );
	}

	/**
	 * Approval mode => levels that wait for an admin.
	 *
	 * @return array
	 */
	public static function approval_modes() {
		return array(
			'none'  => array( 'none', array() ),
			'high'  => array( 'high', array( 'high' ) ),
			'write' => array( 'write', array( 'write', 'high' ) ),
		);
	}

	/**
	 * Each mode holds the right calls.
	 *
	 * @dataProvider approval_modes
	 * @param string $mode Mode.
	 * @param array  $held Levels that wait.
	 */
	public function test_needs_approval( $mode, $held ) {
		$agent = $this->agent( array( 'content' => Agents::LEVELS ), $mode );
		foreach ( Agents::LEVELS as $level ) {
			$tool = array(
				'group' => 'content',
				'level' => $level,
			);
			$this->assertSame( in_array( $level, $held, true ), Agents::needs_approval( $agent, $tool ), $level );
		}
	}

	/**
	 * Keys are stored hashed, and stop working when revoked.
	 */
	public function test_key_lifecycle() {
		$agent = $this->agent( array( 'content' => array( 'read' ) ) );
		$key   = Agents::issue_key( $agent->id );

		$this->assertSame( $agent->id, Agents::find_by_token( $key )->id );
		$this->assertStringNotContainsString( $key, wp_json_encode( Agents::get( $agent->id ) ) );
		$this->assertNull( Agents::find_by_token( $key . 'x' ) );
		$this->assertNull( Agents::find_by_token( '' ) );

		Agents::revoke( $agent->id );
		$this->assertNull( Agents::find_by_token( $key ) );
	}

	/**
	 * OAuth access tokens expire.
	 */
	public function test_expired_token_is_refused() {
		global $wpdb;
		$agent  = $this->agent( array( 'content' => array( 'read' ) ) );
		$tokens = Agents::issue_oauth_tokens( $agent->id );
		$this->assertNotNull( Agents::find_by_token( $tokens['access_token'] ) );

		$wpdb->update(
			Plugin::table( 'agents' ),
			array( 'token_expires' => gmdate( 'Y-m-d H:i:s', time() - MINUTE_IN_SECONDS ) ),
			array( 'id' => $agent->id )
		);
		$this->assertNull( Agents::find_by_token( $tokens['access_token'] ) );
	}
}
