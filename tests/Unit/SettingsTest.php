<?php
/**
 * Settings sanitization.
 *
 * @package Advercio\EditorialTools\Tests
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools\Tests\Unit;

use Advercio\EditorialTools\Settings;

final class SettingsTest extends TestCase {

	public function test_defaults_are_returned_when_nothing_is_stored(): void {
		$this->assertTrue( Settings::get( 'require_review' ) );
		$this->assertFalse( Settings::get( 'delete_data_on_uninstall' ) );
		$this->assertFalse( Settings::get( 'public_email' ) );
		$this->assertSame( 'fallback', Settings::get( 'unknown_key', 'fallback' ) );
	}

	public function test_stored_values_override_defaults(): void {
		$this->settings( array( 'require_review' => false ) );
		$this->assertFalse( Settings::get( 'require_review' ) );
		$this->assertSame( 3, Settings::get( 'default_deadline_days' ) );
	}

	public function test_sanitize_drops_unknown_keys_and_coerces_types(): void {
		$out = Settings::sanitize(
			array(
				'require_review'        => '1',
				'evil'                  => '<script>',
				'default_deadline_days' => '9999',
				'reminder_hours'        => '-5',
				'default_priority'      => 'URGENT',
				'calendar_view'         => 'timeline',
				'correction_label'      => '<b>Fixed</b>',
				'post_types'            => array( 'post', 'attachment', 'nope', 'page' ),
				'email_events'          => array( 'assignment_created', 'not_an_event' ),
			)
		);
		$this->assertArrayNotHasKey( 'evil', $out );
		$this->assertTrue( $out['require_review'] );
		$this->assertFalse( $out['delete_data_on_uninstall'] );
		$this->assertSame( 365, $out['default_deadline_days'] );
		$this->assertSame( 0, $out['reminder_hours'] );
		$this->assertSame( 'urgent', $out['default_priority'] );
		$this->assertSame( 'month', $out['calendar_view'] );
		$this->assertSame( 'Fixed', $out['correction_label'] );
		$this->assertSame( array( 'post', 'page' ), $out['post_types'] );
		$this->assertSame( array( 'assignment_created' ), $out['email_events'] );
		$this->assertEqualsCanonicalizing( array_keys( Settings::defaults() ), array_keys( $out ) );
	}

	public function test_sanitize_falls_back_to_post_when_no_valid_types(): void {
		$out = Settings::sanitize( array( 'post_types' => array( 'attachment' ) ) );
		$this->assertSame( array( 'post' ), $out['post_types'] );
	}

	public function test_sanitize_handles_non_array_input(): void {
		$out = Settings::sanitize( 'garbage' );
		$this->assertFalse( $out['require_review'] );
		$this->assertSame( array( 'post' ), $out['post_types'] );
	}

	public function test_role_caps_never_store_administrator_or_admin_only_caps(): void {
		$out = Settings::sanitize_role_caps(
			array(
				'administrator' => array( 'aet_view_dashboard' => '1' ),
				'editor'        => array(
					'aet_view_dashboard'  => '1',
					'aet_manage_settings' => '1',
					'aet_view_reports'    => '0',
					'made_up'             => '1',
					'__present'           => '1',
				),
				'subscriber'    => array( 'aet_view_dashboard' => '1' ),
			)
		);
		$this->assertSame( array( 'editor' => array( 'aet_view_dashboard' ) ), $out );
	}

	public function test_role_caps_present_marker_allows_clearing_a_role(): void {
		$out = Settings::sanitize_role_caps( array( 'contributor' => array( '__present' => '1' ) ) );
		$this->assertSame( array( 'contributor' => array() ), $out );
	}
}
