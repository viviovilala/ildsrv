<?php

namespace frontend\assets;

use yii\web\AssetBundle;

/**
 * Shared reusable UI assets: loading skeleton states and the YUPI mascot.
 *
 * The skeleton CSS/JS live in common/assets so the backend can publish the
 * same files through backend\assets_b\SkeletonAsset.
 */
class JdihUiAsset extends AssetBundle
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
