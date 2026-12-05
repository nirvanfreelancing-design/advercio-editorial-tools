<?php
/**
 * Editorial workflow meta box on the article edit screen.
 *
 * @package Advercio\EditorialTools
 *
 * @var WP_Post    $post
 * @var int        $post_id
 * @var string     $state
 * @var array|null $review
 * @var array|null $assignment
 * @var array      $revisions
 * @var array      $reviewers
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Admin;
use Advercio\EditorialTools\Assignments;
use Advercio\EditorialTools\Revisions;
use Advercio\EditorialTools\Util;
use Advercio\EditorialTools\Workflow;

$aet_can_submit  = current_user_can( 'aet_submit_post', $post_id ) && Workflow::allows( 'submit', $state );
$aet_can_review  = current_user_can( 'aet_review_post', $post_id );
$aet_can_approve = current_user_can( 'aet_approve_post', $post_id );
$aet_is_new      = 'auto-draft' === $post->post_status;
$aet_open_rev    = array_values( array_filter( $revisions, static fn( $r ) => in_array( $r['status'], array( 'open', 'responded' ), true ) ) );
?>
<div class="aet-wf" data-post="<?php echo (int) $post_id; ?>">
	<p class="aet-wf__state">
		<?php echo wp_kses_post( Admin::badge( $state, Workflow::states()[ $state ] ?? $state ) ); ?>
		<?php if ( $review && in_array( $review['status'], array( 'pending', 'under_review' ), true ) ) : ?>
			<span class="aet-meta">
				<?php
				echo esc_html(
					(int) $review['reviewer_id']
						/* translators: %s: reviewer. */
						? sprintf( __( 'Reviewer: %s', 'advercio-editorial-tools' ), Util::user_name( (int) $review['reviewer_id'] ) )
						: __( 'Reviewer not yet assigned', 'advercio-editorial-tools' )
				);
				?>
			</span>
		<?php endif; ?>
	</p>
	<?php if ( $assignment ) : ?>
		<p class="aet-meta">
			<?php esc_html_e( 'Assignment:', 'advercio-editorial-tools' ); ?>
			<a href="<?php echo esc_url( Assignments::url( (int) $assignment['id'] ) ); ?>"><?php echo esc_html( $assignment['title'] ); ?></a>
			<?php if ( $assignment['deadline'] ) : ?>
				· <?php echo esc_html( Util::utc_to_local( $assignment['deadline'] ) ); ?>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<?php if ( $aet_is_new ) : ?>
		<p class="description"><?php esc_html_e( 'Save a draft to enable editorial actions.', 'advercio-editorial-tools' ); ?></p>
	<?php else : ?>
		<?php foreach ( $aet_open_rev as $aet_r ) : ?>
			<div class="aet-wf__revision">
				<strong><?php esc_html_e( 'Revision requested', 'advercio-editorial-tools' ); ?></strong>
				<span class="aet-meta"><?php echo esc_html( Util::user_name( (int) $aet_r['requested_by'] ) . ' · ' . Util::utc_to_local( (string) $aet_r['created_at'] ) ); ?></span>
				<div class="aet-prose"><?php echo wp_kses_post( wpautop( (string) $aet_r['instructions'] ) ); ?></div>
				<?php if ( $aet_r['deadline'] ) : ?>
					<p class="aet-meta">
						<?php
						/* translators: %s: deadline. */
						echo esc_html( sprintf( __( 'Due %s', 'advercio-editorial-tools' ), Util::utc_to_local( (string) $aet_r['deadline'] ) ) );
						?>
					</p>
				<?php endif; ?>
				<?php if ( 'responded' === $aet_r['status'] ) : ?>
					<p class="aet-meta"><?php esc_html_e( 'Response sent.', 'advercio-editorial-tools' ); ?></p>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>

		<div class="aet-wf__actions">
			<?php if ( $aet_can_submit ) : ?>
				<label for="aet-wf-note" class="screen-reader-text"><?php esc_html_e( 'Note to editors', 'advercio-editorial-tools' ); ?></label>
				<textarea id="aet-wf-note" class="widefat" rows="2" data-aet-field="note" placeholder="<?php echo esc_attr( $aet_open_rev ? __( 'Describe what you changed…', 'advercio-editorial-tools' ) : __( 'Note to editors (optional)', 'advercio-editorial-tools' ) ); ?>"></textarea>
				<button type="button" class="button button-primary" data-aet-action="submit"><?php echo $aet_open_rev ? esc_html__( 'Resubmit for review', 'advercio-editorial-tools' ) : esc_html__( 'Submit for review', 'advercio-editorial-tools' ); ?></button>
				<p class="description"><?php esc_html_e( 'Save your latest changes first.', 'advercio-editorial-tools' ); ?></p>
			<?php endif; ?>

			<?php if ( $aet_can_review && 'submitted' === $state ) : ?>
				<button type="button" class="button" data-aet-action="start-review"><?php esc_html_e( 'Start review', 'advercio-editorial-tools' ); ?></button>
			<?php endif; ?>

			<?php if ( $aet_can_review && in_array( $state, array( 'submitted', 'under_review' ), true ) && $reviewers ) : ?>
				<div class="aet-wf__row">
					<label for="aet-wf-reviewer" class="screen-reader-text"><?php esc_html_e( 'Reviewer', 'advercio-editorial-tools' ); ?></label>
					<select id="aet-wf-reviewer" data-aet-field="reviewer_id">
						<?php foreach ( $reviewers as $aet_uid => $aet_name ) : ?>
							<option value="<?php echo (int) $aet_uid; ?>" <?php selected( $review ? (int) $review['reviewer_id'] : 0, $aet_uid ); ?>><?php echo esc_html( $aet_name ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="button" class="button" data-aet-action="reviewer"><?php esc_html_e( 'Assign', 'advercio-editorial-tools' ); ?></button>
				</div>
			<?php endif; ?>

			<?php if ( in_array( $state, array( 'submitted', 'under_review' ), true ) && ( $aet_can_review || $aet_can_approve ) ) : ?>
				<textarea class="widefat" rows="2" data-aet-field="comment" placeholder="<?php esc_attr_e( 'Comment / reason', 'advercio-editorial-tools' ); ?>"></textarea>
				<div class="aet-wf__row">
					<?php if ( $aet_can_approve ) : ?>
						<button type="button" class="button button-primary" data-aet-action="approve"><?php esc_html_e( 'Approve', 'advercio-editorial-tools' ); ?></button>
						<button type="button" class="button aet-button-danger" data-aet-action="reject"><?php esc_html_e( 'Reject', 'advercio-editorial-tools' ); ?></button>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( $aet_can_review && Workflow::allows( 'request_revision', $state ) ) : ?>
				<details class="aet-details-box">
					<summary class="button"><?php esc_html_e( 'Request revisions', 'advercio-editorial-tools' ); ?></summary>
					<input type="text" class="widefat" data-aet-field="summary" placeholder="<?php esc_attr_e( 'Summary', 'advercio-editorial-tools' ); ?>">
					<textarea class="widefat" rows="4" data-aet-field="instructions" placeholder="<?php esc_attr_e( 'Specific changes needed…', 'advercio-editorial-tools' ); ?>"></textarea>
					<label><?php esc_html_e( 'Revision deadline', 'advercio-editorial-tools' ); ?> <input type="datetime-local" data-aet-field="deadline"></label>
					<button type="button" class="button button-primary" data-aet-action="revision"><?php esc_html_e( 'Send request', 'advercio-editorial-tools' ); ?></button>
				</details>
			<?php endif; ?>

			<?php if ( 'approved' === $state && current_user_can( 'aet_schedule_post', $post_id ) ) : ?>
				<div class="aet-wf__row">
					<input type="datetime-local" data-aet-field="date" aria-label="<?php esc_attr_e( 'Publish at', 'advercio-editorial-tools' ); ?>">
					<button type="button" class="button button-primary" data-aet-action="schedule"><?php esc_html_e( 'Schedule', 'advercio-editorial-tools' ); ?></button>
				</div>
				<p class="description"><?php esc_html_e( 'Or use Publish to publish now.', 'advercio-editorial-tools' ); ?></p>
			<?php endif; ?>

			<?php if ( current_user_can( 'aet_review_post', $post_id ) || current_user_can( 'aet_submit_post', $post_id ) ) : ?>
				<details class="aet-details-box">
					<summary class="button-link"><?php esc_html_e( 'Add editorial comment', 'advercio-editorial-tools' ); ?></summary>
					<textarea class="widefat" rows="3" data-aet-field="content"></textarea>
					<?php if ( current_user_can( 'aet_view_private_notes' ) ) : ?>
						<label class="aet-check"><input type="checkbox" data-aet-field="private" value="1"> <?php esc_html_e( 'Private editorial note (editors only)', 'advercio-editorial-tools' ); ?></label>
					<?php endif; ?>
					<button type="button" class="button" data-aet-action="comment"><?php esc_html_e( 'Add comment', 'advercio-editorial-tools' ); ?></button>
				</details>
			<?php endif; ?>
		</div>

		<details class="aet-details-box aet-wf__history" data-aet-timeline>
			<summary class="button-link"><?php esc_html_e( 'Editorial history', 'advercio-editorial-tools' ); ?></summary>
			<ol class="aet-timeline aet-timeline--compact" data-aet-timeline-list><li class="aet-muted"><?php esc_html_e( 'Loading…', 'advercio-editorial-tools' ); ?></li></ol>
		</details>
		<p class="aet-wf__status" role="status" aria-live="polite"></p>
	<?php endif; ?>
</div>
<?php unset( $aet_uid, $aet_name, $aet_r ); ?>
