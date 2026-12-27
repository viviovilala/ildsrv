<?php
defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', 'test');
defined('YII_APP_BASE_PATH') or define('YII_APP_BASE_PATH', __DIR__ . '/../../..');

// frontend/config/bootstrap.php is an empty placeholder; load the framework and the
// common bootstrap so the aliases (@common, @frontend, ...) exist before tests run.
require_once __DIR__ . '/../../../vendor/autoload.php';
require_once __DIR__ . '/../../../vendor/yiisoft/yii2/Yii.php';
require __DIR__ . '/../../../common/config/bootstrap.php';

\Codeception\Util\Fixtures::add('config', require __DIR__ . '/../../config/test-local.php');
