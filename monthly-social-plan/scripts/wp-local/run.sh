#!/usr/bin/env bash
# Fresh local WordPress + plugin, then the end-to-end test.
# Usage: scripts/wp-local/run.sh <dir-with-wp.zip-and-sqlite.zip> [port] [--shots dir]
set -uo pipefail
SRC="$(cd "$1" && pwd)"; PORT="${2:-8089}"; shift 2 || true
HERE="$(cd "$(dirname "$0")" && pwd)"
pkill -f "php -S localhost:$PORT" 2>/dev/null; sleep 0.5
WP="$("$HERE/setup.sh" "$SRC" "$PORT" | tail -1)"
( cd "$WP" && PHP_CLI_SERVER_WORKERS=4 php -S "localhost:$PORT" router.php > "$SRC/php-server.log" 2>&1 ) &
SERVER=$!
for i in $(seq 1 40); do curl -s -o /dev/null "http://localhost:$PORT/wp-login.php" && break; sleep 0.25; done
node "$HERE/e2e.mjs" "$WP" "$PORT" "$@"; CODE=$?
pkill -f "php -S localhost:$PORT" 2>/dev/null; wait $SERVER 2>/dev/null
exit $CODE
