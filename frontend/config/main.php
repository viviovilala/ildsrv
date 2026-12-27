<?php
$params = array_merge(
    require(__DIR__ . '/../../common/config/params.php'),
    require(__DIR__ . '/../../common/config/params-local.php'),
    require(__DIR__ . '/params.php'),
    require(__DIR__ . '/params-local.php')
);

return [
    'id' => 'app-frontend',
    'basePath' => dirname(__DIR__),
    'name' => 'Jaringan Dokumentasi dan Informasi Hukum',
    'bootstrap' => ['log', 'userCounter', 'visitorCounter'],
    'controllerNamespace' => 'frontend\controllers',
    'modules' => [
        'gridview' =>  [
            'class' => '\kartik\grid\Module',
        ],


    ],
    'components' => [

        'userCounter' => [
            'class' => 'app\components\UserCounter',

            // You can setup these options:
            'tableUsers' => 'pcounter_users',
            'tableSave' => 'pcounter_save',
            'autoInstallTables' => true,
            'onlineTime' => 10, // min
        ],

        'visitorCounter' => [
            'class' => 'common\components\VisitorCounter',
            'deduplicateWindowMinutes' => 30,
            'cookieName' => '__visitor_id',
            'cookieExpiryDays' => 180,
        ],

        'view' => [
            'class' => 'daxslab\taggedview\View',
            // The public layout (frontend/views/layouts/main.php) is the single
            // source of truth for canonical/description/OG/Twitter tags.
            // taggedview would otherwise append a second canonical (from
            // request->absoluteUrl) plus its own OG/Twitter/meta tags.
            'registerStandardTags' => false,
            'registerOpenGraphTags' => false,
            'registerTwitterCardTags' => false,
        ],
        'request' => [
            'csrfParam' => '_csrf-frontend',
        ],
        'user' => [
            'identityClass' => 'common\models\Member',
            'enableAutoLogin' => true,
            'identityCookie' => ['name' => '_identity-frontend', 'httpOnly' => true, 'secure' => getenv('YII_ENV') === 'prod', 'sameSite' => 'Lax'],
        ],
        'session' => [
            'name' => 'ildis-frontend',
            'savePath' => '@frontend/runtime/session',
            'cookieParams' => [
                'httponly' => true,
                'secure' => getenv('YII_ENV') === 'prod',
                'sameSite' => 'Lax',
            ],
        ],
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => 'yii\log\FileTarget',
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
        'errorHandler' => [
            'errorAction' => 'site/error',
        ],
        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'rules' => array_merge(
                require __DIR__ . '/../../common/config/document-url-rules.php',
                [
                    'dokumen-pembentukan-puu' => 'dokumen/legislation-formation',
                    'dokumen-pembentukan-puu/<slug:[\w-]+>' => 'dokumen/legislation-formation',
                    'tanya-ai' => 'ai/index',
                    '/' => 'site/index',
                    'kontak' => 'site/kontak',
                    'statistik' => 'statistik/index',
                    'survey-kepuasan' => 'site/survey',
                    'ikm' => 'site/survey',
                    'sitemap.xml' => 'sitemap/index',
                    'feed/document.json' => 'feed/index',
                    'feed/dokumen.json' => 'feed/index',
                    '/rancangan' => 'rancangan/index',
                ]
            ),
        ],
    ],
    'params' => $params,


];
