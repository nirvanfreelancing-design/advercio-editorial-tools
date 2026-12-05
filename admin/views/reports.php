<?php
/**
 * Reports view.
 *
 * @package Advercio\EditorialTools
 *
 * @var string         $report
 * @var array          $filters
 * @var array|WP_Error $data
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Admin;
use Advercio\EditorialTools\Reporters;
use Advercio\EditorialTools\Reports;
use Advercio\EditorialTools\Revisions;

$aet_defs    = Reports::definitions();
$aet_allowed = $aet_defs[ $report ]['filters'];
?>
<div class="aet-columns aet-columns--reports">
	<nav class="aet-report-nav aet-card" aria-label="<?php esc_attr_e( 'Reports', 'advercio-editorial-tools' ); ?>">
		<ul>
			<?php foreach ( $aet_defs as $aet_key => $aet_def ) : ?>
				<li><a class="<?php echo $aet_key === $report ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=aet-reports&report=' . $aet_key ) ); ?>"><?php echo esc_html( $aet_def['label'] ); ?></a></li>
			<?php endforeach; ?>
		</ul>
	</nav>
	<div class="aet-columns__main">
		<form class="aet-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="aet-reports">
			<input type="hidden" name="report" value="<?php echo esc_attr( $report ); ?>">
			<?php if ( in_array( 'date', $aet_allowed, true ) ) : ?>
				<label><span><?php esc_html_e( 'From', 'advercio-editorial-tools' ); ?></span><input type="date" name="from" value="<?php echo esc_attr( $filters['from'] ); ?>"></label>
				<label><span><?php esc_html_e( 'To', 'advercio-editorial-tools' ); ?></span><input type="date" name="to" value="<?php echo esc_attr( $filters['to'] ); ?>"></label>
			<?php endif; ?>
			<?php if ( in_array( 'user', $aet_allowed, true ) ) : ?>
				<label><span><?php esc_html_e( 'User', 'advercio-editorial-tools' ); ?></span>
					<select name="user"><option value="0"><?php esc_html_e( 'All', 'advercio-editorial-tools' ); ?></option>
						<?php foreach ( Admin::user_options( 'aet_view_dashboard' ) as $aet_id => $aet_name ) : ?>
							<option value="<?php echo (int) $aet_id; ?>" <?php selected( $filters['user'], $aet_id ); ?>><?php echo esc_html( $aet_name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
			<?php if ( in_array( 'department', $aet_allowed, true ) ) : ?>
				<label><span><?php esc_html_e( 'Department', 'advercio-editorial-tools' ); ?></span>
					<select name="department"><option value=""><?php esc_html_e( 'All', 'advercio-editorial-tools' ); ?></option>
						<?php foreach ( Reporters::departments() as $aet_dep ) : ?>
							<option value="<?php echo esc_attr( $aet_dep ); ?>" <?php selected( $filters['department'], $aet_dep ); ?>><?php echo esc_html( $aet_dep ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
			<?php if ( in_array( 'category', $aet_allowed, true ) ) : ?>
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
			<?php endif; ?>
			<?php if ( in_array( 'status', $aet_allowed, true ) ) : ?>
				<label><span><?php esc_html_e( 'Status', 'advercio-editorial-tools' ); ?></span>
					<select name="status"><option value=""><?php esc_html_e( 'All', 'advercio-editorial-tools' ); ?></option>
						<?php foreach ( Revisions::statuses() as $aet_k => $aet_l ) : ?>
							<option value="<?php echo esc_attr( $aet_k ); ?>" <?php selected( $filters['status'], $aet_k ); ?>><?php echo esc_html( $aet_l ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
			<div class="aet-filters__actions"><button class="button button-primary"><?php esc_html_e( 'Run report', 'advercio-editorial-tools' ); ?></button></div>
		</form>

		<section class="aet-card">
			<div class="aet-card__head">
				<h3 class="aet-card__title"><?php echo esc_html( $aet_defs[ $report ]['label'] ); ?></h3>
				<?php if ( ! is_wp_error( $data ) && current_user_can( 'aet_export_reports' ) && $data['rows'] ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( Reports::EXPORT_ACTION ); ?>">
						<?php wp_nonce_field( Reports::EXPORT_ACTION ); ?>
						<input type="hidden" name="report" value="<?php echo esc_attr( $report ); ?>">
						<?php foreach ( array( 'from', 'to', 'user', 'category', 'department', 'status' ) as $aet_f ) : ?>
							<input type="hidden" name="<?php echo esc_attr( $aet_f ); ?>" value="<?php echo esc_attr( (string) $filters[ $aet_f ] ); ?>">
						<?php endforeach; ?>
						<button class="button"><span class="dashicons dashicons-download" aria-hidden="true"></span> <?php esc_html_e( 'Export CSV', 'advercio-editorial-tools' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
			<?php if ( is_wp_error( $data ) ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $data->get_error_message() ); ?></p></div>
			<?php elseif ( ! $data['rows'] ) : ?>
				<?php echo wp_kses_post( Admin::empty_state( __( 'No data for these filters', 'advercio-editorial-tools' ), __( 'Try a wider date range or remove some filters.', 'advercio-editorial-tools' ) ) ); ?>
			<?php else : ?>
				<?php if ( in_array( 'date', $aet_allowed, true ) ) : ?>
					<p class="aet-muted">
						<?php
						/* translators: 1: from date, 2: to date, 3: timezone. */
						echo esc_html( sprintf( __( 'Period: %1$s to %2$s (%3$s).', 'advercio-editorial-tools' ), $filters['from'], $filters['to'], wp_timezone_string() ) );
						?>
					</p>
				<?php endif; ?>
				<div class="aet-table-scroll">
					<table class="widefat striped aet-table">
						<thead><tr>
							<?php foreach ( $data['columns'] as $aet_label ) : ?>
								<th scope="col"><?php echo esc_html( $aet_label ); ?></th>
							<?php endforeach; ?>
						</tr></thead>
						<tbody>
							<?php foreach ( $data['rows'] as $aet_row ) : ?>
								<tr>
									<?php foreach ( array_keys( $data['columns'] ) as $aet_col ) : ?>
										<td><?php echo esc_html( (string) ( $aet_row[ $aet_col ] ?? '' ) ); ?></td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
			<?php if ( ! is_wp_error( $data ) && '' !== $data['note'] ) : ?>
				<p class="aet-note"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span> <?php echo esc_html( $data['note'] ); ?></p>
			<?php endif; ?>
		</section>
	</div>
</div>
