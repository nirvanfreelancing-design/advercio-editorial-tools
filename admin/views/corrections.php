<?php
/**
 * Corrections log view.
 *
 * @package Advercio\EditorialTools
 *
 * @var array $result
 * @var int   $post_id
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Admin;
use Advercio\EditorialTools\Corrections;
use Advercio\EditorialTools\Util;
use Advercio\EditorialTools\Workflow;
?>
<p class="aet-muted"><?php esc_html_e( 'Corrections are recorded from the “Corrections” box on a published article’s edit screen. Recording a correction never deletes or overwrites WordPress revision history.', 'advercio-editorial-tools' ); ?></p>
<?php if ( ! $result['items'] ) : ?>
	<?php echo wp_kses_post( Admin::empty_state( __( 'No corrections recorded', 'advercio-editorial-tools' ), __( 'Open a published article and use the Corrections box to record a correction.', 'advercio-editorial-tools' ), admin_url( 'edit.php?post_status=publish' ), __( 'Published articles', 'advercio-editorial-tools' ) ) ); ?>
<?php else : ?>
	<table class="widefat striped aet-table">
		<thead><tr>
			<th scope="col"><?php esc_html_e( 'Article', 'advercio-editorial-tools' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Reason', 'advercio-editorial-tools' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Description', 'advercio-editorial-tools' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Editor', 'advercio-editorial-tools' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Recorded', 'advercio-editorial-tools' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Originally published', 'advercio-editorial-tools' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Updated timestamp', 'advercio-editorial-tools' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Public notice', 'advercio-editorial-tools' ); ?></th>
		</tr></thead>
		<tbody>
			<?php foreach ( $result['items'] as $aet_c ) : ?>
				<tr>
					<td><a href="<?php echo esc_url( Workflow::edit_url( (int) $aet_c['post_id'] ) ); ?>"><?php echo esc_html( get_the_title( (int) $aet_c['post_id'] ) ); ?></a></td>
					<td><?php echo esc_html( Corrections::reasons()[ $aet_c['reason'] ] ?? $aet_c['reason'] ); ?></td>
					<td><?php echo wp_kses( (string) $aet_c['description'], Corrections::allowed_html() ); ?></td>
					<td><?php echo esc_html( Util::user_name( (int) $aet_c['editor_id'] ) ); ?></td>
					<td><?php echo esc_html( Util::utc_to_local( (string) $aet_c['created_at'] ) ); ?></td>
					<td><?php echo esc_html( Util::utc_to_local( $aet_c['previous_published'] ) ); ?></td>
					<td>
						<?php
						echo $aet_c['previous_modified'] !== $aet_c['updated_modified']
							? esc_html( Util::utc_to_local( $aet_c['previous_modified'] ) . ' → ' . Util::utc_to_local( $aet_c['updated_modified'] ) )
							: esc_html__( 'Unchanged', 'advercio-editorial-tools' );
						?>
					</td>
					<td><?php echo (int) $aet_c['is_public'] ? esc_html__( 'Shown', 'advercio-editorial-tools' ) : esc_html__( 'Internal', 'advercio-editorial-tools' ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php echo Admin::pagination( (int) $result['total'], 30, max( 1, Util::query_int( 'paged' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<?php endif; ?>
<?php unset( $post_id ); ?>
