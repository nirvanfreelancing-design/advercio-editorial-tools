<?php
/**
 * Settings view. All tabs are part of one form so saving never resets
 * fields on other tabs.
 *
 * @package Advercio\EditorialTools
 *
 * @var array $settings
 */

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Assignments;
use Advercio\EditorialTools\Capabilities;
use Advercio\EditorialTools\Settings;
use Advercio\EditorialTools\Workflow;

$aet_s      = $settings;
$aet_name   = static fn( string $key ): string => Settings::OPTION . '[' . $key . ']';
$aet_tabs   = array(
	'workflow'      => __( 'Editorial workflow', 'advercio-editorial-tools' ),
	'assignments'   => __( 'Assignments & reminders', 'advercio-editorial-tools' ),
	'notifications' => __( 'Notifications', 'advercio-editorial-tools' ),
	'roles'         => __( 'Editorial roles', 'advercio-editorial-tools' ),
	'corrections'   => __( 'Corrections', 'advercio-editorial-tools' ),
	'calendar'      => __( 'Calendar & reports', 'advercio-editorial-tools' ),
	'privacy'       => __( 'Privacy & data retention', 'advercio-editorial-tools' ),
);
$aet_check  = static function ( string $key, string $label, string $help = '' ) use ( $aet_s, $aet_name ): void {
	printf(
		'<label class="aet-check"><input type="checkbox" name="%1$s" value="1" %2$s> %3$s</label>%4$s',
		esc_attr( $aet_name( $key ) ),
		checked( ! empty( $aet_s[ $key ] ), true, false ),
		esc_html( $label ),
		'' !== $help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
	);
};
$aet_number = static function ( string $key, int $min, int $max ) use ( $aet_s, $aet_name ): void {
	printf( '<input type="number" class="small-text" name="%1$s" min="%2$d" max="%3$d" value="%4$d">', esc_attr( $aet_name( $key ) ), (int) $min, (int) $max, (int) $aet_s[ $key ] );
};
$aet_roles  = wp_roles()->get_names();
$aet_matrix = Capabilities::effective_matrix();
?>
<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" class="aet-settings">
	<?php settings_fields( Settings::GROUP ); ?>
	<nav class="nav-tab-wrapper aet-tabs" role="tablist">
		<?php $aet_first = true; ?>
		<?php foreach ( $aet_tabs as $aet_key => $aet_label ) : ?>
			<a href="#aet-tab-<?php echo esc_attr( $aet_key ); ?>" class="nav-tab<?php echo $aet_first ? ' nav-tab-active' : ''; ?>" role="tab" data-aet-tab="<?php echo esc_attr( $aet_key ); ?>"><?php echo esc_html( $aet_label ); ?></a>
			<?php $aet_first = false; ?>
		<?php endforeach; ?>
	</nav>

	<section class="aet-card aet-tab-panel is-active" id="aet-tab-workflow" role="tabpanel">
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Content types', 'advercio-editorial-tools' ); ?></th><td>
				<?php foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $aet_type ) : ?>
					<?php
					if ( in_array( $aet_type->name, array( 'attachment', 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part', 'aet_reporter' ), true ) ) {
						continue;
					}
					?>
					<label class="aet-check"><input type="checkbox" name="<?php echo esc_attr( $aet_name( 'post_types' ) ); ?>[]" value="<?php echo esc_attr( $aet_type->name ); ?>" <?php checked( in_array( $aet_type->name, (array) $aet_s['post_types'], true ) ); ?>> <?php echo esc_html( $aet_type->labels->name ); ?></label><br>
				<?php endforeach; ?>
			</td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Review requirements', 'advercio-editorial-tools' ); ?></th><td>
				<?php $aet_check( 'require_review', __( 'Require editorial approval before an article can be published or scheduled', 'advercio-editorial-tools' ), __( 'Users without approval rights who press Publish or Schedule will submit the article for review instead. Enforced on the server for every editor and API.', 'advercio-editorial-tools' ) ); ?>
				<?php $aet_check( 'prevent_self_approval', __( 'Prevent editors from approving their own articles', 'advercio-editorial-tools' ), __( 'Recommended for larger newsrooms. Site administrators are exempt so a one-person newsroom is never locked out.', 'advercio-editorial-tools' ) ); ?>
				<?php $aet_check( 'require_rejection_reason', __( 'Require a reason when rejecting a submission', 'advercio-editorial-tools' ) ); ?>
				<?php $aet_check( 'auto_under_review', __( 'Move articles to “Under Review” when a reviewer is assigned', 'advercio-editorial-tools' ) ); ?>
				<?php $aet_check( 'revision_to_draft', __( 'Return articles to Draft when revisions are requested (so contributors can edit them)', 'advercio-editorial-tools' ) ); ?>
			</td></tr>
			<tr><th scope="row"><label for="aet-default-reviewer"><?php esc_html_e( 'Default reviewer', 'advercio-editorial-tools' ); ?></label></th><td>
				<select id="aet-default-reviewer" name="<?php echo esc_attr( $aet_name( 'default_reviewer' ) ); ?>">
					<option value="0"><?php esc_html_e( '— Notify all reviewers —', 'advercio-editorial-tools' ); ?></option>
					<?php foreach ( Workflow::reviewer_options() as $aet_id => $aet_uname ) : ?>
						<option value="<?php echo (int) $aet_id; ?>" <?php selected( (int) $aet_s['default_reviewer'], $aet_id ); ?>><?php echo esc_html( $aet_uname ); ?></option>
					<?php endforeach; ?>
				</select>
			</td></tr>
		</table>
	</section>

	<section class="aet-card aet-tab-panel" id="aet-tab-assignments" role="tabpanel" hidden>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Default priority', 'advercio-editorial-tools' ); ?></th><td>
				<select name="<?php echo esc_attr( $aet_name( 'default_priority' ) ); ?>">
					<?php foreach ( Assignments::priorities() as $aet_key => $aet_label ) : ?>
						<option value="<?php echo esc_attr( $aet_key ); ?>" <?php selected( $aet_s['default_priority'], $aet_key ); ?>><?php echo esc_html( $aet_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Default deadline', 'advercio-editorial-tools' ); ?></th><td><?php $aet_number( 'default_deadline_days', 0, 365 ); ?> <?php esc_html_e( 'days after creation (0 = no default)', 'advercio-editorial-tools' ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Default word count', 'advercio-editorial-tools' ); ?></th><td><?php $aet_number( 'default_word_count', 0, 100000 ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Reporters', 'advercio-editorial-tools' ); ?></th><td><?php $aet_check( 'allow_decline', __( 'Allow reporters to decline assignments', 'advercio-editorial-tools' ) ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Deadline reminders', 'advercio-editorial-tools' ); ?></th><td>
				<?php $aet_number( 'reminder_hours', 0, 720 ); ?> <?php esc_html_e( 'hours before the deadline (0 = off). One reminder per deadline.', 'advercio-editorial-tools' ); ?>
				<?php $aet_check( 'overdue_alerts', __( 'Alert the assignee and editor once when an assignment becomes overdue', 'advercio-editorial-tools' ) ); ?>
			</td></tr>
		</table>
	</section>

	<section class="aet-card aet-tab-panel" id="aet-tab-notifications" role="tabpanel" hidden>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Email', 'advercio-editorial-tools' ); ?></th><td>
				<?php $aet_check( 'email_enabled', __( 'Send email notifications (via wp_mail)', 'advercio-editorial-tools' ), __( 'In-dashboard notifications are always shown. Emails only go to registered users involved in the work, never to visitors. Each user can opt out per event on their profile.', 'advercio-editorial-tools' ) ); ?>
			</td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Email these events', 'advercio-editorial-tools' ); ?></th><td>
				<?php foreach ( Settings::notification_events() as $aet_key => $aet_label ) : ?>
					<label class="aet-check"><input type="checkbox" name="<?php echo esc_attr( $aet_name( 'email_events' ) ); ?>[]" value="<?php echo esc_attr( $aet_key ); ?>" <?php checked( in_array( $aet_key, (array) $aet_s['email_events'], true ) ); ?>> <?php echo esc_html( $aet_label ); ?></label><br>
				<?php endforeach; ?>
			</td></tr>
		</table>
	</section>

	<section class="aet-card aet-tab-panel" id="aet-tab-roles" role="tabpanel" hidden>
		<p><?php esc_html_e( 'Choose which editorial capabilities each role has. Only the plugin’s own capabilities are changed; core WordPress permissions such as publishing are never modified. Administrators always have every capability, and “Manage plugin settings” is reserved for administrators.', 'advercio-editorial-tools' ); ?></p>
		<div class="aet-table-scroll">
			<table class="widefat striped aet-table aet-matrix">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Capability', 'advercio-editorial-tools' ); ?></th>
					<?php foreach ( array_keys( Capabilities::default_matrix() ) as $aet_role ) : ?>
						<?php
						if ( ! isset( $aet_roles[ $aet_role ] ) ) {
							continue;
						}
						?>
						<th scope="col"><?php echo esc_html( translate_user_role( $aet_roles[ $aet_role ] ) ); ?></th>
					<?php endforeach; ?>
				</tr></thead>
				<tbody>
					<?php foreach ( Capabilities::all() as $aet_cap => $aet_label ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $aet_label ); ?><br><code><?php echo esc_html( $aet_cap ); ?></code></th>
							<?php foreach ( array_keys( Capabilities::default_matrix() ) as $aet_role ) : ?>
								<?php
								if ( ! isset( $aet_roles[ $aet_role ] ) ) {
									continue;
								}
								$aet_locked = 'administrator' === $aet_role || in_array( $aet_cap, Capabilities::admin_only(), true );
								$aet_on     = in_array( $aet_cap, $aet_matrix[ $aet_role ] ?? array(), true );
								?>
								<td>
									<?php if ( $aet_locked ) : ?>
										<input type="checkbox" disabled <?php checked( $aet_on ); ?> aria-label="<?php echo esc_attr( $aet_label ); ?>">
									<?php else : ?>
										<input type="checkbox" name="<?php echo esc_attr( $aet_name( 'role_caps' ) . '[' . $aet_role . '][' . $aet_cap . ']' ); ?>" value="1" <?php checked( $aet_on ); ?> aria-label="<?php echo esc_attr( $aet_label ); ?>">
									<?php endif; ?>
								</td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php foreach ( array_keys( Capabilities::default_matrix() ) as $aet_role ) : ?>
			<?php if ( 'administrator' !== $aet_role ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $aet_name( 'role_caps' ) . '[' . $aet_role . '][__present]' ); ?>" value="0">
			<?php endif; ?>
		<?php endforeach; ?>
	</section>

	<section class="aet-card aet-tab-panel" id="aet-tab-corrections" role="tabpanel" hidden>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Public notices', 'advercio-editorial-tools' ); ?></th><td>
				<?php $aet_check( 'corrections_public', __( 'Show public correction notices on articles (only for corrections marked public)', 'advercio-editorial-tools' ) ); ?>
			</td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Position', 'advercio-editorial-tools' ); ?></th><td>
				<select name="<?php echo esc_attr( $aet_name( 'correction_position' ) ); ?>">
					<option value="top" <?php selected( $aet_s['correction_position'], 'top' ); ?>><?php esc_html_e( 'Above the article', 'advercio-editorial-tools' ); ?></option>
					<option value="bottom" <?php selected( $aet_s['correction_position'], 'bottom' ); ?>><?php esc_html_e( 'Below the article', 'advercio-editorial-tools' ); ?></option>
				</select>
			</td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Label', 'advercio-editorial-tools' ); ?></th><td><input type="text" maxlength="60" name="<?php echo esc_attr( $aet_name( 'correction_label' ) ); ?>" value="<?php echo esc_attr( (string) $aet_s['correction_label'] ); ?>"></td></tr>
		</table>
	</section>

	<section class="aet-card aet-tab-panel" id="aet-tab-calendar" role="tabpanel" hidden>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Default calendar view', 'advercio-editorial-tools' ); ?></th><td>
				<select name="<?php echo esc_attr( $aet_name( 'calendar_view' ) ); ?>">
					<?php
					foreach ( array(
						'month' => __( 'Month', 'advercio-editorial-tools' ),
						'week'  => __( 'Week', 'advercio-editorial-tools' ),
						'day'   => __( 'Day', 'advercio-editorial-tools' ),
						'list'  => __( 'List', 'advercio-editorial-tools' ),
					) as $aet_key => $aet_label ) :
						?>
						<option value="<?php echo esc_attr( $aet_key ); ?>" <?php selected( $aet_s['calendar_view'], $aet_key ); ?>><?php echo esc_html( $aet_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description">
					<?php
					/* translators: %s: timezone. */
					printf( esc_html__( 'The calendar uses the site timezone (%s), set in Settings → General.', 'advercio-editorial-tools' ), esc_html( wp_timezone_string() ) );
					?>
				</p>
			</td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Drag and drop', 'advercio-editorial-tools' ); ?></th><td><?php $aet_check( 'calendar_drag', __( 'Allow rescheduling approved articles and deadlines by dragging (permission-checked; past dates are refused)', 'advercio-editorial-tools' ) ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Default report period', 'advercio-editorial-tools' ); ?></th><td><?php $aet_number( 'report_range_days', 1, 3650 ); ?> <?php esc_html_e( 'days', 'advercio-editorial-tools' ); ?></td></tr>
		</table>
	</section>

	<section class="aet-card aet-tab-panel" id="aet-tab-privacy" role="tabpanel" hidden>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Reporter profiles', 'advercio-editorial-tools' ); ?></th><td>
				<?php $aet_check( 'public_profiles', __( 'Publish public reporter profile pages (profiles marked private are never shown)', 'advercio-editorial-tools' ) ); ?>
				<?php $aet_check( 'public_email', __( 'Show reporter email addresses on public profiles', 'advercio-editorial-tools' ), __( 'Phone numbers are never shown publicly. Only users with “View private reporter contact details” can see them in the dashboard.', 'advercio-editorial-tools' ) ); ?>
			</td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Activity log retention', 'advercio-editorial-tools' ); ?></th><td><?php $aet_number( 'activity_retention_days', 0, 36500 ); ?> <?php esc_html_e( 'days (0 = keep forever)', 'advercio-editorial-tools' ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Read notification retention', 'advercio-editorial-tools' ); ?></th><td><?php $aet_number( 'notification_retention_days', 0, 36500 ); ?> <?php esc_html_e( 'days (0 = keep forever). Unread notifications are kept.', 'advercio-editorial-tools' ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Uninstall', 'advercio-editorial-tools' ); ?></th><td>
				<?php $aet_check( 'delete_data_on_uninstall', __( 'Delete all editorial data when the plugin is deleted', 'advercio-editorial-tools' ), __( 'Off by default. Deactivating or updating the plugin never deletes data. If enabled, deleting the plugin from the Plugins screen permanently removes assignments, reviews, revision requests, notes, corrections, notifications, the audit log, reporter profiles and plugin roles.', 'advercio-editorial-tools' ) ); ?>
			</td></tr>
		</table>
	</section>

	<?php submit_button(); ?>
</form>
