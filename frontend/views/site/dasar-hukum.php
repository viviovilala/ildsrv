<?php

use yii\helpers\Html;
use yii\helpers\HtmlPurifier;
use yii\helpers\Url;
use backend\models\FrontendConfig;

$dasar = FrontendConfig::findOne(9);
$rawContent = $dasar ? trim((string) $dasar->isi_konfig) : '';
$this->title = 'Dasar Hukum';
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
            <span class="jdih-eyebrow">Landasan Regulasi</span>
            <h1><?= Html::encode($this->title) ?></h1>
            <p>Landasan peraturan perundang-undangan pembentukan dan penyelenggaraan JDIH UPN "Veteran" Jawa Timur.</p>
        </div>
    </header>

    <div class="container py-5">
        <article class="contact-panel jdih-rich-content">
            <?php if ($rawContent !== ''): ?>
                <?= HtmlPurifier::process($rawContent) ?>
            <?php else: ?>
                <ol>
                    <li>Peraturan Presiden Nomor 33 Tahun 2012 tentang Jaringan Dokumentasi dan Informasi Hukum Nasional.</li>
                    <li>Peraturan Menteri Hukum dan HAM Nomor 8 Tahun 2019 tentang Standar Pengelolaan Dokumen dan Informasi Hukum.</li>
                    <li>Statuta Universitas Pembangunan Nasional "Veteran" Jawa Timur.</li>
                    <li>Keputusan Rektor UPN "Veteran" Jawa Timur tentang Pembentukan Tim Pengelola JDIH.</li>
                </ol>
            <?php endif; ?>
        </article>
    </div>
</div>
