#!/usr/bin/env php
<?php
// Maps each backend controller id to the view directory Yii will actually look
// in (controller id is the lowercase, dashed form of the class name), then
// reports which controllers have no view directory at all.
//
// A controller without a view directory is only a defect if it is supposed to
// render one. Controllers that extend the alias or retired base classes answer
// with a redirect or a 410 Gone and never render, so they are classified here
// instead of being reported as orphans. Anything else without a view directory
// is still a real failure, which is what makes this check worth running.
$root = dirname(__DIR__, 2);
$controllers = glob($root . '/backend/controllers/*Controller.php') ?: [];
$missing = [];
$present = 0;
$aliases = [];
$retired = [];
$unknown = [];

foreach ($controllers as $file) {
    $base = basename($file, 'Controller.php');
    if (str_ends_with($base, '-old')) {
        continue;
    }
    $id = strtolower(preg_replace('/(?<!^)([A-Z])/', '-$1', $base));
    $dir = $root . '/backend/views/' . $id;
    $source = (string) file_get_contents($file);
    if (is_dir($dir)) {
        $present++;
        continue;
    }
    if (preg_match('/extends\s+AliasController\b/', $source)) {
        $aliases[] = $id;
        continue;
    }
    if (preg_match('/extends\s+RetiredFeatureController\b/', $source)) {
        $retired[] = $id;
        continue;
    }
    $unknown[] = $base . ' -> backend/views/' . $id;
    $missing[] = $base . ' -> backend/views/' . $id;
}

echo 'controllers with views: ' . $present . PHP_EOL;
echo 'alias controllers (redirect, no view expected): ' . count($aliases) . PHP_EOL;
foreach ($aliases as $a) {
    echo '  ' . $a . PHP_EOL;
}
echo 'retired controllers (410 Gone, no view expected): ' . count($retired) . PHP_EOL;
foreach ($retired as $r) {
    echo '  ' . $r . PHP_EOL;
}
echo 'controllers WITHOUT a view dir and no declared replacement: ' . count($unknown) . PHP_EOL;
foreach ($unknown as $m) {
    echo '  ' . $m . PHP_EOL;
}

exit($unknown ? 1 : 0);
