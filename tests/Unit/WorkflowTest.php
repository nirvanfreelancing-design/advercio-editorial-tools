<?php
/**
 * Editorial workflow state machine and publication gate decisions.
 *
 * @package Advercio\EditorialTools\Tests
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools\Tests\Unit;

use Advercio\EditorialTools\Workflow;

final class WorkflowTest extends TestCase {

	public function test_gate_allows_everything_when_review_not_required(): void {
		$this->assertSame( 'allow', Workflow::gate_decision( 'publish', 'draft', 'draft', false, false ) );
	}

	public function test_gate_ignores_non_publishing_statuses(): void {
		$this->assertSame( 'allow', Workflow::gate_decision( 'pending', 'draft', 'draft', false, true ) );
		$this->assertSame( 'allow', Workflow::gate_decision( 'draft', 'pending', 'submitted', false, true ) );
	}

	public function test_gate_blocks_unapproved_publish_by_non_approver(): void {
		$this->assertSame( 'block', Workflow::gate_decision( 'publish', 'draft', 'draft', false, true ) );
		$this->assertSame( 'block', Workflow::gate_decision( 'future', 'pending', 'under_review', false, true ) );
		$this->assertSame( 'block', Workflow::gate_decision( 'publish', 'new', '', false, true ) );
	}

	public function test_gate_records_implicit_approval_for_approvers(): void {
		$this->assertSame( 'implicit', Workflow::gate_decision( 'publish', 'draft', 'submitted', true, true ) );
	}

	public function test_gate_allows_approved_articles(): void {
		$this->assertSame( 'allow', Workflow::gate_decision( 'publish', 'pending', 'approved', false, true ) );
		$this->assertSame( 'allow', Workflow::gate_decision( 'future', 'pending', 'approved', false, true ) );
	}

	public function test_gate_allows_updates_to_already_published_articles(): void {
		$this->assertSame( 'allow', Workflow::gate_decision( 'publish', 'publish', 'published', false, true ) );
		$this->assertSame( 'allow', Workflow::gate_decision( 'publish', 'future', 'scheduled', false, true ) );
	}

	public function test_transitions(): void {
		$this->assertTrue( Workflow::allows( 'submit', 'draft' ) );
		$this->assertTrue( Workflow::allows( 'submit', 'revision_required' ) );
		$this->assertTrue( Workflow::allows( 'approve', 'under_review' ) );
		$this->assertFalse( Workflow::allows( 'approve', 'draft' ) );
		$this->assertFalse( Workflow::allows( 'schedule', 'submitted' ) );
		$this->assertFalse( Workflow::allows( 'submit', 'published' ) );
		$this->assertFalse( Workflow::allows( 'unknown', 'draft' ) );
	}

	public function test_every_transition_targets_known_states(): void {
		$states = array_keys( Workflow::states() );
		foreach ( Workflow::transitions() as $action => $from ) {
			foreach ( $from as $state ) {
				$this->assertContains( $state, $states, $action );
			}
		}
	}

	public function test_state_from_status(): void {
		$this->assertSame( 'published', Workflow::state_from_status( 'publish' ) );
		$this->assertSame( 'scheduled', Workflow::state_from_status( 'future' ) );
		$this->assertSame( 'submitted', Workflow::state_from_status( 'pending' ) );
		$this->assertSame( 'draft', Workflow::state_from_status( 'draft' ) );
		$this->assertSame( 'draft', Workflow::state_from_status( 'private' ) );
	}

	public function test_reconcile_lets_wordpress_win_for_publication_facts(): void {
		$this->assertSame( 'published', Workflow::reconcile( 'under_review', 'publish' ) );
		$this->assertSame( 'scheduled', Workflow::reconcile( 'approved', 'future' ) );
	}

	public function test_reconcile_keeps_meaningful_editorial_state(): void {
		$this->assertSame( 'approved', Workflow::reconcile( 'approved', 'pending' ) );
		$this->assertSame( 'under_review', Workflow::reconcile( 'under_review', 'pending' ) );
		$this->assertSame( 'revision_required', Workflow::reconcile( 'revision_required', 'draft' ) );
		$this->assertSame( 'rejected', Workflow::reconcile( 'rejected', 'draft' ) );
	}

	public function test_reconcile_resets_stale_state(): void {
		$this->assertSame( 'submitted', Workflow::reconcile( 'published', 'pending' ) );
		$this->assertSame( 'draft', Workflow::reconcile( 'submitted', 'draft' ) );
		$this->assertSame( 'draft', Workflow::reconcile( '', 'draft' ) );
		$this->assertSame( 'submitted', Workflow::reconcile( 'bogus', 'pending' ) );
	}
}
