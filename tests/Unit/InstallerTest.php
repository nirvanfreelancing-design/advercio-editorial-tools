<?php
/**
 * Schema definition, migration ordering and the first migration against a
 * fake $wpdb (no database is used in these isolated tests).
 *
 * @package Advercio\EditorialTools\Tests
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools\Tests\Unit;

use Advercio\EditorialTools\Installer;
use Brain\Monkey\Functions;

final class InstallerTest extends TestCase {

	/** @var mixed */
	private $previous_wpdb;

	protected function setUp(): void {
		parent::setUp();
		$this->previous_wpdb = $GLOBALS['wpdb'] ?? null;
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->previous_wpdb;
		parent::tearDown();
	}

	public function test_schema_defines_every_table(): void {
		$schema = Installer::schema( 'wp_', 'DEFAULT CHARSET=utf8mb4' );
		$this->assertSame( Installer::TABLES, array_keys( $schema ) );
		foreach ( $schema as $name => $sql ) {
			$this->assertStringStartsWith( "CREATE TABLE wp_aet_{$name} (", $sql );
			$this->assertStringContainsString( 'PRIMARY KEY  (id)', $sql, 'dbDelta requires two spaces after PRIMARY KEY' );
			$this->assertStringEndsWith( 'DEFAULT CHARSET=utf8mb4;', $sql );
		}
	}

	public function test_schema_is_additive_only(): void {
		$all = implode( "\n", Installer::schema( 'wp_', '' ) );
		$this->assertDoesNotMatchRegularExpression( '/\b(DROP|TRUNCATE|DELETE|ALTER)\b/i', $all );
	}

	public function test_query_columns_are_indexed(): void {
		$schema = Installer::schema( 'wp_', '' );
		$this->assertStringContainsString( 'KEY assignee_status (assignee_id,status)', $schema['assignments'] );
		$this->assertMatchesRegularExpression( '/KEY \w+ \(user_id/', $schema['notifications'] );
		$this->assertMatchesRegularExpression( '/KEY \w+ \(post_id/', $schema['corrections'] );
		$this->assertMatchesRegularExpression( '/KEY \w+ \(created_at/', $schema['activity'] );
	}

	public function test_pending_returns_newer_migrations_in_order(): void {
		$noop       = static fn() => true;
		$migrations = array(
			3 => $noop,
			1 => $noop,
			2 => $noop,
		);
		$this->assertSame( array( 1, 2, 3 ), array_keys( Installer::pending( 0, $migrations ) ) );
		$this->assertSame( array( 2, 3 ), array_keys( Installer::pending( 1, $migrations ) ) );
		$this->assertSame( array(), Installer::pending( 3, $migrations ) );
	}

	public function test_latest_migration_matches_plugin_db_version(): void {
		$versions = array_keys( Installer::migrations() );
		$this->assertSame( range( 1, count( $versions ) ), $versions, 'Migrations must be numbered consecutively from 1.' );
		$this->assertSame( 1, max( $versions ) );
	}

	public function test_migration_1_creates_tables_with_dbdelta_and_verifies_them(): void {
		$wpdb             = $this->fake_wpdb( true );
		$GLOBALS['wpdb']  = $wpdb;
		$statements       = array();
		Functions\when( 'dbDelta' )->alias(
			static function ( $sql ) use ( &$statements ) {
				$statements[] = $sql;
				return array();
			}
		);

		$this->assertTrue( Installer::migration_1() );
		$this->assertCount( count( Installer::TABLES ), $statements );
		$this->assertStringContainsString( 'CREATE TABLE test_aet_assignments', $statements[0] );
	}

	public function test_migration_1_reports_failure_when_a_table_is_missing(): void {
		$GLOBALS['wpdb'] = $this->fake_wpdb( false );
		Functions\when( 'dbDelta' )->justReturn( array() );
		$this->assertFalse( Installer::migration_1() );
	}

	/**
	 * Minimal $wpdb double.
	 *
	 * @param bool $tables_exist Whether SHOW TABLES finds the tables.
	 */
	private function fake_wpdb( bool $tables_exist ): object {
		return new class( $tables_exist ) {
			public string $prefix = 'test_';

			public function __construct( private bool $tables_exist ) {}

			public function get_charset_collate(): string {
				return 'DEFAULT CHARSET=utf8mb4';
			}

			public function esc_like( string $text ): string {
				return addcslashes( $text, '_%\\' );
			}

			public function prepare( string $query, ...$args ): string {
				return vsprintf( str_replace( '%s', "'%s'", $query ), $args );
			}

			public function get_var( string $query ): ?string {
				if ( ! $this->tables_exist || ! preg_match( "/LIKE '(.+)'/", $query, $m ) ) {
					return null;
				}
				return stripslashes( $m[1] );
			}
		};
	}
}
