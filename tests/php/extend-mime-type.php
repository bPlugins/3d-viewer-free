<?php
// Behaviour test for the upload markup check in BP3D\Base\ExtendMimeType, run by bin/source-check.sh (no WordPress needed).
// Usage: php tests/php/extend-mime-type.php <plugin-dir>. Prints one line per failure; exit 1 on any.

define('ABSPATH', '/nonexistent/');

$root = rtrim(isset($argv[1]) ? $argv[1] : '.', '/');
require $root . '/inc/Helper/Utils.php';
require $root . '/inc/Base/ExtendMimeType.php';

$method = new ReflectionMethod('BP3D\Base\ExtendMimeType', 'isMarkup');
$method->setAccessible(true);

$script = '<script>alert(1)</script>';
$filler = str_repeat("v 0.0 0.0 0.0\n", 400);
$dae = '<?xml version="1.0"?><COLLADA xmlns="http://www.collada.org/2005/11/COLLADASchema" version="1.4.1"><asset/></COLLADA>';

// [name, extension, content, refused?]
$cases = [
    ['form feed before a tag', 'obj', "\x0C<p>" . $filler . $script, true],
    ['padding before a tag', 'obj', str_repeat(' ', 1100) . '<p>' . $filler . $script, true],
    ['tag first, script past the head', 'mtl', '<b>' . $filler . $script, true],
    ['comment first', 'gltf', '<!-- x -->' . $filler . '<frameset><frame src="javascript:alert(1)"></frameset>', true],
    ['script in the head', 'fbx', "; FBX\n" . $script, true],
    ['HTML named .dae', 'dae', "\x0C<html><body>" . $script . '</body></html>', true],
    ['XHTML script in a DAE', 'dae', '<?xml version="1.0"?><COLLADA><x:script xmlns:x="http://www.w3.org/1999/xhtml">alert(1)</x:script></COLLADA>', true],
    ['OBJ', 'obj', "# Blender\n" . $filler, false],
    ['glTF', 'gltf', '{"asset":{"version":"2.0"},"note":"a < b"}', false],
    ['GLB', 'glb', "glTF\x02\x00\x00\x00" . random_bytes(64), false],
    ['binary buffer opening with <', 'bin', '<' . "\x00\x01\x02\x03" . str_repeat("\x7f\x00", 600), false],
    ['STEP', 'step', "ISO-10303-21;\nHEADER;\n", false],
    ['COLLADA', 'dae', $dae, false],
    ['COLLADA after a comment', 'dae', "<!-- exported -->\n" . substr($dae, 21), false],
];

$fail = [];
$tmp = tempnam(sys_get_temp_dir(), 'bp3d');
foreach ($cases as $case) {
    list($name, $ext, $content, $refused) = $case;
    file_put_contents($tmp, $content);
    if ($method->invoke(null, $tmp, null, $ext) !== $refused) {
        $fail[] = 'isMarkup(): ' . $name . ' (.' . $ext . ') should be ' . ($refused ? 'refused' : 'accepted');
    }
}
unlink($tmp);

foreach ($fail as $line) {
    echo $line, "\n";
}
exit($fail ? 1 : 0);
