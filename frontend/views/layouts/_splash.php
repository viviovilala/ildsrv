<?php
/**
 * Single brand splash + boot preloader overlay.
 *
 * Rendered once per HTML page; jdih-boot.js decides whether it is shown (first
 * page of a tab session only) and removes it. Without JavaScript it is simply
 * not shown (the .jdih-splash rule is applied by the no-js guard below), so the
 * content stays usable.
 *
 * @var yii\web\View $this
 * @var string $mascotUrl
 * @var string $brandLogo
 */

use yii\helpers\Html;
use yii\helpers\Url;
?>
<noscript>
    <style>
        /* No JS: never show the boot overlay. */
        #jdih-splash { display: none !important; }
    </style>
</noscript>

<div
    id="jdih-splash"
    class="jdih-splash"
    aria-hidden="true"
>
    <div class="jdih-splash__panel">
        <?= Html::img(
            $mascotUrl,
            [
                'class' => 'jdih-splash__mascot',
                'alt' => '',
                'width' => 132,
                'height' => 129,
                'decoding' => 'async',
                // Even if the mascot fails, the institutional logo remains.
                'onerror' => "this.style.display='none'",
            ]
        ) ?>

        <?= Html::img(
            $brandLogo,
            [
                'class' => 'jdih-splash__logo',
                'alt' => 'Logo UPN Veteran Jawa Timur',
                'width' => 56,
                'height' => 56,
            ]
        ) ?>

        <p class="jdih-splash__subtitle">JDIH UPNVJT</p>
        <h2 class="jdih-splash__title">Portal Informasi Hukum</h2>

        <p class="jdih-splash__message" data-splash-message>
            Menyiapkan halaman…
        </p>

        <span class="jdih-splash__loader" aria-hidden="true"></span>

        <button
            type="button"
            class="btn btn-sm btn-outline-light jdih-splash__retry"
            data-splash-retry
            hidden
        >
            Muat ulang
        </button>
    </div>
</div>
