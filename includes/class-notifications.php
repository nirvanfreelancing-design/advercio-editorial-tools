<?php
/**
 * In-dashboard and email notifications.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Notifications only ever go to registered users involved in the editorial
 * work (never to public visitors). Duplicate notifications are suppressed with
 * a per-user dedupe key and window.
 */
final class Notifications {

	public const PREFS_META    = 'aet_notification_prefs';
	public const DEDUPE_WINDOW = 12 * HOUR_IN_SECONDS;

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'show_user_profile', array( self::class, 'render_preferences' ) );
		add_action( 'edit_user_profile', array( self::class, 'render_preferences' ) );
		add_action( 'personal_options_update', array( self::class, 'save_preferences' ) );
		add_action( 'edit_user_profile_update', array( self::class, 'save_preferences' ) );
		add_action( 'admin_bar_menu', array( self::class, 'admin_bar' ), 90 );
	}

	/**
	 * Notify users.
	 *
	 * @param int[]  $user_ids    Recipients.
	 * @param string $event       Event key.
	 * @param string $title       Title.
	 * @param string $message     Plain-text message.
	 * @param string $object_type assignment|post.
	 * @param int    $object_id   Object ID.
	 * @param string $dedupe_key  Dedupe key ('' = derived from content).
	 * @return int Number of notifications created.
	 */
	public static function notify( array $user_ids, string $event, string $title, string $message, string $object_type = '', int $object_id = 0, string $dedupe_key = '' ): int {
		$recipients = self::recipients( $user_ids, get_current_user_id() );
		if ( ! $recipients || (int) get_option( Installer::DB_OPTION, 0 ) < 1 ) {
			return 0;
		}

		/**
		 * Filter notification recipients.
		 *
		 * @param int[]  $recipients User IDs.
		 * @param string $event      Event key.
		 * @param string $object_type Object type.
		 * @param int    $object_id  Object ID.
		 */
		$recipients = array_map( 'intval', (array) apply_filters( 'aet_notification_recipients', $recipients, $event, $object_type, $object_id ) );

		$key     = '' !== $dedupe_key ? $dedupe_key : $event . ':' . $object_type . ':' . $object_id . ':' . md5( $title . "\n" . $message );
		$key     = substr( $key, 0, 191 );
		$created = 0;
		foreach ( $recipients as $user_id ) {
			if ( self::is_duplicate( $user_id, $key ) ) {
				continue;
			}
			$id = self::store( $user_id, $event, $title, $message, $object_type, $object_id, $key );
			if ( ! $id ) {
				continue;
			}
			++$created;
			if ( self::wants_email( $user_id, $event ) ) {
				self::send_email( $id, $user_id, $title, $message, $object_type, $object_id );
			}
		}
		return $created;
	}

	/**
	 * Normalise recipients: unique, existing, excluding the acting user.
	 *
	 * @param int[] $user_ids Candidate IDs.
	 * @param int   $actor    Acting user.
	 * @return int[]
	 */
	public static function recipients( array $user_ids, int $actor ): array {
		$out = array();
		foreach ( $user_ids as $id ) {
			$id = (int) $id;
			if ( $id <= 0 || $id === $actor || in_array( $id, $out, true ) ) {
				continue;
			}
			$out[] = $id;
		}
		return array_values( array_filter( $out, static fn( $id ) => false !== get_userdata( $id ) ) );
	}

	/**
	 * Whether the same notification was sent recently.
	 *
	 * @param int    $user_id User.
	 * @param string $key     Dedupe key.
	 */
	private static function is_duplicate( int $user_id, string $key ): bool {
		global $wpdb;
		$table = Installer::table( 'notifications' );
		$since = gmdate( Util::DB_FORMAT, time() - self::DEDUPE_WINDOW );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE user_id = %d AND dedupe_key = %s AND created_at >= %s LIMIT 1", $user_id, $key, $since ) );
	}

	/**
	 * Whether a notification with this key was ever sent to the user.
	 *
	 * @param int    $user_id User.
	 * @param string $key     Dedupe key.
	 */
	public static function ever_sent( int $user_id, string $key ): bool {
		global $wpdb;
		$table = Installer::table( 'notifications' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE user_id = %d AND dedupe_key = %s LIMIT 1", $user_id, $key ) );
	}

	/**
	 * Insert a notification row.
	 *
	 * @param int    $user_id     User.
	 * @param string $event       Event.
	 * @param string $title       Title.
	 * @param string $message     Message.
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object ID.
	 * @param string $key         Dedupe key.
	 */
	private static function store( int $user_id, string $event, string $title, string $message, string $object_type, int $object_id, string $key ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert(
			Installer::table( 'notifications' ),
			array(
				'user_id'     => $user_id,
				'event'       => sanitize_key( $event ),
				'title'       => mb_substr( sanitize_text_field( $title ), 0, 255 ),
				'message'     => sanitize_textarea_field( $message ),
				'object_type' => sanitize_key( $object_type ),
				'object_id'   => $object_id,
				'dedupe_key'  => $key,
				'is_read'     => 0,
				'emailed'     => 0,
				'created_at'  => Util::now(),
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Default per-user preferences (all enabled events on).
	 *
	 * @param int $user_id User.
	 * @return array<string,bool>
	 */
	public static function preferences( int $user_id ): array {
		$stored = get_user_meta( $user_id, self::PREFS_META, true );
		$stored = is_array( $stored ) ? $stored : array();
		$out    = array();
		foreach ( array_keys( Settings::notification_events() ) as $event ) {
			$out[ $event ] = array_key_exists( $event, $stored ) ? (bool) $stored[ $event ] : true;
		}
		return $out;
	}

	/**
	 * Whether a user should get an email for an event.
	 *
	 * @param int    $user_id User.
	 * @param string $event   Event.
	 */
	public static function wants_email( int $user_id, string $event ): bool {
		if ( ! Settings::get( 'email_enabled', true ) ) {
			return false;
		}
		if ( ! in_array( $event, (array) Settings::get( 'email_events', array() ), true ) ) {
			return false;
		}
		$prefs = self::preferences( $user_id );
		return $prefs[ $event ] ?? true;
	}

	/**
	 * Send an email via wp_mail().
	 *
	 * @param int    $notification_id Notification ID.
	 * @param int    $user_id         User.
	 * @param string $title           Title.
	 * @param string $message         Message.
	 * @param string $object_type     Object type.
	 * @param int    $object_id       Object ID.
	 */
	private static function send_email( int $notification_id, int $user_id, string $title, string $message, string $object_type, int $object_id ): void {
		global $wpdb;
		$user = get_userdata( $user_id );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return;
		}
		$site    = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$subject = sprintf( '[%s] %s', $site, $title );
		$link    = self::link( $object_type, $object_id );
		$body    = $message;
		if ( '' !== $link ) {
			$body .= "\n\n" . $link;
		}
		$body .= "\n\n" . sprintf(
			/* translators: %s: profile URL. */
			__( 'You receive this because you are part of this editorial workflow. Manage email preferences: %s', 'advercio-editorial-tools' ),
			admin_url( 'profile.php#aet-notification-prefs' )
		);

		/**
		 * Filter outgoing notification email.
		 *
		 * @param array $email   to, subject, message, headers.
		 * @param int   $user_id Recipient.
		 */
		$email = apply_filters(
			'aet_notification_email',
			array(
				'to'      => $user->user_email,
				'subject' => $subject,
				'message' => $body,
				'headers' => array( 'Content-Type: text/plain; charset=UTF-8' ),
			),
			$user_id
		);
		if ( ! is_array( $email ) || empty( $email['to'] ) ) {
			return;
		}
		$sent = wp_mail( $email['to'], (string) $email['subject'], (string) $email['message'], $email['headers'] ?? array() );
		if ( $sent ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( Installer::table( 'notifications' ), array( 'emailed' => 1 ), array( 'id' => $notification_id ) );
		}
	}

	/**
	 * Admin link for an object.
	 *
	 * @param string $object_type Type.
	 * @param int    $object_id   ID.
	 */
	public static function link( string $object_type, int $object_id ): string {
		if ( 'assignment' === $object_type && $object_id > 0 ) {
			return Assignments::url( $object_id );
		}
		if ( 'post' === $object_type && $object_id > 0 ) {
			return admin_url( 'post.php?post=' . $object_id . '&action=edit' );
		}
		return '';
	}

	/**
	 * Notifications for a user.
	 *
	 * @param int  $user_id     User.
	 * @param bool $unread_only Only unread.
	 * @param int  $limit       Limit.
	 * @param int  $offset      Offset.
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_user( int $user_id, bool $unread_only = false, int $limit = 20, int $offset = 0 ): array {
		global $wpdb;
		$table = Installer::table( 'notifications' );
		$sql   = "SELECT * FROM {$table} WHERE user_id = %d";
		if ( $unread_only ) {
			$sql .= ' AND is_read = 0';
		}
		$sql .= ' ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $user_id, max( 1, min( 100, $limit ) ), max( 0, $offset ) ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Unread count.
	 *
	 * @param int $user_id User.
	 */
	public static function unread_count( int $user_id ): int {
		global $wpdb;
		if ( (int) get_option( Installer::DB_OPTION, 0 ) < 1 ) {
			return 0;
		}
		$table = Installer::table( 'notifications' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND is_read = 0", $user_id ) );
	}

	/**
	 * Mark notifications read. Only the owner's notifications are affected.
	 *
	 * @param int        $user_id User.
	 * @param int[]|null $ids     IDs (null = all).
	 */
	public static function mark_read( int $user_id, ?array $ids = null ): int {
		global $wpdb;
		$table = Installer::table( 'notifications' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic WHERE built only from fixed column names and placeholders.
		if ( null === $ids ) {
			return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET is_read = 1 WHERE user_id = %d AND is_read = 0", $user_id ) );
		}
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET is_read = 1 WHERE user_id = %d AND id IN ({$in})", array_merge( array( $user_id ), $ids ) ) );
		// phpcs:enable
	}

	/**
	 * Notification shaped for JSON.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	public static function to_array( array $row ): array {
		return array(
			'id'       => (int) $row['id'],
			'event'    => (string) $row['event'],
			'title'    => (string) $row['title'],
			'message'  => (string) $row['message'],
			'link'     => self::link( (string) $row['object_type'], (int) $row['object_id'] ),
			'is_read'  => (bool) (int) $row['is_read'],
			'created'  => Util::utc_to_local( (string) $row['created_at'] ),
			'relative' => Util::relative( (string) $row['created_at'] ),
		);
	}

	/**
	 * Delete read notifications older than the retention period.
	 */
	public static function purge(): int {
		global $wpdb;
		$days = (int) Settings::get( 'notification_retention_days', 90 );
		if ( $days <= 0 ) {
			return 0;
		}
		$table  = Installer::table( 'notifications' );
		$cutoff = gmdate( Util::DB_FORMAT, time() - $days * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE is_read = 1 AND created_at < %s", $cutoff ) );
	}

	/**
	 * Preferences on the user profile screen.
	 *
	 * @param \WP_User $user User being edited.
	 */
	public static function render_preferences( $user ): void {
		if ( ! $user instanceof \WP_User || ! user_can( $user, 'aet_view_dashboard' ) || ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		$prefs   = self::preferences( (int) $user->ID );
		$enabled = (array) Settings::get( 'email_events', array() );
		wp_nonce_field( 'aet_prefs_' . $user->ID, '_aet_prefs_nonce' );
		echo '<h2 id="aet-notification-prefs">' . esc_html__( 'Editorial email notifications', 'advercio-editorial-tools' ) . '</h2>';
		if ( ! Settings::get( 'email_enabled', true ) ) {
			echo '<p class="description">' . esc_html__( 'Email notifications are currently turned off for the whole site. In-dashboard notifications are still shown.', 'advercio-editorial-tools' ) . '</p>';
			return;
		}
		echo '<table class="form-table" role="presentation"><tr><th scope="row">' . esc_html__( 'Email me when', 'advercio-editorial-tools' ) . '</th><td><fieldset>';
		foreach ( Settings::notification_events() as $event => $label ) {
			if ( ! in_array( $event, $enabled, true ) ) {
				continue;
			}
			printf(
				'<label><input type="checkbox" name="aet_prefs[%1$s]" value="1" %2$s> %3$s</label><br>',
				esc_attr( $event ),
				checked( $prefs[ $event ] ?? true, true, false ),
				esc_html( $label )
			);
		}
		echo '<input type="hidden" name="aet_prefs[__present]" value="1"></fieldset></td></tr></table>';
	}

	/**
	 * Save preferences.
	 *
	 * @param int $user_id User being edited.
	 */
	public static function save_preferences( $user_id ): void {
		$user_id = (int) $user_id;
		if ( ! isset( $_POST['_aet_prefs_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_aet_prefs_nonce'] ) ), 'aet_prefs_' . $user_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_user', $user_id ) || ! isset( $_POST['aet_prefs'] ) || ! is_array( $_POST['aet_prefs'] ) ) {
			return;
		}
		$raw   = array_map( 'sanitize_text_field', wp_unslash( $_POST['aet_prefs'] ) );
		$prefs = self::preferences( $user_id );
		foreach ( (array) Settings::get( 'email_events', array() ) as $event ) {
			$prefs[ $event ] = ! empty( $raw[ $event ] );
		}
		update_user_meta( $user_id, self::PREFS_META, $prefs );
	}

	/**
	 * Unread badge in the admin bar.
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar( $bar ): void {
		if ( ! is_user_logged_in() || ! current_user_can( 'aet_view_dashboard' ) ) {
			return;
		}
		$count = self::unread_count( get_current_user_id() );
		$bar->add_node(
			array(
				'id'    => 'aet-notifications',
				'title' => '<span class="ab-icon dashicons dashicons-megaphone" aria-hidden="true"></span><span class="ab-label">' . (int) $count . '</span><span class="screen-reader-text">' . esc_html__( 'Unread editorial notifications', 'advercio-editorial-tools' ) . '</span>',
				'href'  => admin_url( 'admin.php?page=aet-notifications' ),
			)
		);
	}
}
