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

echo "== Pro leftovers (Guideline 5: lock CSS, plan flags)"
report error "Pro-lock CSS" \
	'\.(bplProIdentifier|labelPro|bplProGroupBtn|bplProModal|bPlProAds|bPlAdvertiseCard|radioControlRadioControlPro)\b' '*.css'
# build/ only: the embedded 3d-viewer-block is built in its own repo.
while IFS= read -r hit; do
	[ -z "$hit" ] && continue
	rest="${hit#*:}"
	annotate error "${hit%%:*}" "${rest%%:*}" "regression: bpl-tools leftover in build/ (premium notice, Global Colors or unused media controls): ${rest#*:}"
done < <(grep -rnIoE 'bPlNotice\.premium|bPlColorPalette|openGlobalColors|bPlMediaArea|bPlMediaPlaceholder' "$DIR/build" 2>/dev/null)
report error "Pro gallery/slider CSS (no slider ships in free)" 'bp3d_slick|\.slick-|\.swiper-|\.splide' '*.css'
report error "Plan flag in shipped code" '\b(isPremium|isPro)\b' '*.php' '*.js'
report error "Plan tier value" "'tier'[[:space:]]*=>" '*.php'
report error "Locked Pro row or badge (bfields 1.1.3 removed the pro lock)" \
	"bfields-row--locked|bfields-badge--pro|bfields-repeater--locked|'pro'[[:space:]]*=>[[:space:]]*(true|!empty)" '*.php' '*.js' '*.css'

echo "== Upsell text and translations (Guideline 5: no stale \"needs Pro\" strings, no free feature called Pro)"
# python3 prints "level|file|message" lines; translations must hold only strings the .pot (the code) has.
while IFS='|' read -r level file msg; do
	[ -n "$level" ] && annotate "$level" "$file" 1 "$msg"
done < <(python3 -I "$(dirname "$0")/wporg-strings.py" "$DIR")

echo "== Remote media (Guideline 8: no hosted images, video or icons in bundles)"
report error "Remote media host" \
	'https?://([a-z0-9-]+\.)*(unsplash\.com|picsum\.photos|ibb\.co|imgur\.com|pexels\.com|placehold\.co|placeholder\.com|ps\.w\.org|cdn\.plyr\.io|interactive-examples\.mdn\.mozilla\.net)[^"'"'"' )]*' \
	'*.php' '*.js' '*.css' '*.json'

echo "== Embeds (Guideline 7: no iframes or video embeds that load without consent)"
report error "Iframe in plugin UI" '<iframe[[:space:]>]|(createElement|jsxs?)\)?\([[:space:]]*["'"'"']iframe["'"'"']' '*.php' '*.js' '*.html'
report error "Video embed host" '(youtube(-nocookie)?\.com/embed|player\.vimeo\.com|fast\.wistia\.(net|com)|loom\.com/embed|dailymotion\.com/embed)' '*.php' '*.js' '*.html' '*.json'

echo "== Freemius checkout opens in a new tab (its page loads Google Analytics; nothing of it runs in wp-admin)"
report error "Bundled Freemius Checkout JS (link to checkout.freemius.com in a new tab instead)" \
	'FS\.Checkout|freemius-checkout-js|matchesPluginID|fs-checkout-iframe' '*.js'

echo "== Admin and post type (menu below Settings, no single-block lock, no core includes)"
while IFS= read -r hit; do
	[ -z "$hit" ] && continue
	pos="${hit##*=>}"; pos="${pos//[^0-9]/}"
	[ -n "$pos" ] && [ "$pos" -lt 81 ] && annotate error "${hit%%:*}" "$(echo "$hit" | cut -d: -f2)" "menu_position $pos sits among the core menus; use 81 or more"
done < <(grep -rnE --include='*.php' --exclude-dir=freemius --exclude-dir=vendor "'menu_position'[[:space:]]*=>[[:space:]]*[0-9]+" "$DIR" 2>/dev/null)
report error "Post type locked to one block (template_lock)" "'template_lock'[[:space:]]*=>|->template_lock[[:space:]]*=[^=]" '*.php'
report error "Block types restricted (allowed_block_types)" "allowed_block_types(_all)?['\"]" '*.php'
report error "Direct include of a WordPress core file" 'require(_once)?[[:space:](]*ABSPATH[[:space:]]*\.[[:space:]]*WPINC' '*.php'
report error "Core file include wp.org flags (use the core API that loads it)" '(require|include)(_once)?[^;]*(wp-admin/includes/(update|image|media)\.php|class-simplepie\.php|class-wp-editor\.php)' '*.php'
report warning "First parsed block used unchecked (render only the plugin's own block)" 'parse_blocks\([^;]*\)\[0\]|\$blocks\[0\]' '*.php'

echo "== Freemius"
grep -qE "'pricing'[[:space:]]*=>[[:space:]]*false" "$DIR/$SLUG.php" || annotate error "$DIR/$SLUG.php" 1 "Freemius menu needs 'pricing' => false (its pricing page loads Google Analytics and remote checkout)"
grep -qE "add_filter\([[:space:]]*'pricing_url'" "$DIR/$SLUG.php" || annotate error "$DIR/$SLUG.php" 1 "Freemius needs a 'pricing_url' filter, or it still registers its own pricing page (reachable by URL)"
[ -f "$DIR/uninstall.php" ] && annotate error "$DIR/uninstall.php" 1 "Freemius forbids a root uninstall.php (WordPress skips its uninstall hook); clean up from its 'after_uninstall' action"
grep -qE "add_action\([[:space:]]*'after_uninstall'" "$DIR/$SLUG.php" || annotate error "$DIR/$SLUG.php" 1 "Uninstall cleanup must hook Freemius' 'after_uninstall' action"

echo "== Free + Premium (free must stay idle while Premium is active, in any load order)"
grep -qE "if \(!function_exists\('bp3d_fs'\) && !bp3d_premium_is_active\(\)\)" "$DIR/$SLUG.php" \
	|| annotate error "$DIR/$SLUG.php" 1 "Boot guard must be: if (!function_exists('bp3d_fs') && !bp3d_premium_is_active())"

echo "== Direct access guard (Plugin Check accepts only exit/die after an ABSPATH check)"
while IFS= read -r hit; do
	[ -z "$hit" ] && continue
	annotate error "${hit%%:*}" "$(echo "$hit" | cut -d: -f2)" "ABSPATH guard returns instead of exiting: put if (!defined('ABSPATH')) { exit; } first"
done < <(find "$DIR" -name '*.php' -not -path '*/vendor/freemius/*' -print0 | xargs -0 awk '
	FNR == 1 { armed = 0 }
	/defined\([[:space:]]*.ABSPATH.[[:space:]]*\)/ { if ($0 ~ /return[[:space:]]*;/) { print FILENAME ":" FNR; next } armed = 1; next }
	armed && NF { if ($0 ~ /^[[:space:]]*\{?[[:space:]]*return[[:space:]]*;/) print FILENAME ":" FNR; armed = 0 }
' 2>/dev/null)

echo "== Settings parity (render paths read the settings screen, never hardcode a switch)"
report error "Hardcoded viewer switch in a render path (read the setting instead)" \
	"'(isFullscreen|mouseControl|loadingPercentage|progressBar|zoom)'[[:space:]]*=>[[:space:]]*(true|false)[[:space:]]*," '*.php'
report error "Loading percentage truncated to 0/100 (use Math.round(totalProgress * 100))" 'parseInt\([^)]*totalProgress' '*.js'

echo "== Excluded library parts"
for f in map typography code_editor icon link; do
	[ -d "$DIR/vendor/codestar-framework/fields/$f" ] && annotate error "$DIR/vendor/codestar-framework/fields/$f" 1 "Unused Codestar $f field ships (CDN or core-file include); exclude it from the zip"
done
for c in comment customize nav-menu profile shortcode taxonomy widget; do
	[ -f "$DIR/vendor/codestar-framework/classes/$c-options.class.php" ] && annotate error "$DIR/vendor/codestar-framework/classes/$c-options.class.php" 1 "Unused Codestar $c options class ships; exclude it from the zip"
done
[ -f "$DIR/vendor/codestar-framework/functions/customize.php" ] && annotate error "$DIR/vendor/codestar-framework/functions/customize.php" 1 "Codestar Customizer functions ship without the Customizer class; exclude them from the zip"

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
	if [ -z "$h" ]; then
		annotate error "$MAIN" 1 "Plugin header has no $key (readme says $r)"
	elif [ "$r" != "$h" ]; then
		annotate error "$MAIN" 1 "$key differs: readme $r, header $h"
	fi
done
if [ -f "$DIR/composer.json" ]; then
	composer_v=$(grep -m1 -oE '"version"[[:space:]]*:[[:space:]]*"[^"]+"' "$DIR/composer.json" | sed -E 's/.*"([^"]+)"$/\1/')
	[ -z "$composer_v" ] || [ "$composer_v" = "$version" ] || annotate error "$DIR/composer.json" 1 "composer.json version ($composer_v) differs from Version ($version)"
fi
grep -qF "\`v$version\`" "$README" || annotate error "$README" 1 "Readme must name this release's git tag \`v$version\` (public source of the compiled files)"
for section in 'External Services' 'Third-Party Libraries' 'Source Code'; do
	grep -qE "^== $section ==" "$README" || annotate error "$README" 1 "Readme section == $section == is missing"
done
codestar=$(field "$DIR/vendor/codestar-framework/codestar-framework.php" 'Version' 2>/dev/null)
[ -z "$codestar" ] || grep -qE "^= Codestar Framework $codestar =" "$README" || annotate error "$README" 1 "Third-Party Libraries must list the bundled Codestar Framework $codestar"
# wp.org appends unknown sections to the Description, then cuts the whole at 2,500 words from the end,
# where the External Services disclosures sit.
words=$(awk '
	/^== / { s = $0; sub(/^== */, "", s); sub(/ *==.*$/, "", s); next }
	s != "" && s !~ /^(Installation|Frequently Asked Questions|Screenshots|Changelog|Upgrade Notice)$/ { n += NF }
	END { print n + 0 }' "$README")
if [ "$words" -gt 2500 ]; then
	annotate error "$README" 1 "Description + custom sections are $words words; wp.org cuts everything past 2,500 (the disclosures at the end go first)"
elif [ "$words" -gt 2470 ]; then
	annotate warning "$README" 1 "Description + custom sections are $words of 2,500 words; trim before adding text"
fi
echo "   Description + custom sections: $words / 2500 words"

echo "== Blocks (apiVersion 3 is required from WordPress 7.0)"
while IFS= read -r json; do
	api=$(grep -oE '"apiVersion":[[:space:]]*[0-9]+' "$json" | grep -oE '[0-9]+$')
	[ "${api:-0}" -ge 3 ] || annotate error "$json" 1 "block.json apiVersion is ${api:-missing}, needs 3"
done < <(find "$DIR" -name block.json -not -path '*/node_modules/*')

echo "== Hidden and development files"
while IFS= read -r f; do
	annotate error "$f" 1 "Hidden or development file in the release"
done < <(find "$DIR" \( -name '.*' -o -name '*.map' -o -name 'node_modules' -o -name 'phpcs.xml*' -o -name '*.log' \) -not -path "$DIR" | head -20)
# A file the web server's user cannot read breaks a manual unzip (the Draco decoder was 0640).
while IFS= read -r f; do
	annotate error "$f" 1 "File is not world-readable in the release (chmod 644)"
done < <(find "$DIR" -type f ! -perm -004 | head -20)

if [ "$LINKS" = "--links" ]; then
	echo "== Readme links (wp.org reports links that return 404)"
	while IFS= read -r url; do
		# A URL with "[" was cut at "]" by the pattern (e.g. a query like request[author]=); not a link.
		[[ "$url" == *"["* ]] && continue
		# Cloudflare sites (bplugins.com, freemius.com) answer 520 to a browser-like agent from curl but 200 to
		# curl's own; other sites want an agent. A link counts as broken only if both requests fail.
		code=$(curl -s -o /dev/null -w '%{http_code}' -L --max-time 20 "$url" || echo 000)
		case "$code" in 2??) ;; *) code=$(curl -s -o /dev/null -w '%{http_code}' -L --max-time 20 -A 'Mozilla/5.0 (compatible; wporg-check)' "$url" || echo 000) ;; esac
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
