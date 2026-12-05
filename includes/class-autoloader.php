<?php
/**
 * Class autoloader for plugin classes.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Maps Advercio\EditorialTools\Some_Class to includes/class-some-class.php.
 */
final class Autoloader {

	/**
	 * Base directory for class files.
	 *
	 * @var string
	 */
	private static string $base_dir = '';

	/**
	 * Register the autoloader.
	 *
	 * @param string $base_dir Directory that contains class files.
	 */
	public static function register( string $base_dir ): void {
		self::$base_dir = rtrim( $base_dir, '/\\' ) . '/';
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Convert a fully-qualified class name into a file path.
	 *
	 * @param string $class_name Class name.
	 */
	public static function file_for( string $class_name ): ?string {
		$prefix = __NAMESPACE__ . '\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return null;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		if ( '' === $relative || str_contains( $relative, '\\' ) ) {
			return null;
		}
		return 'class-' . strtolower( str_replace( '_', '-', $relative ) ) . '.php';
	}

	/**
	 * Autoload callback.
	 *
	 * @param string $class_name Class name.
	 */
	public static function load( string $class_name ): void {
		$file = self::file_for( $class_name );
		if ( null === $file ) {
			return;
		}
		$path = self::$base_dir . $file;
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
}
