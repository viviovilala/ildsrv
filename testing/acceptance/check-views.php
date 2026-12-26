#!/usr/bin/env php
<?php
// Maps each backend controller id to the view directory Yii will actually look
// in (controller id is the lowercase, dashed form of the class name), then
// reports which controllers have no view directory at all.
$root = dirname(__DIR__, 2);
$controllers = glob($root . '/backend/controllers/*Controller.php') ?: [];
$missing = [];
$present = 0;
foreach ($controllers as $file) {
    $base = basename($file, 'Controller.php');
    if (str_ends_with($base, '-old')) {
        continue;
    }
    // CamelCase -> kebab-case (DokumenPembentukanPuu -> dokumen-pembentukan-puu)
    $id = strtolower(preg_replace('/(?<!^)([A-Z])/', '-$1', $base));
    $dir = $root . '/backend/views/' . $id;
    if (is_dir($dir)) {
        $present++;
    } else {
        $missing[] = $base . ' -> backend/views/' . $id;
    }
}
echo 'controllers with views: ' . $present . PHP_EOL;
echo 'controllers WITHOUT a view dir: ' . count($missing) . PHP_EOL;
foreach ($missing as $m) {
    echo '  ' . $m . PHP_EOL;
}
