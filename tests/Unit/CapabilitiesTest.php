<?php
/**
 * Capability matrix, ledger-based sync planning and meta-cap mapping.
 *
 * @package Advercio\EditorialTools\Tests
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools\Tests\Unit;

use Advercio\EditorialTools\Capabilities;

final class CapabilitiesTest extends TestCase {

	public function test_administrator_gets_every_capability(): void {
		$matrix = Capabilities::default_matrix();
		$this->assertEqualsCanonicalizing( array_keys( Capabilities::all() ), $matrix['administrator'] );
	}

	public function test_settings_capability_is_admin_only_in_defaults(): void {
		foreach ( Capabilities::default_matrix() as $role => $caps ) {
			if ( 'administrator' === $role ) {
				continue;
			}
			$this->assertNotContains( 'aet_manage_settings', $caps, $role );
		}
	}

	public function test_reporter_cannot_approve_or_manage(): void {
		$reporter = Capabilities::default_matrix()[ Capabilities::ROLE_REPORTER ];
		$this->assertContains( 'aet_submit_articles', $reporter );
		$this->assertNotContains( 'aet_approve_articles', $reporter );
		$this->assertNotContains( 'aet_manage_assignments', $reporter );
		$this->assertNotContains( 'aet_view_private_contact', $reporter );
	}

	public function test_effective_matrix_applies_overrides_but_never_admin_only_caps(): void {
		$matrix = Capabilities::effective_matrix(
			array(
				'editor'        => array( 'aet_view_dashboard', 'aet_manage_settings', 'not_a_real_cap' ),
				'administrator' => array(),
			)
		);
		$this->assertSame( array( 'aet_view_dashboard' ), $matrix['editor'] );
		$this->assertEqualsCanonicalizing( array_keys( Capabilities::all() ), $matrix['administrator'] );
	}

	public function test_plan_sync_adds_missing_caps_and_records_them_in_ledger(): void {
		$plan = Capabilities::plan_sync(
			array( 'editor' => array( 'aet_view_dashboard', 'aet_view_reports' ) ),
			array(),
			array( 'editor' => array( 'aet_view_dashboard' ) )
		);
		$this->assertSame( array( 'editor' => array( 'aet_view_reports' ) ), $plan['add'] );
		$this->assertSame( array(), $plan['remove'] );
		// A cap the role already had (granted by someone else) is not claimed by the ledger.
		$this->assertSame( array( 'editor' => array( 'aet_view_reports' ) ), $plan['ledger'] );
	}

	public function test_plan_sync_only_revokes_caps_the_plugin_granted(): void {
		$plan = Capabilities::plan_sync(
			array( 'editor' => array() ),
			array( 'editor' => array( 'aet_view_reports' ) ),
			// aet_view_dashboard was granted by another tool / manually; must be left alone.
			array( 'editor' => array( 'aet_view_reports', 'aet_view_dashboard', 'edit_posts' ) )
		);
		$this->assertSame( array( 'editor' => array( 'aet_view_reports' ) ), $plan['remove'] );
		$this->assertSame( array(), $plan['ledger'] );
	}

	public function test_plan_sync_never_touches_foreign_capabilities(): void {
		$plan = Capabilities::plan_sync(
			array( 'editor' => array( 'edit_posts' ) ),
			array( 'editor' => array( 'publish_posts' ) ),
			array( 'editor' => array( 'publish_posts' ) )
		);
		$this->assertSame( array(), $plan['add'] );
		$this->assertSame( array(), $plan['remove'] );
	}

	public function test_plan_sync_skips_missing_roles(): void {
		$plan = Capabilities::plan_sync(
			array( 'aet_reporter' => array( 'aet_view_dashboard' ) ),
			array(),
			array( 'aet_reporter' => null )
		);
		$this->assertSame( array(), $plan['add'] );
		$this->assertSame( array(), $plan['ledger'] );
	}

	public function test_plan_sync_is_idempotent(): void {
		$matrix  = array( 'editor' => array( 'aet_view_dashboard' ) );
		$first   = Capabilities::plan_sync( $matrix, array(), array( 'editor' => array() ) );
		$current = array( 'editor' => $first['add']['editor'] );
		$second  = Capabilities::plan_sync( $matrix, $first['ledger'], $current );
		$this->assertSame( array(), $second['add'] );
		$this->assertSame( array(), $second['remove'] );
		$this->assertSame( $first['ledger'], $second['ledger'] );
	}

	/**
	 * @return array<string,array{0:string,1:int,2:string[]}>
	 */
	public static function assignment_cap_cases(): array {
		return array(
			'assignee views own'       => array( 'aet_view_assignment', 5, array( 'aet_view_assignments' ) ),
			'creator views own'        => array( 'aet_view_assignment', 9, array( 'aet_view_assignments' ) ),
			'other views needs all'    => array( 'aet_view_assignment', 7, array( 'aet_view_all_assignments' ) ),
			'creator edits'            => array( 'aet_edit_assignment', 9, array( 'aet_create_assignments' ) ),
			'other edits needs manage' => array( 'aet_edit_assignment', 5, array( 'aet_manage_assignments' ) ),
			'assignee works'           => array( 'aet_work_assignment', 5, array( 'aet_work_assignments' ) ),
			'non-assignee cannot work' => array( 'aet_work_assignment', 9, array( 'do_not_allow' ) ),
			'logged out cannot work'   => array( 'aet_work_assignment', 0, array( 'do_not_allow' ) ),
		);
	}

	/**
	 * @dataProvider assignment_cap_cases
	 *
	 * @param string   $cap      Meta cap.
	 * @param int      $user     User ID.
	 * @param string[] $expected Primitive caps.
	 */
	public function test_assignment_meta_caps( string $cap, int $user, array $expected ): void {
		$assignment = array(
			'assignee_id' => 5,
			'created_by'  => 9,
		);
		$this->assertSame( $expected, Capabilities::assignment_caps( $cap, $assignment, $user ) );
	}
}
