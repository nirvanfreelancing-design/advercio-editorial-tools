<?php
/**
 * Assignments list view.
 *
 * @package Advercio\EditorialTools
 *
 * @var array $result
 * @var array $args
 * @var array $counts
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Admin;
use Advercio\EditorialTools\Assignments;
use Advercio\EditorialTools\Reporters;
use Advercio\EditorialTools\Util;

$aet_base   = admin_url( 'admin.php?page=aet-assignments' );
$aet_status = $args['status'][0] ?? '';
?>
<div class="aet-toolbar">
	<ul class="subsubsub aet-status-tabs">
		<li><a href="<?php echo esc_url( $aet_base ); ?>" class="<?php echo '' === $aet_status ? 'current' : ''; ?>"><?php esc_html_e( 'All', 'advercio-editorial-tools' ); ?> <span class="count">(<?php echo (int) array_sum( $counts ); ?>)</span></a></li>
		<?php foreach ( Assignments::statuses() as $aet_key => $aet_label ) : ?>
			<?php
			if ( empty( $counts[ $aet_key ] ) ) {
				continue;
			}
			?>
			<li>| <a href="<?php echo esc_url( add_query_arg( 'status', $aet_key, $aet_base ) ); ?>" class="<?php echo $aet_status === $aet_key ? 'current' : ''; ?>"><?php echo esc_html( $aet_label ); ?> <span class="count">(<?php echo (int) $counts[ $aet_key ]; ?>)</span></a></li>
		<?php endforeach; ?>
	</ul>
	<?php if ( current_user_can( 'aet_create_assignments' ) ) : ?>
		<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'action', 'new', $aet_base ) ); ?>"><?php esc_html_e( 'New assignment', 'advercio-editorial-tools' ); ?></a>
	<?php endif; ?>
</div>

<form class="aet-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
	<input type="hidden" name="page" value="aet-assignments">
	<?php if ( $aet_status ) : ?>
		<input type="hidden" name="status" value="<?php echo esc_attr( $aet_status ); ?>">
	<?php endif; ?>
	<label><span><?php esc_html_e( 'Search', 'advercio-editorial-tools' ); ?></span><input type="search" name="s" value="<?php echo esc_attr( $args['search'] ); ?>"></label>
	<label><span><?php esc_html_e( 'Priority', 'advercio-editorial-tools' ); ?></span>
		<select name="priority"><option value=""><?php esc_html_e( 'Any', 'advercio-editorial-tools' ); ?></option>
			<?php foreach ( Assignments::priorities() as $aet_key => $aet_label ) : ?>
				<option value="<?php echo esc_attr( $aet_key ); ?>" <?php selected( $args['priority'], $aet_key ); ?>><?php echo esc_html( $aet_label ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<?php if ( current_user_can( 'aet_view_all_assignments' ) ) : ?>
		<label><span><?php esc_html_e( 'Assignee', 'advercio-editorial-tools' ); ?></span>
			<select name="assignee"><option value="0"><?php esc_html_e( 'Anyone', 'advercio-editorial-tools' ); ?></option>
				<?php foreach ( Admin::user_options() as $aet_id => $aet_name ) : ?>
					<option value="<?php echo (int) $aet_id; ?>" <?php selected( $args['assignee_id'], $aet_id ); ?>><?php echo esc_html( $aet_name ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label><span><?php esc_html_e( 'Reporter', 'advercio-editorial-tools' ); ?></span>
			<select name="reporter"><option value="0"><?php esc_html_e( 'Any', 'advercio-editorial-tools' ); ?></option>
				<?php foreach ( Reporters::options() as $aet_id => $aet_name ) : ?>
					<option value="<?php echo (int) $aet_id; ?>" <?php selected( $args['reporter_id'], $aet_id ); ?>><?php echo esc_html( $aet_name ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
	<?php endif; ?>
	<label><span><?php esc_html_e( 'Sort by', 'advercio-editorial-tools' ); ?></span>
		<select name="orderby">
			<option value="deadline" <?php selected( $args['orderby'], 'deadline' ); ?>><?php esc_html_e( 'Deadline', 'advercio-editorial-tools' ); ?></option>
			<option value="priority" <?php selected( $args['orderby'], 'priority' ); ?>><?php esc_html_e( 'Priority', 'advercio-editorial-tools' ); ?></option>
			<option value="updated" <?php selected( $args['orderby'], 'updated' ); ?>><?php esc_html_e( 'Last updated', 'advercio-editorial-tools' ); ?></option>
			<option value="created" <?php selected( $args['orderby'], 'created' ); ?>><?php esc_html_e( 'Newest', 'advercio-editorial-tools' ); ?></option>
		</select>
	</label>
	<label class="aet-check"><input type="checkbox" name="overdue" value="1" <?php checked( $args['overdue'] ); ?>> <?php esc_html_e( 'Overdue only', 'advercio-editorial-tools' ); ?></label>
	<div class="aet-filters__actions"><button class="button" type="submit"><?php esc_html_e( 'Filter', 'advercio-editorial-tools' ); ?></button></div>
</form>

<?php if ( ! $result['items'] ) : ?>
	<?php
	echo wp_kses_post(
		Admin::empty_state(
			__( 'No assignments found', 'advercio-editorial-tools' ),
			current_user_can( 'aet_create_assignments' ) ? __( 'Create an assignment to brief a reporter on a story, with a deadline and instructions.', 'advercio-editorial-tools' ) : __( 'When an editor assigns you a story it will appear here.', 'advercio-editorial-tools' ),
			current_user_can( 'aet_create_assignments' ) ? add_query_arg( 'action', 'new', $aet_base ) : '',
			__( 'Create assignment', 'advercio-editorial-tools' )
		)
	);
	?>
<?php else : ?>
	<table class="widefat striped aet-table">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Assignment', 'advercio-editorial-tools' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Status', 'advercio-editorial-tools' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Priority', 'advercio-editorial-tools' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Assignee', 'advercio-editorial-tools' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Deadline', 'advercio-editorial-tools' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Progress', 'advercio-editorial-tools' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $result['items'] as $aet_a ) : ?>
				<tr>
					<td>
						<strong><a href="<?php echo esc_url( Assignments::url( $aet_a['id'] ) ); ?>"><?php echo esc_html( $aet_a['title'] ); ?></a></strong>
						<?php if ( $aet_a['reporter_id'] ) : ?>
							<div class="aet-meta"><?php echo esc_html( get_the_title( $aet_a['reporter_id'] ) ); ?></div>
						<?php endif; ?>
					</td>
					<td><?php echo wp_kses_post( Admin::badge( $aet_a['status'], Assignments::statuses()[ $aet_a['status'] ] ?? $aet_a['status'] ) ); ?></td>
					<td><?php echo wp_kses_post( Admin::badge( 'priority-' . $aet_a['priority'], Assignments::priorities()[ $aet_a['priority'] ] ?? $aet_a['priority'] ) ); ?></td>
					<td><?php echo $aet_a['assignee_id'] ? esc_html( Util::user_name( $aet_a['assignee_id'] ) ) : '<em>' . esc_html__( 'Unassigned', 'advercio-editorial-tools' ) . '</em>'; ?></td>
					<td class="<?php echo $aet_a['is_overdue'] ? 'is-overdue' : ''; ?>">
						<?php echo $aet_a['deadline'] ? esc_html( Util::utc_to_local( $aet_a['deadline'] ) ) : '—'; ?>
						<?php if ( $aet_a['is_overdue'] ) : ?>
							<span class="aet-badge aet-badge--overdue"><?php esc_html_e( 'Overdue', 'advercio-editorial-tools' ); ?></span>
						<?php endif; ?>
					</td>
					<td><span class="aet-progress" role="progressbar" aria-valuenow="<?php echo (int) $aet_a['progress']; ?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?php echo (int) $aet_a['progress']; ?>%"></span></span> <?php echo (int) $aet_a['progress']; ?>%</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php echo Admin::pagination( (int) $result['total'], (int) $args['per_page'], (int) $args['page'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in helper. ?>
<?php endif; ?>
