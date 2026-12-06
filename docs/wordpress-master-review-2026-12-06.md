# 3D Viewer (free) code review, 6 Dec 2026

Branch `fix/wporg-closure`, working tree as it is (uncommitted changes included). Every finding was checked against `CLAUDE.md`.

What was reviewed: `3d-viewer.php`, `inc/`, `src/`, `admin/`, `public/` and `readme.txt`. For `vendor/codestar-framework` and `vendor/bfields`, only the handlers and output were checked.

Checks run:
- `bash bin/source-check.sh`: 0 errors, 0 warnings.
- `php -l` on PHP 7.4.30 over all shipped PHP (`3d-viewer.php`, `inc`, `public`, `admin`, `vendor/bfields`, `vendor/codestar-framework`): clean.
- `npx tsc --noEmit`: clean.
- Grep for PHP 8-only functions in shipped PHP: none.
- Grep for CDN or remote asset URLs in `build/`, `public/`, `admin/` and vendored CSS/PHP: none (only a doc line in `public/js/libs/README.txt`).

## Summary

The plugin is in good shape overall. Security is solid:
- Every AJAX, admin-post and REST handler checks a capability and a nonce, including vendored Codestar and bfields.
- Every REST route has a real `permission_callback`.
- Shortcodes go through `Shortcode::isViewable()`.
- Inline CSS values are filtered in both PHP and JS.
- No SQL is built from input.

No Critical, High or Medium security issue was found.

The main risk is compliance. An uncommitted change moves the admin menu back to position 58. wp.org cited the menu position at the closure, `CLAUDE.md` requires 81 or higher, and `bin/wporg-check.sh` fails on it. Next come two readme accuracy problems, a WooCommerce render path that ignores the Loading Type setting, and a footer render that loads about 1 MB of viewer scripts on product pages that show nothing.

| Severity | Count |
|---|---|
| Critical | 0 |
| High | 1 |
| Medium | 4 |
| Low | 16 |
| **Total** | **21** |

## Findings

### 1. Security

No Critical, High or Medium issues. These were verified as correct: `Onboarding::handle`, `OnboardingNotice::dismiss`, `AdminUi::handleSwitch` (it also checks the redirect with `wp_validate_redirect` + `wp_safe_redirect`), `FluentCart\Rest::permission`, `ViewerRestController`, the Dokan classic and REST saves (nonce, `currentUserMayAuthor`, `ownsProduct`, attachment ownership), and Codestar `csf_export`/`csf_import_ajax`/`csf_reset_ajax`/`csf_chosen_ajax`/`set_options`/`save_meta_box`. Also verified: bfields `OptionsPage::can_save` and `Choices::can_list`, the upload hardening in `ExtendMimeType` (double extension, PHP mime, markup sniff) and `download3DFile`/`safeMediaUrl` (http/https only).

| ID | Sev | Location | What's wrong | Failure scenario | Fix |
|---|---|---|---|---|---|
| S1 | Low | `inc/Woocommerce/Product.php:163` vs `:177`; `inc/Integrations/FluentCart/ProductModel.php:253` vs `:277` | `safeStyleAttributes()` runs **before** the `bp3d_woocommerce_model_attribute` / `bp3d_fluentcart_model_attribute` filters. The shortcode (`Shortcode.php:90`) and block (`render.php:15`) do it after. | A theme or add-on filter adds `styles.bgColor` from its own option, and that value reaches the inline `<style>` unfiltered on the server side. JS re-filters it in `Style.tsx:17`, so the impact is limited. | Call `Utils::safeStyleAttributes()` on the filter result, as the shortcode does. |
| S2 | Low (vendored) | `vendor/codestar-framework/fields/wp_editor/wp_editor.php:81-83` | It echoes a raw `<script>` with `json_encode()`. Free uses no `wp_editor` field (no `'type' => 'wp_editor'` anywhere in `inc/`), but the file ships in the zip. | A reviewer reading `vendor/` finds a raw inline script, which is the "use wp_enqueue / wp_print_inline_script_tag" rule wp.org enforces. | Leave `fields/wp_editor/` out of the zip (same treatment as map/typography), or switch to `wp_print_inline_script_tag()` in the Codestar copy. |
| S3 | Low (vendored) | `vendor/bfields/php/includes/Mount.php:269` (uncommitted edit) | The fallback still echoes `<noscript><style>…</style></noscript>` raw. The other two rules now go through `wp_print_styles()`. | It is the same echoed-`<style>` pattern the 6 Dec audit flagged. | Fix it in the bfields repo (for example, CSS that works without `noscript`) and rebuild. Don't patch it here. |

### 2. WordPress.org compliance

| ID | Sev | Location | What's wrong | Failure scenario | Fix |
|---|---|---|---|---|---|
| C1 | **High** | `inc/Base/PostTypeModelViewer.php:220` | `'menu_position' => 58`, an uncommitted, **unstaged** change from 81. The comment on line 219 still says "Below Settings", and `readme.txt:415` says "The 3D Viewer menu sits below Settings". At 58 the menu sits above Appearance (60). `bin/wporg-check.sh:113-114` errors on any value under 81, but `bin/source-check.sh` has no such rule, so it passed. | If this is committed, CI fails. If CI is bypassed, the submission repeats an item wp.org cited at the closure, and `CLAUDE.md` says a repeat ends reviews for good. | Restore `81`. Add the `menu_position >= 81` rule to `bin/source-check.sh` so the checkout check catches it. |
| C2 | Medium | `readme.txt:258` | The readme says "this release is tag `v2.1.3`", but neither `git tag` nor `git ls-remote --tags origin` has v2.1.3 (only v2.1.0 to v2.1.2). About 50 paths that feed `build/` are uncommitted. | A reviewer follows the source link and the tag 404s or doesn't match the zip, which breaks the "public source for every compiled file" rule. | Commit, merge, push the tag (and the 3d-viewer-block and bfields tags), rebuild the zip from the tag, then run `bin/wporg-check.sh` on the unzipped build. |
| C3 | Medium | `readme.txt:237` | The FAQ says "The few outside requests the plugin can make, such as decoders for compressed models, are listed under External Services". Decoders are bundled now (`readme.txt:398`), and External Services lists no decoder. | The readme contradicts itself on remote requests, a topic wp.org reviews line by line (Guideline 7). | Reword it, for example: "Models and decoders load from your own site. The few outside requests (Help & Demos, opt-in Freemius, Android AR hand-off) are listed under External Services." Ask the copywriter first if this text is theirs. |
| C4 | Low | `src/admin/onboarding/screens/StepCustomize.tsx:67-69`, `src/admin/dashboard/Components/dash/features.ts:71`; code in `src/utils/setView.ts:20-50` | The wizard badges "Hotspots & Initial View" as Pro, and Compare lists "A custom camera angle for the first view" as Pro. Free still ships the logic that parses a saved initial view (`parseView`, orbit/target/FOV), compiled into `build/admin-preview.js`. Free only calls it as `applyModelView(el, undefined)` (`src/admin/preview/index.tsx:720`). | A reviewer greps the bundle for `cameraOrbit`/`fieldOfView`, finds handling for a "Pro" feature, and reads it as a Pro leftover (Guideline 5). | Reduce `setView.ts` to the reset free needs (`cameraOrbit = attribute or 'auto auto auto'`, `resetTurntableRotation`), and drop `parseView`/the saved-view branch. |
| C5 | Low | `inc/Base/OnboardingNotice.php:31`, `:42-81` | The guided-setup notice and its inline script print on **every** admin screen for `manage_options` users until it is dismissed or the wizard is seen. | It nags on Dashboard, Posts, WooCommerce and other screens. It can be dismissed, but `CLAUDE.md` asks for plugin assets on the plugin's own screens, and reviewers flag site-wide notices. | Show it only on the plugin's screens, `index.php` and `plugins.php` (check `get_current_screen()`). |
| C6 | Low | `3d-viewer.php:51-55` | The activation flag skips bulk, network, WP-CLI and AJAX activations, but not REST activations (block directory, or `/wp/v2/plugins` as used by other plugins' "Our Plugins" tabs). | A user activates from the block editor's directory, then opens any admin page within 10 minutes and is redirected to the wizard. | Add `(defined('REST_REQUEST') && REST_REQUEST)` to the early return. |

### 3. Bugs and PHP errors

PHP 7.4 lint is clean, and there is no PHP 8-only syntax or function. The coexistence guard in `3d-viewer.php:31-61` is correct in both load orders: it checks single-site and network-active plugin lists and the frozen file name, and never deactivates. `inc/uninstall.php` defers to Premium in any folder.

| ID | Sev | Location | What's wrong | Failure scenario | Fix |
|---|---|---|---|---|---|
| B1 | Medium | `inc/Woocommerce/Product.php:94-95` | The WooCommerce path maps Loading Type to `'lazy'` or `'eager'` only, and treats unsaved as `'lazy'`. The setting offers Auto/Lazy/Eager with default `'auto'` (`inc/Field/Settings.php:205-216`), and Codestar `save_defaults` stores it on the first visit to Settings. The shortcode (`Utils.php:499`) and FluentCart (`ProductModel.php:266`) pass the value through. | A store that opened Settings once has `'auto'` saved, so every product page **eager**-loads its model, against the setting and the "every render path honours every setting" rule. | Use `'loading' => in_array($v, ['auto','lazy','eager'], true) ? $v : 'auto'` with `$v = $get_option('bp_3d_loading', 'auto')`. Keep `lazyLoad` as is. |
| B2 | Low | `inc/Woocommerce/SingleProduct.php:56-61` | The "has a model" test treats a media array whose `url` is empty (the shape Pro saves) as a model. `Product::effectiveModelUrl()` (`Product.php:122-137`) resolves the URL properly. | A product with position Replace and `bp3d_model_src = ['url' => '']`: Woo's gallery is removed, `renderProductModels()` empties the thumbnail (line 166), and `get_3d_model_html()` returns `''` (`Product.php:159`). The product shows no image at all. | Resolve the URL the same way (make `urlOf`/`effectiveModelUrl` public, or reuse `ProductModel::url` logic) before the empty check. |
| B3 | Low | `inc/Base/PostTypeModelViewer.php:252-258` | `removeRowActions()` reads `global $post` and ignores the filter's second argument, which it registers for (line 40). | A plugin that applies `post_row_actions` outside the list loop gets a PHP notice ("property of non-object") or the wrong post type. | Use `removeRowActions($actions, $post)` and check `$post instanceof \WP_Post`. |
| B4 | Low | `inc/uninstall.php:42-61` | With "Delete data on uninstall" on, these stay behind: options `bp3d_admin_ui`, `bp3d_model_viewer_import_ver` and `bp3d_import_offset`, and user meta `bp3d_list_view`. The legacy `model_viewer_import_ver` is listed, but its replacement is not. | The setting promises all settings are removed, but some rows remain. | Add those keys and `delete_metadata('user', 0, 'bp3d_list_view', '', true)`. |
| B5 | Low | `inc/Base/EnqueueAssets.php:32-40` | `addModuleTypeAttribute()` replaces the whole tag, which drops attributes added through `wp_script_attributes` (a CSP nonce, for example) and any inline before/after script on the handle. | On a site with a strict CSP nonce, the classic-handle path (classic shortcode, `Shortcode.php:114`) prints model-viewer without its nonce, so the browser blocks it. | Change only `type`, for example `str_replace(' src=', ' type="module" src=', $tag)` on a tag that has no `type=`. Or move the classic shortcode to `wp_enqueue_script_module()` as the Woo path does. |

### 4. Performance

| ID | Sev | Location | What's wrong | Failure scenario | Fix |
|---|---|---|---|---|---|
| P1 | Medium | `inc/Woocommerce/SingleProduct.php:74-94` | `handleIncompatibleTheme()` prints the viewer and enqueues `bp3d-public`, `bp3d-frontend` and model-viewer or O3DV on every single product with a model, whatever the position. `manageIncompatibleTheme.tsx:77-113` renders nothing for `none` (shortcode only) or `custom_selector`. `isCompatibleTheme()` is false for **every block theme** (`Utils.php:191`). | On any block theme, a product set to "None" because it uses `[3d_viewer_product]` downloads about 1.07 MB of model-viewer (or 1.06 MB of O3DV) plus the React bundle, all for nothing. Merge on themes that print the thumbnails hook also gets a second copy that is thrown away. | Return early for `none` and `custom_selector`, as `onWoocommerceLoaded()` does (line 50). Skip `merge_with_first_image` when `renderGalleryThumbnail()` already printed it. |
| P2 | Low | `inc/Field/Settings.php:26`, `inc/Field/Viewer.php:25` | The full Settings and Viewer field schemas (dozens of translated strings, `get_post_meta`, mime lists, `AdminUi::mode()`) are built at `init` 0 on **every** request, front end included. `FluentCart/Settings.php:25` says "Same gate as Field\Settings::init", but no such gate exists. | Avoidable CPU on every page view and cached-page miss. | Gate both with `is_admin() || bfields_is_rest_request($prefix)`, as `Dokan/Settings.php:29` does. Include the in-place save route for `_bp3dimages_`. |
| P3 | Low | `inc/Base/EnqueueAssets.php:86-115` | `admin-preview.js`, its CSS, model-viewer **and** O3DV load on every viewer edit screen, including Gutenberg-mode viewers. There `PostTypeModelViewer::removeMetabox()` (lines 269-277) removes the meta boxes, so `#bp3d-model-preview-root` never exists. | About 1.1 MB of O3DV plus about 70 KB of preview bundle that are never used, on each Gutenberg-mode viewer edit. | Skip the preview block when `use_block_editor_for_post(get_post())` is true. |
| P4 | Low | `inc/Addons/Blocks.php:120`, `:126-133`; `src/blocks/3d-viewer/block.json:155-157` | model-viewer is registered both as a classic script (made a module by a tag filter) and as a script module with the same ID. In the editor it is enqueued three ways (editorScript dependency, classic enqueue, module enqueue). It loads once only because the browser dedupes modules by identical URL and version. | Any difference in version strings (for example a filtered `ver`) loads model-viewer twice, and `customElements.define('model-viewer')` throws. | Keep one registration: the script module, plus the iframe path through `enqueue_block_assets`. Drop the classic handle once the classic shortcode uses the module. |

### 5. Code quality and architecture

| ID | Sev | Location | What's wrong | Fix |
|---|---|---|---|---|
| Q1 | Low | `3d-viewer.php:23-26`; `inc/Helper/Utils.php:398`; `inc/Integrations/FluentCart/Settings.php:25`; `inc/Init.php:47` | Docblocks or comments that describe something else: the activation docblock sits above `bp3d_premium_is_active()`, and `safeMediaUrl`'s docblock sits above `safeStyleAttributes()`. The FluentCart comment claims a gate that doesn't exist. The `Init.php` comment says the Dokan guards "early-return unless the module is on", but `RestMetaGuard::snapshot/importSnapshot/sanitizeDuplicate/filterGenerateRequest` (`RestMetaGuard.php:46-50`, `176`, `237`, `296`) only check `isMarketplaceVendor()`. | Move or fix the comments. Either gate those `RestMetaGuard` hooks on `Marketplace::moduleEnabled()` or correct the comment. |
| Q2 | Low | `inc/Base/AdminUi.php:171-174`, `inc/Helper/Registrar.php:243`; `inc/Shortcode/Shortcode.php:75`; `inc/Init.php:130-142` | Dead or duplicate code: the `bp3d_responsive_dimensions` type is mapped, but no free field uses it (a Pro leftover). `[3d_viewer]` accepts `product` IDs, but products never carry `_bp3dimages_`. `Init::require_file()` duplicates Composer PSR-4 for `BP3D\`, and its `str_replace('BP3D', 'inc', …)` would break any class whose name contains "BP3D". | Remove the type map and the `product` branch. Rely on `vendor/autoload.php`, or anchor the replacement to the namespace prefix. |
| Q3 | Low | `vendor/codestar-framework/fields/` | Free uses about 14 field types. Unused ones still ship: accordion, backup, border, color_group, date, datetime, fieldset, gallery, group, image_select, link_color, palette, repeater, sortable, sorter, spacing, spinner, tabbed, textarea, wp_editor. | Extend the zip exclusions in `package.json` (and `bin/wporg-check.sh`) the same way map, typography, code_editor, icon and link are excluded. Check the Dokan settings field list first. |

## What's done well

- **Access control everywhere**: capability plus nonce on every handler, with the capability check first and a nonce never treated as authorization. That includes vendored Codestar (`csf_backup_allowed()`) and bfields. REST routes check object-level `edit_post`, and FluentCart also checks its own `products/edit` permission.
- **Defence in depth for inline CSS**: `Utils::safeStyleAttributes()` and `src/utils/safeStyles.ts` mirror each other. `uniqueId` is limited to `[A-Za-z0-9_-]`, and `bgImage` is limited to http(s).
- **Careful upload hardening**: double extensions, PHP mime, an HTML/SVG sniff, an XMLReader scan of XML models with `LIBXML_NONET`, and GLB header and size checks for vendors, including XML-RPC `wp_upload_bits`.
- **Backward compatibility**: save filters overlay declared fields onto stored rows (`preserveProData`, `overlayDeclared`), so Pro, vendor and future keys survive a free save. Migrations are batched and idempotent.
- **Coexistence**: free stays idle beside Premium in either load order, never deactivates it, and `uninstall.php` keeps shared data while Premium is installed anywhere.
- **Nothing remote at runtime**: all viewers, decoders, fonts and images are local. The dashboard's remote calls (bplugins product API, wp.org plugins API) are browser-side, run only when their tab opens, and are documented. Checkout opens in a new tab.
- **Activation**: the redirect is a one-off flag with a 10-minute expiry. It is skipped for bulk, network, CLI and AJAX activations, while the Freemius opt-in is pending, and on the activation error page.

## Prioritised fix list (top 10)

1. **C1**: restore `menu_position` 81 in `inc/Base/PostTypeModelViewer.php:220`, and add the rule to `bin/source-check.sh`.
2. **C2**: commit, tag `v2.1.3` (plus the block and bfields tags), push, and rebuild the zip from the tag. Then run `bin/wporg-check.sh` on the unzipped build.
3. **C3**: fix the stale "decoders are outside requests" FAQ line in `readme.txt:237`.
4. **B1**: honour Loading Type (Auto/Lazy/Eager) on the WooCommerce path, `inc/Woocommerce/Product.php:94-95`.
5. **P1**: skip the footer viewer and its 1 MB of scripts for `none`/`custom_selector` positions, `inc/Woocommerce/SingleProduct.php:74-94`.
6. **C4**: strip the saved-initial-view parsing from `src/utils/setView.ts` (a Pro-labelled feature's code in the free bundle).
7. **S1**: run `safeStyleAttributes()` after the Woo and FluentCart attribute filters.
8. **C5 + C6**: limit the onboarding notice to the plugin's screens, Dashboard and Plugins, and skip the activation redirect for REST activations.
9. **S2 + Q3**: leave the unused Codestar fields (including `wp_editor` with its raw `<script>`) out of the zip.
10. **B2 / B4 / P2**: unify the Woo model-URL check, complete the uninstall key list, and gate the settings and metabox schemas to admin and bfields REST requests.
