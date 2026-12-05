<?php
/**
 * Plugin bootstrap.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Wires all modules together.
 */
final class Plugin {

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Boot the plugin on plugins_loaded.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		require_once AET_PLUGIN_DIR . 'includes/functions.php';

		add_action( 'init', array( self::class, 'load_textdomain' ), 0 );
		add_action( 'init', array( Installer::class, 'maybe_upgrade' ), 1 );

		Capabilities::init();
		Settings::init();
		Reporters::init();
		Workflow::init();
		Corrections::init();
		Notifications::init();
		Cron::init();
		Reports::init();
		Rest_Api::init();
		Updater::init();
		Public_Assets::init();

		if ( is_admin() ) {
			Admin::init();
		}

		/**
		 * Fires after Advercio Editorial Tools has loaded.
		 */
		do_action( 'aet_loaded' );
	}

	/**
	 * Load translations.
	 */
	public static function load_textdomain(): void {
		load_plugin_textdomain( 'advercio-editorial-tools', false, dirname( plugin_basename( PLUGIN_FILE ) ) . '/languages' );
	}
}
