<?php

use yii\helpers\ArrayHelper;

$config = ArrayHelper::merge(
    require dirname(__DIR__, 2) . '/common/config/main.php',
    require dirname(__DIR__, 2) . '/common/config/test.php',
    require dirname(__DIR__, 2) . '/frontend/config/main.php',
    require dirname(__DIR__, 2) . '/frontend/config/test.php',
    [
        // common/config/test.php sets the shared test basePath/id; restore the
        // frontend application identity so views resolve under frontend/views.
        'id' => 'app-frontend-tests',
        'basePath' => dirname(__DIR__, 2) . '/frontend',
        // These request counters perform their own DB setup on app bootstrap and
        // are unrelated to the isolated feature tests.
        'bootstrap' => ['log'],
        'components' => [
            'db' => [
                'class' => yii\db\Connection::class,
                'dsn' => getenv('TEST_DB_DSN'),
                'username' => getenv('TEST_DB_USER'),
                'password' => getenv('TEST_DB_PASSWORD'),
                'charset' => 'utf8',
                'enableSchemaCache' => false,
            ],
            'cache' => ['class' => yii\caching\ArrayCache::class],
            'session' => [
                'class' => yii\web\Session::class,
                'savePath' => '/scratch/sessions',
            ],
            'view' => [
                'class' => daxslab\taggedview\View::class,
                // Same policy as frontend/config/main.php: the layout is the
                // single source of truth for canonical/OG/Twitter tags.
                'registerStandardTags' => false,
                'registerOpenGraphTags' => false,
                'registerTwitterCardTags' => false,
            ],
            // web/assets is excluded from the isolated image; publish runtime
            // assets into the writable scratch tmpfs instead.
            'assetManager' => [
                'basePath' => '/scratch/assets/frontend',
                'baseUrl' => '/assets',
            ],
            'request' => [
                'cookieValidationKey' => getenv('TEST_COOKIE_KEY'),
            ],
            'user' => [
                'identityClass' => common\models\Member::class,
            ],
            'mailer' => [
                'class' => \yii\symfonymailer\Mailer::class,
                'viewPath' => '@common/mail',
                'transport' => ['dsn' => 'null://null'],
            ],
        ],
    ]
);

// Numeric arrays are appended by ArrayHelper::merge, so replace bootstrap after
// merging the application config to prevent request counters initializing here.
$config['bootstrap'] = ['log'];

return $config;
