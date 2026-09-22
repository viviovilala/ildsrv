<?php
/* @var $this \yii\web\View */
/* @var $content string */

use yii\helpers\Html;
use yii\helpers\Url;
//use app\assets\AppAsset;
use backend\assets_b\AdminLteAsset;
use backend\assets_b\AppAsset as BackendAppAsset;

//AppAsset::register($this);
$asset      = AdminLteAsset::register($this);
BackendAppAsset::register($this);
$baseUrl    = $asset->baseUrl;
$this->registerCss(<<<'CSS'
.panel-primary,
.panel-primary > .panel-heading,
.table-bordered,
.table-bordered > thead > tr > th,
.table-bordered > tbody > tr > td,
.table-bordered > tfoot > tr > td {
  border-color: var(--primary-green) !important;
}
.panel-primary > .panel-heading {
  color: #fff !important;
  background: var(--primary-green) !important;
  background-color: var(--primary-green) !important;
}
.box.box-solid.box-primary > .box-header {
  color: #fff !important;
  background: var(--primary-green) !important;
  background-color: var(--primary-green) !important;
}
.grid-view .table > thead > tr > th,
.grid-view .table > tbody > tr > td,
.grid-view .table > tfoot > tr > td,
.grid-view .table > tbody + tbody,
.grid-view .table > tbody + tbody > tr:first-child > td {
  border-color: var(--primary-green) !important;
}
.grid-view .table > thead > tr > th,
.grid-view .table a {
  color: var(--primary-green) !important;
}
.grid-view .table > thead > tr:not(.filters) > th {
  background: var(--soft-green) !important;
  color: var(--primary-green) !important;
  vertical-align: middle;
}
.grid-view .table > thead > tr.filters > td {
  background: #f8f6ef !important;
  vertical-align: middle;
}
CSS
);

?>
<?php $this->beginPage() ?>
<!DOCTYPE html>
<html lang="<?= Yii::$app->language ?>">
<head>
    <meta charset="<?= Yii::$app->charset ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?= Html::csrfMetaTags() ?>
    <title><?= Html::encode($this->title) ?></title>
    <?php $this->head() ?>
</head>
<body class="hold-transition skin-red sidebar-mini">
<?php $this->beginBody() ?>

<div class="wrapper">
    <?= $this->render('header.php', ['baserUrl' => $baseUrl, 'title'=>Yii::$app->name]) ?>
    <?= $this->render('leftside.php', ['baserUrl' => $baseUrl]) ?>
    <?= $this->render('content.php', ['content' => $content]) ?>
    <?= $this->render('footer.php', ['baserUrl' => $baseUrl]) ?>
    <?= $this->render('rightside.php', ['baserUrl' => $baseUrl]) ?>
</div>

<div id="admin-splash" class="admin-splash" role="status" aria-live="polite">
    <div class="admin-splash__panel">
        <?= Html::img(Url::to('@web/assets_b/img/logo_transition.png'), ['class' => 'admin-splash__logo', 'alt' => 'Logo UPN Veteran Jawa Timur']) ?>
        <h2 class="admin-splash__title">JDIH UPNVJT</h2>
        <p class="admin-splash__subtitle">ADMIN PORTAL</p>
    </div>
</div>

<!--footer class="footer">
    <div class="container">
        <p class="pull-left">&copy; My Company <?//= date('Y') ?></p>

        <p class="pull-right"><?//= Yii::powered() ?></p>
    </div>
</footer-->

<?php $this->endBody() ?>
<script>
  (function () {
    var splash = document.getElementById('admin-splash');
    if (!splash) {
      return;
    }
    var splashKey = 'jdih-upnvjt-admin-splash-shown';
    if (window.sessionStorage && window.sessionStorage.getItem(splashKey)) {
      splash.classList.add('is-hidden');
      return;
    }
    window.addEventListener('load', function () {
      window.setTimeout(function () {
        splash.classList.add('is-hidden');
        if (window.sessionStorage) {
          window.sessionStorage.setItem(splashKey, '1');
        }
      }, 420);
    });
  }());
</script>
</body>
</html>
<?php $this->endPage() ?>
