<?php
/**
 * Capability and role architecture.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Defines plugin capabilities, newsroom roles, the default role matrix and
 * meta-capability mapping for per-object checks.
 *
 * Ledger rule: every capability this plugin adds to a role is recorded in the
 * `aet_granted_caps` option. Only capabilities recorded in that ledger are ever
 * removed again, so pre-existing role permissions are never overwritten.
 */
final class Capabilities {

	public const LEDGER_OPTION = 'aet_granted_caps';

	public const ROLE_MANAGING_EDITOR = 'aet_managing_editor';
	public const ROLE_REPORTER        = 'aet_reporter';

	/**
	 * Primitive capabilities owned by this plugin, with human labels.
	 *
	 * @return array<string,string>
	 */
	public static function all(): array {
		return array(
			'aet_view_dashboard'       => __( 'View the editorial dashboard', 'advercio-editorial-tools' ),
			'aet_view_assignments'     => __( 'View own assignments', 'advercio-editorial-tools' ),
			'aet_view_all_assignments' => __( 'View all newsroom assignments', 'advercio-editorial-tools' ),
			'aet_create_assignments'   => __( 'Create assignments', 'advercio-editorial-tools' ),
			'aet_manage_assignments'   => __( 'Edit, reassign and cancel any assignment', 'advercio-editorial-tools' ),
			'aet_work_assignments'     => __( 'Accept, decline and progress assigned work', 'advercio-editorial-tools' ),
			'aet_submit_articles'      => __( 'Submit articles for editorial review', 'advercio-editorial-tools' ),
			'aet_review_articles'      => __( 'Review submitted articles and request revisions', 'advercio-editorial-tools' ),
			'aet_approve_articles'     => __( 'Approve or reject articles', 'advercio-editorial-tools' ),
			'aet_schedule_articles'    => __( 'Schedule approved articles from the calendar', 'advercio-editorial-tools' ),
			'aet_view_calendar'        => __( 'View the editorial calendar', 'advercio-editorial-tools' ),
			'aet_manage_reporters'     => __( 'Create and edit reporter profiles', 'advercio-editorial-tools' ),
			'aet_view_private_contact' => __( 'View private reporter contact details', 'advercio-editorial-tools' ),
			'aet_view_private_notes'   => __( 'Read and write private editorial notes', 'advercio-editorial-tools' ),
			'aet_manage_corrections'   => __( 'Record article corrections', 'advercio-editorial-tools' ),
			'aet_view_reports'         => __( 'View editorial reports', 'advercio-editorial-tools' ),
			'aet_export_reports'       => __( 'Export reports as CSV', 'advercio-editorial-tools' ),
			'aet_view_activity_log'    => __( 'View the editorial audit log', 'advercio-editorial-tools' ),
			'aet_manage_settings'      => __( 'Manage plugin settings', 'advercio-editorial-tools' ),
		);
	}

	/**
	 * Capabilities that may only ever be held by administrators.
	 *
	 * @return string[]
	 */
	public static function admin_only(): array {
		return array( 'aet_manage_settings' );
	}

	/**
	 * Default role → capability matrix.
	 *
	 * @return array<string,string[]>
	 */
	public static function default_matrix(): array {
		$all = array_keys( self::all() );

		$editor = array(
			'aet_view_dashboard',
			'aet_view_assignments',
			'aet_view_all_assignments',
			'aet_create_assignments',
			'aet_manage_assignments',
			'aet_work_assignments',
			'aet_submit_articles',
			'aet_review_articles',
			'aet_approve_articles',
			'aet_schedule_articles',
			'aet_view_calendar',
			'aet_view_private_notes',
			'aet_manage_corrections',
			'aet_view_reports',
		);

		$managing = array_values( array_diff( $all, self::admin_only() ) );

		$reporter = array(
			'aet_view_dashboard',
			'aet_view_assignments',
			'aet_work_assignments',
			'aet_submit_articles',
			'aet_view_calendar',
		);

		return array(
			'administrator'            => $all,
			self::ROLE_MANAGING_EDITOR => $managing,
			'editor'                   => $editor,
			self::ROLE_REPORTER        => $reporter,
			'author'                   => $reporter,
			'contributor'              => array(
				'aet_view_dashboard',
				'aet_view_assignments',
				'aet_work_assignments',
				'aet_submit_articles',
			),
		);
	}

	/**
	 * Effective matrix: defaults overridden by the "Editorial roles" settings.
	 *
	 * Administrators always keep every capability, and admin-only capabilities
	 * are stripped from every other role regardless of stored settings.
	 *
	 * @param array<string,mixed>|null $stored Stored role settings (role => caps[]).
	 * @return array<string,string[]>
	 */
	public static function effective_matrix( ?array $stored = null ): array {
		$matrix = self::default_matrix();
		$stored = $stored ?? Settings::get( 'role_caps', array() );
		$known  = array_keys( self::all() );

		if ( is_array( $stored ) ) {
			foreach ( $stored as $role => $caps ) {
				if ( 'administrator' === $role || ! is_string( $role ) || ! is_array( $caps ) ) {
					continue;
				}
				$matrix[ $role ] = array_values( array_intersect( $known, array_map( 'strval', $caps ) ) );
			}
		}

		foreach ( $matrix as $role => $caps ) {
			if ( 'administrator' === $role ) {
				$matrix[ $role ] = $known;
				continue;
			}
			$matrix[ $role ] = array_values( array_diff( $caps, self::admin_only() ) );
		}

		return $matrix;
	}

	/**
	 * Create newsroom roles if they do not already exist. Existing roles are
	 * never modified here.
	 */
	public static function create_roles(): void {
		if ( null === get_role( self::ROLE_MANAGING_EDITOR ) ) {
			$editor = get_role( 'editor' );
			$caps   = $editor ? $editor->capabilities : array( 'read' => true );
			add_role( self::ROLE_MANAGING_EDITOR, __( 'Managing Editor', 'advercio-editorial-tools' ), $caps );
		}

		if ( null === get_role( self::ROLE_REPORTER ) ) {
			add_role(
				self::ROLE_REPORTER,
				__( 'Reporter', 'advercio-editorial-tools' ),
				array(
					'read'         => true,
					'edit_posts'   => true,
					'delete_posts' => true,
					'upload_files' => true,
				)
			);
		}
	}

	/**
	 * Apply the effective matrix to roles, using the ledger so that only
	 * capabilities granted by this plugin are ever revoked.
	 */
	public static function sync(): void {
		$matrix = self::effective_matrix();
		$ledger = get_option( self::LEDGER_OPTION, array() );
		$ledger = is_array( $ledger ) ? $ledger : array();

		$result = self::plan_sync( $matrix, $ledger, self::current_role_caps( array_unique( array_merge( array_keys( $matrix ), array_keys( $ledger ) ) ) ) );

		foreach ( $result['add'] as $role_name => $caps ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				$role->add_cap( $cap );
			}
		}
		foreach ( $result['remove'] as $role_name => $caps ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				$role->remove_cap( $cap );
			}
		}

		update_option( self::LEDGER_OPTION, $result['ledger'], false );
	}

	/**
	 * Pure planning function for sync() (unit-testable).
	 *
	 * @param array<string,string[]>      $matrix  Desired role → caps.
	 * @param array<string,string[]>      $ledger  Caps previously granted by the plugin.
	 * @param array<string,string[]|null> $current Caps each role currently holds (null = role missing).
	 * @return array{add:array<string,string[]>,remove:array<string,string[]>,ledger:array<string,string[]>}
	 */
	public static function plan_sync( array $matrix, array $ledger, array $current ): array {
		$add        = array();
		$remove     = array();
		$new_ledger = array();
		$ours       = array_keys( self::all() );

		$roles = array_unique( array_merge( array_keys( $matrix ), array_keys( $ledger ) ) );
		foreach ( $roles as $role ) {
			if ( ! array_key_exists( $role, $current ) || null === $current[ $role ] ) {
				continue;
			}
			$has     = $current[ $role ];
			$desired = array_values( array_intersect( $matrix[ $role ] ?? array(), $ours ) );
			$granted = array_values( array_intersect( $ledger[ $role ] ?? array(), $ours ) );

			$to_add = array_values( array_diff( $desired, $has ) );
			// Only revoke capabilities that we granted ourselves.
			$to_remove = array_values( array_intersect( array_diff( $granted, $desired ), $has ) );

			if ( $to_add ) {
				$add[ $role ] = $to_add;
			}
			if ( $to_remove ) {
				$remove[ $role ] = $to_remove;
			}

			$kept = array_values( array_unique( array_merge( array_diff( $granted, $to_remove ), $to_add ) ) );
			$kept = array_values( array_intersect( $kept, $desired ) );
			if ( $kept ) {
				sort( $kept );
				$new_ledger[ $role ] = $kept;
			}
		}

		return array(
			'add'    => $add,
			'remove' => $remove,
			'ledger' => $new_ledger,
		);
	}

	/**
	 * Remove every capability recorded in the ledger (used on uninstall).
	 */
	public static function revoke_all(): void {
		$ledger = get_option( self::LEDGER_OPTION, array() );
		if ( is_array( $ledger ) ) {
			foreach ( $ledger as $role_name => $caps ) {
				$role = get_role( (string) $role_name );
				if ( ! $role || ! is_array( $caps ) ) {
					continue;
				}
				foreach ( $caps as $cap ) {
					$role->remove_cap( (string) $cap );
				}
			}
		}
		delete_option( self::LEDGER_OPTION );
	}

	/**
	 * Current plugin capabilities held by each role.
	 *
	 * @param string[] $roles Role names.
	 * @return array<string,string[]|null>
	 */
	private static function current_role_caps( array $roles ): array {
		$out  = array();
		$ours = array_keys( self::all() );
		foreach ( $roles as $name ) {
			$role = get_role( $name );
			if ( ! $role ) {
				$out[ $name ] = null;
				continue;
			}
			$held         = array_keys( array_filter( (array) $role->capabilities ) );
			$out[ $name ] = array_values( array_intersect( $held, $ours ) );
		}
		return $out;
	}

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_filter( 'map_meta_cap', array( self::class, 'map_meta_cap' ), 10, 4 );
	}

	/**
	 * Map object-level meta capabilities.
	 *
	 * Supported: aet_view_assignment, aet_edit_assignment, aet_work_assignment,
	 * aet_submit_post, aet_review_post, aet_approve_post, aet_schedule_post,
	 * aet_correct_post.
	 *
	 * @param string[] $caps    Primitive caps.
	 * @param string   $cap     Requested cap.
	 * @param int      $user_id User ID.
	 * @param mixed[]  $args    Arguments (object ID first).
	 * @return string[]
	 */
	public static function map_meta_cap( $caps, $cap, $user_id, $args ) {
		$object_id = isset( $args[0] ) ? (int) $args[0] : 0;
		$user_id   = (int) $user_id;

		switch ( $cap ) {
			case 'aet_view_assignment':
			case 'aet_edit_assignment':
			case 'aet_work_assignment':
				$assignment = $object_id ? Assignments::get( $object_id ) : null;
				if ( ! $assignment ) {
					return array( 'do_not_allow' );
				}
				return self::assignment_caps( $cap, $assignment, $user_id );

			case 'aet_submit_post':
			case 'aet_review_post':
			case 'aet_approve_post':
			case 'aet_schedule_post':
			case 'aet_correct_post':
				$post = $object_id ? get_post( $object_id ) : null;
				if ( ! $post || ! Workflow::is_supported_type( $post->post_type ) ) {
					return array( 'do_not_allow' );
				}
				return self::post_caps( $cap, $post, $user_id );
		}

		return $caps;
	}

	/**
	 * Per-assignment capability mapping.
	 *
	 * @param string              $cap        Requested meta cap.
	 * @param array<string,mixed> $assignment Assignment row.
	 * @param int                 $user_id    User ID.
	 * @return string[]
	 */
	public static function assignment_caps( string $cap, array $assignment, int $user_id ): array {
		$is_assignee = $user_id > 0 && (int) $assignment['assignee_id'] === $user_id;
		$is_creator  = $user_id > 0 && (int) $assignment['created_by'] === $user_id;

		if ( 'aet_view_assignment' === $cap ) {
			if ( $is_assignee || $is_creator ) {
				return array( 'aet_view_assignments' );
			}
			return array( 'aet_view_all_assignments' );
		}

		if ( 'aet_edit_assignment' === $cap ) {
			if ( $is_creator ) {
				return array( 'aet_create_assignments' );
			}
			return array( 'aet_manage_assignments' );
		}

		// aet_work_assignment: only the current assignee may act on it.
		return $is_assignee ? array( 'aet_work_assignments' ) : array( 'do_not_allow' );
	}

	/**
	 * Per-post capability mapping.
	 *
	 * @param string   $cap     Requested meta cap.
	 * @param \WP_Post $post    Post.
	 * @param int      $user_id User ID.
	 * @return string[]
	 */
	private static function post_caps( string $cap, \WP_Post $post, int $user_id ): array {
		$edit = map_meta_cap( 'edit_post', $user_id, $post->ID );

		switch ( $cap ) {
			case 'aet_submit_post':
				return array_merge( array( 'aet_submit_articles' ), $edit );

			case 'aet_review_post':
				return array_merge( array( 'aet_review_articles' ), $edit );

			case 'aet_approve_post':
				if ( Settings::get( 'prevent_self_approval', false ) && self::is_own_article( $post, $user_id ) && ! user_can( $user_id, 'manage_options' ) ) {
					return array( 'do_not_allow' );
				}
				return array_merge( array( 'aet_approve_articles' ), $edit );

			case 'aet_schedule_post':
				return array_merge( array( 'aet_schedule_articles' ), $edit, map_meta_cap( 'publish_post', $user_id, $post->ID ) );

			case 'aet_correct_post':
				return array_merge( array( 'aet_manage_corrections' ), $edit );
		}

		return array( 'do_not_allow' );
	}

	/**
	 * Whether the user wrote the article (as post author or credited reporter).
	 *
	 * @param \WP_Post $post    Post.
	 * @param int      $user_id User ID.
	 */
	public static function is_own_article( \WP_Post $post, int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}
		if ( (int) $post->post_author === $user_id ) {
			return true;
		}
		$reporter_id = (int) get_post_meta( $post->ID, Reporters::POST_META, true );
		return $reporter_id > 0 && Reporters::linked_user( $reporter_id ) === $user_id;
	}
}
