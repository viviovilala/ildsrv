<?php

namespace backend\assets_b;

use yii\web\AssetBundle;

/**
 * Backend copy of the shared loading-skeleton assets (same source files as
 * frontend\assets\JdihUiAsset, published separately for each application).
 */
class SkeletonAsset extends AssetBundle
{
    public $sourcePath = '@common/assets';

    public $css = [
        ['css/jdih-skeleton.css', 'appendTimestamp' => true],
    ];

    public $js = [
        ['js/jdih-async.js', 'appendTimestamp' => true],
    ];

    public $depends = [
        'yii\web\YiiAsset',
    ];
}
