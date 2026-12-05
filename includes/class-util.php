<?php
/**
 * Shared helpers.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Date, sanitization and formatting helpers.
 */
final class Util {

	public const DB_FORMAT = 'Y-m-d H:i:s';

	/**
	 * Current UTC time in DB format.
	 */
	public static function now(): string {
		return gmdate( self::DB_FORMAT );
	}

	/**
	 * Convert a site-local datetime string (e.g. from <input type="datetime-local">)
	 * into a UTC DB datetime. Returns null for empty/invalid input.
	 *
	 * @param mixed $local Local datetime.
	 */
	public static function local_to_utc( $local ): ?string {
		if ( ! is_string( $local ) ) {
			return null;
		}
		$local = trim( $local );
		if ( '' === $local ) {
			return null;
		}
		$local = str_replace( 'T', ' ', $local );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $local ) ) {
			$local .= ' 23:59:00';
		} elseif ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $local ) ) {
			$local .= ':00';
		}
		$date = \DateTimeImmutable::createFromFormat( self::DB_FORMAT, $local, wp_timezone() );
		if ( false === $date || $date->format( self::DB_FORMAT ) !== $local ) {
			return null;
		}
		return $date->setTimezone( new \DateTimeZone( 'UTC' ) )->format( self::DB_FORMAT );
	}

	/**
	 * Convert a UTC DB datetime to a site-local string in the given format.
	 *
	 * @param string|null $utc    UTC datetime.
	 * @param string      $format PHP date format; empty = site date + time format.
	 */
	public static function utc_to_local( ?string $utc, string $format = '' ): string {
		if ( null === $utc || '' === $utc || str_starts_with( $utc, '0000' ) ) {
			return '';
		}
		$ts = strtotime( $utc . ' UTC' );
		if ( false === $ts ) {
			return '';
		}
		if ( '' === $format ) {
			$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		}
		return wp_date( $format, $ts );
	}

	/**
	 * Value for a datetime-local input.
	 *
	 * @param string|null $utc UTC datetime.
	 */
	public static function input_value( ?string $utc ): string {
		return self::utc_to_local( $utc, 'Y-m-d\TH:i' );
	}

	/**
	 * Whether a UTC deadline is in the past.
	 *
	 * @param string|null $utc UTC datetime.
	 * @param int|null    $now Unix time override.
	 */
	public static function is_past( ?string $utc, ?int $now = null ): bool {
		if ( null === $utc || '' === $utc ) {
			return false;
		}
		$ts = strtotime( $utc . ' UTC' );
		return false !== $ts && $ts < ( $now ?? time() );
	}

	/**
	 * Human-friendly relative time ("3 hours ago" / "in 2 days").
	 *
	 * @param string|null $utc UTC datetime.
	 */
	public static function relative( ?string $utc ): string {
		if ( null === $utc || '' === $utc ) {
			return '';
		}
		$ts = strtotime( $utc . ' UTC' );
		if ( false === $ts ) {
			return '';
		}
		$diff = human_time_diff( $ts, time() );
		/* translators: %s: human time difference. */
		return $ts < time() ? sprintf( __( '%s ago', 'advercio-editorial-tools' ), $diff ) : sprintf( __( 'in %s', 'advercio-editorial-tools' ), $diff );
	}

	/**
	 * Display name for a user ID.
	 *
	 * @param int $user_id User ID.
	 */
	public static function user_name( int $user_id ): string {
		if ( $user_id <= 0 ) {
			return __( 'System', 'advercio-editorial-tools' );
		}
		$user = get_userdata( $user_id );
		return $user ? $user->display_name : __( 'Deleted user', 'advercio-editorial-tools' );
	}

	/**
	 * Sanitize a list of URLs (newline/array input), keeping http(s) only.
	 *
	 * @param mixed $raw Input.
	 * @return string[]
	 */
	public static function sanitize_urls( $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/\r\n|\r|\n/', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $url ) {
			$url = esc_url_raw( trim( (string) $url ), array( 'http', 'https' ) );
			if ( '' !== $url ) {
				$out[] = $url;
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, 20 );
	}

	/**
	 * Sanitize a list of positive integer IDs.
	 *
	 * @param mixed $raw Input (array or comma-separated string).
	 * @return int[]
	 */
	public static function sanitize_ids( $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = explode( ',', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'absint', $raw ) ) ) );
	}

	/**
	 * Decode a JSON list column.
	 *
	 * @param mixed $json JSON string.
	 * @return mixed[]
	 */
	public static function json_list( $json ): array {
		if ( ! is_string( $json ) || '' === $json ) {
			return array();
		}
		$data = json_decode( $json, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Neutralise spreadsheet formula injection in a CSV cell.
	 *
	 * @param mixed $value Cell value.
	 */
	public static function csv_cell( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}
		return $value;
	}

	/**
	 * Read an integer from the query string (read-only display filters).
	 *
	 * @param string $key Key.
	 */
	public static function query_int( string $key ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter value.
		return isset( $_GET[ $key ] ) ? absint( wp_unslash( $_GET[ $key ] ) ) : 0;
	}

	/**
	 * Read a key-like string from the query string (read-only display filters).
	 *
	 * @param string $key Key.
	 */
	public static function query_key( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter value.
		return isset( $_GET[ $key ] ) ? sanitize_key( wp_unslash( $_GET[ $key ] ) ) : '';
	}

	/**
	 * Read a Y-m-d date from the query string.
	 *
	 * @param string $key Key.
	 */
	public static function query_date( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter value.
		$val = isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		return self::valid_date( $val ) ? $val : '';
	}

	/**
	 * Whether a string is a valid Y-m-d date.
	 *
	 * @param string $date Date.
	 */
	public static function valid_date( string $date ): bool {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return false;
		}
		[ $y, $m, $d ] = array_map( 'intval', explode( '-', $date ) );
		return checkdate( $m, $d, $y );
	}

	/**
	 * Convert a local Y-m-d range to UTC datetime bounds.
	 *
	 * @param string $from Local Y-m-d or ''.
	 * @param string $to   Local Y-m-d or ''.
	 * @return array{0:?string,1:?string}
	 */
	public static function local_range_to_utc( string $from, string $to ): array {
		$start = self::valid_date( $from ) ? self::local_to_utc( $from . ' 00:00:00' ) : null;
		$end   = self::valid_date( $to ) ? self::local_to_utc( $to . ' 23:59:59' ) : null;
		return array( $start, $end );
	}
}
