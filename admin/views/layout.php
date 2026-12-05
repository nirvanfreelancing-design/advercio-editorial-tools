<?php
/**
 * Branded admin page shell with sidebar navigation.
 *
 * @package Advercio\EditorialTools
 *
 * @var string $aet_view_file
 * @var string $aet_title
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Admin;
use Advercio\EditorialTools\Notifications;
use Advercio\EditorialTools\Reporters;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation highlight only.
$aet_current = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : Admin::MENU_SLUG;
$aet_icons   = array(
	Admin::MENU_SLUG    => 'dashboard',
	'aet-assignments'   => 'clipboard',
	'aet-reviews'       => 'yes-alt',
	'aet-revisions'     => 'update',
	'aet-calendar'      => 'calendar-alt',
	'aet-corrections'   => 'edit-page',
	'aet-reports'       => 'chart-bar',
	'aet-activity'      => 'list-view',
	'aet-notifications' => 'megaphone',
	'aet-settings'      => 'admin-generic',
);
$aet_unread  = Notifications::unread_count( get_current_user_id() );
?>
<div class="wrap aet-wrap">
	<h1 class="screen-reader-text"><?php echo esc_html( $aet_title ); ?></h1>
	<div class="aet-shell">
		<nav class="aet-sidebar" aria-label="<?php esc_attr_e( 'Editorial navigation', 'advercio-editorial-tools' ); ?>">
			<div class="aet-brand">
				<span class="aet-brand__mark" aria-hidden="true">A</span>
				<span class="aet-brand__text"><strong><?php esc_html_e( 'Advercio', 'advercio-editorial-tools' ); ?></strong><?php esc_html_e( 'Editorial Tools', 'advercio-editorial-tools' ); ?></span>
			</div>
			<ul class="aet-nav">
				<?php foreach ( Admin::pages() as $aet_slug => $aet_page ) : ?>
					<?php
					if ( ! current_user_can( $aet_page[1] ) ) {
						continue;
					}
					?>
					<li>
						<a class="aet-nav__link<?php echo $aet_slug === $aet_current ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $aet_slug ) ); ?>" <?php echo $aet_slug === $aet_current ? 'aria-current="page"' : ''; ?>>
							<span class="dashicons dashicons-<?php echo esc_attr( $aet_icons[ $aet_slug ] ?? 'admin-page' ); ?>" aria-hidden="true"></span>
							<?php echo esc_html( $aet_page[0] ); ?>
							<?php if ( 'aet-notifications' === $aet_slug && $aet_unread > 0 ) : ?>
								<span class="aet-nav__count"><?php echo (int) $aet_unread; ?></span>
							<?php endif; ?>
						</a>
					</li>
				<?php endforeach; ?>
				<?php if ( current_user_can( 'aet_manage_reporters' ) ) : ?>
					<li>
						<a class="aet-nav__link" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Reporters::POST_TYPE ) ); ?>">
							<span class="dashicons dashicons-groups" aria-hidden="true"></span>
							<?php esc_html_e( 'Reporters', 'advercio-editorial-tools' ); ?>
						</a>
					</li>
				<?php endif; ?>
			</ul>
			<p class="aet-sidebar__tz">
				<span class="dashicons dashicons-clock" aria-hidden="true"></span>
				<?php
				/* translators: %s: timezone. */
				printf( esc_html__( 'Site timezone: %s', 'advercio-editorial-tools' ), '<strong>' . esc_html( wp_timezone_string() ) . '</strong>' );
				?>
			</p>
		</nav>
		<main class="aet-main">
			<header class="aet-header">
				<h2 class="aet-header__title"><?php echo esc_html( $aet_title ); ?></h2>
			</header>
			<?php require $aet_view_file; ?>
		</main>
	</div>
</div>
