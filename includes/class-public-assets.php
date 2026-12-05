<?php
/**
 * Front-end assets.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues the small public stylesheet for profiles, bylines and correction
 * notices only where needed.
 */
final class Public_Assets {

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Enqueue the stylesheet on singular views.
	 */
	public static function enqueue(): void {
		if ( ! is_singular() || ! apply_filters( 'aet_enqueue_public_css', true ) ) {
			return;
		}
		wp_enqueue_style( 'aet-public', AET_PLUGIN_URL . 'assets/css/public.css', array(), VERSION );
	}
}
