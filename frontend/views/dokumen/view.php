<?php

use frontend\models\DataLampiran;
use frontend\models\DataStatus;
use frontend\models\DokumenTerkait;
use frontend\models\PeraturanTerkait;
use common\components\DocumentStorage;
use yii\helpers\Html;
use yii\helpers\Url;


/*
|--------------------------------------------------------------------------
| DATA DOKUMEN
|--------------------------------------------------------------------------
*/

$this->title = $model->judul ?: 'Detail Produk Hukum';

$attachments = DataLampiran::find()
    ->where(['id_dokumen' => $model->id])
    ->andWhere(['not', ['dokumen_lampiran' => null]])
    ->andWhere(['<>', 'dokumen_lampiran', ''])
    ->orderBy(['urutan' => SORT_ASC, 'id' => SORT_ASC])
    ->all();
$lampiran = null;
foreach ($attachments as $attachment) {
    if ($attachment->isPubliclyAccessible() && DocumentStorage::exists($attachment->dokumen_lampiran)) {
        $lampiran = $attachment;
        break;
    }
}

$relatedRules = PeraturanTerkait::find()
    ->where(['id_dokumen' => $model->id])
    ->limit(3)
    ->all();

$relatedDocs = DokumenTerkait::find()
    ->where(['id_dokumen' => $model->id])
    ->limit(3)
    ->all();

$statusHistory = DataStatus::find()
    ->where(['id_dokumen' => $model->id])
    ->limit(3)
    ->all();


/*
|--------------------------------------------------------------------------
| FILE DOKUMEN
|--------------------------------------------------------------------------
*/

$documentUrl = null;
$documentFileUrl = null;

if ($lampiran && !empty($lampiran->dokumen_lampiran)) {
    $documentUrl = Url::to([
        '/dokumen/download',
        'id' => $model->id,
        'attachmentId' => $lampiran->id,
    ]);

    $documentFileUrl = Url::to([
        '/dokumen/preview',
        'id' => $model->id,
        'attachmentId' => $lampiran->id,
    ]);
}

/*
|--------------------------------------------------------------------------
| STATUS
|--------------------------------------------------------------------------
*/

$status = $model->status ?: 'Masih Berlaku';


/*
|--------------------------------------------------------------------------
| CSS HALAMAN DETAIL
|--------------------------------------------------------------------------
|
| Seluruh CSS dibuat scoped ke .document-detail-page supaya tidak
| mengganggu halaman lain.
|
*/

$this->registerCss(<<<'CSS'

/* =========================================================
   DOCUMENT DETAIL PAGE
   ========================================================= */

.document-detail-page {
    width: 100%;
    /* Extra bottom padding so the fixed Tanya-AI FAB never covers the last
       metadata row / related-document block (req P1). */
    padding: 34px 24px 110px;
    background: #f7f7f3;
    color: #1f2a1f;
}

/* Proportionate headline — overrides the oversized serif rule from redesign.css
   and jdih-upnvjt.css so long institutional titles don't dominate the page. */
.document-detail-page .document-detail-hero h1 {
    margin: 16px 0 10px;
    color: #1f2a1f;
    font-family: var(--jdih-sans, Inter, -apple-system, "Segoe UI", Roboto, sans-serif);
    font-size: clamp(22px, 2vw, 30px);
    font-weight: 700;
    line-height: 1.32;
    letter-spacing: -0.018em;
    overflow-wrap: anywhere;
}

.document-detail-hero p {
    font-size: 13px;
    line-height: 1.6;
    color: var(--jdih-muted, #687067);
}

.document-detail-page *,
.document-detail-page *::before,
.document-detail-page *::after {
    box-sizing: border-box;
}

.document-detail-shell {
    width: min(100%, 1280px);
    margin: 0 auto;
}


/* =========================================================
   HERO / HEADER
   ========================================================= */

.document-detail-hero {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 32px;
    align-items: end;

    width: 100%;
    margin: 0 0 28px;
    padding: 34px 38px;

    background: #ffffff;
    border: 1px solid #e1e2da;
    border-radius: 18px;

    box-shadow:
        0 8px 26px rgba(31, 42, 31, 0.055);
}

.document-detail-hero > div:first-child {
    min-width: 0;
}

.document-detail-hero p {
    margin: 0 0 16px;
    color: #70766f;
    font-size: 13px;
    line-height: 1.6;
}

.document-detail-hero p a {
    color: #4d6250;
    text-decoration: none;
}

.document-detail-hero p a:hover,
.document-detail-hero p a:focus-visible {
    color: #1f5b27;
    text-decoration: underline;
}

.document-detail-hero h1 {
    max-width: 920px;
    margin: 0 0 16px;

    color: #214b20;
    font-family: Georgia, "Times New Roman", serif;
    font-size: clamp(32px, 4vw, 48px);
    font-weight: 800;
    line-height: 1.12;
    letter-spacing: -0.018em;

    overflow-wrap: anywhere;
    word-break: normal;
}

.catalog-doc-card__meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 9px;

    color: #69706a;
    font-size: 14px;
    line-height: 1.5;
}

.catalog-doc-card__meta > span {
    display: inline-flex;
    align-items: center;

    min-height: 30px;
    padding: 4px 10px;

    border-radius: 999px;
}

.catalog-doc-card__status {
    background: #e8f5e8;
    color: #2d7a39;
    font-weight: 700;
}


/* =========================================================
   ACTIONS
   ========================================================= */

.document-actions-card {
    display: flex;
    flex-direction: column;
    gap: 9px;

    width: 238px;
    flex: 0 0 238px;
}

.document-actions-card a {
    width: 100%;
    min-height: 44px;

    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;

    padding: 10px 16px;

    border-radius: 10px;

    font-size: 13px;
    font-weight: 700;
    line-height: 1.25;

    text-decoration: none;

    transition:
        background-color .18s ease,
        border-color .18s ease,
        color .18s ease,
        transform .18s ease;
}

.document-actions-card a:hover,
.document-actions-card a:focus-visible {
    transform: translateY(-1px);
    text-decoration: none;
}

.document-primary-action {
    background: #214b20;
    border: 1px solid #214b20;
    color: #ffffff;
}

.document-primary-action:hover,
.document-primary-action:focus-visible {
    background: #173b17;
    border-color: #173b17;
    color: #ffffff;
}

.document-secondary-action {
    background: #ffffff;
    border: 1px solid #d9ddd5;
    color: #244524;
}

.document-secondary-action:hover,
.document-secondary-action:focus-visible {
    background: #f2f5ef;
    border-color: #b9c7b8;
    color: #214b20;
}

.document-ai-action {
    background: #f5cf57;
    border: 1px solid #f5cf57;
    color: #214b20;
}

.document-ai-action:hover,
.document-ai-action:focus-visible {
    background: #efc43a;
    border-color: #efc43a;
    color: #183918;
}


/* =========================================================
   MAIN GRID
   ========================================================= */

.document-detail-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 340px;
    gap: 28px;
    align-items: start;
}


/* =========================================================
   PDF VIEWER
   ========================================================= */

.document-viewer {
    min-width: 0;
    overflow: hidden;

    background: #ffffff;
    border: 1px solid #e0e2da;
    border-radius: 18px;

    box-shadow:
        0 8px 26px rgba(31, 42, 31, 0.055);
}

.document-viewer__toolbar {
    min-height: 58px;

    display: flex;
    align-items: center;
    gap: 8px;

    padding: 10px 14px;

    background: #fbfcf9;
    border-bottom: 1px solid #e3e5df;
}

.document-viewer__toolbar button {
    width: 38px;
    height: 38px;
    flex: 0 0 38px;

    display: inline-flex;
    align-items: center;
    justify-content: center;

    padding: 0;

    border: 1px solid transparent;
    border-radius: 9px;

    background: transparent;
    color: #263a27;

    font-size: 17px;
    cursor: pointer;

    transition:
        background-color .18s ease,
        border-color .18s ease;
}

.document-viewer__toolbar button:hover,
.document-viewer__toolbar button:focus-visible {
    background: #eef2eb;
    border-color: #d8dfd4;
}

.document-viewer__toolbar span {
    margin: 0 auto 0 4px;

    color: #28342a;
    font-size: 14px;
    font-weight: 700;
    white-space: nowrap;
}

.document-page-preview {
    width: 100%;
    min-height: 760px;

    display: flex;
    align-items: stretch;
    justify-content: center;

    overflow: hidden;
    background: #dfe2dc;
}

.document-page-preview iframe {
    display: block;

    width: 100%;
    height: 820px;

    border: 0;
    background: #ffffff;
}

.document-page-preview > p {
    margin: auto;
    padding: 40px;

    color: #687168;
    font-size: 15px;
    text-align: center;
}


/* =========================================================
   SIDEBAR
   ========================================================= */

.document-side {
    min-width: 0;

    display: flex;
    flex-direction: column;
    gap: 18px;
}

.document-info-card,
.document-related-card,
.document-history-card {
    background: #ffffff;
    border: 1px solid #e0e2da;
    border-radius: 18px;
    padding: 25px 26px;

    box-shadow:
        0 8px 26px rgba(31, 42, 31, 0.045);
}

.document-info-card h2,
.document-related-card h2,
.document-history-card h2 {
    margin: 0 0 20px;

    color: #214b20;

    font-family: Georgia, "Times New Roman", serif;
    font-size: 25px;
    font-weight: 800;
    line-height: 1.2;
}

.document-info-card h2 i {
    margin-right: 7px;
    font-size: 22px;
}

.document-info-card dl {
    margin: 0;
    padding: 0;
}

.document-info-card dl > div {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 18px;

    padding: 14px 0;

    border-bottom: 1px solid #e4e6df;
}

.document-info-card dl > div:first-child {
    padding-top: 0;
}

.document-info-card dl > div:last-child {
    padding-bottom: 0;
    border-bottom: 0;
}

.document-info-card dt {
    min-width: 0;

    color: #70776f;
    font-size: 13px;
    font-weight: 600;
    line-height: 1.5;
}

.document-info-card dd {
    max-width: 190px;

    margin: 0;

    color: #273127;
    font-size: 13px;
    font-weight: 700;
    line-height: 1.5;

    text-align: right;
    overflow-wrap: anywhere;
}

.document-info-card dd a {
    color: #214b20;
    text-decoration: none;
}

.document-info-card dd a:hover,
.document-info-card dd a:focus-visible {
    text-decoration: underline;
}


/* =========================================================
   RELATED DOCUMENTS
   ========================================================= */

.document-related-card p {
    margin: 0;
    padding: 12px 0;

    border-bottom: 1px solid #e4e6df;

    color: #667066;
    font-size: 13px;
    line-height: 1.55;
}

.document-related-card p:first-of-type {
    padding-top: 0;
}

.document-related-card p:last-of-type {
    padding-bottom: 0;
    border-bottom: 0;
}

.document-related-card p a {
    color: #284c2a;
    text-decoration: none;
    font-weight: 600;
}

.document-related-card p a:hover,
.document-related-card p a:focus-visible {
    color: #173a18;
    text-decoration: underline;
}


/* =========================================================
   HISTORY
   ========================================================= */

.document-history-card ol {
    margin: 0;
    padding: 0;

    list-style: none;
}

.document-history-card li {
    display: grid;
    grid-template-columns: 92px minmax(0, 1fr);
    gap: 14px;

    padding: 12px 0;

    border-bottom: 1px solid #e4e6df;
}

.document-history-card li:first-child {
    padding-top: 0;
}

.document-history-card li:last-child {
    padding-bottom: 0;
    border-bottom: 0;
}

.document-history-card li strong {
    color: #214b20;
    font-size: 12px;
    line-height: 1.5;
}

.document-history-card li span {
    color: #697169;
    font-size: 13px;
    line-height: 1.55;
}


/* =========================================================
   RESPONSIVE
   ========================================================= */

@media (max-width: 1100px) {

    .document-detail-page {
        padding-left: 18px;
        padding-right: 18px;
    }

    .document-detail-hero {
        grid-template-columns: minmax(0, 1fr);
        align-items: start;
        gap: 22px;
    }

    .document-actions-card {
        width: 100%;
        max-width: 720px;
        flex-basis: auto;

        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .document-detail-grid {
        grid-template-columns: minmax(0, 1fr) 310px;
        gap: 22px;
    }
}


@media (max-width: 900px) {

    .document-detail-page {
        padding-top: 24px;
        padding-bottom: 50px;
    }

    .document-detail-hero {
        padding: 28px;
        border-radius: 15px;
    }

    .document-detail-hero h1 {
        font-size: 36px;
    }

    .document-detail-grid {
        grid-template-columns: 1fr;
    }

    .document-side {
        order: 2;
    }

    .document-viewer {
        order: 1;
    }

    .document-page-preview {
        min-height: 620px;
    }

    .document-page-preview iframe {
        height: 700px;
    }
}


@media (max-width: 640px) {

    .document-detail-page {
        padding: 16px 12px 38px;
    }

    .document-detail-hero {
        gap: 20px;
        padding: 22px 20px;
        border-radius: 13px;
    }

    .document-detail-hero p {
        margin-bottom: 12px;
        font-size: 12px;
    }

    .document-detail-hero h1 {
        margin-bottom: 14px;
        font-size: 29px;
        line-height: 1.18;
    }

    .catalog-doc-card__meta {
        gap: 6px;
        font-size: 12px;
    }

    .catalog-doc-card__meta > span {
        min-height: 28px;
        padding: 4px 9px;
    }

    .document-actions-card {
        grid-template-columns: 1fr;
    }

    .document-viewer,
    .document-info-card,
    .document-related-card,
    .document-history-card {
        border-radius: 13px;
    }

    .document-viewer__toolbar {
        padding: 9px;
    }

    .document-viewer__toolbar button {
        width: 36px;
        height: 36px;
        flex-basis: 36px;
    }

    .document-viewer__toolbar span {
        font-size: 12px;
    }

    .document-page-preview {
        min-height: 520px;
    }

    .document-page-preview iframe {
        height: 600px;
    }

    .document-info-card,
    .document-related-card,
    .document-history-card {
        padding: 20px;
    }

    .document-info-card h2,
    .document-related-card h2,
    .document-history-card h2 {
        font-size: 22px;
    }

    .document-info-card dl > div {
        grid-template-columns: 1fr;
        gap: 5px;
    }

    .document-info-card dd {
        max-width: none;
        text-align: left;
    }

    .document-history-card li {
        grid-template-columns: 1fr;
        gap: 4px;
    }
}


/* =========================================================
   SAFETY AGAINST GLOBAL OVERRIDES
   ========================================================= */

.document-detail-page h1,
.document-detail-page h2,
.document-detail-page h3,
.document-detail-page p {
    max-width: none;
}

.document-detail-page a {
    text-decoration: none;
}

.document-detail-page img,
.document-detail-page iframe {
    max-width: 100%;
}

CSS
);
?>


<section class="document-detail-page">

    <div class="container document-detail-shell">

        <!-- =================================================
             HEADER / HERO
             ================================================= -->

        <div class="document-detail-main">

            <div class="document-detail-hero">

                <div>

                    <?php
                    /*
                     * Breadcrumb: only render the trailing ">" + current-page
                     * segment when the category abbreviation carries a real
                     * value. Previously an empty singkatan_jenis fell back to
                     * the literal '-' placeholder, producing a dangling
                     * "Beranda > Peraturan > -" that read as a broken link.
                     */
                    $crumbCurrent = trim((string) $model->singkatan_jenis);
                    if ($crumbCurrent !== '' && $crumbCurrent !== '-') {
                        $crumbCurrent = Html::encode($crumbCurrent);
                    } else {
                        $crumbCurrent = '';
                    }
                    ?>

                    <p>
                        <?= Html::a(
                            'Beranda',
                            ['/site/index']
                        ) ?>

                        &nbsp;&gt;&nbsp;

                        <?= Html::a(
                            'Produk Hukum',
                            ['/dokumen/index']
                        ) ?>

                        <?php if ($crumbCurrent !== ''): ?>
                            &nbsp;&gt;&nbsp;
                            <span>
                                <?= $crumbCurrent ?>
                            </span>
                        <?php endif; ?>
                    </p>


                    <h1>
                        <?= Html::encode(
                            $model->judul
                        ) ?>
                    </h1>


                    <div class="catalog-doc-card__meta">

                        <span class="catalog-doc-card__status">
                            <?= Html::encode($status) ?>
                        </span>

                        <span>
                            <?= Html::encode(
                                $model->bentuk_peraturan
                                ?: 'Rektorat'
                            ) ?>
                        </span>

                        <span>
                            <?= Html::encode(
                                $model->bidang_hukum
                                ?: 'Saintek'
                            ) ?>
                        </span>

                    </div>

                </div>


                <!-- ACTIONS -->

                <div class="document-actions-card">

                    <?php if ($documentUrl): ?>

                        <?= Html::a(
                            '<i class="bi bi-download" aria-hidden="true"></i> Unduh Salinan Resmi',
                            $documentUrl,
                            [
                                'class' =>
                                    'document-primary-action',
                            ]
                        ) ?>

                    <?php endif; ?>


                    <?php
                    // Absolute canonical URL for the share control. Resolved defensively so the
                    // view also renders in console/test contexts where no request component
                    // exists (otherwise Url::current() throws on a null request).
                    $shareUrl = '';
                    if (Yii::$app->has('request') && Yii::$app->request !== null) {
                        try {
                            $shareUrl = (string) Url::current([], true);
                        } catch (\Throwable $e) {
                            Yii::warning('Share URL resolution failed: ' . $e->getMessage());
                            $shareUrl = '';
                        }
                    }
                    ?>
                    <?= Html::a('<i class="bi bi-share" aria-hidden="true"></i> <span data-share-label>Bagikan Dokumen</span>', '#', ['class' => 'document-secondary-action', 'data-share-doc' => $shareUrl, 'encode' => false]) ?>


                    <?= Html::a('<i class="bi bi-magic" aria-hidden="true"></i> Lihat Ringkasan AI', ['/ai/index', 'id' => $model->id, 'mode' => 'summary'], ['class' => 'document-ai-action']) ?>

                </div>

            </div>


            <!-- =================================================
                 VIEWER + SIDEBAR
                 ================================================= -->

            <div class="document-detail-grid">


                <!-- =================================================
                     PDF VIEWER
                     ================================================= -->

                <section
                    class="document-viewer"
                    aria-label="Viewer dokumen PDF"
                >

                    <?php if ($documentFileUrl): ?>
                    <div class="document-viewer__toolbar">
                        <span><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i> Pratinjau Naskah Resmi (PDF)</span>
                        <a href="<?= Html::encode($documentFileUrl) ?>" target="_blank" rel="noopener" class="jdih-btn jdih-btn--secondary jdih-btn--sm" title="Buka PDF di tab baru">
                            <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Tab Baru
                        </a>
                        <?php if ($documentUrl): ?>
                        <a href="<?= Html::encode($documentUrl) ?>" class="jdih-btn jdih-btn--primary jdih-btn--sm" title="Unduh salinan PDF">
                            <i class="bi bi-download" aria-hidden="true"></i> Unduh
                        </a>
                        <?php endif; ?>
                    </div>
                    <div class="document-page-preview">
                        <iframe
                            src="<?= Html::encode($documentFileUrl . '#toolbar=1&navpanes=0') ?>"
                            title="PDF <?= Html::encode($model->judul) ?>"
                            loading="lazy"
                        ></iframe>
                    </div>
                    <?php else: ?>
                    <div class="document-page-preview document-page-preview--empty" style="min-height: 260px; background: #FFFFFF; padding: 40px 28px; flex-direction: column; align-items: center; justify-content: center; gap: 12px; text-align: center;">
                        <i class="bi bi-file-earmark-text" aria-hidden="true" style="font-size: 40px; color: #174B2B;"></i>
                        <p style="margin: 0; padding: 0; color: #141E18; font-weight: 700; font-size: 16px;">PDF dokumen belum tersedia.</p>
                        <p style="margin: 0; padding: 0; color: #3F4D44; font-size: 14px; max-width: 460px;">Dokumen ini tercatat sebagai metadata resmi SIRIDUM JDIH UPN Veteran Jawa Timur. Anda tetap dapat meninjau ringkasan metadata melalui asisten AI.</p>
                        <?= Html::a('<i class="bi bi-magic" aria-hidden="true"></i> Ringkas Metadata dengan AI', ['/ai/index', 'id' => $model->id, 'mode' => 'summary'], ['class' => 'jdih-btn jdih-btn--primary mt-2']) ?>
                    </div>
                    <?php endif; ?>

                    <?php if (count($attachments) > 1): ?>
                        <div class="document-info-card">
                            <h2>Lampiran Dokumen</h2>
                            <?php foreach ($attachments as $attachment): ?>
                                <p>
                                    <?= Html::encode($attachment->judul_lampiran) ?>
                                    <?php if (!$attachment->isPubliclyAccessible()): ?>
                                        <span>Akses terbatas &mdash; hubungi administrator JDIH.</span>
                                    <?php elseif (DocumentStorage::exists($attachment->dokumen_lampiran)): ?>
                                        <?= Html::a('Pratinjau', ['/dokumen/preview', 'id' => $model->id,
                                            'attachmentId' => $attachment->id], ['target' => '_blank', 'rel' => 'noopener']) ?>
                                        &middot;
                                        <?= Html::a('Unduh', ['/dokumen/download', 'id' => $model->id,
                                            'attachmentId' => $attachment->id]) ?>
                                    <?php else: ?>
                                        <span>File belum tersedia.</span>
                                    <?php endif; ?>
                                </p>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                </section>


                <!-- =================================================
                     SIDEBAR
                     ================================================= -->

                <aside class="document-side">


                    <!-- =================================================
                         INFORMASI DETAIL
                         ================================================= -->

                    <section class="document-info-card">

                        <h2>
                            <i
                                class="bi bi-info-circle"
                                aria-hidden="true"
                            ></i>
                            Informasi Detail
                        </h2>


                        <dl>

                            <div>

                                <dt>
                                    Nomor Dokumen
                                </dt>

                                <dd>
                                    <?= Html::encode(
                                        $model->nomor_peraturan
                                        ?: '-'
                                    ) ?>
                                </dd>

                            </div>


                            <div>

                                <dt>
                                    Tahun
                                </dt>

                                <dd>
                                    <?= Html::encode(
                                        $model->tahun_terbit
                                        ?: '-'
                                    ) ?>
                                </dd>

                            </div>


                            <div>

                                <dt>
                                    Tgl Pengesahan
                                </dt>

                                <dd>
                                    <?= Html::encode(
                                        $model->tanggal_penetapan
                                            ? $model->getTanggal(
                                                $model->tanggal_penetapan
                                            )
                                            : '-'
                                    ) ?>
                                </dd>

                            </div>


                            <div>

                                <dt>
                                    Status
                                </dt>

                                <dd>
                                    <?= Html::encode($status) ?>
                                </dd>

                            </div>


                            <div>

                                <dt>
                                    Abstraksi
                                </dt>

                                <dd>

                                    <?php if ($model->abstrak): ?>

                                        <?= Html::a(
                                            'Lihat Ringkasan',
                                            [
                                                '/dokumen/download',
                                                'id' => $model->abstrak,
                                                'docId' => $model->id,
                                            ]
                                        ) ?>

                                    <?php else: ?>

                                        <?= Html::a('Lihat Ringkasan AI', ['/ai/index', 'id' => $model->id, 'mode' => 'summary'], ['class' => 'jdih-btn jdih-btn--secondary jdih-btn--sm']) ?>

                                    <?php endif; ?>

                                </dd>

                            </div>

                        </dl>

                    </section>


                    <!-- =================================================
                         RELATED
                         ================================================= -->

                    <section class="document-related-card">

                        <h2>
                            Produk Hukum Terkait
                        </h2>


                        <?php foreach ($relatedRules as $related): ?>

                            <p>
                                <?= Html::a(
                                    Html::encode(
                                        $related->getJudul(
                                            $related->peraturan_terkait
                                        )
                                    ),
                                    [
                                        '/dokumen/view',
                                        'id' =>
                                            $related->peraturan_terkait,
                                    ]
                                ) ?>
                            </p>

                        <?php endforeach; ?>


                        <?php foreach ($relatedDocs as $relatedDoc): ?>

                            <p>
                                <?= Html::encode(
                                    $relatedDoc->document_terkait
                                ) ?>
                            </p>

                        <?php endforeach; ?>


                        <?php if (
                            !$relatedRules &&
                            !$relatedDocs
                        ): ?>

                            <p>
                                Belum ada produk hukum terkait.
                            </p>

                        <?php endif; ?>

                    </section>


                    <!-- =================================================
                         HISTORY
                         ================================================= -->

                    <section class="document-history-card">

                        <h2>
                            Riwayat Perubahan
                        </h2>


                        <ol>

                            <?php if ($statusHistory): ?>

                                <?php foreach (
                                    $statusHistory
                                    as $history
                                ): ?>

                                    <li>

                                        <strong>
                                            <?= Html::encode(
                                                $model->tahun_terbit
                                                ?: date('Y')
                                            ) ?>
                                        </strong>

                                        <span>
                                            <?= Html::encode(
                                                $history->status_peraturan
                                                ?: 'Pembaruan status dokumen'
                                            ) ?>
                                        </span>

                                    </li>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <li>

                                    <strong>
                                        <?= Html::encode(
                                            $model->tahun_terbit
                                            ?: date('Y')
                                        ) ?>
                                        - Terbaru
                                    </strong>

                                    <span>
                                        Pengesahan dokumen
                                    </span>

                                </li>

                            <?php endif; ?>

                        </ol>

                    </section>

                </aside>

            </div>

        </div>

    </div>

</section>

<?php
// The handler is dependency-free vanilla JS. POS_END avoids pulling in
// JqueryAsset (which registerJs adds implicitly at POS_READY) and lets the
// share button work before the ready event fires.
$shareScript = <<<'JS'
document.querySelectorAll('[data-share-doc]').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
        e.preventDefault();
        var url = btn.getAttribute('data-share-doc') || window.location.href;
        var label = btn.querySelector('[data-share-label]');
        if (navigator.share) {
            navigator.share({ title: document.title, url: url }).catch(function () {});
            return;
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(url).then(function () {
                if (label) {
                    var orig = label.textContent;
                    label.textContent = 'Tautan Disalin!';
                    setTimeout(function () { label.textContent = orig; }, 2000);
                }
            });
        }
    });
});
JS;
$this->registerJs($shareScript, \yii\web\View::POS_END);
?>