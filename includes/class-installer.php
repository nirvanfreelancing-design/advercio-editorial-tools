<?php
/**
 * Activation, deactivation, schema and migrations.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Database versioning and upgrade-safe migrations.
 *
 * Data preservation policy:
 *  - Deactivation never deletes data (only scheduled events are cleared).
 *  - Migrations are additive: they create tables and add columns/indexes via
 *    dbDelta() and never drop tables, columns or rows.
 *  - Data is removed only by uninstall.php, and only if the administrator has
 *    enabled "Delete all data on uninstall" in Settings → Data retention.
 */
final class Installer {

	public const DB_OPTION = 'aet_db_version';

	public const TABLES = array(
		'assignments',
		'notes',
		'reviews',
		'revision_requests',
		'activity',
		'corrections',
		'notifications',
	);

	/**
	 * Fully-qualified table name.
	 *
	 * @param string $name Short name.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'aet_' . $name;
	}

	/**
	 * Activation callback.
	 */
	public static function activate(): void {
		self::install();
		Reporters::register_post_type();
		flush_rewrite_rules( false );
		Cron::schedule();
		update_option( 'aet_activated_at', gmdate( 'Y-m-d H:i:s' ), false );
	}

	/**
	 * Deactivation callback. Does not delete any data.
	 */
	public static function deactivate(): void {
		Cron::unschedule();
		flush_rewrite_rules( false );
	}

	/**
	 * Create roles, run pending migrations and sync capabilities.
	 */
	public static function install(): void {
		Capabilities::create_roles();
		self::migrate();
		Capabilities::sync();
	}

	/**
	 * Run on every load: upgrade when the stored DB version is behind.
	 */
	public static function maybe_upgrade(): void {
		$stored = (int) get_option( self::DB_OPTION, 0 );
		if ( $stored < DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Ordered migrations: version => callable. Each migration must be additive
	 * and idempotent.
	 *
	 * @return array<int,callable>
	 */
	public static function migrations(): array {
		return array(
			1 => array( self::class, 'migration_1' ),
		);
	}

	/**
	 * Run migrations newer than the stored version, in order. Stops at the first
	 * failure and leaves the stored version at the last successful step so the
	 * next request retries.
	 *
	 * @return int The DB version after running.
	 */
	public static function migrate(): int {
		$current = (int) get_option( self::DB_OPTION, 0 );
		$plan    = self::pending( $current, self::migrations() );

		foreach ( $plan as $version => $callback ) {
			$ok = call_user_func( $callback );
			if ( false === $ok ) {
				return $current;
			}
			$current = $version;
			update_option( self::DB_OPTION, $current, true );
			Activity_Log::log( 'db_migrated', 'system', 0, array( 'version' => $current ) );
		}

		return $current;
	}

	/**
	 * Pending migrations after $current, sorted ascending.
	 *
	 * @param int                 $current    Current version.
	 * @param array<int,callable> $migrations All migrations.
	 * @return array<int,callable>
	 */
	public static function pending( int $current, array $migrations ): array {
		ksort( $migrations, SORT_NUMERIC );
		return array_filter(
			$migrations,
			static fn( $version ) => (int) $version > $current,
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Migration 1: create all tables.
	 */
	public static function migration_1(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		foreach ( self::schema( $wpdb->prefix, $charset ) as $sql ) {
			dbDelta( $sql );
		}

		foreach ( self::TABLES as $name ) {
			$table = self::table( $name );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( $found !== $table ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * CREATE TABLE statements in dbDelta format. All datetimes are UTC.
	 *
	 * @param string $prefix  Table prefix.
	 * @param string $charset Charset/collation clause.
	 * @return array<string,string>
	 */
	public static function schema( string $prefix, string $charset ): array {
		$p = $prefix . 'aet_';

		return array(
			'assignments'       => "CREATE TABLE {$p}assignments (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  title varchar(255) NOT NULL DEFAULT '',
  description longtext NULL,
  instructions longtext NULL,
  status varchar(20) NOT NULL DEFAULT 'assigned',
  priority varchar(10) NOT NULL DEFAULT 'normal',
  assignee_id bigint(20) unsigned NOT NULL DEFAULT 0,
  reporter_id bigint(20) unsigned NOT NULL DEFAULT 0,
  editor_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  category_id bigint(20) unsigned NOT NULL DEFAULT 0,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  deadline datetime NULL DEFAULT NULL,
  word_count int(10) unsigned NOT NULL DEFAULT 0,
  reference_links longtext NULL,
  attachments longtext NULL,
  progress tinyint(3) unsigned NOT NULL DEFAULT 0,
  reminder_sent_at datetime NULL DEFAULT NULL,
  overdue_notified_at datetime NULL DEFAULT NULL,
  completed_at datetime NULL DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY status (status),
  KEY assignee_status (assignee_id,status),
  KEY reporter_id (reporter_id),
  KEY editor_id (editor_id),
  KEY created_by (created_by),
  KEY post_id (post_id),
  KEY deadline (deadline),
  KEY category_id (category_id)
) {$charset};",
			'notes'             => "CREATE TABLE {$p}notes (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  object_type varchar(20) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  note_type varchar(30) NOT NULL DEFAULT 'comment',
  visibility varchar(10) NOT NULL DEFAULT 'shared',
  content longtext NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY object (object_type,object_id),
  KEY user_id (user_id)
) {$charset};",
			'reviews'           => "CREATE TABLE {$p}reviews (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  assignment_id bigint(20) unsigned NOT NULL DEFAULT 0,
  round int(10) unsigned NOT NULL DEFAULT 1,
  submitted_by bigint(20) unsigned NOT NULL DEFAULT 0,
  submitted_at datetime NOT NULL,
  reviewer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  review_started_at datetime NULL DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'pending',
  decision_by bigint(20) unsigned NOT NULL DEFAULT 0,
  decided_at datetime NULL DEFAULT NULL,
  comment longtext NULL,
  PRIMARY KEY  (id),
  KEY post_id (post_id),
  KEY reviewer_status (reviewer_id,status),
  KEY status (status),
  KEY decided_at (decided_at)
) {$charset};",
			'revision_requests' => "CREATE TABLE {$p}revision_requests (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  review_id bigint(20) unsigned NOT NULL DEFAULT 0,
  assignment_id bigint(20) unsigned NOT NULL DEFAULT 0,
  requested_by bigint(20) unsigned NOT NULL DEFAULT 0,
  requested_to bigint(20) unsigned NOT NULL DEFAULT 0,
  summary varchar(255) NOT NULL DEFAULT '',
  instructions longtext NOT NULL,
  deadline datetime NULL DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'open',
  response longtext NULL,
  responded_at datetime NULL DEFAULT NULL,
  resolved_by bigint(20) unsigned NOT NULL DEFAULT 0,
  resolved_at datetime NULL DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY post_id (post_id),
  KEY status (status),
  KEY requested_to (requested_to),
  KEY created_at (created_at)
) {$charset};",
			'activity'          => "CREATE TABLE {$p}activity (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(64) NOT NULL DEFAULT '',
  object_type varchar(20) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  details longtext NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY action (action),
  KEY object (object_type,object_id),
  KEY post_id (post_id),
  KEY user_id (user_id),
  KEY created_at (created_at)
) {$charset};",
			'corrections'       => "CREATE TABLE {$p}corrections (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  editor_id bigint(20) unsigned NOT NULL DEFAULT 0,
  reason varchar(40) NOT NULL DEFAULT '',
  description longtext NOT NULL,
  is_public tinyint(1) unsigned NOT NULL DEFAULT 0,
  previous_published datetime NULL DEFAULT NULL,
  previous_modified datetime NULL DEFAULT NULL,
  updated_modified datetime NULL DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY post_id (post_id),
  KEY created_at (created_at)
) {$charset};",
			'notifications'     => "CREATE TABLE {$p}notifications (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  event varchar(40) NOT NULL DEFAULT '',
  title varchar(255) NOT NULL DEFAULT '',
  message text NULL,
  object_type varchar(20) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  dedupe_key varchar(191) NOT NULL DEFAULT '',
  is_read tinyint(1) unsigned NOT NULL DEFAULT 0,
  emailed tinyint(1) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY user_read (user_id,is_read),
  KEY user_dedupe (user_id,dedupe_key),
  KEY created_at (created_at)
) {$charset};",
		);
	}
}
