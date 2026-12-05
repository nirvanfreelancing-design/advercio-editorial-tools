<?php
/**
 * Plugin settings (WordPress Settings API).
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Stores all settings in a single `aet_settings` option array.
 */
final class Settings {

	public const OPTION = 'aet_settings';
	public const GROUP  = 'aet_settings_group';
	public const PAGE   = 'aet-settings';

	/**
	 * Request-level cache.
	 *
	 * @var array<string,mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Notification events that can trigger emails.
	 *
	 * @return array<string,string>
	 */
	public static function notification_events(): array {
		return array(
			'assignment_created'   => __( 'Assignment created', 'advercio-editorial-tools' ),
			'assignment_changed'   => __( 'Assignment changed', 'advercio-editorial-tools' ),
			'deadline_approaching' => __( 'Deadline approaching', 'advercio-editorial-tools' ),
			'assignment_overdue'   => __( 'Assignment overdue', 'advercio-editorial-tools' ),
			'article_submitted'    => __( 'Article submitted', 'advercio-editorial-tools' ),
			'review_assigned'      => __( 'Review assigned to me', 'advercio-editorial-tools' ),
			'revision_requested'   => __( 'Revision requested', 'advercio-editorial-tools' ),
			'revision_responded'   => __( 'Reporter responded to revision', 'advercio-editorial-tools' ),
			'review_comment'       => __( 'Editorial comment added', 'advercio-editorial-tools' ),
			'article_approved'     => __( 'Article approved', 'advercio-editorial-tools' ),
			'article_rejected'     => __( 'Article rejected', 'advercio-editorial-tools' ),
			'article_scheduled'    => __( 'Article scheduled', 'advercio-editorial-tools' ),
			'article_published'    => __( 'Article published', 'advercio-editorial-tools' ),
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			// Workflow.
			'post_types'                  => array( 'post' ),
			'require_review'              => true,
			'prevent_self_approval'       => false,
			'auto_under_review'           => true,
			'default_reviewer'            => 0,
			'revision_to_draft'           => true,
			'require_rejection_reason'    => true,
			// Assignments.
			'default_priority'            => 'normal',
			'default_deadline_days'       => 3,
			'default_word_count'          => 600,
			'allow_decline'               => true,
			// Reminders.
			'reminder_hours'              => 24,
			'overdue_alerts'              => true,
			// Notifications.
			'email_enabled'               => true,
			'email_events'                => array_keys( self::notification_events() ),
			// Roles.
			'role_caps'                   => array(),
			// Corrections.
			'corrections_public'          => true,
			'correction_position'         => 'bottom',
			'correction_label'            => __( 'Correction', 'advercio-editorial-tools' ),
			// Calendar.
			'calendar_view'               => 'month',
			'calendar_drag'               => true,
			// Reporting.
			'report_range_days'           => 30,
			// Privacy.
			'public_profiles'             => true,
			'public_email'                => false,
			// Data retention.
			'activity_retention_days'     => 0,
			'notification_retention_days' => 90,
			'delete_data_on_uninstall'    => false,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key      Key.
	 * @param mixed  $fallback Fallback when unknown.
	 * @return mixed
	 */
	public static function get( string $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Flush request cache.
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_init', array( self::class, 'register' ) );
		add_action( 'update_option_' . self::OPTION, array( self::class, 'after_update' ), 10, 2 );
		add_action( 'add_option_' . self::OPTION, array( self::class, 'after_add' ), 10, 2 );
	}

	/**
	 * Register setting with the Settings API.
	 */
	public static function register(): void {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * After the option changes: flush cache, re-sync role caps and log.
	 *
	 * @param mixed $old_value Old value.
	 * @param mixed $value     New value.
	 */
	public static function after_update( $old_value, $value ): void {
		self::flush();
		Capabilities::sync();
		$changed = array();
		if ( is_array( $old_value ) && is_array( $value ) ) {
			foreach ( $value as $k => $v ) {
				if ( ! array_key_exists( $k, $old_value ) || $old_value[ $k ] !== $v ) {
					$changed[] = (string) $k;
				}
			}
		}
		Activity_Log::log( 'settings_updated', 'settings', 0, array( 'changed' => $changed ) );
	}

	/**
	 * After the option is first added.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Value.
	 */
	public static function after_add( $option, $value ): void {
		unset( $option, $value );
		self::flush();
		Capabilities::sync();
	}

	/**
	 * Sanitize the full settings array. Unknown keys are dropped; every value is
	 * coerced to its expected type and range.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$defaults = self::defaults();
		$input    = is_array( $input ) ? $input : array();
		$out      = array();

		$bools = array(
			'require_review',
			'prevent_self_approval',
			'auto_under_review',
			'revision_to_draft',
			'require_rejection_reason',
			'allow_decline',
			'overdue_alerts',
			'email_enabled',
			'corrections_public',
			'calendar_drag',
			'public_profiles',
			'public_email',
			'delete_data_on_uninstall',
		);
		foreach ( $bools as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] );
		}

		$ints = array(
			'default_reviewer'            => array( 0, PHP_INT_MAX ),
			'default_deadline_days'       => array( 0, 365 ),
			'default_word_count'          => array( 0, 100000 ),
			'reminder_hours'              => array( 0, 720 ),
			'report_range_days'           => array( 1, 3650 ),
			'activity_retention_days'     => array( 0, 36500 ),
			'notification_retention_days' => array( 0, 36500 ),
		);
		foreach ( $ints as $key => $range ) {
			$val         = isset( $input[ $key ] ) ? (int) $input[ $key ] : (int) $defaults[ $key ];
			$out[ $key ] = max( $range[0], min( $range[1], $val ) );
		}

		$out['default_priority']    = self::pick( $input['default_priority'] ?? '', array_keys( Assignments::priorities() ), $defaults['default_priority'] );
		$out['calendar_view']       = self::pick( $input['calendar_view'] ?? '', array( 'month', 'week', 'day', 'list' ), $defaults['calendar_view'] );
		$out['correction_position'] = self::pick( $input['correction_position'] ?? '', array( 'top', 'bottom' ), $defaults['correction_position'] );

		$label                   = isset( $input['correction_label'] ) ? sanitize_text_field( (string) $input['correction_label'] ) : '';
		$out['correction_label'] = '' !== $label ? mb_substr( $label, 0, 60 ) : $defaults['correction_label'];

		$types             = isset( $input['post_types'] ) && is_array( $input['post_types'] ) ? array_map( 'sanitize_key', $input['post_types'] ) : array();
		$types             = array_values( array_filter( $types, static fn( $t ) => '' !== $t && 'attachment' !== $t && post_type_exists( $t ) ) );
		$out['post_types'] = $types ? $types : array( 'post' );

		$events              = isset( $input['email_events'] ) && is_array( $input['email_events'] ) ? array_map( 'sanitize_key', $input['email_events'] ) : array();
		$out['email_events'] = array_values( array_intersect( array_keys( self::notification_events() ), $events ) );

		$out['role_caps'] = self::sanitize_role_caps( $input['role_caps'] ?? array() );

		return $out;
	}

	/**
	 * Sanitize the role → capabilities grid. Administrator is never stored and
	 * admin-only capabilities are never granted to other roles.
	 *
	 * @param mixed $raw Raw grid.
	 * @return array<string,string[]>
	 */
	public static function sanitize_role_caps( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$known   = array_diff( array_keys( Capabilities::all() ), Capabilities::admin_only() );
		$allowed = array_keys( Capabilities::default_matrix() );
		$out     = array();
		foreach ( $allowed as $role ) {
			if ( 'administrator' === $role || ! isset( $raw[ $role ] ) ) {
				continue;
			}
			$caps         = is_array( $raw[ $role ] ) ? array_map( 'sanitize_key', array_keys( array_filter( $raw[ $role ] ) ) ) : array();
			$out[ $role ] = array_values( array_intersect( $known, $caps ) );
		}
		return $out;
	}

	/**
	 * Pick a value from an allow-list.
	 *
	 * @param mixed    $value    Value.
	 * @param string[] $allowed  Allowed values.
	 * @param string   $fallback Fallback.
	 */
	private static function pick( $value, array $allowed, string $fallback ): string {
		$value = is_string( $value ) ? sanitize_key( $value ) : '';
		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}
}
