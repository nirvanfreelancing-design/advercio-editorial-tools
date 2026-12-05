<?php
/**
 * Autoloader mapping, notification recipients and REST route permissions.
 *
 * @package Advercio\EditorialTools\Tests
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools\Tests\Unit;

use Advercio\EditorialTools\Autoloader;
use Advercio\EditorialTools\Capabilities;
use Advercio\EditorialTools\Notifications;
use Advercio\EditorialTools\Rest_Api;
use Brain\Monkey\Functions;

final class InfrastructureTest extends TestCase {

	public function test_autoloader_maps_class_names_to_files(): void {
		$this->assertSame( 'class-rest-api.php', Autoloader::file_for( 'Advercio\\EditorialTools\\Rest_Api' ) );
		$this->assertSame( 'class-activity-log.php', Autoloader::file_for( 'Advercio\\EditorialTools\\Activity_Log' ) );
		$this->assertNull( Autoloader::file_for( 'Other\\Rest_Api' ) );
		$this->assertNull( Autoloader::file_for( 'Advercio\\EditorialTools\\Sub\\Thing' ) );
	}

	public function test_every_class_file_in_includes_is_loadable(): void {
		foreach ( glob( AET_PLUGIN_DIR . 'includes/class-*.php' ) as $file ) {
			$base  = basename( $file, '.php' );
			$class = 'Advercio\\EditorialTools\\' . str_replace( ' ', '_', ucwords( str_replace( '-', ' ', substr( $base, 6 ) ) ) );
			if ( 'Rest_api' === substr( $class, 24 ) ) {
				$class = 'Advercio\\EditorialTools\\Rest_Api';
			}
			$this->assertTrue( class_exists( $class ), $class . ' from ' . basename( $file ) );
		}
	}

	public function test_recipients_exclude_actor_duplicates_and_unknown_users(): void {
		Functions\when( 'get_userdata' )->alias( static fn( $id ) => 404 === $id ? false : (object) array( 'ID' => $id ) );
		$this->assertSame( array( 2, 3 ), Notifications::recipients( array( 2, 1, 2, 0, -4, 404, '3' ), 1 ) );
	}

	public function test_every_rest_route_requires_a_plugin_capability(): void {
		$known = array_keys( Capabilities::all() );
		$seen  = array();
		foreach ( Rest_Api::routes() as $route ) {
			[ $path, $methods, $callback, $cap ] = $route;
			$this->assertContains( $cap, $known, $path );
			$this->assertTrue( method_exists( Rest_Api::class, $callback ), $callback );
			foreach ( explode( ',', $methods ) as $method ) {
				$key = $method . ' ' . $path;
				$this->assertArrayNotHasKey( $key, $seen, 'Duplicate route ' . $key );
				$seen[ $key ] = true;
			}
		}
	}

	public function test_mutating_review_routes_need_review_or_approval_caps(): void {
		$caps = array();
		foreach ( Rest_Api::routes() as $route ) {
			$caps[ $route[1] . ' ' . $route[0] ] = $route[3];
		}
		$this->assertSame( 'aet_approve_articles', $caps['POST /articles/(?P<id>\d+)/approve'] );
		$this->assertSame( 'aet_approve_articles', $caps['POST /articles/(?P<id>\d+)/reject'] );
		$this->assertSame( 'aet_schedule_articles', $caps['POST /articles/(?P<id>\d+)/schedule'] );
		$this->assertSame( 'aet_manage_corrections', $caps['POST /articles/(?P<id>\d+)/corrections'] );
	}

	public function test_permission_callback_rejects_logged_out_users(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( false );
		$result = ( Rest_Api::can( 'aet_view_dashboard' ) )();
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( array( 'status' => 401 ), $result->get_error_data() );
	}

	public function test_permission_callback_checks_capability(): void {
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'current_user_can' )->alias( static fn( $cap ) => 'aet_view_dashboard' === $cap );
		$this->assertTrue( ( Rest_Api::can( 'aet_view_dashboard' ) )() );
		$denied = ( Rest_Api::can( 'aet_approve_articles' ) )();
		$this->assertInstanceOf( \WP_Error::class, $denied );
		$this->assertSame( array( 'status' => 403 ), $denied->get_error_data() );
	}
}
