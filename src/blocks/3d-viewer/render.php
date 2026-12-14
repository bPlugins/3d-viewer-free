<?php
if (!defined('ABSPATH')) {
    exit;
}

$bp3d_id = wp_unique_id('bp3d-viewer-');

if ($attributes['currentViewer'] == 'modelViewer') {
    wp_enqueue_script_module('bp3d-lib-model-viewer');
    do_action('bp3d_script_module_enqueued');
} else if ($attributes['currentViewer'] == 'O3DViewer') {
    wp_enqueue_script('bp3d-lib-o3dviewer');
}

$bp3d_attributes = \BP3D\Helper\Utils::safeStyleAttributes((array) apply_filters('bp3d_gutenberg_model_attribute', $attributes));

if (isset($bp3d_attributes['model']['modelISOSrc'])) {
    $bp3d_attributes['model']['modelISOSrc'] = \BP3D\Helper\Utils::safeMediaUrl($bp3d_attributes['model']['modelISOSrc']);
}

if (!isset($bp3d_attributes['loading'])) {
    $bp3d_attributes['loading'] = !empty($bp3d_attributes['lazyLoad']) ? 'lazy' : 'eager';
}

$bp3d_class = trim('wp-block-b3dviewer-modelviewer ' . ($attributes['className'] ?? ''));
$bp3d_reserve = \BP3D\Helper\Utils::reservedHeightStyle($bp3d_attributes['styles']['height'] ?? '');

?>

<div id="<?php echo esc_attr($bp3d_id) ?>" data-attributes="<?php echo esc_attr(wp_json_encode($bp3d_attributes)) ?>"
    class="<?php echo esc_attr($bp3d_class) ?>"<?php if ($bp3d_reserve !== '') : ?> style="<?php echo esc_attr($bp3d_reserve) ?>"<?php endif; ?>>
    <div class="bp3d_backup_view" style="display: none;height:350px;">
        <model-viewer camera-controls src="<?php echo esc_url($bp3d_attributes['model']['modelUrl'] ?? '') ?>"
            style="height: 350px;"></model-viewer>
    </div>
</div>