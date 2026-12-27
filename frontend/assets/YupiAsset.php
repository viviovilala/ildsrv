<?php

namespace frontend\assets;

use yii\web\AssetBundle;

/**
 * YUPI mascot assets (user-provided artwork) and the boot splash styles.
 *
 * The mascot images are local files generated from the user's original close-up
 * by scripts/assets/build-yupi-assets.php (no upscaling, no crop). YUPI is a
 * companion mascot; the institutional UPNVJT logo stays in the header/footer.
 */
class YupiAsset extends AssetBundle
{
    public $sourcePath = '@frontend/assets';

    public $css = [
        ['css/jdih-boot.css', 'appendTimestamp' => true],
    ];

    public $js = [
        ['js/jdih-boot.js', 'appendTimestamp' => true],
    ];

    public $depends = [
        'yii\web\YiiAsset',
    ];
}
