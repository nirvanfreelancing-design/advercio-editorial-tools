<?php
/**
 * Editorial audit trail.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Append-only audit log. Records who did what, to which object, and when.
 * Never records passwords, tokens, IP addresses or other credentials.
 */
final class Activity_Log {

	/**
	 * Human labels for actions.
	 *
	 * @return array<string,string>
	 */
	public static function actions(): array {
		return array(
			'assignment_created'    => __( 'Assignment created', 'advercio-editorial-tools' ),
			'assignment_updated'    => __( 'Assignment updated', 'advercio-editorial-tools' ),
			'assignment_status'     => __( 'Assignment status changed', 'advercio-editorial-tools' ),
			'assignment_reassigned' => __( 'Assignment reassigned', 'advercio-editorial-tools' ),
			'assignment_note'       => __( 'Assignment note added', 'advercio-editorial-tools' ),
			'assignment_article'    => __( 'Article linked to assignment', 'advercio-editorial-tools' ),
			'article_submitted'     => __( 'Article submitted for review', 'advercio-editorial-tools' ),
			'reviewer_assigned'     => __( 'Reviewer assigned', 'advercio-editorial-tools' ),
			'review_started'        => __( 'Review started', 'advercio-editorial-tools' ),
			'article_approved'      => __( 'Article approved', 'advercio-editorial-tools' ),
			'article_rejected'      => __( 'Submission rejected', 'advercio-editorial-tools' ),
			'revision_requested'    => __( 'Revision requested', 'advercio-editorial-tools' ),
			'revision_responded'    => __( 'Revision response', 'advercio-editorial-tools' ),
			'revision_resolved'     => __( 'Revision resolved', 'advercio-editorial-tools' ),
			'review_comment'        => __( 'Review comment', 'advercio-editorial-tools' ),
			'publish_blocked'       => __( 'Publication blocked pending approval', 'advercio-editorial-tools' ),
			'article_scheduled'     => __( 'Article scheduled', 'advercio-editorial-tools' ),
			'article_rescheduled'   => __( 'Publication date changed', 'advercio-editorial-tools' ),
			'article_published'     => __( 'Article published', 'advercio-editorial-tools' ),
			'article_unpublished'   => __( 'Article unpublished', 'advercio-editorial-tools' ),
			'article_corrected'     => __( 'Correction recorded', 'advercio-editorial-tools' ),
			'reporter_created'      => __( 'Reporter profile created', 'advercio-editorial-tools' ),
			'reporter_updated'      => __( 'Reporter profile updated', 'advercio-editorial-tools' ),
			'article_reporter'      => __( 'Article reporter changed', 'advercio-editorial-tools' ),
			'report_exported'       => __( 'Report exported', 'advercio-editorial-tools' ),
			'settings_updated'      => __( 'Settings updated', 'advercio-editorial-tools' ),
			'db_migrated'           => __( 'Database migrated', 'advercio-editorial-tools' ),
		);
	}

	/**
	 * Record an action.
	 *
	 * @param string              $action      Action key.
	 * @param string              $object_type assignment|post|reporter|settings|system.
	 * @param int                 $object_id   Object ID.
	 * @param array<string,mixed> $details     Change details.
	 * @param int                 $post_id     Related post ID.
	 * @param int|null            $user_id     Acting user (defaults to current user).
	 */
	public static function log( string $action, string $object_type, int $object_id, array $details = array(), int $post_id = 0, ?int $user_id = null ): int {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! self::table_ready() ) {
			return 0;
		}

		if ( 'post' === $object_type && 0 === $post_id ) {
			$post_id = $object_id;
		}

		$row = array(
			'user_id'     => $user_id ?? get_current_user_id(),
			'action'      => substr( sanitize_key( $action ), 0, 64 ),
			'object_type' => substr( sanitize_key( $object_type ), 0, 20 ),
			'object_id'   => max( 0, $object_id ),
			'post_id'     => max( 0, $post_id ),
			'details'     => $details ? wp_json_encode( self::redact( $details ) ) : null,
			'created_at'  => Util::now(),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert( Installer::table( 'activity' ), $row, array( '%d', '%s', '%s', '%d', '%d', '%s', '%s' ) );

		/**
		 * Fires after an editorial activity is recorded.
		 *
		 * @param string $action Action key.
		 * @param array  $row    Stored row.
		 */
		do_action( 'aet_activity_logged', $action, $row );

		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Whether the activity table exists (avoid errors before migration 1).
	 */
	private static function table_ready(): bool {
		return (int) get_option( Installer::DB_OPTION, 0 ) >= 1;
	}

	/**
	 * Remove sensitive keys recursively and truncate long strings.
	 *
	 * @param array<mixed> $data Details.
	 * @return array<mixed>
	 */
	public static function redact( array $data ): array {
		$out = array();
		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) && preg_match( '/pass|token|secret|nonce|auth|cookie|session|api_?key|phone|email/i', $key ) ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$out[ $key ] = self::redact( $value );
			} elseif ( is_string( $value ) ) {
				$out[ $key ] = mb_substr( $value, 0, 500 );
			} elseif ( is_scalar( $value ) || null === $value ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Query log entries.
	 *
	 * @param array<string,mixed> $args Filters: action, object_type, object_id, post_id, user_id, from, to (UTC), per_page, page.
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( array $args = array() ): array {
		global $wpdb;
		$table  = Installer::table( 'activity' );
		$where  = array( '1=1' );
		$params = array();

		foreach ( array( 'action', 'object_type' ) as $col ) {
			if ( ! empty( $args[ $col ] ) ) {
				$where[]  = "{$col} = %s";
				$params[] = (string) $args[ $col ];
			}
		}
		foreach ( array( 'object_id', 'post_id', 'user_id' ) as $col ) {
			if ( ! empty( $args[ $col ] ) ) {
				$where[]  = "{$col} = %d";
				$params[] = (int) $args[ $col ];
			}
		}
		if ( ! empty( $args['from'] ) ) {
			$where[]  = 'created_at >= %s';
			$params[] = (string) $args['from'];
		}
		if ( ! empty( $args['to'] ) ) {
			$where[]  = 'created_at <= %s';
			$params[] = (string) $args['to'];
		}

		$per_page  = max( 1, min( 200, (int) ( $args['per_page'] ?? 50 ) ) );
		$page      = max( 1, (int) ( $args['page'] ?? 1 ) );
		$offset    = ( $page - 1 ) * $per_page;
		$where_sql = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic WHERE built only from fixed column names and placeholders.
		$total_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $total_sql, $params ) ) : $wpdb->get_var( $total_sql ) );
		$items     = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, $offset ) ) ),
			ARRAY_A
		);
		// phpcs:enable

		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $total,
		);
	}

	/**
	 * Human description for a stored log row.
	 *
	 * @param array<string,mixed> $row Row.
	 */
	public static function describe( array $row ): string {
		$labels = self::actions();
		$label  = $labels[ $row['action'] ] ?? ucfirst( str_replace( '_', ' ', (string) $row['action'] ) );
		$target = '';
		if ( (int) $row['post_id'] > 0 ) {
			$title  = get_the_title( (int) $row['post_id'] );
			$target = '' !== $title ? $title : '#' . (int) $row['post_id'];
		} elseif ( 'assignment' === $row['object_type'] ) {
			$a      = Assignments::get( (int) $row['object_id'] );
			$target = $a ? (string) $a['title'] : '#' . (int) $row['object_id'];
		} elseif ( 'reporter' === $row['object_type'] ) {
			$target = get_the_title( (int) $row['object_id'] );
		}
		return '' !== $target ? $label . ': ' . $target : $label;
	}

	/**
	 * Format details JSON into "key: value" pairs for display.
	 *
	 * @param mixed $json Details JSON.
	 * @return array<string,string>
	 */
	public static function details( $json ): array {
		$data = Util::json_list( $json );
		$out  = array();
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$value = isset( $value['from'], $value['to'] ) || array_key_exists( 'from', $value )
					? sprintf( '%s → %s', self::scalar( $value['from'] ?? '' ), self::scalar( $value['to'] ?? '' ) )
					: implode( ', ', array_map( array( self::class, 'scalar' ), $value ) );
			}
			$out[ (string) $key ] = self::scalar( $value );
		}
		return $out;
	}

	/**
	 * Scalar to display string.
	 *
	 * @param mixed $value Value.
	 */
	private static function scalar( $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? 'yes' : 'no';
		}
		if ( is_array( $value ) ) {
			return (string) wp_json_encode( $value );
		}
		return null === $value || '' === $value ? '—' : (string) $value;
	}

	/**
	 * Delete entries older than the retention period (0 = keep forever).
	 */
	public static function purge(): int {
		global $wpdb;
		$days = (int) Settings::get( 'activity_retention_days', 0 );
		if ( $days <= 0 ) {
			return 0;
		}
		$cutoff = gmdate( Util::DB_FORMAT, time() - $days * DAY_IN_SECONDS );
		$table  = Installer::table( 'activity' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) );
	}
}
