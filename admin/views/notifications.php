<?php
/**
 * Notifications view.
 *
 * @package Advercio\EditorialTools
 *
 * @var array $items
 * @var int   $page
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Admin;
use Advercio\EditorialTools\Notifications;
?>
<div class="aet-toolbar">
	<a href="<?php echo esc_url( admin_url( 'profile.php#aet-notification-prefs' ) ); ?>"><?php esc_html_e( 'Email preferences', 'advercio-editorial-tools' ); ?></a>
	<?php if ( $items ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php Admin::form_fields( 'aet_notifications_read' ); ?>
			<button class="button"><?php esc_html_e( 'Mark all as read', 'advercio-editorial-tools' ); ?></button>
		</form>
	<?php endif; ?>
</div>
<?php if ( ! $items ) : ?>
	<?php echo wp_kses_post( Admin::empty_state( __( 'You are all caught up', 'advercio-editorial-tools' ), __( 'Assignment updates, review decisions and publication notices will appear here.', 'advercio-editorial-tools' ) ) ); ?>
<?php else : ?>
	<ul class="aet-notifications" data-aet-notifications>
		<?php foreach ( $items as $aet_row ) : ?>
			<?php $aet_n = Notifications::to_array( $aet_row ); ?>
			<li class="aet-notification<?php echo $aet_n['is_read'] ? '' : ' is-unread'; ?>" data-id="<?php echo (int) $aet_n['id']; ?>">
				<div class="aet-notification__body">
					<strong>
						<?php if ( '' !== $aet_n['link'] ) : ?>
							<a href="<?php echo esc_url( $aet_n['link'] ); ?>" data-aet-read="<?php echo (int) $aet_n['id']; ?>"><?php echo esc_html( $aet_n['title'] ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $aet_n['title'] ); ?>
						<?php endif; ?>
					</strong>
					<?php if ( '' !== $aet_n['message'] ) : ?>
						<p><?php echo nl2br( esc_html( $aet_n['message'] ) ); ?></p>
					<?php endif; ?>
				</div>
				<span class="aet-meta" title="<?php echo esc_attr( $aet_n['created'] ); ?>"><?php echo esc_html( $aet_n['relative'] ); ?></span>
			</li>
		<?php endforeach; ?>
	</ul>
	<div class="aet-pagination">
		<?php if ( $page > 1 ) : ?>
			<a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $page - 1 ) ); ?>">&laquo; <?php esc_html_e( 'Newer', 'advercio-editorial-tools' ); ?></a>
		<?php endif; ?>
		<?php if ( count( $items ) >= 30 ) : ?>
			<a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $page + 1 ) ); ?>"><?php esc_html_e( 'Older', 'advercio-editorial-tools' ); ?> &raquo;</a>
		<?php endif; ?>
	</div>
<?php endif; ?>
