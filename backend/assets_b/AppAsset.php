<?php

namespace backend\assets_b;

use yii\web\AssetBundle;

class AppAsset extends AssetBundle
{
    public $sourcePath = '@backend/assets_b';
    public $version = '20260922-2';
    public $css = [
        'css/site.css',
        'css/admin-theme.css',
        'css/jdih-admin.css',
    ];
    public $depends = [
        'yii\web\YiiAsset',
        'yii\bootstrap\BootstrapAsset',
        'kartik\editors\assets\SummernoteAsset',
    ];
}
