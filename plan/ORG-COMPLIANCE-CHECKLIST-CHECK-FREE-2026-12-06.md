# 3D Viewer (free) checked against the "ORG Plugin Compliance" checklist

- **Date:** 2026-12-06
- **Checklist:** Google Doc "ORG Plugin Compliance" (WordPress.org Plugin Compliance Checklist, last updated 6 Dec 2026)
- **Code checked:** working tree of `fix/wporg-closure` (HEAD 7dacd55 plus uncommitted changes), version 2.1.3
- **Related report:** `plan/WPORG-GUIDELINES-AUDIT-FREE-2026-12-06.md` (this morning's audit of the 18 guidelines). Its issue numbers are quoted below as "audit #n".

## Verdict

**Not ready to resubmit.** Nothing found is a security hole or a licence lock, but five items break rules the checklist states outright, and two of them (menu position, remote icons) are the same kind of issue wp.org cited at the closure.

## How this was checked

- Parts 1 to 4 and 7 of the checklist were checked against the code, the readme and the 5 Dec zip.
- Part 1 was already audited in depth this morning. For Part 1 this report re-checks each open issue from that audit against the current tree and adds the checklist's own bullets that the audit did not cover.
- Parts 2 to 4 were checked with targeted searches over every shipped PHP file (our code, `3d-viewer-block`, Codestar and bfields) and by reading the lines found.
- `bin/source-check.sh` passes with 0 errors and 0 warnings. Its PHP 7.4 lint step was skipped because this machine has no PHP 7.4 binary.
- The security items in Part 3 were checked by search and by the source checks, not by a new line-by-line review. This morning's audit and the release gate reviewed them in full and found them clean.

## Must fix before resubmitting

| # | Checklist item | Where | Problem | Fix |
|---|---|---|---|---|
| 1 | G11: menu position does not collide with core menus | `inc/Base/PostTypeModelViewer.php:220` | `menu_position` is 58. The change from 81 is staged. wp.org cited menu position at the closure, and `bin/wporg-check.sh` fails on it. (audit #1) | Restore 81. Add the rule to `bin/source-check.sh` so it runs on the checkout. |
| 2 | G8: "Dashboard logos and plugin icons are bundled, not loaded from ps.w.org" | `src/admin/dashboard/Components/dash/OurPlugins.tsx:17` | The "Our Plugins" tab asks the wp.org API for the bPlugins list with `icons`, then shows those icons, which are served from ps.w.org. The API call is exempt; the remote images are not. | Bundle the icons, show the list without icons, or drop the tab. Raju decides which. |
| 3 | G4: the repository has a tag for every released version | `readme.txt:258` | The readme names tag `v2.1.3`. The remote has v2.1.0 to v2.1.2 only. The zip is from 5 Dec 22:24 and is older than today's edits. (audit #4) | Commit, merge to `main`, let `tag.yml` push the tag, then rebuild the zip from the tag and re-run both check scripts on it. |
| 4 | Part 4: header includes License URI; Plugin URI and Author URI are different URLs | `3d-viewer.php:5-14` | The header has no `License URI`. `Plugin URI` is `https://bplugins.com/` and `Author URI` is `https://bplugins.com`, which is the same page. | Add `License URI: https://www.gnu.org/licenses/gpl-2.0.html`. Point `Plugin URI` at the plugin's own page on bplugins.com. |
| 5 | Part 3: "Bundled framework strings also use your text domain (not csf)" | `vendor/codestar-framework` (163 strings), `vendor/bfields` (38 strings) | Codestar strings use `csf` and bfields strings use `bfields`. No language files for those domains ship, so the strings cannot be translated. CLAUDE.md currently says vendored libraries keep their own domain, which contradicts the checklist. | Raju decides which rule wins. If the checklist wins: replace `csf` in Codestar here, change bfields in its own repo, and update CLAUDE.md and the text-domain check. |

**Update, later on 6 Dec:** items 2 and 4 are fixed in the working tree (uncommitted). The Our Plugins cards now use a bundled glyph and no longer request icons, the readme's WordPress.org entry no longer mentions ps.w.org, and the header has `License URI` and `Plugin URI: https://bplugins.com/products/3d-viewer/`.

## Should fix (low severity)

| # | Checklist item | Where | Problem | Fix |
|---|---|---|---|---|
| 6 | G11: notices are few and relevant | `3d-viewer.php` (Freemius filters) | No `show_trial` or `show_affiliate_program_notice` filter. Freemius can show a trial promotion every 30 days and an "earn some cash" affiliate notice on every admin screen. (audit #12, #13) | Add both filters returning false. |
| 7 | G6: the readme matches the code | `readme.txt:237`; `public/js/libs/README.txt:19` | The privacy FAQ still gives "decoders for compressed models" as an outside request, but decoders ship locally. The libs README says the viewer bundles were changed "only" for paths, which leaves out other edits. (audit #5, #6) | Drop the decoder example (copywriter text, needs Raju's OK). Reword the README line to point at the readme's Third-Party section. |
| 8 | G5: unused lock code is deleted | `src/blocks/3d-viewer/block.json:39,46,47,113` | Pro-only attribute defaults ship in free: `tonMapping`, `isPagination`, `isNavigation`, `thumbSize`. (audit #11) | Remove them with their `types.ts` and `Style.tsx` props. |
| 9 | G9: no wording that implies paying for included features | `src/admin/dashboard/Components/dash/features.ts:72`; `ModelForm.tsx:156` | "Tone mapping and textures" is listed as Pro, but free renders textured models. (audit #9) | Say "texture swaps", then run `npm run i18n`. |
| 10 | G5: free does not restrict itself on Pro data | `inc/Integrations/Dokan/Settings.php:119` | The settings text names Pro features ("per-variation models or a preset"). (audit #10) | Use generic wording. |
| 11 | Part 3: every PHP file starts with the ABSPATH guard | `public/extensions.php:8` | Uses `defined('ABSPATH') || exit;`, not the `if (!defined('ABSPATH')) { exit; }` form CLAUDE.md requires. | Change to the standard form. |
| 12 | Part 3: no `<script>` tags printed directly; no unused libraries | `vendor/codestar-framework/fields/wp_editor/wp_editor.php:81` | The Codestar `wp_editor` field echoes a raw `<script>` block. No field of that type is declared in `inc/`. | Leave the field out of the zip, as was done for map, typography, code_editor, icon and link. |
| 13 | G1, G2: licence of every file is verified | `src/admin/dashboard/Components/dash/icons.tsx:8` | "HugeIcons-style" glyphs ship with no licence record or credit. (audit #8) | Confirm they are from the free MIT set and credit it, or swap them for Lucide icons. |
| 14 | Part 4: changelog | `readme.txt:397` | 2.1.3 is dated 4 December 2026, the closure date. | Set the real release date. |
| 15 | Part 4: "well under the 2,500-word limit" | `readme.txt` | About 2,440 to 2,460 words, so roughly 50 words of headroom. It passes the check, but any added text will go over. | Trim before adding. Item 7 saves a few words. |

## Noted, no change recommended

- **Guard missing in six files.** `vendor/codestar-framework/index.php` and `fields/index.php` hold only a comment. The four `*.asset.php` files are generated by `@wordpress/scripts` and only return an array. None can run code when opened directly.
- **`<script type="module">` rebuilt by hand** (`inc/Base/EnqueueAssets.php:39`). It runs inside `script_loader_tag` on a script that is already enqueued, which reviewers accept. `wp_enqueue_script_module()` would remove the question.
- **Legacy names without the `bp3d` prefix:** post meta `isGutenberg`, option `model_viewer_import_ver` (read once, migrated, deleted), and block names `b3dviewer/modelviewer` and `tdvb/td-viewer`. Renaming them would break saved content.
- **`woocommerce` as a readme tag.** The checklist bans competitor names as tags. WooCommerce is an integration the plugin supports, and the name uses the "for WooCommerce" form, so this is low risk.
- **Guided Setup tab shown to Editors** (`inc/admin.php:221`, audit #15). Not a checklist item, but a one-line fix.
- **Privacy hooks.** None are registered, and none are needed: the plugin stores no personal data.

## Fixed since this morning's audit

These are fixed in the working tree but not committed yet.

- Echoed `<style>` blocks now go through enqueued handles (`bp3d-admin-ui`, `bp3d-hide-publishing-actions`, `bp3d-gallery-replace`). Only the bfields `<noscript><style>` fallback remains, which is acceptable as markup. (audit #2)
- Freemius deactivation feedback: `show_deactivation_feedback_form` and `default_to_anonymous_feedback` filters are in `3d-viewer.php:118-121`. (audit #3)
- node-qrcode and React Router are listed under Third-Party Libraries (`readme.txt:391-392`). (audit #7)

## What passed

| Part | Result |
|---|---|
| G1 licensing | GPLv2 or later in header and readme; no known non-GPL library bundled. Image provenance still needs a human (see the audit, section 6). |
| G5 trialware | No licence or plan checks, no locked or disabled controls, no count limits. Items 8 to 10 are leftovers, not locks. |
| G6, G7, G8 remote | No CDN URL in our code, the block, Codestar, bfields or the two viewer bundles. No custom updater, no `wp_remote_*` calls in our code, Freemius pricing page is off with the `pricing_url` filter. Only item 2 remains. |
| G10 credits | No front-end credit or link. |
| G11 admin | Notices are capability-checked and dismissible per user; activation redirect skips bulk, network, WP-CLI and AJAX; never deactivates another plugin; asset versions are stable. Only items 1 and 6 remain. |
| G12, G17 readme and name | 5 tags, short description under 150 characters, "for WooCommerce" naming, review link goes to the full reviews page. |
| G13 core libraries | No bundled jQuery, React or other core library is loaded. |
| G15 versions | Header, `BP3D_VERSION` and Stable tag are all 2.1.3. |
| Part 2 blocks | Both blocks use apiVersion 3 with namespaced names; no `template_lock` or allowed-blocks filter. |
| Part 3 code | No HEREDOC, `eval`, sessions, cURL, `WP_PLUGIN_DIR`, `wp-load.php`, `sslverify`, `move_uploaded_file`, `time()` versions or nopriv handlers. Every `ob_start()` is closed. Superglobals are unslashed and sanitized. Uploads go through core with content checks. Redirects use `wp_safe_redirect`. |
| Part 4 header and readme | Requires PHP 7.4 and Requires at least 6.5 match in both files; Tested up to 7.1 is current; External Services, Source Code and Third-Party sections exist. |
| Zip | No hidden files, nested zips, `node_modules`, source maps or tests. |

## Not checked

- SVN trunk, tags and assets, and two-factor on committer accounts.
- Parts 5 and 6 (code of conduct, forum and review behaviour). These cover people, not code.
- Plugin Check's runtime checks and a clean install on PHP 7.4 and 8.3. Run them on the final build.
- PHP 7.4 lint (no PHP 7.4 binary on this machine; CI runs it).
