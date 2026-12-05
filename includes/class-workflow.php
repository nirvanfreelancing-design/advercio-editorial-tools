<?php
/**
 * Editorial review workflow.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Editorial states layered on top of WordPress post statuses.
 *
 * WordPress remains the source of truth for publication: drafts are `draft`,
 * submissions are `pending`, scheduled articles are `future` and published
 * articles are `publish`. The finer editorial state (submitted, under review,
 * revision required, approved, rejected) is stored in `_aet_state` post meta,
 * because registering custom post statuses breaks the block editor and other
 * plugins that only understand core statuses.
 *
 * When "Require approval before publishing" is enabled, any attempt by a user
 * without approval rights to publish or schedule an unapproved article is
 * converted to a submission (WordPress `pending`) on the server.
 */
final class Workflow {

	public const STATE_META = '_aet_state';
	public const NONCE      = 'aet_workflow';

	/**
	 * Set while the plugin itself changes post status.
	 *
	 * @var bool
	 */
	private static bool $internal = false;

	/**
	 * Post IDs whose publish attempt was converted into a submission.
	 *
	 * @var array<int,bool>
	 */
	private static array $blocked = array();

	/**
	 * Post IDs implicitly approved by an approver publishing directly.
	 *
	 * @var array<int,bool>
	 */
	private static array $implicit = array();

	/**
	 * Editorial states.
	 *
	 * @return array<string,string>
	 */
	public static function states(): array {
		return array(
			'draft'             => __( 'Draft', 'advercio-editorial-tools' ),
			'submitted'         => __( 'Submitted', 'advercio-editorial-tools' ),
			'under_review'      => __( 'Under Review', 'advercio-editorial-tools' ),
			'revision_required' => __( 'Revision Required', 'advercio-editorial-tools' ),
			'rejected'          => __( 'Rejected', 'advercio-editorial-tools' ),
			'approved'          => __( 'Approved', 'advercio-editorial-tools' ),
			'scheduled'         => __( 'Scheduled', 'advercio-editorial-tools' ),
			'published'         => __( 'Published', 'advercio-editorial-tools' ),
		);
	}

	/**
	 * Allowed state transitions for explicit workflow actions.
	 *
	 * @return array<string,string[]>
	 */
	public static function transitions(): array {
		return array(
			'submit'           => array( 'draft', 'revision_required', 'rejected' ),
			'start_review'     => array( 'submitted' ),
			'approve'          => array( 'submitted', 'under_review' ),
			'reject'           => array( 'submitted', 'under_review' ),
			'request_revision' => array( 'submitted', 'under_review', 'approved' ),
			'schedule'         => array( 'approved', 'scheduled' ),
		);
	}

	/**
	 * Whether an action is allowed from a state.
	 *
	 * @param string $action Action.
	 * @param string $state  Current state.
	 */
	public static function allows( string $action, string $state ): bool {
		$map = self::transitions();
		return isset( $map[ $action ] ) && in_array( $state, $map[ $action ], true );
	}

	/**
	 * Map a WordPress post status to the default editorial state.
	 *
	 * @param string $status WordPress status.
	 */
	public static function state_from_status( string $status ): string {
		switch ( $status ) {
			case 'publish':
				return 'published';
			case 'future':
				return 'scheduled';
			case 'pending':
				return 'submitted';
			default:
				return 'draft';
		}
	}

	/**
	 * Reconcile stored editorial state with the WordPress status (WordPress wins
	 * for publication facts).
	 *
	 * @param string $stored Stored state ('' if none).
	 * @param string $status WordPress status.
	 */
	public static function reconcile( string $stored, string $status ): string {
		if ( 'publish' === $status ) {
			return 'published';
		}
		if ( 'future' === $status ) {
			return 'scheduled';
		}
		if ( '' === $stored || ! isset( self::states()[ $stored ] ) ) {
			return self::state_from_status( $status );
		}
		if ( 'pending' === $status && in_array( $stored, array( 'draft', 'published', 'scheduled' ), true ) ) {
			return 'submitted';
		}
		if ( in_array( $status, array( 'draft', 'auto-draft' ), true ) && in_array( $stored, array( 'submitted', 'under_review', 'published', 'scheduled' ), true ) ) {
			return 'draft';
		}
		return $stored;
	}

	/**
	 * Supported post types.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		$types = Settings::get( 'post_types', array( 'post' ) );
		return is_array( $types ) && $types ? array_values( $types ) : array( 'post' );
	}

	/**
	 * Whether a post type participates in the workflow.
	 *
	 * @param string $type Post type.
	 */
	public static function is_supported_type( string $type ): bool {
		return in_array( $type, self::post_types(), true );
	}

	/**
	 * Current editorial state of a post.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function get_state( int $post_id ): string {
		$status = (string) get_post_status( $post_id );
		$stored = (string) get_post_meta( $post_id, self::STATE_META, true );
		return self::reconcile( $stored, $status );
	}

	/**
	 * Store editorial state.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $state   State.
	 */
	public static function set_state( int $post_id, string $state ): void {
		if ( isset( self::states()[ $state ] ) ) {
			update_post_meta( $post_id, self::STATE_META, $state );
			update_post_meta( $post_id, '_aet_state_changed', Util::now() );
		}
	}

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register_meta' ) );
		add_filter( 'wp_insert_post_data', array( self::class, 'gate_publication' ), 99, 2 );
		add_action( 'wp_after_insert_post', array( self::class, 'after_insert' ), 10, 2 );
		add_action( 'transition_post_status', array( self::class, 'on_transition' ), 10, 3 );
		add_action( 'post_updated', array( self::class, 'on_post_updated' ), 10, 3 );
		add_action( 'add_meta_boxes', array( self::class, 'add_meta_box' ) );
		add_filter( 'redirect_post_location', array( self::class, 'redirect_notice' ), 10, 2 );
		add_action( 'admin_notices', array( self::class, 'blocked_notice' ) );
		add_filter( 'display_post_states', array( self::class, 'post_states' ), 10, 2 );
	}

	/**
	 * Register protected state meta.
	 */
	public static function register_meta(): void {
		foreach ( self::post_types() as $type ) {
			register_post_meta(
				$type,
				self::STATE_META,
				array(
					'type'          => 'string',
					'single'        => true,
					'show_in_rest'  => false,
					'auth_callback' => '__return_false',
				)
			);
		}
	}

	/**
	 * Run a callback while bypassing the publication gate.
	 *
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	private static function internally( callable $callback ) {
		$previous       = self::$internal;
		self::$internal = true;
		try {
			return $callback();
		} finally {
			self::$internal = $previous;
		}
	}

	/**
	 * Decide whether a status change to publish/future must be stopped.
	 *
	 * @param string $new_status   Requested status.
	 * @param string $old_status   Current status ('new' for new posts).
	 * @param string $state        Current editorial state.
	 * @param bool   $can_approve  Whether the user may approve this article.
	 * @param bool   $required     Whether approval is required.
	 * @return string 'allow' | 'block' | 'implicit'
	 */
	public static function gate_decision( string $new_status, string $old_status, string $state, bool $can_approve, bool $required ): string {
		if ( ! $required || ! in_array( $new_status, array( 'publish', 'future' ), true ) ) {
			return 'allow';
		}
		if ( in_array( $old_status, array( 'publish', 'future' ), true ) ) {
			return 'allow';
		}
		if ( in_array( $state, array( 'approved', 'scheduled', 'published' ), true ) ) {
			return 'allow';
		}
		return $can_approve ? 'implicit' : 'block';
	}

	/**
	 * Server-side publication gate (classic editor, block editor/REST, XML-RPC,
	 * Quick Edit and programmatic updates all pass through here).
	 *
	 * @param array<string,mixed> $data    Sanitized post data.
	 * @param array<string,mixed> $postarr Raw post array.
	 * @return array<string,mixed>
	 */
	public static function gate_publication( $data, $postarr ) {
		if ( self::$internal || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI && ! get_current_user_id() ) ) {
			return $data;
		}
		$type = (string) ( $data['post_type'] ?? '' );
		if ( ! self::is_supported_type( $type ) ) {
			return $data;
		}
		$post_id    = (int) ( $postarr['ID'] ?? 0 );
		$new_status = (string) ( $data['post_status'] ?? '' );
		$old_status = $post_id ? (string) get_post_status( $post_id ) : 'new';
		$state      = $post_id ? self::get_state( $post_id ) : 'draft';

		if ( $post_id ) {
			$can_approve = current_user_can( 'aet_approve_post', $post_id );
		} else {
			$can_approve = current_user_can( 'aet_approve_articles' ) && ! Settings::get( 'prevent_self_approval', false );
		}

		$decision = self::gate_decision( $new_status, $old_status, $state, $can_approve, (bool) Settings::get( 'require_review', true ) );

		if ( 'block' === $decision ) {
			$data['post_status'] = 'pending';
			if ( $post_id ) {
				self::$blocked[ $post_id ] = true;
			} else {
				self::$blocked[0] = true;
			}
		} elseif ( 'implicit' === $decision ) {
			if ( $post_id ) {
				self::$implicit[ $post_id ] = true;
			} else {
				self::$implicit[0] = true;
			}
		}
		return $data;
	}

	/**
	 * Complete blocked/implicit decisions once the post ID is known.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 */
	public static function after_insert( $post_id, $post ): void {
		$post_id = (int) $post_id;
		if ( ! $post instanceof \WP_Post || ! self::is_supported_type( $post->post_type ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$blocked  = isset( self::$blocked[ $post_id ] ) || isset( self::$blocked[0] );
		$implicit = isset( self::$implicit[ $post_id ] ) || isset( self::$implicit[0] );
		unset( self::$blocked[ $post_id ], self::$blocked[0], self::$implicit[ $post_id ], self::$implicit[0] );

		if ( $blocked ) {
			Activity_Log::log( 'publish_blocked', 'post', $post_id, array( 'reason' => 'approval_required' ) );
			if ( ! in_array( self::get_state( $post_id ), array( 'submitted', 'under_review' ), true ) || ! self::current_review( $post_id ) ) {
				self::record_submission( $post_id, '' );
			}
			set_transient( 'aet_blocked_' . get_current_user_id(), $post_id, 120 );
		}
		if ( $implicit ) {
			self::record_decision( $post_id, 'approved', __( 'Approved by publishing directly.', 'advercio-editorial-tools' ) );
			self::set_state( $post_id, self::state_from_status( $post->post_status ) );
		}
	}

	/**
	 * Keep editorial state in sync with core status transitions.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 */
	public static function on_transition( $new_status, $old_status, $post ): void {
		if ( ! $post instanceof \WP_Post || $new_status === $old_status || ! self::is_supported_type( $post->post_type ) || wp_is_post_revision( $post ) ) {
			return;
		}
		$post_id = (int) $post->ID;

		if ( 'future' === $new_status ) {
			self::set_state( $post_id, 'scheduled' );
			Activity_Log::log( 'article_scheduled', 'post', $post_id, array( 'publish_at' => $post->post_date_gmt ) );
			self::notify_contributors( $post, 'article_scheduled', __( 'Article scheduled', 'advercio-editorial-tools' ), sprintf( /* translators: 1: title, 2: date. */ __( '“%1$s” is scheduled for %2$s.', 'advercio-editorial-tools' ), get_the_title( $post ), Util::utc_to_local( $post->post_date_gmt ) ) );
			Assignments::sync_from_post( $post_id, 'scheduled' );
			return;
		}

		if ( 'publish' === $new_status ) {
			self::set_state( $post_id, 'published' );
			Activity_Log::log( 'article_published', 'post', $post_id, array( 'from' => $old_status ), 0, wp_doing_cron() ? 0 : null );
			self::notify_contributors( $post, 'article_published', __( 'Article published', 'advercio-editorial-tools' ), sprintf( /* translators: %s: title. */ __( '“%s” has been published.', 'advercio-editorial-tools' ), get_the_title( $post ) ) );
			Assignments::sync_from_post( $post_id, 'published' );
			return;
		}

		if ( in_array( $old_status, array( 'publish', 'future' ), true ) ) {
			Activity_Log::log(
				'publish' === $old_status ? 'article_unpublished' : 'article_rescheduled',
				'post',
				$post_id,
				array(
					'status' => array(
						'from' => $old_status,
						'to'   => $new_status,
					),
				)
			);
			self::set_state( $post_id, 'pending' === $new_status ? 'submitted' : 'draft' );
			return;
		}

		if ( self::$internal ) {
			return;
		}

		// Core "Submit for Review" button or a status change outside the plugin UI.
		if ( 'pending' === $new_status && in_array( self::get_stored_state( $post_id ), array( '', 'draft', 'revision_required', 'rejected' ), true ) ) {
			self::record_submission( $post_id, '' );
			return;
		}

		if ( in_array( $new_status, array( 'draft' ), true ) && 'pending' === $old_status ) {
			$review = self::current_review( $post_id );
			if ( $review ) {
				self::update_review( (int) $review['id'], array( 'status' => 'withdrawn' ) );
			}
			if ( ! in_array( self::get_stored_state( $post_id ), array( 'revision_required', 'rejected' ), true ) ) {
				self::set_state( $post_id, 'draft' );
			}
		}
	}

	/**
	 * Raw stored state meta.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function get_stored_state( int $post_id ): string {
		return (string) get_post_meta( $post_id, self::STATE_META, true );
	}

	/**
	 * Log date changes on scheduled posts.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $after   After.
	 * @param \WP_Post $before  Before.
	 */
	public static function on_post_updated( $post_id, $after, $before ): void {
		if ( ! $after instanceof \WP_Post || ! $before instanceof \WP_Post || ! self::is_supported_type( $after->post_type ) ) {
			return;
		}
		if ( 'future' === $after->post_status && 'future' === $before->post_status && $after->post_date_gmt !== $before->post_date_gmt ) {
			Activity_Log::log(
				'article_rescheduled',
				'post',
				(int) $post_id,
				array(
					'publish_at' => array(
						'from' => $before->post_date_gmt,
						'to'   => $after->post_date_gmt,
					),
				)
			);
			self::notify_contributors( $after, 'article_scheduled', __( 'Publication date changed', 'advercio-editorial-tools' ), sprintf( /* translators: 1: title, 2: date. */ __( '“%1$s” is now scheduled for %2$s.', 'advercio-editorial-tools' ), get_the_title( $after ), Util::utc_to_local( $after->post_date_gmt ) ) );
		}
	}

	// ---------------------------------------------------------------------
	// Workflow actions (all authorize the current user on the server).
	// ---------------------------------------------------------------------

	/**
	 * Submit an article for review.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $note    Optional note to reviewers.
	 * @return true|\WP_Error
	 */
	public static function submit( int $post_id, string $note = '' ) {
		$post = self::require_post( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! current_user_can( 'aet_submit_post', $post_id ) ) {
			return Assignments::forbidden();
		}
		$state = self::get_state( $post_id );
		if ( ! self::allows( 'submit', $state ) ) {
			return self::bad_state( $state );
		}
		if ( '' === trim( $post->post_title ) ) {
			return new \WP_Error( 'aet_no_title', __( 'Add a headline before submitting the article.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
		}

		self::internally(
			static function () use ( $post_id ) {
				wp_update_post(
					array(
						'ID'          => $post_id,
						'post_status' => 'pending',
					)
				);
			}
		);
		self::record_submission( $post_id, $note );
		return true;
	}

	/**
	 * Record a submission: new review round, state, assignment sync, notices.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $note    Note.
	 */
	private static function record_submission( int $post_id, string $note ): void {
		global $wpdb;
		$previous = self::current_review( $post_id );
		if ( $previous && in_array( $previous['status'], array( 'pending', 'under_review' ), true ) ) {
			self::update_review( (int) $previous['id'], array( 'status' => 'superseded' ) );
		}
		$round      = self::count_rounds( $post_id ) + 1;
		$assignment = Assignments::for_post( $post_id );
		$reviewer   = $previous && (int) $previous['reviewer_id'] > 0 ? (int) $previous['reviewer_id'] : (int) Settings::get( 'default_reviewer', 0 );
		if ( 0 === $reviewer && $assignment && $assignment['editor_id'] > 0 && get_current_user_id() !== $assignment['editor_id'] ) {
			$reviewer = $assignment['editor_id'];
		}
		if ( $reviewer > 0 && ! user_can( $reviewer, 'aet_review_articles' ) ) {
			$reviewer = 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			Installer::table( 'reviews' ),
			array(
				'post_id'       => $post_id,
				'assignment_id' => $assignment ? (int) $assignment['id'] : 0,
				'round'         => $round,
				'submitted_by'  => get_current_user_id(),
				'submitted_at'  => Util::now(),
				'reviewer_id'   => $reviewer,
				'status'        => 'pending',
			)
		);

		self::set_state( $post_id, 'submitted' );
		Revisions::mark_resubmitted( $post_id, $note );

		if ( '' !== trim( $note ) ) {
			Notes::add( 'post', $post_id, $note, 'submission', 'shared' );
		}

		Activity_Log::log( 'article_submitted', 'post', $post_id, array( 'round' => $round ) );
		Assignments::sync_from_post( $post_id, 'submitted' );

		$recipients = $reviewer > 0 ? array( $reviewer ) : self::reviewer_ids();
		Notifications::notify(
			$recipients,
			'article_submitted',
			/* translators: %s: article title. */
			sprintf( __( 'Article submitted for review: %s', 'advercio-editorial-tools' ), get_the_title( $post_id ) ),
			sprintf(
				/* translators: 1: author, 2: round. */
				__( 'Submitted by %1$s (review round %2$d).', 'advercio-editorial-tools' ),
				Util::user_name( get_current_user_id() ),
				$round
			) . ( '' !== trim( $note ) ? "\n\n" . wp_strip_all_tags( $note ) : '' ),
			'post',
			$post_id,
			'submitted:' . $post_id . ':' . $round
		);

		if ( $reviewer > 0 && Settings::get( 'auto_under_review', true ) && get_current_user_id() === $reviewer ) {
			self::mark_under_review( $post_id, $reviewer );
		}

		do_action( 'aet_article_submitted', $post_id, $round );
	}

	/**
	 * Assign the reviewing editor.
	 *
	 * @param int $post_id     Post ID.
	 * @param int $reviewer_id Reviewer user ID.
	 * @return true|\WP_Error
	 */
	public static function assign_reviewer( int $post_id, int $reviewer_id ) {
		$post = self::require_post( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! current_user_can( 'aet_review_post', $post_id ) ) {
			return Assignments::forbidden();
		}
		if ( $reviewer_id <= 0 || ! user_can( $reviewer_id, 'aet_review_articles' ) ) {
			return new \WP_Error( 'aet_bad_reviewer', __( 'The selected user cannot review articles.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
		}
		$state = self::get_state( $post_id );
		if ( ! in_array( $state, array( 'submitted', 'under_review' ), true ) ) {
			return self::bad_state( $state );
		}
		$review = self::current_review( $post_id );
		if ( ! $review ) {
			return new \WP_Error( 'aet_no_review', __( 'There is no open review for this article.', 'advercio-editorial-tools' ), array( 'status' => 409 ) );
		}
		self::update_review( (int) $review['id'], array( 'reviewer_id' => $reviewer_id ) );
		Activity_Log::log( 'reviewer_assigned', 'post', $post_id, array( 'reviewer' => Util::user_name( $reviewer_id ) ) );
		Notifications::notify(
			array( $reviewer_id ),
			'review_assigned',
			/* translators: %s: article title. */
			sprintf( __( 'Review assigned to you: %s', 'advercio-editorial-tools' ), get_the_title( $post_id ) ),
			/* translators: %s: user. */
			sprintf( __( 'Assigned by %s.', 'advercio-editorial-tools' ), Util::user_name( get_current_user_id() ) ),
			'post',
			$post_id,
			'reviewer:' . $post_id . ':' . $reviewer_id . ':' . $review['id']
		);
		if ( 'submitted' === $state && Settings::get( 'auto_under_review', true ) ) {
			self::mark_under_review( $post_id, $reviewer_id );
		}
		return true;
	}

	/**
	 * Start reviewing (claims the review if unassigned).
	 *
	 * @param int $post_id Post ID.
	 * @return true|\WP_Error
	 */
	public static function start_review( int $post_id ) {
		$post = self::require_post( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! current_user_can( 'aet_review_post', $post_id ) ) {
			return Assignments::forbidden();
		}
		$state = self::get_state( $post_id );
		if ( ! self::allows( 'start_review', $state ) ) {
			return self::bad_state( $state );
		}
		self::mark_under_review( $post_id, get_current_user_id() );
		return true;
	}

	/**
	 * Internal: move to under_review.
	 *
	 * @param int $post_id     Post ID.
	 * @param int $reviewer_id Reviewer.
	 */
	private static function mark_under_review( int $post_id, int $reviewer_id ): void {
		$review = self::current_review( $post_id );
		if ( $review ) {
			$fields = array(
				'status'            => 'under_review',
				'review_started_at' => Util::now(),
			);
			if ( 0 === (int) $review['reviewer_id'] ) {
				$fields['reviewer_id'] = $reviewer_id;
			}
			self::update_review( (int) $review['id'], $fields );
		}
		self::set_state( $post_id, 'under_review' );
		Activity_Log::log( 'review_started', 'post', $post_id, array( 'reviewer' => Util::user_name( $reviewer_id ) ) );
		Assignments::sync_from_post( $post_id, 'under_review' );
	}

	/**
	 * Approve an article.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $comment Optional comment.
	 * @return true|\WP_Error
	 */
	public static function approve( int $post_id, string $comment = '' ) {
		$post = self::require_post( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! current_user_can( 'aet_approve_post', $post_id ) ) {
			return Assignments::forbidden();
		}
		$state = self::get_state( $post_id );
		if ( ! self::allows( 'approve', $state ) ) {
			return self::bad_state( $state );
		}
		self::record_decision( $post_id, 'approved', $comment );
		self::set_state( $post_id, 'approved' );
		Revisions::resolve_open( $post_id );
		Assignments::sync_from_post( $post_id, 'approved' );
		self::notify_contributors(
			$post,
			'article_approved',
			/* translators: %s: article title. */
			sprintf( __( 'Article approved: %s', 'advercio-editorial-tools' ), get_the_title( $post ) ),
			/* translators: %s: editor name. */
			sprintf( __( 'Approved by %s.', 'advercio-editorial-tools' ), Util::user_name( get_current_user_id() ) ) . ( '' !== trim( $comment ) ? "\n\n" . wp_strip_all_tags( $comment ) : '' )
		);
		do_action( 'aet_article_approved', $post_id );
		return true;
	}

	/**
	 * Reject a submission (returns it to draft).
	 *
	 * @param int    $post_id Post ID.
	 * @param string $reason  Reason.
	 * @return true|\WP_Error
	 */
	public static function reject( int $post_id, string $reason ) {
		$post = self::require_post( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! current_user_can( 'aet_approve_post', $post_id ) ) {
			return Assignments::forbidden();
		}
		$state = self::get_state( $post_id );
		if ( ! self::allows( 'reject', $state ) ) {
			return self::bad_state( $state );
		}
		if ( Settings::get( 'require_rejection_reason', true ) && '' === trim( wp_strip_all_tags( $reason ) ) ) {
			return new \WP_Error( 'aet_reason_required', __( 'Please give a reason for the rejection.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
		}
		self::record_decision( $post_id, 'rejected', $reason );
		self::internally(
			static function () use ( $post_id ) {
				wp_update_post(
					array(
						'ID'          => $post_id,
						'post_status' => 'draft',
					)
				);
			}
		);
		self::set_state( $post_id, 'rejected' );
		$assignment = Assignments::for_post( $post_id );
		if ( $assignment && ! in_array( $assignment['status'], array( 'completed', 'cancelled' ), true ) ) {
			Assignments::set_status( (int) $assignment['id'], 'in_progress' );
		}
		self::notify_contributors(
			$post,
			'article_rejected',
			/* translators: %s: article title. */
			sprintf( __( 'Submission not accepted: %s', 'advercio-editorial-tools' ), get_the_title( $post ) ),
			wp_strip_all_tags( $reason )
		);
		return true;
	}

	/**
	 * Request revisions.
	 *
	 * @param int                 $post_id Post ID.
	 * @param array<string,mixed> $input   summary, instructions, deadline (local).
	 * @return int|\WP_Error Revision request ID.
	 */
	public static function request_revision( int $post_id, array $input ) {
		$post = self::require_post( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! current_user_can( 'aet_review_post', $post_id ) ) {
			return Assignments::forbidden();
		}
		$state = self::get_state( $post_id );
		if ( ! self::allows( 'request_revision', $state ) ) {
			return self::bad_state( $state );
		}
		$review     = self::current_review( $post_id );
		$request_id = Revisions::create( $post_id, $input, $review ? (int) $review['id'] : 0 );
		if ( is_wp_error( $request_id ) ) {
			return $request_id;
		}
		if ( $review ) {
			self::record_decision( $post_id, 'revision_requested', (string) ( $input['summary'] ?? '' ) );
		}
		if ( Settings::get( 'revision_to_draft', true ) && 'pending' === get_post_status( $post_id ) ) {
			self::internally(
				static function () use ( $post_id ) {
					wp_update_post(
						array(
							'ID'          => $post_id,
							'post_status' => 'draft',
						)
					);
				}
			);
		}
		self::set_state( $post_id, 'revision_required' );
		Assignments::sync_from_post( $post_id, 'revision_required' );
		return $request_id;
	}

	/**
	 * Schedule an approved article (uses WordPress scheduled publishing).
	 *
	 * @param int    $post_id Post ID.
	 * @param string $local   Local datetime (site timezone).
	 * @return true|\WP_Error
	 */
	public static function schedule( int $post_id, string $local ) {
		$post = self::require_post( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! current_user_can( 'aet_schedule_post', $post_id ) ) {
			return Assignments::forbidden();
		}
		$state = self::get_state( $post_id );
		if ( Settings::get( 'require_review', true ) && ! self::allows( 'schedule', $state ) ) {
			return self::bad_state( $state );
		}
		if ( 'publish' === $post->post_status ) {
			return new \WP_Error( 'aet_already_published', __( 'This article is already published.', 'advercio-editorial-tools' ), array( 'status' => 409 ) );
		}
		$utc = Util::local_to_utc( $local );
		if ( null === $utc ) {
			return new \WP_Error( 'aet_bad_date', __( 'Choose a valid publication date.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
		}
		if ( strtotime( $utc . ' UTC' ) <= time() ) {
			return new \WP_Error( 'aet_past_date', __( 'Scheduled publication must be in the future.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
		}
		$result = self::internally(
			static function () use ( $post_id, $utc ) {
				return wp_update_post(
					array(
						'ID'            => $post_id,
						'post_status'   => 'future',
						'post_date'     => get_date_from_gmt( $utc ),
						'post_date_gmt' => $utc,
						'edit_date'     => true,
					),
					true
				);
			}
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return true;
	}

	/**
	 * Add a review comment.
	 *
	 * @param int    $post_id    Post ID.
	 * @param string $content    Content.
	 * @param string $visibility shared|private.
	 * @return int|\WP_Error Note ID.
	 */
	public static function comment( int $post_id, string $content, string $visibility = 'shared' ) {
		$post = self::require_post( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$is_reviewer = current_user_can( 'aet_review_post', $post_id );
		if ( ! $is_reviewer && ! current_user_can( 'aet_submit_post', $post_id ) ) {
			return Assignments::forbidden();
		}
		$visibility = 'private' === $visibility ? 'private' : 'shared';
		if ( 'private' === $visibility && ! current_user_can( 'aet_view_private_notes' ) ) {
			return Assignments::forbidden();
		}
		if ( '' === trim( wp_strip_all_tags( $content ) ) ) {
			return new \WP_Error( 'aet_empty_note', __( 'The comment is empty.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
		}
		$id = Notes::add( 'post', $post_id, $content, $is_reviewer ? 'review' : 'comment', $visibility );
		Activity_Log::log( 'review_comment', 'post', $post_id, array( 'visibility' => $visibility ) );
		if ( 'shared' === $visibility ) {
			$review     = self::current_review( $post_id );
			$recipients = array( (int) $post->post_author );
			if ( $review ) {
				$recipients[] = (int) $review['reviewer_id'];
			}
			Notifications::notify(
				$recipients,
				'review_comment',
				/* translators: %s: article title. */
				sprintf( __( 'New editorial comment: %s', 'advercio-editorial-tools' ), get_the_title( $post ) ),
				wp_strip_all_tags( $content ),
				'post',
				$post_id
			);
		}
		return $id;
	}

	// ---------------------------------------------------------------------
	// Reviews storage.
	// ---------------------------------------------------------------------

	/**
	 * Store a decision on the current review (or a standalone record).
	 *
	 * @param int    $post_id Post ID.
	 * @param string $status  approved|rejected|revision_requested.
	 * @param string $comment Comment.
	 */
	private static function record_decision( int $post_id, string $status, string $comment ): void {
		global $wpdb;
		$review = self::current_review( $post_id );
		$fields = array(
			'status'      => $status,
			'decision_by' => get_current_user_id(),
			'decided_at'  => Util::now(),
			'comment'     => wp_kses_post( $comment ),
		);
		if ( $review ) {
			if ( 0 === (int) $review['reviewer_id'] ) {
				$fields['reviewer_id'] = get_current_user_id();
			}
			self::update_review( (int) $review['id'], $fields );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				Installer::table( 'reviews' ),
				array_merge(
					$fields,
					array(
						'post_id'      => $post_id,
						'round'        => self::count_rounds( $post_id ) + 1,
						'submitted_by' => (int) get_post_field( 'post_author', $post_id ),
						'submitted_at' => Util::now(),
						'reviewer_id'  => get_current_user_id(),
					)
				)
			);
		}
		$action = array(
			'approved'           => 'article_approved',
			'rejected'           => 'article_rejected',
			'revision_requested' => 'revision_requested',
		)[ $status ] ?? 'review_comment';
		if ( 'revision_requested' !== $status ) {
			$trimmed = trim( $comment );
			$details = '' === $trimmed ? array() : array( 'comment' => wp_strip_all_tags( $trimmed ) );
			Activity_Log::log( $action, 'post', $post_id, $details );
		}
	}

	/**
	 * Update a review row.
	 *
	 * @param int                 $id     Review ID.
	 * @param array<string,mixed> $fields Fields.
	 */
	private static function update_review( int $id, array $fields ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( Installer::table( 'reviews' ), $fields, array( 'id' => $id ) );
	}

	/**
	 * Open (pending/under review) review for a post, or the latest review.
	 *
	 * @param int  $post_id   Post ID.
	 * @param bool $open_only Only open reviews.
	 * @return array<string,mixed>|null
	 */
	public static function current_review( int $post_id, bool $open_only = true ): ?array {
		global $wpdb;
		$table = Installer::table( 'reviews' );
		$sql   = "SELECT * FROM {$table} WHERE post_id = %d";
		if ( $open_only ) {
			$sql .= " AND status IN ('pending','under_review')";
		}
		$sql .= ' ORDER BY id DESC LIMIT 1';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $post_id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Number of review rounds for a post.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function count_rounds( int $post_id ): int {
		global $wpdb;
		$table = Installer::table( 'reviews' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(round) FROM {$table} WHERE post_id = %d", $post_id ) );
	}

	/**
	 * Review history for a post (newest first).
	 *
	 * @param int $post_id Post ID.
	 * @return array<int,array<string,mixed>>
	 */
	public static function reviews( int $post_id ): array {
		global $wpdb;
		$table = Installer::table( 'reviews' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE post_id = %d ORDER BY id DESC", $post_id ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Review queue.
	 *
	 * @param array<string,mixed> $args reviewer_id, states, per_page, page.
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public static function queue( array $args = array() ): array {
		$states = $args['states'] ?? array( 'submitted', 'under_review' );
		$query  = array(
			'post_type'      => self::post_types(),
			'post_status'    => array( 'pending', 'draft', 'future' ),
			'posts_per_page' => max( 1, min( 200, (int) ( $args['per_page'] ?? 20 ) ) ),
			'paged'          => max( 1, (int) ( $args['page'] ?? 1 ) ),
			'orderby'        => 'modified',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => self::STATE_META,
					'value'   => (array) $states,
					'compare' => 'IN',
				),
			),
		);
		if ( ! empty( $args['author'] ) ) {
			$query['author'] = (int) $args['author'];
		}
		if ( ! empty( $args['category'] ) ) {
			$query['cat'] = (int) $args['category'];
		}
		$q     = new \WP_Query( $query );
		$items = array();
		foreach ( $q->posts as $post ) {
			$review = self::current_review( (int) $post->ID, false );
			if ( ! empty( $args['reviewer_id'] ) && ( ! $review || (int) $review['reviewer_id'] !== (int) $args['reviewer_id'] ) ) {
				continue;
			}
			$items[] = array(
				'post'   => $post,
				'state'  => self::get_state( (int) $post->ID ),
				'review' => $review,
			);
		}
		return array(
			'items' => $items,
			'total' => (int) $q->found_posts,
		);
	}

	/**
	 * Combined editorial timeline for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int,array<string,mixed>>
	 */
	public static function timeline( int $post_id ): array {
		$events = array();
		$log    = Activity_Log::query(
			array(
				'post_id'  => $post_id,
				'per_page' => 200,
			)
		);
		foreach ( $log['items'] as $row ) {
			$events[] = array(
				'time'    => (string) $row['created_at'],
				'user'    => Util::user_name( (int) $row['user_id'] ),
				'label'   => Activity_Log::actions()[ $row['action'] ] ?? $row['action'],
				'action'  => (string) $row['action'],
				'details' => Activity_Log::details( $row['details'] ),
				'kind'    => 'activity',
			);
		}
		foreach ( Notes::for_object( 'post', $post_id ) as $note ) {
			$events[] = array(
				'time'    => (string) $note['created_at'],
				'user'    => Util::user_name( (int) $note['user_id'] ),
				'label'   => 'private' === $note['visibility'] ? __( 'Private editorial note', 'advercio-editorial-tools' ) : __( 'Comment', 'advercio-editorial-tools' ),
				'action'  => 'note',
				'content' => wp_kses_post( (string) $note['content'] ),
				'private' => 'private' === $note['visibility'],
				'kind'    => 'note',
			);
		}
		usort( $events, static fn( $a, $b ) => strcmp( $b['time'], $a['time'] ) );
		return $events;
	}

	// ---------------------------------------------------------------------
	// Helpers.
	// ---------------------------------------------------------------------

	/**
	 * Users who can review (for submission notices), capped at 50.
	 *
	 * @return int[]
	 */
	public static function reviewer_ids(): array {
		$users = get_users(
			array(
				'capability' => 'aet_review_articles',
				'fields'     => 'ID',
				'number'     => 50,
			)
		);
		return array_map( 'intval', $users );
	}

	/**
	 * Users who can approve (for reviewer selection).
	 *
	 * @return array<int,string>
	 */
	public static function reviewer_options(): array {
		$users = get_users(
			array(
				'capability' => 'aet_review_articles',
				'fields'     => array( 'ID', 'display_name' ),
				'orderby'    => 'display_name',
				'number'     => 200,
			)
		);
		$out   = array();
		foreach ( $users as $u ) {
			$out[ (int) $u->ID ] = $u->display_name;
		}
		return $out;
	}

	/**
	 * Notify author, credited reporter's user and assignment assignee.
	 *
	 * @param \WP_Post $post    Post.
	 * @param string   $event   Event.
	 * @param string   $title   Title.
	 * @param string   $message Message.
	 */
	private static function notify_contributors( \WP_Post $post, string $event, string $title, string $message ): void {
		$ids         = array( (int) $post->post_author );
		$reporter_id = Reporters::article_reporter( (int) $post->ID );
		if ( $reporter_id ) {
			$ids[] = Reporters::linked_user( $reporter_id );
		}
		$assignment = Assignments::for_post( (int) $post->ID );
		if ( $assignment ) {
			$ids[] = (int) $assignment['assignee_id'];
			$ids[] = (int) $assignment['editor_id'];
		}
		Notifications::notify( $ids, $event, $title, $message, 'post', (int) $post->ID, $event . ':' . $post->ID . ':' . md5( $title . $message ) );
	}

	/**
	 * Load and validate a supported post.
	 *
	 * @param int $post_id Post ID.
	 * @return \WP_Post|\WP_Error
	 */
	private static function require_post( int $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || ! self::is_supported_type( $post->post_type ) ) {
			return new \WP_Error( 'aet_not_found', __( 'Article not found.', 'advercio-editorial-tools' ), array( 'status' => 404 ) );
		}
		return $post;
	}

	/**
	 * Invalid state error.
	 *
	 * @param string $state State.
	 */
	private static function bad_state( string $state ): \WP_Error {
		return new \WP_Error(
			'aet_invalid_state',
			/* translators: %s: editorial state. */
			sprintf( __( 'This action is not available while the article is “%s”.', 'advercio-editorial-tools' ), self::states()[ $state ] ?? $state ),
			array( 'status' => 409 )
		);
	}

	/**
	 * Editor meta box.
	 */
	public static function add_meta_box(): void {
		foreach ( self::post_types() as $type ) {
			add_meta_box( 'aet-workflow', __( 'Editorial Workflow', 'advercio-editorial-tools' ), array( self::class, 'render_meta_box' ), $type, 'side', 'high' );
		}
	}

	/**
	 * Render the workflow meta box (actions run through the REST API).
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function render_meta_box( \WP_Post $post ): void {
		$post_id    = (int) $post->ID;
		$state      = self::get_state( $post_id );
		$review     = self::current_review( $post_id, false );
		$assignment = Assignments::for_post( $post_id );
		$revisions  = Revisions::for_post( $post_id );
		$reviewers  = current_user_can( 'aet_review_post', $post_id ) ? self::reviewer_options() : array();
		include AET_PLUGIN_DIR . 'admin/views/workflow-meta-box.php';
	}

	/**
	 * Carry a "submitted instead of published" flag through the redirect.
	 *
	 * @param string $location URL.
	 * @param int    $post_id  Post ID.
	 */
	public static function redirect_notice( $location, $post_id ) {
		if ( (int) get_transient( 'aet_blocked_' . get_current_user_id() ) === (int) $post_id ) {
			delete_transient( 'aet_blocked_' . get_current_user_id() );
			$location = add_query_arg( 'aet_blocked', 1, $location );
		}
		return $location;
	}

	/**
	 * Admin notice after a blocked publish.
	 */
	public static function blocked_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag.
		if ( empty( $_GET['aet_blocked'] ) ) {
			return;
		}
		echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'This article needs editorial approval before it can be published or scheduled. It has been submitted for review instead.', 'advercio-editorial-tools' ) . '</p></div>';
	}

	/**
	 * Show editorial state in post lists.
	 *
	 * @param array<string,string> $states States.
	 * @param \WP_Post             $post   Post.
	 * @return array<string,string>
	 */
	public static function post_states( $states, $post ) {
		if ( $post instanceof \WP_Post && self::is_supported_type( $post->post_type ) ) {
			$state = self::get_state( (int) $post->ID );
			if ( in_array( $state, array( 'under_review', 'revision_required', 'approved', 'rejected' ), true ) ) {
				$states['aet_state'] = self::states()[ $state ];
			}
		}
		return $states;
	}

	/**
	 * Admin URL of the post editor.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function edit_url( int $post_id ): string {
		return (string) get_edit_post_link( $post_id, 'raw' );
	}
}
