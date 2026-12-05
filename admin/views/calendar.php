<?php
/**
 * Editorial calendar (rendered client-side from the REST API).
 *
 * @package Advercio\EditorialTools
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Admin;
use Advercio\EditorialTools\Reporters;
use Advercio\EditorialTools\Workflow;
?>
<div class="aet-calendar" id="aet-calendar" data-view="">
	<div class="aet-calendar__toolbar">
		<div class="aet-calendar__nav">
			<button type="button" class="button" data-cal="prev" aria-label="<?php esc_attr_e( 'Previous', 'advercio-editorial-tools' ); ?>">&lsaquo;</button>
			<button type="button" class="button" data-cal="today"><?php esc_html_e( 'Today', 'advercio-editorial-tools' ); ?></button>
			<button type="button" class="button" data-cal="next" aria-label="<?php esc_attr_e( 'Next', 'advercio-editorial-tools' ); ?>">&rsaquo;</button>
			<h3 class="aet-calendar__title" aria-live="polite"></h3>
		</div>
		<div class="aet-calendar__views" role="group" aria-label="<?php esc_attr_e( 'Calendar view', 'advercio-editorial-tools' ); ?>">
			<button type="button" class="button" data-view="month"><?php esc_html_e( 'Month', 'advercio-editorial-tools' ); ?></button>
			<button type="button" class="button" data-view="week"><?php esc_html_e( 'Week', 'advercio-editorial-tools' ); ?></button>
			<button type="button" class="button" data-view="day"><?php esc_html_e( 'Day', 'advercio-editorial-tools' ); ?></button>
			<button type="button" class="button" data-view="list"><?php esc_html_e( 'List', 'advercio-editorial-tools' ); ?></button>
		</div>
	</div>
	<div class="aet-filters aet-calendar__filters">
		<label><span><?php esc_html_e( 'Reporter', 'advercio-editorial-tools' ); ?></span>
			<select data-filter="reporter"><option value=""><?php esc_html_e( 'All', 'advercio-editorial-tools' ); ?></option>
				<?php foreach ( Reporters::options() as $aet_id => $aet_name ) : ?>
					<option value="<?php echo (int) $aet_id; ?>"><?php echo esc_html( $aet_name ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label><span><?php esc_html_e( 'Editor', 'advercio-editorial-tools' ); ?></span>
			<select data-filter="editor"><option value=""><?php esc_html_e( 'All', 'advercio-editorial-tools' ); ?></option>
				<?php foreach ( Workflow::reviewer_options() as $aet_id => $aet_name ) : ?>
					<option value="<?php echo (int) $aet_id; ?>"><?php echo esc_html( $aet_name ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label><span><?php esc_html_e( 'Category', 'advercio-editorial-tools' ); ?></span>
			<?php
			wp_dropdown_categories(
				array(
					'name'            => 'aet-cal-category',
					'show_option_all' => __( 'All', 'advercio-editorial-tools' ),
					'hide_empty'      => false,
					'hierarchical'    => true,
					'class'           => 'aet-cal-category',
				)
			);
			?>
		</label>
		<ul class="aet-legend">
			<li><span class="aet-dot aet-dot--scheduled"></span><?php esc_html_e( 'Scheduled', 'advercio-editorial-tools' ); ?></li>
			<li><span class="aet-dot aet-dot--published"></span><?php esc_html_e( 'Published', 'advercio-editorial-tools' ); ?></li>
			<li><span class="aet-dot aet-dot--pending"></span><?php esc_html_e( 'Pending approval', 'advercio-editorial-tools' ); ?></li>
			<li><span class="aet-dot aet-dot--deadline"></span><?php esc_html_e( 'Assignment deadline', 'advercio-editorial-tools' ); ?></li>
			<li><span class="aet-dot aet-dot--overdue"></span><?php esc_html_e( 'Overdue', 'advercio-editorial-tools' ); ?></li>
		</ul>
	</div>
	<p class="aet-muted aet-calendar__hint">
		<?php
		/* translators: %s: timezone. */
		printf( esc_html__( 'All times in %s.', 'advercio-editorial-tools' ), '<strong>' . esc_html( wp_timezone_string() ) . '</strong>' );
		?>
		<?php esc_html_e( 'Drag approved or scheduled articles and assignment deadlines to another day to reschedule them. Scheduling uses WordPress scheduled publishing.', 'advercio-editorial-tools' ); ?>
	</p>
	<div class="aet-calendar__status" role="status" aria-live="polite"></div>
	<div class="aet-calendar__body aet-card"></div>
	<noscript><p><?php esc_html_e( 'The calendar requires JavaScript.', 'advercio-editorial-tools' ); ?></p></noscript>
</div>
<?php unset( $aet_id, $aet_name ); ?>
