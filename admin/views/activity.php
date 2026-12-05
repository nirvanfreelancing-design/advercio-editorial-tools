<?php
/**
 * Activity log view.
 *
 * @package Advercio\EditorialTools
 *
 * @var array $result
 * @var array $args
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Activity_Log;
use Advercio\EditorialTools\Admin;
use Advercio\EditorialTools\Assignments;
use Advercio\EditorialTools\Util;
?>
<form class="aet-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
	<input type="hidden" name="page" value="aet-activity">
	<label><span><?php esc_html_e( 'Action', 'advercio-editorial-tools' ); ?></span>
		<select name="log_action"><option value=""><?php esc_html_e( 'All actions', 'advercio-editorial-tools' ); ?></option>
			<?php foreach ( Activity_Log::actions() as $aet_key => $aet_label ) : ?>
				<option value="<?php echo esc_attr( $aet_key ); ?>" <?php selected( $args['action'], $aet_key ); ?>><?php echo esc_html( $aet_label ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<label><span><?php esc_html_e( 'User', 'advercio-editorial-tools' ); ?></span>
		<select name="user"><option value="0"><?php esc_html_e( 'Anyone', 'advercio-editorial-tools' ); ?></option>
			<?php foreach ( Admin::user_options( 'aet_view_dashboard' ) as $aet_id => $aet_name ) : ?>
				<option value="<?php echo (int) $aet_id; ?>" <?php selected( $args['user_id'], $aet_id ); ?>><?php echo esc_html( $aet_name ); ?></option>
			<?php endforeach; ?>
		</select>
	</label>
	<label><span><?php esc_html_e( 'From', 'advercio-editorial-tools' ); ?></span><input type="date" name="from" value="<?php echo esc_attr( Util::query_date( 'from' ) ); ?>"></label>
	<label><span><?php esc_html_e( 'To', 'advercio-editorial-tools' ); ?></span><input type="date" name="to" value="<?php echo esc_attr( Util::query_date( 'to' ) ); ?>"></label>
	<label><span><?php esc_html_e( 'Article ID', 'advercio-editorial-tools' ); ?></span><input type="number" min="0" name="post_id" value="<?php echo $args['post_id'] ? (int) $args['post_id'] : ''; ?>"></label>
	<div class="aet-filters__actions"><button class="button"><?php esc_html_e( 'Filter', 'advercio-editorial-tools' ); ?></button></div>
</form>

<p class="aet-muted"><?php esc_html_e( 'The audit log is append-only. It records who performed each editorial action and when; it never stores passwords, tokens, IP addresses or contact details.', 'advercio-editorial-tools' ); ?></p>

<?php if ( ! $result['items'] ) : ?>
	<?php echo wp_kses_post( Admin::empty_state( __( 'No matching activity', 'advercio-editorial-tools' ), __( 'Editorial actions will be recorded here as your team works.', 'advercio-editorial-tools' ) ) ); ?>
<?php else : ?>
	<table class="widefat striped aet-table">
		<thead><tr>
			<th scope="col"><?php esc_html_e( 'When', 'advercio-editorial-tools' ); ?></th>
			<th scope="col"><?php esc_html_e( 'User', 'advercio-editorial-tools' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Action', 'advercio-editorial-tools' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Item', 'advercio-editorial-tools' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Details', 'advercio-editorial-tools' ); ?></th>
		</tr></thead>
		<tbody>
			<?php foreach ( $result['items'] as $aet_row ) : ?>
				<tr>
					<td><?php echo esc_html( Util::utc_to_local( (string) $aet_row['created_at'] ) ); ?></td>
					<td><?php echo esc_html( Util::user_name( (int) $aet_row['user_id'] ) ); ?></td>
					<td><?php echo esc_html( Activity_Log::actions()[ $aet_row['action'] ] ?? $aet_row['action'] ); ?></td>
					<td>
						<?php if ( (int) $aet_row['post_id'] ) : ?>
							<a href="<?php echo esc_url( add_query_arg( 'post_id', (int) $aet_row['post_id'] ) ); ?>"><?php echo esc_html( get_the_title( (int) $aet_row['post_id'] ) ? get_the_title( (int) $aet_row['post_id'] ) : '#' . (int) $aet_row['post_id'] ); ?></a>
						<?php elseif ( 'assignment' === $aet_row['object_type'] ) : ?>
							<a href="<?php echo esc_url( Assignments::url( (int) $aet_row['object_id'] ) ); ?>"><?php echo esc_html( Activity_Log::describe( $aet_row ) ); ?></a>
						<?php else : ?>
							<?php echo esc_html( (string) $aet_row['object_type'] ); ?>
						<?php endif; ?>
					</td>
					<td>
						<?php foreach ( Activity_Log::details( $aet_row['details'] ) as $aet_k => $aet_v ) : ?>
							<div><code><?php echo esc_html( $aet_k ); ?></code> <?php echo esc_html( $aet_v ); ?></div>
						<?php endforeach; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php echo Admin::pagination( (int) $result['total'], (int) $args['per_page'], (int) $args['page'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<?php endif; ?>
