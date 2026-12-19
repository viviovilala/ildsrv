<?php

// Entry point is environment-aware. Defaults are SAFE FOR PRODUCTION:
// debug off / prod env unless the operator explicitly exports
// YII_DEBUG=true / YII_ENV=dev in the container environment (development
// Compose overrides). This prevents a rebuilt image from silently turning
// on the Yii debug toolbar and verbose error pages in production.
$yiiDebug = getenv('YII_DEBUG');
defined('YII_DEBUG') or define('YII_DEBUG', in_array(strtolower((string) $yiiDebug), ['1', 'true', 'yes', 'on'], true));

$yiiEnv = getenv('YII_ENV') ?: 'prod';
defined('YII_ENV') or define('YII_ENV', $yiiEnv);

require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/../../vendor/yiisoft/yii2/Yii.php';

require __DIR__ . '/../../common/config/bootstrap.php';
require __DIR__ . '/../config/bootstrap.php';

$config = yii\helpers\ArrayHelper::merge(
    require __DIR__ . '/../../common/config/main.php',
    require __DIR__ . '/../../common/config/main-local.php',
    require __DIR__ . '/../config/main.php',
    require __DIR__ . '/../config/main-local.php'
);

(new yii\web\Application($config))->run();
