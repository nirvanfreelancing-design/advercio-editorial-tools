<?php
/**
 * REST API.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoints under advercio-editorial/v1.
 *
 * Every route has a permission_callback that checks a primitive capability,
 * and every handler delegates to a service method that re-checks object-level
 * permissions (assignment ownership, edit_post, self-approval rules, ...).
 * Cookie-authenticated requests are protected against CSRF by WordPress's
 * REST nonce (X-WP-Nonce).
 */
final class Rest_Api {

	public const NS = 'advercio-editorial/v1';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Permission callback factory.
	 *
	 * @param string $cap Capability.
	 * @return callable
	 */
	public static function can( string $cap ): callable {
		return static function () use ( $cap ) {
			if ( ! is_user_logged_in() ) {
				return new \WP_Error( 'rest_forbidden', __( 'You must be logged in.', 'advercio-editorial-tools' ), array( 'status' => 401 ) );
			}
			return current_user_can( $cap ) ? true : new \WP_Error( 'rest_forbidden', __( 'You do not have permission to do that.', 'advercio-editorial-tools' ), array( 'status' => 403 ) );
		};
	}

	/**
	 * Route table: [route, methods, callback, capability, args].
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$id = '(?P<id>\d+)';
		return array(
			array( '/assignments', 'GET', 'list_assignments', 'aet_view_assignments' ),
			array( '/assignments', 'POST', 'create_assignment', 'aet_create_assignments' ),
			array( "/assignments/{$id}", 'GET', 'get_assignment', 'aet_view_assignments' ),
			array( "/assignments/{$id}", 'PUT,PATCH', 'update_assignment', 'aet_view_assignments' ),
			array( "/assignments/{$id}/status", 'POST', 'assignment_status', 'aet_view_assignments' ),
			array( "/assignments/{$id}/progress", 'POST', 'assignment_progress', 'aet_view_assignments' ),
			array( "/assignments/{$id}/notes", 'GET', 'assignment_notes', 'aet_view_assignments' ),
			array( "/assignments/{$id}/notes", 'POST', 'add_assignment_note', 'aet_view_assignments' ),
			array( "/assignments/{$id}/article", 'POST', 'start_article', 'aet_view_assignments' ),
			array( "/articles/{$id}/submit", 'POST', 'submit_article', 'aet_submit_articles' ),
			array( "/articles/{$id}/reviewer", 'POST', 'assign_reviewer', 'aet_review_articles' ),
			array( "/articles/{$id}/start-review", 'POST', 'start_review', 'aet_review_articles' ),
			array( "/articles/{$id}/approve", 'POST', 'approve_article', 'aet_approve_articles' ),
			array( "/articles/{$id}/reject", 'POST', 'reject_article', 'aet_approve_articles' ),
			array( "/articles/{$id}/revisions", 'POST', 'request_revision', 'aet_review_articles' ),
			array( "/articles/{$id}/schedule", 'POST', 'schedule_article', 'aet_schedule_articles' ),
			array( "/articles/{$id}/comments", 'POST', 'add_comment', 'aet_view_dashboard' ),
			array( "/articles/{$id}/timeline", 'GET', 'article_timeline', 'aet_view_dashboard' ),
			array( "/articles/{$id}/corrections", 'GET', 'list_corrections', 'aet_view_dashboard' ),
			array( "/articles/{$id}/corrections", 'POST', 'add_correction', 'aet_manage_corrections' ),
			array( "/revisions/{$id}/respond", 'POST', 'respond_revision', 'aet_view_dashboard' ),
			array( "/revisions/{$id}/resolve", 'POST', 'resolve_revision', 'aet_review_articles' ),
			array( "/revisions/{$id}/cancel", 'POST', 'cancel_revision', 'aet_review_articles' ),
			array( '/calendar', 'GET', 'calendar', 'aet_view_calendar' ),
			array( '/calendar/move', 'POST', 'calendar_move', 'aet_view_calendar' ),
			array( '/notifications', 'GET', 'notifications', 'aet_view_dashboard' ),
			array( '/notifications/read', 'POST', 'notifications_read', 'aet_view_dashboard' ),
			array( '/reporters', 'GET', 'reporters', 'aet_view_dashboard' ),
		);
	}

	/**
	 * Register routes.
	 */
	public static function register_routes(): void {
		foreach ( self::routes() as $route ) {
			[ $path, $methods, $callback, $cap ] = $route;
			register_rest_route(
				self::NS,
				$path,
				array(
					'methods'             => $methods,
					'callback'            => array( self::class, $callback ),
					'permission_callback' => self::can( $cap ),
					'args'                => str_contains( $path, '(?P<id>' ) ? array(
						'id' => array(
							'type'              => 'integer',
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
					) : array(),
				)
			);
		}
	}

	/**
	 * Convert a service result into a REST response.
	 *
	 * @param mixed $result Result.
	 * @param mixed $data   Data on success.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function respond( $result, $data = null ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( null === $data ? array( 'ok' => true ) : $data );
	}

	/**
	 * Read a string parameter.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $key     Key.
	 */
	private static function str( \WP_REST_Request $request, string $key ): string {
		$value = $request->get_param( $key );
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Assignment shaped for JSON.
	 *
	 * @param array<string,mixed> $a Assignment.
	 * @return array<string,mixed>
	 */
	public static function assignment_to_array( array $a ): array {
		$id = (int) $a['id'];
		return array(
			'id'              => $id,
			'title'           => (string) $a['title'],
			'description'     => wp_kses_post( (string) $a['description'] ),
			'instructions'    => wp_kses_post( (string) $a['instructions'] ),
			'status'          => (string) $a['status'],
			'status_label'    => Assignments::statuses()[ $a['status'] ] ?? $a['status'],
			'priority'        => (string) $a['priority'],
			'assignee'        => array(
				'id'   => (int) $a['assignee_id'],
				'name' => $a['assignee_id'] ? Util::user_name( (int) $a['assignee_id'] ) : '',
			),
			'reporter'        => array(
				'id'   => (int) $a['reporter_id'],
				'name' => $a['reporter_id'] ? get_the_title( (int) $a['reporter_id'] ) : '',
			),
			'editor'          => array(
				'id'   => (int) $a['editor_id'],
				'name' => $a['editor_id'] ? Util::user_name( (int) $a['editor_id'] ) : '',
			),
			'category_id'     => (int) $a['category_id'],
			'post_id'         => (int) $a['post_id'],
			'deadline'        => $a['deadline'],
			'deadline_local'  => Util::utc_to_local( $a['deadline'] ),
			'word_count'      => (int) $a['word_count'],
			'reference_links' => $a['reference_links'],
			'attachments'     => array_map(
				static fn( $att ) => array(
					'id'    => (int) $att,
					'title' => get_the_title( (int) $att ),
					'url'   => (string) wp_get_attachment_url( (int) $att ),
				),
				$a['attachments']
			),
			'progress'        => (int) $a['progress'],
			'is_overdue'      => (bool) $a['is_overdue'],
			'created_at'      => $a['created_at'],
			'updated_at'      => $a['updated_at'],
			'can'             => array(
				'edit' => current_user_can( 'aet_edit_assignment', $id ),
				'work' => current_user_can( 'aet_work_assignment', $id ),
			),
		);
	}

	// ---------------------------------------------------------------------
	// Assignments.
	// ---------------------------------------------------------------------

	/**
	 * GET /assignments.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function list_assignments( \WP_REST_Request $request ) {
		$args = array(
			'status'      => $request->get_param( 'status' ) ? array_map( 'sanitize_key', (array) $request->get_param( 'status' ) ) : array(),
			'assignee_id' => absint( $request->get_param( 'assignee' ) ),
			'reporter_id' => absint( $request->get_param( 'reporter' ) ),
			'editor_id'   => absint( $request->get_param( 'editor' ) ),
			'category_id' => absint( $request->get_param( 'category' ) ),
			'overdue'     => (bool) $request->get_param( 'overdue' ),
			'search'      => sanitize_text_field( self::str( $request, 'search' ) ),
			'orderby'     => sanitize_key( self::str( $request, 'orderby' ) ),
			'per_page'    => absint( $request->get_param( 'per_page' ) ) ?: 20,
			'page'        => absint( $request->get_param( 'page' ) ) ?: 1,
		);
		if ( ! current_user_can( 'aet_view_all_assignments' ) ) {
			$args['visible_to'] = get_current_user_id();
		}
		$result   = Assignments::query( $args );
		$response = rest_ensure_response( array_map( array( self::class, 'assignment_to_array' ), $result['items'] ) );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		return $response;
	}

	/**
	 * POST /assignments.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function create_assignment( \WP_REST_Request $request ) {
		$id = Assignments::create( (array) $request->get_json_params() + (array) $request->get_body_params() );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$response = rest_ensure_response( self::assignment_to_array( (array) Assignments::get( $id ) ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * GET /assignments/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function get_assignment( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		$a  = Assignments::get( $id );
		if ( ! $a ) {
			return new \WP_Error( 'aet_not_found', __( 'Assignment not found.', 'advercio-editorial-tools' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'aet_view_assignment', $id ) ) {
			return Assignments::forbidden();
		}
		return rest_ensure_response( self::assignment_to_array( $a ) );
	}

	/**
	 * PUT /assignments/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function update_assignment( \WP_REST_Request $request ) {
		$id     = (int) $request['id'];
		$input  = (array) $request->get_json_params() + (array) $request->get_body_params();
		$result = Assignments::update( $id, array_intersect_key( $input, array_flip( array( 'title', 'description', 'instructions', 'priority', 'assignee_id', 'reporter_id', 'editor_id', 'category_id', 'deadline', 'word_count', 'reference_links', 'attachments', 'post_id' ) ) ) );
		return self::respond( $result, is_wp_error( $result ) ? null : self::assignment_to_array( (array) Assignments::get( $id ) ) );
	}

	/**
	 * POST /assignments/{id}/status.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function assignment_status( \WP_REST_Request $request ) {
		$id     = (int) $request['id'];
		$result = Assignments::change_status( $id, sanitize_key( self::str( $request, 'status' ) ), wp_kses_post( self::str( $request, 'note' ) ) );
		return self::respond( $result, is_wp_error( $result ) ? null : self::assignment_to_array( (array) Assignments::get( $id ) ) );
	}

	/**
	 * POST /assignments/{id}/progress.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function assignment_progress( \WP_REST_Request $request ) {
		$id     = (int) $request['id'];
		$result = Assignments::update_progress( $id, (int) $request->get_param( 'progress' ), wp_kses_post( self::str( $request, 'note' ) ) );
		return self::respond( $result, is_wp_error( $result ) ? null : self::assignment_to_array( (array) Assignments::get( $id ) ) );
	}

	/**
	 * GET /assignments/{id}/notes.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function assignment_notes( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! Assignments::get( $id ) ) {
			return new \WP_Error( 'aet_not_found', __( 'Assignment not found.', 'advercio-editorial-tools' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'aet_view_assignment', $id ) ) {
			return Assignments::forbidden();
		}
		return rest_ensure_response( array_map( array( Notes::class, 'to_array' ), Notes::for_object( 'assignment', $id ) ) );
	}

	/**
	 * POST /assignments/{id}/notes.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function add_assignment_note( \WP_REST_Request $request ) {
		$result = Assignments::add_note( (int) $request['id'], self::str( $request, 'content' ), sanitize_key( self::str( $request, 'visibility' ) ) );
		return self::respond( $result, is_wp_error( $result ) ? null : array( 'id' => $result ) );
	}

	/**
	 * POST /assignments/{id}/article.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function start_article( \WP_REST_Request $request ) {
		$post_id = Assignments::start_article( (int) $request['id'] );
		return self::respond(
			$post_id,
			is_wp_error( $post_id ) ? null : array(
				'post_id'  => $post_id,
				'edit_url' => Workflow::edit_url( (int) $post_id ),
			)
		);
	}

	// ---------------------------------------------------------------------
	// Workflow.
	// ---------------------------------------------------------------------

	/**
	 * State payload after a workflow action.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string,mixed>
	 */
	private static function state_payload( int $post_id ): array {
		$state = Workflow::get_state( $post_id );
		return array(
			'ok'          => true,
			'state'       => $state,
			'state_label' => Workflow::states()[ $state ] ?? $state,
			'post_status' => get_post_status( $post_id ),
		);
	}

	/**
	 * POST /articles/{id}/submit.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function submit_article( \WP_REST_Request $request ) {
		$id     = (int) $request['id'];
		$result = Workflow::submit( $id, self::str( $request, 'note' ) );
		return self::respond( $result, is_wp_error( $result ) ? null : self::state_payload( $id ) );
	}

	/**
	 * POST /articles/{id}/reviewer.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function assign_reviewer( \WP_REST_Request $request ) {
		$id     = (int) $request['id'];
		$result = Workflow::assign_reviewer( $id, absint( $request->get_param( 'reviewer_id' ) ) );
		return self::respond( $result, is_wp_error( $result ) ? null : self::state_payload( $id ) );
	}

	/**
	 * POST /articles/{id}/start-review.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function start_review( \WP_REST_Request $request ) {
		$id     = (int) $request['id'];
		$result = Workflow::start_review( $id );
		return self::respond( $result, is_wp_error( $result ) ? null : self::state_payload( $id ) );
	}

	/**
	 * POST /articles/{id}/approve.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function approve_article( \WP_REST_Request $request ) {
		$id     = (int) $request['id'];
		$result = Workflow::approve( $id, self::str( $request, 'comment' ) );
		return self::respond( $result, is_wp_error( $result ) ? null : self::state_payload( $id ) );
	}

	/**
	 * POST /articles/{id}/reject.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function reject_article( \WP_REST_Request $request ) {
		$id     = (int) $request['id'];
		$result = Workflow::reject( $id, self::str( $request, 'reason' ) );
		return self::respond( $result, is_wp_error( $result ) ? null : self::state_payload( $id ) );
	}

	/**
	 * POST /articles/{id}/revisions.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function request_revision( \WP_REST_Request $request ) {
		$id     = (int) $request['id'];
		$result = Workflow::request_revision(
			$id,
			array(
				'summary'      => self::str( $request, 'summary' ),
				'instructions' => self::str( $request, 'instructions' ),
				'deadline'     => self::str( $request, 'deadline' ),
			)
		);
		return self::respond( $result, is_wp_error( $result ) ? null : self::state_payload( $id ) + array( 'request_id' => $result ) );
	}

	/**
	 * POST /articles/{id}/schedule.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function schedule_article( \WP_REST_Request $request ) {
		$id     = (int) $request['id'];
		$result = Workflow::schedule( $id, self::str( $request, 'date' ) );
		return self::respond( $result, is_wp_error( $result ) ? null : self::state_payload( $id ) );
	}

	/**
	 * POST /articles/{id}/comments.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function add_comment( \WP_REST_Request $request ) {
		$result = Workflow::comment( (int) $request['id'], self::str( $request, 'content' ), sanitize_key( self::str( $request, 'visibility' ) ) );
		return self::respond( $result, is_wp_error( $result ) ? null : array( 'id' => $result ) );
	}

	/**
	 * GET /articles/{id}/timeline.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function article_timeline( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! get_post( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return Assignments::forbidden();
		}
		$events = Workflow::timeline( $id );
		if ( ! current_user_can( 'aet_view_activity_log' ) && ! current_user_can( 'aet_review_post', $id ) ) {
			// Contributors see the timeline of their own article but not private notes.
			$events = array_values( array_filter( $events, static fn( $e ) => empty( $e['private'] ) ) );
		}
		foreach ( $events as &$event ) {
			$event['time_local'] = Util::utc_to_local( $event['time'] );
		}
		return rest_ensure_response( $events );
	}

	/**
	 * GET /articles/{id}/corrections.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function list_corrections( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! get_post( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return Assignments::forbidden();
		}
		$out = array();
		foreach ( Corrections::for_post( $id ) as $c ) {
			$out[] = array(
				'id'          => (int) $c['id'],
				'reason'      => Corrections::reasons()[ $c['reason'] ] ?? $c['reason'],
				'description' => wp_kses( (string) $c['description'], Corrections::allowed_html() ),
				'editor'      => Util::user_name( (int) $c['editor_id'] ),
				'is_public'   => (bool) (int) $c['is_public'],
				'created'     => Util::utc_to_local( (string) $c['created_at'] ),
			);
		}
		return rest_ensure_response( $out );
	}

	/**
	 * POST /articles/{id}/corrections.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function add_correction( \WP_REST_Request $request ) {
		$result = Corrections::create(
			(int) $request['id'],
			array(
				'reason'        => self::str( $request, 'reason' ),
				'description'   => self::str( $request, 'description' ),
				'is_public'     => (bool) $request->get_param( 'is_public' ),
				'bump_modified' => (bool) $request->get_param( 'bump_modified' ),
			)
		);
		return self::respond( $result, is_wp_error( $result ) ? null : array( 'id' => $result ) );
	}

	// ---------------------------------------------------------------------
	// Revisions.
	// ---------------------------------------------------------------------

	/**
	 * POST /revisions/{id}/respond.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function respond_revision( \WP_REST_Request $request ) {
		return self::respond( Revisions::respond( (int) $request['id'], self::str( $request, 'response' ), (bool) $request->get_param( 'resubmit' ) ) );
	}

	/**
	 * POST /revisions/{id}/resolve.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function resolve_revision( \WP_REST_Request $request ) {
		return self::respond( Revisions::resolve( (int) $request['id'] ) );
	}

	/**
	 * POST /revisions/{id}/cancel.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function cancel_revision( \WP_REST_Request $request ) {
		return self::respond( Revisions::cancel( (int) $request['id'] ) );
	}

	// ---------------------------------------------------------------------
	// Calendar, notifications, reporters.
	// ---------------------------------------------------------------------

	/**
	 * GET /calendar.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function calendar( \WP_REST_Request $request ) {
		$from = self::str( $request, 'from' );
		$to   = self::str( $request, 'to' );
		if ( ! Util::valid_date( $from ) || ! Util::valid_date( $to ) ) {
			return new \WP_Error( 'aet_bad_range', __( 'Provide from and to dates (YYYY-MM-DD).', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
		}
		$types = $request->get_param( 'types' );
		return rest_ensure_response(
			array(
				'timezone' => wp_timezone_string(),
				'events'   => Calendar::events(
					$from,
					$to,
					array(
						'reporter' => absint( $request->get_param( 'reporter' ) ),
						'editor'   => absint( $request->get_param( 'editor' ) ),
						'category' => absint( $request->get_param( 'category' ) ),
						'types'    => is_array( $types ) ? array_map( 'sanitize_key', $types ) : array(),
					)
				),
			)
		);
	}

	/**
	 * POST /calendar/move.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function calendar_move( \WP_REST_Request $request ) {
		return self::respond( Calendar::move( sanitize_key( self::str( $request, 'kind' ) ), absint( $request->get_param( 'object_id' ) ), self::str( $request, 'date' ) ) );
	}

	/**
	 * GET /notifications.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function notifications( \WP_REST_Request $request ) {
		$user_id = get_current_user_id();
		$items   = Notifications::for_user( $user_id, (bool) $request->get_param( 'unread' ), absint( $request->get_param( 'per_page' ) ) ?: 20, absint( $request->get_param( 'offset' ) ) );
		return rest_ensure_response(
			array(
				'unread' => Notifications::unread_count( $user_id ),
				'items'  => array_map( array( Notifications::class, 'to_array' ), $items ),
			)
		);
	}

	/**
	 * POST /notifications/read.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function notifications_read( \WP_REST_Request $request ) {
		$ids = $request->get_param( 'all' ) ? null : Util::sanitize_ids( $request->get_param( 'ids' ) );
		Notifications::mark_read( get_current_user_id(), $ids );
		return rest_ensure_response( array( 'unread' => Notifications::unread_count( get_current_user_id() ) ) );
	}

	/**
	 * GET /reporters. Private contact details only with aet_view_private_contact.
	 */
	public static function reporters() {
		$out = array();
		foreach ( array_keys( Reporters::options() ) as $id ) {
			$profile = Reporters::profile_for_current_user( (int) $id );
			if ( ! $profile ) {
				continue;
			}
			unset( $profile['bio'] );
			if ( ! current_user_can( 'aet_view_private_contact' ) ) {
				unset( $profile['phone'] );
				if ( ! Settings::get( 'public_email', false ) ) {
					unset( $profile['email'] );
				}
			}
			$out[] = $profile;
		}
		return rest_ensure_response( $out );
	}
}
