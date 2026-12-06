# 3D Viewer (free) – WordPress.org Detailed Plugin Guidelines audit

- **Date:** 2026-12-06
- **Branch:** `fix/wporg-closure` (HEAD 7dacd55, plus 49 uncommitted paths)
- **Version:** 2.1.3 (not tagged or released yet)
- **Guidelines:** https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/
- **Audience:** Raju and the bPlugins dev team, before the 2.1.3 resubmission after the 4 Dec 2026 closure

## 1. Method

- **Auditors:** one per guideline, 18 in total. Each read the guideline and checked the code against it.
- **Skeptics:** two independent skeptics checked every finding, then a completeness critic looked for areas nobody had covered.
- **Verdicts:**
  - CONFIRMED: both skeptics agreed the finding is real.
  - PLAUSIBLE: the skeptics split.
  - REFUTED: both skeptics rejected it.
- **Severity:** where the skeptics agreed on a severity, that is the one used. Where they disagreed, the lower one is used.
- **Scope:**
  - The source audited was the working tree.
  - The list of shipped files came from the 5 Dec 22:24 build of `zip/3d-viewer.zip`, which is older than several working-tree edits.
  - `bin/source-check.sh` and `bin/wporg-check.sh` both pass with 0 errors and 0 warnings on that baseline. `bin/wporg-check.sh` run on the working tree fails on `menu_position` (issue 1).
- **Not checked:** SVN state, Plugin Check's runtime checks, and live Freemius data (see section 6).

## 2. Verdict

**Not ready to resubmit yet.** No finding reached blocker or high severity, and no guideline has a clear violation in the shipped code. These steps must happen first:

1. **Revert `menu_position` to 81** in `inc/Base/PostTypeModelViewer.php:221`. The change to 58 is staged right now and would go into the next commit. It brings back an item wp.org cited at the closure, and `bin/wporg-check.sh` fails on it.
2. **Commit, merge to `main`, and let `tag.yml` push `v2.1.3`.** Then rebuild the zip from that tagged commit and re-run both check scripts on the build. The readme names tag `v2.1.3`, which does not exist yet (`git ls-remote` shows nothing), and the current zip was built from uncommitted source and before the new `ViewerRestController`.
3. **Fix the Freemius deactivation-feedback path** (issue 3). As shipped, an admin who skipped the opt-in can have their name and email sent to Freemius when they delete the plugin, and the readme says nothing is sent before "Allow & Continue". The fix is a one-line filter. Given the closure grounds (Guidelines 6, 7 and 8), treat this as must-fix even though its rated severity is low.
4. **Move the echoed `<style>` blocks to `wp_add_inline_style()`** (issue 2). Reviewers ask for this in their standard emails, and none of the automated checks can see it.

Everything else is low-severity hygiene. Most of it is cheap, and with this plugin's closure history it is worth doing, but none of it should block the release.

## 3. Issues

Ranked by severity, then CONFIRMED before PLAUSIBLE. 30 findings were raised: 5 CONFIRMED, 14 PLAUSIBLE and 11 REFUTED. After merging duplicates, 15 issues remain.

| # | Guideline | Severity | Verdict | File:line | Issue | Fix |
|---|---|---|---|---|---|---|
| 1 | 11 (also flagged under 17, 18) | medium | CONFIRMED | `inc/Base/PostTypeModelViewer.php:221` | `menu_position` changed from 81 to 58 (staged), which puts the menu among the core menus | Restore 81 or higher; add a `menu_position` rule to `bin/source-check.sh` |
| 2 | 18 (review-team "use wp_enqueue" rule) | medium | CONFIRMED | `inc/Woocommerce/SingleProduct.php:133`, `inc/Base/PostTypeModelViewer.php:241`, `inc/Base/AdminUi.php:458`, `vendor/bfields/php/includes/Mount.php:89,217` | Raw `<style>` blocks are echoed instead of enqueued | Register empty handles and use `wp_add_inline_style()`; fix bfields in its own repo |
| 3 | 6, 7 | low | CONFIRMED (3 findings merged) | `readme.txt:285-286`; `vendor/freemius/wordpress-sdk/includes/class-freemius.php:9748-9756` | Freemius deactivation feedback sends data, by default the admin's name and email, without opt-in; the readme says nothing is sent | Add a `show_deactivation_feedback_form` filter that returns `is_registered()`, plus `default_to_anonymous_feedback` returning true; then align the readme |
| 4 | 4 (also flagged under 3, 15) | low | PLAUSIBLE | `readme.txt:258` | Readme names tag `v2.1.3`, which does not exist; the shipped `build/` comes from uncommitted source | Commit, merge, tag, then rebuild the zip from the tag |
| 5 | 2, 4 | low | PLAUSIBLE (2 merged) | `public/js/libs/README.txt:19`; `readme.txt:322` | libs README says the viewer bundles were changed "only" for paths; it leaves out the zoom switch, the blanked Chevrotain unpkg defaults and the source-map and Lottie edits | Correct the wording; list the Chevrotain change; optionally publish a patch script |
| 6 | 7, 9 | low | PLAUSIBLE (2 merged) | `readme.txt:237`, `readme.txt:74` | Privacy FAQ gives decoders as an example of an outside request, but they ship locally | Drop the decoder example; optionally say "No visitor tracking" |
| 7 | 2 | low | PLAUSIBLE | `readme.txt:309` | The Third-Party list says it covers what is bundled, but leaves out qrcode 1.5.4 and React Router 7.18.7 (both MIT) | Add one line each, or soften the "bundles the libraries below" claim |
| 8 | 2 (1) | low | PLAUSIBLE | `src/admin/dashboard/Components/dash/icons.tsx:81-100` | HugeIcons-style glyphs traced from a `.fig` ship in `build/dashboard.js` with no licence record or credit | Confirm they come from the free MIT set and credit it, or swap them for Lucide icons |
| 9 | 9 | low | PLAUSIBLE | `src/admin/dashboard/Components/dash/features.ts:72`; `.../General/ModelForm.tsx:156` | "Textures" is labelled Pro-only, but free renders textured and KTX2 models | Say "texture swaps" or "material variants"; run `npm run i18n` |
| 10 | 5 | low | PLAUSIBLE | `inc/Integrations/Dokan/VendorModel.php:108-131`; `inc/Integrations/Dokan/Settings.php:119` | Pro-era data permanently locks the free vendor form, and free has no way out; the settings text names Pro features | Make the wording generic; decide on a way out or drop the four Pro-only lock codes |
| 11 | 5 | low | PLAUSIBLE | `src/blocks/3d-viewer/block.json:36-47,113` | Unused Pro attribute defaults ship in free (`tonMapping`, `isPagination`, `isNavigation`, `thumbSize`) | Remove them, along with their `types.ts` and `Style.tsx` props |
| 12 | 11 | low | PLAUSIBLE | `3d-viewer.php:86` (Freemius `class-freemius.php:23957-24110`) | Freemius trial promotion: a sticky notice on every admin screen that returns every 30 days | `bp3d_fs()->add_filter('show_trial', '__return_false');` |
| 13 | 11 | low | PLAUSIBLE | `3d-viewer.php:93` (`class-freemius.php:24120-24196`) | Freemius affiliate notice ("earn some cash") on every admin screen | Add a `show_affiliate_program_notice` filter returning false |
| 14 | 11 | low | PLAUSIBLE | `class-freemius.php:6967-6984` | Freemius "You are just one step away" notice shows on every admin screen and cannot be dismissed until the admin opts in or skips | Optional: a `show_admin_notice` filter matched on message text or type (not on id) |
| 15 | 16 | low | PLAUSIBLE | `inc/admin.php:221`; `src/admin/dashboard/Components/Layout.tsx:33` | Editors see a "Guided Setup" tab that leads to "not allowed" | Pass `setupUrl` only when the user has `manage_options` |

## 4. Issue details

### 1. `menu_position` 58 brings back a closure item (G11) – medium, CONFIRMED

- **Evidence:** `inc/Base/PostTypeModelViewer.php:220-221`
  ```php
  // Below Settings, away from the core menus.
  'menu_position' => 58,
  ```
  HEAD, the 5 Dec zip and the earlier fix all have 81. The change to 58 is **staged** (`git diff --cached`), not only in the working tree.
- **Why it breaks the rule:** wp.org's closure review listed "Menu position too high" (`plan/WPORG-ISSUES-CHECK-FREE-2026-12-05.md` item 30), and CLAUDE.md requires 81 or higher. At 58 the menu sits above Appearance (60). That contradicts the code comment and the changelog line at `readme.txt:415` ("sits below Settings"). `bin/wporg-check.sh:113` fails on the working tree; the baseline passed only because it ran on the older zip. `bin/source-check.sh` has no rule for this.
- **Fix:** Restore 81. Add the rule to `bin/source-check.sh` so it runs on the checkout, not only on built copies.
- **Skeptics:** Both agree. One rates it high because it undoes a fix for an item wp.org cited. The other rates it medium because Guideline 11 names no menu position and 58 is a common mid-pack spot, but it still breaks the team's own CI gate and the readme claim.

### 2. Echoed `<style>` blocks instead of enqueued CSS (G18 / review-team rule) – medium, CONFIRMED

- **Evidence:**
  - `inc/Woocommerce/SingleProduct.php:133`, on the front end, for incompatible themes with the "replace" position:
    ```php
    <style> <?php echo esc_html($custom_selector); ?> >*:not(.modelViewerBlock) { display: none; } </style>
    ```
  - `inc/Base/PostTypeModelViewer.php:241`, on `admin_head-post.php`:
    ```php
    echo '<style type="text/css"> #misc-publishing-actions, #minor-publishing-actions { display: none; } </style>';
    ```
  - `inc/Base/AdminUi.php:458`, on `admin_head`:
    ```php
    echo '<style id="bp3d-admin-ui">' ...
    ```
  - `vendor/bfields/php/includes/Mount.php:89`, `:217` and `:266` (the last is a `<noscript><style>`).
  - Related: `inc/Base/EnqueueAssets.php:39` rebuilds the model-viewer `<script type="module">` tag by hand, with a `phpcs:ignore NonEnqueuedScript`.
- **Why it matters:** The review team's standard email item reads: "Your plugin is not correctly including JS and/or CSS … use wp_add_inline_style()". Reviewers quote the file and line of each echoed tag. PHPCS `EnqueuedResources` only flags tags with a remote `src` or `href`, so none of the checks catch these, and no earlier report raised them. The readme also says Codestar CSS "goes through wp_add_inline_style()" (`readme.txt:351`), which makes the contrast easy to spot.
- **Fix:**
  - On `admin_enqueue_scripts` (for `AdminUi::styles()` and `hidePublishingActions()`) and on `wp_enqueue_scripts` (for the SingleProduct rule): `wp_register_style('<handle>', false, [], BP3D_VERSION)`, then `wp_enqueue_style()`, then `wp_add_inline_style()`.
  - `esc_html` is the wrong escaper inside CSS. Validate the selector against an allowlist instead.
  - Fix `Mount.php` in the bfields repo. The `<noscript>` rule can stay as markup.
  - Optional: move model-viewer to `wp_enqueue_script_module()`, which WP 6.5+ guarantees.
- **Skeptics:** Both agree. One rates it medium, the other high. Both expect it to be a routine "please fix" item in a review, not grounds for closure, and both treat the `noscript` and `script_loader_tag` parts as defensible.

### 3. Freemius deactivation feedback sends data without opt-in; the readme says otherwise (G6, G7) – low, CONFIRMED

This row merges three findings: G6 (readme), G7 (silent opt-in) and G7 (readme).

- **Evidence:**
  - `readme.txt:285`: "**What data is sent:** Only after an administrator opts in: … and a deactivation reason, if one is submitted."
  - `readme.txt:286`: "**When:** Nothing is sent until an administrator clicks "Allow & Continue"…"
  - `class-freemius.php:9748-9756`:
    ```php
    if ( ! $this->is_registered() ) {
        if ( isset( $uninstall_reason ) ) {
            if ( isset( $uninstall_reason->is_anonymous ) && ! $uninstall_reason->is_anonymous ) {
                $this->opt_in( false, false, false, false, true );
            } else {
                $params['uid'] = $this->get_anonymous_id();
                $this->get_api_plugin_scope()->call( 'uninstall.json', 'put', $params );
    ```
  - `templates/forms/deactivation/form.php:572`: the "Anonymous feedback" box starts unticked, because `default_to_anonymous_feedback` defaults to false.
  - `3d-viewer.php` adds neither `show_deactivation_feedback_form` nor `default_to_anonymous_feedback`.
- **What happens:**
  1. An admin who skipped the opt-in, or never answered it, still sees the form on `plugins.php` (`class-freemius.php:2389-2395`).
  2. If they submit a reason with the default (box unticked), the reason is stored.
  3. When the plugin is **deleted** (not at deactivation), `opt_in()` runs and sends their first name, last name and email, the site URL, title and language, and versions. That is the registration they declined. With the box ticked, it sends the reason, up to 128 characters of free text, an anonymous ID and the site URL (in the User-Agent).
  4. Both paths contradict `readme.txt:285-286`.
- **Why it matters:** Guideline 7 requires consent and accurate documentation of data collection. Guideline 6 requires accurate service documentation. The plugin was closed on exactly these grounds.
- **Fix:** In `3d-viewer.php`, after `bp3d_fs()`:
  ```php
  bp3d_fs()->add_filter('show_deactivation_feedback_form', function () { return bp3d_fs()->is_registered(); });
  bp3d_fs()->add_filter('default_to_anonymous_feedback', '__return_true');
  ```
  Use a closure, not an arrow function, because the plugin supports PHP 7.4. The existing readme wording then becomes true. If Raju would rather keep the form for everyone, rewrite `readme.txt:285-286` instead; that needs his sign-off and has to fit under the word cap. Port the same change to Premium by hand.
- **Skeptics:** All four votes on the merged findings say it is real. Two rate it medium and two low. The low votes say the admin has to actively submit a form, this is stock Freemius behaviour, and a reviewer would only see it with dynamic testing. Either way, the readme's absolute claim is provably false.

### 4. Readme names tag `v2.1.3`, which does not exist (G4) – low, PLAUSIBLE

- **Evidence:** `readme.txt:258`: "(this release is tag `v2.1.3`)". `git ls-remote --tags origin` shows v2.1.0, v2.1.1 and v2.1.2 only. The zip's `build/dashboard.js` contains `M9 9.5a3 2.5`, which exists only in the staged `src/admin/dashboard/Components/dash/icons.tsx`. 49 paths are uncommitted.
- **Why it matters:** Guideline 4 requires public source for compiled code. A reviewer following the readme gets a 404, and no public commit produces the shipped `build/`.
- **Fix:** Commit everything, including `icons.tsx` and the `VideoModal.tsx` deletion. Merge to `main` so `tag.yml` pushes `v2.1.3`. Rebuild the zip from the tag. Confirm `refs/tags/v2.1.3` exists before uploading or replying to the review.
- **Skeptics:** One rates it medium (real, and decisive if the zip is uploaded early). The other says it is a release step that is still in progress, not a code defect. Both agree it is a gate that must be met before upload.

### 5. Viewer bundle modifications are misdescribed (G2, G4) – low, PLAUSIBLE

- **Evidence:**
  - `public/js/libs/README.txt:19`: "The two viewer bundles were changed only to point at these folders instead of the CDN URLs".
  - `readme.txt:314` lists the removed source map and the empty Lottie default.
  - `readme.txt:322` lists `SetZoomStatus()`.
  - `public/js/o3dv.min.js` also blanks Chevrotain's `https://unpkg.com/chevrotain@…/diagrams/` defaults (`a=o===void 0?"":o`), which neither file mentions.
  - No patch script or diff for the edits is public.
- **Why it matters:** Guideline 2 makes the developer responsible for an accurate description of shipped third-party code, and Guideline 4 asks for the source of edits. A reviewer who diffs the bundle against upstream finds a shipped note that understates the changes.
- **Fix:**
  - In `README.txt:19`, point to the readme's Third-Party section instead of saying "only".
  - At `readme.txt:322`, add: "Chevrotain's grammar-diagram defaults (unpkg.com) are blanked".
  - Optional: add `tools/patch-viewers.mjs` or a diff to the repo.
- **Skeptics:** Both agree on the facts. Line 2 of `README.txt` correctly describes the decoder folders, and line 21 already mentions `bp3dO3dvLibBase`. They split on whether this is a guideline issue or only a documentation tidy-up. The undisclosed change removes a CDN default and sits in code that never runs.

### 6. Privacy FAQ cites decoders as an outside request (G7, G9) – low, PLAUSIBLE

- **Evidence:**
  - `readme.txt:237`: "The few outside requests the plugin can make, such as decoders for compressed models, are listed under External Services."
  - `readme.txt:262`: "All viewer code and decoders ship with the plugin and load from your own site."
  - `readme.txt:74`: "**No tracking:** No account, no visitor tracking."
- **Why it matters:** This is the section reviewers read most closely, and it contradicts itself. The FAQ names a request that no longer exists and is not listed under External Services.
- **Fix:** At `readme.txt:237`, drop "such as decoders for compressed models", which also saves words. Optionally change the `:74` label to "No visitor tracking". This is copywriter text, so Raju has to OK it.
- **Skeptics:** Both confirm the sentence is stale. One calls it a real inconsistency on the exact point reviewers check. The other notes it overstates rather than hides, so it is not tracking. Both rate it low.

### 7. Third-Party list omits qrcode and React Router (G2) – low, PLAUSIBLE

- **Evidence:** `readme.txt:309`: "3D Viewer bundles the libraries below." The list includes bpl-tools as compiled in, but not:
  - qrcode 1.5.4 (MIT), compiled into `build/frontend.js`, `admin-preview.js` and `blocks/3d-viewer/{index,view}.js`;
  - react-router-dom 7.18.7 (MIT), compiled into `build/dashboard.js`.
- **Fix:** Add one line for each, or reword line 309 so it does not claim to be complete.
- **Skeptics:** Both agree on the facts. Both licences are MIT and compatible. One says this breaks the team's own "listed accurately" rule; the other says wp.org does not require it.

### 8. HugeIcons-style dashboard glyphs have no licence record (G2, G1) – low, PLAUSIBLE

- **Evidence:** `icons.tsx:8-10` says these glyphs are "HugeIcons-style … paths come straight from the vector networks in the .fig". Lines 81-100 hold `cursor-remove-selection-02`, `settings-02`, `file-01`, `plug-01`, `rotate-3d` and `crown 2`. The paths ship in `build/dashboard.js`. `readme.txt:393` credits only Lucide.
- **Why it matters:** Guideline 2 requires the licence of every file to be confirmed. If the glyphs are from Hugeicons' free set (MIT), the notice is missing. If they are from the Pro set, they cannot be redistributed.
- **Fix:** Confirm each glyph is in the free Stroke Rounded (MIT) set and add a credit line, or replace it with a Lucide icon.
- **Skeptics:** Both agree provenance is unrecorded. One counts it as a real gap; the other says nothing shows a Pro source, so it is unproven. Both rate it low.

### 9. "Textures" labelled as a Pro-only feature (G9) – low, PLAUSIBLE

- **Evidence:**
  - `features.ts:72`: `{ key: 'tone-mapping', free: false, title: __('Tone mapping and textures', '3d-viewer') }`
  - `ModelForm.tsx:156`: "Multiple models, tone mapping and textures come with 3D Viewer Pro."
  - Both are compiled into the shipped bundles.
  - Free renders embedded textures and KTX2 (`readme.txt:71`, `:221`, `:340`). Pro adds a texture-swap panel (Premium `Texture.tsx`).
- **Fix:** Use "texture swaps" or "material variants", matching the readme Pro list at `:84`, then run `npm run i18n`.
- **Skeptics:** One sees it as close to "implying users must pay for included features". The other says free has no texture control, so the label names a real Pro feature. Both rate it low.

### 10. Dokan vendor form locked by Pro-era data (G5) – low, PLAUSIBLE

- **Evidence:**
  - `VendorModel.php:108-131`: `lockReason()` returns `multi_rows`, `variant_map`, `legacy_variant` or `preset`. Only Premium writes those keys.
  - `save()` returns `$none` when locked (`:432`).
  - `ProductMeta::preserveProData` keeps those keys, and free has no control to clear them.
  - `Settings.php:119` names "per-variation models or a preset".
- **Why it matters:** CLAUDE.md says "Free must not read Pro-saved settings to restrict free behaviour (the Dokan case)". This is per-product data protection, not a plan check, and the vendor-facing message never mentions Pro.
- **Fix:** Make the `Settings.php:119` text generic, e.g. "Products whose 3D settings use options the vendor form does not show are edited by the store owner." Raju should decide on giving owners a way out; resetting data needs his consent.
- **Skeptics:** One says it matches the spirit of the team rule. The other says it protects content from being overwritten and that dropping the guard would destroy data. Both rate it low.

### 11. Pro-only attribute stubs in the free `block.json` (G5) – low, PLAUSIBLE

- **Evidence:** `src/blocks/3d-viewer/block.json:36-40` (`"tonMapping": "neutral"`), `:46-47` (`isPagination`, `isNavigation`) and `:113` (`"thumbSize": "90px"`). These ship in `build/blocks/3d-viewer/block.json`. Free never reads them. The same block's upsell says tone mapping is Pro.
- **Fix:** Remove them and the matching `types.ts:35,40` and `Style.tsx:28` props. The block is dynamic, so old content still renders.
- **Skeptics:** Both agree they are inert leftovers from Premium. One calls them a "no Pro leftovers" violation; the other says no functionality is gated. Both rate it low.

### 12. Freemius trial-promotion notice (G11) – low, PLAUSIBLE

- **Evidence:** No `show_trial` filter exists. At `class-freemius.php:24031` the notice is re-added every 30 days. The text is "How do you like %s so far? Test all our %s premium features with a %d-day free trial." It is a sticky notice on every admin screen for `manage_options` users, and it adds a menu badge.
- **Scope:** It shows only to sites that opted in, and only if product 8795 has a trial plan (Premium's config sets 7 days).
- **Fix:** `bp3d_fs()->add_filter('show_trial', '__return_false');`
- **Skeptics:** Both agree it is dismissible and stock Freemius behaviour, which a reviewer who skips the opt-in will not see. One sees it as against "used sparingly"; the other counts it as compliant.

### 13. Freemius affiliate-program notice (G11) – low, PLAUSIBLE

- **Evidence:** `3d-viewer.php:93` sets `'has_affiliation' => 'selected'`. `class-freemius.php:24174` shows "…you can become our ambassador and earn some cash!" once, 30 days after install, to sites that opted in or skipped. Its "Learn more" button opens the affiliation page the team hid with `'affiliation' => false`.
- **Fix:** `bp3d_fs()->add_filter('show_affiliate_program_notice', '__return_false');`
- **Skeptics:** Both agree it is a one-time, dismissible notice. One calls it untargeted dashboard advertising; the other says it is allowed. Both rate it low.

### 14. Freemius "You are just one step away" notice (G11) – low, PLAUSIBLE

- **Evidence:** `class-freemius.php:6967-6984` shows "You are just one step away - Complete "%s" Activation Now" as a non-sticky `update-nag`. `templates/admin-notice.php:98` renders a close button only for sticky notices.
- **Scope:** New installs only, `manage_options` users only, until the admin opts in or clicks Skip.
- **Fix (optional):** A `show_admin_notice` filter. The proposed match on id `'you-are-step-away'` would never hit, because the id is an md5 of title, message and type. Match on message text or the `update-nag` type plus manager id instead.
- **Skeptics:** Both agree it resolves itself and is stock Freemius behaviour that reviewers accept. One flags the "Complete Activation" wording as mild pressure.

### 15. Guided Setup tab shown to Editors (G16) – low, PLAUSIBLE

- **Evidence:** Help & Demos is registered with `edit_posts` (`inc/admin.php:170`). The Setup page needs `manage_options` (`:196`). `'setupUrl' => self::setupUrl()` is passed to every user (`:221`). `Layout.tsx:33` shows the tab when `setupUrl && !onboarding?.completed`. Editors who click it get "Sorry, you are not allowed to access this page."
- **Fix:** `'setupUrl' => current_user_can('manage_options') ? self::setupUrl() : ''`.
- **Skeptics:** Both reproduce it. Both say Guideline 16 does not cover dead menu items and that the page is correctly protected, so it is a cheap UX fix rather than a guideline breach.

## 5. Per-guideline status

| # | Guideline | Status | Checked |
|---|---|---|---|
| 1 | GPL compatibility | Needs a human | All 671 shipped files and every licence text; no non-GPL code found. Provenance of the dashboard and onboarding images is unrecorded. |
| 2 | Developer responsible for contents | Issues | Every library checked: all current and byte-identical to upstream; bfields and the legacy block match their public tags; no secrets. Issues 5, 7 and 8. |
| 3 | Stable version from the directory | Compliant | Version strings agree; the Freemius updater cannot start in free; no other update channel; "Our Plugins" installs only wp.org slugs. |
| 4 | Human-readable code | Issues | No obfuscation; every webpack entry and import resolves to tracked source. Issues 4 and 5. |
| 5 | No trialware | Issues | No licence or plan checks, disabled controls or locked wording anywhere (PHP, compiled JS, Codestar, bfields). Issues 10 and 11. |
| 6 | SaaS permitted | Issues | Every remote host and fetch was checked against External Services; no storefront behaviour. Issue 3. |
| 7 | No tracking without consent | Issues | No front-end or pre-consent tracking apart from the Freemius deactivation path. Issues 3 and 6. |
| 8 | No executable code from third parties | Compliant | No CDN URL in any loader path; all decoders local; no remote script, iframe or install outside wp.org. |
| 9 | Not illegal, dishonest or offensive | Issues | Readme claims, Pro list, pricing, review CTA, affiliate parameters and hidden behaviour checked. Issues 6 and 9. |
| 10 | No public-site credits without permission | Compliant | Every front-end render path, JS, CSS and image checked; no credits, links or watermarks. |
| 11 | Don't hijack the dashboard | Issues | Every notice hook, asset scope, menu and redirect checked. Issues 1, 12, 13 and 14. |
| 12 | No readme spam | Compliant | Both findings refuted. Tags 5/5, short description 142/150 characters, 2,441/2,500 words, all 59 links return 200, testimonials match real reviews. |
| 13 | Use WordPress default libraries | Compliant | Finding refuted. The plugin's own bundles use core React, ReactDOM and jQuery; no bundled core library is ever loaded. |
| 14 | Avoid frequent commits | Compliant (SVN not visible) | Release cadence of 2-4 weeks; no SVN automation; one tag per release. |
| 15 | Increment version numbers | Compliant (SVN not visible) | 2.1.3 everywhere; `bin/release-tag-check.sh` passes. SVN trunk was inconsistent at closure. |
| 16 | Complete plugin at submission | Issues | No stubs or "coming soon"; every settings field traced to a reader; links return 200. Issue 15. |
| 17 | Trademarks and project names | Compliant | Name uses "for WooCommerce"; no third-party marks in slug, menus, blocks or images; no MicroPlugins mix-up. |
| 18 | Directory maintenance / security | Issues | REST, AJAX, nonces, escaping, uploads, SQL and SSRF all clean. Issue 2 (raw `<style>`), raised by the critic. |

## 6. Notes needing a human decision

**Licensing and assets**
- **Image provenance (G1, G2, G17).** No source or licence is recorded for:
  - `admin/images/dashboard/headphones.webp`
  - `need-help.webp` (looks like a stock 3D icon)
  - `admin/images/onboarding/onboarding-image.webp` (an Eames-style chair)
  - `onboarding-bg.webp` (looks AI-generated)
  - the 17 `demo-*.webp` thumbnails (a Tesla-like car and a watch, among others)
  - `build/images/loading.*.webp`

  Confirm each one is in-house or under a GPL-compatible licence, and credit any that are CC BY.
- **Fisherman's Bastion cubemap** is CC BY 3.0 and credited. Optionally swap it for a CC0 or CC BY 4.0 map.
- **Codestar:** no LICENSE file and no License header. Add upstream's GPLv2 `LICENSE.md`. It also ships dead files (`assets/js/gutenberg.js`, scss partials for removed classes, the welcome, header and support views) that could be left out of the zip.
- **Inter fonts:** add `build/fonts/OFL.txt`. This is cheap even though the finding was refuted.
- **Legacy block:** its source repo declares GPLv3. Optionally align it to "GPLv2 or later".

**Freemius**
- `install_premium_version` AJAX and the auto-install dialog ship in free (`class-freemius.php:1561, 25075, 25164`). They are stock behaviour, and the guideline wording lists "installing premium versions". Decide whether to suppress licence activation and the install UI in free.
- The pricing bundle (`assets/js/pricing/`) and `jquery.form.js` are never loaded. Optionally exclude them from the zip, and keep the `pricing_url` and `is_pricing_page_visible` filters.
- Readme `:284` says "update notices". Consider "security and feature update emails" so it is not read as an update channel.
- The Freemius activation redirect also fires after network or WP-CLI activation, which is looser than the plugin's own flag.
- `fs-config.json` holds a secret key. It is gitignored and not in the zip; keep it that way.

**Admin UX (not violations)**
- The `OnboardingNotice` shows on every admin screen. Consider limiting it to plugin screens and the Plugins screen.
- The AdminUi "new interface" notice has no close button.
- bfields `notices.css/js` restyles other plugins' notices on its own screens.
- The admin-bar "Settings" node shows site-wide and on the front end. Set `show_bar_menu => false`, as Dokan already does.
- The "Our Plugins" tab loads ps.w.org icons, which conflicts with the CLAUDE.md rule (open item Q6).

**Behaviour and parity**
- Q5: Woo reads per-product `bp_3d_zooming` and `bp_3d_height`, which free cannot edit. Refuted as trialware, but it is still a product decision: add the fields, or keep as is.
- Woo Loading Type "Auto" is mapped to `eager` (`inc/Woocommerce/Product.php:94-95`). This parity bug is rated MEDIUM in the release gate.
- A Pro-saved "Tab (saved earlier)" position does nothing in free.
- web-ifc moved from 0.0.68 to 0.0.81 (and newer occt and rhino3dm versions) compared with o3dv's pins. Test IFC, 3DM and STEP loading by hand.

**Readme and copy (copywriter text, needs Raju's OK)**
- The 2.1.3 date reads "4 December, 2026", which is the closure date. Set the real release date before deploying.
- `readme.txt:116` says "WooCommerce product pages use the Lite viewer", but Advanced is also offered.
- The header Description says the formats load "from a URL", but they can also be uploaded.
- "Woocommerce" is misspelled at `inc/Field/Settings.php:131,138`.
- The duplicate AR-for-WooCommerce FAQ could be merged.
- About 59 words of headroom remain under the cap.
- `freemius` is listed under Contributors. That is optional.
- Three of the five cross-promoted plugins are closed on wp.org: html5-audio-player, streamcast and advanced-post-block.
- The display name is long ("3D … Viewer" three times). The finding was refuted, so this is optional.
- "Contact Support" links to the roadmap page (`src/admin/dashboard/utils/data.tsx:79`), and the AdminUi docs anchor `#new-classic-interface` does not exist. Both are cheap fixes; the findings were refuted.

**Source hygiene**
- `public/extensions.php:8` uses `defined('ABSPATH') || exit;`, not the required `if (!defined('ABSPATH')) { exit; }`. Three auditors noted it. `bin/source-check.sh` passes it, so confirm against the Plugin Check rule.
- `inc/Integrations/Dokan/README.md:12` still says "Honours restrictions saved by 3D Viewer Pro". It is not in the zip but it is in the public source.
- `vendor/bfields/ui/fields/claude/README.md` describes "stand-in fields". Reword it in the bfields repo.
- Pro-related comments remain in bfields (`README.md:62`, `hooks.php:35`, and others) and at `AdminUi.php:162`.
- `bpl-tools` leftovers: the `.bPlNotice.premium` CSS, the disabled global-colours module, and `PremiumPanel` "Get Pro" with no text domain. Fix these in bpl-tools.
- The legacy block's "Rate Plugin" link goes to the `3d-viewer-block` listing, and its docs link goes to bblockswp.com. Fix both in `../3d-viewer-block`. The finding was refuted.
- The working-tree `build/` is unminified. Run `npm run build`.
- `composer.json` contains a personal email address.
- The Composer metadata says 2.13.4 and 1.8.12. Regenerate it.
- Consider committing `package-lock.json` and `composer.lock`.

**Release and SVN**
- At closure, SVN trunk had `Version: 2.1.0` with `Stable tag: 2.1.2`. Commit trunk and `tags/2.1.3` together in one descriptive commit.
- If anything 2.1.3 has already reached SVN, the next change must be 2.1.4.

**Not covered by this audit**
- SVN trunk and tags state.
- Plugin Check's runtime checks (`enqueued_scripts_scope`, `enqueued_styles_scope`, `non_blocking_scripts`). These returned HTTP 400 in the release-gate run. Run them on a fresh PHP 7.4 Playground site.
- Live Freemius data: whether a trial or affiliate notice actually fires, and the plan feature titles on the Pricing tab.
- The Hugeicons catalogue comparison.
- Files changed during the audit. Re-run both check scripts on the final commit.

## 7. Appendix: refuted findings

Both skeptics rejected each of these, so do not raise them again as guideline violations. Some remain optional clean-ups (section 6).

1. **G2: Composer metadata says Freemius 2.13.4 and plugin 1.8.12.** Nothing reads it at runtime. The code and readme both say 2.13.5, and the licence is unaffected.
2. **G2: No `OFL.txt` beside `build/fonts` Inter.** The font metadata carries the copyright and the licence URL, the zip ships OFL.txt twice next to byte-identical fonts, and the readme credits OFL.
3. **G5: Woo applies per-product `bp_3d_zooming` and `bp_3d_height` with no free control.** This honours saved data and gates nothing. Fresh installs follow the visible global switch. Still open as product decision Q5.
4. **G5: Dead Pro code in JS** (FluentCart `data-bp3d-fct-variants`, `setView` `initialView`, `tier: 'basic'`). Inert. `tier` is a TypeScript type that is erased at build time, and nothing is restricted.
5. **G9: Legacy block "Rate Plugin" goes to the `3d-viewer-block` listing.** A wrong slug left over from the embed sync, with no incentive or pressure. Not review manipulation.
6. **G12: Display name repeats "3D Viewer".** Five distinct tags, a descriptive name, and the name was live before the closure without being cited.
7. **G12: Readme promotes five of the author's own plugins, three of them closed.** Plain wp.org links, not spam. Only hygiene.
8. **G13: The Freemius pricing bundle contains React.** It is never loaded (custom `pricing_url`), and the stock SDK is accepted on wp.org.
9. **G16: "3D Product Model" Elementor widget has an empty content section.** It works on product pages and templates, like WooCommerce's own context widgets. A UX nit only.
10. **G16: "Contact Support" links to the roadmap page.** The link works and Guideline 16 does not cover link targets. A UX fix only.
11. **G16: AdminUi docs anchor `#new-classic-interface` is missing.** The page returns 200, the fragment is simply ignored, and only upgraded sites see the notice.
