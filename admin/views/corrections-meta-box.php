<?php
/**
 * Corrections meta box.
 *
 * @package Advercio\EditorialTools
 *
 * @var WP_Post $post
 * @var array   $corrections
 * @var bool    $can_correct
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Corrections;
use Advercio\EditorialTools\Util;
?>
<div class="aet-corrections-box" data-post="<?php echo (int) $post->ID; ?>">
	<?php if ( ! $corrections ) : ?>
		<p class="aet-muted"><?php esc_html_e( 'No corrections recorded for this article.', 'advercio-editorial-tools' ); ?></p>
	<?php else : ?>
		<ol class="aet-timeline aet-timeline--compact">
			<?php foreach ( $corrections as $aet_c ) : ?>
				<li class="aet-timeline__item">
					<span class="aet-timeline__dot" aria-hidden="true"></span>
					<div>
						<strong><?php echo esc_html( Corrections::reasons()[ $aet_c['reason'] ] ?? $aet_c['reason'] ); ?></strong>
						<?php if ( (int) $aet_c['is_public'] ) : ?>
							<span class="aet-badge aet-badge--success"><?php esc_html_e( 'Public notice', 'advercio-editorial-tools' ); ?></span>
						<?php endif; ?>
						<span class="aet-meta"><?php echo esc_html( Util::user_name( (int) $aet_c['editor_id'] ) . ' · ' . Util::utc_to_local( (string) $aet_c['created_at'] ) ); ?></span>
						<div><?php echo wp_kses( (string) $aet_c['description'], Corrections::allowed_html() ); ?></div>
					</div>
				</li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>

	<?php if ( $can_correct ) : ?>
		<details class="aet-details-box">
			<summary class="button"><?php esc_html_e( 'Record a correction', 'advercio-editorial-tools' ); ?></summary>
			<p class="description"><?php esc_html_e( 'Edit and update the article content first, then record what was corrected. WordPress revisions are kept intact.', 'advercio-editorial-tools' ); ?></p>
			<p>
				<label for="aet-corr-reason"><?php esc_html_e( 'Reason', 'advercio-editorial-tools' ); ?></label><br>
				<select id="aet-corr-reason" data-aet-corr="reason">
					<?php foreach ( Corrections::reasons() as $aet_key => $aet_label ) : ?>
						<option value="<?php echo esc_attr( $aet_key ); ?>"><?php echo esc_html( $aet_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p>
				<label for="aet-corr-desc"><?php esc_html_e( 'Correction description (as it should appear to readers)', 'advercio-editorial-tools' ); ?></label>
				<textarea id="aet-corr-desc" class="widefat" rows="3" data-aet-corr="description"></textarea>
			</p>
			<p>
				<label class="aet-check"><input type="checkbox" data-aet-corr="is_public" value="1" checked> <?php esc_html_e( 'Show a public correction notice on the article', 'advercio-editorial-tools' ); ?></label><br>
				<label class="aet-check"><input type="checkbox" data-aet-corr="bump_modified" value="1"> <?php esc_html_e( 'Update the article’s “last updated” timestamp to now', 'advercio-editorial-tools' ); ?></label>
			</p>
			<button type="button" class="button button-primary" data-aet-corr-save><?php esc_html_e( 'Record correction', 'advercio-editorial-tools' ); ?></button>
			<span class="aet-corr-status" role="status" aria-live="polite"></span>
		</details>
	<?php elseif ( 'publish' !== $post->post_status ) : ?>
		<p class="description"><?php esc_html_e( 'Corrections can be recorded once the article is published.', 'advercio-editorial-tools' ); ?></p>
	<?php endif; ?>
</div>
