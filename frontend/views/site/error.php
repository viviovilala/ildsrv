<?php

/* @var $this yii\web\View */
/* @var $name string */
/* @var $message string */
/* @var $exception Exception */

use yii\helpers\Html;
use yii\web\HttpException;

$this->title = $name;

// Report the real status instead of always styling the page as a 404. A 403,
// 405 or 410 is a different situation for the reader, and an alert coloured as
// a failure for every status is misleading.
$statusCode = ($exception instanceof HttpException && $exception->statusCode)
    ? (int) $exception->statusCode
    : 500;
$messageText = is_string($message) ? $message : '';
$bodyText = $messageText !== ''
    ? $messageText
    : 'Terjadi kendala saat memproses permintaan Anda. Silakan kembali ke beranda atau telusuri katalog produk hukum.';
?>
<section class="site-error py-5" style="background: var(--jdih-bg, #F7F8F5); min-height: 60vh;">
    <div class="container" style="max-width: 720px; padding-top: 24px; padding-bottom: 48px;">
        <div class="card border shadow-sm" style="border-radius: 14px; border-color: var(--jdih-border, #DCE3DB) !important;">
            <div class="card-body p-4 p-md-5">
                <span class="jdih-badge jdih-badge--danger mb-3">Pemberitahuan Sistem (<?= Html::encode((string) $statusCode) ?>)</span>
                <h1 class="h3 fw-bold mb-3" style="color: var(--jdih-text, #141E18);"><?= Html::encode($this->title) ?></h1>

                <div class="alert alert-danger mb-4" style="background: #FBEAE8; color: #8A1C14; border-color: #F4CFC9;">
                    <?= nl2br(Html::encode($bodyText)) ?>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <?= Html::a('<i class="bi bi-house-door" aria-hidden="true"></i> Kembali ke Beranda', ['/site/index'], ['class' => 'jdih-btn jdih-btn--primary']) ?>
                    <?= Html::a('<i class="bi bi-folder2-open" aria-hidden="true"></i> Buka Katalog Dokumen', ['/dokumen/index'], ['class' => 'jdih-btn jdih-btn--secondary']) ?>
                </div>
            </div>
        </div>
    </div>
</section>
