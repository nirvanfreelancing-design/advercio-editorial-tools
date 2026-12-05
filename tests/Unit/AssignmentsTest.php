<?php
/**
 * Assignment status machine, overdue detection and change diffs.
 *
 * @package Advercio\EditorialTools\Tests
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools\Tests\Unit;

use Advercio\EditorialTools\Assignments;

final class AssignmentsTest extends TestCase {

	public function test_reporter_transitions(): void {
		$this->assertTrue( Assignments::can_transition( 'assigned', 'accepted', 'reporter' ) );
		$this->assertTrue( Assignments::can_transition( 'in_progress', 'submitted', 'reporter' ) );
		$this->assertTrue( Assignments::can_transition( 'assigned', 'declined', 'reporter' ) );
		$this->assertFalse( Assignments::can_transition( 'submitted', 'completed', 'reporter' ) );
		$this->assertFalse( Assignments::can_transition( 'assigned', 'cancelled', 'reporter' ) );
	}

	public function test_decline_can_be_disabled(): void {
		$this->settings( array( 'allow_decline' => false ) );
		$this->assertFalse( Assignments::can_transition( 'assigned', 'declined', 'reporter' ) );
		$this->assertTrue( Assignments::can_transition( 'assigned', 'accepted', 'reporter' ) );
	}

	public function test_editor_transitions(): void {
		$this->assertTrue( Assignments::can_transition( 'submitted', 'completed', 'editor' ) );
		$this->assertTrue( Assignments::can_transition( 'cancelled', 'assigned', 'editor' ) );
		$this->assertFalse( Assignments::can_transition( 'completed', 'cancelled', 'editor' ) );
	}

	public function test_all_transition_targets_are_known_statuses(): void {
		$known = array_keys( Assignments::statuses() );
		foreach ( array( 'reporter', 'editor' ) as $actor ) {
			foreach ( Assignments::transitions( $actor ) as $from => $targets ) {
				$this->assertContains( $from, $known );
				foreach ( $targets as $to ) {
					$this->assertContains( $to, $known, "{$actor}: {$from} → {$to}" );
				}
			}
		}
	}

	public function test_overdue(): void {
		$now = strtotime( '2026-03-10 12:00:00 UTC' );
		$row = array(
			'status'   => 'in_progress',
			'deadline' => '2026-03-10 11:59:00',
		);
		$this->assertTrue( Assignments::is_overdue( $row, $now ) );

		$row['deadline'] = '2026-03-10 12:01:00';
		$this->assertFalse( Assignments::is_overdue( $row, $now ) );
	}

	public function test_submitted_completed_or_undated_work_is_not_overdue(): void {
		$now = strtotime( '2026-03-10 12:00:00 UTC' );
		foreach ( array( 'submitted', 'under_review', 'completed', 'cancelled', 'declined' ) as $status ) {
			$this->assertFalse(
				Assignments::is_overdue(
					array(
						'status'   => $status,
						'deadline' => '2026-01-01 00:00:00',
					),
					$now
				),
				$status
			);
		}
		$this->assertFalse(
			Assignments::is_overdue(
				array(
					'status'   => 'assigned',
					'deadline' => null,
				),
				$now
			)
		);
	}

	public function test_diff_reports_only_real_changes_and_hides_long_text(): void {
		$old = array(
			'title'       => 'Budget',
			'priority'    => 'normal',
			'description' => 'Old text',
			'word_count'  => 600,
			'updated_at'  => '2026-01-01 00:00:00',
		);
		$diff = Assignments::diff(
			$old,
			array(
				'title'       => 'Budget',
				'priority'    => 'urgent',
				'description' => 'New text',
				'word_count'  => '600',
				'updated_at'  => '2026-02-01 00:00:00',
			)
		);
		$this->assertSame( array( 'priority', 'description' ), array_keys( $diff ) );
		$this->assertSame(
			array(
				'from' => 'normal',
				'to'   => 'urgent',
			),
			$diff['priority']
		);
		$this->assertStringNotContainsString( 'Old text', (string) wp_json_encode( $diff ) );
	}
}
