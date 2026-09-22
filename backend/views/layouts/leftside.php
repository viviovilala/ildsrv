<?php

use yii\helpers\Html;
use common\components\FrontendFeature;

$brandLogo = Yii::getAlias('@web') . '/assets_b/img/logo-upn.png';
$newsEnabled = FrontendFeature::isEnabled(FrontendFeature::NEWS);
$controllerId = Yii::$app->controller->id;
$actionId = Yii::$app->controller->action->id;
$this->registerCss('.news-feature-toggle{padding:8px 15px 10px 38px;color:#d5e6d7;font-size:11px}.news-feature-toggle form{display:flex;align-items:center;justify-content:space-between;gap:8px}.news-feature-toggle label{margin:0;font-weight:400}.news-feature-toggle input{accent-color:#36a269}');
?>

<aside class="main-sidebar">
    <section class="sidebar">
        <div class="jdih-sidebar-brand"><img src="<?= Html::encode($brandLogo) ?>" alt="JDIH UPNVJT"><div><strong>JDIH UPNVJT</strong><small>Admin Portal</small></div></div>
        <div class="jdih-sidebar-section">Main Navigation</div>
        <ul class="sidebar-menu jdih-sidebar-menu">
            <li class="<?= $controllerId === 'site' && $actionId === 'index' ? 'active' : '' ?>"><?= Html::a('<i class="fa fa-th-large"></i> <span>Dashboard</span>', ['/site/index']) ?></li>
            <li class="<?= in_array($controllerId, ['peraturan', 'dokumen'], true) ? 'active' : '' ?>"><?= Html::a('<i class="fa fa-gavel"></i> <span>Dokumen Hukum</span>', ['/peraturan/index']) ?></li>
            <li class="<?= $controllerId === 'catatan-verifikasi' ? 'active' : '' ?>"><?= Html::a('<i class="fa fa-shield"></i> <span>Verifikasi</span>', ['/catatan-verifikasi/index']) ?></li>
            <li class="<?= $controllerId === 'circulation' ? 'active' : '' ?>"><?= Html::a('<i class="fa fa-exchange"></i> <span>Sirkulasi</span>', ['/circulation/index']) ?></li>
            <li class="<?= $controllerId === 'berita' ? 'active' : '' ?>">
                <?= Html::a('<i class="fa fa-newspaper-o"></i> <span>Berita</span>', ['/berita/index']) ?>
                <div class="news-feature-toggle">
                    <?= Html::beginForm(['/berita/toggle-news'], 'post') ?>
                    <label for="news-feature-enabled">Tampilkan di publik</label>
                    <?= Html::checkbox('enabled', $newsEnabled, ['id' => 'news-feature-enabled', 'value' => '1', 'onchange' => 'this.form.submit()']) ?>
                    <?= Html::endForm() ?>
                </div>
            </li>
            <li class="<?= $controllerId === 'laporan' ? 'active' : '' ?>"><?= Html::a('<i class="fa fa-file-text-o"></i> <span>Laporan</span>', ['/laporan/koleksi']) ?></li>
            <li class="<?= in_array($controllerId, ['tipe-dokumen', 'bahasa', 'bidang-hukum', 'urusan-pemerintahan'], true) ? 'active' : '' ?>"><?= Html::a('<i class="fa fa-database"></i> <span>Master Data</span>', ['/tipe-dokumen/index']) ?></li>
            <li class="<?= $controllerId === 'admin' ? 'active' : '' ?>"><?= Html::a('<i class="fa fa-lock"></i> <span>Akses Kontrol</span>', ['/admin/assignment/index']) ?></li>
        </ul>
        <ul class="sidebar-menu jdih-sidebar-menu jdih-sidebar-menu--bottom">
            <li class="<?= $controllerId === 'visitor-report' ? 'active' : '' ?>"><?= Html::a('<i class="fa fa-line-chart"></i> <span>Statistik Pengunjung</span>', ['/visitor-report/index']) ?></li>
            <li class="<?= $controllerId === 'survey-kepuasan' ? 'active' : '' ?>"><?= Html::a('<i class="fa fa-bar-chart"></i> <span>Survey Kepuasan</span>', ['/survey-kepuasan/index']) ?></li>
            <li><?= Html::a('<i class="fa fa-sign-out"></i> <span>Keluar</span>', ['/site/logout'], ['data-method' => 'post']) ?></li>
        </ul>
    </section>
</aside>
