<?php

use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\ListView;
use yii\helpers\ArrayHelper;
use frontend\models\DocumentType;

$pageTitle = $pageTitle ?? 'Produk Hukum';
$pageDescription = $pageDescription ?? 'Arsip digital peraturan dan keputusan hukum dalam lingkungan UPN Veteran Jawa Timur.';
$this->title = $pageTitle . ' - JDIH UPNVJT';
// Campus wallpaper lives under /images/campus/ in the deployment docroot;
// /images/images1.png is not present there and would 404 into a plain green hero.
$heroImage = Url::to('@web/images/campus/campus-rektorat-desktop.jpg');
$totalCount = $dataProvider->getTotalCount();
// Pagination validates the requested page against totalCount when offset is
// read, and caches the result. Without the count first, ?page=2 clamps to page 1.
$dataProvider->pagination->totalCount = $totalCount;
$from = $totalCount > 0 ? $dataProvider->pagination->offset + 1 : 0;
$to = $totalCount > 0 ? min($dataProvider->pagination->offset + $dataProvider->pagination->limit, $totalCount) : 0;

$searchModel = $searchModel ?? new \frontend\models\DokumenSearch();
$rawJenis = DocumentType::find()->where(['parent_id' => \frontend\models\Dokumen::TYPE_PERATURAN])
    ->orderBy(['name' => SORT_ASC])->all();
$jenisList = ['' => 'Semua Jenis'];
$seenJenis = [];
foreach ($rawJenis as $jt) {
    $jName = trim((string) $jt->name);
    if ($jName === '') {
        continue;
    }
    $jKey = mb_strtolower($jName);
    if (isset($seenJenis[$jKey])) {
        continue;
    }
    $seenJenis[$jKey] = true;
    $jenisList[$jName] = $jName;
}

// Filter options come from the publicly visible dataset only (is_publish = 1),
// using grouped metadata queries instead of loading every document record.
$yearCounts = (new \yii\db\Query())
    ->select(['tahun_terbit', 'total' => 'COUNT(*)'])
    ->from('document')
    ->where(['is_publish' => 1])
    ->andWhere(['not', ['tahun_terbit' => null]])
    ->andWhere(['<>', 'tahun_terbit', ''])
    ->groupBy('tahun_terbit')
    ->orderBy(['tahun_terbit' => SORT_DESC])
    ->all();
$statusCounts = (new \yii\db\Query())
    ->select(['status', 'total' => 'COUNT(*)'])
    ->from('document')
    ->where(['is_publish' => 1])
    ->andWhere(['not', ['status' => null]])
    ->andWhere(['<>', 'status', ''])
    ->groupBy('status')
    ->orderBy(['total' => SORT_DESC])
    ->all();
$temaCounts = (new \yii\db\Query())
    ->select(['bidang_hukum', 'total' => 'COUNT(*)'])
    ->from('document')
    ->where(['is_publish' => 1])
    ->andWhere(['not', ['bidang_hukum' => null]])
    ->andWhere(['<>', 'bidang_hukum', ''])
    ->groupBy('bidang_hukum')
    ->orderBy(['total' => SORT_DESC])
    ->all();
$sumberCounts = (new \yii\db\Query())
    ->select(['sumber', 'total' => 'COUNT(*)'])
    ->from('document')
    ->where(['is_publish' => 1])
    ->andWhere(['not', ['sumber' => null]])
    ->andWhere(['<>', 'sumber', ''])
    ->groupBy('sumber')
    ->orderBy(['total' => SORT_DESC])
    ->all();
$withPdf = (new \yii\db\Query())
    ->from(['document' => 'document'])
    ->innerJoin(['attachment' => 'data_lampiran'], '[[attachment.id_dokumen]] = [[document.id]]')
    ->where(['document.is_publish' => 1])
    ->andWhere(['not', ['attachment.dokumen_lampiran' => null]])
    ->andWhere(['<>', 'attachment.dokumen_lampiran', ''])
    ->count();
?>

<section class="catalog-page">
    <div class="container catalog-shell">
        <div class="catalog-content">
            <div class="catalog-hero" style="background-image: linear-gradient(90deg, rgba(11,46,22,.94) 0%, rgba(11,46,22,.82) 52%, rgba(16,56,31,.58) 100%), url('<?= Html::encode($heroImage) ?>');">
                <span><?= Html::a('Beranda', ['/site/index']) ?> &rsaquo; <?= Html::a('Katalog', ['/dokumen/index']) ?> &rsaquo; Produk Hukum</span>
                <h1><?= Html::encode($pageTitle) ?></h1>
                <p><?= Html::encode($pageDescription) ?></p>
            </div>
            <div class="catalog-body">
                <div class="catalog-toolbar">
                    <form class="catalog-toolbar__form" action="<?= Url::to(['/dokumen/index']) ?>" method="get" role="search">
                        <label class="visually-hidden" for="catalog-q">Cari produk hukum</label>
                        <i class="bi bi-search catalog-toolbar__icon" aria-hidden="true"></i>
                        <input id="catalog-q" type="search" name="DokumenSearch[judul]" value="<?= Html::encode(is_scalar($searchModel->judul) ? (string) $searchModel->judul : '') ?>" placeholder="Cari judul, nomor, tahun, atau kata kunci...">
                        <button type="submit">Cari</button>
                    </form>
                </div>
                <form class="catalog-filter" action="<?= Url::to(['/dokumen/index']) ?>" method="get">
                    <input type="checkbox" id="catalog-filter-toggle" class="catalog-filter__toggle" hidden>
                    <label for="catalog-filter-toggle" class="catalog-filter__toggle-label"><span><i class="bi bi-sliders" aria-hidden="true"></i> Filter pencarian</span><i class="bi bi-chevron-down" aria-hidden="true"></i></label>
                    <div class="catalog-filter__fields">
                        <h2>Filter</h2>
                        <label for="filter-judul">Kata Kunci</label>
                        <input id="filter-judul" type="search" name="DokumenSearch[judul]" value="<?= Html::encode(is_scalar($searchModel->judul) ? (string) $searchModel->judul : '') ?>" placeholder="Judul dokumen">
                        <?php if ($jenisList !== []): ?>
                            <label for="filter-jenis">Jenis Peraturan</label>
                            <select id="filter-jenis" name="DokumenSearch[jenis_peraturan]">
                                <?php foreach ($jenisList as $value => $label): ?>
                                    <option value="<?= Html::encode($value) ?>"<?= (string) $searchModel->jenis_peraturan === (string) $value ? ' selected' : '' ?>><?= Html::encode($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <label for="filter-tahun">Tahun</label>
                        <select id="filter-tahun" name="DokumenSearch[tahun_terbit]">
                            <option value="">Semua Tahun</option>
                            <?php foreach ($yearCounts as $row): ?>
                                <?php $year = (string) $row['tahun_terbit']; ?>
                                <option value="<?= Html::encode($year) ?>"<?= (string) $searchModel->tahun_terbit === $year ? ' selected' : '' ?>><?= Html::encode($year) ?> (<?= (int) $row['total'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <label for="filter-status">Status</label>
                        <select id="filter-status" name="DokumenSearch[status]">
                            <option value="">Semua Status</option>
                            <?php foreach ($statusCounts as $row): ?>
                                <?php $statusValue = (string) $row['status']; ?>
                                <option value="<?= Html::encode($statusValue) ?>"<?= (string) $searchModel->status === $statusValue ? ' selected' : '' ?>><?= Html::encode($statusValue) ?> (<?= (int) $row['total'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($temaCounts !== []): ?>
                            <label for="filter-tema">Tema</label>
                            <select id="filter-tema" name="DokumenSearch[bidang_hukum]">
                                <option value="">Semua Tema</option>
                                <?php foreach ($temaCounts as $row): ?>
                                    <?php $tema = (string) $row['bidang_hukum']; ?>
                                    <option value="<?= Html::encode($tema) ?>"<?= (string) $searchModel->bidang_hukum === $tema ? ' selected' : '' ?>><?= Html::encode($tema) ?> (<?= (int) $row['total'] ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <?php if ($sumberCounts !== []): ?>
                            <label for="filter-sumber">Sumber</label>
                            <select id="filter-sumber" name="DokumenSearch[sumber]">
                                <option value="">Semua Sumber</option>
                                <?php foreach ($sumberCounts as $row): ?>
                                    <?php $sumber = (string) $row['sumber']; ?>
                                    <option value="<?= Html::encode($sumber) ?>"<?= (string) $searchModel->sumber === $sumber ? ' selected' : '' ?>><?= Html::encode($sumber) ?> (<?= (int) $row['total'] ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <label for="filter-pdf">Ketersediaan PDF</label>
                        <select id="filter-pdf" name="DokumenSearch[pdf]">
                            <option value="">Semua Dokumen</option>
                            <option value="1"<?= $searchModel->pdf === '1' ? ' selected' : '' ?>>Tersedia PDF (<?= (int) $withPdf ?>)</option>
                            <option value="0"<?= $searchModel->pdf === '0' ? ' selected' : '' ?>>Metadata Saja (<?= (int) $totalCount - (int) $withPdf ?>)</option>
                        </select>
                        <div class="catalog-filter__actions">
                            <button type="submit">Terapkan Filter</button>
                            <?= Html::a('Reset Filter', ['/dokumen/index'], ['class' => 'catalog-filter__reset']) ?>
                        </div>
                    </div>
                </form>
                <section>
                    <div class="catalog-results__bar">
                        <span><?= $totalCount > 0 ? 'Menampilkan ' . number_format($from) . '-' . number_format($to) . ' dari ' . number_format($totalCount) . ' produk hukum' : 'Tidak ada produk hukum ditemukan' ?></span>
                        <span>Urutkan: <strong>Terbaru</strong></span>
                    </div>
                    <?= ListView::widget([
                        'dataProvider' => $dataProvider,
                        'options' => ['class' => 'catalog-document-list'],
                        'itemOptions' => ['tag' => false],
                        'itemView' => '_data',
                        'summary' => false,
                        'pager' => [
                            'options' => ['class' => 'catalog-pagination pagination'],
                            'pageCssClass' => 'page-item',
                            'linkOptions' => ['class' => 'page-link'],
                            'activePageCssClass' => 'active',
                            'disabledPageCssClass' => 'disabled',
                            'prevPageLabel' => '<i class="bi bi-chevron-left" aria-hidden="true"></i>',
                            'nextPageLabel' => '<i class="bi bi-chevron-right" aria-hidden="true"></i>',
                        ],
                    ]) ?>
                </section>
            </div>
        </div>
    </div>
</section>
