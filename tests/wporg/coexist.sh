#!/usr/bin/env bash
# Free + Premium coexistence: with a plugin whose main file is 3d-viewer-premium.php active, free must stay
# idle in BOTH load orders (Premium folder sorting before and after 3d-viewer/), and take over again once
# Premium is deactivated. Uses a stub (Premium is a private repo); free detects Premium by that file name.
#
#   tests/wporg/coexist.sh <plugin-dir> [php-version]
set -euo pipefail
PLUGIN_DIR="$(cd "${1:?usage: tests/wporg/coexist.sh <plugin-dir> [php]}" && pwd)"
PHP="${2:-7.4}"
HERE="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$HERE/../.." && pwd)"
OUT="${WPORG_OUT:-$ROOT/tests/wporg/out}/coexist"
rm -rf "$OUT" && mkdir -p "$OUT"
FAIL=0

run() { # order folder
	local order="$1" folder="$2" bp="$OUT/blueprint-$1.json"
	cat > "$bp" <<JSON
{
  "preferredVersions": { "php": "$PHP", "wp": "latest" },
  "steps": [
    { "step": "runPHP", "code": "<?php file_put_contents('/ci-out/php-$order.txt', PHP_VERSION);" },
    { "step": "runPHP", "code": "<?php require '/wordpress/wp-load.php'; require_once ABSPATH . 'wp-admin/includes/plugin.php'; activate_plugin('3d-viewer/3d-viewer.php', '', false, true); activate_plugin('$folder/3d-viewer-premium.php', '', false, true);" },
    { "step": "runPHP", "code": "<?php define('COEXIST_LABEL', '$order-both'); require '/coexist-inspect.php';" },
    { "step": "runPHP", "code": "<?php require '/wordpress/wp-load.php'; require_once ABSPATH . 'wp-admin/includes/plugin.php'; deactivate_plugins('$folder/3d-viewer-premium.php', true);" },
    { "step": "runPHP", "code": "<?php define('COEXIST_LABEL', '$order-free'); require '/coexist-inspect.php';" }
  ]
}
JSON
	"$ROOT/node_modules/.bin/wp-playground-cli" run-blueprint \
		--php="$PHP" --wp=latest \
		--mount="$PLUGIN_DIR:/wordpress/wp-content/plugins/3d-viewer" \
		--mount="$HERE/premium-stub:/wordpress/wp-content/plugins/$folder" \
		--mount="$HERE/coexist-inspect.php:/coexist-inspect.php" \
		--mount="$OUT:/ci-out" \
		--define-bool WP_DEBUG true --define-bool WP_DEBUG_DISPLAY false --define WP_DEBUG_LOG "/ci-out/debug-$order.log" \
		--blueprint="$bp" > "$OUT/run-$order.log" 2>&1 || { echo "::error::Playground run failed ($order)"; cat "$OUT/run-$order.log"; FAIL=1; return; }
}

expect() { # label key value
	local f="$OUT/state-$1.json"
	if [ ! -f "$f" ]; then echo "::error::missing $f"; FAIL=1; return; fi
	if grep -qE "\"$2\": $3" "$f"; then echo "ok   $1 $2=$3"; else echo "::error::$1: expected $2=$3"; cat "$f"; FAIL=1; fi
}

run pro-first 3d-viewer-premium      # "3d-viewer-premium/" sorts before "3d-viewer/"
run free-first zz-3d-viewer-premium  # a renamed folder that sorts after it

for order in pro-first free-first; do
	# Playground ignores --php unless the blueprint pins it; fail if it ran another version.
	ran="$(cat "$OUT/php-$order.txt" 2>/dev/null || echo none)"
	case "$ran" in "$PHP".*) echo "ok   $order php=$ran" ;; *) echo "::error::$order: expected PHP $PHP, got $ran"; FAIL=1 ;; esac
	expect "$order-both" stub_loaded true
	for k in free_booted shortcode block cpt; do expect "$order-both" "$k" false; done
	for k in free_booted shortcode block cpt; do expect "$order-free" "$k" true; done
	if [ -f "$OUT/debug-$order.log" ] && grep -E "wp-content/plugins/3d-viewer/" "$OUT/debug-$order.log"; then
		echo "::error::PHP notices from 3d-viewer ($order)"; FAIL=1
	fi
done
exit $FAIL
