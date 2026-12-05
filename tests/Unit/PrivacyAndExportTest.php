<?php
/**
 * Audit-log redaction, CSV export and report statistics.
 *
 * @package Advercio\EditorialTools\Tests
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools\Tests\Unit;

use Advercio\EditorialTools\Activity_Log;
use Advercio\EditorialTools\Reports;

final class PrivacyAndExportTest extends TestCase {

	public function test_redact_strips_credentials_and_contact_details_recursively(): void {
		$out = Activity_Log::redact(
			array(
				'title'      => 'Budget',
				'password'   => 'hunter2',
				'api_key'    => 'k',
				'apikey'     => 'k',
				'_wpnonce'   => 'n',
				'user_email' => 'a@example.org',
				'phone'      => '555',
				'nested'     => array(
					'auth_token' => 't',
					'status'     => 'approved',
				),
				'count'      => 3,
				'object'     => new \stdClass(),
			)
		);
		$this->assertSame(
			array(
				'title'  => 'Budget',
				'nested' => array( 'status' => 'approved' ),
				'count'  => 3,
			),
			$out
		);
	}

	public function test_redact_truncates_long_strings(): void {
		$out = Activity_Log::redact( array( 'comment' => str_repeat( 'é', 800 ) ) );
		$this->assertSame( 500, mb_strlen( $out['comment'] ) );
	}

	public function test_csv_export_has_bom_header_and_neutralised_cells(): void {
		$csv = Reports::to_csv(
			array(
				'title'  => 'Title',
				'status' => 'Status',
			),
			array(
				array(
					'title'  => '=cmd|"/c calc"!A1',
					'status' => 'Published',
					'secret' => 'not a column',
				),
				array( 'title' => 'Line, with "quotes"' ),
			)
		);
		$this->assertStringStartsWith( "\xEF\xBB\xBF", $csv );
		$lines = explode( "\n", trim( substr( $csv, 3 ) ) );
		$this->assertSame( 'Title,Status', $lines[0] );
		$this->assertSame( "\"'=cmd|\"\"/c calc\"\"!A1\",Published", $lines[1] );
		$this->assertSame( '"Line, with ""quotes""",', $lines[2] );
		$this->assertStringNotContainsString( 'not a column', $csv );
	}

	public function test_median(): void {
		$this->assertSame( 0.0, Reports::median( array() ) );
		$this->assertSame( 5.0, Reports::median( array( 9, 1, 5 ) ) );
		$this->assertSame( 2.5, Reports::median( array( 4, 1, 3, 2 ) ) );
	}

	public function test_editorial_activity_report_has_no_ranking(): void {
		$defs = Reports::definitions();
		$this->assertArrayHasKey( 'editorial_activity', $defs );
		$text = strtolower( (string) wp_json_encode( $defs['editorial_activity'] ) );
		$this->assertStringNotContainsString( '"rank', $text );
		$this->assertStringNotContainsString( '"score', $text );
	}
}
