<?php
/**
 * Admin menu, assets, notices and form handlers.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Admin integration. Forms post to admin-post.php; every handler verifies a
 * nonce and then calls a service method that performs authorization.
 */
final class Admin {

	public const MENU_SLUG = 'aet-dashboard';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_menu', array( self::class, 'order_submenu' ), 999 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'admin_body_class', array( self::class, 'body_class' ) );
		add_action( 'admin_notices', array( self::class, 'flash_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PLUGIN_FILE ), array( self::class, 'action_links' ) );

		foreach ( array( 'aet_assignment_save', 'aet_assignment_status', 'aet_assignment_note', 'aet_assignment_progress', 'aet_assignment_article', 'aet_workflow_action', 'aet_revision_action', 'aet_notifications_read', 'aet_correction_save' ) as $action ) {
			add_action( 'admin_post_' . $action, array( self::class, 'handle_' . substr( $action, 4 ) ) );
		}
	}

	/**
	 * Admin pages: slug => [title, capability, renderer].
	 *
	 * @return array<string,array{0:string,1:string,2:callable}>
	 */
	public static function pages(): array {
		return array(
			self::MENU_SLUG     => array( __( 'Dashboard', 'advercio-editorial-tools' ), 'aet_view_dashboard', array( Dashboard::class, 'render' ) ),
			'aet-assignments'   => array( __( 'Assignments', 'advercio-editorial-tools' ), 'aet_view_assignments', array( self::class, 'render_assignments' ) ),
			'aet-reviews'       => array( __( 'Review Queue', 'advercio-editorial-tools' ), 'aet_review_articles', array( self::class, 'render_reviews' ) ),
			'aet-revisions'     => array( __( 'Revisions', 'advercio-editorial-tools' ), 'aet_submit_articles', array( self::class, 'render_revisions' ) ),
			'aet-calendar'      => array( __( 'Calendar', 'advercio-editorial-tools' ), 'aet_view_calendar', array( self::class, 'render_calendar' ) ),
			'aet-corrections'   => array( __( 'Corrections', 'advercio-editorial-tools' ), 'aet_manage_corrections', array( self::class, 'render_corrections' ) ),
			'aet-reports'       => array( __( 'Reports', 'advercio-editorial-tools' ), 'aet_view_reports', array( self::class, 'render_reports' ) ),
			'aet-activity'      => array( __( 'Activity Log', 'advercio-editorial-tools' ), 'aet_view_activity_log', array( self::class, 'render_activity' ) ),
			'aet-notifications' => array( __( 'Notifications', 'advercio-editorial-tools' ), 'aet_view_dashboard', array( self::class, 'render_notifications' ) ),
			Settings::PAGE      => array( __( 'Settings', 'advercio-editorial-tools' ), 'aet_manage_settings', array( self::class, 'render_settings' ) ),
		);
	}

	/**
	 * Register menu pages.
	 */
	public static function menu(): void {
		$unread = Notifications::unread_count( get_current_user_id() );
		$badge  = $unread > 0 ? ' <span class="awaiting-mod count-' . (int) $unread . '"><span class="pending-count">' . (int) $unread . '</span></span>' : '';

		add_menu_page(
			__( 'Editorial', 'advercio-editorial-tools' ),
			__( 'Editorial', 'advercio-editorial-tools' ) . $badge,
			'aet_view_dashboard',
			self::MENU_SLUG,
			array( Dashboard::class, 'render' ),
			'dashicons-media-document',
			4
		);
		foreach ( self::pages() as $slug => $page ) {
			$hook = add_submenu_page( self::MENU_SLUG, $page[0], $page[0], $page[1], $slug, $page[2] );
			if ( 'aet-assignments' === $slug && $hook ) {
				add_action( 'load-' . $hook, array( self::class, 'guard_assignment_screen' ) );
			}
		}
	}

	/**
	 * Keep "Dashboard" first in the Editorial submenu; WordPress adds the
	 * Reporters post-type screen ahead of our pages, so move it to the end.
	 */
	public static function order_submenu(): void {
		global $submenu;
		if ( empty( $submenu[ self::MENU_SLUG ] ) || ! is_array( $submenu[ self::MENU_SLUG ] ) ) {
			return;
		}
		$items = $submenu[ self::MENU_SLUG ];
		$first = array();
		$last  = array();
		foreach ( $items as $item ) {
			if ( isset( $item[2] ) && str_starts_with( (string) $item[2], 'edit.php?post_type=' . Reporters::POST_TYPE ) ) {
				$last[] = $item;
			} else {
				$first[] = $item;
			}
		}
		$submenu[ self::MENU_SLUG ] = array_merge( $first, $last ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reordering our own submenu only.
	}

	/**
	 * Per-assignment access checks before any output, so a refused request
	 * gets a real 403 response instead of an error inside a 200 page.
	 */
	public static function guard_assignment_screen(): void {
		$action = Util::query_key( 'action' );
		$id     = Util::query_int( 'id' );
		$denied = '';

		if ( 'new' === $action && ! current_user_can( 'aet_create_assignments' ) ) {
			$denied = __( 'You cannot create assignments.', 'advercio-editorial-tools' );
		} elseif ( in_array( $action, array( 'edit', 'view' ), true ) && $id ) {
			$cap = 'edit' === $action ? 'aet_edit_assignment' : 'aet_view_assignment';
			if ( ! Assignments::get( $id ) ) {
				wp_die( esc_html__( 'Assignment not found.', 'advercio-editorial-tools' ), '', array( 'response' => 404 ) );
			}
			if ( ! current_user_can( $cap, $id ) ) {
				$denied = 'edit' === $action ? __( 'You cannot edit this assignment.', 'advercio-editorial-tools' ) : __( 'You cannot view this assignment.', 'advercio-editorial-tools' );
			}
		}

		if ( '' !== $denied ) {
			wp_die( esc_html( $denied ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Whether the current screen belongs to the plugin.
	 */
	public static function is_plugin_screen(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Screen detection only.
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return isset( self::pages()[ $page ] ) || ( $screen && Reporters::POST_TYPE === $screen->post_type );
	}

	/**
	 * Body class for scoping CSS.
	 *
	 * @param string $classes Classes.
	 */
	public static function body_class( $classes ) {
		return self::is_plugin_screen() ? $classes . ' aet-screen' : $classes;
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ): void {
		$screen     = get_current_screen();
		$is_editor  = $screen && 'post' === $screen->base && Workflow::is_supported_type( (string) $screen->post_type );
		$is_profile = $screen && Reporters::POST_TYPE === $screen->post_type;
		if ( ! self::is_plugin_screen() && ! $is_editor ) {
			return;
		}
		wp_enqueue_style( 'aet-admin', AET_PLUGIN_URL . 'admin/css/admin.css', array(), VERSION );
		wp_enqueue_script( 'aet-admin', AET_PLUGIN_URL . 'admin/js/admin.js', array( 'wp-api-fetch', 'wp-i18n' ), VERSION, true );
		wp_localize_script(
			'aet-admin',
			'aetAdmin',
			array(
				'restNamespace' => Rest_Api::NS,
				'timezone'      => wp_timezone_string(),
				'today'         => wp_date( 'Y-m-d' ),
				'startOfWeek'   => (int) get_option( 'start_of_week', 1 ),
				'calendarView'  => (string) Settings::get( 'calendar_view', 'month' ),
				'canDrag'       => (bool) Settings::get( 'calendar_drag', true ),
				'newAssignment' => current_user_can( 'aet_create_assignments' ) ? admin_url( 'admin.php?page=aet-assignments&action=new' ) : '',
				'i18n'          => array(
					'confirm'   => __( 'Are you sure?', 'advercio-editorial-tools' ),
					'error'     => __( 'Something went wrong. Please try again.', 'advercio-editorial-tools' ),
					'saved'     => __( 'Saved.', 'advercio-editorial-tools' ),
					'noEvents'  => __( 'Nothing scheduled in this period.', 'advercio-editorial-tools' ),
					'moved'     => __( 'Rescheduled.', 'advercio-editorial-tools' ),
					'today'     => __( 'Today', 'advercio-editorial-tools' ),
					'loading'   => __( 'Loading…', 'advercio-editorial-tools' ),
					'newHere'   => __( 'New assignment due this day', 'advercio-editorial-tools' ),
					'reasonReq' => __( 'Please give a reason.', 'advercio-editorial-tools' ),
					'instrReq'  => __( 'Describe the changes that are needed.', 'advercio-editorial-tools' ),
					'reload'    => __( 'Updated. Reloading…', 'advercio-editorial-tools' ),
				),
			)
		);
		if ( $is_profile || ( isset( $_GET['page'] ) && 'aet-assignments' === sanitize_key( wp_unslash( $_GET['page'] ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_enqueue_media();
		}
		unset( $hook );
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		if ( current_user_can( 'aet_manage_settings' ) ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . Settings::PAGE ) ) . '">' . esc_html__( 'Settings', 'advercio-editorial-tools' ) . '</a>' );
		}
		return $links;
	}

	// ---------------------------------------------------------------------
	// Flash notices and redirects.
	// ---------------------------------------------------------------------

	/**
	 * Store a one-time notice for the current user.
	 *
	 * @param string $message Message.
	 * @param string $type    success|error|warning.
	 */
	public static function flash( string $message, string $type = 'success' ): void {
		set_transient(
			'aet_notice_' . get_current_user_id(),
			array(
				'message' => $message,
				'type'    => $type,
			),
			60
		);
	}

	/**
	 * Display a flash notice.
	 */
	public static function flash_notice(): void {
		$key    = 'aet_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) ) {
			return;
		}
		delete_transient( $key );
		$type = in_array( $notice['type'] ?? '', array( 'success', 'error', 'warning', 'info' ), true ) ? $notice['type'] : 'info';
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $type ), esc_html( (string) $notice['message'] ) );
	}

	/**
	 * Redirect back after a form action, flashing the result.
	 *
	 * @param mixed  $result   Service result.
	 * @param string $success  Success message.
	 * @param string $fallback Fallback URL.
	 */
	private static function finish( $result, string $success, string $fallback ): void {
		if ( is_wp_error( $result ) ) {
			self::flash( $result->get_error_message(), 'error' );
		} else {
			self::flash( $success );
		}
		$target = isset( $_POST['_aet_return'] ) ? esc_url_raw( wp_unslash( $_POST['_aet_return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by caller.
		wp_safe_redirect( '' !== $target ? $target : $fallback );
		exit;
	}

	/**
	 * Read a POST string (caller verified nonce).
	 *
	 * @param string $key  Key.
	 * @param bool   $html Allow post HTML.
	 */
	private static function post_str( string $key, bool $html = false ): string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
			return '';
		}
		$value = (string) wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.
		// phpcs:enable
		return $html ? wp_kses_post( $value ) : sanitize_textarea_field( $value );
	}

	/**
	 * Read a POST int (caller verified nonce).
	 *
	 * @param string $key Key.
	 */
	private static function post_int( string $key ): int {
		return isset( $_POST[ $key ] ) ? absint( $_POST[ $key ] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	// ---------------------------------------------------------------------
	// Form handlers.
	// ---------------------------------------------------------------------

	/**
	 * Create or update an assignment.
	 */
	public static function handle_assignment_save(): void {
		check_admin_referer( 'aet_assignment_save' );
		$id    = self::post_int( 'id' );
		$input = array(
			'title'           => self::post_str( 'title' ),
			'description'     => self::post_str( 'description', true ),
			'instructions'    => self::post_str( 'instructions', true ),
			'priority'        => self::post_str( 'priority' ),
			'assignee_id'     => self::post_int( 'assignee_id' ),
			'reporter_id'     => self::post_int( 'reporter_id' ),
			'editor_id'       => self::post_int( 'editor_id' ),
			'category_id'     => self::post_int( 'category_id' ),
			'deadline'        => self::post_str( 'deadline' ),
			'word_count'      => self::post_int( 'word_count' ),
			'reference_links' => self::post_str( 'reference_links' ),
			'attachments'     => self::post_str( 'attachments' ),
			'post_id'         => self::post_int( 'post_id' ),
		);
		if ( $id > 0 ) {
			$result = Assignments::update( $id, $input );
			self::finish( $result, __( 'Assignment updated.', 'advercio-editorial-tools' ), Assignments::url( $id ) );
		}
		$result = Assignments::create( $input );
		if ( is_wp_error( $result ) ) {
			self::finish( $result, '', admin_url( 'admin.php?page=aet-assignments&action=new' ) );
		}
		self::finish( $result, __( 'Assignment created.', 'advercio-editorial-tools' ), Assignments::url( (int) $result ) );
	}

	/**
	 * Change assignment status.
	 */
	public static function handle_assignment_status(): void {
		check_admin_referer( 'aet_assignment_status' );
		$id = self::post_int( 'id' );
		self::finish( Assignments::change_status( $id, sanitize_key( self::post_str( 'status' ) ), self::post_str( 'note', true ) ), __( 'Assignment status updated.', 'advercio-editorial-tools' ), Assignments::url( $id ) );
	}

	/**
	 * Add an assignment note.
	 */
	public static function handle_assignment_note(): void {
		check_admin_referer( 'aet_assignment_note' );
		$id = self::post_int( 'id' );
		self::finish( Assignments::add_note( $id, self::post_str( 'content', true ), sanitize_key( self::post_str( 'visibility' ) ) ), __( 'Note added.', 'advercio-editorial-tools' ), Assignments::url( $id ) );
	}

	/**
	 * Update progress.
	 */
	public static function handle_assignment_progress(): void {
		check_admin_referer( 'aet_assignment_progress' );
		$id = self::post_int( 'id' );
		self::finish( Assignments::update_progress( $id, self::post_int( 'progress' ), self::post_str( 'note', true ) ), __( 'Progress updated.', 'advercio-editorial-tools' ), Assignments::url( $id ) );
	}

	/**
	 * Start/open the linked article.
	 */
	public static function handle_assignment_article(): void {
		check_admin_referer( 'aet_assignment_article' );
		$id      = self::post_int( 'id' );
		$post_id = Assignments::start_article( $id );
		if ( is_wp_error( $post_id ) ) {
			self::finish( $post_id, '', Assignments::url( $id ) );
		}
		wp_safe_redirect( Workflow::edit_url( (int) $post_id ) );
		exit;
	}

	/**
	 * Workflow actions from the review queue.
	 */
	public static function handle_workflow_action(): void {
		check_admin_referer( 'aet_workflow_action' );
		$post_id  = self::post_int( 'post_id' );
		$action   = sanitize_key( self::post_str( 'workflow_action' ) );
		$fallback = admin_url( 'admin.php?page=aet-reviews' );
		switch ( $action ) {
			case 'submit':
				self::finish( Workflow::submit( $post_id, self::post_str( 'note', true ) ), __( 'Submitted for review.', 'advercio-editorial-tools' ), $fallback );
				break;
			case 'start_review':
				self::finish( Workflow::start_review( $post_id ), __( 'Review started.', 'advercio-editorial-tools' ), $fallback );
				break;
			case 'assign_reviewer':
				self::finish( Workflow::assign_reviewer( $post_id, self::post_int( 'reviewer_id' ) ), __( 'Reviewer assigned.', 'advercio-editorial-tools' ), $fallback );
				break;
			case 'approve':
				self::finish( Workflow::approve( $post_id, self::post_str( 'comment', true ) ), __( 'Article approved.', 'advercio-editorial-tools' ), $fallback );
				break;
			case 'reject':
				self::finish( Workflow::reject( $post_id, self::post_str( 'reason', true ) ), __( 'Submission rejected and returned to the author.', 'advercio-editorial-tools' ), $fallback );
				break;
			case 'request_revision':
				$result = Workflow::request_revision(
					$post_id,
					array(
						'summary'      => self::post_str( 'summary' ),
						'instructions' => self::post_str( 'instructions', true ),
						'deadline'     => self::post_str( 'deadline' ),
					)
				);
				self::finish( $result, __( 'Revision requested.', 'advercio-editorial-tools' ), $fallback );
				break;
			case 'schedule':
				self::finish( Workflow::schedule( $post_id, self::post_str( 'date' ) ), __( 'Article scheduled.', 'advercio-editorial-tools' ), $fallback );
				break;
			case 'comment':
				self::finish( Workflow::comment( $post_id, self::post_str( 'content', true ), sanitize_key( self::post_str( 'visibility' ) ) ), __( 'Comment added.', 'advercio-editorial-tools' ), $fallback );
				break;
			default:
				self::finish( new \WP_Error( 'aet_bad_action', __( 'Unknown action.', 'advercio-editorial-tools' ) ), '', $fallback );
		}
	}

	/**
	 * Revision request actions.
	 */
	public static function handle_revision_action(): void {
		check_admin_referer( 'aet_revision_action' );
		$id       = self::post_int( 'request_id' );
		$action   = sanitize_key( self::post_str( 'revision_action' ) );
		$fallback = admin_url( 'admin.php?page=aet-revisions' );
		switch ( $action ) {
			case 'respond':
				self::finish( Revisions::respond( $id, self::post_str( 'response', true ), ! empty( $_POST['resubmit'] ) ), __( 'Response sent.', 'advercio-editorial-tools' ), $fallback ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
				break;
			case 'resolve':
				self::finish( Revisions::resolve( $id ), __( 'Revision marked as resolved.', 'advercio-editorial-tools' ), $fallback );
				break;
			case 'cancel':
				self::finish( Revisions::cancel( $id ), __( 'Revision request cancelled.', 'advercio-editorial-tools' ), $fallback );
				break;
			default:
				self::finish( new \WP_Error( 'aet_bad_action', __( 'Unknown action.', 'advercio-editorial-tools' ) ), '', $fallback );
		}
	}

	/**
	 * Mark all notifications read.
	 */
	public static function handle_notifications_read(): void {
		check_admin_referer( 'aet_notifications_read' );
		if ( ! current_user_can( 'aet_view_dashboard' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'advercio-editorial-tools' ), '', array( 'response' => 403 ) );
		}
		Notifications::mark_read( get_current_user_id() );
		self::finish( true, __( 'All notifications marked as read.', 'advercio-editorial-tools' ), admin_url( 'admin.php?page=aet-notifications' ) );
	}

	/**
	 * Record a correction (non-JS fallback from the corrections page).
	 */
	public static function handle_correction_save(): void {
		check_admin_referer( 'aet_correction_save' );
		$post_id = self::post_int( 'post_id' );
		$result  = Corrections::create(
			$post_id,
			array(
				'reason'        => self::post_str( 'reason' ),
				'description'   => self::post_str( 'description', true ),
				'is_public'     => ! empty( $_POST['is_public'] ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'bump_modified' => ! empty( $_POST['bump_modified'] ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			)
		);
		self::finish( $result, __( 'Correction recorded.', 'advercio-editorial-tools' ), admin_url( 'admin.php?page=aet-corrections' ) );
	}

	// ---------------------------------------------------------------------
	// Page renderers.
	// ---------------------------------------------------------------------

	/**
	 * Include a view inside the branded page shell.
	 *
	 * @param string              $view  View file (without .php).
	 * @param string              $title Page title.
	 * @param array<string,mixed> $vars  Variables for the view.
	 */
	public static function view( string $view, string $title, array $vars = array() ): void {
		$aet_view_file = AET_PLUGIN_DIR . 'admin/views/' . $view . '.php';
		$aet_title     = $title;
		extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Controlled view variables.
		include AET_PLUGIN_DIR . 'admin/views/layout.php';
	}

	/**
	 * Assignments: list, new, edit, view.
	 */
	public static function render_assignments(): void {
		if ( ! current_user_can( 'aet_view_assignments' ) ) {
			wp_die( esc_html__( 'You do not have permission to view assignments.', 'advercio-editorial-tools' ) );
		}
		$action = Util::query_key( 'action' );
		$id     = Util::query_int( 'id' );

		if ( 'new' === $action || 'edit' === $action ) {
			$assignment = $id ? Assignments::get( $id ) : null;
			if ( 'edit' === $action && ( ! $assignment || ! current_user_can( 'aet_edit_assignment', $id ) ) ) {
				wp_die( esc_html__( 'You cannot edit this assignment.', 'advercio-editorial-tools' ) );
			}
			if ( 'new' === $action && ! current_user_can( 'aet_create_assignments' ) ) {
				wp_die( esc_html__( 'You cannot create assignments.', 'advercio-editorial-tools' ) );
			}
			self::view(
				'assignment-form',
				$assignment ? __( 'Edit Assignment', 'advercio-editorial-tools' ) : __( 'New Assignment', 'advercio-editorial-tools' ),
				array(
					'assignment'       => $assignment,
					'default_deadline' => Util::query_date( 'deadline' ),
				)
			);
			return;
		}

		if ( 'view' === $action && $id ) {
			$assignment = Assignments::get( $id );
			if ( ! $assignment || ! current_user_can( 'aet_view_assignment', $id ) ) {
				wp_die( esc_html__( 'You cannot view this assignment.', 'advercio-editorial-tools' ) );
			}
			self::view(
				'assignment-view',
				(string) $assignment['title'],
				array(
					'assignment' => $assignment,
					'notes'      => Notes::for_object( 'assignment', $id ),
					'activity'   => Activity_Log::query(
						array(
							'object_type' => 'assignment',
							'object_id'   => $id,
							'per_page'    => 50,
						)
					)['items'],
				)
			);
			return;
		}

		$args = array(
			'status'      => Util::query_key( 'status' ) ? array( Util::query_key( 'status' ) ) : array(),
			'priority'    => Util::query_key( 'priority' ),
			'assignee_id' => Util::query_int( 'assignee' ),
			'reporter_id' => Util::query_int( 'reporter' ),
			'category_id' => Util::query_int( 'category' ),
			'overdue'     => (bool) Util::query_int( 'overdue' ),
			'search'      => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'orderby'     => Util::query_key( 'orderby' ) ? Util::query_key( 'orderby' ) : 'deadline',
			'per_page'    => 20,
			'page'        => max( 1, Util::query_int( 'paged' ) ),
		);
		if ( 'mine' === Util::query_key( 'view' ) || ! current_user_can( 'aet_view_all_assignments' ) ) {
			$args['visible_to'] = get_current_user_id();
		}
		self::view(
			'assignments-list',
			__( 'Assignments', 'advercio-editorial-tools' ),
			array(
				'result' => Assignments::query( $args ),
				'args'   => $args,
				'counts' => Assignments::count_by_status( current_user_can( 'aet_view_all_assignments' ) ? 0 : get_current_user_id() ),
			)
		);
	}

	/**
	 * Review queue.
	 */
	public static function render_reviews(): void {
		if ( ! current_user_can( 'aet_review_articles' ) ) {
			wp_die( esc_html__( 'You do not have permission to review articles.', 'advercio-editorial-tools' ) );
		}
		$tab    = Util::query_key( 'tab' ) ? Util::query_key( 'tab' ) : 'pending';
		$states = array(
			'pending'  => array( 'submitted', 'under_review' ),
			'mine'     => array( 'submitted', 'under_review' ),
			'approved' => array( 'approved' ),
			'revision' => array( 'revision_required' ),
		)[ $tab ] ?? array( 'submitted', 'under_review' );

		self::view(
			'reviews',
			__( 'Review Queue', 'advercio-editorial-tools' ),
			array(
				'tab'       => $tab,
				'queue'     => Workflow::queue(
					array(
						'states'      => $states,
						'reviewer_id' => 'mine' === $tab ? get_current_user_id() : 0,
						'per_page'    => 50,
						'page'        => max( 1, Util::query_int( 'paged' ) ),
					)
				),
				'reviewers' => Workflow::reviewer_options(),
			)
		);
	}

	/**
	 * Revision requests.
	 */
	public static function render_revisions(): void {
		if ( ! current_user_can( 'aet_submit_articles' ) && ! current_user_can( 'aet_review_articles' ) ) {
			wp_die( esc_html__( 'You do not have permission to view revisions.', 'advercio-editorial-tools' ) );
		}
		$status = Util::query_key( 'status' );
		$args   = array(
			'status'   => '' !== $status ? $status : array( 'open', 'responded' ),
			'per_page' => 50,
			'page'     => max( 1, Util::query_int( 'paged' ) ),
		);
		if ( ! current_user_can( 'aet_review_articles' ) ) {
			$args['requested_to'] = get_current_user_id();
		}
		if ( 'all' === $status ) {
			unset( $args['status'] );
		}
		self::view(
			'revisions',
			__( 'Revision Requests', 'advercio-editorial-tools' ),
			array(
				'result' => Revisions::query( $args ),
				'status' => $status,
			)
		);
	}

	/**
	 * Calendar.
	 */
	public static function render_calendar(): void {
		if ( ! current_user_can( 'aet_view_calendar' ) ) {
			wp_die( esc_html__( 'You do not have permission to view the calendar.', 'advercio-editorial-tools' ) );
		}
		self::view( 'calendar', __( 'Editorial Calendar', 'advercio-editorial-tools' ) );
	}

	/**
	 * Corrections log.
	 */
	public static function render_corrections(): void {
		if ( ! current_user_can( 'aet_manage_corrections' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage corrections.', 'advercio-editorial-tools' ) );
		}
		self::view(
			'corrections',
			__( 'Corrections', 'advercio-editorial-tools' ),
			array(
				'result'  => Corrections::query(
					array(
						'per_page' => 30,
						'page'     => max( 1, Util::query_int( 'paged' ) ),
					)
				),
				'post_id' => Util::query_int( 'post_id' ),
			)
		);
	}

	/**
	 * Reports.
	 */
	public static function render_reports(): void {
		if ( ! current_user_can( 'aet_view_reports' ) ) {
			wp_die( esc_html__( 'You do not have permission to view reports.', 'advercio-editorial-tools' ) );
		}
		$report  = Util::query_key( 'report' );
		$report  = isset( Reports::definitions()[ $report ] ) ? $report : 'published_by_author';
		$filters = Reports::filters(
			array(
				'from'       => Util::query_date( 'from' ),
				'to'         => Util::query_date( 'to' ),
				'user'       => Util::query_int( 'user' ),
				'category'   => Util::query_int( 'category' ),
				'department' => isset( $_GET['department'] ) ? sanitize_text_field( wp_unslash( $_GET['department'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'status'     => Util::query_key( 'status' ),
			)
		);
		self::view(
			'reports',
			__( 'Editorial Reports', 'advercio-editorial-tools' ),
			array(
				'report'  => $report,
				'filters' => $filters,
				'data'    => Reports::run( $report, $filters ),
			)
		);
	}

	/**
	 * Activity log.
	 */
	public static function render_activity(): void {
		if ( ! current_user_can( 'aet_view_activity_log' ) ) {
			wp_die( esc_html__( 'You do not have permission to view the audit log.', 'advercio-editorial-tools' ) );
		}
		[ $from, $to ] = Util::local_range_to_utc( Util::query_date( 'from' ), Util::query_date( 'to' ) );
		$args          = array(
			'action'   => Util::query_key( 'log_action' ),
			'user_id'  => Util::query_int( 'user' ),
			'post_id'  => Util::query_int( 'post_id' ),
			'from'     => $from,
			'to'       => $to,
			'per_page' => 50,
			'page'     => max( 1, Util::query_int( 'paged' ) ),
		);
		self::view(
			'activity',
			__( 'Editorial Activity Log', 'advercio-editorial-tools' ),
			array(
				'result' => Activity_Log::query( $args ),
				'args'   => $args,
			)
		);
	}

	/**
	 * Notifications.
	 */
	public static function render_notifications(): void {
		if ( ! current_user_can( 'aet_view_dashboard' ) ) {
			wp_die( esc_html__( 'You do not have permission to view notifications.', 'advercio-editorial-tools' ) );
		}
		$page  = max( 1, Util::query_int( 'paged' ) );
		$items = Notifications::for_user( get_current_user_id(), false, 30, ( $page - 1 ) * 30 );
		self::view(
			'notifications',
			__( 'Notifications', 'advercio-editorial-tools' ),
			array(
				'items' => $items,
				'page'  => $page,
			)
		);
	}

	/**
	 * Settings.
	 */
	public static function render_settings(): void {
		if ( ! current_user_can( 'aet_manage_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage settings.', 'advercio-editorial-tools' ) );
		}
		self::view( 'settings', __( 'Editorial Settings', 'advercio-editorial-tools' ), array( 'settings' => Settings::all() ) );
	}

	// ---------------------------------------------------------------------
	// Shared view helpers.
	// ---------------------------------------------------------------------

	/**
	 * Status badge markup.
	 *
	 * @param string $key   Status key.
	 * @param string $label Label.
	 */
	public static function badge( string $key, string $label ): string {
		return '<span class="aet-badge aet-badge--' . esc_attr( str_replace( '_', '-', $key ) ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Empty-state markup.
	 *
	 * @param string $title  Title.
	 * @param string $text   Text.
	 * @param string $url    Optional action URL.
	 * @param string $action Optional action label.
	 */
	public static function empty_state( string $title, string $text, string $url = '', string $action = '' ): string {
		$html = '<div class="aet-empty"><span class="dashicons dashicons-media-document" aria-hidden="true"></span><h3>' . esc_html( $title ) . '</h3><p>' . esc_html( $text ) . '</p>';
		if ( '' !== $url && '' !== $action ) {
			$html .= '<a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html( $action ) . '</a>';
		}
		return $html . '</div>';
	}

	/**
	 * Pagination links.
	 *
	 * @param int $total    Total items.
	 * @param int $per_page Per page.
	 * @param int $current  Current page.
	 */
	public static function pagination( int $total, int $per_page, int $current ): string {
		$pages = (int) ceil( $total / max( 1, $per_page ) );
		if ( $pages <= 1 ) {
			return '';
		}
		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%' ),
				'format'    => '',
				'current'   => $current,
				'total'     => $pages,
				'prev_text' => '&laquo;',
				'next_text' => '&raquo;',
			)
		);
		return '<div class="aet-pagination">' . wp_kses_post( (string) $links ) . '</div>';
	}

	/**
	 * Users who can work on assignments (for dropdowns).
	 *
	 * @param string $cap Capability.
	 * @return array<int,string>
	 */
	public static function user_options( string $cap = 'aet_work_assignments' ): array {
		$users = get_users(
			array(
				'capability' => $cap,
				'fields'     => array( 'ID', 'display_name' ),
				'orderby'    => 'display_name',
				'number'     => 500,
			)
		);
		$out   = array();
		foreach ( $users as $u ) {
			$out[ (int) $u->ID ] = $u->display_name;
		}
		return $out;
	}

	/**
	 * Hidden fields for admin-post forms.
	 *
	 * @param string $action Action (also the nonce action).
	 */
	public static function form_fields( string $action ): void {
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action );
		$current = ( is_ssl() ? 'https://' : 'http://' ) . ( isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '' ) . ( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
		echo '<input type="hidden" name="_aet_return" value="' . esc_url( remove_query_arg( array( 'aet_blocked' ), $current ) ) . '">';
	}
}
