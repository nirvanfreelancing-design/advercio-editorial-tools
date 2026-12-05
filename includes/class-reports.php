<?php
/**
 * Editorial reports and CSV export.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Newsroom reports. Reports show plain counts and durations with context; the
 * plugin deliberately does not compute rankings or composite "productivity
 * scores", which are misleading for journalism (story complexity, beats,
 * investigations and shifts vary widely).
 */
final class Reports {

	public const EXPORT_ACTION = 'aet_export_report';

	/**
	 * Available reports.
	 *
	 * @return array<string,array{label:string,filters:string[]}>
	 */
	public static function definitions(): array {
		return array(
			'published_by_author'   => array(
				'label'   => __( 'Articles published by author', 'advercio-editorial-tools' ),
				'filters' => array( 'date', 'user', 'category' ),
			),
			'published_by_reporter' => array(
				'label'   => __( 'Articles published by reporter', 'advercio-editorial-tools' ),
				'filters' => array( 'date', 'department', 'category' ),
			),
			'reviewed_by_editor'    => array(
				'label'   => __( 'Articles reviewed by editor', 'advercio-editorial-tools' ),
				'filters' => array( 'date', 'user' ),
			),
			'pending_reviews'       => array(
				'label'   => __( 'Pending reviews', 'advercio-editorial-tools' ),
				'filters' => array( 'user', 'category' ),
			),
			'overdue_assignments'   => array(
				'label'   => __( 'Overdue assignments', 'advercio-editorial-tools' ),
				'filters' => array( 'user', 'department', 'category' ),
			),
			'revision_requests'     => array(
				'label'   => __( 'Revision requests', 'advercio-editorial-tools' ),
				'filters' => array( 'date', 'user', 'status' ),
			),
			'publication_activity'  => array(
				'label'   => __( 'Publication activity', 'advercio-editorial-tools' ),
				'filters' => array( 'date', 'category' ),
			),
			'editorial_activity'    => array(
				'label'   => __( 'Editorial productivity (activity summary)', 'advercio-editorial-tools' ),
				'filters' => array( 'date', 'user', 'department' ),
			),
		);
	}

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( self::class, 'handle_export' ) );
	}

	/**
	 * Normalise filters.
	 *
	 * @param array<string,mixed> $raw Raw filters.
	 * @return array<string,mixed>
	 */
	public static function filters( array $raw ): array {
		$days = (int) Settings::get( 'report_range_days', 30 );
		$to   = isset( $raw['to'] ) && Util::valid_date( (string) $raw['to'] ) ? (string) $raw['to'] : wp_date( 'Y-m-d' );
		$from = isset( $raw['from'] ) && Util::valid_date( (string) $raw['from'] ) ? (string) $raw['from'] : wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
		if ( $from > $to ) {
			[ $from, $to ] = array( $to, $from );
		}
		[ $start, $end ] = Util::local_range_to_utc( $from, $to );
		return array(
			'from'       => $from,
			'to'         => $to,
			'start'      => $start,
			'end'        => $end,
			'user'       => absint( $raw['user'] ?? 0 ),
			'category'   => absint( $raw['category'] ?? 0 ),
			'department' => sanitize_text_field( (string) ( $raw['department'] ?? '' ) ),
			'status'     => sanitize_key( (string) ( $raw['status'] ?? '' ) ),
		);
	}

	/**
	 * Run a report.
	 *
	 * @param string              $report  Report key.
	 * @param array<string,mixed> $filters Normalised filters.
	 * @return array{columns:array<string,string>,rows:array<int,array<string,mixed>>,note:string}|\WP_Error
	 */
	public static function run( string $report, array $filters ) {
		if ( ! current_user_can( 'aet_view_reports' ) ) {
			return Assignments::forbidden();
		}
		if ( ! isset( self::definitions()[ $report ] ) ) {
			return new \WP_Error( 'aet_bad_report', __( 'Unknown report.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
		}
		$method = 'report_' . $report;
		return self::$method( $filters );
	}

	/**
	 * SQL fragment restricting posts to supported types + optional category.
	 *
	 * @param array<string,mixed> $f Filters.
	 * @return array{0:string,1:array<int,mixed>}
	 */
	private static function post_scope( array $f ): array {
		global $wpdb;
		$types  = Workflow::post_types();
		$sql    = ' AND p.post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')';
		$params = $types;
		if ( $f['category'] > 0 ) {
			$sql     .= " AND p.ID IN (SELECT tr.object_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = 'category' AND tt.term_id = %d)";
			$params[] = $f['category'];
		}
		return array( $sql, $params );
	}

	/**
	 * Published by author.
	 *
	 * @param array<string,mixed> $f Filters.
	 * @return array{columns:array<string,string>,rows:array<int,array<string,mixed>>,note:string}
	 */
	private static function report_published_by_author( array $f ): array {
		global $wpdb;
		[ $scope, $params ] = self::post_scope( $f );
		$sql                = "SELECT p.post_author AS uid, COUNT(*) AS n, MIN(p.post_date_gmt) AS first_at, MAX(p.post_date_gmt) AS last_at FROM {$wpdb->posts} p WHERE p.post_status = 'publish' AND p.post_date_gmt >= %s AND p.post_date_gmt <= %s{$scope}";
		$args               = array_merge( array( $f['start'], $f['end'] ), $params );
		if ( $f['user'] > 0 ) {
			$sql   .= ' AND p.post_author = %d';
			$args[] = $f['user'];
		}
		$sql .= ' GROUP BY p.post_author ORDER BY n DESC';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				'author' => Util::user_name( (int) $r['uid'] ),
				'count'  => (int) $r['n'],
				'first'  => Util::utc_to_local( (string) $r['first_at'] ),
				'last'   => Util::utc_to_local( (string) $r['last_at'] ),
			);
		}
		return array(
			'columns' => array(
				'author' => __( 'Author (WordPress user)', 'advercio-editorial-tools' ),
				'count'  => __( 'Published articles', 'advercio-editorial-tools' ),
				'first'  => __( 'First in period', 'advercio-editorial-tools' ),
				'last'   => __( 'Latest in period', 'advercio-editorial-tools' ),
			),
			'rows'    => $out,
			'note'    => __( 'Counts reflect the WordPress post author. Article length, research depth and beat are not reflected.', 'advercio-editorial-tools' ),
		);
	}

	/**
	 * Published by credited reporter.
	 *
	 * @param array<string,mixed> $f Filters.
	 * @return array{columns:array<string,string>,rows:array<int,array<string,mixed>>,note:string}
	 */
	private static function report_published_by_reporter( array $f ): array {
		global $wpdb;
		[ $scope, $params ] = self::post_scope( $f );
		$sql                = "SELECT pm.meta_value AS rid, COUNT(*) AS n FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s WHERE p.post_status = 'publish' AND p.post_date_gmt >= %s AND p.post_date_gmt <= %s{$scope}";
		$args               = array_merge( array( Reporters::POST_META, $f['start'], $f['end'] ), $params );
		if ( '' !== $f['department'] ) {
			$ids = Reporters::in_department( $f['department'] );
			if ( ! $ids ) {
				$ids = array( 0 );
			}
			$sql .= ' AND pm.meta_value IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
			$args = array_merge( $args, $ids );
		}
		$sql .= ' GROUP BY pm.meta_value ORDER BY n DESC';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $r ) {
			$rid   = (int) $r['rid'];
			$out[] = array(
				'reporter'   => $rid ? get_the_title( $rid ) : '—',
				'department' => $rid ? (string) get_post_meta( $rid, '_aet_department', true ) : '',
				'count'      => (int) $r['n'],
			);
		}
		return array(
			'columns' => array(
				'reporter'   => __( 'Reporter', 'advercio-editorial-tools' ),
				'department' => __( 'Department', 'advercio-editorial-tools' ),
				'count'      => __( 'Published articles', 'advercio-editorial-tools' ),
			),
			'rows'    => $out,
			'note'    => __( 'Only articles with a credited reporter are counted.', 'advercio-editorial-tools' ),
		);
	}

	/**
	 * Reviews decided by editor.
	 *
	 * @param array<string,mixed> $f Filters.
	 * @return array{columns:array<string,string>,rows:array<int,array<string,mixed>>,note:string}
	 */
	private static function report_reviewed_by_editor( array $f ): array {
		global $wpdb;
		$table = Installer::table( 'reviews' );
		$sql   = "SELECT decision_by AS uid,
			SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approved,
			SUM(CASE WHEN status = 'revision_requested' THEN 1 ELSE 0 END) AS revisions,
			SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) AS rejected,
			COUNT(DISTINCT post_id) AS articles
			FROM {$table} WHERE decided_at IS NOT NULL AND decided_at >= %s AND decided_at <= %s";
		$args  = array( $f['start'], $f['end'] );
		if ( $f['user'] > 0 ) {
			$sql   .= ' AND decision_by = %d';
			$args[] = $f['user'];
		}
		$sql .= ' GROUP BY decision_by ORDER BY articles DESC';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				'editor'    => Util::user_name( (int) $r['uid'] ),
				'articles'  => (int) $r['articles'],
				'approved'  => (int) $r['approved'],
				'revisions' => (int) $r['revisions'],
				'rejected'  => (int) $r['rejected'],
			);
		}
		return array(
			'columns' => array(
				'editor'    => __( 'Editor', 'advercio-editorial-tools' ),
				'articles'  => __( 'Articles reviewed', 'advercio-editorial-tools' ),
				'approved'  => __( 'Approvals', 'advercio-editorial-tools' ),
				'revisions' => __( 'Revision requests', 'advercio-editorial-tools' ),
				'rejected'  => __( 'Rejections', 'advercio-editorial-tools' ),
			),
			'rows'    => $out,
			'note'    => __( 'Approvals recorded when an editor publishes directly are included.', 'advercio-editorial-tools' ),
		);
	}

	/**
	 * Pending reviews list.
	 *
	 * @param array<string,mixed> $f Filters.
	 * @return array{columns:array<string,string>,rows:array<int,array<string,mixed>>,note:string}
	 */
	private static function report_pending_reviews( array $f ): array {
		$queue = Workflow::queue(
			array(
				'per_page'    => 200,
				'reviewer_id' => $f['user'],
				'category'    => $f['category'],
			)
		);
		$rows  = array();
		foreach ( $queue['items'] as $item ) {
			$review = $item['review'];
			$rows[] = array(
				'article'   => get_the_title( $item['post'] ),
				'state'     => Workflow::states()[ $item['state'] ] ?? $item['state'],
				'author'    => Util::user_name( (int) $item['post']->post_author ),
				'reviewer'  => $review && (int) $review['reviewer_id'] ? Util::user_name( (int) $review['reviewer_id'] ) : __( 'Unassigned', 'advercio-editorial-tools' ),
				'submitted' => $review ? Util::utc_to_local( (string) $review['submitted_at'] ) : '',
				'waiting'   => $review ? self::hours_since( (string) $review['submitted_at'] ) : '',
			);
		}
		return array(
			'columns' => array(
				'article'   => __( 'Article', 'advercio-editorial-tools' ),
				'state'     => __( 'State', 'advercio-editorial-tools' ),
				'author'    => __( 'Author', 'advercio-editorial-tools' ),
				'reviewer'  => __( 'Reviewer', 'advercio-editorial-tools' ),
				'submitted' => __( 'Submitted', 'advercio-editorial-tools' ),
				'waiting'   => __( 'Waiting (hours)', 'advercio-editorial-tools' ),
			),
			'rows'    => $rows,
			'note'    => '',
		);
	}

	/**
	 * Overdue assignments list.
	 *
	 * @param array<string,mixed> $f Filters.
	 * @return array{columns:array<string,string>,rows:array<int,array<string,mixed>>,note:string}
	 */
	private static function report_overdue_assignments( array $f ): array {
		$args = array(
			'overdue'  => true,
			'per_page' => 500,
		);
		if ( $f['user'] > 0 ) {
			$args['assignee_id'] = $f['user'];
		}
		if ( $f['category'] > 0 ) {
			$args['category_id'] = $f['category'];
		}
		if ( '' !== $f['department'] ) {
			$ids                  = Reporters::in_department( $f['department'] );
			$args['reporter_ids'] = $ids ? $ids : array( 0 );
		}
		$rows = array();
		foreach ( Assignments::query( $args )['items'] as $a ) {
			$rows[] = array(
				'assignment' => (string) $a['title'],
				'assignee'   => $a['assignee_id'] ? Util::user_name( $a['assignee_id'] ) : __( 'Unassigned', 'advercio-editorial-tools' ),
				'status'     => Assignments::statuses()[ $a['status'] ] ?? $a['status'],
				'priority'   => Assignments::priorities()[ $a['priority'] ] ?? $a['priority'],
				'deadline'   => Util::utc_to_local( $a['deadline'] ),
				'overdue_by' => self::hours_since( (string) $a['deadline'] ),
			);
		}
		return array(
			'columns' => array(
				'assignment' => __( 'Assignment', 'advercio-editorial-tools' ),
				'assignee'   => __( 'Assignee', 'advercio-editorial-tools' ),
				'status'     => __( 'Status', 'advercio-editorial-tools' ),
				'priority'   => __( 'Priority', 'advercio-editorial-tools' ),
				'deadline'   => __( 'Deadline', 'advercio-editorial-tools' ),
				'overdue_by' => __( 'Overdue (hours)', 'advercio-editorial-tools' ),
			),
			'rows'    => $rows,
			'note'    => __( 'Assignments already submitted or under review are not counted as overdue.', 'advercio-editorial-tools' ),
		);
	}

	/**
	 * Revision requests list.
	 *
	 * @param array<string,mixed> $f Filters.
	 * @return array{columns:array<string,string>,rows:array<int,array<string,mixed>>,note:string}
	 */
	private static function report_revision_requests( array $f ): array {
		$args = array(
			'from'     => $f['start'],
			'to'       => $f['end'],
			'per_page' => 500,
		);
		if ( $f['user'] > 0 ) {
			$args['requested_to'] = $f['user'];
		}
		if ( '' !== $f['status'] && isset( Revisions::statuses()[ $f['status'] ] ) ) {
			$args['status'] = $f['status'];
		}
		$rows = array();
		foreach ( Revisions::query( $args )['items'] as $r ) {
			$rows[] = array(
				'article'      => get_the_title( (int) $r['post_id'] ),
				'summary'      => (string) $r['summary'],
				'requested_by' => Util::user_name( (int) $r['requested_by'] ),
				'requested_to' => Util::user_name( (int) $r['requested_to'] ),
				'requested'    => Util::utc_to_local( (string) $r['created_at'] ),
				'responded'    => Util::utc_to_local( $r['responded_at'] ),
				'status'       => Revisions::statuses()[ $r['status'] ] ?? $r['status'],
			);
		}
		return array(
			'columns' => array(
				'article'      => __( 'Article', 'advercio-editorial-tools' ),
				'summary'      => __( 'Requested change', 'advercio-editorial-tools' ),
				'requested_by' => __( 'Requested by', 'advercio-editorial-tools' ),
				'requested_to' => __( 'Requested from', 'advercio-editorial-tools' ),
				'requested'    => __( 'Requested', 'advercio-editorial-tools' ),
				'responded'    => __( 'Responded', 'advercio-editorial-tools' ),
				'status'       => __( 'Status', 'advercio-editorial-tools' ),
			),
			'rows'    => $rows,
			'note'    => __( 'Revision requests are a normal part of editing and are not an indicator of quality on their own.', 'advercio-editorial-tools' ),
		);
	}

	/**
	 * Publications per day.
	 *
	 * @param array<string,mixed> $f Filters.
	 * @return array{columns:array<string,string>,rows:array<int,array<string,mixed>>,note:string}
	 */
	private static function report_publication_activity( array $f ): array {
		global $wpdb;
		[ $scope, $params ] = self::post_scope( $f );
		$sql                = "SELECT p.post_date_gmt AS d FROM {$wpdb->posts} p WHERE p.post_status = 'publish' AND p.post_date_gmt >= %s AND p.post_date_gmt <= %s{$scope}";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$dates  = (array) $wpdb->get_col( $wpdb->prepare( $sql, array_merge( array( $f['start'], $f['end'] ), $params ) ) );
		$counts = array();
		foreach ( $dates as $utc ) {
			$day            = Util::utc_to_local( (string) $utc, 'Y-m-d' );
			$counts[ $day ] = ( $counts[ $day ] ?? 0 ) + 1;
		}
		$corrections = Corrections::query(
			array(
				'from'     => $f['start'],
				'to'       => $f['end'],
				'per_page' => 500,
			)
		)['items'];
		$corr        = array();
		foreach ( $corrections as $c ) {
			$day          = Util::utc_to_local( (string) $c['created_at'], 'Y-m-d' );
			$corr[ $day ] = ( $corr[ $day ] ?? 0 ) + 1;
		}
		$rows   = array();
		$cursor = new \DateTimeImmutable( $f['from'], wp_timezone() );
		$last   = new \DateTimeImmutable( $f['to'], wp_timezone() );
		$guard  = 0;
		while ( $cursor <= $last && $guard < 3700 ) {
			$day    = $cursor->format( 'Y-m-d' );
			$rows[] = array(
				'date'        => $day,
				'published'   => $counts[ $day ] ?? 0,
				'corrections' => $corr[ $day ] ?? 0,
			);
			$cursor = $cursor->modify( '+1 day' );
			++$guard;
		}
		return array(
			'columns' => array(
				'date'        => __( 'Date', 'advercio-editorial-tools' ),
				'published'   => __( 'Articles published', 'advercio-editorial-tools' ),
				'corrections' => __( 'Corrections recorded', 'advercio-editorial-tools' ),
			),
			'rows'    => $rows,
			'note'    => '',
		);
	}

	/**
	 * Per-person activity summary (no rankings or scores).
	 *
	 * @param array<string,mixed> $f Filters.
	 * @return array{columns:array<string,string>,rows:array<int,array<string,mixed>>,note:string}
	 */
	private static function report_editorial_activity( array $f ): array {
		global $wpdb;
		$a_table = Installer::table( 'assignments' );
		$r_table = Installer::table( 'reviews' );
		$v_table = Installer::table( 'revision_requests' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$completed = (array) $wpdb->get_results( $wpdb->prepare( "SELECT assignee_id AS uid, COUNT(*) AS n FROM {$a_table} WHERE status = 'completed' AND completed_at >= %s AND completed_at <= %s GROUP BY assignee_id", $f['start'], $f['end'] ), ARRAY_A );
		$submitted = (array) $wpdb->get_results( $wpdb->prepare( "SELECT submitted_by AS uid, COUNT(DISTINCT post_id) AS n FROM {$r_table} WHERE submitted_at >= %s AND submitted_at <= %s GROUP BY submitted_by", $f['start'], $f['end'] ), ARRAY_A );
		$reviewed  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT decision_by AS uid, COUNT(DISTINCT post_id) AS n FROM {$r_table} WHERE decided_at >= %s AND decided_at <= %s AND decision_by > 0 GROUP BY decision_by", $f['start'], $f['end'] ), ARRAY_A );
		$revisions = (array) $wpdb->get_results( $wpdb->prepare( "SELECT requested_to AS uid, COUNT(*) AS n FROM {$v_table} WHERE created_at >= %s AND created_at <= %s GROUP BY requested_to", $f['start'], $f['end'] ), ARRAY_A );
		$durations = (array) $wpdb->get_results( $wpdb->prepare( "SELECT assignee_id AS uid, created_at, completed_at FROM {$a_table} WHERE status = 'completed' AND completed_at >= %s AND completed_at <= %s", $f['start'], $f['end'] ), ARRAY_A );
		// phpcs:enable

		$users = array();
		$merge = static function ( array $rows, string $key ) use ( &$users ): void {
			foreach ( $rows as $r ) {
				$uid = (int) $r['uid'];
				if ( $uid <= 0 ) {
					continue;
				}
				$users[ $uid ][ $key ] = (int) $r['n'];
			}
		};
		$merge( $completed, 'completed' );
		$merge( $submitted, 'submitted' );
		$merge( $reviewed, 'reviewed' );
		$merge( $revisions, 'revisions' );

		$hours = array();
		foreach ( $durations as $d ) {
			$start = strtotime( $d['created_at'] . ' UTC' );
			$end   = strtotime( $d['completed_at'] . ' UTC' );
			if ( $start && $end && $end >= $start ) {
				$hours[ (int) $d['uid'] ][] = ( $end - $start ) / HOUR_IN_SECONDS;
			}
		}

		$allowed = null;
		if ( '' !== $f['department'] ) {
			$allowed = array_filter( array_map( array( Reporters::class, 'linked_user' ), Reporters::in_department( $f['department'] ) ) );
		}

		$rows = array();
		foreach ( $users as $uid => $data ) {
			if ( $f['user'] > 0 && $uid !== $f['user'] ) {
				continue;
			}
			if ( null !== $allowed && ! in_array( $uid, $allowed, true ) ) {
				continue;
			}
			$rows[] = array(
				'person'      => Util::user_name( $uid ),
				'completed'   => $data['completed'] ?? 0,
				'submitted'   => $data['submitted'] ?? 0,
				'reviewed'    => $data['reviewed'] ?? 0,
				'revisions'   => $data['revisions'] ?? 0,
				'median_time' => isset( $hours[ $uid ] ) ? (string) round( self::median( $hours[ $uid ] ), 1 ) : '—',
			);
		}
		usort( $rows, static fn( $a, $b ) => strcmp( $a['person'], $b['person'] ) );

		return array(
			'columns' => array(
				'person'      => __( 'Person', 'advercio-editorial-tools' ),
				'completed'   => __( 'Assignments completed', 'advercio-editorial-tools' ),
				'submitted'   => __( 'Articles submitted', 'advercio-editorial-tools' ),
				'reviewed'    => __( 'Articles reviewed', 'advercio-editorial-tools' ),
				'revisions'   => __( 'Revisions requested of them', 'advercio-editorial-tools' ),
				'median_time' => __( 'Median assignment turnaround (hours)', 'advercio-editorial-tools' ),
			),
			'rows'    => $rows,
			'note'    => __( 'This summary lists activity alphabetically and deliberately has no ranking or score. Volume does not measure journalistic quality: investigations, breaking news, beats and shift patterns differ widely. Use these figures for workload planning, not individual performance judgements.', 'advercio-editorial-tools' ),
		);
	}

	/**
	 * Median of a list.
	 *
	 * @param float[] $values Values.
	 */
	public static function median( array $values ): float {
		if ( ! $values ) {
			return 0.0;
		}
		sort( $values );
		$n   = count( $values );
		$mid = intdiv( $n, 2 );
		return $n % 2 ? (float) $values[ $mid ] : ( $values[ $mid - 1 ] + $values[ $mid ] ) / 2;
	}

	/**
	 * Whole hours since a UTC datetime.
	 *
	 * @param string $utc UTC datetime.
	 */
	private static function hours_since( string $utc ): string {
		$ts = strtotime( $utc . ' UTC' );
		return $ts ? (string) max( 0, (int) floor( ( time() - $ts ) / HOUR_IN_SECONDS ) ) : '';
	}

	/**
	 * Stream a CSV export.
	 */
	public static function handle_export(): void {
		check_admin_referer( self::EXPORT_ACTION );
		if ( ! current_user_can( 'aet_export_reports' ) || ! current_user_can( 'aet_view_reports' ) ) {
			wp_die( esc_html__( 'You do not have permission to export reports.', 'advercio-editorial-tools' ), '', array( 'response' => 403 ) );
		}
		$report = isset( $_POST['report'] ) ? sanitize_key( wp_unslash( $_POST['report'] ) ) : '';
		$raw    = array();
		foreach ( array( 'from', 'to', 'user', 'category', 'department', 'status' ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				$raw[ $key ] = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
			}
		}
		$filters = self::filters( $raw );
		$data    = self::run( $report, $filters );
		if ( is_wp_error( $data ) ) {
			wp_die( esc_html( $data->get_error_message() ), '', array( 'response' => 400 ) );
		}
		Activity_Log::log(
			'report_exported',
			'report',
			0,
			array(
				'report' => $report,
				'from'   => $filters['from'],
				'to'     => $filters['to'],
				'rows'   => count( $data['rows'] ),
			)
		);

		$filename = sprintf( 'editorial-%s-%s-to-%s.csv', str_replace( '_', '-', $report ), $filters['from'], $filters['to'] );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo self::to_csv( $data['columns'], $data['rows'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV body; cells neutralised in to_csv().
		exit;
	}

	/**
	 * Build CSV text with formula-injection protection.
	 *
	 * @param array<string,string>           $columns Columns.
	 * @param array<int,array<string,mixed>> $rows    Rows.
	 */
	public static function to_csv( array $columns, array $rows ): string {
		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $handle ) {
			return '';
		}
		fwrite( $handle, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fputcsv( $handle, array_map( array( Util::class, 'csv_cell' ), array_values( $columns ) ), ',', '"', '\\' );
		foreach ( $rows as $row ) {
			$line = array();
			foreach ( array_keys( $columns ) as $key ) {
				$line[] = Util::csv_cell( $row[ $key ] ?? '' );
			}
			fputcsv( $handle, $line, ',', '"', '\\' );
		}
		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $csv;
	}
}
