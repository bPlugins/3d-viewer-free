#!/usr/bin/env bash
# Source-level checks for the CLAUDE.md wp.org and security rules that bin/wporg-check.sh (built zip) and
# Plugin Check cannot see, or can only report against minified bundles. Runs on the git checkout.
#
#   bin/source-check.sh [--diff-base <git-ref>]
#
# --diff-base also reports changes to folders that are built in other repos (pull requests).
# Exit 1 on any error. Prints GitHub annotations when GITHUB_ACTIONS is set.

set -u
cd "$(dirname "$0")/.." || exit 2
ERRORS=0
WARNINGS=0
DIFF_BASE=""
[ "${1:-}" = "--diff-base" ] && DIFF_BASE="${2:-}"

annotate() { # level file line message
	if [ -n "${GITHUB_ACTIONS:-}" ]; then
		echo "::$1 file=$2,line=$3::$4"
	else
		echo "[$1] $2:$3 $4"
	fi
	if [ "$1" = error ]; then ERRORS=$((ERRORS + 1)); else WARNINGS=$((WARNINGS + 1)); fi
}

# Tracked files by pathspec, NUL-separated, minus tests and tooling.
files() { git ls-files -z -- "$@" | perl -0 -ne 'print unless m{^(tests|tools|bin)/|/node_modules/}'; }

# report level message perl-regex pathspecs... (line-based; the regex runs per line)
report() {
	local level="$1" msg="$2" regex="$3"; shift 3
	while IFS=$'\t' read -r file line match; do
		[ -z "$file" ] && continue
		annotate "$level" "$file" "$line" "$msg: ${match:0:160}"
	done < <(files "$@" | xargs -0 -r perl -ne 'BEGIN { $re = shift } if (/$re/) { (my $m = $&) =~ s/\s+/ /g; print "$ARGV\t$.\t$m\n" } close ARGV if eof' "$regex" 2>/dev/null)
}

php_check() { # mode pathspecs...
	local mode="$1"; shift
	local list=()
	while IFS= read -r -d '' f; do
		case "$f" in *.asset.php) continue ;; esac
		list+=("$f")
	done < <(files "$@")
	[ "${#list[@]}" -eq 0 ] && return
	while IFS=$'\t' read -r level file line msg; do
		[ -z "$level" ] && continue
		annotate "$level" "$file" "$line" "$msg"
	done < <(php bin/source-check.php "$mode" "${list[@]}")
}

SHIPPED_PHP=('*.php' ':!:3d-viewer-block/src/**')
JS=('src/*.ts' 'src/*.tsx' 'src/*.js' 'src/*.jsx')
OWN_PHP=('3d-viewer.php' 'inc/*.php' 'public/*.php' 'src/*.php')

echo "== Direct access guard (first statement, exit or die, nothing combined with it)"
php_check guard "${SHIPPED_PHP[@]}"

echo "== AJAX and admin-post handlers (nonce + capability, vendored Codestar and bfields included)"
php_check handlers "${SHIPPED_PHP[@]}"

echo "== REST routes (a real permission_callback, never __return_true)"
php_check rest "${SHIPPED_PHP[@]}"

echo "== Request-chosen keys and methods"
report error "Option or transient key taken from the request" \
	'\b(get|update|delete|add)_(site_)?(option|transient)\s*\([^;]*\$_(GET|POST|REQUEST|COOKIE)' "${OWN_PHP[@]}"
report error "Method or function name taken from the request" \
	'(call_user_func(_array)?\s*\([^;]*\$_(GET|POST|REQUEST)|->\{?\s*\$_(GET|POST|REQUEST))' "${OWN_PHP[@]}"

echo "== Unsafe PHP"
report error "unserialize() (use JSON)" '(?<![\w>:])unserialize\s*\(' "${OWN_PHP[@]}"
report warning "wp_remote_* fetch (use wp_safe_remote_* and a host allowlist)" '\bwp_remote_(get|post|head|request)\s*\(' "${OWN_PHP[@]}"
report error "First parsed block used unchecked (use Block::getBlock())" 'parse_blocks\s*\([^;]*\)\s*\[0\]|\$blocks\s*\[\s*0\s*\]' "${OWN_PHP[@]}"
report error "Direct include of a WordPress core file" 'require(_once)?[\s(]*ABSPATH\s*\.\s*WPINC' "${OWN_PHP[@]}"
report error "Core file include wp.org flags (use the core API that loads it)" '(require|include)(_once)?\b[^;]*(wp-admin/includes/(update|image|media)\.php|class-simplepie\.php|class-wp-editor\.php)' "${OWN_PHP[@]}"

echo "== Trialware (Guideline 5: no locks, plan flags or Pro-lock CSS in free)"
report error "Plan flag" '\b(isPremium|isPro)\b' "${JS[@]}" "${OWN_PHP[@]}"
report error "regression: an upsell card is back in the block editor (Pro marketing stays on Help & Demos)" 'PremiumPanel|bPlPremiumPanel|Get Pro|3D Viewer Pro' 'src/blocks/*.ts' 'src/blocks/*.tsx' 'src/blocks/*.scss' 'src/components/*'
report error "regression: a JavaScript global without the bp3d prefix (window.bp3d… only)" '(?<![\w.])window(\s+as\s+any\))?\.(?!bp3d|BP3D|location|onload|scroll|dispatchEvent|addEventListener|removeEventListener|open|history|requestAnimationFrame|cancelAnimationFrame|setTimeout|clearTimeout|localStorage|sessionStorage|document|name\b)[A-Za-z_$][\w$]*\s*=(?!=)' 'src/*.ts' 'src/*.tsx'
report error "Pro lock helper" "bp3d-readonly|'pro'\\s*=>\\s*true|'tier'\\s*=>" "${OWN_PHP[@]}" "${JS[@]}" 'public/*.css' 'src/*.scss' 'src/*.css'
report error "Pro gallery/slider leftover (no slider ships in free)" '\bslick\b|bp3d_slick|swiper|splide' "${OWN_PHP[@]}" "${JS[@]}" 'public/*.css' 'src/*.scss' 'src/*.css'
report error "regression: src/ imports ../bpl-tools again (use the local copies in src/components; the index pulls Pro-lock CSS)" \
	'["\x27][^"\x27]*bpl-tools/[^"\x27]*["\x27]' "${JS[@]}" 'src/*.scss'
report error "Post type locked to one block" "'template_lock'\\s*=>|->template_lock\\s*=[^=]" "${OWN_PHP[@]}"
report error "Block types restricted (core blocks must stay available)" '\ballowed_block_types(_all)?\b' "${OWN_PHP[@]}"
report error "Editor template or block list locked in JS (core blocks must stay available)" \
	'\btemplateLock\s*[:=]\s*["\x27](all|insert|contentOnly)["\x27]|\ballowedBlockTypes\s*:' "${JS[@]}"
report warning "\"locked\" in user-facing text (upsells name Pro-only features, never lock free ones)" \
	'\b(__|_x|esc_html__|esc_attr__|esc_html_e|_e)\s*\(\s*(["\x27])[^"\x27]*\b[Ll]ocked\b' "${JS[@]}" "${OWN_PHP[@]}"

echo "== Viewer runtime"
report error "Loading percentage truncated (use Math.round(totalProgress * 100))" 'parseInt\s*\([^)]*totalProgress' "${JS[@]}"
report error "Per-device size falls back to the object itself (use size() from Style.tsx)" \
	'([A-Za-z_$][\w$.]*)\.desktop\s*\|\|\s*\1(?![\w$.\[])' "${JS[@]}"
report error "regression: a size edit spreads the saved value unchecked (a pre-1.8.9 string loses its desktop size; spread perDevice())" \
	'\.\.\.\(?\s*(attributes\.)?styles\??\.(width|height)\b' "${JS[@]}"
report error "Hardcoded viewer switch in a render path (read the setting)" \
	"'(isFullscreen|mouseControl|loadingPercentage|progressBar|zoom)'\\s*=>\\s*(true|false)\\s*," "${OWN_PHP[@]}"

echo "== Inline CSS (viewer style values reach CSS only through Style.tsx, which runs safeStyleAttributes())"
report error "<style> built outside Style.tsx (route it through safeStyleAttributes())" '<style[\s>]|createElement\(\s*["\x27]style["\x27]' 'src/*.tsx' 'src/*.ts' 'src/*.jsx' 'src/*.js' ':!src/blocks/3d-viewer/Components/Common/Style.tsx' ':!src/utils/safeStyles.ts'
STYLE_TSX=src/blocks/3d-viewer/Components/Common/Style.tsx
[ -f "$STYLE_TSX" ] && ! grep -q 'safeStyleAttributes(' "$STYLE_TSX" && annotate error "$STYLE_TSX" 1 "Style.tsx writes style values without safeStyleAttributes()"

echo "== Asset versions (stable between requests; a file's mtime or build hash busts the cache)"
report error "Asset version changes on every request" "(define\\(\\s*['\"]BP3D_VERSION['\"]\\s*,\\s*(time|microtime|rand|mt_rand|uniqid)\\(|wp_(enqueue|register)_(script|style)(_module)?\\([^;]*\\b(time|microtime|rand|mt_rand|uniqid)\\(\\))" "${OWN_PHP[@]}"

echo "== Activation"
report error "deactivate_plugins() call" 'deactivate_plugins\s*\(' "${OWN_PHP[@]}"
report error "Admin menu among the core menus (menu_position below 81)" "['\"]menu_position['\"]\s*=>\s*(?:[0-7]?\d|80)\b" "${OWN_PHP[@]}"
report error "Filtered review link" 'reviews/\?filter=[0-9]' "${OWN_PHP[@]}" "${JS[@]}" 'readme.txt'

echo "== Embeds (Guideline 7: no iframes in plugin UI; link out in a new tab)"
report error "Iframe in plugin UI" '<iframe\b|createElement\(\s*["\x27]iframe["\x27]' "${OWN_PHP[@]}" "${JS[@]}"
report error "Video embed host" '(youtube(-nocookie)?\.com/embed|player\.vimeo\.com|fast\.wistia\.(net|com)|loom\.com/embed|dailymotion\.com/embed)' "${OWN_PHP[@]}" "${JS[@]}"

echo "== Text domain in JS source (literal '3d-viewer')"
while IFS=$'\t' read -r file line msg; do
	[ -z "$file" ] && continue
	annotate error "$file" "$line" "$msg"
done < <(files "${JS[@]}" | xargs -0 -r perl -0777 -ne '
	my $s = qr/(?:\x27(?:\\.|[^\x27\\])*\x27|"(?:\\.|[^"\\])*"|`(?:\\.|[^`\\])*`)/;
	while (/\b(__|_x|_n|_nx)\(((?:[^()]|\((?2)\))*)\)/g) {
		my ($fn, $args, $pos) = ($1, $2, $-[0]);
		next if $args =~ /^\s*\w+\s*[:?]/ || substr($_, 0, $pos) =~ /(function|const|let|var)\s*$/;
		my ($last) = ($args =~ /($s)\s*,?\s*$/);
		next unless defined $last;
		(my $d = $last) =~ s/^.(.*).$/$1/s;
		next if $d eq "3d-viewer";
		my $line = 1 + (substr($_, 0, $pos) =~ tr/\n//);
		(my $call = substr("$fn($args)", 0, 90)) =~ s/\s+/ /g;
		print "$ARGV\t$line\tText domain must be the literal \x273d-viewer\x27: $call\n";
	}')

echo "== Translation calls in JS source (real wp.i18n functions, literal text)"
while IFS=$'\t' read -r file line msg; do
	[ -z "$file" ] && continue
	annotate error "$file" "$line" "$msg"
done < <(files "${JS[@]}" | xargs -0 -r perl -0777 -ne '
	my $s = qr/(?:\x27(?:\\.|[^\x27\\])*\x27|"(?:\\.|[^"\\])*"|`(?:\\.|[^`\\\x24]|\x24(?!\{))*`)/;
	while (/(?:\bfunction\s+(__|_x|_n|_nx)\s*\(|\b(?:const|let|var)\s+(__|_x|_n|_nx)\s*=)/g) {
		my $line = 1 + (substr($_, 0, $-[0]) =~ tr/\n//);
		print "$ARGV\t$line\tDo not define a local $+(): import it from \@wordpress/i18n so the text is translated\n";
	}
	while (/(?<![\w.])(__|_x|_n|_nx)\(((?:[^()]|\((?2)\))*)\)/g) {
		my ($fn, $args, $pos) = ($1, $2, $-[0]);
		next if substr($_, 0, $pos) =~ /(function|const|let|var)\s*$/ || $args =~ /^\s*\w+\s*[:?]/;
		next if $args =~ /^\s*$s/;
		my $line = 1 + (substr($_, 0, $pos) =~ tr/\n//);
		(my $call = substr("$fn($args)", 0, 90)) =~ s/\s+/ /g;
		print "$ARGV\t$line\tTranslated text must be a string literal (gettext cannot extract a variable): $call\n";
	}')

echo "== PHP version (shipped code runs on the header's Requires PHP)"
req_php=$(grep -m1 -E '^[[:space:]*]*Requires PHP:' 3d-viewer.php | sed -E 's/.*Requires PHP:[[:space:]]*//' | tr -d '\r ')
if [ -z "$req_php" ]; then
	annotate error 3d-viewer.php 1 "Plugin header has no Requires PHP"
else
	req_mm=$(echo "$req_php" | cut -d. -f1,2)
	# PHP 8+ functions: a fatal "undefined function" on older PHP (WordPress polyfills only a few of them).
	report error "PHP 8+ function, but Requires PHP is $req_php" '(?<![\w>:$\\])(?<!function )(str_contains|str_starts_with|str_ends_with|array_is_list|get_debug_type|get_resource_id|fdiv|preg_last_error_msg|json_validate|mb_str_pad|array_find|array_find_key|array_any|array_all|mb_trim|mb_ltrim|mb_rtrim|mb_ucfirst|mb_lcfirst|array_first|array_last|enum_exists)\s*\(' "${SHIPPED_PHP[@]}"
	lint_bin=""
	for cand in ${PHP_LINT:+"$PHP_LINT"} "php$req_mm" php; do
		v=$("$cand" -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;' 2>/dev/null) || continue
		[ "$v" = "$req_mm" ] && { lint_bin="$cand"; break; }
	done
	if [ -n "$lint_bin" ]; then
		# Every shipped file parses on that version (typed properties, trailing commas, match, ?-> and the like).
		while IFS= read -r -d '' f; do
			out=$("$lint_bin" -n -l "$f" 2>&1) && continue
			line=$(echo "$out" | grep -oE 'on line [0-9]+' | head -1 | grep -oE '[0-9]+')
			annotate error "$f" "${line:-1}" "Does not parse on PHP $req_mm: $(echo "$out" | grep -m1 -iE 'error' | sed -E 's/ in .* on line [0-9]+//')"
		done < <(files "${SHIPPED_PHP[@]}")
	elif [ -n "${GITHUB_ACTIONS:-}" ]; then
		annotate error 3d-viewer.php 1 "No PHP $req_mm binary to lint with (set up PHP $req_mm or PHP_LINT)"
	else
		echo "   lint skipped: no PHP $req_mm binary (set PHP_LINT=/path/to/php$req_mm)"
	fi
fi

echo "== Regression guards (fixed bugs stay fixed; add one line per fix)"
# guard file perl-regex message: error when the fix's code is gone from the file
guard() { [ -f "$1" ] && perl -0777 -ne 'BEGIN { $re = shift } exit(/$re/ ? 0 : 1)' "$2" "$1" || annotate error "$1" 1 "regression: $3"; }
guard src/utils/safeStyles.ts 'width: repairSize\(styles\.width\), height: repairSize\(styles\.height\)' "render paths no longer repair a size damaged by an old version (desktop height collapses again)"
guard src/blocks/3d-viewer/Components/Backend/Tabs/Style/Style.tsx "typeof value === 'object'\) return repairSize\(value\)" "the Style tab edits a damaged size without repairing it"
PORT_SCSS=src/admin/dashboard/dash/port.scss
guard "$PORT_SCSS" 'a\.bp3d-dash-upgrade:is\(:hover, :focus, :active\)\s*\{\s*color: #fff' "Upgrade label turns dark blue on hover/focus (core a:hover/a:focus colours)"
guard "$PORT_SCSS" '\.bp3d-dash-billing--3 \.bp3d-dash-billing__opt \{[^}]*padding: 8px 16px' "billing toggle options lost their padding (selected pill hugs its label)"
guard inc/Field/Settings.php "'menu_slug' => '3dviewer-settings',\s*'show_bar_menu' => false" "Codestar's generic 'Settings' toolbar item is back (show_bar_menu)"
guard inc/Field/Settings.php "'menu_title' => __\('Settings', '3d-viewer'\)" "Settings menu title is not translatable"
guard 3d-viewer.php "if \(get_option\('bp3d_fs_activation_redirected'\)\) \{\s*return false;" "Freemius opt-in redirect fires on every reactivation again"
guard 3d-viewer.php "bp3d_fs\(\)->skip_connection\(\);" "reactivation forgets the admin's opt-in Skip again (menus hidden, Settings 404)"
for key in _bp3d_settings_ bp3d_admin_ui bp3d_admin_ui_fresh bp3d_import_offset bp3d_model_viewer_import_ver bp3d_dokan_settings; do
	guard inc/uninstall.php "'$key'" "uninstall no longer deletes the $key option"
done
guard inc/uninstall.php '_bp3d_product_[^\]]*\] as \$bp3d_meta_key\) \{\s*delete_post_meta_by_key\(\$bp3d_meta_key\);' "uninstall no longer deletes product 3D meta"
guard inc/uninstall.php "_transient_bp3d_ui_dropped_" "uninstall no longer deletes the bp3d_ui_dropped_ transients"
guard inc/Base/AdminUi.php "get_option\(self::FRESH_OPTION\)" "fresh installs show the 'new interface' notice again after their first viewer"
guard src/admin/onboarding/screens/StepPublish.tsx "row\.id !== 'elementor' \|\| hasElementor\(\)" "Guided Setup offers Elementor when it is not active"
guard src/admin/onboarding/lib/config.ts "method === 'gutenberg' \|\| \(method === 'elementor' && hasElementor\(\)\)\) \{\s*return urls\.addPage" "Guided Setup sends the Gutenberg choice to the viewer form instead of a new page"
guard 3d-viewer-block/build/index.js 'slug:"3d-viewer"[,}]' "the embedded block's Rate Plugin link opens another plugin's review page (sync with npm run embed:free in ../3d-viewer-block)"
guard public/js/model-viewer.latest.min.js '\A/\*! \@google/model-viewer [0-9.]+ \| Apache-2\.0 \| https://github\.com/google/model-viewer \| Modified by bPlugins' "the modified model-viewer build has no header (name, version, licence, source, changes); re-add it after a library update"
guard public/js/o3dv.min.js '\A/\*! Online 3D Viewer [0-9.]+ \| MIT \| https://github\.com/kovacsv/Online3DViewer \| Modified by bPlugins' "the modified Online 3D Viewer build has no header (name, version, licence, source, changes); re-add it after a library update"
guard public/js/o3dv.min.js 'bp3dLibBase\+"draco/draco_wasm_wrapper\.js"' "the Advanced viewer no longer loads Draco from libs/draco/ (libs/draco3d/ was a duplicate and is removed)"
[ -e public/js/libs/draco3d ] && annotate error public/js/libs/draco3d 1 "regression: the duplicate Draco decoder folder is back (both viewers use public/js/libs/draco/)"
guard inc/Base/AdminUi.php 'self::CLASSIC === \$mode && self::bfieldsReady\(\) && self::foreignCodestar\(\)\) \{\s*return self::MODERN' "Classic runs on another plugin's Codestar copy again when that copy loads first"
report error "regression: a whole superglobal is processed (read the keys you need one by one)" '(wp_unslash|map_deep|stripslashes_deep|sanitize_\w+|->\w+|\bsave)\(\s*\$_(POST|GET|REQUEST)\s*[,)]|[=:?]\s*\$_(POST|GET|REQUEST)\s*;' inc 3d-viewer.php
guard inc/Base/ViewerListModern.php 'wp_verify_nonce\([^;]*self::VIEW_NONCE\)\) \{\s*\$view = [^}]*update_user_meta' "list/grid toggle saves user meta without a nonce"
CSF=vendor/codestar-framework
guard "$CSF/functions/actions.php" 'hash_equals\( csf_chosen_sign\( \$type, \$args \), \$sig \)' "Codestar csf-chosen runs a function named by the request (signature check gone)"
guard "$CSF/fields/select/select.php" 'csf_chosen_sign\(' "Codestar ajax select no longer signs its data source"
guard "$CSF/functions/actions.php" "'csf_backup_nonce' \. \\\$unique" "Codestar backup nonce is shared across pages again"
guard "$CSF/functions/actions.php" 'csf_backup_sanitize\( \$unique, \$data \)' "Codestar backup import skips field sanitizing"
guard "$CSF/classes/metabox-options.class.php" 'in_array\( get_post_type\( \$post_id \), \$this->post_type, true \)' "Codestar metabox saves on post types it isn't registered for"
guard "$CSF/classes/abstract.class.php" 'sanitize_css_value\( \$field_value \)' "Codestar output CSS takes saved values unchecked"
guard "$CSF/classes/setup.class.php" 'if \( ! is_null\( self::\$instance \) \)' "a later Codestar copy can re-point the framework paths"
report error "regression: Codestar welcome page is loaded again (writes an option from \$_GET)" "include_plugin_file\( 'views/welcome\.php' \)" "$CSF/classes/setup.class.php"
report error "regression: changelog says the opt-in formats 'can be uploaded'" "FCSTD and BIM files can be uploaded in the free version" readme.txt
guard inc/Base/OnboardingNotice.php 'if \(Onboarding::awaiting_optin\(\)\) \{\s*return;' "Guided Setup notice shows while the Freemius opt-in hides the wizard (button opens a 403)"
report error "regression: loading percentage hides when progress first hits 1 (before a lazy model loads)" "totalProgress === 1" src/blocks/3d-viewer/Components/Common/ModelViewer.tsx
guard inc/Addons/ModelViewer.php "add_control\('zoom', \[[^\]]*'condition' => \['currentViewer' => 'modelViewer'\]" "Elementor Lite zoom control applies to Advanced widgets again"
guard inc/Addons/ModelViewer.php "add_control\('o3dvZoom', \[[^\]]*'default' => ''," "old Elementor Advanced widgets (no saved o3dvZoom) no longer stay zoom off"
guard inc/Addons/ModelViewer.php "'O3DVSettings' => \[(?:(?!\],)[\s\S])*?'zoom' => \(\\\$settings\['o3dvZoom'\]" "Elementor Advanced viewer reads the Lite zoom setting"
guard inc/Field/Viewer.php "'id' => 'bp_3d_zooming',(?:(?!'dependency'|'id' =>)[\s\S])*?'default' => true,\s*\)," "viewer Enable Zoom is hidden for the Advanced viewer, which still applies it"
report error "regression: code contacts api.bplugins.com without opt-in (ship the data, e.g. PRODUCT in product.ts; Guideline 7)" "api\.bplugins\.com" src inc public/extensions.php 3d-viewer.php
guard src/admin/dashboard/Components/dash/product.ts 'export const PRODUCT: Product = \{[^;]*plans: \[' "Pricing tabs no longer use the bundled prices (PRODUCT in product.ts)"
report error "regression: a filter that switches off update checks (reads as update tampering, Guideline 8)" \
	"add_filter\\(\\s*['\"][a-z_]*update[a-z_]*['\"]\\s*,\\s*['\"]__return_(false|true)['\"]" 3d-viewer.php inc public/*.php
report error "regression: the plugin's own function or class is wrapped in function_exists/class_exists (only shared libraries may)" \
	"if\\s*\\(\\s*!\\s*(function|class)_exists\\(\\s*'(bp3d_premium_is_active|bp3d_flag_onboarding_redirect|BP3D|BP3DAdmin)'\\s*\\)\\s*\\)" 3d-viewer.php inc/admin.php
while IFS= read -r line; do
	[ -n "$line" ] && annotate error inc/Base/VendorUploadGuard.php 1 "regression: $line (tests/php/vendor-upload-guard.php)"
done < <(php tests/php/vendor-upload-guard.php . 2>&1)
while IFS= read -r line; do
	[ -n "$line" ] && annotate error inc/Integrations/Dokan/VendorModel.php 1 "regression: $line (tests/php/dokan-vendor-model.php)"
done < <(php tests/php/dokan-vendor-model.php . 2>&1)
while IFS= read -r line; do
	[ -n "$line" ] && annotate error inc/Base/ExtendMimeType.php 1 "regression: $line (tests/php/extend-mime-type.php)"
done < <(php tests/php/extend-mime-type.php . 2>&1)
report error "regression: Codestar reads the whole \$_POST again (read its own keys one by one)" '[=:?]\s*\$_(POST|GET|REQUEST)\s*;' "$CSF/classes"
guard inc/Woocommerce/ProductMeta.php 'Marketplace::moduleEnabled\(\) && \\BP3D\\Base\\Marketplace::isMarketplaceVendor\(\)\) \{\s*return;' "Dokan vendors get the wp-admin 3D box again, which skips the vendor rules"
guard inc/Woocommerce/ProductMeta.php "'id' => 'bp3d_model_src',(?:(?!'id' =>)[\s\S])*?'sanitize' => \[self::class, 'sanitizeUrl'\]" "product model URL is saved without a scheme check"
guard inc/Woocommerce/ProductMeta.php "'id' => 'bp3d_poster_src',(?:(?!'id' =>)[\s\S])*?'sanitize' => \[self::class, 'sanitizeUrl'\]" "product poster URL is saved without a scheme check"
guard inc/Woocommerce/ProductMeta.php "\\\$fresh\['viewer_position'\] \?\? ''\), self::FREE_POSITIONS" "a product's first save stores any viewer position"
guard inc/Woocommerce/Product.php "elseif \(self::moduleTooLate\(\)\) \{[^}]*\}\s*wp_enqueue_script\('bp3d-lib-model-viewer'\);" "footer viewer on a block theme loads no model-viewer before WordPress 6.9"
guard inc/Woocommerce/Product.php "!is_object\(\\\$product\) \|\| !method_exists\(\\\$product, 'get_id'\)" "get_3d_model_html() calls get_id() on a non-object \$product"
guard inc/Woocommerce/SingleProduct.php "!in_array\(\\\$meta\('viewer_position'\), \['top', 'bottom', 'replace'\], true\)" "an unlisted viewer position removes WooCommerce's gallery again"
guard inc/Integrations/FluentCart/Storefront.php "function apply\([^{]*\{(?:(?!\n    \})[\s\S])*?Shortcode::isViewable\(\\\$id\)" "FluentCart viewer shows for a product the visitor may not read"
guard 3d-viewer.php "\['action', 'action2'\]" "a bulk activation from the lower menu sets the Guided Setup redirect"
guard 3d-viewer.php "defined\('REST_REQUEST'\) && REST_REQUEST" "a REST activation sets the Guided Setup redirect"
guard inc/Base/Onboarding.php "isset\(\\\$_GET\['activate-multi'\]\)\) \{\s*delete_option\(self::REDIRECT_KEY\);\s*return;\s*\}[\s\S]*?awaiting_optin\(\)" "bulk activation check runs after the opt-in wait (redirect can fire later)"
guard inc/Base/EnqueueAssets.php "'post' === \\\$screen->base && !AdminUi::wooOff\(\)" "admin assets load on the product editor with the WooCommerce integration off"
guard inc/Base/PostTypeModelViewer.php "array_chunk\(\\\$ids, 500\) as \\\$chunk\) \{[^}]*update_meta_cache\('post', \\\$chunk\)" "the _bp3d_is_gutenberg migration queries meta one viewer at a time again"
guard inc/Woocommerce/ProductMeta.php "sameValue\(\\\$posted, self::sanitizeUrl\(\\\$shown\)\)\) \{\s*continue;" "a product save rewrites an untouched stored model or poster URL through the sanitizer"
guard inc/Base/PostTypeModelViewer.php "'posts_per_page' => -1,\s*'fields' => 'ids'" "the _bp3d_is_gutenberg migration stops at a fixed number of viewers"
guard src/blocks/3d-viewer/view.tsx "jsonParse<" "one block with bad data-attributes stops the other blocks from mounting"
guard src/utils/manageIncompatibleTheme.tsx "try \{\s*found = document\.querySelector" "an invalid gallery selector stops the WooCommerce viewer"
guard src/admin/index.ts "data\('label'\)" "the shortcode button reads 'Copy Shortcode' after a copy instead of its shortcode"
report error "regression: the Dokan module reads Pro-saved data or uses lock wording (Guideline 5)" \
	"bp_model_template|variant_map|multi_rows|product_variant|lockReason|lockMessage|bgLocked|_locked\b|bp3d_locked|several models|per-variation models|or a preset" \
	'inc/Integrations/Dokan/*.php' 'src/integrations/dokan/*'
guard src/admin/dashboard/Components/dash/product.ts 'product: Number\(PRODUCT\.id\) === Number\(id\) \? PRODUCT : null' "useProduct no longer returns the bundled PRODUCT"
guard 3d-viewer.php "'has_affiliation' => false," "Freemius affiliate program is on (site-wide promo notice, undocumented api.freemius.com call)"
guard 3d-viewer.php "add_filter\('show_affiliate_program_notice', '__return_false'\)" "Freemius affiliate notice is no longer filtered off"
guard 3d-viewer.php "add_filter\('show_trial', '__return_false'\)" "Freemius trial promo notice is no longer filtered off"
guard 3d-viewer.php "add_filter\('plugin_icon', function \(\) \{\s*return BP3D_PATH \. 'admin/images/onboarding/logo-mark\.png';" "Freemius opt-in icon is not the bundled one (localhost sites download it)"
guard admin/images/onboarding/logo-mark.png "PNG" "the bundled Freemius opt-in icon is missing"
guard 3d-viewer.php "sanitize_key\(wp_unslash\(\\\$_REQUEST\[\\\$bp3d_key\]\)\)" "activation hook reads \$_REQUEST without unslash and sanitize"
guard inc/Base/PostTypeModelViewer.php "sanitize_key\(wp_unslash\(\\\$_POST\['action'\]\)\)[^;]*sanitize_key\(wp_unslash\(\\\$_POST\['screen'\]\)\)" "isModernList() reads \$_POST without unslash and sanitize"
guard inc/admin.php "esc_html__\('Help & Demos', '3d-viewer'\),\s*'edit_posts'" "Help & Demos menu title is styled or unescaped again"
for key in modelUrl poster skyboxImage; do
	guard inc/Addons/ModelViewer.php "'$key' => \\\\BP3D\\\\Helper\\\\Utils::safeMediaUrl\(" "Elementor widget passes $key without a scheme check"
done
guard inc/Base/Onboarding.php "update_option\(self::REDIRECTED_KEY, 1, false\);\s*wp_safe_redirect" "Guided Setup redirect can fire again on a later activation"
guard inc/Base/Onboarding.php "is_seen\(\) \|\| get_option\(self::REDIRECTED_KEY\)" "Guided Setup redirect ignores that it already fired"
guard inc/uninstall.php "'bp3d_onboarding_redirected'" "uninstall no longer deletes the bp3d_onboarding_redirected option"
guard inc/Base/EnqueueAssets.php "new \\\\WP_HTML_Tag_Processor\(\\\$tag\)" "model-viewer script tag is rebuilt by hand (drops inline data attached to the handle)"
guard composer.json '^(?![\s\S]*"email")' "composer.json ships a personal email address"
guard "$CSF/LICENSE.txt" "GNU GENERAL PUBLIC LICENSE\s+Version 2" "Codestar ships without its licence text"
guard "$CSF/CHANGES.md" "Bundled libraries" "Codestar ships without its change list"
guard "$CSF/classes/setup.class.php" "see CHANGES\.md in the framework folder" "Codestar's notice points to the private bpl-codestar repo"
guard public/licenses/README.txt "Chosen 1\.8\.7 \(MIT\)" "licence index no longer lists Codestar's bundled libraries"
guard inc/Base/AdminUi.php 'class="notice-dismiss bp3d-admin-ui-dismiss" href="%s"' "the new-interface notice lost its permanent dismiss link"
guard src/blocks/3d-viewer/Components/Common/ModelViewer.tsx 'src=\{imagesChecked \? matchProtocol\(modelSrc\) : undefined\}' "the model loads before its skybox check ends (it shows on the background color first, the skybox after)"
guard src/blocks/3d-viewer/Components/Common/Viewer.tsx 'zoomModelViewer\(viewerRef\.current, by\)[\s\S]*?zoomAdvancedViewer\(containerRef\.current, by\)' "the zoom buttons call the viewers' wheel zoom again (dead with Enable Zoom or Mouse Control off)"
guard src/utils/zoomViewer.ts "await viewer\.updateComplete;\s*viewer\.zoom\(by\)" "the Lite zoom buttons no longer lend camera-controls/zoom for the click (dead with Enable Zoom or Mouse Control off)"
guard src/blocks/3d-viewer/Components/Common/Basic3DViewer.tsx 'addEventListener\(ADVANCED_ZOOM_EVENT, onZoom\)' "the Advanced viewer no longer answers the zoom buttons with Enable Zoom off"
guard src/admin/preview/index.tsx 'zoomModelViewer\(viewerRef\.current, by\)' "the edit-screen preview's zoom buttons use wheel zoom again (dead with Enable Zoom off)"
guard inc/Field/Viewer.php "'capShadowIntensity'\], 5, 2\)" "Shadow Intensity is no longer capped at 1 on save (Classic's number box accepts 2, the Modern slider stops at 1)"
guard src/admin/dashboard/Components/dash/Welcome.tsx "Need Any Assistance\?[^\n]*href: pages\.contact" "the dashboard's 'Need Any Assistance?' card no longer opens the contact page (it went to the roadmap)"
guard src/admin/dashboard/Components/dash/Demos.tsx "href=\{pages\.contact\}[^\n]*\n[^\n]*Contact Support" "the Demos tab's Contact Support button no longer opens the contact page"
guard src/admin/dashboard/utils/data.tsx "contact: 'https://bplugins\.com/contact/'" "the dashboard has no contact page link"
# Page speed (Lighthouse, Dec 2026).
guard src/blocks/3d-viewer/Components/Common/ModelViewer.tsx "ar=\{currentModel\.arEnabled \? true : undefined\}" "model-viewer gets ar=\"false\" again (React keeps false on custom elements: WebXR probe, no back/forward cache)"
guard src/blocks/3d-viewer/Components/Common/ModelViewer.tsx '<img width="100" height="100"' "the loader image lost its size (layout shift)"
guard src/blocks/3d-viewer/Components/Common/Style.tsx 'const CSS = useMemo\(' "the viewer's size CSS is set in an effect again (first paint has no height: layout shift)"
guard inc/Base/EnqueueAssets.php "add_action\('bp3d_script_module_enqueued', \[\\\$this, 'deferLibraryModule'\]" "front-end pages print model-viewer's 1 MB module tag again instead of the deferred loader"
guard inc/Base/EnqueueAssets.php 'JSON\.parse\(a\)\.loading === "eager"[\s\S]*?if \(eager\(list\[i\]\)\) \{ start\(\); return; \}' "the deferred loader ignores Lazy Load off (eager viewers must load their scripts and model-viewer at once)"
guard inc/Integrations/Dokan/Dokan.php 'keepLibraryEager\(\);\s*wp_enqueue_script_module' "the Dokan vendor editor gets the deferred loader (its preview needs model-viewer at once)"
guard src/public/elementor.tsx "typeof \(window as any\)\.bp3dLoadModelViewer !== 'function'" "Elementor widgets inject model-viewer eagerly again, past the deferred loader"
guard src/blocks/3d-viewer/style.scss 'model-viewer:not\(:defined\) \{\s*display: block;' "a viewer waiting for model-viewer collapses (no poster or loader in place)"
guard inc/Base/EnqueueAssets.php "\\\$script->deps\[\] = 'react-dom';" "deferred viewer bundles can run before ReactDOM again"
guard inc/Base/EnqueueAssets.php "wp_script_add_data\('react-dom', 'strategy', 'defer'\)" "React and ReactDOM block the first paint again on viewer pages"
guard inc/Base/EnqueueAssets.php "onlyNeededBy\(\\\$handle, array_merge\(\\\$ours, \['react', 'react-dom'\]\)\)" "React is run late although another plugin's script needs it"
guard inc/Base/EnqueueAssets.php "if \(doing_action\('wp_head'\)\) \{" "viewer scripts are made lazy before the footer, when other plugins can still enqueue scripts that need React"
guard inc/Base/EnqueueAssets.php "'data-bp3d-url', \\\$src" "lazy viewer tags carry a src attribute again (optimizers rewrite them)"
guard inc/Base/EnqueueAssets.php 's\.async = false;' "lazy viewer scripts no longer run in page order (bundles before React or O3DV)"
guard src/utils/onViewerReady.ts "if \(!w\.bp3dLazyScripts\) \{\s*document\.addEventListener\('DOMContentLoaded', mount\);" "viewers no longer mount on DOMContentLoaded when the scripts load normally"
guard src/blocks/3d-viewer/view.tsx 'onViewerReady\(' "the block mounts on DOMContentLoaded only (never when its script runs after load)"
guard src/public/frontend.tsx 'onViewerReady\(' "shortcode viewers mount on DOMContentLoaded only (never when their script runs after load)"
guard src/public/elementor.tsx "addEventListener\('bp3d:scripts-loaded', start" "Elementor widgets start before React and O3DV have run (lazy viewer scripts)"
# Core Math block (wp.org ticket, WP 7.0): no model-viewer module on the block editor page itself (Dec 2026).
guard src/blocks/3d-viewer/block.json '"editorScript": \[(?:(?!bp3d-lib-model-viewer)[^\]])*\]' "the block's editorScript loads model-viewer on the editor page again (a module tag before the import map breaks core's Math block in Firefox)"
guard inc/Addons/Blocks.php 'public function enqueueEditorAssets\(\)\s*\{(?:(?!wp_enqueue_script_module)[\s\S])*?\n    \}' "the block editor enqueues the model-viewer module on the editor page again (breaks core's Math block)"
guard inc/Addons/Blocks.php "if \(is_admin\(\) && !wp_should_load_block_editor_scripts_and_styles\(\)\) \{\s*wp_enqueue_script\('bp3d-lib-model-viewer'\);" "model-viewer is enqueued on the editor page, not only in the canvas iframe (breaks core's Math block)"
guard src/blocks/3d-viewer/Components/Backend/Edit.tsx 'ensureModelViewer\(node\.ownerDocument\)' "a non-iframed block editor (widgets, WordPress before 7.0) shows no 3D preview (model-viewer never loads there)"
guard src/blocks/3d-viewer/index.ts "querySelector\('\[data-type=\"tdvb/td-viewer\"\]'\)\) \{\s*unsubscribe\(\);\s*ensureModelViewer\(document\);" "the legacy tdvb/td-viewer block shows no preview in a non-iframed editor (it has no model-viewer loader of its own)"
guard inc/Base/EnqueueAssets.php 'w\.requestAnimationFrame\(function \(\) \{ w\.requestAnimationFrame\(later\); \}\)' "the loader starts the viewer scripts before the page's first paint after load (they land in LCP again)"
for f in inc/Woocommerce/Product.php inc/Woocommerce/SingleProduct.php inc/Integrations/FluentCart/ProductModel.php; do
	guard "$f" 'EnqueueAssets::keepViewerScripts\(\);' "a gallery viewer's scripts run after load (gallery sliders set up before it mounts)"
done
guard src/blocks/3d-viewer/render.php 'reservedHeightStyle\(\$bp3d_attributes' "the block no longer reserves its height before React mounts it (layout shift)"
guard inc/Shortcode/Shortcode.php 'reservedHeightStyle\(\$finalData' "the shortcode no longer reserves its height before React mounts it (layout shift)"
guard src/blocks/3d-viewer/style.scss '\.modelViewerBlock:has\(> \.bp3d_backup_view\) \{\s*min-height: var\(--bp3d-h' "the reserved viewer height is no longer applied before mount (layout shift)"
echo "== Dashboard changelog names the current version"
grep -q "{ version: '$(sed -n 's/^Stable tag:[[:space:]]*//p' readme.txt | tr -d '[:space:]')'," src/admin/dashboard/utils/data.tsx || annotate error src/admin/dashboard/utils/data.tsx 1 "regression: the dashboard's Latest Updates list has no entry for the Stable tag version"
# The embedded block builds from local copies of its controls; nothing from bpl-tools ships (its own bring upsell code and unused controls along).
guard 3d-viewer-block/build/index.js '^(?![\s\S]*(bPlMediaArea|bPlMediaPlaceholder|Fade Down Left|Sunset Orange))' "the embedded block is built against bpl-tools again (unused shared controls and option lists are back)"
guard 3d-viewer-block/build/index.css '^(?![\s\S]*(bPlMediaArea|bPlMediaPlaceholder|bPlDeviceControlVertical))' "the embedded block's CSS carries unused bpl-tools rules again"
guard readme.txt '^(?![\s\S]*bpl-tools)' "the readme lists bpl-tools again (nothing in the plugin is built from it)"
guard src/admin/onboarding/components/Stepper.tsx "\{__\('Exit', '3d-viewer'\)\}" "Guided Setup's exit button is labelled 'Exit Setup' again (#97)"
guard src/admin/onboarding/onboarding.scss '\.bp3d-ob-exit \{\s*position: absolute;' "Guided Setup's Exit sits in the stepper row again, not the card's top-right corner (#97)"
guard src/utils/constant.ts "viewerType: __\('Lite loads fastest and supports AR" "the block's Lite/Advanced help text is the long version again (#98)"
guard inc/Field/Viewer.php "'desc' => __\(\"Lite loads fastest and supports AR" "the viewer's Lite/Advanced description is the long version again (#98)"
guard inc/Helper/Registrar.php "'save_change' => 'published'," "Save Change shows on a new, unpublished viewer again (#102)"
guard inc/Helper/Registrar.php "'warn_unsaved' => true," "the viewer page leaves without asking when changes are unsaved (#99)"
guard vendor/bfields/ui/layout/EditorShell.tsx "if \(!dirty \|\| !editor\.warnUnsaved\)" "bfields' page frame lost its unsaved-changes warning (#99)"
guard vendor/bfields/ui/layout/EditorShell.tsx "const showSave = dirty && \('always' === saveChangeMode" "bfields' page frame ignores page.save_change (#102)"
guard inc/Field/Viewer.php '\$new_tab = !\\BP3D\\Helper\\Registrar::modern\(\$this->prefix\);' "the viewer page's Settings links open in a new tab again, or the classic UI lost its new tab (#99)"
guard "$PORT_SCSS" 'a\.bp3d-dash-btn--primary:is\(:hover, :focus, :active\)\s*\{\s*color: #fff' "Create 3D Viewer and other link buttons turn dark blue on hover/focus again (core a:hover)"
guard "$PORT_SCSS" 'a\.bp3d-dash-demo__preview:is\(:hover, :focus, :active\)' "Help & Demos text links and tab focus take core's a:hover/a:focus blue again"
guard vendor/bfields/ui/fields/ColorPanel.tsx 'onChange=\{\(event\) => type\(event\.target\.value\)\}' "a typed colour applies only on blur/Enter again (no debounced apply)"
guard vendor/bfields/ui/fields/ColorPanel.tsx 'useEffect\(\(\) => \(\) => flush\(\), \[\]\)' "closing the colour panel drops a colour still waiting for the debounce"
guard vendor/bfields/ui/fields/Media.tsx 'className="bfields-clearable__clear"' "the media URL field lost its clear (x) button"
guard vendor/bfields/ui/fields/Number.tsx 'type="number"[^>]{0,300}className="bfields-slider__value"' "the slider value is read-only again (cannot type a value)"
guard vendor/bfields/ui/fields/Number.tsx 'Math\.round\(Number\(\(\(Math\.min\(hi, Math\.max\(lo, n\)\) - lo\) / size\)' "a typed slider value commits a different number than the slider shows (2.55 shows 2.6, saves 2.5)"
guard vendor/bfields/ui/fields/MediaInline.tsx 'className="bfields-clearable__clear"' "the inline media URL row (e.g. 3D Source for iOS) lost its clear (x) button"
guard inc/Field/Viewer.php "\\\$numeric \? rtrim" "a non-numeric exposure or shadow intensity is stored as typed again"
guard inc/Field/Viewer.php "'3d_exposure' => \[0\.1, 5\.0\]" "a typed exposure outside 0.1-5 is saved again (save filter no longer caps it)"
guard inc/Field/Viewer.php "is_scalar\(\\\$data\[\\\$key\]\) && \(string\) \\\$stored\[\\\$key\] === \(string\) \\\$data\[\\\$key\]" "an out-of-range value saved by an old version is rewritten on an unrelated save again"
guard src/blocks/3d-viewer/Components/Common/Viewer.tsx "typeof viewer\?\.toDataURL === 'function'" "Take screenshot throws while model-viewer is still loading (deferred library)"
guard inc/Helper/Utils.php "elseif \(\\\$value !== ''\) \{\s*//[^\n]*\n\s*\\\$style \.= \\\$property \. ':0px;';" "a % height on one device reserves another device's height again (layout shift, then collapse)"
guard src/blocks/3d-viewer/Components/Common/ShopLoopItemComponents.tsx 'className="bp3d-view-toggle__label">\{view3DLabel\}' "the WooCommerce Merge toggle is an unlabelled icon again (no View 3D text)"
guard inc/Helper/Utils.php '\(px\|pt\|em\|rem\|vh\|svh\|dvh\)\$' "a viewer height in pt reserves no space again (the Height field offers pt)"
guard src/blocks/3d-viewer/Components/Backend/Edit.tsx 'const woo = postType === "product";' "a block outside a product (Widgets editor) is treated as WooCommerce again and collapses to 0px"
guard src/blocks/3d-viewer/Components/Backend/Edit.tsx 'getCurrentPostType\(\) \|\| null;' "a missing post type defaults to product again (block collapses in widget areas)"
guard src/blocks/3d-viewer/index.ts 'querySelector\(.iframe\[name="editor-canvas"\].\)\) return unsubscribe\(\);' "the legacy-block listener runs for the whole session in the iframed editor again"
guard vendor/bfields/ui/fields/Number.tsx 'type="number"\s*//[^\n]*\n\s*form="bfields-no-form"\s*className="bfields-slider__value"' "the slider value box joins the post form again: an old exposure/shadow off min/max/step blocks Update"
guard vendor/bfields/build/index.js 'form:"bfields-no-form"' "the shipped bfields bundle lost the slider value box's form detach (old values block Update)"
report error "regression: Our Plugins installs or activates plugins itself again (wp.org: link to core's screens instead)" '(wp/v2/plugins[^\n]{0,80}method:\s*.POST|method:\s*.POST.[^\n]{0,80}wp/v2/plugins)' 'src/admin/*.ts' 'src/admin/*.tsx' 'build/dashboard.js'
report error "regression: Our Plugins offers Install or Activate again (link to WordPress.org only)" "(plugin-install\.php|plugins\.php\?|__\('(Install|Activate|Install & Activate)', '3d-viewer'\))" 'src/admin/dashboard/Components/dash/OurPlugins.tsx'
report error "regression: a path climbs out of the plugin folder (use WP_PLUGIN_DIR)" 'dirname\(\s*__DIR__\s*(,\s*[2-9]\s*)?\)\s*\.\s*.\/' '3d-viewer.php'
report error "regression: a path climbs out of the plugin folder (use WP_PLUGIN_DIR)" 'dirname\(\s*__DIR__\s*,\s*[2-9]\s*\)|dirname\(\s*dirname\(\s*__DIR__' 'inc/*.php' 'public/*.php' 'src/*.php'
guard inc/uninstall.php "basename\(\\\$bp3d_plugin_file\) === '3d-viewer-premium\.php'\) \{\s*return;" "uninstall no longer keeps the shared data when Premium is installed (get_plugins lookup)"
report error "regression: a hardcoded directory constant (wp.org: file locations)" '\b(WP_CONTENT_DIR|WP_PLUGIN_DIR|WPMU_PLUGIN_DIR)\b' '3d-viewer.php' 'inc/*.php' 'public/*.php' 'src/*.php'
guard src/admin/dashboard/utils/data.tsx "demoUrl\('3d-models-on-mobile'\)[^}]*pro: true" "the poster-on-mobile demo (a Pro feature) shows without its PRO badge again"
report error "regression: the readme says WooCommerce uses only the Lite viewer (free offers both)" '^WooCommerce product pages use the Lite viewer' 'readme.txt'
for f in 3d-viewer-block/build/index.js 3d-viewer-block/build/index.css; do
	guard "$f" '^(?![\s\S]*(premium|upgradeUrl|global-colors|bPlColorCustomize|bPlColorPalette|labelPro|bplProIdentifier))' "the embedded block ships upsell leftovers again (premium notice, Global Colors or Pro badge code)"
done

echo "== Build needs no sibling repo"
report error "regression: a workflow checks out bpl-tools again (the plugin builds on its own)" 'repository:\s*bPlugins/bpl-tools' '.github/workflows/*.yml' '.github/actions/*.yml'

if [ -n "$DIFF_BASE" ]; then
	echo "== Folders built in other repos (changes must come from their own build)"
	for dir in 3d-viewer-block vendor/bfields; do
		changed=$(git diff --name-only "$DIFF_BASE"...HEAD -- "$dir" 2>/dev/null)
		[ -z "$changed" ] && continue
		case "$dir" in
			3d-viewer-block) why="built in ../3d-viewer-block and synced with npm run embed:free; never patch it here" ;;
			*) why="rebuilt in the bfields repo, never with this repo's toolchain" ;;
		esac
		annotate warning "$(echo "$changed" | head -1)" 1 "$(echo "$changed" | wc -l | tr -d ' ') file(s) changed in $dir/, which is $why"
	done
fi

echo
echo "source-check: $ERRORS error(s), $WARNINGS warning(s)"
[ "$ERRORS" -eq 0 ]
