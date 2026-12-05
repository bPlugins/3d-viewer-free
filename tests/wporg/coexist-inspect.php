<?php
// Runs in a fresh request (plugins loaded from active_plugins) and records what free registered.
require '/wordpress/wp-load.php';
do_action('init');
$state = [
    'label' => getenv('COEXIST_LABEL') ?: (defined('COEXIST_LABEL') ? COEXIST_LABEL : ''),
    'active' => array_values((array) get_option('active_plugins')),
    'stub_loaded' => defined('BP3D_CI_PREMIUM_STUB'),
    'free_booted' => defined('BP3D_VERSION') || function_exists('bp3d_fs') || class_exists('BP3D\\Init', false),
    'shortcode' => shortcode_exists('3d_viewer'),
    'block' => WP_Block_Type_Registry::get_instance()->is_registered('b3dviewer/modelviewer'),
    'cpt' => post_type_exists('bp3d-model-viewer'),
];
file_put_contents('/ci-out/state-' . $state['label'] . '.json', wp_json_encode($state, JSON_PRETTY_PRINT));
