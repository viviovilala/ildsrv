<?php
use yii\helpers\Html;
use yii\helpers\Url;

frontend\assets\JdihUiAsset::register($this);

$this->title = 'Tanya AI JDIH';
$q = $q ?? '';
$id = (int) ($id ?? 0);
$mode = $mode ?? 'search';
$results = $results ?? [];
$answer = $answer ?? null;
$summary = $summary ?? null;
$error = $error ?? null;
$status = $status ?? null;
$meta = $meta ?? null;
$degraded = $degraded ?? false;
$current = $current ?? null;
// YUPI avatar for assistant replies (same local asset as the launcher).
$yupiAvatarUrl = Url::to('@web/frontend/assets/img/yupi/yupi-avatar-128.webp');

$statusLabel = [
    'ok' => ['Terverifikasi dari sumber', 'ok'],
    'degraded' => ['Mode terbatas (model nonaktif)', 'warn'],
    'insufficient_evidence' => ['Bukti tidak mencukupi', 'warn'],
    'metadata_only' => ['Hanya metadata', 'info'],
    'not_found' => ['Tidak ditemukan', 'danger'],
][$status] ?? null;

// Inline [S#] citations become links only when the matching source exists.
// Safe inline **bold** markdown is rendered after HTML-encoding all raw text.
$cite = static function (string $text, array $sources): string {
    $safe = Html::encode($text);
    $safe = preg_replace('/\*\*([^*\r\n]+?)\*\*/u', '<strong>$1</strong>', $safe) ?? $safe;
    $map = [];
    foreach ($sources as $s) {
        $sid = preg_replace('/\D/', '', (string) ($s['source_id'] ?? ''));
        if ($sid !== '') {
            $map['[S' . $sid . ']'] = '<a class="ai-cite" href="#source-S' . $sid . '">[S' . $sid . ']</a>';
        }
    }
    $html = $map ? strtr($safe, $map) : $safe;
    return nl2br($html);
};

$formatNumber = static function ($num): string {
    $clean = trim((string) $num);
    if ($clean === '') {
        return '';
    }
    return preg_match('/^(?:no\.?|nomor)\b/iu', $clean) ? $clean : 'No. ' . $clean;
};

$hasQuery = ($q !== '' || $id > 0);
$campusImage = Url::to('@web/images/campus/campus-rektorat-desktop.jpg');
$modeLabel = ['search' => 'Cari Dokumen', 'chat' => 'Tanya Dokumen', 'summary' => 'Ringkas Naskah'][$mode] ?? 'Cari Dokumen';
$submitLabel = ['search' => 'Cari Dokumen', 'chat' => 'Kirim Pertanyaan', 'summary' => 'Buat Ringkasan'][$mode] ?? 'Cari Dokumen';
?>
<section class="jdih-ai">
  <div class="container" style="max-width:1120px">

    <header class="ai-hero" style="background-image: linear-gradient(90deg, rgba(11,46,22,.95) 0%, rgba(11,46,22,.84) 55%, rgba(16,56,31,.68) 100%), url('<?= Html::encode($campusImage) ?>');">
      <p class="ai-hero__crumb"><a href="<?= Url::to(['/site/index']) ?>">Beranda</a><span>›</span>Asisten AI</p>
      <p class="ai-hero__eyebrow">Asisten Riset Hukum</p>
      <h1>Tanya AI JDIH</h1>
      <p>Asisten riset hukum berbasis dokumen resmi UPN Veteran Jawa Timur. Telusuri peraturan, keputusan, dan naskah hukum yang telah dipublikasikan.</p>
    </header>

    <ul class="nav ai-modes" role="tablist" aria-label="Mode penelitian">
      <li role="presentation">
        <button class="nav-link <?= $mode === 'search' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#pane-search" type="button" role="tab" aria-selected="<?= $mode === 'search' ? 'true' : 'false' ?>" aria-controls="pane-search"><i class="bi bi-search" aria-hidden="true"></i>Cari Dokumen</button>
      </li>
      <li role="presentation">
        <button class="nav-link <?= $mode === 'chat' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#pane-chat" type="button" role="tab" aria-selected="<?= $mode === 'chat' ? 'true' : 'false' ?>" aria-controls="pane-chat"><i class="bi bi-chat-dots" aria-hidden="true"></i>Tanya Dokumen</button>
      </li>
      <li role="presentation">
        <button class="nav-link <?= $mode === 'summary' ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#pane-summary" type="button" role="tab" aria-selected="<?= $mode === 'summary' ? 'true' : 'false' ?>" aria-controls="pane-summary"><i class="bi bi-file-earmark-text" aria-hidden="true"></i>Ringkas Naskah</button>
      </li>
    </ul>

    <?php if ($current): ?>
      <div class="ai-context">
        <i class="bi bi-bookmark-check" aria-hidden="true"></i>
        <span>Konteks dokumen: <strong><?= Html::encode($current['judul']) ?></strong><?= $current['nomor_peraturan'] ? ' · ' . Html::encode($current['nomor_peraturan']) : '' ?></span>
        <?= Html::a('Hapus konteks', ['/ai/index', 'mode' => $mode], ['class' => '']) ?>
      </div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div class="ai-alert ai-alert--warn" role="alert"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span><?= Html::encode($error) ?></span></div>
    <?php endif; ?>

    <div class="tab-content">
      <?php // Async-state region for the real AI POST: it is hidden while idle
            // and only animates while the form is submitting. Server-rendered
            // answers are never hidden behind it. ?>
      <?= \common\widgets\LoadingSkeleton::widget([
          'variant' => 'ai',
          'rows' => 3,
          'label' => 'Menunggu jawaban asisten',
          'id' => 'ai-loading-host',
          'options' => ['data-skeleton-label' => 'Memproses pertanyaan'],
      ]) ?>
      <!-- SEARCH -->
      <div class="tab-pane fade <?= $mode === 'search' ? 'show active' : '' ?>" id="pane-search" role="tabpanel" aria-labelledby="tab-search">
        <?= Html::beginForm(['/ai/index'], 'post', ['class' => 'ai-composer', 'data-ai-form' => '1']) ?>
          <div class="ai-composer__body">
            <?= Html::hiddenInput('mode', 'search') ?>
            <?= Html::hiddenInput('id', $id) ?>
            <?= Html::label('Kata kunci, nomor, atau pasal', 'ai-q', ['class' => 'ai-composer__label']) ?>
            <?= Html::textInput('q', $q, ['id' => 'ai-q', 'class' => 'form-control', 'maxlength' => 500, 'placeholder' => 'Contoh: Peraturan Rektor tata naskah dinas 2026']) ?>
          </div>
          <div class="ai-composer__foot">
            <p class="ai-composer__hint">Pencarian mencakup judul, nomor, jenis, tahun, dan teks naskah yang terindeks.</p>
            <div class="ai-composer__actions">
              <?= Html::submitButton('<i class="bi bi-search" aria-hidden="true"></i> Cari Dokumen', ['class' => 'ai-btn ai-btn--primary', 'encode' => false]) ?>
            </div>
          </div>
        <?= Html::endForm() ?>

        <?php if (!$hasQuery): ?>
          <div class="ai-empty">
            <h2 class="ai-empty__title">Mulai penelusuran hukum</h2>
            <p class="ai-empty__text">Masukkan kata kunci, nomor peraturan, atau pasal. Contoh pencarian:</p>
            <ul class="ai-chips">
              <li><button type="button" class="ai-chip" data-ai-example data-ai-target="#ai-q" data-ai-tab="#pane-search">Cari peraturan tentang pelaksanaan wisuda</button></li>
              <li><button type="button" class="ai-chip" data-ai-example data-ai-target="#ai-q" data-ai-tab="#pane-search">Temukan keputusan rektor tahun 2025</button></li>
              <li><button type="button" class="ai-chip" data-ai-example data-ai-target="#ai-q" data-ai-tab="#pane-search">Cari dokumen hukum mengenai kegiatan akademik</button></li>
            </ul>
          </div>
        <?php endif; ?>

        <?php if ($statusLabel || $meta): ?>
          <div class="ai-results-head">
            <h2>Hasil pencarian</h2>
            <span class="ai-results-meta d-flex flex-wrap align-items-center gap-2">
              <?php if ($statusLabel): ?><span class="ai-status ai-status--<?= $statusLabel[1] ?>"><?= Html::encode($statusLabel[0]) ?></span><?php endif; ?>
              <?php if ($meta): ?>leksikal <?= (int)($meta['lexical_n'] ?? 0) ?> · semantik <?= (int)($meta['semantic_n'] ?? 0) ?><?php endif; ?>
            </span>
          </div>
        <?php endif; ?>

        <?php if ($results): ?>
          <ul class="ai-doc-list">
          <?php foreach ($results as $i => $r): ?>
            <?php $url = is_array($r['url'] ?? null) ? $r['url'] : ['/dokumen/view', 'id' => (int) $r['document_id']]; ?>
            <li class="ai-doc">
              <div class="ai-doc__top">
                <span class="ai-doc__rank" aria-hidden="true"><?= (int) ($r['rank'] ?? $i + 1) ?></span>
                <div class="ai-doc__head">
                  <h3 class="ai-doc__title"><?= Html::a(Html::encode($r['title'] ?? 'Dokumen'), $url) ?></h3>
                  <p class="ai-doc__meta">
                    <?php if (!empty($r['type'])): ?><span><?= Html::encode($r['type']) ?></span><?php endif; ?>
                    <?php if (!empty($r['number'])): ?><span><?= Html::encode($formatNumber($r['number'])) ?></span><?php endif; ?>
                    <?php if (!empty($r['year'])): ?><span><?= Html::encode($r['year']) ?></span><?php endif; ?>
                    <?php if (!empty($r['legal_status'])): ?><span><?= Html::encode($r['legal_status']) ?></span><?php endif; ?>
                    <?php if (!empty($r['is_metadata_only'])): ?><span class="ai-tag ai-tag--meta"><i class="bi bi-database" aria-hidden="true"></i>Metadata</span><?php endif; ?>
                    <?php if (!empty($r['page_start'])): ?><span>hal. <?= (int) $r['page_start'] ?><?= !empty($r['page_end']) && $r['page_end'] != $r['page_start'] ? '-' . (int) $r['page_end'] : '' ?></span><?php endif; ?>
                  </p>
                  <?php if (!empty($r['excerpt'])): ?><p class="ai-doc__excerpt"><?= Html::encode(mb_substr($r['excerpt'], 0, 320)) ?><?= mb_strlen($r['excerpt']) > 320 ? '…' : '' ?></p><?php endif; ?>
                  <div class="ai-doc__actions">
                    <?= Html::a('<i class="bi bi-eye" aria-hidden="true"></i> Lihat dokumen', $url, ['class' => 'ai-btn ai-btn--ghost', 'encode' => false]) ?>
                    <?= Html::a('<i class="bi bi-chat-dots" aria-hidden="true"></i> Tanya dokumen ini', ['/ai/index', 'id' => (int) $r['document_id'], 'mode' => 'chat'], ['class' => 'ai-btn ai-btn--ghost', 'encode' => false]) ?>
                    <?= Html::a('<i class="bi bi-file-earmark-text" aria-hidden="true"></i> Ringkas', ['/ai/index', 'id' => (int) $r['document_id'], 'mode' => 'summary'], ['class' => 'ai-btn ai-btn--ghost', 'encode' => false]) ?>
                  </div>
                </div>
              </div>
            </li>
          <?php endforeach; ?>
          </ul>
        <?php elseif ($hasQuery): ?>
          <div class="ai-empty">
            <h2 class="ai-empty__title">Tidak ada dokumen yang cocok</h2>
            <p class="ai-empty__text">Tidak ada dokumen publik yang cocok dengan pencarian ini. Coba kata kunci lain, periksa ejaan, atau gunakan nomor peraturan.</p>
            <?= Html::a('Buka katalog dokumen', ['/dokumen/index'], ['class' => 'ai-btn ai-btn--ghost']) ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- CHAT -->
      <div class="tab-pane fade <?= $mode === 'chat' ? 'show active' : '' ?>" id="pane-chat" role="tabpanel" aria-labelledby="tab-chat">
        <?= Html::beginForm(['/ai/index'], 'post', ['class' => 'ai-composer', 'data-ai-form' => '1']) ?>
          <div class="ai-composer__body">
            <?= Html::hiddenInput('mode', 'chat') ?>
            <?= Html::hiddenInput('id', $id) ?>
            <?= Html::label('Pertanyaan Anda', 'ai-chat-q', ['class' => 'ai-composer__label']) ?>
            <?= Html::textarea('q', $q, ['id' => 'ai-chat-q', 'class' => 'form-control', 'maxlength' => 500, 'placeholder' => 'Tanyakan tentang peraturan, keputusan rektor, atau dokumen hukum lainnya...']) ?>
          </div>
          <div class="ai-composer__foot">
            <p class="ai-composer__hint">Jawaban dibatasi pada bukti yang ditemukan. Jika bukti kurang, asisten akan menyatakannya.</p>
            <div class="ai-composer__actions">
              <?= Html::submitButton('<i class="bi bi-send" aria-hidden="true"></i> Kirim Pertanyaan', ['class' => 'ai-btn ai-btn--primary', 'encode' => false]) ?>
              <?= Html::a('Mulai ulang', ['/ai/index', 'mode' => 'chat', 'id' => $id], ['class' => 'ai-btn ai-btn--ghost']) ?>
            </div>
          </div>
        <?= Html::endForm() ?>

        <?php if (!$hasQuery && !$answer): ?>
          <div class="ai-empty">
            <h2 class="ai-empty__title">Tanyakan isi dokumen hukum</h2>
            <p class="ai-empty__text">Pilih dokumen dari hasil pencarian, atau ajukan pertanyaan umum tentang dokumen yang terindeks:</p>
            <ul class="ai-chips">
              <li><button type="button" class="ai-chip" data-ai-example data-ai-target="#ai-chat-q" data-ai-tab="#pane-chat">Apa ketentuan tata naskah dinas yang berlaku?</button></li>
              <li><button type="button" class="ai-chip" data-ai-example data-ai-target="#ai-chat-q" data-ai-tab="#pane-chat">Bagaimana status keberlakuan peraturan rektor terbaru?</button></li>
              <li><button type="button" class="ai-chip" data-ai-example data-ai-target="#ai-chat-q" data-ai-tab="#pane-chat">Syarat apa yang diatur untuk kegiatan akademik?</button></li>
            </ul>
          </div>
        <?php endif; ?>

        <?php if ($answer): ?>
          <?php $sources = $answer['sources'] ?? []; ?>
          <div class="ai-answer-grid<?= $sources ? '' : ' ai-answer-grid--no-sources' ?>">
            <div class="ai-panel">
              <div class="ai-panel__head">
                <h2>Jawaban</h2>
                <?php if ($statusLabel): ?><span class="ai-status ai-status--<?= $statusLabel[1] ?>"><?= Html::encode($statusLabel[0]) ?></span><?php endif; ?>
                <?php if (!empty($answer['retrieval_mode'])): ?><span class="ai-panel__meta"><?= Html::encode($answer['retrieval_mode']) ?></span><?php endif; ?>
              </div>
              <div class="ai-panel__body">
                <div class="ai-assistant">
                  <span class="ai-assistant__avatar" aria-hidden="true">
                    <img src="<?= Html::encode($yupiAvatarUrl ?? '') ?>" alt="" width="32" height="32" decoding="async" onerror="this.parentNode.classList.add('is-fallback')">
                    <i class="bi bi-stars"></i>
                  </span>
                  <span class="ai-assistant__name">YUPI · Asisten JDIH</span>
                </div>
                <div class="ai-answer"><?= $cite((string) ($answer['answer'] ?? ''), $sources) ?></div>
                <?php if (!empty($answer['request_id'])): ?><p class="ai-panel__meta mt-3 mb-0">ID permintaan: <code><?= Html::encode($answer['request_id']) ?></code></p><?php endif; ?>
              </div>
            </div>

            <?php if ($sources): ?>
              <aside class="ai-panel" aria-label="Sumber jawaban">
                <div class="ai-panel__head">
                  <h2>Sumber</h2>
                  <span class="ai-panel__meta"><?= count($sources) ?> rujukan</span>
                </div>
                <div class="ai-panel__body">
                  <ol class="ai-sources">
                  <?php foreach ($sources as $s): ?>
                    <?php $sid = Html::encode($s['source_id'] ?? ''); ?>
                    <li class="ai-source" id="source-<?= $sid ?>">
                      <div class="ai-source__top">
                        <span class="ai-source__id"><?= $sid ?></span>
                        <h3 class="ai-source__title"><?= Html::a(Html::encode($s['title'] ?? 'Dokumen'), ['/dokumen/view', 'id' => (int) ($s['document_id'] ?? 0)]) ?></h3>
                      </div>
                      <p class="ai-source__meta">
                        <?php if (!empty($s['type'])): ?><span><?= Html::encode($s['type']) ?></span><?php endif; ?>
                        <?php if (!empty($s['number'])): ?><span><?= Html::encode($formatNumber($s['number'])) ?></span><?php endif; ?>
                        <?php if (!empty($s['year'])): ?><span><?= Html::encode($s['year']) ?></span><?php endif; ?>
                        <?php if (!empty($s['page_start'])): ?><span>hal. <?= (int) $s['page_start'] ?><?= !empty($s['page_end']) && $s['page_end'] != $s['page_start'] ? '-' . (int) $s['page_end'] : '' ?></span><?php endif; ?>
                        <?php if (!empty($s['is_metadata_only'])): ?><span class="ai-tag ai-tag--meta">Metadata</span><?php endif; ?>
                      </p>
                      <?php if (!empty($s['excerpt'])): ?><p class="ai-source__excerpt"><?= Html::encode(mb_substr($s['excerpt'], 0, 200)) ?>…</p><?php endif; ?>
                      <div class="ai-source__actions">
                        <?= Html::a('<i class="bi bi-file-earmark-text" aria-hidden="true"></i> Detail dokumen', ['/dokumen/view', 'id' => (int) ($s['document_id'] ?? 0)]) ?>
                        <?= Html::a('<i class="bi bi-chat-dots" aria-hidden="true"></i> Tanya', ['/ai/index', 'id' => (int) ($s['document_id'] ?? 0), 'mode' => 'chat']) ?>
                        <?= Html::a('<i class="bi bi-file-earmark-text" aria-hidden="true"></i> Ringkas', ['/ai/index', 'id' => (int) ($s['document_id'] ?? 0), 'mode' => 'summary']) ?>
                      </div>
                    </li>
                  <?php endforeach; ?>
                  </ol>
                </div>
              </aside>
            <?php endif; ?>
          </div>
          <p class="ai-disclaimer"><i class="bi bi-info-circle" aria-hidden="true"></i><span>Jawaban AI dapat keliru. Selalu verifikasi pada dokumen resmi dan status hukum terkini.</span></p>
        <?php endif; ?>
      </div>

      <!-- SUMMARY -->
      <div class="tab-pane fade <?= $mode === 'summary' ? 'show active' : '' ?>" id="pane-summary" role="tabpanel" aria-labelledby="tab-summary">
        <?= Html::beginForm(['/ai/index'], 'post', ['class' => 'ai-composer', 'data-ai-form' => '1']) ?>
          <div class="ai-composer__body">
            <?= Html::hiddenInput('mode', 'summary') ?>
            <?= Html::label('Dokumen yang diringkas', 'ai-summary-id', ['class' => 'ai-composer__label']) ?>
            <?= Html::input('number', 'id', $id ?: '', ['id' => 'ai-summary-id', 'class' => 'form-control', 'min' => 1, 'placeholder' => 'Masukkan ID dokumen publik']) ?>
          </div>
          <div class="ai-composer__foot">
            <p class="ai-composer__hint">Ringkasan mencakup seluruh bagian dokumen yang terindeks. Dokumen tanpa naskah lengkap hanya menampilkan metadata.</p>
            <div class="ai-composer__actions">
              <?= Html::submitButton('<i class="bi bi-file-earmark-text" aria-hidden="true"></i> Buat Ringkasan', ['class' => 'ai-btn ai-btn--primary', 'encode' => false]) ?>
            </div>
          </div>
        <?= Html::endForm() ?>

        <?php if (!$hasQuery && !$summary): ?>
          <div class="ai-empty">
            <h2 class="ai-empty__title">Ringkas satu naskah</h2>
            <p class="ai-empty__text">Buka dokumen dari katalog, lalu pilih "Ringkas" pada dokumen tersebut, atau masukkan ID dokumen publik di atas.</p>
            <?= Html::a('Buka katalog dokumen', ['/dokumen/index'], ['class' => 'ai-btn ai-btn--ghost']) ?>
          </div>
        <?php endif; ?>

        <?php if ($summary): ?>
          <?php $sumSources = $summary['sources'] ?? []; ?>
          <div class="ai-answer-grid<?= $sumSources ? '' : ' ai-answer-grid--no-sources' ?>">
            <div class="ai-panel">
              <div class="ai-panel__head">
                <h2>Ringkasan</h2>
                <?php if ($statusLabel): ?><span class="ai-status ai-status--<?= $statusLabel[1] ?>"><?= Html::encode($statusLabel[0]) ?></span><?php endif; ?>
                <?php if (!empty($summary['coverage'])): ?><span class="ai-panel__meta">cakupan <?= Html::encode($summary['coverage']) ?></span><?php endif; ?>
              </div>
              <div class="ai-panel__body">
                <div class="ai-assistant">
                  <span class="ai-assistant__avatar" aria-hidden="true">
                    <img src="<?= Html::encode($yupiAvatarUrl ?? '') ?>" alt="" width="32" height="32" decoding="async" onerror="this.parentNode.classList.add('is-fallback')">
                    <i class="bi bi-stars"></i>
                  </span>
                  <span class="ai-assistant__name">YUPI · Asisten JDIH</span>
                </div>
                <div class="ai-answer"><?= $cite((string) ($summary['summary'] ?? ''), $sumSources) ?></div>
              </div>
            </div>

            <?php if ($sumSources): ?>
              <aside class="ai-panel" aria-label="Sumber ringkasan">
                <div class="ai-panel__head">
                  <h2>Sumber</h2>
                  <span class="ai-panel__meta"><?= count($sumSources) ?> rujukan</span>
                </div>
                <div class="ai-panel__body">
                  <ol class="ai-sources">
                  <?php foreach ($sumSources as $s): ?>
                    <?php $sid = Html::encode($s['source_id'] ?? ''); ?>
                    <li class="ai-source" id="source-<?= $sid ?>">
                      <div class="ai-source__top">
                        <span class="ai-source__id"><?= $sid ?></span>
                        <h3 class="ai-source__title"><?= Html::a(Html::encode($s['title'] ?? 'Dokumen'), ['/dokumen/view', 'id' => (int) ($s['document_id'] ?? 0)]) ?></h3>
                      </div>
                      <p class="ai-source__meta">
                        <?php if (!empty($s['page_start'])): ?><span>hal. <?= (int) $s['page_start'] ?></span><?php endif; ?>
                        <?php if (!empty($s['is_metadata_only'])): ?><span class="ai-tag ai-tag--meta">Metadata</span><?php endif; ?>
                      </p>
                      <div class="ai-source__actions">
                        <?= Html::a('<i class="bi bi-file-earmark-text" aria-hidden="true"></i> Detail dokumen', ['/dokumen/view', 'id' => (int) ($s['document_id'] ?? 0)]) ?>
                      </div>
                    </li>
                  <?php endforeach; ?>
                  </ol>
                </div>
              </aside>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <p class="ai-disclaimer mt-4"><i class="bi bi-shield-check" aria-hidden="true"></i><span>JDIH UPN Veteran Jawa Timur · AI bukan nasihat hukum. Keputusan hukum tetap merujuk pada dokumen resmi.</span></p>
  </div>
</section>
<?php
$this->registerJs(<<<JS
(function () {
  var form = document.querySelector('[data-ai-form]');
  document.querySelectorAll('[data-ai-example]').forEach(function (chip) {
    chip.addEventListener('click', function () {
      var target = document.querySelector(chip.getAttribute('data-ai-target'));
      var tabSel = chip.getAttribute('data-ai-tab');
      if (tabSel) {
        var tabBtn = document.querySelector('[data-bs-target="' + tabSel + '"]');
        if (tabBtn && window.bootstrap && window.bootstrap.Tab) {
          window.bootstrap.Tab.getOrCreateInstance(tabBtn).show();
        }
      }
      if (target) {
        target.value = chip.textContent.trim();
        target.focus();
        if (target.setSelectionRange) { target.setSelectionRange(target.value.length, target.value.length); }
      }
    });
  });
  document.querySelectorAll('[data-ai-form]').forEach(function (f) {
    f.addEventListener('submit', function () {
      var btn = f.querySelector('button[type="submit"]');
      if (btn) {
        btn.disabled = true;
        btn.classList.add('is-busy');
        var original = btn.innerHTML;
        btn.setAttribute('data-original', original);
        btn.innerHTML = '<i class="bi bi-hourglass-split" aria-hidden="true"></i> Memproses...';
      }
      // Show the skeleton only while the real POST is in flight. The form is
      // submitted once (no duplicated AI request); the response replaces it.
      var host = document.getElementById('ai-loading-host');
      if (host) {
        host.setAttribute('aria-busy', 'true');
        host.setAttribute('data-skeleton-state', 'pending');
      }
    });
  });
})();
JS);