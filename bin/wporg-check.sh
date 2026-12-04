#!/usr/bin/env bash
# WordPress.org compliance checks on the built plugin (the unzipped release, not the repo).
# Covers what wp.org's reviewers flagged on bPlugins plugins (Dec 2026) and Plugin Check does not.
#
#   bin/wporg-check.sh <plugin-dir> [--links]
#
# Exit 1 on any error. Prints GitHub annotations when GITHUB_ACTIONS is set.

set -u
DIR="${1:?usage: bin/wporg-check.sh <plugin-dir> [--links]}"
LINKS="${2:-}"
DIR="${DIR%/}"
SLUG="3d-viewer"
ERRORS=0
WARNINGS=0

[ -f "$DIR/$SLUG.php" ] || { echo "Not a $SLUG build: $DIR/$SLUG.php missing"; exit 2; }

annotate() { # level file line message
	local level="$1" file="${2#"$DIR"/}" line="$3" msg="$4"
	if [ -n "${GITHUB_ACTIONS:-}" ]; then
		echo "::$level file=$file,line=$line::$msg"
	else
		echo "[$level] $file:$line $msg"
	fi
	if [ "$level" = error ]; then ERRORS=$((ERRORS + 1)); else WARNINGS=$((WARNINGS + 1)); fi
}

# grep -rn over shipped text files; prints file:line:match. Freemius is an accepted SDK with its own rules.
scan() { # regex [include-globs...]
	local regex="$1"; shift
	local includes=()
	for glob in "$@"; do includes+=(--include="$glob"); done
	grep -rnIoE "${includes[@]}" --exclude-dir=freemius "$regex" "$DIR" 2>/dev/null || true
}

report() { # level message regex [globs...]
	local level="$1" msg="$2" regex="$3"; shift 3
	while IFS= read -r hit; do
		[ -z "$hit" ] && continue
		local file="${hit%%:*}" rest="${hit#*:}"
		local line="${rest%%:*}" match="${rest#*:}"
		annotate "$level" "$file" "$line" "$msg: ${match:0:160}"
	done < <(scan "$regex" "$@")
}

echo "== Remote files (Guideline 8: no CDN-hosted JS, CSS, fonts or libraries)"
report error "Remote asset host" \
	'(https?:)?//(cdn\.jsdelivr\.net|unpkg\.com|cdnjs\.cloudflare\.com|www\.gstatic\.com|fonts\.gstatic\.com|fonts\.googleapis\.com|ajax\.googleapis\.com|code\.jquery\.com|maxcdn\.bootstrapcdn\.com|stackpath\.bootstrapcdn\.com|use\.fontawesome\.com|kit\.fontawesome\.com|cdn\.tailwindcss\.com|rawgit\.com|cdn\.rawgit\.com|checkout\.freemius\.com/checkout\.min\.js)[^"'"'"' )]*' \
	'*.php' '*.js' '*.mjs' '*.css' '*.html' '*.json'

echo "== Locked features (Guideline 5: no licence or plan checks in free code)"
report error "Licence or plan check" \
	'(can_use_premium_code|is_paying(_or_trial)?|is__premium_only|is_plan(_or_trial)?__premium_only|->is_plan\(|is_premium\(\)|premium_only\()' '*.php' '*.js'

echo "== Activation must not change other plugins"
report error "deactivate_plugins() call" 'deactivate_plugins[[:space:]]*\(' '*.php'

echo "== File locations (use plugin_dir_url/plugins_url/plugin_dir_path)"
report error "Hardcoded directory constant" '\b(WP_CONTENT_DIR|WP_CONTENT_URL|WP_PLUGIN_DIR|WP_PLUGIN_URL|WPMU_PLUGIN_DIR)\b' '*.php'
report warning "content_url() builds plugin URLs from wp-content" 'content_url[[:space:]]*\(' '*.php'

echo "== Review links must not be filtered to 5 stars"
report error "Filtered review link" 'reviews/\?filter=[0-9]' '*.php' '*.js' '*.txt'

echo "== Text domains in shipped JS (plugin bundles must use '$SLUG')"
for bundle in "$DIR"/build "$DIR"/3d-viewer-block/build; do
	[ -d "$bundle" ] || continue
	while IFS= read -r hit; do
		[ -z "$hit" ] && continue
		annotate error "${hit%%:*}" 1 "Translation call without a text domain: ${hit#*:}"
	done < <(grep -rnoE --include='*.js' '\.(__|_x)\)\("([^"\\]|\\.){1,60}"\)' "$bundle" | sed 's/:1:/:/' | head -20)
	while IFS= read -r hit; do
		[ -z "$hit" ] && continue
		annotate error "${hit%%:*}" 1 "Foreign text domain: ${hit#*:}"
	done < <(grep -rnoE --include='*.js' '"textdomain": ?"[a-z0-9-]+"|,"(3d-viewer-block|bfields|bp-extension-manager|csf|model-viewer)"\)' "$bundle" | grep -v "\"$SLUG\"" | sed 's/:1:/:/' | sort -u | head -20)
done

echo "== Public AJAX handlers (review each: no option/transient names or TTLs from the request)"
report warning "wp_ajax_nopriv handler" "wp_ajax_nopriv_[A-Za-z0-9_]+" '*.php'

echo "== Readme and headers"
README="$DIR/readme.txt"
MAIN="$DIR/$SLUG.php"
field() { grep -m1 -iE "^[[:space:]*]*$2:" "$1" | sed -E "s/^[[:space:]*]*$2:[[:space:]]*//I" | tr -d '\r' | sed -E 's/[[:space:]]+$//'; }
stable=$(field "$README" 'Stable tag')
version=$(field "$MAIN" 'Version')
constant=$(grep -oE "define\('BP3D_VERSION', '[^']+'\)" "$MAIN" | sed -E "s/.*, '([^']+)'.*/\1/")
[ "$stable" = "$version" ] || annotate error "$README" 1 "Stable tag ($stable) differs from the plugin Version ($version)"
[ -z "$constant" ] || [ "$constant" = "$version" ] || annotate error "$MAIN" 1 "BP3D_VERSION ($constant) differs from Version ($version)"
for key in 'Requires at least' 'Requires PHP'; do
	r=$(field "$README" "$key"); h=$(field "$MAIN" "$key")
	[[ "$r" =~ ^[0-9]+\.[0-9]+(\.[0-9]+)?$ ]] || annotate error "$README" 1 "$key must be a plain version, found \"$r\""
	[ -z "$h" ] || [ "$r" = "$h" ] || annotate error "$MAIN" 1 "$key differs: readme $r, header $h"
done

echo "== Blocks (apiVersion 3 is required from WordPress 7.0)"
while IFS= read -r json; do
	api=$(grep -oE '"apiVersion":[[:space:]]*[0-9]+' "$json" | grep -oE '[0-9]+$')
	[ "${api:-0}" -ge 3 ] || annotate error "$json" 1 "block.json apiVersion is ${api:-missing}, needs 3"
done < <(find "$DIR" -name block.json -not -path '*/node_modules/*')

echo "== Hidden and development files"
while IFS= read -r f; do
	annotate error "$f" 1 "Hidden or development file in the release"
done < <(find "$DIR" \( -name '.*' -o -name '*.map' -o -name 'node_modules' -o -name 'phpcs.xml*' -o -name '*.log' \) -not -path "$DIR" | head -20)

if [ "$LINKS" = "--links" ]; then
	echo "== Readme links (wp.org reports links that return 404)"
	while IFS= read -r url; do
		# A URL with "[" was cut at "]" by the pattern (e.g. a query like request[author]=); not a link.
		[[ "$url" == *"["* ]] && continue
		code=$(curl -s -o /dev/null -w '%{http_code}' -L --max-time 20 -A 'Mozilla/5.0 (compatible; wporg-check)' "$url" || echo 000)
		case "$code" in
			2??) ;;
			404|410) annotate error "$README" 1 "Readme link returns $code: $url" ;;
			*) annotate warning "$README" 1 "Readme link returns $code (check by hand): $url" ;;
		esac
	done < <(grep -oE 'https?://[^] )>"`]+' "$README" | sed -E 's/[.,;]+$//' | sort -u)
fi

echo
echo "wporg-check: $ERRORS error(s), $WARNINGS warning(s)"
[ "$ERRORS" -eq 0 ]
