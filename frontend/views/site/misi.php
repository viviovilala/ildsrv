<?php
use backend\models\FrontendConfig;
use yii\helpers\Html;
use yii\helpers\HtmlPurifier;
use yii\helpers\Url;

$misi = FrontendConfig::findOne(11);
$rawContent = $misi ? trim((string) $misi->isi_konfig) : '';
$this->title = 'Misi';
$heroImage = Url::to('@web/images/campus/campus-rektorat-desktop.jpg');
?>
<section class="contact-banner" style="background-image: linear-gradient(90deg, rgba(11,46,22,.94), rgba(16,56,31,.68)), url('<?= Html::encode($heroImage) ?>'); background-size: cover; background-position: center;">
    <div class="container">
        <span class="jdih-eyebrow">Tentang Kami</span>
        <h1>Misi JDIH UPNVJT</h1>
    </div>
</section>
<section class="container py-5">
    <article class="contact-panel jdih-rich-content" style="max-width: 900px;">
        <?= $rawContent !== '' ? HtmlPurifier::process($rawContent) : '<p>Menyelenggarakan penghimpunan, pengolahan, penyimpanan, pelestarian, dan pendayagunaan dokumen serta informasi hukum secara tertib dan mudah diakses oleh sivitas akademika maupun masyarakat.</p>' ?>
    </article>
</section>
