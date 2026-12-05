<?php

namespace BP3D\Integrations\Dokan;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Owner screen "Marketplace (Dokan)" (option `bp3d_dokan_settings`).
 *
 * Registered whenever Dokan is active so the owner can switch vendor authoring on.
 * Saves overlay only the declared keys, so other keys in the option are kept.
 */
class Settings
{
    public const OPTION = 'bp3d_dokan_settings';

    protected Dokan $module;

    public function __construct(Dokan $module)
    {
        $this->module = $module;
    }

    public function register(): void
    {
        // bfields saves this page through POST /bfields/v1/options/bp3d_dokan_settings; init() checks the mode.
        if (!is_admin() && !(function_exists('bfields_is_rest_request') && bfields_is_rest_request(self::OPTION))) {
            return;
        }

        add_filter('csf_' . self::OPTION . '_save', [$this, 'preserve'], 10, 2);

        if (did_action('init')) {
            $this->init();
        } else {
            add_action('init', [$this, 'init'], 0);
        }
    }

    public function init(): void
    {
        // Read at init, not dokan_loaded, so a theme's bp3d_admin_ui filters count.
        if (!is_admin() && !\BP3D\Base\AdminUi::isBfieldsRestRequest(self::OPTION)) {
            return;
        }

        if (!class_exists('CSF') && !\BP3D\Helper\Registrar::modern(self::OPTION)) {
            return;
        }

        \BP3D\Helper\Registrar::createOptions(self::OPTION, [
            'menu_title' => __('Marketplace (Dokan)', '3d-viewer'),
            'menu_slug' => 'bp3d-dokan',
            'menu_type' => 'submenu',
            'menu_parent' => 'edit.php?post_type=bp3d-model-viewer',
            'menu_capability' => 'manage_options',
            'menu_position' => 91,
            'theme' => 'light',
            'framework_title' => __('3D Viewer for Dokan marketplaces', '3d-viewer'),
            'footer' => false,
            'show_reset_all' => false,
            'show_reset_section' => false,
            'show_search' => false,
            'show_bar_menu' => false,
            // Nothing is written until the owner saves; a missing option means off.
            'save_defaults' => false,
        ]);

        \BP3D\Helper\Registrar::createSection(self::OPTION, [
            'title' => __('Vendors', '3d-viewer'),
            'icon' => 'fas fa-store',
            'fields' => $this->fields(),
        ]);
    }

    /**
     * Stored option overlaid with the declared keys only.
     *
     * @param mixed $data
     * @param mixed $instance CSF options instance.
     * @return array<string, mixed>
     */
    public function preserve($data, $instance = null): array
    {
        if (!is_array($data)) {
            $data = [];
        }

        return \BP3D\Helper\Utils::overlayDeclared(self::OPTION, $data, $instance);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function fields(): array
    {
        $policy = $this->module->policy();
        $fields = $this->notices();

        $fields[] = [
            'id' => 'enabled',
            'type' => 'switcher',
            'title' => __('Allow vendors to add 3D models', '3d-viewer'),
            'icon' => 'cart',
            'desc' => __('Vendors can add a GLB model, a poster image, an optional USDZ file for iOS AR, a viewer position and a background color to their own products in the Dokan dashboard. Off by default.', '3d-viewer'),
            'text_on' => __('Yes', '3d-viewer'),
            'text_off' => __('No', '3d-viewer'),
            'default' => false,
        ];

        $limits = [
            __('GLB and USDZ files only.', '3d-viewer'),
            /* translators: %s: size in MB. */
            sprintf(__('Maximum file size: %s MB.', '3d-viewer'), $policy->maxMegabytes()),
            __('Vendors can only use files they uploaded themselves.', '3d-viewer'),
            __('One 3D model per product.', '3d-viewer'),
            __('Products using several models, the Advanced viewer, per-variation models or a preset are edited by the store owner, so the vendor form never overwrites those settings.', '3d-viewer'),
        ];

        $fields[] = [
            'type' => 'content',
            'title' => __('Safety limits', '3d-viewer'),
            'content' => $this->listHtml($limits),
        ];

        return $fields;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function notices(): array
    {
        $notices = [];

        $settings = get_option('_bp3d_settings_', []);
        if (is_array($settings) && array_key_exists('allowed_mime_types', $settings) && is_array($settings['allowed_mime_types'])) {
            $missing = array_values(array_diff(['glb', 'usdz'], $settings['allowed_mime_types']));
            if ($missing) {
                $notices[] = [
                    'type' => 'notice',
                    'style' => 'warning',
                    'content' => esc_html(sprintf(
                        /* translators: %s: file types, e.g. "GLB, USDZ". */
                        __('%s uploads are turned off in 3D Viewer Settings (Allowed Mime Types), so vendors cannot upload them.', '3d-viewer'),
                        strtoupper(implode(', ', $missing))
                    )),
                ];
            }
        }

        if (!ProductEditor::supported()) {
            $notices[] = [
                'type' => 'notice',
                'style' => 'warning',
                'content' => esc_html(sprintf(
                    /* translators: %s: Dokan version number. */
                    __('The 3D Model field needs Dokan %s or newer in the new product editor. Vendors can still use it in the classic editor.', '3d-viewer'),
                    ProductEditor::MIN_DOKAN
                )),
            ];
        }

        $stripped = get_transient(ProductEditor::STRIPPED_TRANSIENT);
        if ($stripped) {
            $notices[] = [
                'type' => 'notice',
                'style' => 'warning',
                'content' => esc_html__('Dokan did not show the 3D Model field in its new product editor recently. Vendors can still use the classic editor. Updating 3D Viewer and Dokan usually fixes this.', '3d-viewer'),
            ];
        }

        return $notices;
    }

    /**
     * @param string[] $items
     */
    private function listHtml(array $items): string
    {
        $html = '<ul style="list-style:disc;margin:0 0 0 18px;">';
        foreach ($items as $item) {
            $html .= '<li>' . esc_html($item) . '</li>';
        }

        return $html . '</ul>';
    }
}
