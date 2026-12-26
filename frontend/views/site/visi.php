<?php
use backend\models\FrontendConfig;
use yii\helpers\Html;
use yii\helpers\HtmlPurifier;
use yii\helpers\Url;

$visi = FrontendConfig::findOne(10);
$rawContent = $visi ? trim((string) $visi->isi_konfig) : '';
$this->title = 'Visi';
$heroImage = Url::to('@web/images/campus/campus-rektorat-desktop.jpg');
?>
<section class="contact-banner" style="background-image: linear-gradient(90deg, rgba(11,46,22,.94), rgba(16,56,31,.68)), url('<?= Html::encode($heroImage) ?>'); background-size: cover; background-position: center;">
    <div class="container">
        <span class="jdih-eyebrow">Tentang Kami</span>
        <h1>Visi JDIH UPNVJT</h1>
    </div>
</section>
<section class="container py-5">
    <article class="contact-panel jdih-rich-content" style="max-width: 900px;">
        <?= $rawContent !== '' ? HtmlPurifier::process($rawContent) : '<p>Terwujudnya pengelolaan dokumentasi dan pelayanan informasi hukum UPN "Veteran" Jawa Timur yang terpadu, akurat, transparan, dan berbasis teknologi informasi.</p>' ?>
    </article>
</section>
