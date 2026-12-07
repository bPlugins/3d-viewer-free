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
report error "Pro lock helper" "bp3d-readonly|'pro'\\s*=>\\s*true|'tier'\\s*=>" "${OWN_PHP[@]}" "${JS[@]}" 'public/*.css' 'src/*.scss' 'src/*.css'
report error "bpl-tools ProControls index import pulls the Pro-lock CSS (import one component: ProControls/PremiumPanel)" \
	'bpl-tools/ProControls(/index(\.[jt]sx?)?)?["\x27]' "${JS[@]}"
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
PORT_SCSS=src/admin/dashboard/dash/port.scss
guard "$PORT_SCSS" 'a\.bp3d-dash-upgrade:is\(:hover, :focus, :active\)\s*\{\s*color: #fff' "Upgrade label turns dark blue on hover/focus (core a:hover/a:focus colours)"
guard "$PORT_SCSS" '\.bp3d-dash-billing--3 \.bp3d-dash-billing__opt \{[^}]*padding: 8px 16px' "billing toggle options lost their padding (selected pill hugs its label)"
guard inc/Field/Settings.php "'menu_slug' => '3dviewer-settings',\s*'show_bar_menu' => false" "Codestar's generic 'Settings' toolbar item is back (show_bar_menu)"
guard inc/Field/Settings.php "'menu_title' => __\('Settings', '3d-viewer'\)" "Settings menu title is not translatable"
for key in _bp3d_settings_ bp3d_admin_ui bp3d_admin_ui_fresh bp3d_import_offset bp3d_model_viewer_import_ver bp3d_dokan_settings; do
	guard inc/uninstall.php "'$key'" "uninstall no longer deletes the $key option"
done
guard inc/uninstall.php '_bp3d_product_[^\]]*\] as \$bp3d_meta_key\) \{\s*delete_post_meta_by_key\(\$bp3d_meta_key\);' "uninstall no longer deletes product 3D meta"
guard inc/uninstall.php "_transient_bp3d_ui_dropped_" "uninstall no longer deletes the bp3d_ui_dropped_ transients"
guard inc/Base/AdminUi.php "get_option\(self::FRESH_OPTION\)" "fresh installs show the 'new interface' notice again after their first viewer"
guard src/admin/onboarding/screens/StepPublish.tsx "row\.id !== 'elementor' \|\| hasElementor\(\)" "Guided Setup offers Elementor when it is not active"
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

echo "== Pinned bpl-tools commit (workflows and readme agree)"
pins=$(grep -hoE "ref: [0-9a-f]{40}" .github/workflows/*.yml | sort -u)
[ "$(echo "$pins" | grep -c .)" -le 1 ] || annotate error ".github/workflows" 1 "bpl-tools is pinned to different commits: $(echo $pins)"
pin=$(echo "$pins" | head -1 | awk '{print $2}')
readme_pin=$(grep -oE 'bpl-tools\]\([^)]*\) \(commit `[0-9a-f]+`' readme.txt | grep -oE '[0-9a-f]{7,40}`' | tr -d '`')
if [ -n "$pin" ] && [ -n "$readme_pin" ]; then
	case "$pin" in "$readme_pin"*) ;; *) annotate error readme.txt 1 "readme names bpl-tools commit $readme_pin, CI builds $pin" ;; esac
fi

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
