#!/usr/bin/env bash
# Local WordPress (SQLite, PHP built-in server) for testing the plugin.
# Usage: scripts/wp-local/setup.sh <dir-with-wordpress.zip-and-sqlite.zip> [port]
# Downloads: https://wordpress.org/latest.zip and
#            https://downloads.wordpress.org/plugin/sqlite-database-integration.latest-stable.zip
set -euo pipefail
SRC="$(cd "$1" && pwd)"; PORT="${2:-8089}"
HERE="$(cd "$(dirname "$0")" && pwd)"; ROOT="$(cd "$HERE/../.." && pwd)"
SITE="$SRC/site"
rm -rf "$SITE"; mkdir -p "$SITE"
unzip -q "$SRC/wp.zip" -d "$SITE"
WP="$SITE/wordpress"
unzip -q "$SRC/sqlite.zip" -d "$WP/wp-content/plugins/"
SQ="$WP/wp-content/plugins/sqlite-database-integration"
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$SQ#" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" "$SQ/db.copy" > "$WP/wp-content/db.php"
cat > "$WP/wp-config.php" <<PHP
<?php
define('DB_NAME','wp'); define('DB_USER','x'); define('DB_PASSWORD','x'); define('DB_HOST','localhost');
define('DB_CHARSET','utf8mb4'); define('DB_COLLATE','');
define('DB_DIR', __DIR__ . '/wp-content/database/'); define('DB_FILE','.ht.sqlite');
\$table_prefix = 'wp_';
define('WP_DEBUG', true); define('WP_DEBUG_LOG', true); define('WP_DEBUG_DISPLAY', false);
define('WP_HOME','http://localhost:$PORT'); define('WP_SITEURL','http://localhost:$PORT');
define('WP_ENVIRONMENT_TYPE','local');
define('DISABLE_WP_CRON', true);
if ( ! defined('ABSPATH') ) define('ABSPATH', __DIR__ . '/');
require_once ABSPATH . 'wp-settings.php';
PHP
mkdir -p "$WP/wp-content/mu-plugins"
cp "$HERE/mail-catcher.php" "$WP/wp-content/mu-plugins/"
node "$ROOT/scripts/build-wp-plugin.mjs" >/dev/null
ln -s "$ROOT/out/wp/finomes-social-plan" "$WP/wp-content/plugins/finomes-social-plan"
cp "$HERE/router.php" "$WP/router.php"
php "$HERE/install.php" "$WP"
echo "$WP"
