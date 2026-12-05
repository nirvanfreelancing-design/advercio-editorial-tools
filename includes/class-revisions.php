<?php
/**
 * Revision request management.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Revision requests: editor instructions, reporter responses, resubmission and
 * resolution. Revision requests are editorial records only; they never touch
 * WordPress's own post revisions.
 *
 * Statuses: open → responded → resolved, or cancelled.
 */
final class Revisions {

	/**
	 * Status labels.
	 *
	 * @return array<string,string>
	 */
	public static function statuses(): array {
		return array(
			'open'      => __( 'Open', 'advercio-editorial-tools' ),
			'responded' => __( 'Responded', 'advercio-editorial-tools' ),
			'resolved'  => __( 'Resolved', 'advercio-editorial-tools' ),
			'cancelled' => __( 'Cancelled', 'advercio-editorial-tools' ),
		);
	}

	/**
	 * Load a request.
	 *
	 * @param int $id ID.
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = Installer::table( 'revision_requests' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Requests for a post (newest first).
	 *
	 * @param int $post_id Post ID.
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_post( int $post_id ): array {
		global $wpdb;
		$table = Installer::table( 'revision_requests' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE post_id = %d ORDER BY id DESC", $post_id ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Query requests.
	 *
	 * @param array<string,mixed> $args status, requested_to, requested_by, from, to, per_page, page.
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( array $args = array() ): array {
		global $wpdb;
		$table  = Installer::table( 'revision_requests' );
		$where  = array( '1=1' );
		$params = array();
		if ( ! empty( $args['status'] ) ) {
			$statuses = array_values( array_intersect( (array) $args['status'], array_keys( self::statuses() ) ) );
			if ( $statuses ) {
				$where[] = 'status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
				$params  = array_merge( $params, $statuses );
			}
		}
		foreach ( array( 'requested_to', 'requested_by', 'post_id' ) as $col ) {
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
		$per_page  = max( 1, min( 500, (int) ( $args['per_page'] ?? 20 ) ) );
		$page      = max( 1, (int) ( $args['page'] ?? 1 ) );
		$where_sql = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic WHERE built only from fixed column names and placeholders.
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );
		$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A );
		// phpcs:enable
		return array(
			'items' => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Who should act on a revision for this post: assignment assignee, then the
	 * credited reporter's user, then the post author.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function responsible_user( int $post_id ): int {
		$assignment = Assignments::for_post( $post_id );
		if ( $assignment && $assignment['assignee_id'] > 0 ) {
			return (int) $assignment['assignee_id'];
		}
		$reporter = Reporters::article_reporter( $post_id );
		if ( $reporter ) {
			$user = Reporters::linked_user( $reporter );
			if ( $user > 0 ) {
				return $user;
			}
		}
		return (int) get_post_field( 'post_author', $post_id );
	}

	/**
	 * Create a revision request. Authorization is done by Workflow::request_revision().
	 *
	 * @param int                 $post_id   Post ID.
	 * @param array<string,mixed> $input     summary, instructions, deadline.
	 * @param int                 $review_id Review ID.
	 * @return int|\WP_Error
	 */
	public static function create( int $post_id, array $input, int $review_id = 0 ) {
		global $wpdb;
		$instructions = wp_kses_post( (string) ( $input['instructions'] ?? '' ) );
		if ( '' === trim( wp_strip_all_tags( $instructions ) ) ) {
			return new \WP_Error( 'aet_instructions_required', __( 'Describe the changes that are needed.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
		}
		$summary  = mb_substr( sanitize_text_field( (string) ( $input['summary'] ?? '' ) ), 0, 255 );
		$deadline = Util::local_to_utc( $input['deadline'] ?? '' );
		if ( null === $deadline && ! empty( $input['deadline'] ) ) {
			return new \WP_Error( 'aet_bad_deadline', __( 'The revision deadline is not a valid date.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
		}
		$assignment = Assignments::for_post( $post_id );
		$to         = self::responsible_user( $post_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			Installer::table( 'revision_requests' ),
			array(
				'post_id'       => $post_id,
				'review_id'     => $review_id,
				'assignment_id' => $assignment ? (int) $assignment['id'] : 0,
				'requested_by'  => get_current_user_id(),
				'requested_to'  => $to,
				'summary'       => '' !== $summary ? $summary : mb_substr( wp_strip_all_tags( $instructions ), 0, 120 ),
				'instructions'  => $instructions,
				'deadline'      => $deadline,
				'status'        => 'open',
				'created_at'    => Util::now(),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( ! $id ) {
			return new \WP_Error( 'aet_db_error', __( 'The revision request could not be saved.', 'advercio-editorial-tools' ), array( 'status' => 500 ) );
		}

		Activity_Log::log(
			'revision_requested',
			'post',
			$post_id,
			array(
				'request'  => $id,
				'summary'  => $summary,
				'deadline' => $deadline,
				'to'       => Util::user_name( $to ),
			)
		);

		$message = wp_strip_all_tags( $instructions );
		if ( $deadline ) {
			/* translators: %s: deadline. */
			$message .= "\n\n" . sprintf( __( 'Revision deadline: %s', 'advercio-editorial-tools' ), Util::utc_to_local( $deadline ) );
		}
		Notifications::notify(
			array( $to ),
			'revision_requested',
			/* translators: %s: article title. */
			sprintf( __( 'Revisions requested: %s', 'advercio-editorial-tools' ), get_the_title( $post_id ) ),
			$message,
			'post',
			$post_id,
			'revision:' . $id
		);

		do_action( 'aet_revision_requested', $id, $post_id );
		return $id;
	}

	/**
	 * Reporter response to a request; optionally resubmit the article.
	 *
	 * @param int    $id       Request ID.
	 * @param string $response Response.
	 * @param bool   $resubmit Resubmit the article for review.
	 * @return true|\WP_Error
	 */
	public static function respond( int $id, string $response, bool $resubmit = false ) {
		global $wpdb;
		$request = self::get( $id );
		if ( ! $request ) {
			return new \WP_Error( 'aet_not_found', __( 'Revision request not found.', 'advercio-editorial-tools' ), array( 'status' => 404 ) );
		}
		$post_id = (int) $request['post_id'];
		$is_to   = get_current_user_id() === (int) $request['requested_to'];
		if ( ! $is_to && ! current_user_can( 'aet_submit_post', $post_id ) ) {
			return Assignments::forbidden();
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return Assignments::forbidden();
		}
		if ( ! in_array( $request['status'], array( 'open', 'responded' ), true ) ) {
			return new \WP_Error( 'aet_closed', __( 'This revision request is closed.', 'advercio-editorial-tools' ), array( 'status' => 409 ) );
		}
		$response = wp_kses_post( $response );
		if ( '' === trim( wp_strip_all_tags( $response ) ) ) {
			return new \WP_Error( 'aet_empty', __( 'Write a response describing what you changed.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			Installer::table( 'revision_requests' ),
			array(
				'status'       => 'responded',
				'response'     => $response,
				'responded_at' => Util::now(),
			),
			array( 'id' => $id )
		);
		Activity_Log::log( 'revision_responded', 'post', $post_id, array( 'request' => $id ) );
		Notifications::notify(
			array( (int) $request['requested_by'] ),
			'revision_responded',
			/* translators: %s: article title. */
			sprintf( __( 'Revision response: %s', 'advercio-editorial-tools' ), get_the_title( $post_id ) ),
			wp_strip_all_tags( $response ),
			'post',
			$post_id,
			'revision_response:' . $id . ':' . md5( $response )
		);

		if ( $resubmit && in_array( Workflow::get_state( $post_id ), array( 'revision_required', 'draft', 'rejected' ), true ) ) {
			$result = Workflow::submit( $post_id );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		return true;
	}

	/**
	 * Resolve a request (editor confirms the change).
	 *
	 * @param int $id Request ID.
	 * @return true|\WP_Error
	 */
	public static function resolve( int $id ) {
		$request = self::get( $id );
		if ( ! $request ) {
			return new \WP_Error( 'aet_not_found', __( 'Revision request not found.', 'advercio-editorial-tools' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'aet_review_post', (int) $request['post_id'] ) ) {
			return Assignments::forbidden();
		}
		if ( ! in_array( $request['status'], array( 'open', 'responded' ), true ) ) {
			return new \WP_Error( 'aet_closed', __( 'This revision request is already closed.', 'advercio-editorial-tools' ), array( 'status' => 409 ) );
		}
		self::close( $request, 'resolved' );
		return true;
	}

	/**
	 * Cancel a request.
	 *
	 * @param int $id Request ID.
	 * @return true|\WP_Error
	 */
	public static function cancel( int $id ) {
		$request = self::get( $id );
		if ( ! $request ) {
			return new \WP_Error( 'aet_not_found', __( 'Revision request not found.', 'advercio-editorial-tools' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'aet_review_post', (int) $request['post_id'] ) ) {
			return Assignments::forbidden();
		}
		if ( ! in_array( $request['status'], array( 'open', 'responded' ), true ) ) {
			return new \WP_Error( 'aet_closed', __( 'This revision request is already closed.', 'advercio-editorial-tools' ), array( 'status' => 409 ) );
		}
		self::close( $request, 'cancelled' );
		return true;
	}

	/**
	 * Close a request.
	 *
	 * @param array<string,mixed> $request Request.
	 * @param string              $status  resolved|cancelled.
	 */
	private static function close( array $request, string $status ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			Installer::table( 'revision_requests' ),
			array(
				'status'      => $status,
				'resolved_by' => get_current_user_id(),
				'resolved_at' => Util::now(),
			),
			array( 'id' => (int) $request['id'] )
		);
		Activity_Log::log(
			'revision_resolved',
			'post',
			(int) $request['post_id'],
			array(
				'request' => (int) $request['id'],
				'outcome' => $status,
			)
		);
	}

	/**
	 * Resolve all open requests for a post (called when the article is approved).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function resolve_open( int $post_id ): void {
		foreach ( self::for_post( $post_id ) as $request ) {
			if ( in_array( $request['status'], array( 'open', 'responded' ), true ) ) {
				self::close( $request, 'resolved' );
			}
		}
	}

	/**
	 * On resubmission, record the submission note as the response to any
	 * unanswered request.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $note    Note.
	 */
	public static function mark_resubmitted( int $post_id, string $note ): void {
		global $wpdb;
		foreach ( self::for_post( $post_id ) as $request ) {
			if ( 'open' !== $request['status'] ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				Installer::table( 'revision_requests' ),
				array(
					'status'       => 'responded',
					'response'     => '' !== trim( $note ) ? wp_kses_post( $note ) : __( '(Resubmitted without a written response.)', 'advercio-editorial-tools' ),
					'responded_at' => Util::now(),
				),
				array( 'id' => (int) $request['id'] )
			);
		}
	}

	/**
	 * Timeline entries for one request: requested, responded, resolved.
	 *
	 * @param array<string,mixed> $request Request row.
	 * @return array<int,array<string,string>>
	 */
	public static function timeline( array $request ): array {
		$items   = array();
		$items[] = array(
			'label' => __( 'Revision requested', 'advercio-editorial-tools' ),
			'user'  => Util::user_name( (int) $request['requested_by'] ),
			'time'  => (string) $request['created_at'],
			'body'  => (string) $request['instructions'],
		);
		if ( ! empty( $request['responded_at'] ) ) {
			$items[] = array(
				'label' => __( 'Reporter responded', 'advercio-editorial-tools' ),
				'user'  => Util::user_name( (int) $request['requested_to'] ),
				'time'  => (string) $request['responded_at'],
				'body'  => (string) $request['response'],
			);
		}
		if ( ! empty( $request['resolved_at'] ) ) {
			$items[] = array(
				'label' => 'cancelled' === $request['status'] ? __( 'Request cancelled', 'advercio-editorial-tools' ) : __( 'Editor approved the revision', 'advercio-editorial-tools' ),
				'user'  => Util::user_name( (int) $request['resolved_by'] ),
				'time'  => (string) $request['resolved_at'],
				'body'  => '',
			);
		}
		return $items;
	}
}
