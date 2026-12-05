<?php
/**
 * Article correction history.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Records corrections to published articles and optionally shows a public
 * correction notice. Corrections are additive records: the plugin never
 * deletes or rewrites WordPress revision history.
 */
final class Corrections {

	public const NONCE = 'aet_correction';

	/**
	 * Correction reasons.
	 *
	 * @return array<string,string>
	 */
	public static function reasons(): array {
		return array(
			'factual'       => __( 'Factual error', 'advercio-editorial-tools' ),
			'name'          => __( 'Name or title', 'advercio-editorial-tools' ),
			'quote'         => __( 'Quotation', 'advercio-editorial-tools' ),
			'figure'        => __( 'Number or figure', 'advercio-editorial-tools' ),
			'attribution'   => __( 'Attribution', 'advercio-editorial-tools' ),
			'image'         => __( 'Image or caption', 'advercio-editorial-tools' ),
			'update'        => __( 'Story update', 'advercio-editorial-tools' ),
			'clarification' => __( 'Clarification', 'advercio-editorial-tools' ),
			'other'         => __( 'Other', 'advercio-editorial-tools' ),
		);
	}

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add_meta_box' ) );
		add_filter( 'the_content', array( self::class, 'public_notice' ), 30 );
	}

	/**
	 * Record a correction.
	 *
	 * @param int                 $post_id Post ID.
	 * @param array<string,mixed> $input   reason, description, is_public, bump_modified.
	 * @return int|\WP_Error
	 */
	public static function create( int $post_id, array $input ) {
		global $wpdb;
		$post = get_post( $post_id );
		if ( ! $post || ! Workflow::is_supported_type( $post->post_type ) ) {
			return new \WP_Error( 'aet_not_found', __( 'Article not found.', 'advercio-editorial-tools' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'aet_correct_post', $post_id ) ) {
			return Assignments::forbidden();
		}
		if ( 'publish' !== $post->post_status ) {
			return new \WP_Error( 'aet_not_published', __( 'Corrections can only be recorded on published articles.', 'advercio-editorial-tools' ), array( 'status' => 409 ) );
		}
		$reason = sanitize_key( (string) ( $input['reason'] ?? '' ) );
		if ( ! isset( self::reasons()[ $reason ] ) ) {
			return new \WP_Error( 'aet_bad_reason', __( 'Choose a correction reason.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
		}
		$description = wp_kses( (string) ( $input['description'] ?? '' ), self::allowed_html() );
		if ( '' === trim( wp_strip_all_tags( $description ) ) ) {
			return new \WP_Error( 'aet_description_required', __( 'Describe the correction.', 'advercio-editorial-tools' ), array( 'status' => 400 ) );
		}
		$previous_modified = $post->post_modified_gmt;
		$updated_modified  = $previous_modified;

		if ( ! empty( $input['bump_modified'] ) ) {
			$now = Util::now();
			// Updates only the modified timestamp; WordPress revisions are untouched.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$wpdb->posts,
				array(
					'post_modified'     => get_date_from_gmt( $now ),
					'post_modified_gmt' => $now,
				),
				array( 'ID' => $post_id )
			);
			clean_post_cache( $post_id );
			$updated_modified = $now;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			Installer::table( 'corrections' ),
			array(
				'post_id'            => $post_id,
				'editor_id'          => get_current_user_id(),
				'reason'             => $reason,
				'description'        => $description,
				'is_public'          => empty( $input['is_public'] ) ? 0 : 1,
				'previous_published' => $post->post_date_gmt,
				'previous_modified'  => $previous_modified,
				'updated_modified'   => $updated_modified,
				'created_at'         => Util::now(),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( ! $id ) {
			return new \WP_Error( 'aet_db_error', __( 'The correction could not be saved.', 'advercio-editorial-tools' ), array( 'status' => 500 ) );
		}
		Activity_Log::log(
			'article_corrected',
			'post',
			$post_id,
			array(
				'correction' => $id,
				'reason'     => $reason,
				'public'     => ! empty( $input['is_public'] ),
				'modified'   => array(
					'from' => $previous_modified,
					'to'   => $updated_modified,
				),
			)
		);
		do_action( 'aet_correction_recorded', $id, $post_id );
		return $id;
	}

	/**
	 * Allowed HTML in correction descriptions.
	 *
	 * @return array<string,array<string,bool>>
	 */
	public static function allowed_html(): array {
		return array(
			'a'      => array(
				'href'  => true,
				'title' => true,
			),
			'em'     => array(),
			'strong' => array(),
			'br'     => array(),
		);
	}

	/**
	 * Corrections for a post.
	 *
	 * @param int  $post_id     Post ID.
	 * @param bool $public_only Only public ones.
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_post( int $post_id, bool $public_only = false ): array {
		global $wpdb;
		$table = Installer::table( 'corrections' );
		$sql   = "SELECT * FROM {$table} WHERE post_id = %d";
		if ( $public_only ) {
			$sql .= ' AND is_public = 1';
		}
		$sql .= ' ORDER BY created_at DESC, id DESC';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $post_id ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Query corrections across articles.
	 *
	 * @param array<string,mixed> $args from, to, editor_id, per_page, page.
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( array $args = array() ): array {
		global $wpdb;
		$table  = Installer::table( 'corrections' );
		$where  = array( '1=1' );
		$params = array();
		if ( ! empty( $args['from'] ) ) {
			$where[]  = 'created_at >= %s';
			$params[] = (string) $args['from'];
		}
		if ( ! empty( $args['to'] ) ) {
			$where[]  = 'created_at <= %s';
			$params[] = (string) $args['to'];
		}
		if ( ! empty( $args['editor_id'] ) ) {
			$where[]  = 'editor_id = %d';
			$params[] = (int) $args['editor_id'];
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
	 * Meta box on published articles.
	 */
	public static function add_meta_box(): void {
		foreach ( Workflow::post_types() as $type ) {
			add_meta_box( 'aet-corrections', __( 'Corrections', 'advercio-editorial-tools' ), array( self::class, 'render_meta_box' ), $type, 'normal', 'default' );
		}
	}

	/**
	 * Render the corrections meta box.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function render_meta_box( \WP_Post $post ): void {
		$corrections = self::for_post( (int) $post->ID );
		$can_correct = 'publish' === $post->post_status && current_user_can( 'aet_correct_post', (int) $post->ID );
		include AET_PLUGIN_DIR . 'admin/views/corrections-meta-box.php';
	}

	/**
	 * Append/prepend public correction notices on single published articles.
	 *
	 * @param string $content Content.
	 */
	public static function public_notice( $content ) {
		if ( ! Settings::get( 'corrections_public', true ) || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post || 'publish' !== $post->post_status || ! Workflow::is_supported_type( $post->post_type ) ) {
			return $content;
		}
		$items = self::for_post( (int) $post->ID, true );
		if ( ! $items ) {
			return $content;
		}
		$label = (string) Settings::get( 'correction_label', __( 'Correction', 'advercio-editorial-tools' ) );
		$html  = '<aside class="aet-corrections" aria-label="' . esc_attr( $label ) . '">';
		foreach ( $items as $item ) {
			$html .= '<p class="aet-correction"><strong>' . esc_html( $label ) . '</strong> ';
			$html .= '<time datetime="' . esc_attr( gmdate( 'c', (int) strtotime( $item['created_at'] . ' UTC' ) ) ) . '">' . esc_html( Util::utc_to_local( (string) $item['created_at'], (string) get_option( 'date_format' ) ) ) . '</time>: ';
			$html .= wp_kses( (string) $item['description'], self::allowed_html() ) . '</p>';
		}
		$html .= '</aside>';

		/**
		 * Filter the public correction notice markup.
		 *
		 * @param string $html  Markup.
		 * @param array  $items Public corrections.
		 * @param int    $post_id Post ID.
		 */
		$html = (string) apply_filters( 'aet_correction_notice_html', $html, $items, (int) $post->ID );

		return 'top' === Settings::get( 'correction_position', 'bottom' ) ? $html . $content : $content . $html;
	}
}
