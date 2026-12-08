<?php

namespace BP3D\Integrations\Dokan;

use BP3D\Base\Marketplace;
use BP3D\Base\VendorUploadGuard;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Who may author vendor 3D data, which fields, and the limits.
 *
 * Every enabled vendor may edit every field within the built-in safety limits.
 */
class VendorPolicy
{
    public const FIELDS = ['model', 'poster', 'usdz', 'ar', 'position', 'background'];

    public const POSITIONS = ['none', 'top', 'bottom', 'replace', 'merge_with_first_image'];

    public const POSTER_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    /**
     * @return array<string, mixed>
     */
    protected function settings(): array
    {
        return Marketplace::settings();
    }

    public function isEnabled(): bool
    {
        return ($this->settings()['enabled'] ?? '') === '1';
    }

    public function mayAuthor(int $vendor_id): bool
    {
        if (!$this->isEnabled() || $vendor_id <= 0) {
            return false;
        }

        if (user_can($vendor_id, 'manage_woocommerce')) {
            return true;
        }

        if (function_exists('dokan_is_seller_enabled') && !dokan_is_seller_enabled($vendor_id)) {
            return false;
        }

        return true;
    }

    public function currentVendorId(): int
    {
        return function_exists('dokan_get_current_user_id') ? (int) dokan_get_current_user_id() : (int) get_current_user_id();
    }

    public function currentUserMayAuthor(): bool
    {
        if (!is_user_logged_in()) {
            return false;
        }

        if (!Marketplace::isMarketplaceVendor() && !current_user_can('manage_woocommerce')) {
            return false;
        }

        $cap = function_exists('dokan_get_current_user_id') ? 'dokan_edit_product' : 'edit_products';
        if (!current_user_can($cap)) {
            return false;
        }

        return $this->mayAuthor($this->currentVendorId());
    }

    /**
     * @return string[]
     */
    public function allowedFields(): array
    {
        return self::FIELDS;
    }

    /**
     * @return string[]
     */
    public function positions(): array
    {
        return self::POSITIONS;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function positionOptions(): array
    {
        $labels = [
            'none' => __('None', '3d-viewer'),
            'top' => __('Top of the product image', '3d-viewer'),
            'bottom' => __('Bottom of the product image', '3d-viewer'),
            'replace' => __('Replace the product image with 3D', '3d-viewer'),
            'merge_with_first_image' => __('Show 3D on the first gallery image', '3d-viewer'),
        ];

        $options = [];
        foreach ($this->positions() as $value) {
            $options[] = ['value' => $value, 'label' => $labels[$value] ?? $value];
        }

        return $options;
    }

    public function defaultPosition(): string
    {
        return 'top';
    }

    public function maxBytes(): int
    {
        return VendorUploadGuard::maxBytes();
    }

    public function maxMegabytes(): string
    {
        $mb = $this->maxBytes() / 1048576;
        $decimals = floor($mb) == $mb ? 0 : 1;

        return function_exists('number_format_i18n') ? number_format_i18n($mb, $decimals) : number_format($mb, $decimals);
    }

    /**
     * @return array<string, mixed>
     */
    public function clientConfig(): array
    {
        return [
            'maxBytes' => $this->maxBytes(),
            'extensions' => [
                'model' => ['glb'],
                'usdz' => ['usdz'],
                'poster' => self::POSTER_EXTENSIONS,
            ],
            'allowedFields' => $this->allowedFields(),
            'positions' => $this->positionOptions(),
            'defaultPosition' => $this->defaultPosition(),
        ];
    }
}
