<?php
/**
 * Article assignment system.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Assignment repository and service. Every mutating method performs its own
 * server-side authorization for the current user and returns WP_Error on
 * failure, so admin forms and REST endpoints share identical rules.
 */
final class Assignments {

	public const OPEN_STATUSES = array( 'assigned', 'accepted', 'in_progress', 'submitted', 'under_review', 'revision_required' );

	/**
	 * Status labels.
	 *
	 * @return array<string,string>
	 */
	public static function statuses(): array {
		return array(
			'assigned'          => __( 'Assigned', 'advercio-editorial-tools' ),
			'accepted'          => __( 'Accepted', 'advercio-editorial-tools' ),
			'declined'          => __( 'Declined', 'advercio-editorial-tools' ),
			'in_progress'       => __( 'In Progress', 'advercio-editorial-tools' ),
			'submitted'         => __( 'Submitted', 'advercio-editorial-tools' ),
			'under_review'      => __( 'Under Review', 'advercio-editorial-tools' ),
			'revision_required' => __( 'Revision Required', 'advercio-editorial-tools' ),
			'completed'         => __( 'Completed', 'advercio-editorial-tools' ),
			'cancelled'         => __( 'Cancelled', 'advercio-editorial-tools' ),
		);
	}

	/**
	 * Priority labels.
	 *
	 * @return array<string,string>
	 */
	public static function priorities(): array {
		return array(
			'low'    => __( 'Low', 'advercio-editorial-tools' ),
			'normal' => __( 'Normal', 'advercio-editorial-tools' ),
			'high'   => __( 'High', 'advercio-editorial-tools' ),
			'urgent' => __( 'Urgent', 'advercio-editorial-tools' ),
		);
	}

	/**
	 * Allowed transitions by actor.
	 *
	 * @param string $actor 'reporter' (assignee) or 'editor'.
	 * @return array<string,string[]>
	 */
	public static function transitions( string $actor ): array {
		if ( 'reporter' === $actor ) {
			$map = array(
				'assigned'          => array( 'accepted', 'in_progress' ),
				'accepted'          => array( 'in_progress', 'submitted' ),
				'in_progress'       => array( 'submitted' ),
				'revision_required' => array( 'in_progress', 'submitted' ),
			);
			if ( Settings::get( 'allow_decline', true ) ) {
				$map['assigned'][] = 'declined';
				$map['accepted'][] = 'declined';
			}
			return $map;
		}
		return array(
			'assigned'          => array( 'accepted', 'in_progress', 'cancelled' ),
			'accepted'          => array( 'assigned', 'in_progress', 'submitted', 'cancelled' ),
			'declined'          => array( 'assigned', 'cancelled' ),
			'in_progress'       => array( 'submitted', 'cancelled' ),
			'submitted'         => array( 'in_progress', 'under_review', 'revision_required', 'completed', 'cancelled' ),
			'under_review'      => array( 'revision_required', 'completed', 'cancelled' ),
			'revision_required' => array( 'in_progress', 'submitted', 'under_review', 'cancelled' ),
			'completed'         => array( 'in_progress' ),
			'cancelled'         => array( 'assigned' ),
		);
	}

	/**
	 * Whether a transition is allowed for an actor type.
	 *
	 * @param string $from  From status.
	 * @param string $to    To status.
	 * @param string $actor reporter|editor.
	 */
	public static function can_transition( string $from, string $to, string $actor ): bool {
		$map = self::transitions( $actor );
		return isset( $map[ $from ] ) && in_array( $to, $map[ $from ], true );
	}

	/**
	 * Load one assignment.
	 *
	 * @param int $id Assignment ID.
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		if ( $id <= 0 ) {
			return null;
		}
		$table = Installer::table( 'assignments' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return is_array( $row ) ? self::hydrate( $row ) : null;
	}

	/**
	 * Cast row types.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	public static function hydrate( array $row ): array {
		foreach ( array( 'id', 'assignee_id', 'reporter_id', 'editor_id', 'created_by', 'category_id', 'post_id', 'word_count', 'progress' ) as $k ) {
			$row[ $k ] = (int) ( $row[ $k ] ?? 0 );
		}
		$row['reference_links'] = Util::json_list( $row['reference_links'] ?? '' );
		$row['attachments']     = array_map( 'intval', Util::json_list( $row['attachments'] ?? '' ) );
		$row['is_overdue']      = self::is_overdue( $row );
		return $row;
	}

	/**
	 * Whether an assignment is overdue.
	 *
	 * @param array<string,mixed> $row Row.
	 * @param int|null            $now Time override.
	 */
	public static function is_overdue( array $row, ?int $now = null ): bool {
		return in_array( $row['status'] ?? '', self::OPEN_STATUSES, true )
			&& ! in_array( $row['status'] ?? '', array( 'submitted', 'under_review' ), true )
			&& Util::is_past( $row['deadline'] ?? null, $now );
	}

	/**
	 * Query assignments.
	 *
	 * @param array<string,mixed> $args Filters.
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( array $args = array() ): array {
		global $wpdb;
		$table  = Installer::table( 'assignments' );
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['status'] ) ) {
			$statuses = array_values( array_intersect( (array) $args['status'], array_keys( self::statuses() ) ) );
			if ( $statuses ) {
				$where[] = 'status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
				$params  = array_merge( $params, $statuses );
			}
		}
		foreach ( array( 'assignee_id', 'reporter_id', 'editor_id', 'created_by', 'category_id', 'post_id' ) as $col ) {
			if ( ! empty( $args[ $col ] ) ) {
				$where[]  = "{$col} = %d";
				$params[] = (int) $args[ $col ];
			}
		}
		if ( ! empty( $args['reporter_ids'] ) && is_array( $args['reporter_ids'] ) ) {
			$ids     = array_map( 'intval', $args['reporter_ids'] );
			$where[] = 'reporter_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
			$params  = array_merge( $params, $ids );
		}
		if ( ! empty( $args['priority'] ) && isset( self::priorities()[ $args['priority'] ] ) ) {
			$where[]  = 'priority = %s';
			$params[] = (string) $args['priority'];
		}
		if ( ! empty( $args['overdue'] ) ) {
			$where[]  = "deadline IS NOT NULL AND deadline < %s AND status IN ('assigned','accepted','in_progress','revision_required')";
			$params[] = Util::now();
		}
		if ( ! empty( $args['deadline_from'] ) ) {
			$where[]  = 'deadline >= %s';
			$params[] = (string) $args['deadline_from'];
		}
		if ( ! empty( $args['deadline_to'] ) ) {
			$where[]  = 'deadline <= %s';
			$params[] = (string) $args['deadline_to'];
		}
		if ( ! empty( $args['updated_from'] ) ) {
			$where[]  = 'updated_at >= %s';
			$params[] = (string) $args['updated_from'];
		}
		if ( ! empty( $args['updated_to'] ) ) {
			$where[]  = 'updated_at <= %s';
			$params[] = (string) $args['updated_to'];
		}
		if ( ! empty( $args['search'] ) ) {
			$where[]  = 'title LIKE %s';
			$params[] = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
		}
		if ( ! empty( $args['visible_to'] ) ) {
			$uid      = (int) $args['visible_to'];
			$where[]  = '(assignee_id = %d OR created_by = %d OR editor_id = %d)';
			$params[] = $uid;
			$params[] = $uid;
			$params[] = $uid;
		}

		$orderby_map = array(
			'deadline' => 'deadline IS NULL, deadline ASC',
			'created'  => 'created_at DESC',
			'updated'  => 'updated_at DESC',
			'priority' => "CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END, deadline ASC",
			'title'    => 'title ASC',
		);
		$orderby     = $orderby_map[ $args['orderby'] ?? 'deadline' ] ?? $orderby_map['deadline'];

		$per_page  = max( 1, min( 500, (int) ( $args['per_page'] ?? 20 ) ) );
		$page      = max( 1, (int) ( $args['page'] ?? 1 ) );
		$where_sql = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic WHERE built only from fixed column names and placeholders.
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );
		$rows      = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby}, id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, ( $page - 1 ) * $per_page ) ) ),
			ARRAY_A
		);
		// phpcs:enable

		return array(
			'items' => array_map( array( self::class, 'hydrate' ), is_array( $rows ) ? $rows : array() ),
			'total' => $total,
		);
	}

	/**
	 * Count assignments grouped by status.
	 *
	 * @param int $visible_to Restrict to a user (0 = all).
	 * @return array<string,int>
	 */
	public static function count_by_status( int $visible_to = 0 ): array {
		global $wpdb;
		$table = Installer::table( 'assignments' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $visible_to > 0 ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM {$table} WHERE assignee_id = %d OR created_by = %d OR editor_id = %d GROUP BY status", $visible_to, $visible_to, $visible_to ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$table} GROUP BY status", ARRAY_A );
		}
		// phpcs:enable
		$out = array_fill_keys( array_keys( self::statuses() ), 0 );
		foreach ( (array) $rows as $row ) {
			$out[ $row['status'] ] = (int) $row['n'];
		}
		return $out;
	}

	/**
	 * Validate and normalise assignment input.
	 *
	 * @param array<string,mixed>      $input    Raw input.
	 * @param array<string,mixed>|null $existing Existing row for updates.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function prepare( array $input, ?array $existing = null ) {
		$data = array();

		if ( array_key_exists( 'title', $input ) || null === $existing ) {
			$title = sanitize_text_field( (string) ( $input['title'] ?? '' ) );
			if ( '' === $title ) {
				return new \WP_Error( 'aet_title_required', __( 'An assignment title is required.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
			}
			$data['title'] = mb_substr( $title, 0, 255 );
		}
		foreach ( array( 'description', 'instructions' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$data[ $key ] = wp_kses_post( (string) $input[ $key ] );
			}
		}
		if ( array_key_exists( 'priority', $input ) || null === $existing ) {
			$priority         = sanitize_key( (string) ( $input['priority'] ?? Settings::get( 'default_priority', 'normal' ) ) );
			$data['priority'] = isset( self::priorities()[ $priority ] ) ? $priority : 'normal';
		}
		if ( array_key_exists( 'reporter_id', $input ) ) {
			$reporter = absint( $input['reporter_id'] );
			if ( $reporter > 0 && Reporters::POST_TYPE !== get_post_type( $reporter ) ) {
				return new \WP_Error( 'aet_bad_reporter', __( 'The selected reporter profile does not exist.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
			}
			$data['reporter_id'] = $reporter;
		}
		if ( array_key_exists( 'assignee_id', $input ) ) {
			$assignee = absint( $input['assignee_id'] );
			if ( $assignee > 0 && ! get_userdata( $assignee ) ) {
				return new \WP_Error( 'aet_bad_user', __( 'The selected user does not exist.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
			}
			$data['assignee_id'] = $assignee;
		}
		// A reporter profile linked to a WordPress user implies the assignee.
		if ( empty( $data['assignee_id'] ) && ! empty( $data['reporter_id'] ) && ( null === $existing || array_key_exists( 'assignee_id', $input ) ) ) {
			$linked = Reporters::linked_user( (int) $data['reporter_id'] );
			if ( $linked > 0 ) {
				$data['assignee_id'] = $linked;
			}
		}
		if ( array_key_exists( 'editor_id', $input ) ) {
			$editor = absint( $input['editor_id'] );
			if ( $editor > 0 && ! get_userdata( $editor ) ) {
				return new \WP_Error( 'aet_bad_user', __( 'The selected editor does not exist.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
			}
			$data['editor_id'] = $editor;
		}
		if ( array_key_exists( 'category_id', $input ) ) {
			$cat = absint( $input['category_id'] );
			if ( $cat > 0 && ! term_exists( $cat, 'category' ) ) {
				return new \WP_Error( 'aet_bad_category', __( 'The selected category does not exist.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
			}
			$data['category_id'] = $cat;
		}
		if ( array_key_exists( 'deadline', $input ) ) {
			$raw = $input['deadline'];
			if ( is_string( $raw ) && preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $raw ) && ! empty( $input['deadline_is_utc'] ) ) {
				$data['deadline'] = $raw;
			} else {
				$deadline = Util::local_to_utc( $raw );
				if ( null === $deadline && is_string( $raw ) && '' !== trim( $raw ) ) {
					return new \WP_Error( 'aet_bad_deadline', __( 'The deadline is not a valid date.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
				}
				$data['deadline'] = $deadline;
			}
			if ( null !== $existing && ( $existing['deadline'] ?? null ) !== $data['deadline'] ) {
				$data['reminder_sent_at']    = null;
				$data['overdue_notified_at'] = null;
			}
		} elseif ( null === $existing ) {
			$days             = (int) Settings::get( 'default_deadline_days', 3 );
			$data['deadline'] = $days > 0 ? gmdate( Util::DB_FORMAT, time() + $days * DAY_IN_SECONDS ) : null;
		}
		if ( array_key_exists( 'word_count', $input ) ) {
			$data['word_count'] = min( 100000, absint( $input['word_count'] ) );
		} elseif ( null === $existing ) {
			$data['word_count'] = (int) Settings::get( 'default_word_count', 0 );
		}
		if ( array_key_exists( 'reference_links', $input ) ) {
			$data['reference_links'] = wp_json_encode( Util::sanitize_urls( $input['reference_links'] ) );
		}
		if ( array_key_exists( 'attachments', $input ) ) {
			$ids                 = array_filter(
				Util::sanitize_ids( $input['attachments'] ),
				static fn( $id ) => 'attachment' === get_post_type( $id ) && current_user_can( 'read_post', $id )
			);
			$data['attachments'] = wp_json_encode( array_values( $ids ) );
		}
		if ( array_key_exists( 'post_id', $input ) ) {
			$post_id = absint( $input['post_id'] );
			if ( $post_id > 0 ) {
				$post = get_post( $post_id );
				if ( ! $post || ! Workflow::is_supported_type( $post->post_type ) ) {
					return new \WP_Error( 'aet_bad_post', __( 'The linked article does not exist.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
				}
				if ( ! current_user_can( 'edit_post', $post_id ) ) {
					return new \WP_Error( 'aet_forbidden', __( 'You cannot link an article you are not allowed to edit.', 'advercio-editorial-tools' ), array( 'status' => 403 ) );
				}
			}
			$data['post_id'] = $post_id;
		}
		if ( array_key_exists( 'progress', $input ) ) {
			$data['progress'] = max( 0, min( 100, (int) $input['progress'] ) );
		}

		return $data;
	}

	/**
	 * Create an assignment.
	 *
	 * @param array<string,mixed> $input Input.
	 * @return int|\WP_Error New ID.
	 */
	public static function create( array $input ) {
		global $wpdb;
		if ( ! current_user_can( 'aet_create_assignments' ) ) {
			return self::forbidden();
		}
		$data = self::prepare( $input );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$user_id = get_current_user_id();
		$now     = Util::now();
		$row     = array_merge(
			array(
				'status'          => 'assigned',
				'assignee_id'     => 0,
				'reporter_id'     => 0,
				'editor_id'       => $user_id,
				'category_id'     => 0,
				'post_id'         => 0,
				'reference_links' => '[]',
				'attachments'     => '[]',
				'description'     => '',
				'instructions'    => '',
			),
			$data,
			array(
				'created_by' => $user_id,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		if ( 0 === (int) $row['editor_id'] ) {
			$row['editor_id'] = $user_id;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( ! $wpdb->insert( Installer::table( 'assignments' ), $row ) ) {
			return new \WP_Error( 'aet_db_error', __( 'The assignment could not be saved.', 'advercio-editorial-tools' ), array( 'status' => 500 ) );
		}
		$id = (int) $wpdb->insert_id;

		if ( $row['post_id'] > 0 ) {
			self::sync_article_link( $id, (int) $row['post_id'] );
		}

		Activity_Log::log(
			'assignment_created',
			'assignment',
			$id,
			array(
				'assignee' => Util::user_name( (int) $row['assignee_id'] ),
				'priority' => $row['priority'],
				'deadline' => $row['deadline'],
			),
			(int) $row['post_id']
		);

		$assignment = self::get( $id );
		if ( $assignment && $assignment['assignee_id'] > 0 ) {
			Notifications::notify(
				array( $assignment['assignee_id'] ),
				'assignment_created',
				/* translators: %s: assignment title. */
				sprintf( __( 'New assignment: %s', 'advercio-editorial-tools' ), $assignment['title'] ),
				self::summary( $assignment ),
				'assignment',
				$id
			);
		}

		/**
		 * Fires after an assignment is created.
		 *
		 * @param int   $id         Assignment ID.
		 * @param array $assignment Assignment.
		 */
		do_action( 'aet_assignment_created', $id, $assignment );

		return $id;
	}

	/**
	 * Update assignment fields (editor action).
	 *
	 * @param int                 $id    Assignment ID.
	 * @param array<string,mixed> $input Input.
	 * @return true|\WP_Error
	 */
	public static function update( int $id, array $input ) {
		global $wpdb;
		$existing = self::get( $id );
		if ( ! $existing ) {
			return self::not_found();
		}
		if ( ! current_user_can( 'aet_edit_assignment', $id ) ) {
			return self::forbidden();
		}
		unset( $input['status'] );
		$data = self::prepare( $input, $existing );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$changes = self::diff( $existing, $data );
		if ( ! $changes ) {
			return true;
		}

		$reassigned = isset( $data['assignee_id'] ) && (int) $data['assignee_id'] !== $existing['assignee_id'];
		if ( $reassigned && in_array( $existing['status'], array( 'declined', 'accepted', 'in_progress' ), true ) ) {
			$data['status'] = 'assigned';
		}
		$data['updated_at'] = Util::now();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok = $wpdb->update( Installer::table( 'assignments' ), $data, array( 'id' => $id ) );
		if ( false === $ok ) {
			return new \WP_Error( 'aet_db_error', __( 'The assignment could not be updated.', 'advercio-editorial-tools' ), array( 'status' => 500 ) );
		}

		if ( isset( $data['post_id'] ) && (int) $data['post_id'] > 0 && (int) $data['post_id'] !== $existing['post_id'] ) {
			self::sync_article_link( $id, (int) $data['post_id'] );
		}

		Activity_Log::log( $reassigned ? 'assignment_reassigned' : 'assignment_updated', 'assignment', $id, $changes, (int) ( $data['post_id'] ?? $existing['post_id'] ) );

		$updated    = self::get( $id );
		$recipients = array( (int) ( $updated['assignee_id'] ?? 0 ) );
		if ( $reassigned ) {
			Notifications::notify(
				array( (int) $updated['assignee_id'] ),
				'assignment_created',
				/* translators: %s: assignment title. */
				sprintf( __( 'Assignment reassigned to you: %s', 'advercio-editorial-tools' ), $updated['title'] ),
				self::summary( $updated ),
				'assignment',
				$id
			);
			$recipients = array( $existing['assignee_id'] );
		}
		Notifications::notify(
			$recipients,
			'assignment_changed',
			/* translators: %s: assignment title. */
			sprintf( __( 'Assignment updated: %s', 'advercio-editorial-tools' ), $updated['title'] ),
			self::describe_changes( $changes ),
			'assignment',
			$id
		);

		do_action( 'aet_assignment_updated', $id, $updated, $changes );
		return true;
	}

	/**
	 * Change status through the state machine.
	 *
	 * @param int    $id     Assignment ID.
	 * @param string $status New status.
	 * @param string $note   Optional note.
	 * @return true|\WP_Error
	 */
	public static function change_status( int $id, string $status, string $note = '' ) {
		$assignment = self::get( $id );
		if ( ! $assignment ) {
			return self::not_found();
		}
		if ( ! isset( self::statuses()[ $status ] ) ) {
			return new \WP_Error( 'aet_bad_status', __( 'Unknown assignment status.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
		}
		$from = (string) $assignment['status'];
		if ( $from === $status ) {
			return true;
		}

		$as_editor   = current_user_can( 'aet_edit_assignment', $id ) && self::can_transition( $from, $status, 'editor' );
		$as_reporter = current_user_can( 'aet_work_assignment', $id ) && self::can_transition( $from, $status, 'reporter' );
		if ( ! $as_editor && ! $as_reporter ) {
			return new \WP_Error(
				'aet_transition_denied',
				/* translators: 1: from status, 2: to status. */
				sprintf( __( 'You cannot move this assignment from “%1$s” to “%2$s”.', 'advercio-editorial-tools' ), self::statuses()[ $from ] ?? $from, self::statuses()[ $status ] ),
				array( 'status' => 403 )
			);
		}

		// Submitting a linked article goes through the editorial workflow.
		if ( 'submitted' === $status && $assignment['post_id'] > 0 ) {
			$result = Workflow::submit( (int) $assignment['post_id'], $note );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			return true;
		}

		self::set_status( $id, $status, $note );
		return true;
	}

	/**
	 * Internal: write a status change, log and notify. No permission checks:
	 * callers must authorize first (or be system-driven workflow sync).
	 *
	 * @param int    $id     Assignment ID.
	 * @param string $status Status.
	 * @param string $note   Note.
	 * @param bool   $notify Send the "assignment status" notification.
	 */
	public static function set_status( int $id, string $status, string $note = '', bool $notify = true ): void {
		global $wpdb;
		$assignment = self::get( $id );
		if ( ! $assignment || $assignment['status'] === $status ) {
			return;
		}
		$data = array(
			'status'     => $status,
			'updated_at' => Util::now(),
		);
		if ( 'completed' === $status ) {
			$data['completed_at'] = Util::now();
			$data['progress']     = 100;
		} elseif ( 'completed' === $assignment['status'] ) {
			$data['completed_at'] = null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( Installer::table( 'assignments' ), $data, array( 'id' => $id ) );

		$details = array(
			'status' => array(
				'from' => $assignment['status'],
				'to'   => $status,
			),
		);
		Activity_Log::log( 'assignment_status', 'assignment', $id, $details, $assignment['post_id'] );

		if ( '' !== trim( $note ) ) {
			self::insert_note( $id, $note, 'progress', 'shared' );
		}

		$labels  = self::statuses();
		$message = sprintf(
			/* translators: 1: title, 2: status. */
			__( '“%1$s” is now %2$s.', 'advercio-editorial-tools' ),
			$assignment['title'],
			$labels[ $status ] ?? $status
		);
		if ( ! $notify ) {
			do_action( 'aet_assignment_status_changed', $id, $status, $assignment['status'] );
			return;
		}

		Notifications::notify(
			array( $assignment['assignee_id'], $assignment['editor_id'], $assignment['created_by'] ),
			'assignment_changed',
			/* translators: %s: assignment title. */
			sprintf( __( 'Assignment status: %s', 'advercio-editorial-tools' ), $assignment['title'] ),
			$message . ( '' !== trim( $note ) ? "\n\n" . wp_strip_all_tags( $note ) : '' ),
			'assignment',
			$id,
			'status:' . $id . ':' . $status
		);

		do_action( 'aet_assignment_status_changed', $id, $status, $assignment['status'] );
	}

	/**
	 * Update progress percentage (assignee or editor).
	 *
	 * @param int    $id       Assignment ID.
	 * @param int    $progress 0–100.
	 * @param string $note     Optional note.
	 * @return true|\WP_Error
	 */
	public static function update_progress( int $id, int $progress, string $note = '' ) {
		global $wpdb;
		$assignment = self::get( $id );
		if ( ! $assignment ) {
			return self::not_found();
		}
		if ( ! current_user_can( 'aet_work_assignment', $id ) && ! current_user_can( 'aet_edit_assignment', $id ) ) {
			return self::forbidden();
		}
		if ( in_array( $assignment['status'], array( 'completed', 'cancelled', 'declined' ), true ) ) {
			return new \WP_Error( 'aet_closed', __( 'This assignment is closed.', 'advercio-editorial-tools' ), array( 'status' => 409 ) );
		}
		$progress = max( 0, min( 100, $progress ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			Installer::table( 'assignments' ),
			array(
				'progress'   => $progress,
				'updated_at' => Util::now(),
			),
			array( 'id' => $id )
		);
		if ( in_array( $assignment['status'], array( 'assigned', 'accepted' ), true ) && $progress > 0 && current_user_can( 'aet_work_assignment', $id ) ) {
			self::set_status( $id, 'in_progress' );
		}
		Activity_Log::log(
			'assignment_updated',
			'assignment',
			$id,
			array(
				'progress' => array(
					'from' => $assignment['progress'] . '%',
					'to'   => $progress . '%',
				),
			),
			$assignment['post_id']
		);
		if ( '' !== trim( $note ) ) {
			self::insert_note( $id, $note, 'progress', 'shared' );
		}
		return true;
	}

	/**
	 * Add a note to an assignment.
	 *
	 * @param int    $id         Assignment ID.
	 * @param string $content    Note.
	 * @param string $visibility shared|private.
	 * @return int|\WP_Error
	 */
	public static function add_note( int $id, string $content, string $visibility = 'shared' ) {
		$assignment = self::get( $id );
		if ( ! $assignment ) {
			return self::not_found();
		}
		if ( ! current_user_can( 'aet_view_assignment', $id ) ) {
			return self::forbidden();
		}
		$visibility = 'private' === $visibility ? 'private' : 'shared';
		if ( 'private' === $visibility && ! current_user_can( 'aet_view_private_notes' ) ) {
			return self::forbidden();
		}
		if ( '' === trim( wp_strip_all_tags( $content ) ) ) {
			return new \WP_Error( 'aet_empty_note', __( 'The note is empty.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
		}
		$note_id = self::insert_note( $id, $content, current_user_can( 'aet_work_assignment', $id ) ? 'progress' : 'comment', $visibility );

		if ( 'shared' === $visibility ) {
			Notifications::notify(
				array( $assignment['assignee_id'], $assignment['editor_id'], $assignment['created_by'] ),
				'assignment_changed',
				/* translators: %s: assignment title. */
				sprintf( __( 'New note on: %s', 'advercio-editorial-tools' ), $assignment['title'] ),
				wp_strip_all_tags( $content ),
				'assignment',
				$id
			);
		}
		return $note_id;
	}

	/**
	 * Insert a note row.
	 *
	 * @param int    $id         Assignment ID.
	 * @param string $content    Content.
	 * @param string $type       Note type.
	 * @param string $visibility shared|private.
	 */
	private static function insert_note( int $id, string $content, string $type, string $visibility ): int {
		$note_id = Notes::add( 'assignment', $id, $content, $type, $visibility );
		$a       = self::get( $id );
		Activity_Log::log( 'assignment_note', 'assignment', $id, array( 'visibility' => $visibility ), $a ? $a['post_id'] : 0 );
		return $note_id;
	}

	/**
	 * Create (or open) the linked draft article for an assignment.
	 *
	 * @param int $id Assignment ID.
	 * @return int|\WP_Error Post ID.
	 */
	public static function start_article( int $id ) {
		$assignment = self::get( $id );
		if ( ! $assignment ) {
			return self::not_found();
		}
		if ( ! current_user_can( 'aet_work_assignment', $id ) && ! current_user_can( 'aet_edit_assignment', $id ) ) {
			return self::forbidden();
		}
		if ( $assignment['post_id'] > 0 && get_post( $assignment['post_id'] ) ) {
			return $assignment['post_id'];
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			return self::forbidden();
		}
		$post_type = Workflow::post_types()[0] ?? 'post';
		$author    = $assignment['assignee_id'] > 0 && current_user_can( 'aet_work_assignment', $id ) ? $assignment['assignee_id'] : get_current_user_id();

		$post_id = wp_insert_post(
			array(
				'post_type'     => $post_type,
				'post_status'   => 'draft',
				'post_title'    => $assignment['title'],
				'post_author'   => $author,
				'post_category' => $assignment['category_id'] > 0 ? array( $assignment['category_id'] ) : array(),
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		if ( $assignment['reporter_id'] > 0 ) {
			Reporters::set_article_reporter( (int) $post_id, $assignment['reporter_id'] );
		}
		self::sync_article_link( $id, (int) $post_id );
		Workflow::set_state( (int) $post_id, 'draft' );

		if ( in_array( $assignment['status'], array( 'assigned', 'accepted' ), true ) && current_user_can( 'aet_work_assignment', $id ) ) {
			self::set_status( $id, 'in_progress' );
		}
		return (int) $post_id;
	}

	/**
	 * Store the assignment ↔ post link on both sides.
	 *
	 * @param int $id      Assignment ID.
	 * @param int $post_id Post ID.
	 */
	public static function sync_article_link( int $id, int $post_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			Installer::table( 'assignments' ),
			array(
				'post_id'    => $post_id,
				'updated_at' => Util::now(),
			),
			array( 'id' => $id )
		);
		update_post_meta( $post_id, '_aet_assignment_id', $id );
		Activity_Log::log( 'assignment_article', 'assignment', $id, array( 'post' => get_the_title( $post_id ) ), $post_id );
	}

	/**
	 * Assignment linked to a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string,mixed>|null
	 */
	public static function for_post( int $post_id ): ?array {
		$id = (int) get_post_meta( $post_id, '_aet_assignment_id', true );
		if ( $id > 0 ) {
			$a = self::get( $id );
			if ( $a && $a['post_id'] === $post_id ) {
				return $a;
			}
		}
		$found = self::query(
			array(
				'post_id'  => $post_id,
				'per_page' => 1,
			)
		);
		return $found['items'][0] ?? null;
	}

	/**
	 * Mirror editorial workflow state onto the linked assignment.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $state   Workflow state.
	 */
	public static function sync_from_post( int $post_id, string $state ): void {
		$assignment = self::for_post( $post_id );
		if ( ! $assignment || 'cancelled' === $assignment['status'] ) {
			return;
		}
		$map = array(
			'submitted'         => 'submitted',
			'under_review'      => 'under_review',
			'revision_required' => 'revision_required',
			'approved'          => 'completed',
			'scheduled'         => 'completed',
			'published'         => 'completed',
		);
		if ( isset( $map[ $state ] ) ) {
			// The article workflow already notifies the same people about these
			// steps with its own event (and email preference); avoid a second
			// message. Starting a review has no article-level notice, so keep it.
			self::set_status( (int) $assignment['id'], $map[ $state ], '', 'under_review' === $state );
		}
	}

	/**
	 * Field-level diff for logging.
	 *
	 * @param array<string,mixed> $old Old row.
	 * @param array<string,mixed> $changes_in New values.
	 * @return array<string,array{from:mixed,to:mixed}>
	 */
	public static function diff( array $old, array $changes_in ): array {
		$changes = array();
		foreach ( $changes_in as $key => $value ) {
			if ( in_array( $key, array( 'updated_at', 'reminder_sent_at', 'overdue_notified_at' ), true ) ) {
				continue;
			}
			$before = $old[ $key ] ?? null;
			if ( in_array( $key, array( 'reference_links', 'attachments' ), true ) ) {
				$before = wp_json_encode( $before );
			}
			if ( (string) $before === (string) $value ) {
				continue;
			}
			if ( in_array( $key, array( 'description', 'instructions' ), true ) ) {
				$changes[ $key ] = array(
					'from' => '…',
					'to'   => __( '(edited)', 'advercio-editorial-tools' ),
				);
				continue;
			}
			if ( in_array( $key, array( 'assignee_id', 'editor_id' ), true ) ) {
				$before = Util::user_name( (int) $before );
				$value  = Util::user_name( (int) $value );
			}
			$changes[ $key ] = array(
				'from' => $before,
				'to'   => $value,
			);
		}
		return $changes;
	}

	/**
	 * Human summary of changes.
	 *
	 * @param array<string,array{from:mixed,to:mixed}> $changes Changes.
	 */
	private static function describe_changes( array $changes ): string {
		$labels = array(
			'title'           => __( 'Title', 'advercio-editorial-tools' ),
			'deadline'        => __( 'Deadline', 'advercio-editorial-tools' ),
			'priority'        => __( 'Priority', 'advercio-editorial-tools' ),
			'assignee_id'     => __( 'Assignee', 'advercio-editorial-tools' ),
			'editor_id'       => __( 'Editor', 'advercio-editorial-tools' ),
			'description'     => __( 'Description', 'advercio-editorial-tools' ),
			'instructions'    => __( 'Instructions', 'advercio-editorial-tools' ),
			'word_count'      => __( 'Word count', 'advercio-editorial-tools' ),
			'category_id'     => __( 'Category', 'advercio-editorial-tools' ),
			'reference_links' => __( 'Reference links', 'advercio-editorial-tools' ),
			'attachments'     => __( 'Supporting documents', 'advercio-editorial-tools' ),
			'post_id'         => __( 'Linked article', 'advercio-editorial-tools' ),
			'reporter_id'     => __( 'Reporter', 'advercio-editorial-tools' ),
		);
		$lines  = array();
		foreach ( array_keys( $changes ) as $key ) {
			$lines[] = $labels[ $key ] ?? $key;
		}
		/* translators: %s: comma-separated list of changed fields. */
		return sprintf( __( 'Changed: %s', 'advercio-editorial-tools' ), implode( ', ', $lines ) );
	}

	/**
	 * Plain-text summary for notifications.
	 *
	 * @param array<string,mixed> $a Assignment.
	 */
	public static function summary( array $a ): string {
		$lines   = array();
		$lines[] = sprintf(
			/* translators: %s: priority. */
			__( 'Priority: %s', 'advercio-editorial-tools' ),
			self::priorities()[ $a['priority'] ] ?? $a['priority']
		);
		if ( ! empty( $a['deadline'] ) ) {
			/* translators: %s: deadline. */
			$lines[] = sprintf( __( 'Deadline: %s', 'advercio-editorial-tools' ), Util::utc_to_local( $a['deadline'] ) );
		}
		if ( ! empty( $a['description'] ) ) {
			$lines[] = '';
			$lines[] = wp_strip_all_tags( (string) $a['description'] );
		}
		return implode( "\n", $lines );
	}

	/**
	 * Admin URL for an assignment.
	 *
	 * @param int $id Assignment ID.
	 */
	public static function url( int $id ): string {
		return admin_url( 'admin.php?page=aet-assignments&action=view&id=' . $id );
	}

	/**
	 * Standard forbidden error.
	 */
	public static function forbidden(): \WP_Error {
		return new \WP_Error( 'aet_forbidden', __( 'You do not have permission to do that.', 'advercio-editorial-tools' ), array( 'status' => 403 ) );
	}

	/**
	 * Standard not-found error.
	 */
	private static function not_found(): \WP_Error {
		return new \WP_Error( 'aet_not_found', __( 'Assignment not found.', 'advercio-editorial-tools' ), array( 'status' => 404 ) );
	}
}
