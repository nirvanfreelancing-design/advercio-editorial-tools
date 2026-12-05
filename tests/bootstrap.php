<?php
/**
 * Unit test bootstrap.
 *
 * These are ISOLATED unit tests: WordPress is not loaded. WordPress functions
 * are stubbed per test with Brain Monkey. See README "Testing" for the
 * separate WordPress integration check.
 *
 * @package Advercio\EditorialTools\Tests
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

define( 'ABSPATH', __DIR__ . '/fixtures/wp/' );
define( 'AET_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'AET_PLUGIN_URL', 'https://example.org/wp-content/plugins/advercio-editorial-tools/' );
defined( 'HOUR_IN_SECONDS' ) || define( 'HOUR_IN_SECONDS', 3600 );
defined( 'DAY_IN_SECONDS' ) || define( 'DAY_IN_SECONDS', 86400 );
defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );

require_once dirname( __DIR__ ) . '/includes/class-autoloader.php';
\Advercio\EditorialTools\Autoloader::register( dirname( __DIR__ ) . '/includes' );

require_once __DIR__ . '/stubs/class-wp-error.php';
require_once __DIR__ . '/Unit/TestCase.php';
