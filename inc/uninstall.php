<?php
/**
 * Uninstall cleanup, loaded from Freemius' `after_uninstall` action in 3d-viewer.php.
 * Never ship it as a root uninstall.php: WordPress would run that instead of Freemius' uninstall hook.
 */

if (!defined('ABSPATH')) {
    exit;
}

// Only during a Freemius uninstall; `return`, not `exit`, so the delete request still completes.
if (!defined('WP_FS__UNINSTALL_MODE')) {
    return;
}

// Premium shares this data, so keep it while premium is installed (any folder name), even inactive.
if (!function_exists('get_plugins')) {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
foreach (array_keys((array) get_plugins()) as $bp3d_plugin_file) {
    if (basename($bp3d_plugin_file) === '3d-viewer-premium.php') {
        return;
    }
}

// Bail early if the user hasn't opted in to data removal.
$bp3d_settings = get_option('_bp3d_settings_', []);
$bp3d_should_delete = isset($bp3d_settings['delete_data_on_uninstall']) && $bp3d_settings['delete_data_on_uninstall'] === '1';

if (!$bp3d_should_delete) {
    return;
}

// ── 1. Delete all 3D Viewer posts (and their meta / terms) ──────────
$bp3d_posts = get_posts([
    'post_type' => 'bp3d-model-viewer',
    'posts_per_page' => -1,
    'post_status' => 'any',
    'fields' => 'ids',
]);

foreach ($bp3d_posts as $bp3d_post_id) {
    wp_delete_post($bp3d_post_id, true);
}

// ── 2. Delete plugin options ─────────────────────────────────────────
$bp3d_option_keys = [
    '_bp3d_settings_',            // Main settings (CSF)
    'bp3d_setup_wizard_completed', // Setup wizard flag
    'bp3d_onboarding_completed',  // Guided setup run to the end
    'bp3d_onboarding_exited',     // Guided setup left before the last step
    'bp3d_onboarding_progress',   // Guided setup progress percentage
    'bp3d_onboarding_redirect',   // Guided setup one-time redirect flag
    'bp3d_onboarding_redirected', // Guided setup redirect already fired
    'bp3d_fs_activation_redirected', // Freemius opt-in redirect already fired (first activation only)
    'bp3d_imported',              // Import migration flag
    'bp3d_mime_defaults_widened', // One-time upload whitelist widening flag
    'bp3d_elementor_css_ver',     // One-time Elementor CSS regeneration flag
    'bp3d_dokan_settings',        // Dokan marketplace module settings
    'model_viewer_import_ver',    // Import version tracker (legacy name)
    'bp3d_model_viewer_import_ver', // Import version tracker
    'bp3d_import_offset',         // Import batch position
    'bp3d_admin_ui',              // New / classic interface choice
    'bp3d_admin_ui_fresh',        // Fresh install: no "new interface" notice
];

foreach ($bp3d_option_keys as $bp3d_key) {
    delete_option($bp3d_key);
}

// ── 2b. Per-user guided setup notice dismissals ──────────────────────
delete_metadata('user', 0, 'bp3d_dismissed_onboarding_notice', '', true);
delete_metadata('user', 0, 'bp3d_list_view', '', true);

// ── 2c. Product 3D settings (WooCommerce, FluentCart, Dokan) ─────────
foreach (['_bp3d_product_', '_bp3d_vendor_written', '_bp3d_vendor_published_once', '_bp3d_trusted_hash'] as $bp3d_meta_key) {
    delete_post_meta_by_key($bp3d_meta_key);
}

// ── 3. Clean up any CSF framework transients ─────────────────────────
delete_transient('csf_remote_stylesheets');
delete_transient('bp3d_dokan_field_stripped');

// Per-user "interface switched" transients (bp3d_ui_dropped_<user id>).
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on uninstall.
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like('_transient_bp3d_ui_dropped_') . '%', $wpdb->esc_like('_transient_timeout_bp3d_ui_dropped_') . '%'));
