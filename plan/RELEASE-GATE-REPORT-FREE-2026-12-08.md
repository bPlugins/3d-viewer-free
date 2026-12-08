# Release gate: 3D Viewer (free) 2.1.3, 8 Dec 2026

## 1. Verdict

**DO NOT SHIP as the tree stands. It becomes SHIP once the release steps in B1 are done.** No code change is needed to clear a blocker: the one BLOCKER is the wp.org Source row (the candidate is not committed, three shipped files are untracked, CI is red on HEAD, tag `v2.1.3` does not exist). Two HIGH items are listed below.

- **Version under review:** 2.1.3, branch `fix/wporg-closure`, HEAD `189c3d8` **plus the uncommitted working tree**.
- **Baseline:** tag `v2.1.2` (`d2ae8d3`). The 5 Dec gate covered `v2.1.2..d291e13`; this run reviewed `d291e13..working tree` line by line for the data and render paths, and the bpl-tools removal hardest.
- **The tree changed during this run.** Another session edited source and rebuilt the zip at 08:24 (Freemius affiliate off, tag-processor script tag, Guided Setup "redirected once" flag, Elementor URL check, Codestar licence files, composer.json). Final results below are for:
  - zip `zip/3d-viewer.zip`, built 8 Dec 08:24, sha256 `28e40db4b5292ee0a3784da6f1261f721e28ca8a7fa214c02bed364c91099a0d`;
  - my own unzip of it in the scratchpad (`gate/cand/3d-viewer`). Its PHP, readme and `build/` equal the working tree at 08:43.
- **`zip/unzipped/3d-viewer` is not the candidate right now.** At 08:36 five PHP files in it were overwritten with older versions (`3d-viewer.php`, `inc/admin.php`, `inc/Base/EnqueueAssets.php`, `Onboarding.php`, `PostTypeModelViewer.php`) while another session ran the clean-install test on port 9400. Re-unzip before anyone checks or uploads that folder.

The three hard rules hold on what was checked:
- **No data loss:** nothing found.
- **Old models render the same:** no unintended change found by code reading; three intentional changes are rated MEDIUM (section 4).
- **No PHP or JS errors:** none in any run.

## 2. Blockers and highs

| Severity | file:line | Scenario | Fix |
|---|---|---|---|
| BLOCKER (Source, release step) | `readme.txt:258` (names tag `v2.1.3`); untracked `public/images/logo/3d-viewer.png`, `vendor/codestar-framework/CHANGES.md`, `vendor/codestar-framework/LICENSE.txt`; staged `.tmp-ph.mjs` | The readme says the source of `build/` is tag `v2.1.3`. That tag does not exist (`git ls-remote`: tags stop at `v2.1.2`). The public branch head `189c3d8` still imports `../bpl-tools` and has no `src/components/{BtnGroup,ColorControl,Device,InlineMediaUpload,Notice,PremiumPanel}`, so it cannot produce this zip. `bin/release-tag-check.sh` prints "ready to tag v2.1.3 at 189c3d8" on this dirty tree: tagging that commit would publish the wrong source. The three untracked files are required by new `source-check.sh` guards and by `3d-viewer.php:123`; a commit without them fails CI and ships a missing opt-in icon. `.tmp-ph.mjs` (a scratch Playwright script with a dev.local URL) is staged and would go public. | Commit the whole candidate including the three untracked files; take `.tmp-ph.mjs` out of the index (Raju decides whether to delete the file); decide on `composer.lock` and `tests/wporg/.dbg.cjs` (both untracked, new today). Push, wait for green CI, merge to `main` so `tag.yml` creates `v2.1.3`. Only then upload or reply to the review. |
| HIGH (CI) | `tests/wporg/clean-install.spec.ts:51-52`; run 47795169858 | CI is red on HEAD `189c3d8`: both clean-install jobs fail at the old line 51, `expect(SERVICE_HOSTS).toContain('api.bplugins.com')`, because that commit removed the host from the readme. The working tree fixes the assertion. With it, the spec passes locally on PHP 7.4.33 and 8.3 with Chrome 158 (section 5), but CI has not run the candidate. | Push and confirm all five jobs are green before merging. |
| HIGH (old bug, still open, not a regression) | `src/blocks/3d-viewer/Components/Backend/Tabs/Style/Style.tsx:48-72`, `:87-90`, `:105-108` | H-Q1 from 5 Dec. A block saved before 1.8.9 with string sizes (`"height":"350px","width":"100%"`): the mount effect calls `setAttributes` twice with the same stale `styles`, so only `width` becomes an object. The next height edit on Tablet spreads the string (`{0:"3",1:"5",…,tablet:"250px"}`), `desktop` is missing and the viewer collapses to 0 px. The bpl-tools port did not touch this logic. | Convert both in one `setAttributes`, and build the next value from a normalised object. Add a guard. Or Raju accepts it for 2.1.3 again. |

### The known clean-install failure: root cause

`tests/wporg/clean-install.spec.ts:86` (`#skip_activation` click) fails here only with Playwright's bundled browser, and is **not a plugin, Freemius or test-logic bug**:

- The local Playwright cache holds only `chromium_headless_shell-1228` (Chromium 149). WordPress 7.1 enables cross-document view transitions in wp-admin (`wp-admin/css/view-transitions.min.css`: `@view-transition{navigation:auto}`).
- In that browser, the first link click that navigates wp-admin throws `Transition was skipped`, and from then on `requestAnimationFrame` never fires in the tab. Playwright's "stable" check waits on it forever, so the first later `click()` hangs. In the spec that is the Skip click.
- **Reproduced with 3D Viewer inactive:** on a fresh site, clicking Hello Dolly's Deactivate link gives the same error and a dead `requestAnimationFrame` (`gate/ctl.cjs`). With 3D Viewer, the freeze starts at the activation click, two steps before the Skip click (`gate/seq.cjs`).
- With installed Chrome 158 (`WPORG_CHANNEL=chrome`) the spec passes. CI downloads Chromium 159 (Playwright build 1255) and passed the same Skip click on `a678fa1` (run 47732850737).
- Local fix: `npx playwright install chromium`, or run `WPORG_CHANNEL=chrome npm run test:wporg`. No source change needed. Since `package-lock.json` is gitignored, CI's Playwright version floats; that is the only way this could reach CI.

## 3. The bpl-tools removal (reviewed hardest)

**Builds without the sibling repo: verified.** A scratch copy holding only `src`, `tools`, `admin`, `public/images`, `package.json`, `webpack.config.js`, `tsconfig.json` and `.eslintrc.js` (no `../bpl-tools` beside it) builds with `npx wp-scripts build --webpack-copy-php`, exit 0. 25 of 29 files in `build/` are byte-identical to the zip; the other four bundles (`frontend.js`, `admin-preview.js`, `blocks/3d-viewer/index.js`, `view.js`) differ only in webpack module ids (2 bytes, from the symlinked `node_modules` path).

No other reference needs `../bpl-tools`: none in `src/**` imports or scss, `tsconfig.json`, `webpack.config.js`, `.eslintrc.js`, `package.json`, `tests/`, `.githooks/`, `bin/` (apart from the guards) or `.github/`. Remaining mentions are comments (`inc/Base/Onboarding.php:12,118`, `src/admin/onboarding/lib/save.ts:17`). The four workflow files and the composite action parse as YAML and no longer check out bpl-tools. Every package the ports import is declared in `package.json`.

**Editor CSS, old build against new (`build/blocks/3d-viewer/index.css`, 13,538 → 6,581 bytes):** only unused rules are gone (Global Colors palette, vertical device list, media area and placeholder, notice icon/list/premium, button variants other than the one used, `hasDemo`). Every rule the block uses is still there; the Get Pro button rules moved under `.bPlPremiumPanel .bPlButton` with the same values.

| Port | Original | Behaviour compared | Result |
|---|---|---|---|
| `BtnGroup` | `Components/BtnGroup/BtnGroup.js` | Same props, markup, classes, `aria-pressed`, `onChange(isActive ? defaultValue : val, def)`. The label is now inlined (`bPlLabel `, `bPlLabel mt20 mb5`), same output. | Same. Kept quirk: clicking the active button saves `currentViewer: ""` (the caller passes no `defaultValue`). Confirmed in the browser; pre-existing, LOW. |
| `InlineMediaUpload` | `MediaControl.js:19-41` | Same markup, classes, `types` default, `onChange(url)`. `value || ''` instead of `value`. | Same. |
| `ColorControl` | `ColorControl.js` classic path (Global Colors was never enabled in this plugin: `config.enabled` is false) | Saves `rgba(r, g, b, a)` from the picker and the raw theme colour from a swatch; Reset sets `defaultColor`. `forwardRef`, `fallback` and `palette` props dropped; no caller used them. Theme colours now read with a guard (`?.getSettings()?.colors || []`). | Same saved formats. Browser: swatch saved `#FFFFFF`, Reset saved `transparent`, picker saved `rgba(180, 34, 34, 0)`, no palette tabs. The alpha 0 after picking from `transparent` is pre-existing. |
| `Device` | `Components/Device/Device.js` | Same stores and fallbacks (`core/editor`, `core/edit-post`), same class names, `setDevice('Desktop'|'Tablet'|'Mobile')`. Dropped the `position`, `device`, `setDevice`, `onChange`, `style` props; both callers pass none. Added `aria-pressed` and translated labels. | Same. Browser: Tablet click set the editor device and both controls' active state; height edit saved `tablet: "250px"`. |
| `Notice` | `Components/Notice/index.js` | Same markup for the only use (`status` info, no icon). `premium` status and `isIcon` dropped. | Same. Browser: `bPlNotice info mt10`, blue text. |
| `PremiumPanel` | `ProControls/PremiumPanel/index.js` + `Components/Button` | Same markup: `<a class="bPlButton variant-secondary size-medium" target="_blank" rel="noopener noreferrer">`. `demoUrl` dropped (unused). | Same. Browser: orange button, links to `#/pricing`. |

Text domain: every string in the ports uses the literal `'3d-viewer'`. `Desktop`, `Tablet`, `Mobile`, `Get Pro`, `Enter URL`, `Reset` and `Color:` are in the `.pot`.

**Readme statements:**
- Build instructions (`readme.txt:258`): accurate, verified by the scratch build.
- `= bpl-tools =` entry (`readme.txt:352-357`): accurate. `build/` has no bpl-tools code; `3d-viewer-block/build/index.js` does. Commit `4f63ee3` is public (GitHub API) and is the local `../bpl-tools` HEAD. bpl-tools `main` has moved on to `d50071e`, and 3d-viewer-block's own CI clones bpl-tools unpinned, so the commit is right only for the local embed build.
- 3d-viewer-block `v1.2.3` and bfields `v1.1.5` tags are public. `3d-viewer-block/build/render.php` equals `src/render.php` at tag `v1.2.3` apart from the text domain. The compiled JS could not be compared: that repo does not commit `build/`, and the local `../3d-viewer-block` checkout is still at `v1.2.2` with uncommitted changes.

**MEDIUM: the embedded legacy block still ships what the new guard forbids in `build/`.** `3d-viewer-block/build/index.css` has `.bPlNotice.premium`, 11 `bPlColorPalette` rules, and `bPlMediaArea`/`bPlMediaPlaceholder` rules; `index.js` has the Global Colors code (`…/global-colors`, `upgradeUrl:""`) and the notice's `premium` icon. All of it is dead code (Global Colors is off, nothing renders a premium notice), and the Pro-lock CSS check passes. But `bin/wporg-check.sh:85-90` (the build-leftover check) looks at `build/` only, by design. A reviewer reading that folder sees the same leftovers. Fix in `../3d-viewer-block` (import single components or port them, as done here), tag, and `npm run embed:free`; or Raju accepts it.

## 4. Rules 1 and 2: data and old models

**Rule 1, passed**
- `block.json` is unchanged against `v2.1.2`, in source and in the built copy.
- `ProductMeta::sanitizeUrl` (`inc/Woocommerce/ProductMeta.php:47-54`) runs the framework's default `wp_kses_post`, then `Utils::safeMediaUrl`. Relative and http(s) URLs are kept; only other schemes are emptied. bfields calls a field's `sanitize` callable (`vendor/bfields/php/includes/Sanitizer.php:68-70`).
- A first save drops an unlisted `viewer_position` (`ProductMeta.php:318`); later saves keep a stored unlisted value (`:356`).
- `_bp3d_is_gutenberg` migration (`PostTypeModelViewer.php:82-101`) now covers every viewer instead of the first 500; it only adds missing meta and is still gated by `bp3d_model_viewer_import_ver`.
- Uninstall (`inc/uninstall.php`) now also deletes `_bp3d_product_` and three vendor meta keys, more options and a transient. It still runs only in a Freemius uninstall, only with `delete_data_on_uninstall === '1'`, and never while any `*/3d-viewer-premium.php` is installed.
- Codestar's save handler reads four named `$_POST` keys instead of the whole request (`admin-options.class.php:220-231`); they are exactly the keys the method uses (`:237-250`).
- Removed controls (Decoder, Draco file, Bin file, three Woo gallery selectors): saved keys are not deleted.
- Elementor URL check (`inc/Addons/ModelViewer.php:466-473`) is applied at render only; nothing saved changes.

**Rule 2, old payload walk for the changes since 5 Dec**

| Path | Change | Old payload result |
|---|---|---|
| Classic shortcode | `progressBar` fallback `'0'` → `'1'` (`Utils.php:508`) | A post saved before the field existed showed the loader in 2.1.2 (the loader ignored the switch) and still shows it. Same. |
| Elementor, Advanced | Zoom now comes from the new `o3dvZoom` control, default off (`ModelViewer.php:234-242`, `:463`) | 2.1.2 passed `zoom: false` for Advanced widgets (the control was hidden, so Elementor nulled it) and `Basic3DViewer` already honoured it. Still off. Same. This replaces the 5 Dec fix that would have turned zoom on for old widgets. |
| Block and front-end bundles | `FrontEnd.tsx` imports `@wordpress/i18n` | `wp-i18n` is in `view.asset.php`, `frontend.asset.php` and both `bp3d-public` registrations (`Addons.php:62`, `Blocks.php:62`). Guest page: no JS error. |
| model-viewer script tag | Rebuilt with `WP_HTML_Tag_Processor` (`EnqueueAssets.php:38-46`) | Tag keeps its id and gets `type="module"`. Models load on PHP 7.4 and 8.3 in the clean-install run. |
| WooCommerce footer viewer, block theme, WP < 6.9 | Classic handle instead of a script module (`Product.php:198-203`) | Not run (needs WP 6.5-6.8). Code reading only. |

**MEDIUM, intentional render changes (each visible on some old sites)**
- **WooCommerce Loading Type "Auto"** (`Product.php:84-101`): 2.1.2 turned `auto` into `eager`; 2.1.3 passes `auto` through. Sites that saved Auto get model-viewer's default loading. Asked for by the 5 Dec gate; no changelog line.
- **Unlisted viewer position** (`SingleProduct.php:50-55`): a product with no position, or one saved by Pro (`tab`, `thumb`), had WooCommerce's gallery replaced by the plugin's own gallery with no viewer in it; now WooCommerce's gallery stays. No viewer in either case.
- **Progress bar switch** now hides the loader where a user had switched it off (classic, block, WooCommerce). In the changelog (`readme.txt:403`).

**Still open from 5 Dec:** Q5, product meta `bp_3d_zooming` (no control in free) still overrides the global Enable Zoom (`Product.php:96,99`). Raju's call.

## 5. Rule 3: commands run

Round 2 ran on the final candidate (zip sha above, tree at 08:38-08:43). Round 1 ran on the previous build (7 Dec 20:15) and gave the same results except where noted.

| Check | Result |
|---|---|
| `PHP_LINT=<Local's php 7.4.30> bash bin/source-check.sh` | pass: `source-check: 0 error(s), 0 warning(s)`. The 7.4 lint ran (binary: `~/Library/Application Support/Local/lightning-services/php-7.4.30+6/bin/darwin-arm64/bin/php`). |
| `npx tsc -p tsconfig.json --noEmit` | pass, exit 0 |
| `npm run lint:js` | pass, 0 errors, 5 warnings (unused args, one shorthand) |
| `bash bin/release-tag-check.sh` | exit 0, but prints `ready to tag v2.1.3 at 189c3d8` on a dirty tree (see B1) |
| `bash bin/wporg-check.sh <candidate> --links` | pass: `0 error(s), 1 warning(s)`; the warning is gnu.org returning no status to curl. Readme 2,363 of 2,500 words. |
| `bash tests/wporg/coexist.sh <candidate> 7.4` | pass, 20 of 20 `ok`, PHP 7.4.33 |
| `bash tests/wporg/run.sh <candidate> 7.4` with `WPORG_CHANNEL=chrome` | pass (50.8 s), PHP 7.4.33, empty debug log |
| `bash tests/wporg/run.sh <candidate> 8.3` with `WPORG_CHANNEL=chrome` | pass (50.0 s) |
| `bash tests/wporg/run.sh zip/unzipped/3d-viewer 7.4`, bundled Chromium 149 (round 1) | **fail**, timeout at spec line 86. Root cause in section 2: local browser, not the plugin. Same with tracing off. |
| Scratch build without `../bpl-tools` | pass, output equals the zip's `build/` (section 3) |
| PHPCS as in `ci.yml` (scratch install: PHPCS 3.13, WPCS 3.4, PHPCompatibilityWP): ruleset with `testVersion 7.4-` | 0 errors, 5 warnings (`ExtendMimeType.php` 3, `Dokan/VendorModel.php` 2) |
| PHPCS `WordPress.Security.EscapeOutput`, `--ignore-annotations`, every shipped PHP file | no output (clean) |
| PHPCS `WordPress.WP.I18n` for `3d-viewer`, `bfields`, `csf` | no output (clean) |
| Workflow YAML (`ci`, `release`, `tag`, `wporg`, `build-zip`) | all parse |
| Block editor on Playground, PHP 7.4.33, WP 7.1.5, Chrome 158 (`gate/editor3.cjs`) | all six ported controls work (section 3); 0 console errors, 0 page errors; requests only to gravatar and s.w.org (core) |
| Guest front end, same site: the saved block page and `/viewer/` | model loaded on both, 645×400 and 645×350, no `[object Object]`, no PHP output, 0 console errors, 0 requests to other hosts, empty debug log |
| CI on HEAD `189c3d8` | CI workflow green; WordPress.org compliance **red** (clean install, both PHP versions). Build, source rules, Plugin Check and coexistence green. |

## 6. Status of the 5 Dec findings

| 5 Dec finding | Status |
|---|---|
| Blocker 1, auto-rotate sold as Pro | Fixed: no "auto-rotate" left in `src/admin` |
| Blocker 2, Guided Setup hides other notices | Fixed: no `remove_all_actions`; only `#wpfooter` is hidden (`inc/admin.php:147`) |
| Blocker 3, source tags | Block `v1.2.3` and bfields `v1.1.5` are public. Free `v2.1.3` still missing (B1). |
| Blocker 4, outdated libraries | Fixed: model-viewer 4.4.0, Online 3D Viewer 0.18.0, meshoptimizer 1.3.0, occt-import-js 0.0.23, rhino3dm 8.35.0, web-ifc 0.0.81, draco3d 1.5.9 all equal npm's latest today; the readme lists them |
| Q1, Elementor zoom for Advanced | Fixed with a separate `o3dvZoom` control; old widgets unchanged |
| Q2, unused Woo gallery selectors | Fixed (removed; stored values kept) |
| Q3, Decoder / Draco file / Bin file | Fixed (removed from block, CPT and Elementor) |
| Q4, progress bar switch does nothing | Fixed (`ModelViewer.tsx:229`) |
| Q5, product meta `bp_3d_zooming` overrides the setting | **Open**, Raju's call |
| Q6, ps.w.org icons | Fixed: bundled glyph (`OurPlugins.tsx:81`) |
| Q7, PRO badges on free demos | Fixed: HDR lighting, AR and mobile poster are `pro: false`. The two camera demos stay Pro; free has no start-view, lock or button-layout controls. |
| Q8, Gallery Trigger Selector | Fixed (`src/hooks/useProductStyles.ts`) |
| H-Q1, old block string sizes | **Open** (section 2) |
| H-Q2, CI PHP version pin | Fixed: `run.sh` and `coexist.sh` pin and assert; both report 7.4.33 |
| MEDIUM, bfields Pro lock | Fixed: no `pro` handling or lock classes in `vendor/bfields` 1.1.5 |
| MEDIUM, Woo "Auto" loading becomes eager | Fixed (now a MEDIUM render change, section 4) |
| MEDIUM, "Force To Change Position" products show a viewer | Unchanged, intentional; still no changelog line |
| LOW items (docblocks, stale `4b86ed9` JSON files, bfields version, features row text) | Fixed |
| LOW, changelog date | Says 7 December; set the real date |
| Plugin Check Tools screen on a normal PHP 7.4 site | **Still not done** |
| Premium ports (safeStyles, `findViewerBlock`, Woo viewer choice, `SingleProduct`, Elementor zoom) | Not checked here; still manual |

## 7. wp.org compliance table

| Area | Result | Evidence |
|---|---|---|
| Trialware | pass | source-check and wporg-check find no plan flags, lock helpers or licence checks; the ported controls have no disabled state |
| Pro leftovers | pass, with the MEDIUM on `3d-viewer-block/build` | `build/` has no bpl-tools leftovers; Pro-lock CSS check passes for every CSS file |
| Upsell wording | pass | PremiumPanel names multiple models, tone mapping and textures only; demo badges corrected |
| Parity | pass | hardcoded-switch check passes; Elementor Advanced zoom has its own control |
| Post type | pass | no template lock or block allowlist |
| Remote | pass | no CDN hosts; clean install saw no undocumented host in wp-admin and none on the front end; `has_affiliation` is off and the opt-in icon is local (`3d-viewer.php:95,123-125`) |
| External services | pass | the spec reads the allowed hosts from the readme and now requires `api.bplugins.com` to be absent |
| Source | **FAIL until B1 is done** | tag `v2.1.3` missing; public source does not match the build |
| Libraries | pass | all current (section 6); Codestar now ships `LICENSE.txt` and `CHANGES.md` |
| Security | pass | handler, REST and escape checks pass; EscapeOutput clean with annotations ignored; FluentCart viewer now calls `Shortcode::isViewable()` (`Storefront.php:148`); upload markup test passes |
| Activation | pass | silent activation on 7.4 and 8.3; another plugin stays active; bulk (`action2`), REST, AJAX, CLI and network activations set no redirect; the redirect fires once ever |
| Coexistence | pass (stub) | 20 of 20 |
| Readme and headers | pass | versions agree (2.1.3), 2,363 words, PHP 7.4 lint clean |
| Functional QA | partly | block editor controls and one guest page only (section 5) |

## 8. Other findings

- **MEDIUM:** `bin/release-tag-check.sh` says "ready to tag" with uncommitted changes. Make it refuse on a dirty tree when run locally.
- **MEDIUM:** `package-lock.json` is gitignored, so CI and the release build resolve dependency versions afresh each run (Playwright, wp-scripts). Pre-existing.
- **LOW:** each locale has 142 of 890 strings untranslated, including `Get Pro`, `Enter URL`, `Reset`, `Color:` (same as HEAD).
- **LOW:** the `_bp3d_is_gutenberg` migration now reads meta per post for every viewer in one request (two queries per viewer, once).
- **LOW:** `../bpl-codestar` has the Codestar changes uncommitted (`CHANGES.md`, `admin-options.class.php`, `LICENSE.txt`); the vendored copy equals its working tree.
- **LOW:** `safeMediaUrl` treats `host:port/file.glb` typed without `http://` as an unknown scheme and empties it. Such a URL never loaded in a browser either.

## 9. Not verified

- **Plugin Check on the candidate.** CI ran it green on HEAD `189c3d8` only; the working-tree changes have not been through it. The Tools-screen run with runtime checks on a normal PHP 7.4 site is still open from 5 Dec.
- **CI on the candidate.** Not pushed.
- **Old-data replay on dev.local.** Not re-run (dev.local was left alone). Rule 2 for the changes since 5 Dec rests on code reading; the 5 Dec replay covered everything up to `d291e13`.
- **WooCommerce, Elementor, Dokan, FluentCart and classic (Codestar) screens in a browser.** Not run. That includes the new footer-viewer branch for WordPress 6.5-6.8 block themes, the Dokan vendor metabox rule, and product URL sanitising on save.
- **Real Premium beside free.** Stub only.
- **3d-viewer-block compiled JS against its tag**, and that it was built with bpl-tools `4f63ee3`.
- **PHP 8.4 and 8.5 runtime**, real-device AR, links that curl cannot reach (gnu.org).

## 10. Assumptions and what this run created

- The candidate is the working tree as of 08:43 and the 08:24 zip. Anything edited after that is not covered.
- Source was not edited, staged, committed or reset by this run. dev.local was not touched. Nothing was deleted. The only file written in the repo is this report.
- **Created on `/Volumes/External/playground/gate-2026-12-08/`** (116 MB, server stopped, port 9461 was used):
  - `wordpress/`: WordPress 7.1.5 with SQLite, PHP 7.4. State: 3D Viewer active, Freemius opt-in skipped, pages "Viewer" (ID 4, from the blueprint) and two published "Gate block test" pages (IDs 8 and 10);
  - `blueprint.json`, `server.log`, `ci-out/` (`seed.txt`, `debug.log`).
- **Scratchpad** `/private/tmp/claude-501/s/215922632963/scratchpad/gate/`: logs of every command, the candidate unzip (`cand/3d-viewer`), the no-sibling build (`nosibling/`), a PHPCS install (`phpcs/`), a shallow clone of 3d-viewer-block `v1.2.3` (`ext/blk`), Playwright scripts and traces.
- Read-only network calls: `gh run view/list`, `gh api` (repo visibility, one commit), `git ls-remote`, `npm view`, one `git clone` and one `composer require` into the scratchpad.
