<?php
/**
 * Base test case: Brain Monkey lifecycle and common WordPress stubs.
 *
 * @package Advercio\EditorialTools\Tests
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools\Tests\Unit;

use Advercio\EditorialTools\Settings;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;

abstract class TestCase extends \PHPUnit\Framework\TestCase {
	use MockeryPHPUnitIntegration;

	/**
	 * Stored plugin settings returned by the get_option() stub.
	 *
	 * @var array<string,mixed>
	 */
	protected array $options = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\stubs(
			array(
				'get_option'          => function ( $name, $fallback = false ) {
					return array_key_exists( $name, $this->options ) ? $this->options[ $name ] : $fallback;
				},
				'sanitize_key'        => static fn( $key ) => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ),
				'sanitize_text_field' => static fn( $str ) => trim( strip_tags( (string) $str ) ),
				'absint'              => static fn( $n ) => abs( (int) $n ),
				'wp_json_encode'      => static fn( $data ) => json_encode( $data ),
				'post_type_exists'    => static fn( $type ) => in_array( $type, array( 'post', 'page', 'attachment' ), true ),
				'wp_timezone'         => static fn() => new \DateTimeZone( 'UTC' ),
			)
		);
		Settings::flush();
	}

	protected function tearDown(): void {
		Settings::flush();
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Use the given stored settings for this test.
	 *
	 * @param array<string,mixed> $settings Settings.
	 */
	protected function settings( array $settings ): void {
		$this->options[ Settings::OPTION ] = $settings;
		Settings::flush();
	}
}
