# CLAUDE.md

Guidance for Claude Code in this repository.

## What this is

**3D Viewer** (free, bPlugins) is the WordPress.org plugin `3d-viewer`. It embeds 3D models through a CPT plus the `[3d_viewer]` shortcode, a Gutenberg block, an Elementor widget, and WooCommerce, FluentCart and Dokan integrations. The PHP namespace is `BP3D\` (PSR-4 → `inc/`), the text domain is `3d-viewer`, and the main file is `3d-viewer.php`.

3D Viewer Premium is a separate repo (`../3d-viewer-premium`) that shares the saved data. Port fixes there by hand, and never commit or push Premium from this workspace.

## Commands

```bash
npm install --legacy-peer-deps        # plain npm install fails on peer deps
npx wp-scripts build --webpack-copy-php   # compile only
npm run build                         # compile + languages/ + zip/3d-viewer.zip
npx tsc -p tsconfig.json --noEmit     # type check (Babel builds even with type errors)
npm run wporg                         # unzip, source + wporg checks, tests/wporg (Playground)
bash bin/source-check.sh                  # source rules: guards, handlers, REST, trialware, text domains
bash bin/wporg-check.sh <unzipped-dir>    # compliance checks on a built copy
bash tests/wporg/coexist.sh <unzipped-dir> 7.4   # free stays idle beside Premium, both load orders
bash bin/release-tag-check.sh             # versions agree; block + bfields tags public (tag.yml tags main with it)
```

The build needs no sibling repo: the block's shared controls are local copies in `src/components/`. CI (`.github/workflows/wporg.yml`) runs on every push:
- `bin/source-check.sh` on the checkout (no build needed);
- Plugin Check in strict mode: experimental checks, low-severity errors and warnings, and any warning fails the build;
- `bin/wporg-check.sh`;
- the clean-install test (PHP 7.4 and 8.3);
- the free + Premium coexistence test.

Before a release, also run these by hand:
- Plugin Check's own Tools screen on a fresh Playground site with PHP 7.4, every category ticked, so its runtime checks run too. The CLI on dev.local skips those.
- A Playground QA pass of every option, through agents. One area per agent: viewer post type + Settings, block, WooCommerce + Elementor, dashboard + coexistence. Each agent gets its own port and fresh site, and checks options in the editor, after save, and on the front end as a guest. Guests need the cookie `playground_auto_login_already_happened=1`.

## WordPress.org rules (hard)

wp.org closed this plugin on 4 Dec 2026, and closed sibling bPlugins plugins for the issues below. A repeat of the same kind of issue means wp.org will not review the plugin again. Check every change against this list. `bin/source-check.sh` and `bin/wporg-check.sh` enforce the rules marked **[check]**.

### Trialware (Guideline 5)

- Code that ships in free must work in free. Never add licence or plan checks, `isPremium`/`isPro` flags **[check]**, disabled or read-only controls, count limits, or options that are hidden while their CSS or JS ships.
- No Pro leftovers in free:
  - no Pro-only CSS, JS or PHP (hotspot, gallery or slider CSS, for example);
  - no lock helpers (`'pro' => true` fields, `bp3d-readonly`, `'tier'` values) **[check]**.
- Never import from `../bpl-tools` **[check]**: its index files pull Pro-lock CSS, Global Colors and premium notice styles into the bundle. Extend the local copies in `src/components/` instead.
- Upsell notices may name only features whose code is not in free. Never call a free feature "premium", and never use "locked" or "unlock" **[check]**. The readme's Pro list never names a format free supports **[check]**.
- Translations hold only strings the code still has **[check]**: `npm run i18n` merges each .po into the new .pot (`bin/i18n-po.sh`, needs gettext) and rebuilds every JSON.
- Free must not read Pro-saved settings to restrict free behaviour (the Dokan case).
- Every render path must honour every setting the block supports and the matching settings screen: shortcode, classic viewer, WooCommerce (Lite **and** Advanced) and Elementor. Never hardcode a switch such as `loadingPercentage => false` or Woo `O3DVSettings` `isFullscreen/mouseControl => true` **[check]**. Every WooCommerce position, Merge included, honours the WooCommerce on/off switch (`3d_woo_switcher`).
- Don't lock a post type to one block or hide core blocks (`template_lock`, `allowed_block_types_all`, JS `templateLock`/`allowedBlockTypes`) **[check]**. A starting `template` without a lock is fine.

### Remote files and services (Guidelines 7 and 8)

- Nothing loads from a CDN: no JS, CSS, fonts, decoders, Google Fonts, or remote images, video or icons **[check]**. That includes library default URLs (patch them to local copies) and dashboard or preview images (no ps.w.org, Unsplash, picsum or i.ibb.co).
- Document every remote request under `== External Services ==` in the readme: what is sent, when, who triggers it, and Terms and Privacy links. Keep the wording exact (for example, Help & Demos is open to `edit_posts`, not just administrators).
- Freemius keeps `'pricing' => false` and a `pricing_url` filter pointing to Help & Demos `#/pricing` **[check]**. Without that filter, Freemius still registers its own pricing page, reachable by URL, which loads remote checkout scripts. Our own Pricing menu item links to the same tab.
- No tracking or phoning home without opt-in.
- Demo iframes load only on click and are documented. A link is better than an iframe.
- Enqueue scripts only on screens that need them.

### Source and libraries

- Every compiled file needs public source. The readme names the git tag (`vX.Y.Z`) **[check]**. Push that tag, and the 3d-viewer-block and bfields tags, before replying to a review. Readme links must not 404 **[check]**.
- Bundled libraries must be maintained, current and GPL-compatible, and listed accurately under Third-Party Libraries (edition, version, changes). Update a viewer and its decoders together.
- Leave unused library parts out of the zip (Codestar map, typography, code_editor, icon and link fields) **[check]**.

### Security

- REST routes have a real `permission_callback` **[check]**. Every AJAX, admin-post, save, import, export and reset handler checks a capability and a nonce, including vendored Codestar and bfields handlers **[check]**.
- Shortcodes call `Shortcode::isViewable()` (status, password, `read_post`) before showing a post's data.
- Render only the plugin's own block from saved content, via `Block::getBlock()` (the first `b3dviewer/modelviewer`). Never use `$blocks[0]` unchecked **[check]**.
- Values that reach inline CSS go through `Utils::safeStyleAttributes()` in PHP and `src/utils/safeStyles.ts` in JS. Limit `uniqueId` to `[A-Za-z0-9_-]`, and always quote attributes.
- A request never picks an option or transient key, a TTL, or a method name (key and method **[check]**).
- Escape output, and use the literal text domain `'3d-viewer'` (vendored libraries keep their own) **[check]**.
- Escape at the echo itself ("escape late"), in our code and in vendored Codestar, bfields and the legacy block: reviewers read `vendor/` even though Plugin Check skips it. CI runs PHPCS `WordPress.Security.EscapeOutput` with `--ignore-annotations` over every shipped PHP file **[check]**. Codestar output goes through `wp_kses( …, CSF::allowed_html() )`; saved values use `esc_textarea`/`esc_attr` first.
- Put `if (!defined('ABSPATH')) { exit; }` first in every PHP file. Plugin Check rejects a guard that `return`s, or one combined with other conditions **[check]**. Put any extra `return` condition on its own line after that guard (`inc/uninstall.php`).
- Don't include core files directly (`ABSPATH . WPINC . …`) **[check]**. `wp-admin/includes/*.php` inside a function is fine.

### Activation, admin, readme

- Never deactivate another plugin **[check]**. Redirect only after a single, explicit activation (never bulk, network, WP-CLI or AJAX), and print no output.
- The admin menu sits at `menu_position` 81 or higher, below Settings **[check]**.
- Load CSS and JS only on the plugin's own screens, and never hide other plugins' notices.
- `Requires PHP: 7.4` and `Requires at least: 6.5` are plain versions, identical in the header and the readme **[check]**. Use no PHP 8-only syntax or functions, and lint with PHP 7.4 **[check]**.
- Blocks use apiVersion 3 **[check]**.
- `Stable tag`, `Version` and `BP3D_VERSION` match **[check]**.
- No `?filter=5` review links **[check]** and no hidden files in the zip **[check]**.
- The Description plus the custom readme sections share one 2,500-word cap (2,432 on 5 Dec 2026) **[check]**. Trim the notes before adding text. Copywriter text stays word for word unless Raju agrees.
- The Black Friday promo and deal page were removed on 5 Dec 2026. Ask Raju before adding any sale banner again.

## Other rules

- A fixed issue must never return in a later version. Every fix gets a regression guard: a `guard` line under "Regression guards" in `bin/source-check.sh`, or a test when a grep can't express it **[check]**. Put dashboard fixes in `src/admin/dashboard/dash/port.scss`, never `dashboard.scss`, which is re-synced from the design file. Before a re-sync, library update or Premium port, confirm the earlier fixes survive.
- Backward compatibility first:
  - Saved data beats new defaults.
  - New settings default to the old behaviour.
  - Old shortcodes, blocks and Elementor widgets must render the same.
- The Elementor widget mirrors the Gutenberg block's fields, with no extras.
- Viewer runtime:
  - A toggle must update the editor preview at once, not only on the next load; for the Advanced viewer, re-apply it in an effect.
  - Progress is `Math.round(totalProgress * 100)`, never `parseInt` **[check]**.
  - Per-device sizes come from the `size()` helper in `Style.tsx` (device, then desktop, then empty), never from a `value.desktop || value` fallback that prints `[object Object]` **[check]**.
- Free and Premium both active: free stays idle whenever Premium is active, in any load order. `bp3d_premium_is_active()` in `3d-viewer.php` finds Premium by its frozen main file name, `3d-viewer-premium.php`. Free never deactivates Premium.
  - Free's activation flag and `inc/uninstall.php` also defer to Premium; uninstall keeps the shared data while Premium is installed in any folder.
  - No root `uninstall.php` (Freemius forbids it): cleanup runs from `bp3d_fs()`'s `after_uninstall` action **[check]**.
  - Keep new top-level code in `3d-viewer.php` inside that guard.
  - On dev.local, the `bp3d_both=pro-first|free-first` cookie (mu-plugin `bp3d-theme-preview.php`) loads both without changing activation.
  - CI checks this with a stub (`tests/wporg/coexist.sh`) **[check]**. `bin/wporg-check.sh` also requires the exact boot guard **[check]**.
- `3d-viewer-block/` is built in `../3d-viewer-block` and synced with `npm run embed:free`. Never patch it here.
- `vendor/bfields` is rebuilt in the bfields repo, never with this repo's toolchain.
- Never delete data without Raju's explicit yes. Don't commit or push unless asked.
- Before a release, run the release gate: a general-purpose agent following `../3d-viewer-premium/.claude/agents/bp3d-release-reviewer.md`, adapted to free. It includes the wp.org checklist above.
