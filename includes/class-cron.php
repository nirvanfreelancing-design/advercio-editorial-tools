<?php
/**
 * Scheduled tasks: deadline reminders and retention clean-up.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * WP-Cron jobs.
 */
final class Cron {

	public const HOURLY = 'aet_hourly_tasks';
	public const DAILY  = 'aet_daily_tasks';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( self::HOURLY, array( self::class, 'run_hourly' ) );
		add_action( self::DAILY, array( self::class, 'run_daily' ) );
		add_action( 'init', array( self::class, 'ensure_scheduled' ) );
	}

	/**
	 * Schedule events.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOURLY ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOURLY );
		}
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			wp_schedule_event( time() + 600, 'daily', self::DAILY );
		}
	}

	/**
	 * Re-schedule if events were lost (e.g. after a cron reset).
	 */
	public static function ensure_scheduled(): void {
		if ( is_admin() ) {
			self::schedule();
		}
	}

	/**
	 * Remove events.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOURLY );
		wp_clear_scheduled_hook( self::DAILY );
	}

	/**
	 * Hourly: deadline reminders.
	 */
	public static function run_hourly(): void {
		self::deadline_reminders();
		self::overdue_alerts();
		self::revision_deadlines();
	}

	/**
	 * Daily: retention.
	 */
	public static function run_daily(): void {
		Activity_Log::purge();
		Notifications::purge();
	}

	/**
	 * Remind assignees about deadlines inside the reminder window.
	 */
	public static function deadline_reminders(): int {
		global $wpdb;
		$hours = (int) Settings::get( 'reminder_hours', 24 );
		if ( $hours <= 0 ) {
			return 0;
		}
		$table = Installer::table( 'assignments' );
		$now   = Util::now();
		$until = gmdate( Util::DB_FORMAT, time() + $hours * HOUR_IN_SECONDS );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status IN ('assigned','accepted','in_progress','revision_required') AND deadline IS NOT NULL AND deadline >= %s AND deadline <= %s AND reminder_sent_at IS NULL LIMIT 200", $now, $until ), ARRAY_A );
		$sent = 0;
		foreach ( (array) $rows as $row ) {
			$a = Assignments::hydrate( $row );
			Notifications::notify(
				array( $a['assignee_id'] ),
				'deadline_approaching',
				/* translators: %s: assignment title. */
				sprintf( __( 'Deadline approaching: %s', 'advercio-editorial-tools' ), $a['title'] ),
				/* translators: 1: deadline, 2: relative time. */
				sprintf( __( 'Due %1$s (%2$s).', 'advercio-editorial-tools' ), Util::utc_to_local( $a['deadline'] ), Util::relative( $a['deadline'] ) ),
				'assignment',
				$a['id'],
				'deadline:' . $a['id'] . ':' . $a['deadline']
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, array( 'reminder_sent_at' => $now ), array( 'id' => $a['id'] ) );
			++$sent;
		}
		return $sent;
	}

	/**
	 * Alert assignee and editors once when an assignment becomes overdue.
	 */
	public static function overdue_alerts(): int {
		global $wpdb;
		if ( ! Settings::get( 'overdue_alerts', true ) ) {
			return 0;
		}
		$table = Installer::table( 'assignments' );
		$now   = Util::now();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status IN ('assigned','accepted','in_progress','revision_required') AND deadline IS NOT NULL AND deadline < %s AND overdue_notified_at IS NULL LIMIT 200", $now ), ARRAY_A );
		$sent = 0;
		foreach ( (array) $rows as $row ) {
			$a = Assignments::hydrate( $row );
			Notifications::notify(
				array( $a['assignee_id'], $a['editor_id'], $a['created_by'] ),
				'assignment_overdue',
				/* translators: %s: assignment title. */
				sprintf( __( 'Assignment overdue: %s', 'advercio-editorial-tools' ), $a['title'] ),
				/* translators: %s: deadline. */
				sprintf( __( 'The deadline was %s.', 'advercio-editorial-tools' ), Util::utc_to_local( $a['deadline'] ) ),
				'assignment',
				$a['id'],
				'overdue:' . $a['id'] . ':' . $a['deadline']
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, array( 'overdue_notified_at' => $now ), array( 'id' => $a['id'] ) );
			++$sent;
		}
		return $sent;
	}

	/**
	 * Remind reporters about open revision deadlines.
	 */
	public static function revision_deadlines(): int {
		global $wpdb;
		$hours = (int) Settings::get( 'reminder_hours', 24 );
		if ( $hours <= 0 ) {
			return 0;
		}
		$table = Installer::table( 'revision_requests' );
		$until = gmdate( Util::DB_FORMAT, time() + $hours * HOUR_IN_SECONDS );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = 'open' AND deadline IS NOT NULL AND deadline <= %s LIMIT 200", $until ), ARRAY_A );
		$sent = 0;
		foreach ( (array) $rows as $row ) {
			if ( Notifications::ever_sent( (int) $row['requested_to'], 'revdeadline:' . (int) $row['id'] ) ) {
				continue;
			}
			$sent += Notifications::notify(
				array( (int) $row['requested_to'] ),
				'deadline_approaching',
				/* translators: %s: article title. */
				sprintf( __( 'Revision due: %s', 'advercio-editorial-tools' ), get_the_title( (int) $row['post_id'] ) ),
				/* translators: %s: deadline. */
				sprintf( __( 'Revision deadline: %s', 'advercio-editorial-tools' ), Util::utc_to_local( (string) $row['deadline'] ) ),
				'post',
				(int) $row['post_id'],
				'revdeadline:' . (int) $row['id']
			);
		}
		return $sent;
	}
}
