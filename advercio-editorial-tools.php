<?php
/**
 * Plugin Name:       Advercio Editorial Tools
 * Plugin URI:        https://github.com/nirvanfreelancing-design/advercio-editorial-tools
 * Description:       Professional newsroom management and editorial workflow: reporters, assignments, review and approval, revisions, editorial calendar, notifications, audit log, corrections and reports.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.2
 * Author:            Advercio
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       advercio-editorial-tools
 * Domain Path:       /languages
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

const VERSION     = '1.0.0';
const DB_VERSION  = 1;
const PLUGIN_FILE = __FILE__;
const SLUG        = 'advercio-editorial-tools';

define( 'AET_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AET_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

if ( version_compare( PHP_VERSION, '8.2', '<' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Advercio Editorial Tools requires PHP 8.2 or newer. The plugin has not been loaded.', 'advercio-editorial-tools' ) . '</p></div>';
		}
	);
	return;
}

require_once AET_PLUGIN_DIR . 'includes/class-autoloader.php';
Autoloader::register( AET_PLUGIN_DIR . 'includes/' );

if ( is_readable( AET_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
	require_once AET_PLUGIN_DIR . 'vendor/autoload.php';
}

register_activation_hook( __FILE__, array( Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Installer::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( Plugin::class, 'boot' ) );
