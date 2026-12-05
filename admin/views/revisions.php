<?php
/**
 * Revision requests view with per-request timeline.
 *
 * @package Advercio\EditorialTools
 *
 * @var array  $result
 * @var string $status
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Admin;
use Advercio\EditorialTools\Revisions;
use Advercio\EditorialTools\Util;
use Advercio\EditorialTools\Workflow;

$aet_filters = array(
	''          => __( 'Open & responded', 'advercio-editorial-tools' ),
	'open'      => __( 'Open', 'advercio-editorial-tools' ),
	'responded' => __( 'Responded', 'advercio-editorial-tools' ),
	'resolved'  => __( 'Resolved', 'advercio-editorial-tools' ),
	'all'       => __( 'All', 'advercio-editorial-tools' ),
);
?>
<ul class="subsubsub aet-status-tabs">
	<?php $aet_i = 0; ?>
	<?php foreach ( $aet_filters as $aet_key => $aet_label ) : ?>
		<li><?php echo $aet_i++ ? '| ' : ''; ?><a class="<?php echo $status === $aet_key ? 'current' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'status', $aet_key, admin_url( 'admin.php?page=aet-revisions' ) ) ); ?>"><?php echo esc_html( $aet_label ); ?></a></li>
	<?php endforeach; ?>
</ul>
<div class="clear"></div>

<?php if ( ! $result['items'] ) : ?>
	<?php echo wp_kses_post( Admin::empty_state( __( 'No revision requests', 'advercio-editorial-tools' ), __( 'When an editor asks for changes to an article, the request and its history appear here.', 'advercio-editorial-tools' ) ) ); ?>
<?php else : ?>
	<?php foreach ( $result['items'] as $aet_r ) : ?>
		<?php
		$aet_pid  = (int) $aet_r['post_id'];
		$aet_open = in_array( $aet_r['status'], array( 'open', 'responded' ), true );
		?>
		<article class="aet-card aet-revision">
			<header class="aet-review__head">
				<h3>
					<?php if ( current_user_can( 'edit_post', $aet_pid ) ) : ?>
						<a href="<?php echo esc_url( Workflow::edit_url( $aet_pid ) ); ?>"><?php echo esc_html( get_the_title( $aet_pid ) ); ?></a>
					<?php else : ?>
						<?php echo esc_html( get_the_title( $aet_pid ) ); ?>
					<?php endif; ?>
				</h3>
				<?php echo wp_kses_post( Admin::badge( 'revision-' . $aet_r['status'], Revisions::statuses()[ $aet_r['status'] ] ?? $aet_r['status'] ) ); ?>
				<?php if ( $aet_r['deadline'] ) : ?>
					<span class="aet-meta<?php echo Util::is_past( (string) $aet_r['deadline'] ) && 'open' === $aet_r['status'] ? ' is-overdue' : ''; ?>">
						<?php
						/* translators: %s: deadline. */
						echo esc_html( sprintf( __( 'Due %s', 'advercio-editorial-tools' ), Util::utc_to_local( (string) $aet_r['deadline'] ) ) );
						?>
					</span>
				<?php endif; ?>
			</header>
			<?php if ( '' !== $aet_r['summary'] ) : ?>
				<p><strong><?php echo esc_html( (string) $aet_r['summary'] ); ?></strong></p>
			<?php endif; ?>

			<ol class="aet-timeline">
				<?php foreach ( Revisions::timeline( $aet_r ) as $aet_step ) : ?>
					<li class="aet-timeline__item">
						<span class="aet-timeline__dot" aria-hidden="true"></span>
						<div>
							<strong><?php echo esc_html( $aet_step['label'] ); ?></strong>
							<span class="aet-meta"><?php echo esc_html( $aet_step['user'] . ' · ' . Util::utc_to_local( $aet_step['time'] ) ); ?></span>
							<?php if ( '' !== $aet_step['body'] ) : ?>
								<div class="aet-prose"><?php echo wp_kses_post( wpautop( $aet_step['body'] ) ); ?></div>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ol>

			<?php if ( $aet_open ) : ?>
				<div class="aet-review__decisions">
					<?php if ( current_user_can( 'edit_post', $aet_pid ) && ( get_current_user_id() === (int) $aet_r['requested_to'] || current_user_can( 'aet_submit_post', $aet_pid ) ) ) : ?>
						<details class="aet-details-box" <?php echo 'open' === $aet_r['status'] && get_current_user_id() === (int) $aet_r['requested_to'] ? 'open' : ''; ?>>
							<summary class="button button-primary"><?php esc_html_e( 'Respond', 'advercio-editorial-tools' ); ?></summary>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php Admin::form_fields( 'aet_revision_action' ); ?>
								<input type="hidden" name="request_id" value="<?php echo (int) $aet_r['id']; ?>">
								<input type="hidden" name="revision_action" value="respond">
								<label><?php esc_html_e( 'What did you change?', 'advercio-editorial-tools' ); ?><textarea name="response" rows="3" class="large-text" required></textarea></label>
								<label class="aet-check"><input type="checkbox" name="resubmit" value="1" checked> <?php esc_html_e( 'Resubmit the article for review', 'advercio-editorial-tools' ); ?></label>
								<button class="button button-primary"><?php esc_html_e( 'Send response', 'advercio-editorial-tools' ); ?></button>
							</form>
						</details>
					<?php endif; ?>
					<?php if ( current_user_can( 'aet_review_post', $aet_pid ) ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php Admin::form_fields( 'aet_revision_action' ); ?>
							<input type="hidden" name="request_id" value="<?php echo (int) $aet_r['id']; ?>">
							<button class="button" name="revision_action" value="resolve"><?php esc_html_e( 'Mark resolved', 'advercio-editorial-tools' ); ?></button>
							<button class="button aet-button-danger" name="revision_action" value="cancel" data-aet-confirm="1"><?php esc_html_e( 'Cancel request', 'advercio-editorial-tools' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</article>
	<?php endforeach; ?>
	<?php echo Admin::pagination( (int) $result['total'], 50, max( 1, Util::query_int( 'paged' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<?php endif; ?>
