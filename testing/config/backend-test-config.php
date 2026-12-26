<?php

use yii\helpers\ArrayHelper;

return ArrayHelper::merge(
    require dirname(__DIR__, 2) . '/common/config/main.php',
    require dirname(__DIR__, 2) . '/common/config/test.php',
    require dirname(__DIR__, 2) . '/backend/config/main.php',
    [
        // common/config/test.php sets the shared test basePath/id; restore the
        // backend application identity so views resolve under backend/views.
        'id' => 'app-backend-tests',
        'basePath' => dirname(__DIR__, 2) . '/backend',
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
            // web/assets is excluded from the isolated image; publish runtime
            // assets into the writable scratch tmpfs instead.
            'assetManager' => [
                'basePath' => '/scratch/assets/backend',
                'baseUrl' => '/backend/assets',
            ],
            'request' => [
                'cookieValidationKey' => getenv('TEST_COOKIE_KEY'),
            ],
            'mailer' => [
                'class' => \yii\symfonymailer\Mailer::class,
                'viewPath' => '@common/mail',
                'transport' => ['dsn' => 'null://null'],
            ],
        ],
    ]
);
