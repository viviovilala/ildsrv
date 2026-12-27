<?php

use yii\helpers\Html;
use yii\helpers\HtmlPurifier;
use yii\helpers\Url;
use backend\models\FrontendConfig;

$pengelola = FrontendConfig::findOne(3);
$rawContent = $pengelola ? trim((string) $pengelola->isi_konfig) : '';
$this->title = 'Tim Pengelola JDIH';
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
            <span class="jdih-eyebrow">Kelembagaan</span>
            <h1><?= Html::encode($this->title) ?></h1>
            <p>Unit pelaksana pengelolaan dokumentasi dan pelayanan informasi hukum di lingkungan UPN "Veteran" Jawa Timur.</p>
        </div>
    </header>

    <div class="container py-5">
        <article class="contact-panel jdih-rich-content">
            <?php if ($rawContent !== ''): ?>
                <?= HtmlPurifier::process($rawContent) ?>
            <?php else: ?>
                <h2>Susunan Pengelola JDIH UPN "Veteran" Jawa Timur</h2>
                <p>Pengelolaan Jaringan Dokumentasi dan Informasi Hukum (JDIH) Universitas Pembangunan Nasional "Veteran" Jawa Timur dilaksanakan secara terpadu di bawah koordinasi Biro Umum, Hukum, dan Tata Laksana bersama tim pengelola dokumentasi hukum universitas.</p>
                <ul>
                    <li><strong>Pengarah:</strong> Rektor UPN "Veteran" Jawa Timur</li>
                    <li><strong>Penanggung Jawab:</strong> Wakil Rektor Bidang Umum dan Keuangan</li>
                    <li><strong>Ketua Pelaksana:</strong> Kepala Biro Umum dan Keuangan / Koordinator Hukum &amp; Tata Laksana</li>
                    <li><strong>Bidang Pengumpulan &amp; Pengolahan Dokumen Hukum:</strong> Tim Dokumentasi Produk Hukum Universitas</li>
                    <li><strong>Bidang Teknologi Informasi &amp; Integrasi JDIHN:</strong> Unit Pelaksana Teknis TIK &amp; Sistem Informasi</li>
                </ul>
                <p class="mb-0">Untuk permohonan salinan resmi atau koordinasi dokumentasi hukum, silakan hubungi layanan informasi melalui halaman <?= Html::a('Informasi &amp; Kontak', ['/site/kontak']) ?>.</p>
            <?php endif; ?>
        </article>
    </div>
</div>
