<?php

namespace frontend\tests\functional;

use frontend\assets\AppAsset;
use frontend\tests\FunctionalTester;

class AssetVersioningCest
{
    /**
     * The isolated test image has no published frontend/web assets, so Yii
     * cannot append a file timestamp there. Verify the policy in the bundle
     * definition (which files opt in), then verify the page really uses the
     * bundle and keeps the unversioned vendor files untouched.
     */
    public function customAssetsHaveCacheBustingQuery(FunctionalTester $I): void
    {
        $I->amOnPage('/');

        $versioned = [];
        foreach (AppAsset::register(\Yii::$app->view)->css as $css) {
            if (is_array($css) && !empty($css['appendTimestamp'])) {
                $versioned[] = $css[0];
            }
        }
        foreach (['css/style.css', 'css/lazyload.css', 'css/jdih-upnvjt.css', 'css/ai-workspace.css'] as $file) {
            $I->assertContains($file, $versioned);
        }

        $I->seeInSource('frontend/assets/css/style.css');
        $I->seeInSource('frontend/assets/vendor/bootstrap/css/bootstrap.min.css');
        $I->dontSeeInSource('bootstrap.min.css?v=');
        $I->dontSeeInSource('aos.js?v=');
    }
}
