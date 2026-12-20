<?php
use backend\assets_b\SkeletonAsset;
use common\widgets\LoadingSkeleton;
use yii\helpers\Url;

SkeletonAsset::register($this);
?>
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Tren Kunjungan (30 Hari)</h3>
    </div>
    <div class="card-body">
        <?= LoadingSkeleton::widget([
            'variant' => 'chart',
            'id' => 'visitor-trend-host',
            'label' => 'Memuat tren kunjungan',
            // No data-skeleton-source: jdih-async.js must not auto-fetch.
            // The chart script below performs the single request and draws it.
        ]) ?>
        <canvas id="visitorTrendChart" height="120" aria-label="Grafik tren kunjungan 30 hari" role="img" hidden></canvas>
        <noscript>
            <p class="text-muted mb-0">Grafik memerlukan JavaScript. Data kunjungan tetap tersedia pada tabel di atas.</p>
        </noscript>
    </div>
</div>
<?php
$chartUrl = Url::to(['/visitor-report/ajax-chart']);
$chartJsUrl = \yii\helpers\Json::htmlEncode($chartUrl);
// Chart.js is optional (CDN). When it is unavailable the skeleton reports a
// clear error state instead of spinning forever; retry is the user's choice.
$this->registerJs(<<<JS
(function () {
    var host = document.getElementById('visitor-trend-host');
    if (!host) { return; }
    var url = {$chartJsUrl};
    var started = false;

    function render() {
        if (started) { return; } // never duplicate the request
        started = true;
        var canvas = document.getElementById('visitorTrendChart');
        if (typeof window.Chart === 'undefined') {
            window.JdihAsync.setState(host, 'error', 'Grafik tidak dapat dimuat (pustaka Chart.js tidak tersedia).');
            return;
        }
        host.setAttribute('aria-busy', 'true');
        host.setAttribute('data-skeleton-state', 'pending');
        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (res) { if (!res.ok) { throw new Error('HTTP ' + res.status); } return res.json(); })
            .then(function (data) {
                canvas.hidden = false;
                new window.Chart(canvas, { type: 'line', data: data, options: { responsive: true } });
                window.JdihAsync.setState(host, 'success', '');
            })
            .catch(function () {
                window.JdihAsync.setState(host, 'error', 'Gagal memuat grafik kunjungan.');
            });
    }

    document.addEventListener('DOMContentLoaded', render);
    // Retry is a user action and re-runs the same single request.
    var retry = host.querySelector('.jdih-skeleton__error button');
    if (retry) { retry.addEventListener('click', function () { started = false; render(); }); }
})();
JS);
