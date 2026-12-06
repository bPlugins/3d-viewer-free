#!/usr/bin/env bash
# Clean-install test: the built plugin on a fresh WordPress (Playground) with WP_DEBUG on.
#
#   tests/wporg/run.sh <plugin-dir> [php-version]
#
# Activates the plugin from wp-admin, opens its screens and a page with a viewer, and fails on
# any PHP notice (shown, as WP_DEBUG_DISPLAY is on, or logged), unexpected activation output, a missing
# plugin file, JS errors or requests to other hosts.

set -euo pipefail
PLUGIN_DIR="$(cd "${1:?usage: tests/wporg/run.sh <plugin-dir> [php]}" && pwd)"
PHP="${2:-8.3}"
HERE="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$HERE/../.." && pwd)"
PORT="${WPORG_PORT:-9400}"
OUT="${WPORG_OUT:-$ROOT/tests/wporg/out}"

rm -rf "$OUT" && mkdir -p "$OUT"

# Playground ignores --php unless the blueprint pins it too.
BLUEPRINT="$OUT/blueprint.json"
node -e 'const fs=require("fs");const b=JSON.parse(fs.readFileSync(process.argv[1],"utf8"));b.preferredVersions={php:process.argv[3],wp:"latest"};fs.writeFileSync(process.argv[2],JSON.stringify(b,null,2));' \
	"$HERE/blueprint.json" "$BLUEPRINT" "$PHP"

"$ROOT/node_modules/.bin/wp-playground-cli" server \
	--php="$PHP" --wp=latest --port="$PORT" \
	--mount="$PLUGIN_DIR:/wordpress/wp-content/plugins/3d-viewer" \
	--mount="$HERE/fixtures:/wordpress/wp-content/uploads/ci" \
	--mount="$OUT:/wordpress/wp-content/ci-out" \
	--blueprint="$BLUEPRINT" \
	--verbosity=quiet > "$OUT/server.log" 2>&1 &
SERVER=$!
trap 'kill $SERVER 2>/dev/null || true' EXIT

for _ in $(seq 1 120); do
	if [ -f "$OUT/seed.txt" ] && curl -s -o /dev/null "http://127.0.0.1:$PORT/wp-login.php"; then break; fi
	if ! kill -0 $SERVER 2>/dev/null; then cat "$OUT/server.log"; exit 1; fi
	sleep 2
done
[ -f "$OUT/seed.txt" ] || { echo "Playground did not start"; cat "$OUT/server.log"; exit 1; }
grep -q "^php=$PHP\." "$OUT/seed.txt" || { echo "::error::expected PHP $PHP, got $(grep '^php=' "$OUT/seed.txt")"; exit 1; }
echo "running on $(grep '^php=' "$OUT/seed.txt")"

WPORG_URL="http://127.0.0.1:$PORT" WPORG_OUT="$OUT" WPORG_PLUGIN_DIR="$PLUGIN_DIR" \
	"$ROOT/node_modules/.bin/playwright" test -c "$HERE/playwright.config.ts"
