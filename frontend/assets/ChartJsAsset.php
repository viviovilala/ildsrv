<?php

namespace frontend\assets;

use yii\web\AssetBundle;

/**
 * Local Chart.js (bower-asset/chartjs, installed by Composer).
 *
 * The statistics and survey pages used to load Chart.js from a public CDN,
 * which breaks on an offline/intranet deployment and leaks visitor IPs to
 * the CDN. Serving the already-installed local copy keeps the charts working
 * without internet access.
 *
 * Note: the installed copy is Chart.js 2.x, so chart options use the v2 API
 * (legend.display, scales.yAxes).
 */
class ChartJsAsset extends AssetBundle
{
    public $sourcePath = '@bower/chartjs/dist';
    public $js = [
        'Chart.min.js',
    ];
}
