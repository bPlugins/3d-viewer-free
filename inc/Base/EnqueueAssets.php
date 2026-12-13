<?php


namespace BP3D\Base;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Asset enqueue handler.
 *
 * Registers and enqueues all frontend and backend scripts/styles
 * for the 3D Viewer plugin.
 */
class EnqueueAssets
{
    const LIBRARY = 'bp3d-lib-model-viewer';

    /** Type of a viewer script tag the loader runs later; no `src`, so optimizers leave it alone. */
    const LAZY_TYPE = 'text/bp3d-lazy';

    /** @var bool Set by front-end screens whose own scripts need model-viewer at once (the Dokan vendor editor). */
    private static $eagerLibrary = false;

    /** @var bool The page asked for model-viewer and the loader fetches it. */
    private static $libraryDeferred = false;

    /** @var bool Set by gallery integrations (WooCommerce, FluentCart): their viewers mount as the page loads. */
    private static $keepScripts = false;

    /** @var string[] Handles whose tags the loader runs later. */
    private static $lazyHandles = [];

    /**
     * Register WordPress hooks for asset enqueuing.
     */
    public function register(): void
    {
        add_action('admin_enqueue_scripts', [$this, 'enqueueBackendFiles']);
        add_filter('script_loader_tag', [$this, 'addModuleTypeAttribute'], 10, 3);
        add_filter('script_loader_tag', [$this, 'lazyScriptTag'], 20, 2);
        add_action('wp_print_footer_scripts', [$this, 'printMeshoptDecoder'], 9);
        add_action('admin_print_footer_scripts', [$this, 'printMeshoptDecoder'], 9);
        // Every enqueue fires bp3d_script_module_enqueued; the legacy block's block.json module is caught before
        // script modules print (priority 10 of wp_head on block themes, or of wp_footer).
        add_action('bp3d_script_module_enqueued', [$this, 'deferLibraryModule'], 20);
        add_action('wp_head', [$this, 'deferLibraryModule'], 9);
        add_action('wp_footer', [$this, 'deferLibraryModule'], 9);
        // Before the head scripts print (priority 9) and before the footer scripts (priority 10).
        add_action('wp_head', [$this, 'deferViewerScripts'], 8);
        add_action('wp_print_footer_scripts', [$this, 'deferViewerScripts'], 8);
        add_action('wp_print_footer_scripts', [$this, 'printLibraryLoader'], 9);
    }

    public static function keepLibraryEager(): void
    {
        self::$eagerLibrary = true;
    }

    public static function keepViewerScripts(): void
    {
        self::$keepScripts = true;
    }

    /**
     * Front-end pages fetch model-viewer from a small loader rather than a module tag, so its 1 MB does not compete
     * with the page: once the page has loaded and a viewer is near the screen, or at once for a viewer with Lazy Load
     * off. Editors, previews and AJAX keep the tag. `bp3d_defer_model_viewer` (bool) switches it off.
     */
    public static function deferLibrary(): bool
    {
        $defer = !self::$eagerLibrary && !is_admin() && !wp_doing_ajax() && !wp_is_serving_rest_request()
            && !is_customize_preview() && !self::elementorPreview();

        return (bool) apply_filters('bp3d_defer_model_viewer', $defer);
    }

    private static function elementorPreview(): bool
    {
        if (!class_exists('\Elementor\Plugin') || empty(\Elementor\Plugin::$instance)) {
            return false;
        }
        $elementor = \Elementor\Plugin::$instance;

        return (isset($elementor->preview) && $elementor->preview->is_preview_mode())
            || (isset($elementor->editor) && $elementor->editor->is_edit_mode());
    }

    public function deferLibraryModule(): void
    {
        if (!did_action('bp3d_script_module_enqueued') || !function_exists('wp_dequeue_script_module') || !self::deferLibrary()) {
            return;
        }

        wp_dequeue_script_module(self::LIBRARY);
        self::$libraryDeferred = true;
    }

    /** @return string[] Our enqueued viewer bundles: the block's view script and the public bundle. */
    private static function viewerBundles(): array
    {
        $block = class_exists('\WP_Block_Type_Registry') ? \WP_Block_Type_Registry::get_instance()->get_registered('b3dviewer/modelviewer') : null;
        $handles = ['bp3d-public'];
        foreach ($block ? (array) $block->view_script_handles : [] as $handle) {
            if (strpos((string) $handle, 'b3dviewer-modelviewer-') === 0) {
                $handles[] = (string) $handle;
            }
        }

        return array_values(array_filter($handles, static function ($handle) {
            return wp_script_is($handle, 'registered') && wp_script_is($handle, 'enqueued');
        }));
    }

    /**
     * The viewer bundles run on DOMContentLoaded, so they, React and the O3DV library load deferred instead of
     * blocking the first paint; WordPress keeps React blocking when another plugin's blocking script needs it.
     * Where nothing else needs them, the loader runs them after the page has loaded, once a viewer is near the
     * screen (or at once with Lazy Load off). `bp3d_defer_viewer_scripts` / `bp3d_lazy_viewer_scripts` (bool).
     */
    public function deferViewerScripts(): void
    {
        if (!self::deferLibrary() || !apply_filters('bp3d_defer_viewer_scripts', true)) {
            return;
        }

        $bundles = self::viewerBundles();
        if (!$bundles) {
            return;
        }

        $scripts = wp_scripts();
        foreach ($bundles as $handle) {
            $script = $scripts->query($handle, 'registered');
            // The bundle reads window.ReactDOM when it runs, so ReactDOM must come first once both are deferred.
            if ($script && !in_array('react-dom', $script->deps, true)) {
                $script->deps[] = 'react-dom';
            }
            wp_script_add_data($handle, 'strategy', 'defer');
        }
        wp_script_add_data('react', 'strategy', 'defer');
        wp_script_add_data('react-dom', 'strategy', 'defer');
        // The viewers read window.OV only once mounted, after every deferred script has run.
        wp_script_add_data('bp3d-lib-o3dviewer', 'strategy', 'defer');

        if (self::$keepScripts || !apply_filters('bp3d_lazy_viewer_scripts', true)) {
            return;
        }

        if (doing_action('wp_head')) {
            // Footer group: a script printed in the head that needs one of them still pulls it back up.
            foreach (array_merge($bundles, ['react', 'react-dom', 'bp3d-lib-o3dviewer']) as $handle) {
                if (wp_script_is($handle, 'registered') && !wp_script_is($handle, 'done')) {
                    wp_script_add_data($handle, 'group', 1);
                }
            }
            return;
        }

        // Footer: the queue is final. Ours run later only if nothing else on the page needs them.
        $ours = $bundles;
        if (wp_script_is('bp3d-lib-o3dviewer', 'enqueued') && !wp_script_is('bp3d-lib-o3dviewer', 'done')) {
            $ours[] = 'bp3d-lib-o3dviewer';
        }
        foreach ($ours as $handle) {
            if (wp_script_is($handle, 'done') || !self::onlyNeededBy($handle, $ours)) {
                return;
            }
        }
        foreach (['react', 'react-dom'] as $handle) {
            if (!wp_script_is($handle, 'done') && self::onlyNeededBy($handle, array_merge($ours, ['react', 'react-dom']))) {
                $ours[] = $handle;
            }
        }

        self::$lazyHandles = $ours;
    }

    /**
     * Whether no script on the page outside $allowed depends on $handle.
     *
     * @param string[] $allowed
     */
    private static function onlyNeededBy(string $handle, array $allowed): bool
    {
        $scripts = wp_scripts();
        $seen = [];
        $stack = array_merge($scripts->queue, $scripts->done);
        while ($stack) {
            $current = (string) array_pop($stack);
            if (isset($seen[$current]) || !isset($scripts->registered[$current])) {
                continue;
            }
            $seen[$current] = true;
            $deps = (array) $scripts->registered[$current]->deps;
            if ($current !== $handle && !in_array($current, $allowed, true) && in_array($handle, $deps, true)) {
                return false;
            }
            foreach ($deps as $dep) {
                $stack[] = $dep;
            }
        }

        return true;
    }

    /** A deferred viewer script prints inert (no src); its inline translations and data still run in place. */
    public function lazyScriptTag($tag, $handle)
    {
        if (!self::$lazyHandles || !in_array($handle, self::$lazyHandles, true) || !is_string($tag)) {
            return $tag;
        }

        $processor = new \WP_HTML_Tag_Processor($tag);
        while ($processor->next_tag('script')) {
            $src = $processor->get_attribute('src');
            if (!is_string($src) || $src === '') {
                continue;
            }
            $processor->set_attribute('type', self::LAZY_TYPE);
            $processor->set_attribute('data-bp3d-url', $src);
            foreach (['src', 'defer', 'async', 'data-wp-strategy'] as $attribute) {
                $processor->remove_attribute($attribute);
            }
        }

        return $processor->get_updated_html();
    }

    /** Prints the loader in place of the library tag (module or classic handle) and of the deferred viewer scripts. */
    public function printLibraryLoader(): void
    {
        if (!self::deferLibrary()) {
            return;
        }

        if (wp_script_is(self::LIBRARY, 'enqueued')) {
            wp_dequeue_script(self::LIBRARY);
            self::$libraryDeferred = true;
        }

        if (!self::$libraryDeferred && !self::$lazyHandles) {
            return;
        }

        $src = self::$libraryDeferred ? esc_url_raw(add_query_arg('ver', BP3D_VERSION, BP3D_DIR . 'public/js/model-viewer.latest.min.js')) : '';

        wp_print_inline_script_tag(
            '(function (src, lazy) {'
            . 'var w = window, d = document, ready = false, near = false, queued = false, done = false, libStarted = false, jsStarted = false, io, mo;'
            . 'if (lazy) w.bp3dLazyScripts = true;'
            // model-viewer, as a module.
            . 'function loadLibrary() {'
            . 'if (libStarted || !src) return;'
            . 'libStarted = true;'
            . 'if (w.customElements && w.customElements.get("model-viewer")) return;'
            . 'var s = d.createElement("script");'
            . 's.type = "module";'
            . 's.src = src;'
            . 's.id = "bp3d-lib-model-viewer-js-module";'
            . 'd.head.appendChild(s);'
            . '}'
            // The deferred viewer scripts, run in page order; the bundles mount on bp3d:scripts-loaded.
            . 'function finish() { w.bp3dLazyDone = true; w.dispatchEvent(new Event("bp3d:scripts-loaded")); }'
            . 'function loadScripts() {'
            . 'if (jsStarted || !lazy) return;'
            . 'if (d.readyState === "loading") { d.addEventListener("DOMContentLoaded", loadScripts); return; }'
            . 'jsStarted = true;'
            . 'var tags = d.querySelectorAll("script[type=\"' . self::LAZY_TYPE . '\"]"), left = tags.length;'
            . 'if (!left) { finish(); return; }'
            . 'function one() { if (--left === 0) finish(); }'
            . 'for (var i = 0; i < tags.length; i++) {'
            . 'var s = d.createElement("script");'
            . 's.src = tags[i].getAttribute("data-bp3d-url");'
            . 'if (tags[i].id) { s.id = tags[i].id; tags[i].removeAttribute("id"); }'
            . 's.async = false;'
            . 's.onload = s.onerror = one;'
            . 'tags[i].parentNode.insertBefore(s, tags[i].nextSibling);'
            . '}'
            . '}'
            . 'function start() {'
            . 'if (done) return;'
            . 'done = true;'
            . 'if (io) io.disconnect();'
            . 'if (mo) mo.disconnect();'
            . 'loadScripts();'
            . 'loadLibrary();'
            . '}'
            . 'w.bp3dLoadModelViewer = start;'
            . 'if (!("IntersectionObserver" in w) || !("MutationObserver" in w)) { start(); return; }'
            . 'function kick() { if (ready && near) start(); }'
            . 'io = new IntersectionObserver(function (entries) {'
            . 'for (var i = 0; i < entries.length; i++) { if (entries[i].isIntersecting) { near = true; kick(); return; } }'
            . '}, { rootMargin: "300px" });'
            // Viewers, before and after React draws them; Lazy Load off starts at once.
            . 'function eager(el) {'
            . 'if (el.getAttribute("loading") === "eager") return true;'
            . 'var a = el.getAttribute("data-attributes");'
            . 'if (!a || a.indexOf("eager") < 0) return false;'
            . 'try { return JSON.parse(a).loading === "eager"; } catch (e) { return false; }'
            . '}'
            . 'function scan() {'
            . 'queued = false;'
            . 'if (done) return;'
            . 'var list = d.querySelectorAll("model-viewer, .wp-block-b3dviewer-modelviewer, .modelViewerBlock");'
            . 'for (var i = 0; i < list.length; i++) {'
            . 'if (eager(list[i])) { start(); return; }'
            . 'if (!list[i].bp3dWatched) { list[i].bp3dWatched = true; io.observe(list[i]); }'
            . '}'
            . '}'
            . 'mo = new MutationObserver(function () { if (!queued) { queued = true; setTimeout(scan, 50); } });'
            . 'mo.observe(d.documentElement, { childList: true, subtree: true });'
            . 'scan();'
            . 'function go() { ready = true; kick(); }'
            // After the load event and a painted frame, once the browser is idle (the page's own paint comes first).
            . 'function idle() {'
            . 'var later = function () { if (w.requestIdleCallback) { w.requestIdleCallback(go, { timeout: 1500 }); } else { setTimeout(go, 200); } };'
            . 'if (w.requestAnimationFrame && !d.hidden) { w.requestAnimationFrame(function () { w.requestAnimationFrame(later); }); } else { later(); }'
            . '}'
            . 'if (d.readyState === "complete") { idle(); } else { w.addEventListener("load", idle); setTimeout(go, 5000); }'
            . '["pointerdown", "keydown", "touchstart", "wheel"].forEach(function (e) { w.addEventListener(e, go, { once: true, passive: true }); });'
            . '})(' . wp_json_encode($src) . ', ' . (self::$lazyHandles ? 'true' : 'false') . ');',
            ['id' => 'bp3d-model-viewer-loader-js']
        );
    }

    /**
     * Add type="module" attribute to the model-viewer script tag.
     */
    public function addModuleTypeAttribute($tag, $handle, $src)
    {
        if ($handle !== 'bp3d-lib-model-viewer') {
            return $tag;
        }

        // Only the tag with a src: inline scripts attached to the handle stay as they are.
        $processor = new \WP_HTML_Tag_Processor($tag);
        while ($processor->next_tag('script')) {
            if ($processor->get_attribute('src')) {
                $processor->set_attribute('type', 'module');
            }
        }

        return $processor->get_updated_html();
    }



    /**
     * Register and enqueue backend admin scripts and styles.
     */
    public function enqueueBackendFiles($hook_suffix)
    {
        global $post;

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $post_type = isset($post->post_type) ? $post->post_type : (isset($_GET['post_type']) ? sanitize_text_field(wp_unslash($_GET['post_type'] ?? '')) : null);

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        // Every 3D Viewer screen, but for products only the product editor (not the list or its taxonomy screens).
        $is_editor_screen = 'bp3d-model-viewer' === $post_type || ('product' === $post_type && $screen && 'post' === $screen->base && !AdminUi::wooOff());
        $ui = $is_editor_screen ? AdminUi::mode(AdminUi::screenSurface()) : '';

        // Admin script & styles
        wp_register_script('bp3d-admin-script', BP3D_DIR . 'build/admin.js', ['jquery'], self::buildVersion('admin'), true);
        wp_register_style('bp3d-admin-common-style', BP3D_DIR . 'admin/css/admin-common.css', [], self::styleVersion('admin/css/admin-common.css'));
        wp_register_style('bp3d-admin-style', BP3D_DIR . 'admin/css/admin-style.css', ['bp3d-admin-common-style'], self::styleVersion('admin/css/admin-style.css'));
        if ($is_editor_screen) {
            wp_enqueue_style('bp3d-admin-common-style');
            // Codestar-only rules; Modern draws no Codestar markup.
            if (AdminUi::CLASSIC === $ui) {
                wp_enqueue_style('bp3d-admin-style');
            } else {
                wp_enqueue_style('bp3d-admin-modern-style', BP3D_DIR . 'admin/css/admin-modern.css', ['bp3d-admin-common-style'], self::styleVersion('admin/css/admin-modern.css'));
            }
            wp_enqueue_script('bp3d-admin-script');
        }

        // Modern viewer list: the table in the 2.0.0 look.
        if (PostTypeModelViewer::isModernList() && file_exists(BP3D_PATH . 'build/admin-list.js')) {
            wp_enqueue_script('bp3d-admin-list', BP3D_DIR . 'build/admin-list.js', [], self::buildVersion('admin-list'), true);
            wp_enqueue_style('bp3d-admin-list', BP3D_DIR . 'build/admin-list.css', [], self::styleVersion('build/admin-list.css'));
        }

        // Classic viewer list: only the shortcode chip's copy handler (its look is in admin-style.css).
        if ($screen && 'edit' === $screen->base && 'bp3d-model-viewer' === $screen->post_type && !PostTypeModelViewer::isModernList() && file_exists(BP3D_PATH . 'build/admin-list.js')) {
            wp_enqueue_script('bp3d-admin-list', BP3D_DIR . 'build/admin-list.js', [], self::buildVersion('admin-list'), true);
        }

        // Live model preview inside the metabox (bp3d-model-viewer edit screen only).
        if ($post_type === 'bp3d-model-viewer' && in_array($hook_suffix, ['post.php', 'post-new.php'], true)) {
            if (!wp_script_is('bp3d-lib-model-viewer', 'registered')) {
                wp_register_script('bp3d-lib-model-viewer', BP3D_DIR . 'public/js/model-viewer.latest.min.js', [], BP3D_VERSION, true);
            }
            if (!wp_script_is('bp3d-lib-o3dviewer', 'registered')) {
                wp_register_script('bp3d-lib-o3dviewer', BP3D_DIR . 'public/js/o3dv.min.js', [], BP3D_VERSION, true);
            }
            wp_enqueue_script('bp3d-lib-model-viewer');
            wp_enqueue_script('bp3d-lib-o3dviewer');

            // The build hash, not only BP3D_VERSION: a cached copy of the previous bundle would miss the new interface's data path.
            $preview_asset = self::buildAsset('admin-preview');
            $preview_version = BP3D_VERSION . (isset($preview_asset['version']) ? '-' . $preview_asset['version'] : '');

            wp_enqueue_style('bp3d-admin-preview', BP3D_DIR . 'build/admin-preview.css', [], self::styleVersion('build/admin-preview.css'));
            wp_enqueue_script(
                'bp3d-admin-preview',
                BP3D_DIR . 'build/admin-preview.js',
                array_values(array_unique(array_merge(['react', 'react-dom', 'wp-i18n'], $preview_asset['dependencies'] ?? []))),
                $preview_version,
                true
            );
            wp_set_script_translations('bp3d-admin-preview', '3d-viewer', BP3D_PATH . 'languages');
            wp_localize_script('bp3d-admin-preview', 'bp3dPreview', [
                // 'modern': the meta box is drawn by bfields, so the preview reads window.bfields, not Codestar's inputs.
                'ui' => AdminUi::mode('viewer'),
                'shortcode' => '[3d_viewer id="' . (int) get_the_ID() . '"]',
                'hint' => __('Copy and paste this shortcode into your posts, pages and widget', '3d-viewer'),
            ]);
        }

    }

    /** Busts the browser cache when the file changes, so a stylesheet never lags the bundle that relies on it. */
    public static function styleVersion(string $file): string
    {
        $mtime = @filemtime(BP3D_PATH . $file);

        return BP3D_VERSION . ($mtime ? '-' . $mtime : '');
    }

    /** BP3D_VERSION plus the build hash from build/<entry>.asset.php. */
    public static function buildVersion(string $entry): string
    {
        $asset = self::buildAsset($entry);

        return BP3D_VERSION . (!empty($asset['version']) ? '-' . $asset['version'] : '');
    }

    /**
     * The wp-scripts manifest build/<entry>.asset.php (dependencies, version), or [] when missing.
     *
     * @return array<string, mixed>
     */
    public static function buildAsset(string $entry): array
    {
        static $assets = [];

        if (!isset($assets[$entry])) {
            $file = BP3D_PATH . 'build/' . $entry . '.asset.php';
            $asset = is_readable($file) ? require $file : [];
            $assets[$entry] = is_array($asset) ? $asset : [];
        }

        return $assets[$entry];
    }

    /**
     * Points model-viewer at the meshopt decoder. model-viewer awaits the decoder for every model, so a blocked file
     * or a CSP without 'wasm-unsafe-eval' must leave it unset. It also only picks the decoder up for models that start
     * loading after it is set, so our own file is set at once when WebAssembly compiles; other URLs wait for the file.
     */
    public function printMeshoptDecoder(): void
    {
        $screen = is_admin() && function_exists('get_current_screen') ? get_current_screen() : null;
        $product_screen = $screen && $screen->base === 'post' && $screen->post_type === 'product' && !AdminUi::wooOff();

        if (
            !$product_screen
            && !wp_script_is('bp3d-lib-model-viewer', 'enqueued')
            && !wp_script_is('bp3d-lib-model-viewer', 'done')
            && !did_action('bp3d_script_module_enqueued')
        ) {
            return;
        }

        $url = esc_url_raw(\BP3D\Helper\Utils::meshoptDecoderUrl());
        if ($url === '') {
            return;
        }

        // The bundled file ships next to model-viewer, so it loads wherever model-viewer does.
        $own = strpos($url, esc_url_raw(BP3D_DIR . 'public/js/meshopt_decoder.js')) === 0;

        wp_print_inline_script_tag(
            '(function (url, own) {'
            . 'var w = window, cfg = w.ModelViewerElement;'
            // A site's own setting wins.
            . 'if (!url || (cfg && cfg.meshoptDecoderLocation)) return;'
            // Before any model starts: model-viewer loads the file itself.
            . 'if (own && document.body && wasmOk()) { apply(); return; }'
            . 'var s = document.createElement("script");'
            . 's.async = true;'
            . 's.src = url;'
            . 's.onload = function () {'
            // onload fires even when the file's own code fails, so wait for its WebAssembly to compile.
            . 'var d = w.MeshoptDecoder;'
            . 'if (!d || !d.supported || !d.ready || typeof d.ready.then !== "function") return;'
            . 'd.ready.then(function () { whenBody(apply); }, function () {});'
            . '};'
            . 'function apply() {'
            . 'w.ModelViewerElement = Object.assign(w.ModelViewerElement || {}, { meshoptDecoderLocation: url });'
            // Already defined: the static setter.
            . 'var MV = w.customElements && w.customElements.get("model-viewer");'
            . 'if (MV && !MV.meshoptDecoderLocation) MV.meshoptDecoderLocation = url;'
            . '}'
            // A CSP without 'wasm-unsafe-eval' makes a synchronous compile throw.
            . 'function wasmOk() {'
            . 'try { return typeof WebAssembly === "object" && new WebAssembly.Module(new Uint8Array([0, 97, 115, 109, 1, 0, 0, 0])) instanceof WebAssembly.Module; } catch (e) { return false; }'
            . '}'
            // model-viewer appends the decoder to document.body; the block editor iframe has none until React mounts it.
            . 'function whenBody(cb) {'
            . 'var doc = document, done = false, mo;'
            . 'function check() {'
            . 'if (done || doc.readyState === "loading" || !doc.body) return;'
            . 'done = true;'
            . 'if (mo) mo.disconnect();'
            . 'cb();'
            . '}'
            . 'if (w.MutationObserver) { mo = new MutationObserver(check); mo.observe(doc.documentElement, { childList: true }); }'
            . 'doc.addEventListener("DOMContentLoaded", check);'
            . 'check();'
            . '}'
            . '(document.head || document.documentElement).appendChild(s);'
            . '})(' . wp_json_encode($url) . ', ' . ($own ? 'true' : 'false') . ');',
            ['id' => 'bp3d-meshopt-decoder-js']
        );
    }
}
