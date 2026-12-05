<?php
/**
 * Date, sanitising and CSV helpers.
 *
 * @package Advercio\EditorialTools\Tests
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools\Tests\Unit;

use Advercio\EditorialTools\Util;
use Brain\Monkey\Functions;

final class UtilTest extends TestCase {

	/**
	 * @return array<string,array{0:mixed,1:string}>
	 */
	public static function csv_cases(): array {
		return array(
			'formula'      => array( '=HYPERLINK("http://x")', "'=HYPERLINK(\"http://x\")" ),
			'plus'         => array( '+1+1', "'+1+1" ),
			'minus'        => array( '-2', "'-2" ),
			'at'           => array( '@SUM(A1)', "'@SUM(A1)" ),
			'tab'          => array( "\tcmd", "'\tcmd" ),
			'plain'        => array( 'Budget story', 'Budget story' ),
			'number'       => array( 42, '42' ),
			'empty'        => array( '', '' ),
			'array'        => array( array( 'x' ), '' ),
			'inner equals' => array( 'a=b', 'a=b' ),
		);
	}

	/**
	 * @dataProvider csv_cases
	 *
	 * @param mixed  $input    Input.
	 * @param string $expected Expected.
	 */
	public function test_csv_cell_neutralises_formulas( $input, string $expected ): void {
		$this->assertSame( $expected, Util::csv_cell( $input ) );
	}

	public function test_local_to_utc_uses_site_timezone(): void {
		Functions\when( 'wp_timezone' )->justReturn( new \DateTimeZone( 'Asia/Kolkata' ) );
		$this->assertSame( '2026-03-10 04:30:00', Util::local_to_utc( '2026-03-10T10:00' ) );
		$this->assertSame( '2026-03-10 18:29:00', Util::local_to_utc( '2026-03-10' ), 'Date-only means end of local day.' );
	}

	public function test_local_to_utc_handles_dst(): void {
		Functions\when( 'wp_timezone' )->justReturn( new \DateTimeZone( 'America/New_York' ) );
		$this->assertSame( '2026-01-15 17:00:00', Util::local_to_utc( '2026-01-15 12:00:00' ) );
		$this->assertSame( '2026-07-15 16:00:00', Util::local_to_utc( '2026-07-15 12:00:00' ) );
	}

	public function test_local_to_utc_rejects_invalid_input(): void {
		$this->assertNull( Util::local_to_utc( '' ) );
		$this->assertNull( Util::local_to_utc( 'tomorrow' ) );
		$this->assertNull( Util::local_to_utc( '2026-02-30 10:00' ) );
		$this->assertNull( Util::local_to_utc( array() ) );
	}

	public function test_valid_date(): void {
		$this->assertTrue( Util::valid_date( '2028-02-29' ) );
		$this->assertFalse( Util::valid_date( '2026-02-29' ) );
		$this->assertFalse( Util::valid_date( '2026-1-01' ) );
		$this->assertFalse( Util::valid_date( "2026-01-01'" ) );
	}

	public function test_is_past(): void {
		$now = strtotime( '2026-03-10 12:00:00 UTC' );
		$this->assertTrue( Util::is_past( '2026-03-10 11:00:00', $now ) );
		$this->assertFalse( Util::is_past( '2026-03-10 13:00:00', $now ) );
		$this->assertFalse( Util::is_past( null, $now ) );
		$this->assertFalse( Util::is_past( '', $now ) );
	}

	public function test_sanitize_ids(): void {
		$this->assertSame( array( 3, 5 ), Util::sanitize_ids( '3,5,3,0,abc' ) );
		$this->assertSame( array( 7 ), Util::sanitize_ids( array( '7', -7, null ) ) );
		$this->assertSame( array(), Util::sanitize_ids( 12 ) );
	}

	public function test_json_list(): void {
		$this->assertSame( array( 'a', 'b' ), Util::json_list( '["a","b"]' ) );
		$this->assertSame( array(), Util::json_list( 'not json' ) );
		$this->assertSame( array(), Util::json_list( null ) );
	}
}
