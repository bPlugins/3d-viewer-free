#!/usr/bin/env bash
# Merge every translation into the fresh languages/3d-viewer.pot and drop strings the code no longer has,
# so no removed text (old upsells, "needs Pro" notices) ships in .po, .mo or JSON files.
set -euo pipefail
cd "$(dirname "$0")/.."

pot=languages/3d-viewer.pot
if ! command -v msgmerge >/dev/null || ! command -v msgattrib >/dev/null; then
	echo "::error::gettext (msgmerge, msgattrib) is required: brew install gettext / apt-get install gettext"
	exit 1
fi

for po in languages/3d-viewer-*.po; do
	case "$po" in *-en_US.po) continue ;; esac
	msgmerge --quiet --update --backup=none --no-fuzzy-matching --no-wrap "$po" "$pot"
	msgattrib --no-obsolete --no-wrap -o "$po" "$po"
done

# make-json names files by an md5 of each script path, so files for scripts that were renamed or removed
# would linger. They are rebuilt from the .po files right after this.
rm -f languages/3d-viewer-*.json
