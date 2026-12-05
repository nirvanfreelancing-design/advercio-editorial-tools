<?php
/**
 * Editorial dashboard.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Dashboard statistics and sections, computed from live data only.
 */
final class Dashboard {

	/**
	 * Read dashboard filters from the query string.
	 *
	 * @return array<string,mixed>
	 */
	public static function filters(): array {
		return array(
			'from'     => Util::query_date( 'from' ),
			'to'       => Util::query_date( 'to' ),
			'author'   => Util::query_int( 'author' ),
			'reporter' => Util::query_int( 'reporter' ),
			'editor'   => Util::query_int( 'editor' ),
			'category' => Util::query_int( 'category' ),
			'state'    => Util::query_key( 'state' ),
		);
	}

	/**
	 * Whether the current user sees newsroom-wide figures.
	 */
	public static function sees_all(): bool {
		return current_user_can( 'aet_view_all_assignments' ) && current_user_can( 'edit_others_posts' );
	}

	/**
	 * Base WP_Query args for article counts, honouring filters and visibility.
	 *
	 * @param array<string,mixed> $f Filters.
	 * @return array<string,mixed>|null Null when the filters match nothing.
	 */
	public static function article_args( array $f ): ?array {
		$args = array(
			'post_type'              => Workflow::post_types(),
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array(),
		);
		if ( $f['author'] ) {
			$args['author'] = (int) $f['author'];
		}
		if ( $f['category'] ) {
			$args['cat'] = (int) $f['category'];
		}
		if ( $f['reporter'] ) {
			$args['meta_query'][] = array(
				'key'   => Reporters::POST_META,
				'value' => (int) $f['reporter'],
			);
		}
		if ( $f['editor'] ) {
			$ids = self::posts_reviewed_by( (int) $f['editor'] );
			if ( ! $ids ) {
				return null;
			}
			$args['post__in'] = $ids;
		}
		if ( $f['from'] || $f['to'] ) {
			[ $start, $end ]    = Util::local_range_to_utc( (string) $f['from'], (string) $f['to'] );
			$range              = array( 'column' => 'post_modified_gmt' );
			$range['inclusive'] = true;
			if ( $start ) {
				$range['after'] = $start;
			}
			if ( $end ) {
				$range['before'] = $end;
			}
			$args['date_query'] = array( $range );
		}
		if ( ! self::sees_all() ) {
			$mine = self::own_post_ids();
			if ( ! $mine ) {
				return null;
			}
			$args['post__in'] = isset( $args['post__in'] ) ? array_values( array_intersect( $args['post__in'], $mine ) ) : $mine;
			if ( ! $args['post__in'] ) {
				return null;
			}
		}
		return $args;
	}

	/**
	 * Post IDs written by or credited to the current user (bounded).
	 *
	 * @return int[]
	 */
	private static function own_post_ids(): array {
		$user_id = get_current_user_id();
		$ids     = get_posts(
			array(
				'post_type'      => Workflow::post_types(),
				'post_status'    => 'any',
				'author'         => $user_id,
				'fields'         => 'ids',
				'posts_per_page' => 2000,
				'no_found_rows'  => true,
			)
		);
		$profile = Reporters::for_user( $user_id );
		if ( $profile ) {
			$ids = array_merge(
				$ids,
				get_posts(
					array(
						'post_type'      => Workflow::post_types(),
						'post_status'    => 'any',
						'meta_key'       => Reporters::POST_META,
						'meta_value'     => (string) $profile,
						'fields'         => 'ids',
						'posts_per_page' => 2000,
						'no_found_rows'  => true,
					)
				)
			);
		}
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/**
	 * Posts reviewed (or assigned for review) by an editor.
	 *
	 * @param int $editor_id Editor.
	 * @return int[]
	 */
	private static function posts_reviewed_by( int $editor_id ): array {
		global $wpdb;
		$table = Installer::table( 'reviews' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$table} WHERE reviewer_id = %d OR decision_by = %d", $editor_id, $editor_id ) ) );
	}

	/**
	 * Count articles in an editorial state.
	 *
	 * @param string              $state State key.
	 * @param array<string,mixed> $f     Filters.
	 */
	public static function count_state( string $state, array $f ): int {
		$args = self::article_args( $f );
		if ( null === $args ) {
			return 0;
		}
		switch ( $state ) {
			case 'draft':
				$args['post_status']  = 'draft';
				$args['meta_query'][] = array(
					'relation' => 'OR',
					array(
						'key'     => Workflow::STATE_META,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => Workflow::STATE_META,
						'value'   => array( 'revision_required', 'rejected' ),
						'compare' => 'NOT IN',
					),
				);
				break;
			case 'pending':
				$args['post_status']  = 'pending';
				$args['meta_query'][] = array(
					'relation' => 'OR',
					array(
						'key'     => Workflow::STATE_META,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => Workflow::STATE_META,
						'value'   => array( 'submitted', 'under_review' ),
						'compare' => 'IN',
					),
				);
				break;
			case 'revision_required':
			case 'approved':
				$args['post_status']  = array( 'draft', 'pending' );
				$args['meta_query'][] = array(
					'key'   => Workflow::STATE_META,
					'value' => $state,
				);
				break;
			case 'scheduled':
				$args['post_status'] = 'future';
				break;
			case 'published':
				$args['post_status'] = 'publish';
				if ( isset( $args['date_query'][0] ) ) {
					$args['date_query'][0]['column'] = 'post_date_gmt';
				}
				break;
			default:
				return 0;
		}
		$q = new \WP_Query( $args );
		return (int) $q->found_posts;
	}

	/**
	 * Assignment query args honouring filters and visibility.
	 *
	 * @param array<string,mixed> $f Filters.
	 * @return array<string,mixed>
	 */
	public static function assignment_args( array $f ): array {
		$args = array();
		if ( ! current_user_can( 'aet_view_all_assignments' ) ) {
			$args['visible_to'] = get_current_user_id();
		}
		if ( $f['author'] ) {
			$args['assignee_id'] = (int) $f['author'];
		}
		if ( $f['reporter'] ) {
			$args['reporter_id'] = (int) $f['reporter'];
		}
		if ( $f['editor'] ) {
			$args['editor_id'] = (int) $f['editor'];
		}
		if ( $f['category'] ) {
			$args['category_id'] = (int) $f['category'];
		}
		if ( $f['from'] || $f['to'] ) {
			[ $start, $end ] = Util::local_range_to_utc( (string) $f['from'], (string) $f['to'] );
			if ( $start ) {
				$args['updated_from'] = $start;
			}
			if ( $end ) {
				$args['updated_to'] = $end;
			}
		}
		return $args;
	}

	/**
	 * All statistics for the cards.
	 *
	 * @param array<string,mixed> $f Filters.
	 * @return array<string,array{label:string,value:int,url:string,tone:string}>
	 */
	public static function stats( array $f ): array {
		$a_args   = self::assignment_args( $f );
		$assigned = Assignments::query(
			$a_args + array(
				'status'   => array_diff( array_keys( Assignments::statuses() ), array( 'cancelled' ) ),
				'per_page' => 1,
			)
		)['total'];
		$overdue  = Assignments::query(
			$a_args + array(
				'overdue'  => true,
				'per_page' => 1,
			)
		)['total'];
		$base     = admin_url( 'edit.php' );
		return array(
			'assigned'  => array(
				'label' => __( 'Assigned articles', 'advercio-editorial-tools' ),
				'value' => (int) $assigned,
				'url'   => admin_url( 'admin.php?page=aet-assignments' ),
				'tone'  => 'navy',
			),
			'draft'     => array(
				'label' => __( 'Drafts', 'advercio-editorial-tools' ),
				'value' => self::count_state( 'draft', $f ),
				'url'   => add_query_arg( 'post_status', 'draft', $base ),
				'tone'  => 'muted',
			),
			'pending'   => array(
				'label' => __( 'Pending review', 'advercio-editorial-tools' ),
				'value' => self::count_state( 'pending', $f ),
				'url'   => admin_url( 'admin.php?page=aet-reviews' ),
				'tone'  => 'saffron',
			),
			'revision'  => array(
				'label' => __( 'Revision requested', 'advercio-editorial-tools' ),
				'value' => self::count_state( 'revision_required', $f ),
				'url'   => admin_url( 'admin.php?page=aet-revisions' ),
				'tone'  => 'red',
			),
			'approved'  => array(
				'label' => __( 'Approved', 'advercio-editorial-tools' ),
				'value' => self::count_state( 'approved', $f ),
				'url'   => admin_url( 'admin.php?page=aet-reviews&tab=approved' ),
				'tone'  => 'success',
			),
			'scheduled' => array(
				'label' => __( 'Scheduled', 'advercio-editorial-tools' ),
				'value' => self::count_state( 'scheduled', $f ),
				'url'   => admin_url( 'admin.php?page=aet-calendar' ),
				'tone'  => 'navy',
			),
			'published' => array(
				'label' => $f['from'] || $f['to'] ? __( 'Published (in range)', 'advercio-editorial-tools' ) : __( 'Published', 'advercio-editorial-tools' ),
				'value' => self::count_state( 'published', $f ),
				'url'   => add_query_arg( 'post_status', 'publish', $base ),
				'tone'  => 'success',
			),
			'overdue'   => array(
				'label' => __( 'Overdue assignments', 'advercio-editorial-tools' ),
				'value' => (int) $overdue,
				'url'   => admin_url( 'admin.php?page=aet-assignments&overdue=1' ),
				'tone'  => 'red',
			),
		);
	}

	/**
	 * Render the dashboard.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'aet_view_dashboard' ) ) {
			wp_die( esc_html__( 'You do not have permission to view the editorial dashboard.', 'advercio-editorial-tools' ) );
		}
		$f       = self::filters();
		$user_id = get_current_user_id();

		$my_assignments = Assignments::query(
			array(
				'assignee_id' => $user_id,
				'status'      => Assignments::OPEN_STATUSES,
				'orderby'     => 'deadline',
				'per_page'    => 8,
			)
		)['items'];

		$reviews = current_user_can( 'aet_review_articles' ) ? Workflow::queue(
			array(
				'per_page'    => 8,
				'author'      => $f['author'],
				'category'    => $f['category'],
				'reviewer_id' => $f['editor'],
			)
		)['items'] : array();

		$recent_args = self::article_args( $f );
		$recent      = array();
		if ( null !== $recent_args ) {
			$recent_args['fields']         = '';
			$recent_args['posts_per_page'] = 8;
			$recent_args['post_status']    = array( 'draft', 'pending', 'future', 'publish' );
			$recent_args['orderby']        = 'modified';
			$recent_args['order']          = 'DESC';
			$recent_args['no_found_rows']  = true;
			if ( '' !== $f['state'] && isset( Workflow::states()[ $f['state'] ] ) ) {
				$recent_args['meta_query'][] = array(
					'key'   => Workflow::STATE_META,
					'value' => $f['state'],
				);
			}
			$recent = get_posts( $recent_args );
		}

		$upcoming_posts     = get_posts(
			array(
				'post_type'      => Workflow::post_types(),
				'post_status'    => 'future',
				'posts_per_page' => 8,
				'orderby'        => 'date',
				'order'          => 'ASC',
				'no_found_rows'  => true,
				'author'         => self::sees_all() ? $f['author'] : $user_id,
			)
		);
		$upcoming_deadlines = Assignments::query(
			self::assignment_args( $f ) + array(
				'status'        => array( 'assigned', 'accepted', 'in_progress', 'revision_required' ),
				'deadline_from' => Util::now(),
				'deadline_to'   => gmdate( Util::DB_FORMAT, time() + 7 * DAY_IN_SECONDS ),
				'orderby'       => 'deadline',
				'per_page'      => 8,
			)
		)['items'];

		$activity = Activity_Log::query(
			array(
				'per_page' => 10,
				'user_id'  => current_user_can( 'aet_view_activity_log' ) ? 0 : $user_id,
			)
		)['items'];

		Admin::view(
			'dashboard',
			__( 'Editorial Dashboard', 'advercio-editorial-tools' ),
			array(
				'filters'            => $f,
				'stats'              => self::stats( $f ),
				'my_assignments'     => $my_assignments,
				'reviews'            => $reviews,
				'recent'             => $recent,
				'upcoming_posts'     => $upcoming_posts,
				'upcoming_deadlines' => $upcoming_deadlines,
				'activity'           => $activity,
			)
		);
	}
}
