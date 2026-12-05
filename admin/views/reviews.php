<?php
/**
 * Review queue view.
 *
 * @package Advercio\EditorialTools
 *
 * @var string $tab
 * @var array  $queue
 * @var array  $reviewers
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Admin;
use Advercio\EditorialTools\Reporters;
use Advercio\EditorialTools\Util;
use Advercio\EditorialTools\Workflow;

$aet_tabs = array(
	'pending'  => __( 'Awaiting review', 'advercio-editorial-tools' ),
	'mine'     => __( 'Assigned to me', 'advercio-editorial-tools' ),
	'revision' => __( 'Revision required', 'advercio-editorial-tools' ),
	'approved' => __( 'Approved – ready to schedule', 'advercio-editorial-tools' ),
);
?>
<nav class="nav-tab-wrapper aet-tabs">
	<?php foreach ( $aet_tabs as $aet_key => $aet_label ) : ?>
		<a class="nav-tab<?php echo $tab === $aet_key ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=aet-reviews&tab=' . $aet_key ) ); ?>"><?php echo esc_html( $aet_label ); ?></a>
	<?php endforeach; ?>
</nav>

<?php if ( ! $queue['items'] ) : ?>
	<?php echo wp_kses_post( Admin::empty_state( __( 'Nothing here', 'advercio-editorial-tools' ), __( 'Articles will appear here as they move through the editorial workflow.', 'advercio-editorial-tools' ) ) ); ?>
<?php else : ?>
	<div class="aet-review-list">
		<?php foreach ( $queue['items'] as $aet_item ) : ?>
			<?php
			$aet_post     = $aet_item['post'];
			$aet_pid      = (int) $aet_post->ID;
			$aet_review   = $aet_item['review'];
			$aet_state    = $aet_item['state'];
			$aet_reporter = Reporters::article_reporter( $aet_pid );
			$aet_approve  = current_user_can( 'aet_approve_post', $aet_pid );
			$aet_review_c = current_user_can( 'aet_review_post', $aet_pid );
			?>
			<article class="aet-card aet-review">
				<header class="aet-review__head">
					<h3><a href="<?php echo esc_url( Workflow::edit_url( $aet_pid ) ); ?>"><?php echo esc_html( get_the_title( $aet_post ) ? get_the_title( $aet_post ) : __( '(no title)', 'advercio-editorial-tools' ) ); ?></a></h3>
					<?php echo wp_kses_post( Admin::badge( $aet_state, Workflow::states()[ $aet_state ] ?? $aet_state ) ); ?>
				</header>
				<p class="aet-meta">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: author, 2: reporter, 3: words. */
							__( 'Author: %1$s · Reporter: %2$s · %3$s words', 'advercio-editorial-tools' ),
							Util::user_name( (int) $aet_post->post_author ),
							$aet_reporter ? get_the_title( $aet_reporter ) : '—',
							number_format_i18n( str_word_count( wp_strip_all_tags( $aet_post->post_content ) ) )
						)
					);
					?>
					<?php if ( $aet_review ) : ?>
						<?php
						echo esc_html(
							' · ' . sprintf(
								/* translators: 1: round, 2: date, 3: reviewer. */
								__( 'Round %1$d submitted %2$s · Reviewer: %3$s', 'advercio-editorial-tools' ),
								(int) $aet_review['round'],
								Util::relative( (string) $aet_review['submitted_at'] ),
								(int) $aet_review['reviewer_id'] ? Util::user_name( (int) $aet_review['reviewer_id'] ) : __( 'unassigned', 'advercio-editorial-tools' )
							)
						);
						?>
					<?php endif; ?>
				</p>

				<div class="aet-review__actions">
					<a class="button" href="<?php echo esc_url( (string) get_preview_post_link( $aet_post ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview', 'advercio-editorial-tools' ); ?></a>

					<?php if ( 'submitted' === $aet_state && $aet_review_c ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php Admin::form_fields( 'aet_workflow_action' ); ?>
							<input type="hidden" name="post_id" value="<?php echo (int) $aet_pid; ?>">
							<button class="button" name="workflow_action" value="start_review"><?php esc_html_e( 'Start review', 'advercio-editorial-tools' ); ?></button>
						</form>
					<?php endif; ?>

					<?php if ( in_array( $aet_state, array( 'submitted', 'under_review' ), true ) && $aet_review_c && $reviewers ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aet-inline">
							<?php Admin::form_fields( 'aet_workflow_action' ); ?>
							<input type="hidden" name="post_id" value="<?php echo (int) $aet_pid; ?>">
							<input type="hidden" name="workflow_action" value="assign_reviewer">
							<label class="screen-reader-text" for="aet-rev-<?php echo (int) $aet_pid; ?>"><?php esc_html_e( 'Reviewer', 'advercio-editorial-tools' ); ?></label>
							<select id="aet-rev-<?php echo (int) $aet_pid; ?>" name="reviewer_id">
								<?php foreach ( $reviewers as $aet_uid => $aet_name ) : ?>
									<option value="<?php echo (int) $aet_uid; ?>" <?php selected( $aet_review ? (int) $aet_review['reviewer_id'] : 0, $aet_uid ); ?>><?php echo esc_html( $aet_name ); ?></option>
								<?php endforeach; ?>
							</select>
							<button class="button"><?php esc_html_e( 'Assign reviewer', 'advercio-editorial-tools' ); ?></button>
						</form>
					<?php endif; ?>
				</div>

				<?php if ( in_array( $aet_state, array( 'submitted', 'under_review' ), true ) ) : ?>
					<div class="aet-review__decisions">
						<?php if ( $aet_approve ) : ?>
							<details class="aet-details-box">
								<summary class="button button-primary"><?php esc_html_e( 'Approve', 'advercio-editorial-tools' ); ?></summary>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<?php Admin::form_fields( 'aet_workflow_action' ); ?>
									<input type="hidden" name="post_id" value="<?php echo (int) $aet_pid; ?>">
									<input type="hidden" name="workflow_action" value="approve">
									<label><?php esc_html_e( 'Comment (optional)', 'advercio-editorial-tools' ); ?><textarea name="comment" rows="2" class="large-text"></textarea></label>
									<button class="button button-primary"><?php esc_html_e( 'Confirm approval', 'advercio-editorial-tools' ); ?></button>
								</form>
							</details>
						<?php endif; ?>
						<?php if ( $aet_review_c ) : ?>
							<details class="aet-details-box">
								<summary class="button"><?php esc_html_e( 'Request revisions', 'advercio-editorial-tools' ); ?></summary>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<?php Admin::form_fields( 'aet_workflow_action' ); ?>
									<input type="hidden" name="post_id" value="<?php echo (int) $aet_pid; ?>">
									<input type="hidden" name="workflow_action" value="request_revision">
									<label><?php esc_html_e( 'Summary', 'advercio-editorial-tools' ); ?><input type="text" name="summary" class="regular-text" maxlength="255"></label>
									<label><?php esc_html_e( 'Specific correction instructions', 'advercio-editorial-tools' ); ?> <span class="required">*</span><textarea name="instructions" rows="4" class="large-text" required></textarea></label>
									<label><?php esc_html_e( 'Revision deadline', 'advercio-editorial-tools' ); ?><input type="datetime-local" name="deadline"></label>
									<button class="button button-primary"><?php esc_html_e( 'Send revision request', 'advercio-editorial-tools' ); ?></button>
								</form>
							</details>
						<?php endif; ?>
						<?php if ( $aet_approve ) : ?>
							<details class="aet-details-box">
								<summary class="button aet-button-danger"><?php esc_html_e( 'Reject', 'advercio-editorial-tools' ); ?></summary>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<?php Admin::form_fields( 'aet_workflow_action' ); ?>
									<input type="hidden" name="post_id" value="<?php echo (int) $aet_pid; ?>">
									<input type="hidden" name="workflow_action" value="reject">
									<label><?php esc_html_e( 'Reason', 'advercio-editorial-tools' ); ?><textarea name="reason" rows="2" class="large-text"></textarea></label>
									<button class="button aet-button-danger"><?php esc_html_e( 'Reject submission', 'advercio-editorial-tools' ); ?></button>
								</form>
							</details>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( 'approved' === $aet_state && current_user_can( 'aet_schedule_post', $aet_pid ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aet-inline">
						<?php Admin::form_fields( 'aet_workflow_action' ); ?>
						<input type="hidden" name="post_id" value="<?php echo (int) $aet_pid; ?>">
						<input type="hidden" name="workflow_action" value="schedule">
						<label for="aet-sched-<?php echo (int) $aet_pid; ?>"><?php esc_html_e( 'Publish at', 'advercio-editorial-tools' ); ?></label>
						<input id="aet-sched-<?php echo (int) $aet_pid; ?>" type="datetime-local" name="date" required>
						<button class="button button-primary"><?php esc_html_e( 'Schedule', 'advercio-editorial-tools' ); ?></button>
					</form>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
	</div>
	<?php echo Admin::pagination( (int) $queue['total'], 50, max( 1, Util::query_int( 'paged' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<?php endif; ?>
