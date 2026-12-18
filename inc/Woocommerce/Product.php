<?php



namespace BP3D\Woocommerce;

if (!defined('ABSPATH')) {
    exit;
}

use BP3D\Helper\Utils;

/**
 * WooCommerce product 3D model data handler.
 *
 * Manages the retrieval and formatting of 3D model configuration data
 * for WooCommerce products, including product variant support.
 */
class Product
{
    private static ?self $_instance = null;

    /**
     * Get singleton instance.
     */
    public static function instance(): self
    {
        if (is_null(self::$_instance)) {
            self::$_instance = new self();
        }

        return self::$_instance;
    }

    /**
     * Build the full model viewer attributes array for a WooCommerce product.
     *
     * @param  mixed $modelData  Raw model data from post meta (non-arrays are treated as empty)
     * @return array<string, mixed> Formatted attributes array
     */
    public static function getProductAttributes($modelData = []): array
    {
        if (!is_array($modelData)) {
            $modelData = [];
        }

        global $product;

        $product_id = ($product && method_exists($product, 'get_id')) ? $product->get_id() : 0;
        $meta = Utils::getPostMeta($product_id, '_bp3d_product_');

        if (!$meta('all')) {
            return [];
        }

        $get_option = Utils::getSettings('_bp3d_settings_');

        $model_src = self::effectiveModelUrl($modelData);
        $poster = $modelData['bp3d_poster_src'] ?? $modelData['bp3d_models']['0']['poster_src'] ?? '';

        $model = [
            'modelUrl' => $model_src,
            'poster' => $poster,
        ];

        $viewer = ($modelData['currentViewer'] ?? '') === 'O3DViewer' ? 'O3DViewer' : 'modelViewer';

        // AR lives on row 0 (Pro, Dokan vendors), so pair it only with row 0's own model; added only when on, so other products keep identical markup.
        $row0 = $modelData['bp3d_models'][0] ?? null;
        $ar_enabled = $viewer === 'modelViewer'
            && is_array($row0)
            && in_array($row0['enable_ar'] ?? '', ['1', 1, true, 'true', 'yes'], true)
            && trim($model_src) !== ''
            && trim($model_src) === trim(self::urlOf($row0['model_src'] ?? ''));

        if ($ar_enabled) {
            $model['arEnabled'] = true;
            $model['modelISOSrc'] = Utils::safeMediaUrl(self::urlOf($row0['model_iso_src'] ?? ''));
            $model['arPlacement'] = in_array($row0['ar_placement'] ?? '', ['floor', 'wall'], true) ? $row0['ar_placement'] : 'floor';
            $model['arMode'] = in_array($row0['ar_mode'] ?? '', ['webxr', 'scene-viewer', 'quick-look'], true) ? $row0['ar_mode'] : 'webxr';
        }

        // Pass the saved Loading Type through like the shortcode does; unsaved stays lazy as before.
        $loading = $get_option('bp_3d_loading', 'lazy');
        if (!in_array($loading, ['auto', 'lazy', 'eager'], true)) {
            $loading = 'lazy';
        }

        $attributes = [
            'align' => 'center',
            'uniqueId' => 'model' . ($product_id ?: get_the_ID()),
            'currentViewer' => $viewer,
            'O3DVSettings' => [
                'isFullscreen' => $get_option('bp_3d_fullscreen', '1', true),
                'mouseControl' => $get_option('bp_camera_control', '1', true),
                'zoom' => $meta('bp_3d_zooming', $get_option('bp_3d_zooming', '1'), true),
            ],
            'model' => $model,
            'zoom' => $meta('bp_3d_zooming', $get_option('bp_3d_zooming', '1'), true),
            'lazyLoad' => $loading === 'lazy',
            'loading' => $loading,
            'preload' => 'auto',
            'mouseControl' => $get_option('bp_camera_control', '1', true),
            'fullscreen' => $get_option('bp_3d_fullscreen', '1', true),
            'loadingPercentage' => $get_option('bp_model_progress_percent', '0', true),
            'progressBar' => $get_option('bp_3d_progressbar', '1', true),
            'styles' => [
                'width' => '100%',
                'height' => $meta('bp_3d_height', '350', false, 'height') . $meta('bp_3d_height', 'px', false, 'unit'),
                'bgColor' => $meta('bp_model_bg', 'transparent'),
            ],
            'woo' => true,
            'placement' => 'shortcode',
        ];

        if ($ar_enabled) {
            $attributes['arLink'] = get_permalink($product_id);
        }

        return $attributes;
    }

    /**
     * Model URL as the front end resolves it: flat key first, then row 0.
     *
     * @param array<string, mixed> $modelData
     */
    private static function effectiveModelUrl(array $modelData): string
    {
        return self::urlOf($modelData['bp3d_model_src'] ?? $modelData['bp3d_models']['0']['model_src'] ?? '');
    }

    /**
     * @param mixed $value  URL string or a media array with a 'url' key
     */
    private static function urlOf($value): string
    {
        if (is_array($value)) {
            $value = $value['url'] ?? '';
        }

        return is_string($value) ? $value : '';
    }

    /**
     * Render the 3D model viewer HTML for a WooCommerce product.
     *
     * @param  bool   $return     True to return HTML, false to echo
     * @param  string $placement  Placement context (shortcode, product-gallery, etc.)
     * @param  bool   $popup      Whether this is a popup rendering
     * @return string Rendered HTML (when $return is true)
     */
    public function get_3d_model_html($return = true, $placement = 'block'): string
    {
        global $product;

        // Outside the loop WordPress sets this global to the product's slug.
        if (!is_object($product) || !method_exists($product, 'get_id') || !$product->get_id()) {
            return '';
        }

        $meta = Utils::getPostMeta($product->get_id(), '_bp3d_product_');
        $modelData = $meta('all');

        // No model, no viewer: a product saved on a position without a model must not load an empty viewer and its scripts.
        if (!is_array($modelData) || trim(self::effectiveModelUrl($modelData)) === '') {
            return '';
        }

        $finalData = Utils::safeStyleAttributes(self::getProductAttributes($modelData));

        $class = Utils::getThemeClass();

        if ($placement === 'product-gallery-inline') {
            $class .= ' position_' . $meta('viewer_position');
        }

        $finalData['position'] = $meta('viewer_position');
        $finalData['is_not_compatible'] = !Utils::isCompatibleTheme();
        $finalData['placement'] = $placement;
        $finalData['show_model_instead_thumbnail'] = $meta('show_model_instead_thumbnail', false, true);

        /** @var array<string, mixed> $finalData */
        $finalData = apply_filters('bp3d_woocommerce_model_attribute', $finalData);

        $active_class = $meta('show_model_instead_thumbnail', false, true) ? 'active' : '';

        ob_start(); ?>
        <div class="modelViewerBlock wooCustomSelector product_<?php echo esc_attr($class); ?> <?php echo esc_attr($active_class); ?>"
            data-attributes='<?php echo esc_attr(wp_json_encode($finalData)); ?>'></div>
        <?php

        wp_enqueue_script('bp3d-public');
        wp_enqueue_style('bp3d-frontend');
        // Galleries and sliders set up as the page loads, so the viewer mounts with them.
        \BP3D\Base\EnqueueAssets::keepViewerScripts();

        if (($finalData['currentViewer'] ?? '') === 'O3DViewer') {
            wp_enqueue_script('bp3d-lib-o3dviewer');
        } elseif (self::moduleTooLate()) {
            if (!wp_script_is('bp3d-lib-model-viewer', 'registered')) {
                wp_register_script('bp3d-lib-model-viewer', BP3D_DIR . 'public/js/model-viewer.latest.min.js', [], BP3D_VERSION, true);
            }
            wp_enqueue_script('bp3d-lib-model-viewer');
        } else {
            wp_enqueue_script_module('bp3d-lib-model-viewer');
            do_action('bp3d_script_module_enqueued');
        }

        $content = ob_get_clean() ?: '';

        if ($return) {
            return $content;
        }

        echo wp_kses_post($content);
        return '';
    }

    /**
     * Before WordPress 6.9 a block theme prints script modules in wp_head only, so the footer viewer
     * loads model-viewer through the classic handle (EnqueueAssets::addModuleTypeAttribute() makes it a module tag).
     */
    private static function moduleTooLate(): bool
    {
        return did_action('wp_head')
            && function_exists('wp_is_block_theme') && wp_is_block_theme()
            && version_compare(get_bloginfo('version'), '6.9', '<');
    }

}



