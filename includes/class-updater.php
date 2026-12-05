<?php
/**
 * GitHub release updates via Plugin Update Checker.
 *
 * @package Advercio\EditorialTools
 */

declare( strict_types=1 );

namespace Advercio\EditorialTools;

defined( 'ABSPATH' ) || exit;

/**
 * Connects WordPress's update system to GitHub Releases of this repository.
 *
 * Release ZIPs must contain a single top-level folder named
 * `advercio-editorial-tools/` (built by .github/workflows/release.yml) and be
 * attached to the release as `advercio-editorial-tools.zip`.
 *
 * For a private repository, define AET_GITHUB_TOKEN in wp-config.php. No
 * credentials are ever stored in plugin code.
 */
final class Updater {

	public const DEFAULT_REPOSITORY = 'https://github.com/nirvanfreelancing-design/advercio-editorial-tools/';

	/**
	 * Update checker instance.
	 *
	 * @var object|null
	 */
	private static ?object $checker = null;

	/**
	 * Boot the update checker if the library is bundled.
	 */
	public static function init(): void {
		$factory = '\\YahnisElsts\\PluginUpdateChecker\\v5\\PucFactory';
		if ( ! class_exists( $factory ) ) {
			return;
		}

		/**
		 * Filter the GitHub repository used for updates.
		 *
		 * @param string $url Repository URL.
		 */
		$repository = (string) apply_filters( 'aet_update_repository', self::DEFAULT_REPOSITORY );
		if ( '' === $repository ) {
			return;
		}

		self::$checker = $factory::buildUpdateChecker( $repository, PLUGIN_FILE, SLUG );

		$api = method_exists( self::$checker, 'getVcsApi' ) ? self::$checker->getVcsApi() : null;
		if ( $api && method_exists( $api, 'enableReleaseAssets' ) ) {
			$api->enableReleaseAssets( '/' . preg_quote( SLUG, '/' ) . '(-[0-9.]+)?\.zip($|[?&#])/i' );
		}
		if ( method_exists( self::$checker, 'setBranch' ) ) {
			self::$checker->setBranch( (string) apply_filters( 'aet_update_branch', 'main' ) );
		}
		// Optional token for private repositories, defined in wp-config.php only — never shipped in code.
		$token = defined( 'AET_GITHUB_TOKEN' ) ? constant( 'AET_GITHUB_TOKEN' ) : '';
		if ( is_string( $token ) && '' !== $token && method_exists( self::$checker, 'setAuthentication' ) ) {
			self::$checker->setAuthentication( $token );
		}
	}

	/**
	 * Whether the update checker is active.
	 */
	public static function is_active(): bool {
		return null !== self::$checker;
	}
}
