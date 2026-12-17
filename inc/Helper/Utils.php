<?php



namespace BP3D\Helper;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * General utility functions for the 3D Viewer plugin.
 *
 * Provides helper methods for post meta access, settings retrieval,
 * color conversion, theme compatibility, and CSS class generation.
 */
class Utils
{
    /**
     * Stored option overlaid with only the declared field values, so keys another
     * screen owns (e.g. Pro settings) survive a CSF/bfields save.
     *
     * @param  array<string, mixed> $data      Declared fields from the form
     * @param  object|null          $instance  CSF options instance
     * @return array<string, mixed>
     */
    public static function overlayDeclared(string $option, array $data, $instance): array
    {
        $stored = get_option($option, []);
        if (!is_array($stored) || empty($stored)) {
            return $data;
        }

        $declared = [];
        foreach ((is_object($instance) && !empty($instance->pre_fields)) ? $instance->pre_fields : [] as $field) {
            if (!empty($field['id'])) {
                $declared[] = $field['id'];
            }
        }
        if (!$declared) {
            $declared = array_keys($data);
        }

        foreach ($declared as $key) {
            if (array_key_exists($key, $data)) {
                $stored[$key] = $data[$key];
            }
        }

        return $stored;
    }

    /**
     * Every 3D/HDR file format the plugin knows how to register for upload.
     *
     * Single source of truth for the upload_mimes filter, the settings
     * checkbox list and the "format is disabled" editor notices.
     *
     * @var array<string, string>
     */
    public const SUPPORTED_MIME_TYPES = [
        'glb' => 'model/gltf-binary',
        'gltf' => 'model/gltf-binary',
        'obj' => 'model/obj',
        '3ds' => 'application/x-3ds',
        'step' => 'application/step',
        'stl' => 'application/vnd.ms-pki.stl',
        'fbx' => 'application/octet-stream',
        '3dml' => 'text/vnd.in3d.3dml',
        'dae' => 'application/collada+xml',
        'wrl' => 'model/vrml',
        '3mf' => 'application/vnd.ms-3mfdocument',
        'mtl' => 'model/mtl',
        'hdr' => 'image/vnd.radiance',
        'usdz' => 'model/vnd.pixar.usd',
        // Advanced viewer formats, plus a .gltf's external buffer (.bin); same mimes as Pro.
        'bin' => 'application/octet-stream',
        'ply' => 'application/octet-stream',
        'off' => 'application/octet-stream',
        '3dm' => 'application/octet-stream',
        'amf' => 'application/octet-stream',
        'ifc' => 'application/octet-stream',
        'brep' => 'application/octet-stream',
        'brp' => 'application/octet-stream',
        'iges' => 'model/iges',
        'igs' => 'model/iges',
        'fcstd' => 'application/octet-stream',
        'bim' => 'application/octet-stream',
    ];

    /** Ticked when nothing is saved yet (as in Pro); later formats start unticked, so don't extend this list. */
    public const DEFAULT_MIME_TYPES = ['glb', 'gltf', 'obj', '3ds', 'step', 'stl', 'fbx', '3dml', 'dae', 'wrl', '3mf', 'mtl', 'hdr', 'usdz'];

    /** Not model files: an environment image and an OBJ material. */
    private const NON_MODEL_EXTENSIONS = ['hdr', 'mtl'];

    /**
     * Media-library `type` filter for model pickers; mirrors src/utils/modelMediaTypes.ts.
     * `model` covers model/*; subtypes are listed too because Codestar checks the pick against type or subtype.
     *
     * @return string[]
     */
    public static function modelLibraryTypes(): array
    {
        $types = ['model'];
        foreach (self::SUPPORTED_MIME_TYPES as $ext => $mime) {
            if (in_array($ext, self::NON_MODEL_EXTENSIONS, true) || 0 === strpos($mime, 'model/')) {
                continue;
            }
            $types[] = $mime;
            $types[] = substr($mime, strpos($mime, '/') + 1);
        }

        return array_values(array_unique($types));
    }

    /** @return string[] Extensions a model picker's uploader accepts. */
    public static function modelExtensions(): array
    {
        return array_values(array_diff(array_keys(self::SUPPORTED_MIME_TYPES), self::NON_MODEL_EXTENSIONS));
    }

    /**
     * Get the WooCommerce product gallery CSS selector for a given theme.
     *
     * @param  string $theme  Theme name
     * @return string CSS selector
     */
    public static function getCustomSelector(string $theme): string
    {
        $theme = str_replace(' Child', '', $theme);

        $selectors = [
            'Woostify' => '.product-gallery',
        ];

        return $selectors[$theme] ?? '.woocommerce-product-gallery';
    }

    /**
     * Convert a theme name to a CSS-safe class string.
     *
     * @param  string|null $string  Theme name (defaults to current theme)
     * @return string Lowercase, underscored class name
     */
    public static function getThemeClass($string = null)
    {
        if ($string === null) {
            $string = wp_get_theme()->name;
        }

        return strtolower(str_replace(' ', '_', $string));
    }

    /**
     * Get a list of themes known to be incompatible with the plugin.
     *
     * @return array<int, string>
     */
    public static function getNotCompatibleThemes(): array
    {
        $settings = get_option('_bp3d_settings_');
        $is_not_compatible = $settings['is_not_compatible'] ?? false;

        $themes = [
            'Twenty Twenty-Four',
            'Twenty Twenty Three',
            'Woostify',
            'Raft',
            'eStore',
            'Customify',
            'B Technologies',
            // Custom single-product template without Woo's gallery hooks.
            'Shop Zen',
        ];

        if ($is_not_compatible) {
            return wp_parse_args([wp_get_theme()->name], $themes);
        }

        return $themes;
    }

    /**
     * Check if the current theme is compatible with the plugin.
     */
    public static function isCompatibleTheme(): bool
    {
        if (
            in_array(wp_get_theme()->name, self::getNotCompatibleThemes(), true)
            || (function_exists('wp_is_block_theme') && wp_is_block_theme())
        ) {
            return false;
        }

        return true;
    }

    /**
     * Get a callable accessor for post meta values.
     *
     * Returns a closure that provides convenient access to meta fields
     * with support for default values, boolean casting, and nested keys.
     *
     * @param  int    $id   Post ID
     * @param  string $key  Meta key
     * @return \Closure(string, mixed=, bool=, string|null=): mixed
     */
    public static function getPostMeta($id, $key)
    {
        $meta = get_post_meta($id, $key, true);

        return self::return_function($meta);
    }

    /**
     * Create a closure accessor for an associative array.
     *
     * @param  mixed $meta  The data array (or other value)
     * @return \Closure(string, mixed=, bool=, string|null=): mixed
     */
    public static function return_function($meta)
    {
        // Posts saved before any setting was written store a string here, and a
        // string offset beginning with a digit ('3d_exposure') warns and reads a
        // character instead of falling through to the default.
        $data = is_array($meta) ? $meta : [];

        return function ($key, $default = null, $is_boolean = false, $key2 = null) use ($meta, $data) {
            if ($key === 'all') {
                return $meta;
            }

            $value = $key2
                ? ($data[$key][$key2] ?? $default)
                : ($data[$key] ?? $default);

            if ($is_boolean) {
                return $value == '1';
            }

            return $value;
        };
    }

    /**
     * Get a callable accessor for a plugin option.
     *
     * @param  string     $key      Option key
     * @param  mixed|null $default  Default value
     * @return \Closure
     */
    public static function getSettings($key, $default = null)
    {
        $settings = get_option($key, $default);

        return self::return_function($settings);
    }

    /**
     * Every file extension the plugin can register for upload.
     *
     * @return array<int, string>
     */
    public static function getSupportedMimeTypes(): array
    {
        return array_keys(self::SUPPORTED_MIME_TYPES);
    }

    /** @return array<int, string> The allowed list before the setting is saved. */
    public static function getDefaultMimeTypes(): array
    {
        return self::DEFAULT_MIME_TYPES;
    }

    /**
     * Get the list of 3D file extensions allowed for upload.
     *
     * The default formats are enabled until the setting is saved. After
     * that the stored list is respected verbatim, so a site that enabled
     * only GLB/GLTF keeps that choice, and an empty list disables every format.
     *
     * @return array<int, string>
     */
    public static function getAllowedMimeTypes(): array
    {
        $settings = get_option('_bp3d_settings_', []);

        if (!is_array($settings) || !isset($settings['allowed_mime_types'])) {
            return self::getDefaultMimeTypes();
        }

        $allowed = $settings['allowed_mime_types'];

        return is_array($allowed) ? $allowed : [];
    }

    /** Escapes a translated admin notice: only <strong> and links survive. */
    public static function noticeHtml(string $html, bool $new_tab = true): string
    {
        $html = wp_kses($html, [
            'strong' => [],
            'a' => ['href' => true, 'target' => true, 'rel' => true],
        ]);

        // Same-tab links keep the shared translations: only the printed attribute goes.
        return $new_tab ? $html : str_replace(' target="_blank"', '', $html);
    }

    /** The formats note under a model picker once any default format is switched off; '' otherwise. */
    public static function enabledFormatsNote(bool $new_tab = true): string
    {
        $allowed = self::getAllowedMimeTypes();
        $enabled = array_values(array_intersect(self::getSupportedMimeTypes(), $allowed));
        if (!array_diff(self::getDefaultMimeTypes(), $allowed)) {
            return '';
        }

        return self::noticeHtml(sprintf(
            /* translators: 1: comma-separated file extensions, 2: URL to the settings page. */
            __('Enabled for upload: %1$s. You can change this in the <a href="%2$s" target="_blank">3D Viewer Settings</a>.', '3d-viewer'),
            esc_html(strtoupper(implode(', ', $enabled))),
            esc_url(admin_url('edit.php?post_type=bp3d-model-viewer&page=3dviewer-settings'))
        ), $new_tab);
    }

    /** Meshopt decoder script for model-viewer, or '' when it is off (`bp3d_meshopt_decoder_url`) or missing. */
    public static function meshoptDecoderUrl(): string
    {
        $url = is_readable(BP3D_PATH . 'public/js/meshopt_decoder.js')
            ? BP3D_DIR . 'public/js/meshopt_decoder.js?ver=' . BP3D_VERSION
            : '';

        return (string) apply_filters('bp3d_meshopt_decoder_url', $url);
    }

    /**
     * Collapse the preset + custom-URL pair used by the Elementor widget and
     * the shortcode generator onto the single value the block stores: '' for
     * neutral, the 'legacy' keyword, or a URL.
     *
     * @param  string|null  $preset  'neutral' | 'legacy' | 'custom' | null when never saved
     * @param  mixed        $url     Custom image URL
     * @return string
     */
    public static function resolveEnvironmentImage($preset, $url): string
    {
        $url = is_string($url) ? $url : '';

        if ($preset === 'legacy') {
            return 'legacy';
        }
        if ($preset === 'custom') {
            return $url;
        }
        // Saved before the preset existed: a URL on its own still wins.
        if ($preset === null || $preset === '') {
            return $url;
        }

        return '';
    }

    /**
     * The viewer's model URL: a pasted URL is saved in bp_3d_src_link with bp_3d_src_type 'link';
     * rows without a type are uploads. Always a string, so esc_url() never gets an array.
     */
    public static function viewerModelSrc(\Closure $meta): string
    {
        $cycle = self::firstCycleModel($meta);
        if ($cycle) {
            return $cycle['model_link'];
        }

        $upload = $meta('bp_3d_src', '', false, 'url');
        $upload = is_string($upload) ? $upload : '';
        if (($meta('bp_3d_src_type') ?: 'upload') === 'upload') {
            return $upload;
        }

        $link = $meta('bp_3d_src_link', '');

        return self::isWebUrl($link) ? $link : $upload;
    }

    /** A saved multi-model (Cycle) viewer renders its first model, so older data keeps showing. */
    public static function firstCycleModel(\Closure $meta): array
    {
        $models = $meta('bp_3d_model_type', 'msimple') !== 'msimple' ? $meta('bp_3d_models', []) : [];
        $first = is_array($models) ? reset($models) : false;

        return is_array($first) && self::isWebUrl($first['model_link'] ?? null) ? $first : [];
    }

    /** Only web URLs load; a cloud-storage path such as "dropbox:/model.glb" is skipped. */
    private static function isWebUrl($url): bool
    {
        return is_string($url) && preg_match('#^(https?:)?//|^/#i', trim($url)) === 1;
    }

    /** A http(s) or site-relative media URL, else ''. model-viewer opens `ios-src` as a link on iOS, so other schemes must never reach it. */
    /**
     * Viewer attributes with `styles` and `uniqueId` made safe for the inline CSS the front end builds from them.
     * A style value that could break out of its declaration is dropped; normal colours and sizes pass unchanged.
     *
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    public static function safeStyleAttributes(array $attributes): array
    {
        if (isset($attributes['uniqueId']) && is_string($attributes['uniqueId'])) {
            $attributes['uniqueId'] = preg_replace('/[^A-Za-z0-9_-]/', '', $attributes['uniqueId']);
        }
        if (isset($attributes['styles']) && is_array($attributes['styles'])) {
            $attributes['styles'] = self::safeStyles($attributes['styles']);
        }

        return $attributes;
    }

    /**
     * @param array<mixed> $styles
     * @return array<mixed>
     */
    private static function safeStyles(array $styles): array
    {
        foreach ($styles as $key => $value) {
            if (is_array($value)) {
                $styles[$key] = self::safeStyles($value);
            } elseif ('bgImage' === $key) {
                $styles[$key] = is_string($value) ? esc_url_raw($value, ['http', 'https']) : '';
            } elseif (is_string($value) && preg_match('#[^a-zA-Z0-9\#%.,()\s+\-/]|/\*|url\s*\(|expression\s*\(|image(-set)?\s*\(#i', $value)) {
                $styles[$key] = '';
            }
        }

        return $styles;
    }

    /**
     * CSS custom properties that hold a viewer's height until its script mounts it, so nothing below it moves
     * (style.scss reads them). Plain lengths only; anything else reserves nothing, as before.
     *
     * @param mixed $height A size string or a per-device array (desktop, tablet, mobile).
     */
    public static function reservedHeightStyle($height): string
    {
        $style = '';
        foreach (['desktop' => '--bp3d-h', 'tablet' => '--bp3d-h-tablet', 'mobile' => '--bp3d-h-mobile'] as $device => $property) {
            // As Style.tsx: an empty device falls back to desktop.
            $value = is_array($height) ? (($height[$device] ?? '') ?: ($height['desktop'] ?? '')) : $height;
            $value = is_scalar($value) ? trim((string) $value) : '';
            if (preg_match('/^\d{1,4}(\.\d{1,2})?(px|pt|em|rem|vh|svh|dvh)$/', $value)) {
                $style .= $property . ':' . $value . ';';
            } elseif ($value !== '') {
                // A height that can't be reserved (e.g. 50%) reserves nothing, not the CSS fallback to another device's height.
                $style .= $property . ':0px;';
            }
        }

        return $style;
    }

    public static function safeMediaUrl($url): string
    {
        $url = is_string($url) ? trim($url) : '';
        if ($url === '') {
            return '';
        }

        // Scheme as a browser would parse it (control characters and whitespace dropped). No scheme is a relative path: keep it as typed.
        $probe = preg_replace('/[\x00-\x20\x7f]+/', '', $url);
        if (!preg_match('#^[a-z][a-z0-9+.\-]*:#i', $probe)) {
            return $url;
        }

        return preg_match('#^https?:#i', $probe) ? esc_url_raw($url, ['http', 'https']) : '';
    }

    /** The viewer's poster URL; a Cycle viewer uses its first model's, else the viewer's own. */
    public static function viewerPoster(\Closure $meta): string
    {
        $cycle = self::firstCycleModel($meta);
        $poster = $cycle['poster_src'] ?? '';
        if (!is_string($poster) || trim($poster) === '') {
            $poster = $meta('bp_3d_poster', '', false, 'url');
        }

        return is_string($poster) ? $poster : '';
    }

    /**
     * Build the full viewer attributes array from a meta accessor.
     *
     * Shared between the frontend renderer (shortcode/block) and the
     * editor preview so both stay in sync.
     *
     * @param  \Closure    $meta  Meta accessor closure (see getPostMeta)
     * @param  string|int  $id    Post ID
     * @return array<string, mixed>
     */
    public static function buildViewerAttributes(\Closure $meta, $id): array
    {
        $modelUrl = self::viewerModelSrc($meta);

        return self::safeStyleAttributes([
            'model' => [
                'modelUrl' => $modelUrl,
                'poster' => self::viewerPoster($meta),
                'skyboxImage' => $meta('bp_3d_skybox_image'),
                'arEnabled' => $meta('bp_3d_enable_ar', '0', true),
                'arMode' => $meta('ar_mode', 'webxr scene-viewer quick-look'),
                'arPlacement' => $meta('ar_placement', 'floor'),
                'modelISOSrc' => self::safeMediaUrl($meta('model_iso_src')),
            ],
            'align' => $meta('bp_3d_align', 'center'),
            'uniqueId' => 'model' . $id,
            'currentViewer' => $meta('currentViewer', 'modelViewer'),
            'O3DVSettings' => [
                'isFullscreen' => $meta('bp_3d_fullscreen', '1', true),
                'camera' => null,
                'mouseControl' => $meta('bp_camera_control', '1', true),
                'zoom' => $meta('bp_3d_zooming', '1', true),
            ],
            'lazyLoad' => $meta('bp_3d_loading', 'lazy') === 'lazy',
            'loading' => $meta('bp_3d_loading'),
            'zoom' => $meta('bp_3d_zooming', '1', true),
            'preload' => 'auto',
            'mouseControl' => $meta('bp_camera_control', '1', true),
            'fullscreen' => $meta('bp_3d_fullscreen', '1', true),
            'zoomInOutBtn' => $meta('bp_3d_zoom_in_out_btn', '0', true),
            'cameraBtn' => $meta('bp_3d_camera_btn', '0', true),
            'downloadBtn' => $meta('bp_3d_download_btn', '0', true),
            'loadingPercentage' => $meta('bp_model_progress_percent', '0', true),
            'progressBar' => $meta('bp_3d_progressbar', '1', true),
            'environmentImage' => self::resolveEnvironmentImage($meta('bp_3d_environment_image_preset'), $meta('bp_3d_environment_image')),
            'exposure' => $meta('3d_exposure', '1'),
            'shadow' => (float) $meta('3d_shadow_intensity', '1', false),
            'woo' => false,
            'placement' => 'shortcode',
            'styles' => [
                'width' => $meta('bp_3d_width', '100', false, 'width') . $meta('bp_3d_width', '%', false, 'unit'),
                'height' => $meta('bp_3d_height', '100', false, 'height') . $meta('bp_3d_height', '%', false, 'unit'),
                'bgColor' => $meta('bp_model_bg'),
            ],
        ]);
    }
}
