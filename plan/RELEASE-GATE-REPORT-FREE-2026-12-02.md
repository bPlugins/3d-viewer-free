# Release gate: 3D Viewer FREE 2.1.2. 2 Dec 2026

## 1. Verdict

**SHIP WITH FIXES.** There are no blockers. All three hard rules pass on dev.local. Two HIGH items must be fixed before the release:

- **H1:** the CI and release workflows cannot build the new Black Friday page.
- **H2:** the readme now promises free AR on WooCommerce products, but the code does not offer it.

Details:

- **Baseline:** tag `v2.1.1` (`3a2393d`).
- **Under review:** the working tree against that tag:
  - commits `446baa3`, `7cdf7f5`, `487602f` and `3852d66`;
  - staged: `3d-viewer.php`, `inc/Deal.php` (new), `inc/admin.php` and `src/admin/dashboard/{admin.tsx,style.scss,utils/data.tsx}`;
  - unstaged: `inc/Promo.php`.
- **Version under review:** 2.1.2.
- **Repo:** `/Users/raju/Local Sites/dev/app/public/wp-content/plugins/3d-viewer` (branch `hotfix/2.1.2`).

Summary:
- **Rule 1 (no data loss): PASS.** No new deletes, and no new writes to post meta or options.
- **Rule 2 (old models render the same): PASS.** `block.json`, `viewerDefaults.ts`, `view.tsx` and the shortcode, Woo and Elementor read paths are unchanged. Viewers on dev.local mount and load.
- **Rule 3 (no errors): PASS.** Checked with `php -l` on 7.4 and 8.4, `tsc`, ESLint, the build, the PHP log and the browser console.
- **The Black Friday page** works as designed:
  - It disappears after `2026-12-07 23:59:59 UTC`. Verified with a faked clock on both the PHP and the JS side.
  - It is admin-only and output is escaped. It has no form, AJAX or REST route, so it needs no nonce.

## 2. Blockers and highs

| Sev | file:line | Scenario | Fix |
|---|---|---|---|
| **HIGH** (reproduced) | `src/admin/dashboard/admin.tsx:7`; `.github/workflows/ci.yml:116`, `:150`; `.github/workflows/release.yml:27` | Both workflows check out bpl-tools at the pinned `5074778ffea3…`. `Admin/DealPage` does not exist at that commit (`git ls-tree 5074778 Admin/` has no `DealPage`); it was added in `82e770e`, 14 commits later. Pushing the `v2.1.2` tag runs the release workflow, and that build fails, so no zip is produced. **Reproduced:** I built `src/` against `git archive 5074778` of bpl-tools in the scratchpad. Result: `Module not found: Error: Can't resolve '../../../../bpl-tools/Admin/DealPage'`. The local build passes only because `../bpl-tools` is at `65a6787`. The pin's own comment says "Bump when the local ../bpl-tools moves", and the local copy has moved. | Set `ref:` to `65a6787` (or later) in all three places, the same commit the local build uses. `82e770e` and `65a6787` are on `origin/main`. Then let CI run once before tagging. |
| **HIGH** (reproduced) | `readme.txt:47`, `:165`, `:169`, `:173`, plus the Pro list `:82` (changed in `7cdf7f5`) | The readme now says "AR works on WooCommerce product pages too: turn on Enable AR in the product's 3D box". It also says "How do I add AR…? Turn on Enable AR in the product's 3D Product Settings box", and that the free version includes AR on Woo. The code still shows **Enable AR** only on products that already have a `bp3d_models[0]` row (data from Pro or a Dokan vendor) (`inc/Woocommerce/ProductMeta.php:172-193`). `preserveProData()` never creates that row (`:300-313`), and the viewer reads AR only from row 0 (`inc/Woocommerce/Product.php:66-69`). A free user who adds a model to a product finds no AR switch. **Reproduced:** I called `getFields()` read-only for flat-meta product 8445. Field ids were `meta_heading,bp3d_model_src,bp3d_poster_src,viewer_position,bp_model_bg`, so the AR switch is not shown. The commit message for this readme change does not mention it, and there is no code change to back it. | Either revert these readme lines to the 2.1.1 wording ("AR on WooCommerce product pages is part of Pro", and restore "AR on product pages" in the Pro list and FAQ), or ship the code that shows Enable AR for flat free products, plus a changelog line. If this is copywriter text, Raju decides the wording. |

## 3. Rule 1: data preservation: PASS

- **Writes:** the diff adds no `delete_*`, `update_option`, `update_post_meta`, `$wpdb` write or deactivation hook.
  - `Deal.php` stores nothing.
  - Promo still writes only the current user's dismiss flag (`Promo.php:474`), under the unchanged key `bp3d_promo_banner_dismissed_permanent_2026`. Admins who dismissed the 2.1.1 banner will not see it again, which is consistent.
- **`uninstall.php`:** only renames the loop variable (`$post_id` → `$bp3d_post_id`). Behaviour is unchanged: it still bails when Premium is present and is still gated by `delete_data_on_uninstall`.
- **`ExtendMimeType.php`:**
  - `.stp` is allowed only when STEP is allowed (`:164-167`), and nothing is stored.
  - The refusal text replaces core's message only for core's own "not allowed" error, and only when the caller did not set `test_type`/`mimes` (`:231-255`).
  - Smoke test: `a.iges` gives the Pro message; `a.bin` gives the Pro message without the URL hint; `a.stp`, `a.glb` and `a.txt` give `''` (core message kept).
- **Shared meta with Premium:** `_bp3d_product_`, `_bp3dimages_`, `bp3d_models` and the Woo merge-save are unchanged since `v2.1.1`.
- **Vendored code now tracked in git:** `vendor/codestar-framework` and `vendor/bp-extension-manager` were committed (previously ignored). `diff -rq` against the 2.1.1 release zip (`zip/3d-viewer.zip`, Version 2.1.1) shows no shipped difference: the only extras are the README, CONTRIBUTING and sample JSON, which the zip excludes. `3d-viewer-block/` and `lib/` are identical to 2.1.1.

## 4. Rule 2: old models render

**Default parity:** `block.json`, `src/utils/viewerDefaults.ts` and the PHP defaults are not in `git diff v2.1.1`, so there is no drift.

| Path | Change | Result |
|---|---|---|
| Block `render.php` | `$id` → `$bp3d_id` (local to the render include); adds `do_action('bp3d_script_module_enqueued')` | Same markup |
| Shortcode, Woo `Product.php`, `Addons.php`, Dokan | Only the same `do_action` after enqueueing model-viewer | Same markup |
| All Lite viewers | Meshopt decoder: an inline loader in the footer, only where model-viewer is enqueued (`EnqueueAssets.php:149-205`). It sets `meshoptDecoderLocation` only after the WASM is ready and a `<body>` exists, and never overrides a site's own setting. | Non-meshopt models unaffected |
| Autoptimize | `OptimizerCompat` appends exclusions only on requests that print a viewer. It saves nothing. | Autoptimize is not installed here (not verified) |

Empirical checks:

- **curl:** `bp3d-vs-page-classicold`, `bp3d-vs-page-classicswatch`, `/product/e2e-3dv-product/` and `/3d-viewer/` (block, 11 viewer markers) all return 200 with viewer markup, `bp3d-meshopt-decoder-js` present, and 0 `Fatal error|Warning:|Notice:|Deprecated:`.
- **Playwright:**
  - classic page: 1 `<model-viewer>`, 1 loaded;
  - product: 1/1;
  - block page: 5 present, 2 loaded (the rest lazy, below the fold).
  - `meshoptDecoderLocation` set; 0 console errors.
- **PHP log** (`/Users/raju/Local Sites/dev/logs/php/error.log`): 0 new lines after line 102,287 across all runs.

## 5. Rule 3: errors

| Check | Result |
|---|---|
| `php -l` on all 108 added or modified PHP files (excluding Codestar `samples/`) with PHP 8.4.11 and Local's 7.4.30 | **PASS**: 216/216 |
| Grep of added PHP for 8.0+ syntax | **PASS**: no hits. `Deal.php` uses only 7.x scalar return types. |
| `npx tsc -p tsconfig.json --noEmit` | **PASS**: exit 0. The `Style.tsx(117)` TS2322 error open since 12 Nov is fixed by the `ComponentType<any>` cast. |
| `npx eslint src --ext .js,.jsx,.ts,.tsx` | **PASS**: 0 errors, 3 pre-existing warnings (`FrontEnd.tsx:14`, `index.ts:11`, `view.tsx:2`) |
| `npx wp-scripts build --webpack-copy-php` (bpl-tools at `65a6787`) | **PASS**: 2 size warnings only. `build/images/save-45.f141ed92.png` and `.bPlDealPage` are in the build. **Fails against the CI pin (H1).** |
| `wp eval` boot | `boot ok`; `Deal::isActive()` true; `bp3d_fs()->can_use_premium_code()` false |
| `wp plugin check 3d-viewer` | No findings in `inc/`, `3d-viewer.php`, `build/`, `public/` or `vendor/`. The rest is packaging noise (hidden files, `promo/`, `test-results/`, root `.md`), plus the known 12 `PrefixAllGlobals` in `3d-viewer-block/build/render.php` (L6). `wp-content/object-cache.php` was absent afterwards. |
| Playwright on wp-admin (sale page desktop 1440 and mobile 390, CPT list, plugins.php, Dashboard, Help & Demos) | **0 console errors, 0 page errors.** No horizontal scroll at 390px (`scrollWidth` 390 = `clientWidth`). |

## 6. Black Friday page (uncommitted work)

**Verified:**

| Item | Result |
|---|---|
| End date | `Deal::END` is explicit UTC, so the cut-off does not depend on the PHP or WordPress timezone (fixes old L4). A scratch harness ran the real `inc/Deal.php` with `BP3D\time()` faked, on PHP 8.4 and 7.4. At 23:58:59 and 23:59:59 UTC: active, submenu added. At **2026-12-08 00:00:00: inactive, no submenu.** With Pro: inactive. After the end, the page URL gives WordPress's "not allowed" screen, because the submenu is not registered. The banner and the plugins-page link use the same `Deal::isActive()` (`Promo.php:64`, `:89`, `:115`). The browser with its clock faked to 2026-12-08 shows "This sale has ended … View Pricing". |
| Access control | Submenu capability `manage_options` (`Deal.php:121`). The banner needs `manage_options` (`Promo.php:78`), and so does the action link (`:115`). There is no state change, so no nonce is needed. `isPage()` sanitizes `$_GET['page']`. |
| Escaping | Menu label: `esc_html__` + `esc_html($badge)`. Container: `esc_attr(wp_json_encode($info))`. Link: `esc_url(Deal::url())` + `esc_html(sprintf(...))`. The banner chip uses `esc_html($off)`. `$info` holds only the version, end time, discount, coupon and dashboard URL. |
| Mounting | The deal hook `bp3d-model-viewer_page_3d-viewer-deal` passes the `'3d-viewer'` check, and `admin.php:139` enqueues the bundle. Seen: the menu shows "Black Friday 45% OFF". The page title is "Black Friday Deal - 3D Viewer". The banner is hidden on the page itself. Hero art and logo load. |
| Prices | Live from `api.bplugins.com/…/products/8795`. Yearly $32.99 / $59.39 / $211.19; monthly $3.29 / $6.04 / $21.99; lifetime $98.99 / $181.49 / $384.45. All equal the live price less 45%, and they match bplugins.com/products/3d-viewer/pricing/. |
| Checkout | Buy Now opened `checkout.freemius.com/?…plan_id=14970…plugin_id=8795…licenses=1&billing_cycle=annual&coupon=BFCM2026`. Not completed. Loaded on its own, the checkout shows "BFCM2026 Coupon discount (Save 45%) … Today's total $32.99". |
| Promotions pointed at the page | CPT list banner CTA → the deal page, same tab. Plugins-page link "Upgrade to Pro & Save 45% This Black Friday!" → the deal page. **WP Dashboard banner absent** (old L5 fixed). |
| i18n | New PHP and JS strings use the `3d-viewer` domain with translator comments. `languages/3d-viewer.pot` (1 Dec 20:37) contains them. |

**Sale facts compared with bplugins.com/products/3d-viewer/pricing/ (reported only, not changed):**

| Fact | Plugin (`Deal.php`) | Website |
|---|---|---|
| Discount | 45% | "Flat 45% Off All Plugins" (match) |
| Coupon | `BFCM2026` | `BFCM45` (both currently work in the checkout) |
| End | 7 Dec 2026 23:59:59 UTC | "Sale ends December 5th" |
| Terms | "Prices are in USD." | Also "sale purchases are non-refundable" |

## 7. Mediums and lows

| Sev | file:line | Issue | Fix |
|---|---|---|---|
| MEDIUM | `readme.txt:420` vs `inc/Deal.php:21` | The changelog says `= 2.1.2 - 10 December, 2026 =`, but the sale ends on 7 Dec. If 2.1.2 ships on 10 Dec, the Deal page, the banner and the link never appear: the code is harmless but dead on arrival. If it ships earlier, the date is wrong. | Set the real release date. Ship by 7 Dec if the sale page is wanted. |
| MEDIUM | §6 table | The website ends the sale on **5 Dec** with coupon `BFCM45`; the plugin runs to **7 Dec** with `BFCM2026`. If the `BFCM2026` coupon expires in Freemius before 7 Dec 23:59 UTC, the page keeps advertising sale prices while the checkout charges full price. The coupon's expiry in Freemius is unknown. | Product owner to confirm the `BFCM2026` expiry in Freemius, or align `END` with it. |
| MEDIUM | `readme.txt` External Services (bPlugins, `:~276`) | The bPlugins entry says the product API is called "Only when an administrator opens those tabs" (Pricing and Feature Comparison). The Black Friday page now also calls `api.bplugins.com` and loads the icon from `ps.w.org`. The checkout coupon is not listed under Freemius Checkout data. **Word budget:** Plugin Check's own parser gives 2,484 / 2,500 for Description plus notes, so only 16 words are free. | Add "and the Black Friday page while a sale runs" to the bPlugins **When** line, and trim elsewhere to stay under 2,500. |
| MEDIUM | `src/admin/dashboard/utils/data.tsx:276` | The sale spotlight lists "Lighting, shadow and exposure controls — Tune lighting, shadows, exposure, auto-rotate…" as a Pro unlock. The readme's free list says "**Lighting:** Exposure, shadows, an environment image and an HDR skybox" (`readme.txt:66`), and the `data.tsx:172` comment says lighting is free. This is a misleading upsell. The live API's comparison row ("Lighting, shadow, exposure, auto-rotate… Free: No") repeats it; that is server data, not in this repo. | Replace it with a true Pro item (e.g. camera angle and rotation locks, or animations and material variants). Fix the API row on bplugins.com. |
| MEDIUM | `inc/Promo.php` (unstaged) | Everything else is staged, but `Promo.php` is not. A commit of only the index would ship a Deal page ending 7 Dec next to a banner and plugins link still on the old code (ending 5 Dec, linking to bplugins.com in a new tab). That would not be an error, but it is not what was tested. | Stage `Promo.php` with the rest. |
| LOW | `src/admin/dashboard/utils/data.tsx:103-106` | The owner's edit (intentional): "Contact Support" on Help & Demos now opens the roadmap-and-ideas page. The label no longer matches the target, and a commented-out line was left in. The sale page's "Get Support" still goes to `bplugins.com/support/` (`:282`). | Optional: relabel the link or keep the URLs consistent, and drop the commented line. |
| LOW | `bpl-tools/Admin/DealPage/index.js` | 76 strings use `__()` with no text domain, so they cannot be translated through `3d-viewer` (same as the other bpl-tools Admin components). | Note only. |
| LOW | Menu | There are now two upsell entries in the 3D Viewer menu: "Black Friday 45% OFF" and Freemius "Upgrade ➤". This is within wp.org guideline 11: they are only in the plugin's own menu, temporary, and the banner can be dismissed. | Note only. |
| LOW | Process | A `wp-scripts start` watcher (PID 21386, started 1 Dec 20:28) is still running. Any `src` save rewrites `build/` as a dev build (old M2). | Stop it before `npm run build`/`zip`. |
| LOW | `readme.txt:259` | Tag `v2.1.2` does not exist yet (`v2.1.1` is now on origin, which closes old M4). | Tag after H1, then let the release workflow build. |
| LOW | `src/blocks/3d-viewer/data.ts:31` | Carry-over L2: "STEP and 14 more". | |
| LOW | `package.json:10` | Carry-over L3: `i18n` still chains `copy`; there are 9 empty `en_US` JSON files plus `.mo` in `languages/`. | |
| LOW | `readme.txt:210`, `:218`, `:234` | Carry-over M3: FAQ says "Woocommerce Settings" and "General Settings" (copywriter text; reported only). | |
| LOW | `3d-viewer-block/build/render.php` | Carry-over L6: Plugin Check prefix warnings (legacy block, separate workspace). | |
| NOTE | `inc/Promo.php:472` | `ajax_dismiss` has a nonce check but no capability check. It writes only the caller's own meta, so this is harmless. | |

## 8. Previous reports' open items

| Item | Status |
|---|---|
| 18 Nov B1: `noModelNotice()` TypeError | **FIXED**: `Shortcode.php:40-48` returns `''`; `:97` gates on `edit_posts` |
| 18 Nov H1 / 12 Nov HIGH: bfields vendored CSS | **RESOLVED BY DISCLOSURE**: CSS md5 is still `b5cd8e5d…`, identical to the 2.1.1 zip. The readme bfields entry now states the in-place CSS and PHP edits. |
| 18 Nov M1: no-model changelog line | **No longer applies** (2.1.1 already shipped) |
| 18 Nov M2: dev build | Current `build/` is production (built 2 Dec 08:16 by this gate). The watcher is still running (L above). |
| 18 Nov M3 / 12 Nov: FAQ settings paths | **STILL OPEN** (copywriter) |
| 18 Nov M4: tag `v2.1.1` | **FIXED** (on origin). `v2.1.2` is pending. |
| 18 Nov L1: changelog gaps | **No longer applies** to 2.1.1. The 2.1.2 changelog covers its code changes. A line for the sale page is optional (temporary notice). |
| L2 "14 more", L3 `en_US`, L6 legacy block, L7 `<?php` snippet, RTL note | **STILL OPEN** |
| 18 Nov L4: Promo timezone and dead code | Timezone **FIXED** (explicit UTC in `Deal::END`). Promo and Deal become inert after 7 Dec; remove them in the first release after that. |
| 18 Nov L5: banner on WP Dashboard | **FIXED** (`446baa3`); verified absent on `index.php` |
| tsc `Style.tsx` TS2322 (since 12 Nov) | **FIXED** |
| 12 Nov ports A7, A8, InfoTip; S5 icon mix | Not touched by this diff; still open |

## 9. Not verified

- **The GitHub Actions run itself.** H1 was reproduced locally with `git archive` of the pinned commit. The workflows were not run.
- **The `BFCM2026` coupon's expiry date in Freemius.** It applies today (45%, $32.99); its end date is unknown.
- **The server-side end date on dev.local itself.** I did not change `END` or the clock on the site. The PHP was checked with a faked `time()` in a scratch harness that loads the real `inc/Deal.php`, and the JS ended state with Playwright's clock.
- **Autoptimize runtime:** Autoptimize is not installed, so `OptimizerCompat` was reviewed by reading only.
- **Meshopt-compressed GLB** loading, a CSP without `wasm-unsafe-eval`, and the WP 7.1 editor-iframe fix (`3852d66`): not exercised with a meshopt fixture. Only "no regression for normal GLBs" was checked.
- **Other environments:** PHP 8.5, iOS and Android AR, and how wp.org renders the readme.
- **The Freemius opt-in or licence screens on the sale page:** this site is not in that state.
- **A non-admin role on the sale page:** e2e_admin only. The `manage_options` gate was checked in code.

## 10. Assumptions

- **Scope:** `v2.1.1` → the working tree, staged and unstaged, as 2.1.2. The owner's `data.tsx` support-link edit is intentional.
- **Sale facts:** taken from the brief as given: END `2026-12-07 23:59:59 UTC`, 45%, `BFCM2026`. Only differences are reported.
- **Read-only:** no plugin, bpl-tools, bfields or Premium source was edited. Nothing was committed, staged, stashed or checked out, and no post, meta, option, user or plugin state on dev.local was changed.
- **What I ran on dev.local:**
  - read-only `wp eval` / `wp eval-file`;
  - `wp plugin check` (`object-cache.php` absent afterwards);
  - `curl`;
  - Playwright logged in as e2e_admin. It opened one Freemius checkout dialog and closed it without purchasing.
- **`npx wp-scripts build --webpack-copy-php`** rewrote the gitignored `build/` (production build, same bundle size as before).
- **Files written:** this report, and scratch files in `/private/tmp/claude-501/-Users-raju-Local-Sites-dev-app-public-wp-content-plugins-3d-viewer/511f67af-e66d-4463-a733-7f0deb9c82dd/scratchpad/gate/`.

## Addendum: upgrade test in WordPress Playground, and H1 fix (2 Dec 2026)

**H1 fixed (uncommitted):** `.github/workflows/ci.yml:115`, `:152` and `release.yml:27` now pin bpl-tools to `65a6787` (on origin/main, has `Admin/DealPage`). This is the commit the local build and the Playground test used. CI has not run with it yet.

**Upgrade test, 2.1.1 → this build.** Fresh Playground site (PHP 8.3, WooCommerce). 3D Viewer 2.1.1 was installed from the wp.org zip with WordPress's own upgrader, then used as an existing user would: Freemius opt-in skipped, Settings saved, a classic viewer re-saved. The new build was packaged like CI (`npm run zip` file list, `languages/` reduced to what CI generates) and installed through Plugins → Add New → Upload → "Replace current with uploaded".

Fixtures: a block saved with Pro attributes; an O3DViewer block; a Premium-shaped and a 1.x classic viewer, each with a shortcode page; WooCommerce products with flat free meta, with no meta, and with Premium group meta; a legacy `tdvb/td-viewer` block; a plain page. Users: an admin, an admin who dismissed the 2.1.1 Black Friday banner, and an Author.

| Check | Result |
|---|---|
| Update via upload | "Plugin updated successfully". No PHP output, no JS errors. |
| Saved data (all fixture post meta, `_bp3d_settings_` and the other 3D Viewer options, users' banner-dismiss meta) | Identical before and after. Only Freemius's own version bookkeeping changed. |
| Visitor rendering, 11 pages | Identical: same `model-viewer` src, attributes and sizes, same wrappers, all models load, 0 console errors. Guest HTML differs only by the new meshopt decoder loader and WooCommerce's random quantity IDs. |
| Admin screens (viewers list, Add New, Settings, Help & Demos, Plugins, Products, Dashboard) | Load with no PHP output or JS errors. Settings saves. |
| Classic viewer edit screens, product edit screen | Open without errors. |
| Block editor | Old block is valid. The Style tab Width/Height device switcher (bpl-tools `Device` at 65a6787) renders and switches the preview to Tablet. 0 JS errors. |
| After the update | No redirect to the guided setup. No Freemius opt-in shown again. |
| Sale | Submenu "Black Friday 45% OFF", page shows prices with 0 JS errors, banner and plugins link point at it. The user who dismissed the banner in 2.1.1 stays dismissed but still sees the submenu. The Author sees no submenu or banner and is refused the page (403). |
| H2 reproduced | The product with flat free meta has no Enable AR switch. The Premium-shaped product has one. |

Not covered: PHP 7.4 in Playground, multisite, a WP-Cron auto-update, rollback to 2.1.1.
