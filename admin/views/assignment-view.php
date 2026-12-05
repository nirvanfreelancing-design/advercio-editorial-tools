<?php
/**
 * Single assignment view.
 *
 * @package Advercio\EditorialTools
 *
 * @var array $assignment
 * @var array $notes
 * @var array $activity
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Activity_Log;
use Advercio\EditorialTools\Admin;
use Advercio\EditorialTools\Assignments;
use Advercio\EditorialTools\Util;
use Advercio\EditorialTools\Workflow;

$aet_a       = $assignment;
$aet_id      = (int) $aet_a['id'];
$aet_can_ed  = current_user_can( 'aet_edit_assignment', $aet_id );
$aet_can_wk  = current_user_can( 'aet_work_assignment', $aet_id );
$aet_targets = array();
foreach ( Assignments::statuses() as $aet_key => $aet_label ) {
	if ( ( $aet_can_ed && Assignments::can_transition( $aet_a['status'], $aet_key, 'editor' ) ) || ( $aet_can_wk && Assignments::can_transition( $aet_a['status'], $aet_key, 'reporter' ) ) ) {
		$aet_targets[ $aet_key ] = $aet_label;
	}
}
$aet_closed = in_array( $aet_a['status'], array( 'completed', 'cancelled', 'declined' ), true );
?>
<div class="aet-toolbar">
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=aet-assignments' ) ); ?>">&larr; <?php esc_html_e( 'All assignments', 'advercio-editorial-tools' ); ?></a>
	<?php if ( $aet_can_ed ) : ?>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=aet-assignments&action=edit&id=' . $aet_id ) ); ?>"><?php esc_html_e( 'Edit / reassign', 'advercio-editorial-tools' ); ?></a>
	<?php endif; ?>
</div>

<div class="aet-columns">
	<div class="aet-columns__main">
		<section class="aet-card">
			<div class="aet-card__head">
				<?php echo wp_kses_post( Admin::badge( $aet_a['status'], Assignments::statuses()[ $aet_a['status'] ] ?? $aet_a['status'] ) ); ?>
				<?php echo wp_kses_post( Admin::badge( 'priority-' . $aet_a['priority'], Assignments::priorities()[ $aet_a['priority'] ] ?? '' ) ); ?>
				<?php if ( $aet_a['is_overdue'] ) : ?>
					<span class="aet-badge aet-badge--overdue"><?php esc_html_e( 'Overdue', 'advercio-editorial-tools' ); ?></span>
				<?php endif; ?>
			</div>
			<dl class="aet-details">
				<dt><?php esc_html_e( 'Assignee', 'advercio-editorial-tools' ); ?></dt>
				<dd><?php echo $aet_a['assignee_id'] ? esc_html( Util::user_name( $aet_a['assignee_id'] ) ) : esc_html__( 'Unassigned', 'advercio-editorial-tools' ); ?></dd>
				<dt><?php esc_html_e( 'Reporter profile', 'advercio-editorial-tools' ); ?></dt>
				<dd><?php echo $aet_a['reporter_id'] ? esc_html( get_the_title( $aet_a['reporter_id'] ) ) : '—'; ?></dd>
				<dt><?php esc_html_e( 'Editor', 'advercio-editorial-tools' ); ?></dt>
				<dd><?php echo esc_html( Util::user_name( $aet_a['editor_id'] ) ); ?></dd>
				<dt><?php esc_html_e( 'Deadline', 'advercio-editorial-tools' ); ?></dt>
				<dd><?php echo $aet_a['deadline'] ? esc_html( Util::utc_to_local( $aet_a['deadline'] ) . ' (' . Util::relative( $aet_a['deadline'] ) . ')' ) : '—'; ?></dd>
				<dt><?php esc_html_e( 'Category', 'advercio-editorial-tools' ); ?></dt>
				<dd><?php echo $aet_a['category_id'] ? esc_html( get_cat_name( $aet_a['category_id'] ) ) : '—'; ?></dd>
				<dt><?php esc_html_e( 'Expected length', 'advercio-editorial-tools' ); ?></dt>
				<dd>
					<?php
					/* translators: %s: word count. */
					echo $aet_a['word_count'] ? esc_html( sprintf( __( '%s words', 'advercio-editorial-tools' ), number_format_i18n( $aet_a['word_count'] ) ) ) : '—';
					?>
				</dd>
				<dt><?php esc_html_e( 'Linked article', 'advercio-editorial-tools' ); ?></dt>
				<dd>
					<?php if ( $aet_a['post_id'] && get_post( $aet_a['post_id'] ) ) : ?>
						<?php $aet_state = Workflow::get_state( $aet_a['post_id'] ); ?>
						<?php if ( current_user_can( 'edit_post', $aet_a['post_id'] ) ) : ?>
							<a href="<?php echo esc_url( Workflow::edit_url( $aet_a['post_id'] ) ); ?>"><?php echo esc_html( get_the_title( $aet_a['post_id'] ) ); ?></a>
						<?php else : ?>
							<?php echo esc_html( get_the_title( $aet_a['post_id'] ) ); ?>
						<?php endif; ?>
						<?php echo wp_kses_post( Admin::badge( $aet_state, Workflow::states()[ $aet_state ] ?? '' ) ); ?>
					<?php else : ?>
						—
					<?php endif; ?>
				</dd>
				<dt><?php esc_html_e( 'Created', 'advercio-editorial-tools' ); ?></dt>
				<dd>
					<?php
					/* translators: 1: date, 2: user. */
					echo esc_html( sprintf( __( '%1$s by %2$s', 'advercio-editorial-tools' ), Util::utc_to_local( $aet_a['created_at'] ), Util::user_name( $aet_a['created_by'] ) ) );
					?>
				</dd>
			</dl>

			<?php if ( '' !== trim( (string) $aet_a['description'] ) ) : ?>
				<h3><?php esc_html_e( 'Description', 'advercio-editorial-tools' ); ?></h3>
				<div class="aet-prose"><?php echo wp_kses_post( wpautop( (string) $aet_a['description'] ) ); ?></div>
			<?php endif; ?>
			<?php if ( '' !== trim( (string) $aet_a['instructions'] ) ) : ?>
				<h3><?php esc_html_e( 'Editorial instructions', 'advercio-editorial-tools' ); ?></h3>
				<div class="aet-prose aet-prose--callout"><?php echo wp_kses_post( wpautop( (string) $aet_a['instructions'] ) ); ?></div>
			<?php endif; ?>
			<?php if ( $aet_a['reference_links'] ) : ?>
				<h3><?php esc_html_e( 'Reference links', 'advercio-editorial-tools' ); ?></h3>
				<ul class="aet-links">
					<?php foreach ( $aet_a['reference_links'] as $aet_link ) : ?>
						<li><a href="<?php echo esc_url( (string) $aet_link ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( (string) $aet_link ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( $aet_a['attachments'] ) : ?>
				<h3><?php esc_html_e( 'Supporting documents', 'advercio-editorial-tools' ); ?></h3>
				<ul class="aet-links">
					<?php foreach ( $aet_a['attachments'] as $aet_att ) : ?>
						<?php
						if ( ! current_user_can( 'read_post', $aet_att ) ) {
							continue;
						}
						?>
						<li><a href="<?php echo esc_url( (string) wp_get_attachment_url( (int) $aet_att ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( get_the_title( (int) $aet_att ) ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>

		<section class="aet-card">
			<h3 class="aet-card__title"><?php esc_html_e( 'Progress notes & comments', 'advercio-editorial-tools' ); ?></h3>
			<?php if ( ! $notes ) : ?>
				<p class="aet-muted"><?php esc_html_e( 'No notes yet.', 'advercio-editorial-tools' ); ?></p>
			<?php else : ?>
				<ol class="aet-timeline">
					<?php foreach ( $notes as $aet_note ) : ?>
						<li class="aet-timeline__item<?php echo 'private' === $aet_note['visibility'] ? ' is-private' : ''; ?>">
							<span class="aet-timeline__dot" aria-hidden="true"></span>
							<div>
								<strong><?php echo esc_html( Util::user_name( (int) $aet_note['user_id'] ) ); ?></strong>
								<span class="aet-meta"><?php echo esc_html( Util::utc_to_local( (string) $aet_note['created_at'] ) ); ?></span>
								<?php if ( 'private' === $aet_note['visibility'] ) : ?>
									<span class="aet-badge aet-badge--private"><?php esc_html_e( 'Private editorial note', 'advercio-editorial-tools' ); ?></span>
								<?php endif; ?>
								<div class="aet-prose"><?php echo wp_kses_post( wpautop( (string) $aet_note['content'] ) ); ?></div>
							</div>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aet-inline-form">
				<?php Admin::form_fields( 'aet_assignment_note' ); ?>
				<input type="hidden" name="id" value="<?php echo (int) $aet_id; ?>">
				<label for="aet-note" class="screen-reader-text"><?php esc_html_e( 'Add a note', 'advercio-editorial-tools' ); ?></label>
				<textarea id="aet-note" name="content" rows="3" class="large-text" required placeholder="<?php esc_attr_e( 'Add a progress note or comment…', 'advercio-editorial-tools' ); ?>"></textarea>
				<div class="aet-inline-form__row">
					<?php if ( current_user_can( 'aet_view_private_notes' ) ) : ?>
						<select name="visibility">
							<option value="shared"><?php esc_html_e( 'Visible to assignee and editors', 'advercio-editorial-tools' ); ?></option>
							<option value="private"><?php esc_html_e( 'Private editorial note (editors only)', 'advercio-editorial-tools' ); ?></option>
						</select>
					<?php endif; ?>
					<button class="button" type="submit"><?php esc_html_e( 'Add note', 'advercio-editorial-tools' ); ?></button>
				</div>
			</form>
		</section>
	</div>

	<aside class="aet-columns__side">
		<?php if ( $aet_targets ) : ?>
			<section class="aet-card">
				<h3 class="aet-card__title"><?php esc_html_e( 'Update status', 'advercio-editorial-tools' ); ?></h3>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php Admin::form_fields( 'aet_assignment_status' ); ?>
					<input type="hidden" name="id" value="<?php echo (int) $aet_id; ?>">
					<div class="aet-button-group">
						<?php foreach ( $aet_targets as $aet_key => $aet_label ) : ?>
							<button type="submit" name="status" value="<?php echo esc_attr( $aet_key ); ?>" class="button<?php echo in_array( $aet_key, array( 'accepted', 'submitted', 'completed' ), true ) ? ' button-primary' : ''; ?><?php echo in_array( $aet_key, array( 'declined', 'cancelled' ), true ) ? ' aet-button-danger' : ''; ?>" <?php echo in_array( $aet_key, array( 'declined', 'cancelled' ), true ) ? 'data-aet-confirm="1"' : ''; ?>><?php echo esc_html( $aet_label ); ?></button>
						<?php endforeach; ?>
					</div>
					<label for="aet-status-note"><?php esc_html_e( 'Note (optional)', 'advercio-editorial-tools' ); ?></label>
					<textarea id="aet-status-note" name="note" rows="2" class="large-text"></textarea>
				</form>
			</section>
		<?php endif; ?>

		<?php if ( ! $aet_closed && ( $aet_can_wk || $aet_can_ed ) ) : ?>
			<section class="aet-card">
				<h3 class="aet-card__title"><?php esc_html_e( 'Progress', 'advercio-editorial-tools' ); ?></h3>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php Admin::form_fields( 'aet_assignment_progress' ); ?>
					<input type="hidden" name="id" value="<?php echo (int) $aet_id; ?>">
					<label for="aet-progress"><?php esc_html_e( 'Completion', 'advercio-editorial-tools' ); ?> <output for="aet-progress" id="aet-progress-out"><?php echo (int) $aet_a['progress']; ?>%</output></label>
					<input id="aet-progress" type="range" name="progress" min="0" max="100" step="5" value="<?php echo (int) $aet_a['progress']; ?>" class="aet-range">
					<textarea name="note" rows="2" class="large-text" placeholder="<?php esc_attr_e( 'What changed? (optional)', 'advercio-editorial-tools' ); ?>"></textarea>
					<button class="button" type="submit"><?php esc_html_e( 'Update progress', 'advercio-editorial-tools' ); ?></button>
				</form>
				<?php if ( current_user_can( 'edit_posts' ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aet-spaced">
						<?php Admin::form_fields( 'aet_assignment_article' ); ?>
						<input type="hidden" name="id" value="<?php echo (int) $aet_id; ?>">
						<button class="button button-primary" type="submit"><?php echo $aet_a['post_id'] ? esc_html__( 'Open linked article', 'advercio-editorial-tools' ) : esc_html__( 'Start writing the article', 'advercio-editorial-tools' ); ?></button>
					</form>
				<?php endif; ?>
			</section>
		<?php endif; ?>

		<section class="aet-card">
			<h3 class="aet-card__title"><?php esc_html_e( 'History', 'advercio-editorial-tools' ); ?></h3>
			<?php if ( ! $activity ) : ?>
				<p class="aet-muted"><?php esc_html_e( 'No history yet.', 'advercio-editorial-tools' ); ?></p>
			<?php else : ?>
				<ol class="aet-timeline aet-timeline--compact">
					<?php foreach ( $activity as $aet_row ) : ?>
						<li class="aet-timeline__item">
							<span class="aet-timeline__dot" aria-hidden="true"></span>
							<div>
								<strong><?php echo esc_html( Activity_Log::actions()[ $aet_row['action'] ] ?? $aet_row['action'] ); ?></strong>
								<span class="aet-meta"><?php echo esc_html( Util::user_name( (int) $aet_row['user_id'] ) . ' · ' . Util::utc_to_local( (string) $aet_row['created_at'] ) ); ?></span>
								<?php foreach ( Activity_Log::details( $aet_row['details'] ) as $aet_k => $aet_v ) : ?>
									<div class="aet-meta"><?php echo esc_html( $aet_k . ': ' . $aet_v ); ?></div>
								<?php endforeach; ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		</section>
	</aside>
</div>
