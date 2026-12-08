<?php
// Behaviour test for BP3D\Base\VendorUploadGuard, run by bin/source-check.sh (no WordPress needed).
// Usage: php tests/php/vendor-upload-guard.php <plugin-dir>. Prints one line per failure; exit 1 on any.

namespace BP3D\Base {
    final class Marketplace
    {
        public static function moduleEnabled() { return true; }
        public static function isMarketplaceVendor($user = null) { return true; }
    }
}

namespace {
    define('ABSPATH', '/nonexistent/');
    function __($text, $domain = null) { return $text; }
    function wp_max_upload_size() { return 0; }

    $root = rtrim(isset($argv[1]) ? $argv[1] : '.', '/');
    require $root . '/inc/Helper/Utils.php';
    require $root . '/inc/Base/VendorUploadGuard.php';

    $guard = new BP3D\Base\VendorUploadGuard();
    $fail = [];

    // Every 3D type the plugin registers, .stp (STEP's second extension) included.
    $mimes = ['jpg|jpeg' => 'image/jpeg', 'stp' => 'model/step'];
    foreach (array_keys(BP3D\Helper\Utils::SUPPORTED_MIME_TYPES) as $ext) {
        $mimes[$ext] = 'application/octet-stream';
    }
    $kept = array_keys($guard->filterMimes($mimes, 1));
    sort($kept);
    if ($kept !== ['glb', 'jpg|jpeg', 'usdz']) {
        $fail[] = 'filterMimes() keeps ' . implode(', ', $kept) . ' for a vendor (expected glb, jpg|jpeg, usdz)';
    }

    $tmp = tempnam(sys_get_temp_dir(), 'bp3d');
    file_put_contents($tmp, 'ISO-10303-21;');
    foreach (['part.stp', 'part.STP', 'part.step', 'model.obj'] as $name) {
        $file = $guard->prefilter(['name' => $name, 'tmp_name' => $tmp, 'size' => 13, 'error' => 0]);
        if (empty($file['error'])) {
            $fail[] = "prefilter() lets a vendor upload $name";
        }
        if (!is_string($guard->filterUploadBits(['name' => $name, 'bits' => 'ISO-10303-21;']))) {
            $fail[] = "filterUploadBits() (XML-RPC) lets a vendor upload $name";
        }
    }
    unlink($tmp);

    foreach ($fail as $line) {
        echo $line, "\n";
    }
    exit($fail ? 1 : 0);
}
