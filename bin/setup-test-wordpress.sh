#!/usr/bin/env bash
# Create a DISPOSABLE WordPress install on SQLite for the integration smoke
# test. Never point this at a real site.
#
# Usage: bin/setup-test-wordpress.sh <target-dir> <plugin-dir>
set -euo pipefail

TARGET="${1:?target directory}"
PLUGIN="$(cd "${2:?plugin directory}" && pwd)"
WP_VERSION="${WP_VERSION:-6.9.4}"
SQLITE_VERSION="${SQLITE_VERSION:-v2.2.23}"

rm -rf "$TARGET"
git clone -q --depth 1 --branch "$WP_VERSION" https://github.com/WordPress/WordPress.git "$TARGET"

TMP="$(mktemp -d)"
git clone -q --depth 1 --branch "$SQLITE_VERSION" https://github.com/WordPress/sqlite-database-integration.git "$TMP/sqlite"
SQLITE_SRC="$TMP/sqlite"
[ -d "$TMP/sqlite/packages/plugin-sqlite-database-integration" ] && SQLITE_SRC="$TMP/sqlite/packages/plugin-sqlite-database-integration"
SQLITE_DEST="$TARGET/wp-content/plugins/sqlite-database-integration"
cp -rL "$SQLITE_SRC" "$SQLITE_DEST"
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$SQLITE_DEST#" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" "$SQLITE_DEST/db.copy" > "$TARGET/wp-content/db.php"
mkdir -p "$TARGET/wp-content/database"

ln -s "$PLUGIN" "$TARGET/wp-content/plugins/advercio-editorial-tools"

cat > "$TARGET/wp-config.php" <<'PHP'
<?php
define( 'DB_NAME', 'wp' ); define( 'DB_USER', '' ); define( 'DB_PASSWORD', '' ); define( 'DB_HOST', '' );
define( 'DB_CHARSET', 'utf8' ); define( 'DB_COLLATE', '' );
define( 'DB_ENGINE', 'sqlite' );
define( 'DB_DIR', __DIR__ . '/wp-content/database/' ); define( 'DB_FILE', 'wp.sqlite' );
foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $k ) { define( $k, 'disposable-test-site-' . $k ); }
$table_prefix = 'wp_';
define( 'WP_DEBUG', true ); define( 'WP_DEBUG_LOG', __DIR__ . '/debug.log' ); define( 'WP_DEBUG_DISPLAY', false );
define( 'DISABLE_WP_CRON', true ); define( 'WP_HTTP_BLOCK_EXTERNAL', true ); define( 'AUTOMATIC_UPDATER_DISABLED', true );
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/' ); }
require_once ABSPATH . 'wp-settings.php';
PHP

php -r '
define( "WP_INSTALLING", true );
$_SERVER["HTTP_HOST"] = "localhost"; $_SERVER["REQUEST_URI"] = "/";
require $argv[1] . "/wp-load.php";
require_once ABSPATH . "wp-admin/includes/upgrade.php";
wp_install( "Editorial Tools Test", "admin", "admin@example.org", false, "", wp_generate_password( 24 ) );
update_option( "timezone_string", "Asia/Kolkata" );
update_option( "permalink_structure", "/%postname%/" );
echo "WordPress ", get_bloginfo( "version" ), " installed (SQLite) in ", $argv[1], "\n";
' "$TARGET"
