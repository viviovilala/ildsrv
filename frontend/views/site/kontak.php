<?php
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'Informasi JDIH UPNVJT';
$heroImage = Url::to('@web/images/campus/campus-rektorat-desktop.jpg');
?>
<section class="contact-banner" style="background-image: linear-gradient(90deg, rgba(11,46,22,.95) 0%, rgba(11,46,22,.84) 52%, rgba(16,56,31,.66) 100%), url('<?= Html::encode($heroImage) ?>'); background-size: cover; background-position: center;">
    <div class="container">
        <span class="jdih-eyebrow">Informasi &amp; Kontak</span>
        <h1>Informasi Hukum &amp;<br>Layanan Publik</h1>
        <p>Akses transparan terhadap dasar hukum universitas, panduan teknis penggunaan sistem, dan layanan bantuan informasi JDIH UPN Veteran Jawa Timur.</p>
    </div>
</section>

<section class="container">
    <div class="contact-grid">
        <article class="contact-panel">
            <small>Landasan Regulasi</small>
            <h2>Dasar Hukum &amp; Kelembagaan</h2>
            <p>Kumpulan landasan hukum pembentukan dan pengelolaan Jaringan Dokumentasi dan Informasi Hukum di lingkungan UPN "Veteran" Jawa Timur, termasuk Peraturan Rektor dan Statuta Universitas.</p>
            <div class="d-flex flex-wrap gap-2 mb-3">
                <?= Html::a('<i class="bi bi-journal-check" aria-hidden="true"></i> Dasar Hukum JDIH', ['/site/dasar-hukum'], ['class' => 'jdih-btn jdih-btn--secondary jdih-btn--sm']) ?>
                <?= Html::a('<i class="bi bi-people" aria-hidden="true"></i> Tim Pengelola', ['/site/pengelola'], ['class' => 'jdih-btn jdih-btn--secondary jdih-btn--sm']) ?>
                <?= Html::a('<i class="bi bi-bar-chart-line" aria-hidden="true"></i> Statistik Koleksi', ['/statistik'], ['class' => 'jdih-btn jdih-btn--secondary jdih-btn--sm']) ?>
                <?= Html::a('<i class="bi bi-clipboard2-check" aria-hidden="true"></i> Survey Kepuasan (IKM)', ['/site/survey'], ['class' => 'jdih-btn jdih-btn--secondary jdih-btn--sm']) ?>
            </div>
            <?= Html::a('Lihat Semua Dasar Hukum <i class="bi bi-arrow-right" aria-hidden="true"></i>', ['/site/dasar-hukum'], ['class' => 'jdih-btn jdih-btn--primary']) ?>
        </article>

        <aside class="contact-panel contact-panel--dark">
            <h2>Panduan &amp; Kontak Layanan</h2>
            <p>Tutorial langkah demi langkah untuk mencari, mengunduh, dan memahami metadata dokumen hukum di portal JDIH.</p>
            <ol>
                <li>Cara Pencarian Produk Hukum</li>
                <li>Interpretasi Status Keberlakuan</li>
                <li>Pengajuan Salinan Resmi</li>
            </ol>
            <div class="mt-3 mb-3 pt-3" style="border-top: 1px solid rgba(255,255,255,0.2); font-size: 14px; line-height: 1.65;">
                <div><i class="bi bi-geo-alt text-warning me-2" aria-hidden="true"></i>Jl. Raya Rungkut Madya, Gunung Anyar, Surabaya 60294</div>
                <div><i class="bi bi-telephone text-warning me-2" aria-hidden="true"></i>+62 (031) 870 6369</div>
                <div><i class="bi bi-envelope text-warning me-2" aria-hidden="true"></i><a href="mailto:humas@upnjatim.ac.id" style="color: #FFD84D; text-decoration: underline;">humas@upnjatim.ac.id</a></div>
            </div>
            <?= Html::a('<span>Buka Panduan Penggunaan</span> <i class="bi bi-arrow-right" aria-hidden="true"></i>', ['/site/sop'], ['class' => 'jdih-btn jdih-btn--gold w-100']) ?>
        </aside>
    </div>
</section>
