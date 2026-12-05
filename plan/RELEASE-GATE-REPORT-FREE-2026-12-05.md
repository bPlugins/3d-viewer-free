# Release gate: 3D Viewer (free) 2.1.3, 5 Dec 2026

## 1. Verdict

**DO NOT SHIP** (4 wp.org compliance rows fail, so they are BLOCKERs).

- **Version under review:** 2.1.3, branch `fix/wporg-closure` at `d291e13`, tree clean. The scope is `git diff v2.1.2..HEAD`: commits `060dbe2`, `817685b` and `d291e13`.
- **Baseline:** tag `v2.1.2` (`d2ae8d3`, the shipped 2.1.2).
- **Zip:** `zip/3d-viewer.zip`, built 12:22, after HEAD (11:55). It is byte-identical to the unzipped copy in the scratchpad `release/3d-viewer`, and it contains the HEAD source changes (spot-checked in `build/`).

The three hard rules hold:
- **No data loss:** nothing found.
- **Old models render the same:** checked against 1,212 classic viewers, 698 blocks, 502 Elementor widgets and 134 products on dev.local, with no unintended change. One intentional change, rated MEDIUM, is described below.
- **No PHP or JS errors:** none found.

The automated checks all pass: wporg-check, coexist.sh on PHP 7.4, and Plugin Check CLI at every severity. CI is green on `d291e13`.

What blocks the release is the wp.org checklist: upsell wording, hiding other plugins' notices, missing source tags, and outdated libraries.

## 2. Blockers and highs

| Severity | file:line | Scenario | Fix |
|---|---|---|---|
| BLOCKER (Upsell wording) | `src/admin/dashboard/Components/dash/features.ts:70`; `src/admin/onboarding/screens/StepCustomize.tsx:78-79` | Feature Comparison lists "Auto-rotate and autoplay" with `free: false`. Guided Setup step 2 shows "Axis locking, auto-rotate, custom camera angle…" under the **Pro** badge. Since `isPremium` was removed, `freeBody` always applies (`:108`). But free ships auto-rotate: the 3D Viewer Block `tdvb/td-viewer` is registered and shows in the inserter (`inc/Addons/Blocks.php:103-104`). Its sidebar has an "Auto-rotate" toggle (`3d-viewer-block/build/index.js`), and `render.php:101` prints `auto-rotate`, on by default. A reviewer sees a free feature sold as Pro. This is the same kind of issue as the lighting upsell flagged on 2 Dec. | Remove "auto-rotate" from both Pro lists. Keep "autoplay" only if no free code plays animations. Copywriter text: get Raju's OK on the new wording. |
| BLOCKER (other plugins' notices) | `inc/admin.php:37-46` (`suppress_setup_notices`, hooked at `in_admin_header` PHP_INT_MAX, `:30`) | On the Guided Setup screen, `remove_all_actions()` runs on `admin_notices`, `all_admin_notices`, `network_admin_notices` and `user_admin_notices`. Every plugin's and core's notices disappear there. CLAUDE.md says "never hide other plugins' notices", and the gate's Activation row says "Other plugins' notices untouched". The code dates from 2.0.0 (`eb287b7`). This release already removed the matching CSS hiding from the dashboard (`src/admin/dashboard/style.scss`), but not this hook. | Remove only 3D Viewer's own callbacks (`OnboardingNotice::render` is already skipped on that screen; the AdminUi notice is the other one), or drop the method. |
| BLOCKER (Source) | `readme.txt:259`; `3d-viewer-block/VERSION`; `readme.txt:363` | These tags are missing on GitHub (404): `bPlugins/3d-viewer-free` `v2.1.3` (`v2.1.2` exists); `bPlugins/3d-viewer-block` `v1.2.2` (tags stop at `v1.2.1`); `bPlugins/bfields` `v1.1.1` (only `v1.1.0`). The commits themselves are public: `d291e13` on 3d-viewer-free, and 3d-viewer-block `761d07a` on branch `fix/wporg-embed`. The embedded block build equals that commit's `build/`, apart from the text-domain swap. | Before you submit or reply to the review, push tag `v2.1.3` at `d291e13`, `3d-viewer-block` `v1.2.2` at `761d07a`, and `bfields` `v1.1.1`. Do this as CLAUDE.md requires. |
| BLOCKER (Libraries "current") | `public/js/o3dv.min.js`; `public/js/model-viewer.latest.min.js`; `public/js/meshopt_decoder.js`; `public/js/libs/README.txt` | Bundled versions against npm today: Online 3D Viewer 0.15.0 (latest 0.18.0); @google/model-viewer 4.2.0 (latest 4.4.0); meshopt decoder 0.18.1 (latest meshoptimizer 1.3.0); o3dv's decoders are web-ifc 0.0.55 (0.0.81), rhino3dm 8.4.0 (8.35.0) and occt-import-js 0.0.22 (0.0.23). "Out of date libraries" is a standard wp.org review item. Memory says Raju deferred these updates on purpose. | Update each viewer together with its decoders (o3dv 0.18 with its pinned decoders, model-viewer 4.4), and the readme's Third-Party versions with them. Or Raju explicitly accepts the risk. |

There are no HIGH findings.

## 3. Rule 1: data preservation

Checked line by line: every PHP read and write path in the diff, plus `delete_*`, `unset(` and partial `update_*` calls.

**Passed**
- No new `delete_post_meta`, `delete_option` or `delete_metadata` on user data. `Onboarding::maybe_redirect` deletes only its own stale `bp3d_onboarding_redirect` flag (`inc/Base/Onboarding.php:234-236`).
- Uninstall (`inc/uninstall.php`, moved from the root):
  - it runs only inside Freemius `after_uninstall` (`WP_FS__UNINSTALL_MODE`, `:12`);
  - it keeps everything while any `*/3d-viewer-premium.php` is installed (`:17`);
  - it still deletes only when `delete_data_on_uninstall === '1'`.
- Freemius registers its uninstall hook on deactivation (`class-freemius.php:8209`), so cleanup still runs after 2.1.2's root `uninstall.php` is gone.
- **WooCommerce `ProductMeta::preserveProData`:**
  - `currentViewer` is written only when the posted value is `modelViewer` or `O3DViewer` (`:303-306`). A fresh save drops any invalid value (`:289-293`).
  - Stored keys the form doesn't post survive.
  - Unlisted positions (`tab`, `custom_selector`, `thumb`) are kept, and only their label changed to "(saved earlier)".
- **Dokan:**
  - Free stops *reading* Pro's restriction keys (`VendorPolicy`, `VendorUploadGuard::maxBytes`). The settings overlay still keeps every stored key (`Settings.php:13`).
  - `_bp3d_vendor_published_once` is no longer written, and nothing deletes it.
- **Allowed upload types:**
  - `DEFAULT_MIME_TYPES` (`Utils.php:92`) equals 2.1.2's whole `SUPPORTED_MIME_TYPES`: the same 14 keys, checked against `git show v2.1.2:inc/Helper/Utils.php`. Sites that never saved the setting keep the same list.
  - Saved lists are used as stored.
  - `Settings.php:45-51` keeps stored ticks that have no checkbox.
  - `Import::migrateAllowedMimeTypes` widens only the exact old `['glb','gltf']` list, and it is gated by `bp3d_mime_defaults_widened`.
- **`block.json`:** unchanged against v2.1.2 (`git diff --stat` is empty). `zoom` (default `true`) and `O3DVSettings.zoom` already existed.
- **Legacy `tdvb/td-viewer` `block.json`:** it gained attributes only, and none was removed or retyped (see §4 for the defaults).
- **Shared free/Premium meta shapes:** unchanged.

**Failed:** none.

## 4. Rule 2: old models render the same

### Default parity for attributes touched by this release

| Attribute | block.json | TS fallback | PHP | Old behaviour | Match? |
|---|---|---|---|---|---|
| `zoom` (Lite) | `true` | `manageAttributes` (zoom on unless false) | Classic `bp_3d_zooming` '1'; Woo option '1'; Elementor `zoom` | zoom on | yes |
| `O3DVSettings.zoom` | `true` | `zoom = true` (`Basic3DViewer.tsx:22`, `O3DVOptions.tsx:14`) | Classic '1'; Woo meta/option '1' | zoom on | yes |
| `loadingPercentage` | `false` | — | Classic `bp_model_progress_percent` '0'; Woo option '0' (was hardcoded `false`) | off | yes; Woo now honours the setting (none saved on dev.local) |
| `progressBar` | `true` | — | Woo option `bp_3d_progressbar` '1'; new Settings switch default `true` | on | yes |
| `fullscreen` / `O3DVSettings.isFullscreen` | `true` | — | Woo option `bp_3d_fullscreen` '1' (O3DV was hardcoded `true`) | on | yes |
| `O3DVSettings.mouseControl` | `true` | — | Woo option `bp_camera_control` '1' (was hardcoded `true`) | on | yes |
| Woo `currentViewer` | `modelViewer` | `currentViewer = "modelViewer"` (`Viewer.tsx:30`) | `Product.php:66`: `O3DViewer` only if saved, else `modelViewer` | `modelViewer` (key was absent) | yes |
| tdvb `autoRotate` | `true` (new) | — | `render.php:101` `?? true` | always `auto-rotate` | yes |
| tdvb `exposure`, `shadowIntensity` | 1, 0 (new) | — | `render.php:102-103` | model-viewer defaults 1, 0 | yes |
| tdvb `progressBar` | `true` (new) | — | `tdvbNoProgress` only when it is set and false | bar shown | yes |

### Old payloads compared on dev.local

I ran v2.1.2's code side by side with HEAD on the same data: `Utils` and `Product` from `git show v2.1.2` in a renamed namespace, called in one `wp eval-file`.

| Render path | Result |
|---|---|
| Classic shortcode, `buildViewerAttributes` | **1,212 classic viewer posts: 0 differences** (including the `safeStyleAttributes` wrapper) |
| WooCommerce, `getProductAttributes` | **134 products:** the only difference is `currentViewer: (absent) → "modelViewer"`, which equals the front-end default. No product has `O3DViewer`. |
| Gutenberg, `render.php` + `safeStyleAttributes` | **698 `b3dviewer/modelviewer` blocks in 332 posts: 0 changed** by the style filter |
| Shortcode for block viewers, `Block::getBlock` | **20 Gutenberg viewer posts:** old `$blocks[0]` and new `findViewerBlock` return the same block in every case |
| Elementor (`ModelViewer.php:525`) | **502 widgets:** no `backgroundColor` stripped |
| Legacy tdvb block | Post 14784 renders `--tdvb-w:60%`. model-viewer measures 720 px in a 1,200 px column, with `auto-rotate`, `camera-controls`, `exposure=1` and `shadow-intensity=0`. |

Both engines: `O3DViewer` keeps its zoom default. The block's new O3DV Zoom toggle re-applies in an effect (`Basic3DViewer.tsx:32-35`). No Woo product on dev.local uses O3DV, so that path is covered only by code reading and by the QA agents.

Enqueue handles still register and enqueue on every path:
- the shortcode keeps its old `$meta('currentViewer')` check;
- Woo now uses the computed viewer (`Product.php:189`);
- block, Elementor and legacy block are unchanged.

### MEDIUM, intentional render change

**Products saved with "Force To Change Position" now show a viewer.** In `inc/Woocommerce/SingleProduct.php:49-54`, the early return no longer checks `force_to_change_position` or `is_custom_selector`.
- **Before:** in 2.1.2, a product with either key set to '1' showed **no** viewer through the gallery hooks on compatible themes. `force_to_change_position` was a *free* product field in 1.8.x (Premium `5a3de19:inc/Woocommerce/ProductMeta.php:75`).
- **Now:** in 2.1.3 such a product shows the viewer at its saved `viewer_position` (top, bottom or replace).
- **Reach:** dev.local has 0 such products. This is closer to what those users chose, but it is visible.
- **Fix:** either keep it and add a changelog line, or restore only the free-origin `force_to_change_position` check. `is_custom_selector` is Pro's, so free must not keep reading it.

### Other notes
- `[3d_viewer_product]` now calls `isViewable()` (`Shortcode.php:154`). Guests no longer see draft, private or password-protected products through it. This is intended and is in the changelog.
- Legacy block: a block saved with an empty or invalid `width` used to fall back to `auto` (model-viewer's 300 px). It now falls back to `100%` (`3d-viewer-block/build/render.php:57`). The sidebar always writes a unit value, so this is LOW.

## 5. Rule 3: errors

| Check | Result |
|---|---|
| `php -l` on all 70 changed PHP files (PHP 8.4) | pass, no output |
| Grep for PHP 8-only syntax in changed PHP | no real hits (only `@param mixed` in docblocks). `?self` typed properties are 7.4-safe. |
| `npx tsc -p tsconfig.json --noEmit` | pass (exit 0) |
| `bash bin/wporg-check.sh <release> --links` | `wporg-check: 0 error(s), 11 warning(s)`; all 11 are 520s from bplugins.com and freemius.com (see §7) |
| `bash tests/wporg/coexist.sh <release> 7.4` (output to the scratchpad) | all 18 asserts `ok`, `exit=0`. Debug logs have 0 lines naming `3d-viewer`; the rest is core double-registration noise from a second `wp-load`. |
| Plugin Check CLI, every severity (`--include-experimental --include-low-severity-errors --include-low-severity-warnings --slug=3d-viewer`, `cli.php` copy without the drop-in hook, `--skip-plugins --skip-themes`) | `Success: Checks complete. No errors found.` A canary copy with a planted bad file gave the expected ERROR and WARNING rows, so the run really scans. `wp-content/object-cache.php` was absent before and after. |
| Plugin Check Tools screen, Playground PHP 7.4, port 9435, all 5 categories ticked | The 30 static checks returned `"errors":[],"warnings":[]`. The 5 runtime checks (`enqueued_scripts_size`, `enqueued_styles_size`, `enqueued_styles_scope`, `enqueued_scripts_scope`, `non_blocking_scripts`) returned **HTTP 400 `0`**, and the UI still printed "No errors found". Recorded as not verified (§7). |
| CI on `d291e13` (run 47486272585) | All jobs passed: build, Plugin Check strict (the original `cli.php` with its drop-in and the plugin active, so the runtime checks run; output `Success: Checks complete. No errors found.`), clean install on PHP 7.4 and 8.3, coexistence |
| dev.local frontend with `curl`, Local PHP log diffed (102,342 lines before, 102,342 after) | 10 URLs: block and shortcode page, `[3d_viewer_product]` page, tdvb page, Elementor page, 4 products (top, replace, merge, bottom), 2 CPT permalinks (301/404, not public). **0 new log lines**, and 0 `Fatal`/`Warning`/`Notice`/`Deprecated` in the HTML. |
| Headless Chrome as a guest on the 8 rendering URLs | **0 console errors, 0 page errors.** model-viewer loaded on every page. No `[object Object]` in the HTML. The only remote requests came from `fonts.googleapis.com` (a `wp:html` `<style>@import` in the page 4030 content, not the plugin) and `s.w.org` (core emoji). |

No failures can be attributed to this release.

## 6. Release hygiene and wp.org compliance

### Hygiene (all LOW)
- `inc/Helper/Utils.php:389`: `safeMediaUrl`'s docblock now sits above `safeStyleAttributes`' docblock. Move it down to `safeMediaUrl()`.
- `3d-viewer.php:22-29`: two stacked docblocks. The first describes the activation flag but sits above `bp3d_premium_is_active()`. Move it to `bp3d_flag_onboarding_redirect()`.
- `languages/3d-viewer-*-4b86ed9c14b20cb5308fd5104f9ef92d.json` (7 files): built for a non-existent `build/fluentcart-a.js`. Harmless dead files; fix the `.po` reference.
- `vendor/bfields/package.json:3` says `1.1.0`, while `bootstrap.php:32` and `readme.txt:363` say `1.1.1`. Align them.
- `features.ts:86`: the Compare row "Loading progress as a percentage" still says "In the Gutenberg block and Elementor widget". Classic and Woo now have it too.
- `readme.txt:407`: the 2.1.3 entry is dated "4 December, 2026". Set the real release date.
- `readme.txt:573-605`: historic changelog lines label now-free features "(Premium)": AR, Capture Button, Zoom In/Out Button, HDR skybox. Not an upsell, but trimming them also frees words. The Description plus custom sections are at **2,436 of 2,500** words by Plugin Check's parser (whitespace count).
- Pre-existing:
  - the classic "Decoder" and "Draco File" fields (`inc/Field/Viewer.php:260-283`) only set an unused `data-decoder`, so they do nothing on the front end;
  - classic `bp_3d_zoom_in_out_btn` and `bp_3d_progressbar` have field default `true` but a render fallback of `'0'`. This matters only for posts saved before those fields existed.
- **Premium port:** `safeStyles`, `Block::findViewerBlock`, the Woo viewer choice and the `SingleProduct` change need a manual port (Premium still reads `force_to_change_position` and `is_custom_selector`, `../3d-viewer-premium/inc/Woocommerce/SingleProduct.php:51-52`).

### MEDIUM (not blocking, decide before submitting)
- **Demo "PRO" badges** (`src/admin/dashboard/utils/data.tsx:180`, `:184`, `:189`): the HDR lighting, AR ("See It in Your Room") and mobile poster demos carry a PRO badge, while lighting, HDR skybox, AR and posters are free. If those demos really depend on Pro-only code (ruler, dimensions, tone mapping, a mobile-only poster), retitle them. If not, set `pro: false`.
- **Vendored bfields** ships a generic Pro lock: a `"Pro"` badge (`bfields-badge--pro`), `bfields-row--locked` and `disabled:n.pro` in `vendor/bfields/build/index.js` and `index.css`, plus `pro` handling in `php/includes/Schema.php:641`, `Sanitizer.php:148` and `Choices.php:273`. Free never sets `pro`, since `Registrar.php`'s `bp3d-readonly → pro` mapping was removed. A reviewer reading vendor code could still take it for a lock helper. Strip `pro` support from the copy bundled with free, rebuilding in the bfields repo.
- **Dokan:** a lapsed-Pro site with stored `access: selected`, `fields`, `quota_mb` or `approve_live` now lets every enabled vendor edit every 3D field. This was Raju's decision, and the changelog states it (`readme.txt:411`).

### wp.org compliance table

| Area | Result | Evidence |
|---|---|---|
| Trialware | pass | wporg-check finds no licence checks and no `isPremium`/`isPro`. The `isPremium` dashboard and onboarding branches were removed. The block's premium notice became a working Zoom toggle (`Options.tsx:36`). Free never reads Pro's Dokan limits or upload cap. |
| Pro leftovers | pass (see the MEDIUM on bfields) | Slider, thumb and hotspot CSS removed (`Style.tsx`, `style.scss`, `common.scss`); `'tier'` removed (`FluentCart/AdminPage.php`); `bp3d-readonly → pro` removed; `PremiumPanel` is imported directly (`ModelForm.tsx:14`). wporg-check finds no Pro-lock CSS. |
| Upsell wording | **FAIL** | Auto-rotate is sold as Pro while the free tdvb block has it (§2). Demo badges are a MEDIUM. |
| Parity | pass | Woo reads every Woo setting (`Product.php:87-100`), including the new `bp_3d_progressbar`, `bp_model_progress_percent` and `bp_3d_fullscreen` switches (`Settings.php:171-202`). Classic gained `bp_model_progress_percent` (`Viewer.php:494-505`). The block gained Zoom, which mirrors Elementor's existing `zoom` (`ModelViewer.php:242`). Merge honours `3d_woo_switcher` (`SingleProduct.php:107`). wporg-check finds no hardcoded switches. |
| Post type | pass | `template_lock` removed and `menu_position` set to 81 (`PostTypeModelViewer.php:221`). The shortcode renders only `b3dviewer/modelviewer`. |
| Remote | pass | wporg-check finds no CDN hosts. Codestar Font Awesome is local (`setup.class.php:567-569`), with no Google webfonts and a blank tile URL. Decoders are bundled. Freemius has `'pricing' => false` (`3d-viewer.php:104`) and the `pricing_url` filter (`:116`). The guest frontend made no plugin requests to other hosts. |
| External services | pass | The hosts found in the bundles (api.bplugins.com, 3d-viewer.bplugins.com, api.wordpress.org plus ps.w.org, checkout.freemius.com, api.freemius.com, youtube-nocookie.com, Scene Viewer) are all documented under `== External Services ==` (`readme.txt:261-320`). |
| Source | **FAIL** | Tags missing (§2). bpl-tools pin `4f63ee3` matches the clean local `../bpl-tools` HEAD and is public. The bfields `ui/` source ships in the zip. |
| Libraries | **FAIL** ("current") | GPL-compatible and listed, but outdated (§2). Codestar's unused fields are excluded (wporg-check). |
| Functional QA | covered by separate QA agents | Not run here. |
| Coexistence | pass (stub) | coexist.sh passes both load orders. Free never deactivates Premium (no `deactivate_plugins`). The activation flag defers (`3d-viewer.php:51`). Uninstall defers to Premium in any folder. Real-Premium coexistence is covered by the separate agents. |
| Security | pass | `safeStyleAttributes` runs in PHP on the classic, Woo, block and Elementor paths, with a JS mirror in `safeStyles.ts`. A `uniqueId` allowlist is in place. `isViewable` covers both shortcodes. `getBlock` checks the block name at any depth. Codestar save, import, export and reset handlers check capability and nonce (`actions.php`, `*-options.class.php`); `csf_get_icons` removed. ABSPATH guards pass Plugin Check. |
| Activation | **FAIL** (notices) | Activation is silent: CI clean install passes on 7.4 and 8.3. The redirect happens only after a single explicit activation and is time-boxed (`Onboarding.php:228-240`). CSS and JS load only on the plugin's screens. But other plugins' notices are removed on the Guided Setup screen (§2). |
| Readme and headers | pass | wporg-check passes (`Requires PHP` 7.4, `Requires at least` 6.5, Stable tag = Version = `BP3D_VERSION` 2.1.3, apiVersion 3, no `?filter=5`, no hidden files). Word count 2,436 of 2,500. Plugin Check's `plugin_readme` check is clean. No sale banner. |

## 7. Not verified

- **Plugin Check Tools screen runtime checks.** I ran a real attempt on Playground PHP 7.4, port 9435, with every category ticked:
  - the first try with 6 workers fataled, because the `object-cache.php` drop-in is not shared between workers;
  - with `--workers=1`, the 5 runtime checks got HTTP 400 `0` from admin-ajax. This is most likely Plugin Check's test-table prefix not knowing the session user.
  The static checks ran clean. The runtime checks *did* run clean through the CLI in CI (`d291e13`), but the Tools screen itself is unverified. Run it once on a normal (non-Playground) PHP 7.4 site before submitting.
- **Links to confirm in a browser** (curl gets 520): `https://3d-viewer.bplugins.com`, `https://bplugins.com/docs/3d-viewer/`, `https://bplugins.com/privacy-policy/`, `https://bplugins.com/products/3d-viewer/`, `https://bplugins.com/products/3d-viewer/#demos`, `https://bplugins.com/products/3d-viewer/pricing`, `https://bplugins.com/support/`, `https://bplugins.com/terms-of-service/`, `https://freemius.com/privacy/`, `https://freemius.com/terms/`, `https://freemius.com/wordpress/usage-tracking/8795/3d-viewer/`. gnu.org answered this time (no warning).
- **Functional QA and real-Premium coexistence:** covered by the separate QA agents.
- **Admin screens on dev.local** (editor, settings, dashboard console): not loaded. Logging in would write session meta. Covered by the QA agents and by CI's clean install.
- **`vendor/bfields/build` reproducibility** from the shipped `ui/`: not rebuilt, since rebuilds happen only in the bfields repo.
- **PHP 7.4 lint:** local PHP is 8.4. PHP 7.4 execution is covered by coexist.sh (Playground 7.4) and CI's 7.4 clean install.
- **WooCommerce Advanced (O3DV) rendering:** no product on dev.local uses it. Checked by code reading only.

## 8. Assumptions

- Baseline: `v2.1.2`, as the caller set. The zip in `zip/3d-viewer.zip` is the release candidate; it was not rebuilt.
- dev.local runs this repo's HEAD code (free 2.1.3 active, Premium inactive), so its renders reflect 2.1.3.
- **dev.local fixtures:** none created and none deleted. Old data (classic posts since March 2025) made a `[bp3d-release-check]` fixture unnecessary.
- **Writes outside the scratchpad:** none, except this report. `wp eval` runs were read-only queries with `DISABLE_WP_CRON`.
- Removing Pro-only reads (the Dokan restrictions, `is_custom_selector`) is treated as required by the wp.org rule "free must not read Pro-saved settings to restrict free behaviour", not as a rule-2 violation.
- Scratch files are in the scratchpad's `gate/` folder.

---

## Addendum: Functional QA and real-Premium coexistence (4 Playground agents, PHP 7.4.33, 5 Dec 2026)

Combined verdict: **DO NOT SHIP.** Agents: viewer post type + Settings (port 9431), block (9432), WooCommerce + Elementor (9433), dashboard + coexistence (9434/9436/9437). Built zip only. No repo, Premium or dev.local changes. Every agent's plugin output in debug.log was empty.

### More wp.org rows that fail (BLOCKER under step 5)

| # | Rule | Where | Finding |
|---|---|---|---|
| Q1 | Parity | `inc/Addons/ModelViewer.php:249` (condition), `:471` | The Elementor `zoom` control only shows for modelViewer, so Elementor nulls it for O3DViewer. `O3DVSettings.zoom` is always false: an Advanced Elementor viewer can never zoom. The block offers Zoom for Advanced, default true. |
| Q2 | Pro leftovers / options that do nothing | `inc/Field/Settings.php:241-267` vs `inc/Addons/Blocks.php:74-77` | The Woo selectors Gallery Item, Gallery Item Active and Gallery Thumbnail Item are saved but never read. Only Premium uses them. |
| Q3 | Options that do nothing | Decoder / Draco File / Bin File: `inc/Field/Viewer.php:258-283`, `ModelForm.tsx:120-155`, `inc/Addons/ModelViewer.php:150-165` | A Draco model decodes the same with "None". `bp_3d_decoder_draco_file`, `binFile` and `bin_file` are never read. Three render paths are affected. |
| Q4 | Options that do nothing | Progress bar: `ModelViewer.tsx:226,231` + `Style.tsx:32` | The plugin's own loader always fills the progress-bar slot, so hiding the built-in bar changes nothing visible (screenshots on vs off are byte-identical). |
| Q5 | Free reads Pro data to restrict itself | `inc/Woocommerce/Product.php:90,93` | Product meta `bp_3d_zooming` (no control in free) overrides the global Enable Zoom. Raju decides: honour old data, or ignore it. |
| Q6 | Remote dashboard images | `src/admin/dashboard/Components/dash/OurPlugins.tsx:17,73` | The Our Plugins tab loads 6 icons from `ps.w.org`. CLAUDE.md bans them, though the readme documents them. |
| Q7 | Upsell wording | `src/admin/dashboard/utils/data.tsx:179,184,189,111` | PRO badges on the AR, mobile poster and control-layout demos, which are free. The Welcome tab promises auto-rotate in the block that lacks it. Same issue as blocker 1 above; the main review rated it MEDIUM, the strict rule makes it a BLOCKER. |
| Q8 | Options that do nothing | `src/hooks/useProductStyles.ts:29-46` | Gallery Trigger Selector: the effect exits before the viewer mounts and never re-runs. |

Confirmed by QA: blockers 1 (auto-rotate labelled Pro) and 2 (Guided Setup hides notices; there is also CSS at `inc/admin.php:166`).

### HIGH

- **H-Q1, old bug (since v1.8.9):** `Style.tsx:51-76`. An old block with string sizes (`"height":"350px"`) collapses to 0 px height after a tablet or mobile height edit. Two `setAttributes` calls overwrite each other, and onChange spreads the string. Breaks backward compatibility.
- **H-Q2, CI:** Playground ignores `--php` unless the blueprint sets `preferredVersions`. Neither `tests/wporg/blueprint.json` nor the inline blueprint in `coexist.sh` pins it, so the "PHP 7.4 / 8.3" CI jobs may run 8.5. Add the pin and assert `PHP_VERSION`.

### Passed

- Coexistence with real Premium 2.3.0 in both load orders: free stays idle, never deactivates Premium, takes over and renders a Premium-saved model, and its uninstall keeps shared data (zz- and a- folders). The plain `3d-viewer-premium/` folder uninstall case was not exercised.
- Activation (single: redirect, no output; bulk: no redirect), menu position 81, Freemius pricing page goes to `#/pricing` with no checkout script, demo iframes load on click, assets stay on the plugin's own screens.
- Every CPT, Settings, block and Woo position option saves and reloads, apart from the items above. No `[object Object]`. The loading percentage counts to 100. No remote requests from the plugin on the front end. No trialware controls.

### MEDIUM / LOW (not blocking)

- **Woo:** "Auto" loading becomes eager (`Product.php:94-95`). With position None on block themes or in compatibility mode, the scripts still load (`SingleProduct.php:74-94`). Storefront no-sidebar layout overflow (`themes.scss:108`).
- **Elementor:** an extra Download button for Advanced (`ModelViewer.php:271`). Width and height are not per device, and the units differ from the block.
- **CPT and block:**
  - the loading percentage never shows in the editor previews;
  - Enable Zoom is hidden for Advanced but still applied;
  - `background-color: null/undefined` in the CSS;
  - two never-edited old blocks share `uniqueId` "uniqueId" and fight over CSS (`render.php`);
  - `requestFullscreen` rejection is not caught;
  - preview scripts load on block-editor viewers (`EnqueueAssets.php:85`).
- **Dashboard and uninstall:**
  - with WP_DEBUG on, `BP3D_VERSION = time()` (Premium uses SCRIPT_DEBUG);
  - uninstall leaves `bp3d_model_viewer_import_ver` and auto-drafts;
  - "Contact Support" links to the ideas page.

### Not verified

- Real AR, Quick Look and fullscreen on a device.
- Media-library uploads.
- Classic admin UI for the Woo settings and product box.
- Variable products.
- Tablet and mobile breakpoints in Woo.
- Running uninstall with free alone. Done only in Playground; never on dev.local.

Evidence lives in `/private/tmp/claude-501/s/921146021819/scratchpad/qa-{cpt,block,woo,dash}/`.

---

## Addendum 2: fixes and re-test (5 Dec 2026)

Fixed in the working tree, uncommitted:
- **Blocker 1 / Q7 (upsell wording):** the Feature Comparison row now reads "Autoplay". "auto-rotate" is removed from the Guided Setup Pro card and from the Welcome tab's block and Elementor steps. The HDR Lighting and AR demos lose their PRO badge.
- **Blocker 2 (hidden notices):** `suppress_setup_notices()` and the CSS that hid notices are removed. Only `#wpfooter` stays hidden.
- **Q1 (Elementor zoom):** Enable Zoom now applies to the Advanced viewer too. This is a behaviour change: old Advanced widgets now zoom by default, as the block does.
- **Q2 (Woo selectors):** Gallery Item, Item Active and Thumbnail selector fields are removed. Stored values are kept by `preserveSettings`.
- **Q3 (Decoder):** the Decoder, Draco File and Bin File controls are removed from the block, the CPT and Elementor. Saved keys are kept, and Draco models still load.
- **Q4 (Progress bar):** the switch now drives `.bp3d_loader`. A missing CPT key counts as on, both in the editor and on the front end.
- **Q8 (Gallery Trigger Selector):** the trigger offset moved into the ResizeObserver hook, and the custom selector gets the same offset.
- **H-Q2 (CI PHP version):** `run.sh` and `coexist.sh` now pin `preferredVersions` and assert `PHP_VERSION`.
- **Blocker 3 (tags):** `3d-viewer-block` v1.2.2 pushed at `761d07a`. Free `v2.1.3` waits for the commit. No bfields commit matches `vendor/bfields`, which ships its source in `vendor/bfields/ui/`; Raju decides.
- **Readme:** three changelog lines added under 2.1.3.

Checks, all passing:
- `tsc`.
- `php -l` with PHP 7.4.30.
- `npm run build`, then `wporg-check` on the rebuilt zip: 0 errors, 0 warnings.
- `coexist.sh` on 7.4.33: 20/20.
- `run.sh` clean install on 7.4.33: passed.
- A Playground re-test agent on the rebuilt zip, PHP 7.4.33: all 7 fixes pass, with no regressions, no 3d-viewer PHP notices, no plugin console errors, and no undocumented remote requests.

Still open:
- Blocker 4 (library versions): Raju's call.
- Q5 (`bp_3d_zooming` product meta): Raju's call.
- Q6 (ps.w.org icons): Raju's call.
- Free tag v2.1.3, after the commit.
- bfields tag.
- Plugin Check Tools screen at runtime on a normal PHP 7.4 site.
- Translations for the reworded strings.
- H-Q1 (old block string sizes).
- Premium port of the Elementor zoom fix.
