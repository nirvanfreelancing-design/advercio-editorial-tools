<?php
/**
 * Editorial calendar data and scheduling.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Builds calendar events from WordPress posts, assignment deadlines and
 * revision deadlines. All times are shown in the site timezone.
 */
final class Calendar {

	/**
	 * Calendar events in a local date range.
	 *
	 * @param string              $from    Local Y-m-d.
	 * @param string              $to      Local Y-m-d.
	 * @param array<string,mixed> $filters reporter, editor, category, types.
	 * @return array<int,array<string,mixed>>
	 */
	public static function events( string $from, string $to, array $filters = array() ): array {
		[ $start, $end ] = Util::local_range_to_utc( $from, $to );
		if ( null === $start || null === $end || $start > $end ) {
			return array();
		}
		// Cap ranges at ~3 months to keep queries bounded.
		if ( strtotime( $end . ' UTC' ) - strtotime( $start . ' UTC' ) > 100 * DAY_IN_SECONDS ) {
			$end = gmdate( Util::DB_FORMAT, (int) strtotime( $start . ' UTC' ) + 100 * DAY_IN_SECONDS );
		}
		$types  = isset( $filters['types'] ) && is_array( $filters['types'] ) && $filters['types'] ? $filters['types'] : array( 'post', 'assignment', 'revision' );
		$events = array();
		if ( in_array( 'post', $types, true ) ) {
			$events = array_merge( $events, self::post_events( $start, $end, $filters ) );
		}
		if ( in_array( 'assignment', $types, true ) ) {
			$events = array_merge( $events, self::assignment_events( $start, $end, $filters ) );
		}
		if ( in_array( 'revision', $types, true ) && current_user_can( 'aet_view_all_assignments' ) ) {
			$events = array_merge( $events, self::revision_events( $start, $end ) );
		}
		usort( $events, static fn( $a, $b ) => strcmp( $a['start'], $b['start'] ) );
		return $events;
	}

	/**
	 * Post events: scheduled, published and pending approval.
	 *
	 * @param string              $start   UTC start.
	 * @param string              $end     UTC end.
	 * @param array<string,mixed> $filters Filters.
	 * @return array<int,array<string,mixed>>
	 */
	private static function post_events( string $start, string $end, array $filters ): array {
		$args = array(
			'post_type'              => Workflow::post_types(),
			'post_status'            => array( 'future', 'publish', 'pending' ),
			'posts_per_page'         => 500,
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'date_query'             => array(
				array(
					'column'    => 'post_date_gmt',
					'after'     => $start,
					'before'    => $end,
					'inclusive' => true,
				),
			),
		);
		if ( ! empty( $filters['category'] ) ) {
			$args['cat'] = (int) $filters['category'];
		}
		if ( ! empty( $filters['reporter'] ) ) {
			$args['meta_key']   = Reporters::POST_META;
			$args['meta_value'] = (string) (int) $filters['reporter'];
		}
		$posts = get_posts( $args );

		// Pending articles without a chosen date use their last-modified date.
		$pending_args = $args;
		unset( $pending_args['date_query'] );
		$pending_args['post_status'] = 'pending';
		$pending_args['date_query']  = array(
			array(
				'column'    => 'post_modified_gmt',
				'after'     => $start,
				'before'    => $end,
				'inclusive' => true,
			),
		);
		$ids                         = wp_list_pluck( $posts, 'ID' );
		foreach ( get_posts( $pending_args ) as $p ) {
			if ( ! in_array( $p->ID, $ids, true ) ) {
				$posts[] = $p;
			}
		}

		$can_drag = (bool) Settings::get( 'calendar_drag', true );
		$events   = array();
		foreach ( $posts as $post ) {
			if ( 'publish' !== $post->post_status && ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$state = Workflow::get_state( (int) $post->ID );
			if ( ! empty( $filters['editor'] ) ) {
				$review = Workflow::current_review( (int) $post->ID, false );
				if ( ! $review || (int) $review['reviewer_id'] !== (int) $filters['editor'] ) {
					continue;
				}
			}
			$has_date = '0000-00-00 00:00:00' !== $post->post_date_gmt && 'pending' !== $post->post_status;
			$utc      = $has_date ? $post->post_date_gmt : $post->post_modified_gmt;
			$type     = 'publish' === $post->post_status ? 'published' : ( 'future' === $post->post_status ? 'scheduled' : 'pending' );

			$events[] = array(
				'id'        => 'post-' . $post->ID,
				'object_id' => (int) $post->ID,
				'kind'      => 'post',
				'type'      => $type,
				'title'     => get_the_title( $post ),
				'start'     => Util::utc_to_local( $utc, 'Y-m-d H:i' ),
				'time'      => Util::utc_to_local( $utc, (string) get_option( 'time_format' ) ),
				'state'     => Workflow::states()[ $state ] ?? $state,
				'url'       => current_user_can( 'edit_post', $post->ID ) ? (string) get_edit_post_link( $post->ID, 'raw' ) : (string) get_permalink( $post ),
				'meta'      => self::credit( $post ),
				'overdue'   => false,
				'draggable' => $can_drag && in_array( $state, array( 'approved', 'scheduled' ), true ) && 'publish' !== $post->post_status && current_user_can( 'aet_schedule_post', $post->ID ),
			);
		}
		return $events;
	}

	/**
	 * Assignment deadline events.
	 *
	 * @param string              $start   UTC start.
	 * @param string              $end     UTC end.
	 * @param array<string,mixed> $filters Filters.
	 * @return array<int,array<string,mixed>>
	 */
	private static function assignment_events( string $start, string $end, array $filters ): array {
		$args = array(
			'deadline_from' => $start,
			'deadline_to'   => $end,
			'per_page'      => 500,
			'status'        => array_diff( array_keys( Assignments::statuses() ), array( 'cancelled' ) ),
		);
		if ( ! current_user_can( 'aet_view_all_assignments' ) ) {
			$args['visible_to'] = get_current_user_id();
		}
		if ( ! empty( $filters['reporter'] ) ) {
			$args['reporter_id'] = (int) $filters['reporter'];
		}
		if ( ! empty( $filters['editor'] ) ) {
			$args['editor_id'] = (int) $filters['editor'];
		}
		if ( ! empty( $filters['category'] ) ) {
			$args['category_id'] = (int) $filters['category'];
		}
		$can_drag = (bool) Settings::get( 'calendar_drag', true );
		$events   = array();
		foreach ( Assignments::query( $args )['items'] as $a ) {
			$events[] = array(
				'id'        => 'assignment-' . $a['id'],
				'object_id' => $a['id'],
				'kind'      => 'assignment',
				'type'      => $a['is_overdue'] ? 'overdue' : 'deadline',
				'title'     => (string) $a['title'],
				'start'     => Util::utc_to_local( $a['deadline'], 'Y-m-d H:i' ),
				'time'      => Util::utc_to_local( $a['deadline'], (string) get_option( 'time_format' ) ),
				'state'     => Assignments::statuses()[ $a['status'] ] ?? $a['status'],
				'url'       => Assignments::url( $a['id'] ),
				'meta'      => $a['assignee_id'] ? Util::user_name( $a['assignee_id'] ) : __( 'Unassigned', 'advercio-editorial-tools' ),
				'overdue'   => $a['is_overdue'],
				'priority'  => $a['priority'],
				'draggable' => $can_drag && ! in_array( $a['status'], array( 'completed', 'cancelled' ), true ) && current_user_can( 'aet_edit_assignment', $a['id'] ),
			);
		}
		return $events;
	}

	/**
	 * Open revision request deadlines.
	 *
	 * @param string $start UTC start.
	 * @param string $end   UTC end.
	 * @return array<int,array<string,mixed>>
	 */
	private static function revision_events( string $start, string $end ): array {
		global $wpdb;
		$table = Installer::table( 'revision_requests' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status IN ('open','responded') AND deadline IS NOT NULL AND deadline >= %s AND deadline <= %s LIMIT 300", $start, $end ), ARRAY_A );
		$events = array();
		foreach ( (array) $rows as $row ) {
			$events[] = array(
				'id'        => 'revision-' . (int) $row['id'],
				'object_id' => (int) $row['post_id'],
				'kind'      => 'revision',
				'type'      => Util::is_past( (string) $row['deadline'] ) && 'open' === $row['status'] ? 'overdue' : 'revision',
				/* translators: %s: article title. */
				'title'     => sprintf( __( 'Revision: %s', 'advercio-editorial-tools' ), get_the_title( (int) $row['post_id'] ) ),
				'start'     => Util::utc_to_local( (string) $row['deadline'], 'Y-m-d H:i' ),
				'time'      => Util::utc_to_local( (string) $row['deadline'], (string) get_option( 'time_format' ) ),
				'state'     => Revisions::statuses()[ $row['status'] ] ?? $row['status'],
				'url'       => (string) get_edit_post_link( (int) $row['post_id'], 'raw' ),
				'meta'      => Util::user_name( (int) $row['requested_to'] ),
				'overdue'   => Util::is_past( (string) $row['deadline'] ) && 'open' === $row['status'],
				'draggable' => false,
			);
		}
		return $events;
	}

	/**
	 * Credit line for a post.
	 *
	 * @param \WP_Post $post Post.
	 */
	private static function credit( \WP_Post $post ): string {
		$reporter = Reporters::article_reporter( (int) $post->ID );
		return $reporter ? get_the_title( $reporter ) : Util::user_name( (int) $post->post_author );
	}

	/**
	 * Move an event to another day (drag-and-drop). Time of day is preserved.
	 *
	 * @param string $kind      post|assignment.
	 * @param int    $object_id ID.
	 * @param string $date      Local Y-m-d.
	 * @return true|\WP_Error
	 */
	public static function move( string $kind, int $object_id, string $date ) {
		if ( ! Settings::get( 'calendar_drag', true ) ) {
			return new \WP_Error( 'aet_drag_disabled', __( 'Drag-and-drop scheduling is turned off.', 'advercio-editorial-tools' ), array( 'status' => 403 ) );
		}
		if ( ! Util::valid_date( $date ) ) {
			return new \WP_Error( 'aet_bad_date', __( 'Invalid date.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
		}
		if ( 'post' === $kind ) {
			$post = get_post( $object_id );
			if ( ! $post ) {
				return new \WP_Error( 'aet_not_found', __( 'Article not found.', 'advercio-editorial-tools' ), array( 'status' => 404 ) );
			}
			$time = 'future' === $post->post_status ? Util::utc_to_local( $post->post_date_gmt, 'H:i' ) : '09:00';
			return Workflow::schedule( $object_id, $date . ' ' . $time );
		}
		if ( 'assignment' === $kind ) {
			$a = Assignments::get( $object_id );
			if ( ! $a ) {
				return new \WP_Error( 'aet_not_found', __( 'Assignment not found.', 'advercio-editorial-tools' ), array( 'status' => 404 ) );
			}
			$time = $a['deadline'] ? Util::utc_to_local( $a['deadline'], 'H:i' ) : '17:00';
			return Assignments::update( $object_id, array( 'deadline' => $date . ' ' . $time ) );
		}
		return new \WP_Error( 'aet_bad_kind', __( 'This item cannot be moved.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
	}
}
