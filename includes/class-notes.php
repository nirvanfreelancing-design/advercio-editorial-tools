<?php
/**
 * Editorial notes and comments storage.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Notes attached to assignments or articles. Notes are never exposed to the
 * public: they are only rendered in wp-admin and through authenticated REST
 * endpoints. Private notes are only returned to users with
 * aet_view_private_notes.
 */
final class Notes {

	/**
	 * Insert a note.
	 *
	 * @param string $object_type assignment|post.
	 * @param int    $object_id   Object ID.
	 * @param string $content     Content (sanitized here).
	 * @param string $note_type   comment|progress|review|private.
	 * @param string $visibility  shared|private.
	 * @param int    $user_id     Author (default current user).
	 */
	public static function add( string $object_type, int $object_id, string $content, string $note_type = 'comment', string $visibility = 'shared', int $user_id = 0 ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			Installer::table( 'notes' ),
			array(
				'object_type' => sanitize_key( $object_type ),
				'object_id'   => $object_id,
				'user_id'     => $user_id > 0 ? $user_id : get_current_user_id(),
				'note_type'   => sanitize_key( $note_type ),
				'visibility'  => 'private' === $visibility ? 'private' : 'shared',
				'content'     => wp_kses_post( $content ),
				'created_at'  => Util::now(),
			),
			array( '%s', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Notes visible to the current user.
	 *
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object ID.
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_object( string $object_type, int $object_id ): array {
		global $wpdb;
		$table = Installer::table( 'notes' );
		$sql   = "SELECT * FROM {$table} WHERE object_type = %s AND object_id = %d";
		if ( ! current_user_can( 'aet_view_private_notes' ) ) {
			$sql .= " AND visibility = 'shared'";
		}
		$sql .= ' ORDER BY created_at ASC, id ASC';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $object_type, $object_id ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Note shaped for REST/JSON output.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	public static function to_array( array $row ): array {
		return array(
			'id'         => (int) $row['id'],
			'type'       => (string) $row['note_type'],
			'visibility' => (string) $row['visibility'],
			'author'     => Util::user_name( (int) $row['user_id'] ),
			'content'    => wp_kses_post( (string) $row['content'] ),
			'created_at' => (string) $row['created_at'],
			'created'    => Util::utc_to_local( (string) $row['created_at'] ),
		);
	}
}
