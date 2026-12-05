<?php
/**
 * Public template functions for themes.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

use Advercio\EditorialTools\Reporters;
use Advercio\EditorialTools\Workflow;
use Advercio\EditorialTools\Corrections;

if ( ! function_exists( 'aet_get_article_reporter' ) ) {
	/**
	 * Public profile data of the reporter credited on an article, or null.
	 * Never includes private contact details.
	 *
	 * @param int|null $post_id Post ID (defaults to current post).
	 * @return array<string,mixed>|null
	 */
	function aet_get_article_reporter( ?int $post_id = null ): ?array {
		$post_id     = $post_id ?? (int) get_the_ID();
		$reporter_id = Reporters::article_reporter( $post_id );
		if ( ! $reporter_id || ! Reporters::is_public( $reporter_id ) ) {
			return null;
		}
		$profile = Reporters::profile( $reporter_id, false );
		if ( $profile ) {
			unset( $profile['phone'] );
		}
		return $profile;
	}
}

if ( ! function_exists( 'aet_the_reporter_profile' ) ) {
	/**
	 * Echo a reporter's public profile card.
	 *
	 * @param int $reporter_id Reporter profile ID.
	 */
	function aet_the_reporter_profile( int $reporter_id ): void {
		$post = get_post( $reporter_id );
		echo Reporters::render_public_profile( $reporter_id, $post ? wpautop( wp_kses_post( $post->post_content ) ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in template.
	}
}

if ( ! function_exists( 'aet_get_editorial_state' ) ) {
	/**
	 * Editorial state key of an article (draft, submitted, under_review,
	 * revision_required, rejected, approved, scheduled, published).
	 *
	 * @param int $post_id Post ID.
	 */
	function aet_get_editorial_state( int $post_id ): string {
		return Workflow::get_state( $post_id );
	}
}

if ( ! function_exists( 'aet_get_public_corrections' ) ) {
	/**
	 * Public corrections for an article.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int,array<string,mixed>>
	 */
	function aet_get_public_corrections( int $post_id ): array {
		return array_map(
			static fn( $row ) => array(
				'description' => (string) $row['description'],
				'reason'      => (string) $row['reason'],
				'date_gmt'    => (string) $row['created_at'],
			),
			Corrections::for_post( $post_id, true )
		);
	}
}
