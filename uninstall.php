<?php
/**
 * Uninstall routine.
 *
 * Data-retention policy:
 *  - By default NOTHING is deleted on uninstall: assignments, reviews, revision
 *    requests, notes, corrections, notifications, the audit log, reporter
 *    profiles, roles and settings are all kept, so reinstalling restores the
 *    newsroom exactly as it was. Only scheduled events are cleared.
 *  - If an administrator enabled "Delete all editorial data when the plugin is
 *    deleted" (Settings → Privacy & data retention), everything the plugin
 *    created is removed permanently. WordPress posts themselves (articles) and
 *    their WordPress revisions are never deleted; only this plugin's metadata.
 *
 * @package Advercio\EditorialTools
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Clean up one site.
 */
function aet_uninstall_site(): void {
	global $wpdb;

	wp_clear_scheduled_hook( 'aet_hourly_tasks' );
	wp_clear_scheduled_hook( 'aet_daily_tasks' );

	$settings = get_option( 'aet_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['delete_data_on_uninstall'] ) ) {
		return;
	}

	// Custom tables.
	foreach ( array( 'assignments', 'notes', 'reviews', 'revision_requests', 'activity', 'corrections', 'notifications' ) as $name ) {
		$table = $wpdb->prefix . 'aet_' . $name;
		$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	}

	// Reporter profiles (custom post type) and their meta.
	$reporters = get_posts(
		array(
			'post_type'      => 'aet_reporter',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $reporters as $id ) {
		wp_delete_post( (int) $id, true );
	}

	// Plugin metadata on articles (articles themselves are kept).
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_aet_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key = %s", 'aet_notification_prefs' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

	// Capabilities granted by the plugin (ledger), then plugin roles.
	$ledger = get_option( 'aet_granted_caps', array() );
	if ( is_array( $ledger ) ) {
		foreach ( $ledger as $role_name => $caps ) {
			$role = get_role( (string) $role_name );
			if ( $role && is_array( $caps ) ) {
				foreach ( $caps as $cap ) {
					$role->remove_cap( (string) $cap );
				}
			}
		}
	}
	$fallback = array(
		'aet_managing_editor' => 'editor',
		'aet_reporter'        => 'contributor',
	);
	foreach ( $fallback as $role => $replacement ) {
		$users = get_users(
			array(
				'role'   => $role,
				'fields' => 'ID',
			)
		);
		foreach ( $users as $user_id ) {
			$user = new WP_User( (int) $user_id );
			$user->remove_role( $role );
			if ( ! $user->roles ) {
				$user->add_role( $replacement );
			}
		}
		remove_role( $role );
	}

	// Options and transients.
	foreach ( array( 'aet_settings', 'aet_db_version', 'aet_granted_caps', 'aet_activated_at' ) as $option ) {
		delete_option( $option );
	}
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_aet_' ) . '%', $wpdb->esc_like( '_transient_timeout_aet_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
}

if ( is_multisite() ) {
	$aet_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $aet_sites as $aet_site_id ) {
		switch_to_blog( (int) $aet_site_id );
		aet_uninstall_site();
		restore_current_blog();
	}
} else {
	aet_uninstall_site();
}
