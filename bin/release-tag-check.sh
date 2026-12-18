#!/usr/bin/env bash
# Can this commit be tagged v<version>? The header, Stable tag, BP3D_VERSION and the tag the readme
# names must agree, and the 3d-viewer-block and bfields tags the readme names must be public.
# Usage: bash bin/release-tag-check.sh [sha]   (CI writes tag=<tag> to $GITHUB_OUTPUT when one is due)
set -uo pipefail
cd "$(dirname "$0")/.."

sha=${1:-$(git rev-parse HEAD)}
ok=1
fail() { echo "::error file=$1::$2"; ok=0; }

header=$(grep -m1 -E '^[[:space:]]*\*[[:space:]]*Version:' 3d-viewer.php | sed -E 's/.*Version:[[:space:]]*//' | tr -d '[:space:]')
stable=$(grep -m1 -E '^Stable tag:' readme.txt | sed -E 's/Stable tag:[[:space:]]*//' | tr -d '[:space:]')
const=$(grep -oE "define\('BP3D_VERSION', '[^']+'\)" 3d-viewer.php | sed -E "s/.*, '([^']+)'.*/\1/")
named=$(grep -oE 'this release is tag `v[^`]+`' readme.txt | sed -E 's/.*`(v[^`]+)`/\1/')
echo "header=$header stable=$stable BP3D_VERSION=$const readme-tag=$named"
[ "$header" = "$stable" ] || fail 3d-viewer.php "Version header is $header, Stable tag is $stable"
[ "$const" = "$stable" ] || fail 3d-viewer.php "BP3D_VERSION is $const, Stable tag is $stable"
[ "$named" = "v$stable" ] || fail readme.txt "Source Code names tag $named, Stable tag is $stable"

remote_tag() { git ls-remote --exit-code --tags "https://github.com/bPlugins/$1.git" "refs/tags/$2" >/dev/null 2>&1; }

block=$(tr -d '[:space:]' < 3d-viewer-block/VERSION)
echo "3d-viewer-block=$block"
remote_tag 3d-viewer-block "v$block" || fail 3d-viewer-block/VERSION "bPlugins/3d-viewer-block has no public tag v$block"
block_named=$(grep -oE '3d-viewer-block\) \(tag `v[^`]+`\)' readme.txt | sed -E 's/.*`(v[^`]+)`.*/\1/')
[ "$block_named" = "v$block" ] || fail readme.txt "Source Code names 3d-viewer-block tag ${block_named:-none}, 3d-viewer-block/VERSION is $block"

bf_readme=$(sed -nE 's/^= bfields ([0-9][^ ]*) =$/\1/p' readme.txt | head -1)
bf_const=$(grep -oE "const VERSION = '[^']+'" vendor/bfields/php/includes/load.php | sed -E "s/.*'([^']+)'/\1/")
echo "bfields readme=$bf_readme load.php=$bf_const"
[ "$bf_readme" = "$bf_const" ] || fail readme.txt "readme names bfields $bf_readme, vendor/bfields is $bf_const"
remote_tag bfields "v$bf_const" || fail vendor/bfields/php/includes/load.php "bPlugins/bfields has no public tag v$bf_const"

[ "$ok" = 1 ] || exit 1

tag="v$stable"
git fetch -q --tags origin 2>/dev/null || true
if existing=$(git rev-parse -q --verify "refs/tags/$tag^{commit}"); then
	if [ "$existing" = "$(git rev-parse "$sha^{commit}")" ]; then
		echo "$tag already tags this commit"
	else
		echo "::warning::$tag already tags ${existing:0:7}; bump the version before the next release"
	fi
	exit 0
fi

echo "ready to tag $tag at ${sha:0:7}"
[ -n "${GITHUB_OUTPUT:-}" ] && echo "tag=$tag" >> "$GITHUB_OUTPUT"
exit 0
