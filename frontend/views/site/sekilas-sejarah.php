<?php

use yii\helpers\Html;
use yii\helpers\HtmlPurifier;
use yii\helpers\Url;
use backend\models\FrontendConfig;

$sejarah = FrontendConfig::findOne(8);
$rawContent = $sejarah ? trim((string) $sejarah->isi_konfig) : '';
$this->title = 'Sekilas Sejarah';
?>

<div class="site-about jdih-info-subpage">
    <header class="contact-banner">
        <div class="container">
            <p class="jdih-subpage-crumb">
                <a href="<?= Url::to(['/']) ?>">Beranda</a>
                <span aria-hidden="true">›</span>
                <a href="<?= Url::to(['/site/kontak']) ?>">Informasi</a>
                <span aria-hidden="true">›</span>
                <span><?= Html::encode($this->title) ?></span>
            </p>
            <span class="jdih-eyebrow">Tentang Kami</span>
            <h1><?= Html::encode($this->title) ?></h1>
            <p>Sejarah pengembangan Jaringan Dokumentasi dan Informasi Hukum UPN "Veteran" Jawa Timur.</p>
        </div>
    </header>

    <div class="container py-5">
        <article class="contact-panel jdih-rich-content">
            <?= $rawContent !== '' ? HtmlPurifier::process($rawContent) : '<p>Jaringan Dokumentasi dan Informasi Hukum (JDIH) UPN "Veteran" Jawa Timur dikembangkan sebagai pusat layanan dokumentasi produk hukum perguruan tinggi yang transparan, terintegrasi, dan akuntabel.</p>' ?>
        </article>
    </div>
</div>
