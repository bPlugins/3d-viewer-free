<?php
// Behaviour test for BP3D\Integrations\Dokan\VendorModel, run by bin/source-check.sh (no WordPress needed).
// Free must not let data only Pro writes switch the vendor form off or block a removal (Guideline 5).
// Usage: php tests/php/dokan-vendor-model.php <plugin-dir>. Prints one line per failure; exit 1 on any.

namespace BP3D\Base {
    final class Marketplace
    {
        public static function isOn($value) { return in_array($value, ['1', 1, true, 'true', 'yes', 'on'], true); }
    }
}

namespace {
    define('ABSPATH', '/nonexistent/');
    class WP_Error
    {
        public function __construct($code = '', $message = '') {}
    }
    function __($text, $domain = null) { return $text; }

    $root = rtrim(isset($argv[1]) ? $argv[1] : '.', '/');
    require $root . '/inc/Integrations/Dokan/VendorModel.php';

    $model = 'BP3D\Integrations\Dokan\VendorModel';
    $fail = [];
    $row = ['model_src' => 'https://a.test/a.glb', 'poster_src' => '', 'enable_ar' => '', 'model_iso_src' => ''];
    $ctx = ['positions' => ['top'], 'default_position' => 'top'];
    $set = ['model' => ['op' => 'set', 'url' => 'https://a.test/b.glb']];
    $remove = ['model' => ['op' => 'remove', 'url' => '']];

    // Saved data the vendor form must still edit.
    $editable = [
        'several rows' => ['bp3d_models' => [$row, $row]],
        'per-variation row' => ['bp3d_models' => [$row + ['attribute_pa_color' => 'red']]],
        'legacy variant' => ['bp3d_models' => [$row + ['product_variant' => '12']]],
        'template' => ['bp3d_models' => [$row], 'bp_model_template' => 'studio'],
    ];
    foreach ($editable as $label => $data) {
        $code = $model::editConflict($data);
        if ($code !== null) {
            $fail[] = "editConflict() returns '$code' for a product with a $label";
        }
    }

    // States free itself produces still keep the form off.
    $conflicts = [
        'malformed' => ['bp3d_models' => [1 => $row, 2 => $row]],
        'o3d' => ['bp3d_models' => [$row], 'currentViewer' => 'O3DViewer'],
        'flat_mismatch' => ['bp3d_models' => [$row], 'bp3d_model_src' => 'https://a.test/other.glb'],
    ];
    foreach ($conflicts as $expected => $data) {
        $code = $model::editConflict($data);
        if ($code !== $expected) {
            $fail[] = "editConflict() returns '" . var_export($code, true) . "' instead of '$expected'";
        }
    }

    // A new model only touches row 0's own field.
    $stored = ['bp3d_models' => [$row + ['attribute_pa_color' => 'red'], $row], 'bp_model_template' => 'studio'];
    $out = $model::merge($stored, $set, $ctx)['value'];
    if (($out['bp3d_models'][0]['model_src'] ?? '') !== 'https://a.test/b.glb') {
        $fail[] = 'merge() did not write the new model to row 0';
    }
    if (($out['bp3d_models'][0]['attribute_pa_color'] ?? '') !== 'red' || ($out['bp3d_models'][1] ?? null) !== $row || ($out['bp_model_template'] ?? '') !== 'studio') {
        $fail[] = 'merge() changed rows or keys the vendor form does not edit';
    }

    // Removing the model never refuses; other rows and keys stay.
    $out = $model::merge($stored, $remove, $ctx);
    if (!is_array($out) || !isset($out['value'])) {
        $fail[] = 'merge() refuses to remove a model when row 0 has other settings';
    } else {
        $rows = $out['value']['bp3d_models'] ?? [];
        if (($rows[0]['model_src'] ?? 'x') !== '' || ($rows[0]['attribute_pa_color'] ?? '') !== 'red' || ($rows[1] ?? null) !== $row) {
            $fail[] = 'merge() removal did not clear only row 0\'s own fields';
        }
    }

    // A plain single row is removed as before.
    $out = $model::merge(['bp3d_models' => [$row]], $remove, $ctx);
    if (($out['value']['bp3d_models'] ?? null) !== []) {
        $fail[] = 'merge() no longer empties a plain single row on removal (old behaviour)';
    }

    foreach ($fail as $line) {
        echo $line, "\n";
    }
    exit($fail ? 1 : 0);
}
