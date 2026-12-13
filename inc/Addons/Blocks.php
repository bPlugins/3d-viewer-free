<?php



namespace BP3D\Addons;

if (!defined('ABSPATH')) {
    exit;
}

use BP3D\Base\EnqueueAssets;
use BP3D\Helper\Utils;

/**
 * Gutenberg blocks handler.
 *
 * Registers and manages Gutenberg blocks for the 3D Viewer plugin,
 * including asset enqueuing, AJAX handlers, and block-specific
 * script localization.
 */
class Blocks
{
    /**
     * Register WordPress hooks for Gutenberg blocks.
     */
    public function register(): void
    {
        add_action('init', [$this, 'init'], 1);
        add_action('init', [$this, 'registerBlockAssets'], 0);
        add_filter('block_type_metadata', [$this, 'styleVersion']);
        add_action('enqueue_block_editor_assets', [$this, 'enqueueEditorAssets']);
        add_action('enqueue_block_assets', [$this, 'enqueueBlockAssets']);
        add_filter('render_block_tdvb/td-viewer', [$this, 'flagScriptModule']);
        // Before the head scripts print (priority 9) and before the footer scripts (priority 10).
        add_action('wp_head', [$this, 'deferViewerScripts'], 8);
        add_action('wp_print_footer_scripts', [$this, 'deferViewerScripts'], 8);
    }

    /**
     * The viewer bundles run on DOMContentLoaded, so they and React load deferred instead of blocking the first paint.
     * WordPress keeps React blocking when another plugin's blocking script needs it. `bp3d_defer_viewer_scripts` (bool).
     */
    public function deferViewerScripts(): void
    {
        if (!EnqueueAssets::deferLibrary() || !apply_filters('bp3d_defer_viewer_scripts', true)) {
            return;
        }

        $block = \WP_Block_Type_Registry::get_instance()->get_registered('b3dviewer/modelviewer');
        $handles = ['bp3d-public'];
        foreach ($block ? (array) $block->view_script_handles : [] as $handle) {
            if (strpos((string) $handle, 'b3dviewer-modelviewer-') === 0) {
                $handles[] = $handle;
            }
        }

        $scripts = wp_scripts();
        $deferred = false;
        foreach ($handles as $handle) {
            $script = $scripts->query($handle, 'registered');
            if (!$script || !wp_script_is($handle, 'enqueued')) {
                continue;
            }
            // The bundle reads window.ReactDOM when it runs, so ReactDOM must come first once both are deferred.
            if (!in_array('react-dom', $script->deps, true)) {
                $script->deps[] = 'react-dom';
            }
            wp_script_add_data($handle, 'strategy', 'defer');
            $deferred = true;
        }

        if ($deferred) {
            wp_script_add_data('react', 'strategy', 'defer');
            wp_script_add_data('react-dom', 'strategy', 'defer');
            // The viewers read window.OV only once mounted, after every deferred script has run.
            wp_script_add_data('bp3d-lib-o3dviewer', 'strategy', 'defer');
        }
    }

    /** The tdvb/td-viewer block loads model-viewer through its block.json viewScriptModule, so flag it for OptimizerCompat. */
    public function flagScriptModule($content)
    {
        do_action('bp3d_script_module_enqueued');

        return $content;
    }

    /**
     * Register block-related scripts and styles on init.
     */
    public function registerBlockAssets()
    {
        // Frontend styles
        wp_register_style(
            'bp3d-frontend',
            BP3D_DIR . 'build/frontend.css',
            [],
            EnqueueAssets::styleVersion('build/frontend.css'),
            'all'
        );

        // Frontend script
        wp_register_script(
            'bp3d-public',
            BP3D_DIR . 'build/frontend.js',
            ['react', 'react-dom', 'wp-i18n'],
            EnqueueAssets::buildVersion('frontend'),
            true
        );

        wp_set_script_translations('bp3d-public', '3d-viewer', BP3D_PATH . 'languages');

        $settings = Utils::getSettings('_bp3d_settings_', []);

        wp_localize_script('bp3d-public', 'bp3dBlock', [
            'modelViewerSrc' => BP3D_DIR . 'public/js/model-viewer.latest.min.js',
            'o3dviewerSrc' => BP3D_DIR . 'public/js/o3dv.min.js',
            'selectors' => [
                'gallery' => $this->get_default_selector($settings('gallery', $settings('product_gallery_selector')), '.woocommerce-product-gallery'),
                'gallery_trigger' => $this->get_default_selector($settings('gallery_trigger'), '.woocommerce-product-gallery__trigger'),
            ]
        ]);
    }

    /**
     * WordPress versions a block's `file:` styles with block.json's "version", which never changed,
     * so browsers kept the old view.css/index.css. Version them by build time instead.
     */
    public function styleVersion($metadata)
    {
        if (is_array($metadata) && 'b3dviewer/modelviewer' === ($metadata['name'] ?? '')) {
            $mtime = max((int) @filemtime(BP3D_PATH . 'build/blocks/3d-viewer/view.css'), (int) @filemtime(BP3D_PATH . 'build/blocks/3d-viewer/index.css'));
            $metadata['version'] = BP3D_VERSION . ($mtime ? '-' . $mtime : '');
        }

        return $metadata;
    }

    /**
     * Register block types from build directory.
     */
    public function init()
    {
        if (file_exists(BP3D_PATH . 'build/blocks/3d-viewer/block.json')) {
            register_block_type(BP3D_PATH . 'build/blocks/3d-viewer');
        }
        if (file_exists(BP3D_PATH . '3d-viewer-block/build/block.json')) {
            register_block_type(BP3D_PATH . '3d-viewer-block/build');
        }
    }


    /**
     * Enqueue block editor assets with localized data.
     */
    public function enqueueEditorAssets()
    {
        wp_localize_script('b3dviewer-modelviewer-editor-script', 'bp3dBlock', [
            'admin_url' => admin_url(),
            'allowedMimeTypes' => Utils::getAllowedMimeTypes(),
            'supportedMimes' => Utils::SUPPORTED_MIME_TYPES
        ]);

        wp_enqueue_script_module('bp3d-lib-model-viewer');
        do_action('bp3d_script_module_enqueued');

    }
    public function enqueueBlockAssets()
    {
        wp_register_script('bp3d-lib-model-viewer', BP3D_DIR . 'public/js/model-viewer.latest.min.js', [], BP3D_VERSION, true);
        wp_register_script('bp3d-lib-o3dviewer', BP3D_DIR . 'public/js/o3dv.min.js', [], BP3D_VERSION, true);

        wp_register_script_module('bp3d-lib-model-viewer', BP3D_DIR . 'public/js/model-viewer.latest.min.js', [], BP3D_VERSION);

        if (is_admin()) {
            wp_enqueue_script('bp3d-lib-model-viewer');
        }
    }


    public function get_default_selector($selector, $default)
    {
        if ($selector) {
            return $selector;
        }
        return $default;
    }
}