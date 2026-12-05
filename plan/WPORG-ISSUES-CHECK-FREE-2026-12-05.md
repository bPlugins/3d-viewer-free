# wp.org closure issues: check against 3D Viewer (free), 5 Dec 2026

The source is the "Unique Issues" tab of the sheet *[WordPress Plugin Directory] Closure Notice - Guideline Violation*: 57 rows, gathered from the closure emails of several bPlugins plugins plus our own checks. Each row was checked against 3D Viewer free.

**What was checked:** the built `zip/3d-viewer.zip` (15:15 today, newer than every source file, so it matches the current working tree on `fix/wporg-closure`), plus the source.
- `bin/source-check.sh`: 0 errors, 0 warnings.
- `bin/wporg-check.sh` on the unzipped zip: 0 errors, 0 warnings.
- Then a manual check of each row: greps of the zip, code reading, GitHub tags, npm versions, and every readme link.

**Not done:** Plugin Check and the Playground clean-install and coexistence tests were not re-run on the uncommitted tree. CI ran them last on `d291e13`.

## Result

| | Count |
|---|---|
| ❌ Issue present: must fix before replying to the review | **2** (rows 3 and 24) |
| ⚠️ Not checked here (Premium port) | 1 (row 55) |
| ✅ Not present / already fixed | 45 (rows 15 and 50 carry a low-risk note) |
| N/A: feature not in this plugin | 8 |
| Process item | 1 (row 46) |

### Must fix

1. **Source tags (row 3).**
   - `bPlugins/3d-viewer-free` has no tag `v2.1.3` (the latest is `v2.1.2`), although the readme names it (`readme.txt:259`).
   - bfields tag `v1.1.1` exists only in the local `../bfields` repo. Its commit `d81ff7d` is on no remote branch, so the bfields source behind `vendor/bfields` is not public on GitHub.
   - `bPlugins/3d-viewer-block` `v1.2.2` is now pushed ✅.
   - The zip also contains 22 uncommitted file changes. Commit them first, then tag that commit `v2.1.3` and push it. Push bfields `main` and `v1.1.1` as well.
2. **Outdated libraries (row 24). Done later on 5 Dec (uncommitted), see the note under the table.** Bundled version → latest stable at the time of the check:
   - @google/model-viewer 4.2.0 → 4.4.0
   - Online 3D Viewer 0.15.0 → 0.18.0
   - meshoptimizer decoder 0.18.1 → 1.3.0
   - web-ifc 0.0.55 → 0.0.81
   - rhino3dm 8.4.0 → 8.35.0
   - occt-import-js 0.0.22 → 0.0.23
   - draco3d 1.5.7 → 1.5.9
   - Font Awesome (inside Codestar) 5.15.4 → 7.3.1. The email names "Font Awesome 5" explicitly.

   Codestar 2.3.1 and Freemius 2.13.5 are current. The email names "Online3DViewer 0.15 (latest 0.18), rhino3dm 8.4, web-ifc 0.0.55, meshopt 0.18" word for word, so this will be flagged again. Update each viewer together with its decoders, and update the readme's Third-Party versions.

### Low risk (decide)

- **Codestar `csf` text domain (row 15).** About 156 Codestar strings use `'csf'` (bfields uses `'bfields'`). The b-chart email flagged "226 strings in csf" as a text-domain mismatch. CLAUDE.md allows vendored libraries to keep their own domain, but a reviewer may flag it again. Options: keep it and explain in the review reply, or switch Codestar's strings to `'3d-viewer'`.
- **bpl-tools leftovers in the embedded 3D Viewer Block (row 50).** `3d-viewer-block/build/index.css` has a `.bPlNotice.premium` style. `index.js` has a disabled global-colours module (`enabled:false`, `upgradeUrl:""`). Neither is shown or used: there is no lock, no badge, and no upsell. A strict reviewer could still call it a Pro leftover. Fix it in `../3d-viewer-block`, never here.
- **bfields version mismatch (row 3).** `vendor/bfields/package.json` says 1.1.0, while `php/includes/load.php` (`VERSION`) and the readme say 1.1.1. Align them in the bfields repo when tagging.

## Every issue

| # | Issue (from the sheet) | 3D Viewer free | Evidence |
|---|---|---|---|
| 1 | Block apiVersion 2 | ✅ | Both blocks use apiVersion 3: `src/blocks/3d-viewer/block.json:3`, `3d-viewer-block/build/block.json:3` |
| 2 | Remote images/video (Unsplash, MDN, Imgur, i.ibb.co, picsum, vidstack…) | ✅ | No remote media in any bundle. Dashboard images are local `admin/images/dashboard/*.webp` |
| 3 | No public source / missing git tags | ❌ | See "Must fix" 1 |
| 4 | Google Fonts without consent | ✅ | No `fonts.googleapis` in shipped code. Codestar's typography field (the webfont loader) is left out of the zip. Inter is bundled locally (`build/fonts/`) and listed in the readme |
| 5 | TikTok embed.js on every page | N/A | |
| 6 | Non-GPL libraries (GSAP, Fancybox) | ✅ | None bundled |
| 7 | Files missing from SVN, plugin doesn't start | ✅ | The zip has all files (Freemius loads via `vendor/composer/autoload_files.php`). The CI clean install activates the built zip on PHP 7.4 and 8.3 |
| 8 | Template Library phones home without opt-in | ✅ / N/A | No template library. The only remote calls are from wp-admin tabs (product API, wp.org API) when they are opened, and all are documented |
| 9 | Trialware (locked features, Pro-only uploads, Dokan reading Pro settings, hardcoded `loadingPercentage`…) | ✅ | No plan checks or `isPremium` (source-check). All 26 upload types can be picked (`Utils::SUPPORTED_MIME_TYPES`). Dokan no longer reads Pro's restrictions. `loadingPercentage` is honoured. The "auto-rotate" upsell was removed from `features.ts:70` and `StepCustomize.tsx:78` (uncommitted). The remaining "Pro only" rows (hotspots, gallery, variations, autoplay, camera angle, tone mapping, presets) have no code in free |
| 10 | Decoders and Font Awesome from CDNs | ✅ | No CDN URL in any shipped file. Decoders are in `public/js/libs/`, and Font Awesome is local in Codestar |
| 11 | bfields in `lib/`, URL from a hardcoded path | ✅ | `vendor/bfields/`, URL from `plugin_dir_url()` (wporg-check "File locations" passes) |
| 12 | Analytics ranges or counts artificially capped | N/A | No analytics feature |
| 13 | Review link filtered to 5 stars | ✅ | None |
| 14 | `WP_PLUGIN_DIR` / `WP_PLUGIN_URL` | ✅ | None outside the vendored SDKs |
| 15 | Text domain ≠ slug | ✅ / ⚠️ | All plugin strings use `'3d-viewer'` (PHP and JS). Codestar keeps `'csf'`: see Low risk |
| 16 | "Requires at least" invalid or mismatched | ✅ | `6.5` and PHP `7.4` in both `3d-viewer.php:11-12` and `readme.txt:4,6` |
| 17 | AJAX calls a request-chosen method (recursion) | ✅ | No `$this->{$var}()` dispatch |
| 18 | Shortcode output not escaped | ✅ | `inc/Shortcode/Shortcode.php` escapes every value (`esc_attr`, `esc_url`, `esc_html__`) |
| 19 | Magnific Popup unmaintained | ✅ | Not bundled |
| 20 | Gettext without a domain, or with a variable | ✅ | No hits in plugin PHP |
| 21 | Save/import/reset without a capability check | ✅ | Every handler checks a nonce and a capability: `OnboardingNotice::dismiss`, `Onboarding::handle`, `AdminUi::handleSwitch`, Codestar `set_options`, export/import/reset (`csf_backup_allowed`), chosen and `get_shortcode` |
| 22 | Deactivates other plugins; YouTube iframe without consent | ✅ | No `deactivate_plugins`; free stays idle beside Premium. The YouTube (nocookie) tutorial loads only on click and is documented |
| 23 | Request sets a cache key or expiry | ✅ | Transient keys and TTLs are fixed (`AdminUi.php:384`, `Dokan/ProductEditor.php:190`) |
| 24 | Outdated libraries | ✅ (5 Dec, uncommitted) | Updated: model-viewer 4.4.0, o3dv 0.18.0, Draco 1.5.9, Basis 1.50, occt-import-js 0.0.23, rhino3dm 8.35.0, web-ifc 0.0.81, meshoptimizer 1.3.0, Font Awesome 7.3.1. Readme and `public/js/libs/README.txt` updated |
| 25 | Undocumented external services | ✅ | The readme documents the bPlugins API and demo site, the wp.org API with ps.w.org icons, Freemius, Freemius Checkout, YouTube (nocookie) and Scene Viewer. Plugin PHP makes no `wp_remote_*` calls |
| 26 | Direct core includes | ✅ | Only `wp-admin/includes/*.php` inside functions (`VendorUploadGuard.php:245`, `Onboarding.php:64`) |
| 27 | Form block lets visitors register as Editor | N/A | |
| 28 | `register_setting` without sanitization | N/A | No `register_setting` |
| 29 | Unclosed `ob_start()` | ✅ | Every buffer closes, including the early return (`Shortcode.php:96`) |
| 30 | Menu position too high | ✅ | 81 (post type), 90 (settings), 91 (Dokan) |
| 31 | Missing ABSPATH guard | ✅ | Both checks pass on every PHP file |
| 32 | HEREDOC | ✅ | None |
| 33 | Freemius without collision protection | ✅ | SDK 2.13.5 picks the newest copy via `start.php`. It loads inside the Premium guard |
| 34 | Editor picks an option prefix (`update_option`) | ✅ | Codestar backup only touches registered option pages, and checks the capability |
| 35 | Redirect after bulk activation; hides other notices; CSS on every admin page | ✅ | Activation flag skips bulk, network, CLI, AJAX and Premium (`3d-viewer.php:46-55`). Freemius skips `activate-multi`. Notice hiding was removed from `inc/admin.php` (uncommitted). Assets load only on the plugin's screens. The "Start Guided Setup" notice can be dismissed |
| 36 | `[3d_viewer_product]` shows drafts or private products | ✅ | `Shortcode::isViewable()` (`Shortcode.php:154`) |
| 37 | CSS injection through style values | ✅ | `Utils::safeStyleAttributes()` on every render path. `3d-viewer-block/build/render.php:22,27` validates lengths and colours |
| 38 | Shortcode renders the first block unchecked | ✅ | `Block::getBlock()` → `findViewerBlock()` |
| 39 | PHP 8 syntax with a lower "Requires PHP" | ✅ | No PHP 8 syntax or functions. Requires PHP 7.4. CI runs on 7.4 |
| 40 | Activation not clean with WP_DEBUG | ✅ | CI clean install and coexistence run with WP_DEBUG on (`tests/wporg/blueprint.json:8`). Not re-run on the uncommitted tree |
| 41 | SweetAlert2 tracking versions | ✅ | Not bundled |
| 42 | Unquoted `uniqueId` attribute | ✅ | `build/blocks/3d-viewer/render.php`: `wp_unique_id()`, quoted |
| 43 | Demo iframes undocumented | ✅ | The demo iframe opens only on click (`Demos.tsx`). `3d-viewer.bplugins.com` is documented |
| 44 | Readme links return 404 | ✅ | All 60 readme URLs return 200 in a browser |
| 45 | `dash.all.min.js` SOAP schema URL | N/A | |
| 46 | Resubmission: reply within 60 days | Process | Review must pass before **2 Feb 2027** |
| 47 | Analytics collector accepts fake counts | N/A | |
| 48 | `template_lock` on a post type | ✅ | None |
| 49 | Pro templates called "locked" | ✅ | The word "locked" appears nowhere |
| 50 | Unused lock code (readonly fields, `tier`, Pro CSS) | ✅ / ⚠️ | No `bp3d-readonly`, `'tier'`, `'pro' => true`, `.bplProIdentifier` or Pro-only front-end CSS. Minor bpl-tools leftovers in the embedded block: see Low risk |
| 51 | Images from googleusercontent | N/A | |
| 52 | Readme says "administrators" but Help & Demos is `edit_posts`; ps.w.org logo | ✅ | The readme says "someone opens those tabs"; Guided Setup is `manage_options` and the readme says "administrator" there. ps.w.org is documented |
| 53 | Readme links the free Codestar edition | ✅ | `readme.txt:358` says Premium edition |
| 54 | Readme near the 2,500-word cap | ✅ | 2,432 / 2,500 |
| 55 | Fixes only in free | ⚠️ | Premium was not checked here. It has its own uncommitted changes. Port by hand, and never commit it from this workspace |
| 56 | ps.w.org logos; Freemius pricing page | ✅ | `'pricing' => false`, a `pricing_url` filter to Help & Demos `#/pricing`, and `is_pricing_page_visible` false (`3d-viewer.php:104-120`) |
| 57 | Podcast feed AJAX open to guests; SSRF; SSL verify off | N/A | No `nopriv` handlers and no server-side remote fetches |

**Update, 5 Dec:** row 24 is fixed in the working tree. Each viewer was patched the same way as before: local `libs/` paths, no CDN defaults, and the zoom switch. All decoders were tested on IFC, 3DM, STEP, IGES, BREP, Draco, KTX2, meshopt, PLY and 3MF models, both in a standalone harness and on dev.local front-end pages. Still to do: rebuild `zip/3d-viewer.zip`, re-run CI, and deal with row 3 (tags).
