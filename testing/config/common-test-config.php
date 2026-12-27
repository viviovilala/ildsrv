<?php

use yii\helpers\ArrayHelper;

return ArrayHelper::merge(
    require dirname(__DIR__, 2) . '/common/config/main.php',
    require dirname(__DIR__, 2) . '/common/config/test.php',
    [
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
            'request' => [
                'cookieValidationKey' => getenv('TEST_COOKIE_KEY'),
            ],
        ],
    ]
);
