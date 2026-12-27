<?php

/* @var $this yii\web\View */
/* @var $name string */
/* @var $message string */
/* @var $exception Exception */

use yii\helpers\Html;
use yii\web\HttpException;

$this->title = $name;

// An error page that always prints "404 Page not found" is wrong for every
// other status this application can produce: 403 (authorization), 405 (method
// not allowed), 410 (retired route). Use the real status code and the real
// message so the page does not send the reader looking for the wrong problem.
$statusCode = ($exception instanceof HttpException && $exception->statusCode)
    ? (int) $exception->statusCode
    : 500;
$heading = $statusCode === 410
    ? 'Halaman ini sudah tidak tersedia.'
    : ($statusCode === 403
        ? 'Anda tidak memiliki akses ke halaman ini.'
        : ($statusCode === 404
            ? 'Halaman yang Anda cari tidak ditemukan.'
            : 'Terjadi kesalahan saat memproses permintaan Anda.'));

// `homeUrl` is configured as a route array (`['site/index']`) in
// backend/config/main.php, so it cannot be printed directly: Html::encode()
// on an array raises "Array to string conversion" and turns a normal 403 into
// a broken error page. Resolve it through the URL manager when it is an array,
// and fall back to a literal path when it is a string or empty.
$homeUrl = Yii::$app->homeUrl;
if (is_array($homeUrl)) {
    $homeUrl = Yii::$app->getUrlManager()->createUrl($homeUrl);
}
if (!is_string($homeUrl) || $homeUrl === '') {
    $homeUrl = '/backend/site/index';
}

// `$message` is a string from ErrorAction, but a custom exception can carry a
// structured payload. Never let the error page itself raise.
$messageText = is_string($message) ? $message : '';
?>
<section class="content">
      <div class="error-page">
        <h2 class="headline text-yellow"> <?= Html::encode((string) $statusCode) ?></h2>

        <div class="error-content">
          <h3><i class="fa fa-warning text-yellow"></i> <?= Html::encode($heading) ?></h3>

          <p>
            <?= nl2br(Html::encode($messageText !== '' ? $messageText : $heading)) ?>
          </p>
          <p>
            Anda dapat <a href="<?= Html::encode($homeUrl) ?>">kembali ke dashboard</a>
            atau menggunakan menu di sisi kiri.
          </p>
        </div>
        <!-- /.error-content -->
      </div>
      <!-- /.error-page -->
    </section>
