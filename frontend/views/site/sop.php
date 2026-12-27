<?php

use yii\helpers\Html;
use yii\helpers\Url;
use common\components\LazyImage;
use backend\models\FrontendConfig;

$sop = FrontendConfig::findOne(21);
$sopFile = $sop ? trim((string) $sop->isi_konfig) : '';
$hasValidImage = false;
if ($sopFile !== '') {
    $candidate = Yii::getAlias('@common/dokumen/' . basename($sopFile));
    $hasValidImage = is_file($candidate);
}

$this->title = 'Standar Operasional Prosedur (SOP)';
?>

<div class="site-about jdih-info-subpage">
    <header class="contact-banner">
        <div class="container">
            <p class="jdih-subpage-crumb">
                <a href="<?= Url::to(['/']) ?>">Beranda</a>
                <span aria-hidden="true">›</span>
                <a href="<?= Url::to(['/site/kontak']) ?>">Informasi</a>
                <span aria-hidden="true">›</span>
                <span>SOP</span>
            </p>
            <span class="jdih-eyebrow">Panduan Layanan</span>
            <h1><?= Html::encode($this->title) ?></h1>
            <p>Prosedur standar pengelolaan, verifikasi, publikasi, dan penelusuran dokumen hukum di JDIH UPN "Veteran" Jawa Timur.</p>
        </div>
    </header>

    <div class="container py-5">
        <article class="contact-panel jdih-rich-content">
            <?php if ($hasValidImage): ?>
                <div class="text-center">
                    <?= LazyImage::img('@web/common/dokumen/' . basename($sopFile), ['class' => 'img-fluid rounded', 'alt' => 'Bagan SOP JDIH UPN Veteran Jawa Timur']) ?>
                </div>
            <?php else: ?>
                <h2>Alur Layanan &amp; Pengelolaan Dokumen Hukum</h2>
                <ol>
                    <li><strong>Pengumpulan Naskah Resmi:</strong> Unit pengusul menyerahkan salinan peraturan/keputusan yang telah ditetapkan kepada pengelola JDIH.</li>
                    <li><strong>Pengolahan &amp; Abstraksi Metadata:</strong> Tim pengelola menyusun metadata standar JDIHN (jenis, nomor, tahun, subjek, status keberlakuan) serta digitalisasi PDF/OCR.</li>
                    <li><strong>Verifikasi &amp; Validasi Hukum:</strong> Koordinator hukum memeriksa kesesuaian naskah, klasifikasi, serta pembatasan lampiran data pribadi sebelum publikasi.</li>
                    <li><strong>Publikasi &amp; Sinkronisasi:</strong> Dokumen dipublikasikan pada katalog JDIH UPNVJT, diindeks ke asisten riset AI, dan disinkronkan melalui endpoint integrasi JDIHN.</li>
                    <li><strong>Pelayanan Informasi Publik:</strong> Pengguna dapat menelusuri, membaca pratinjau, meringkas dengan asisten AI, serta mengunduh dokumen publik secara langsung melalui <?= Html::a('Katalog Produk Hukum', ['/dokumen/index']) ?>.</li>
                </ol>
            <?php endif; ?>
        </article>
    </div>
</div>
