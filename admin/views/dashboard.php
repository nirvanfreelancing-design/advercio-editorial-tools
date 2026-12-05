<?php
/**
 * Dashboard view.
 *
 * @package Advercio\EditorialTools
 *
 * @var array $filters
 * @var array $stats
 * @var array $my_assignments
 * @var array $reviews
 * @var WP_Post[] $recent
 * @var WP_Post[] $upcoming_posts
 * @var array $upcoming_deadlines
 * @var array $activity
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Activity_Log;
use Advercio\EditorialTools\Admin;
use Advercio\EditorialTools\Assignments;
use Advercio\EditorialTools\Dashboard;
use Advercio\EditorialTools\Reporters;
use Advercio\EditorialTools\Util;
use Advercio\EditorialTools\Workflow;

$aet_sees_all = Dashboard::sees_all();
?>
<form class="aet-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
	<input type="hidden" name="page" value="<?php echo esc_attr( Admin::MENU_SLUG ); ?>">
	<label><span><?php esc_html_e( 'From', 'advercio-editorial-tools' ); ?></span><input type="date" name="from" value="<?php echo esc_attr( $filters['from'] ); ?>"></label>
	<label><span><?php esc_html_e( 'To', 'advercio-editorial-tools' ); ?></span><input type="date" name="to" value="<?php echo esc_attr( $filters['to'] ); ?>"></label>
	<?php if ( $aet_sees_all ) : ?>
		<label><span><?php esc_html_e( 'Author', 'advercio-editorial-tools' ); ?></span>
			<select name="author"><option value="0"><?php esc_html_e( 'All', 'advercio-editorial-tools' ); ?></option>
				<?php foreach ( Admin::user_options( 'edit_posts' ) as $aet_id => $aet_name ) : ?>
					<option value="<?php echo (int) $aet_id; ?>" <?php selected( $filters['author'], $aet_id ); ?>><?php echo esc_html( $aet_name ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label><span><?php esc_html_e( 'Reporter', 'advercio-editorial-tools' ); ?></span>
			<select name="reporter"><option value="0"><?php esc_html_e( 'All', 'advercio-editorial-tools' ); ?></option>
				<?php foreach ( Reporters::options() as $aet_id => $aet_name ) : ?>
					<option value="<?php echo (int) $aet_id; ?>" <?php selected( $filters['reporter'], $aet_id ); ?>><?php echo esc_html( $aet_name ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label><span><?php esc_html_e( 'Editor', 'advercio-editorial-tools' ); ?></span>
			<select name="editor"><option value="0"><?php esc_html_e( 'All', 'advercio-editorial-tools' ); ?></option>
				<?php foreach ( Workflow::reviewer_options() as $aet_id => $aet_name ) : ?>
					<option value="<?php echo (int) $aet_id; ?>" <?php selected( $filters['editor'], $aet_id ); ?>><?php echo esc_html( $aet_name ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
	<?php endif; ?>
	<label><span><?php esc_html_e( 'Category', 'advercio-editorial-tools' ); ?></span>
		<?php
		wp_dropdown_categories(
			array(
				'name'            => 'category',
				'show_option_all' => __( 'All', 'advercio-editorial-tools' ),
				'selected'        => (int) $filters['category'],
				'hide_empty'      => false,
				'hierarchical'    => true,
			)
		);
		?>
	</label>
	<label><span><?php esc_html_e( 'Status', 'advercio-editorial-tools' ); ?></span>
		<select name="state"><option value=""><?php esc_html_e( 'All', 'advercio-editorial-tools' ); ?></option>
			<?php foreach ( Workflow::states() as $aet_key => $aet_label ) : ?>
				<option value="<?php echo esc_attr( $aet_key ); ?>" <?php selected( $filters['state'], $aet_key ); ?>><?php echo esc_html( $aet_label ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<div class="aet-filters__actions">
		<button class="button button-primary" type="submit"><?php esc_html_e( 'Apply', 'advercio-editorial-tools' ); ?></button>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::MENU_SLUG ) ); ?>"><?php esc_html_e( 'Reset', 'advercio-editorial-tools' ); ?></a>
	</div>
</form>

<?php if ( ! $aet_sees_all ) : ?>
	<p class="aet-scope-note"><?php esc_html_e( 'Showing your own assignments and articles.', 'advercio-editorial-tools' ); ?></p>
<?php endif; ?>

<div class="aet-stats">
	<?php foreach ( $stats as $aet_key => $aet_stat ) : ?>
		<a class="aet-stat aet-stat--<?php echo esc_attr( $aet_stat['tone'] ); ?>" href="<?php echo esc_url( $aet_stat['url'] ); ?>">
			<span class="aet-stat__value"><?php echo esc_html( number_format_i18n( $aet_stat['value'] ) ); ?></span>
			<span class="aet-stat__label"><?php echo esc_html( $aet_stat['label'] ); ?></span>
		</a>
	<?php endforeach; ?>
</div>

<div class="aet-quick">
	<?php if ( current_user_can( 'aet_create_assignments' ) ) : ?>
		<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=aet-assignments&action=new' ) ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> <?php esc_html_e( 'New assignment', 'advercio-editorial-tools' ); ?></a>
	<?php endif; ?>
	<?php if ( current_user_can( 'edit_posts' ) ) : ?>
		<a class="button" href="<?php echo esc_url( admin_url( 'post-new.php' ) ); ?>"><span class="dashicons dashicons-edit" aria-hidden="true"></span> <?php esc_html_e( 'Write article', 'advercio-editorial-tools' ); ?></a>
	<?php endif; ?>
	<?php if ( current_user_can( 'aet_review_articles' ) ) : ?>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=aet-reviews' ) ); ?>"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <?php esc_html_e( 'Review queue', 'advercio-editorial-tools' ); ?></a>
	<?php endif; ?>
	<?php if ( current_user_can( 'aet_view_calendar' ) ) : ?>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=aet-calendar' ) ); ?>"><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span> <?php esc_html_e( 'Calendar', 'advercio-editorial-tools' ); ?></a>
	<?php endif; ?>
	<?php if ( current_user_can( 'aet_view_reports' ) ) : ?>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=aet-reports' ) ); ?>"><span class="dashicons dashicons-chart-bar" aria-hidden="true"></span> <?php esc_html_e( 'Reports', 'advercio-editorial-tools' ); ?></a>
	<?php endif; ?>
</div>

<div class="aet-grid">
	<section class="aet-card">
		<h3 class="aet-card__title"><?php esc_html_e( 'My assignments', 'advercio-editorial-tools' ); ?></h3>
		<?php if ( ! $my_assignments ) : ?>
			<?php echo wp_kses_post( Admin::empty_state( __( 'No open assignments', 'advercio-editorial-tools' ), __( 'Stories assigned to you will appear here with their deadlines.', 'advercio-editorial-tools' ) ) ); ?>
		<?php else : ?>
			<ul class="aet-list">
				<?php foreach ( $my_assignments as $aet_a ) : ?>
					<li>
						<a href="<?php echo esc_url( Assignments::url( $aet_a['id'] ) ); ?>"><?php echo esc_html( $aet_a['title'] ); ?></a>
						<?php echo wp_kses_post( Admin::badge( $aet_a['status'], Assignments::statuses()[ $aet_a['status'] ] ?? $aet_a['status'] ) ); ?>
						<?php if ( $aet_a['deadline'] ) : ?>
							<span class="aet-meta<?php echo $aet_a['is_overdue'] ? ' is-overdue' : ''; ?>"><?php echo esc_html( Util::utc_to_local( $aet_a['deadline'] ) ); ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>

	<?php if ( current_user_can( 'aet_review_articles' ) ) : ?>
		<section class="aet-card">
			<h3 class="aet-card__title"><?php esc_html_e( 'Pending editorial reviews', 'advercio-editorial-tools' ); ?></h3>
			<?php if ( ! $reviews ) : ?>
				<?php echo wp_kses_post( Admin::empty_state( __( 'Review queue is clear', 'advercio-editorial-tools' ), __( 'Submitted articles waiting for an editor will appear here.', 'advercio-editorial-tools' ) ) ); ?>
			<?php else : ?>
				<ul class="aet-list">
					<?php foreach ( $reviews as $aet_item ) : ?>
						<li>
							<a href="<?php echo esc_url( Workflow::edit_url( (int) $aet_item['post']->ID ) ); ?>"><?php echo esc_html( get_the_title( $aet_item['post'] ) ); ?></a>
							<?php echo wp_kses_post( Admin::badge( $aet_item['state'], Workflow::states()[ $aet_item['state'] ] ?? '' ) ); ?>
							<span class="aet-meta"><?php echo esc_html( Util::user_name( (int) $aet_item['post']->post_author ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<section class="aet-card">
		<h3 class="aet-card__title"><?php esc_html_e( 'Recently updated articles', 'advercio-editorial-tools' ); ?></h3>
		<?php if ( ! $recent ) : ?>
			<?php echo wp_kses_post( Admin::empty_state( __( 'No articles yet', 'advercio-editorial-tools' ), __( 'Articles matching the filters will appear here.', 'advercio-editorial-tools' ) ) ); ?>
		<?php else : ?>
			<ul class="aet-list">
				<?php foreach ( $recent as $aet_post ) : ?>
					<?php $aet_state = Workflow::get_state( (int) $aet_post->ID ); ?>
					<li>
						<a href="<?php echo esc_url( Workflow::edit_url( (int) $aet_post->ID ) ); ?>"><?php echo esc_html( get_the_title( $aet_post ) ? get_the_title( $aet_post ) : __( '(no title)', 'advercio-editorial-tools' ) ); ?></a>
						<?php echo wp_kses_post( Admin::badge( $aet_state, Workflow::states()[ $aet_state ] ?? '' ) ); ?>
						<span class="aet-meta"><?php echo esc_html( Util::relative( $aet_post->post_modified_gmt ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>

	<section class="aet-card">
		<h3 class="aet-card__title"><?php esc_html_e( 'Upcoming publication & deadlines', 'advercio-editorial-tools' ); ?></h3>
		<?php if ( ! $upcoming_posts && ! $upcoming_deadlines ) : ?>
			<?php echo wp_kses_post( Admin::empty_state( __( 'Nothing coming up', 'advercio-editorial-tools' ), __( 'Scheduled articles and assignment deadlines for the next seven days will appear here.', 'advercio-editorial-tools' ) ) ); ?>
		<?php else : ?>
			<ul class="aet-list">
				<?php foreach ( $upcoming_posts as $aet_post ) : ?>
					<li>
						<span class="dashicons dashicons-clock" aria-hidden="true"></span>
						<a href="<?php echo esc_url( Workflow::edit_url( (int) $aet_post->ID ) ); ?>"><?php echo esc_html( get_the_title( $aet_post ) ); ?></a>
						<?php echo wp_kses_post( Admin::badge( 'scheduled', __( 'Scheduled', 'advercio-editorial-tools' ) ) ); ?>
						<span class="aet-meta"><?php echo esc_html( Util::utc_to_local( $aet_post->post_date_gmt ) ); ?></span>
					</li>
				<?php endforeach; ?>
				<?php foreach ( $upcoming_deadlines as $aet_a ) : ?>
					<li>
						<span class="dashicons dashicons-flag" aria-hidden="true"></span>
						<a href="<?php echo esc_url( Assignments::url( $aet_a['id'] ) ); ?>"><?php echo esc_html( $aet_a['title'] ); ?></a>
						<?php echo wp_kses_post( Admin::badge( 'deadline', __( 'Deadline', 'advercio-editorial-tools' ) ) ); ?>
						<span class="aet-meta"><?php echo esc_html( Util::utc_to_local( $aet_a['deadline'] ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>

	<section class="aet-card aet-card--wide">
		<h3 class="aet-card__title"><?php esc_html_e( 'Recent editorial activity', 'advercio-editorial-tools' ); ?></h3>
		<?php if ( ! $activity ) : ?>
			<?php echo wp_kses_post( Admin::empty_state( __( 'No activity yet', 'advercio-editorial-tools' ), __( 'Assignments, submissions, approvals and publications will be recorded here.', 'advercio-editorial-tools' ) ) ); ?>
		<?php else : ?>
			<ol class="aet-timeline">
				<?php foreach ( $activity as $aet_row ) : ?>
					<li class="aet-timeline__item">
						<span class="aet-timeline__dot" aria-hidden="true"></span>
						<div>
							<strong><?php echo esc_html( Util::user_name( (int) $aet_row['user_id'] ) ); ?></strong>
							<?php echo esc_html( Activity_Log::describe( $aet_row ) ); ?>
							<span class="aet-meta"><?php echo esc_html( Util::relative( (string) $aet_row['created_at'] ) ); ?></span>
						</div>
					</li>
				<?php endforeach; ?>
			</ol>
			<?php if ( current_user_can( 'aet_view_activity_log' ) ) : ?>
				<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=aet-activity' ) ); ?>"><?php esc_html_e( 'View full activity log →', 'advercio-editorial-tools' ); ?></a></p>
			<?php endif; ?>
		<?php endif; ?>
	</section>
</div>
