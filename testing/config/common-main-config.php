<?php

return [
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
    ],
];
