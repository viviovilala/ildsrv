# Release Notes - JDIH UPNVJT (branch `release/jdih-final-acceptance`)

Tanggal: 2026-12-20
Base: `origin/main` (`https://github.com/viviovilala/ildsrv.git`)
Branch rilis: `release/jdih-final-acceptance` (PR ke `main`, tanpa auto-merge)

## Ringkasan

Rilis ini membawa hasil review dan acceptance JDIH UPNVJT di atas tip
`origin/main` yang sudah diverifikasi. Karena riwayat lokal tidak berbagi commit
dengan `origin/main`, perubahan diterapkan sebagai diff yang direview
(`git apply --3way`) - bukan merge riwayat dan bukan force push. Seluruh aset
dan pekerjaan yang sudah ada di remote dipertahankan.

## Perubahan utama

### Aplikasi (frontend/backend/common)

- Katalog tunggal `/dokumen/index`; aksi katalog lama (12 aksi) diarahkan 301
  dengan filter dipertahankan; `/berita/index.php` menjadi stub 404.
- Metadata canonical/description/OG/Twitter bersumber tunggal di layout.
- Penyimpanan dokumen terpusat (`DocumentStorage`) dengan penolakan traversal
  dan symlink; unduhan lewat `SafeDownload` yang memvalidasi base directory,
  ekstensi, dan kepemilikan lampiran.
- Kontrol publik dokumen (`SiridumPublic`): hanya dokumen yang dipublikasikan
  dan tidak dibatasi yang bisa diakses, dicari, diringkas, atau dikutip.
- Rate limit AI di level database (fail closed bila tidak bisa mencatat).
- Aset offline: font Inter lokal dan Chart.js 2.9.4 lokal (tanpa CDN).

### Layanan AI (`ai-service/`)

- Hybrid retrieval (FTS + pgvector + RRF), RAG dengan sitasi `[S#]`,
  abstention (`insufficient_evidence`), dan ringkasan bergrounding.
- Guard fail-closed: lampiran terbatas tidak pernah diindeks
  (`index_document()` + `has_restricted_annex()`).
- Degradasi aman saat Ollama tidak tersedia: `degraded`/error code aman,
  tidak ada stack trace atau detail konfigurasi yang bocor.
- Mount PDF read-only dari `frontend/web/uploads/dokumen`.

### Deployment & operasi

- Skrip LXC native (`scripts/lxc/`, 10 skrip + `_common.sh`) dengan vhost yang
  menolak unduhan statis lampiran dan trik path-info, pembuatan file bootstrap
  lewat `php init`, dan penolakan nama host Docker di `pre-deploy.sh`.
- Migrasi tambahan bersifat aditif (8 migrasi baru, tanpa bentrok nama dengan
  107 migrasi remote).

### Tes & dokumentasi

- Suite Codeception terisolasi: `OK (127 tests, 571 assertions)`, 0 skip.
- Blackbox HTTP: 31/31 PASS (skrip LXC `scripts/lxc/blackbox-test.sh`).
- Dokumentasi: acceptance report, blackbox report/cases, evaluasi IR/RAG,
  deployment LXC, release checklist/rollback.

## Putaran final 2026-12-27

- **11 controller backend tanpa view** direkonsiliasi: 1 alias
  (`DokumenController` -> `/peraturan/*`), 10 pensiun (3 granted -> `410 Gone`,
  7 ungranted -> `403`, otorisasi dijalankan lebih dulu). Detail:
  `testing/acceptance/backend-route-inventory.md`.
- **Halaman error** sekarang menampilkan status sebenarnya (403/404/410/500)
  dan tidak lagi gagal saat `homeUrl` berupa array.
- **Status ekstraksi**: 938 baris `failed/OllamaError` adalah artefak
  ketersediaan Ollama, bukan kegagalan ekstraksi. `ai-service/app/ingest.py`
  memisahkan tahap embedding dan `_record_error()` tidak lagi menimpa
  `restricted`/`ready`/`metadata_only`.
- **AI / IR / RAG**: `accept_ai.py` 36/0/0 (generation aktif), `accept_semantic.py`
  11/0, `test_ingest_status.py` 6/0; evaluasi IR held-out: all-queries
  R@1 0.800 / R@5 1.000 / MRR 0.900 / nDCG@10 0.895.
- **Keamanan dependensi**: `yiisoft/yii2` 2.0.55 -> 2.0.56 (menutup 11 advisory
  termasuk bypass `AccessControl`/`VerbFilter` dan session fixation),
  `setasign/fpdi` 2.6.8 -> 2.6.12, `symfony/mailer|mime|yaml` naik ke 8.1.15/8.2.2.
  Advisory: 30 / 8 paket -> 2 / 1 paket (dev-only `yiisoft/yii2-gii`).
  Detail: `docs/SECURITY_FINDINGS.md`.
- **Tombol Tanya AI**: dinaikkan di atas footer saat footer terlihat
  (`--jdih-ai-float-lift`), tidak pernah disembunyikan; 44x44 dari 900px ke bawah.
- **Drill LXC**: update instalasi lama 33/0, recovery/rollback 16/0, selftest 27/27.
- **Sweep 6 viewport**: 30/30 cek per viewport; kontras 201 node, 0 di bawah AA.

## Hal yang sengaja TIDAK disertakan

`.env` dan rahasia, dump SQL/backup, PDF/upload, ekspor OCR/embedding, log,
cache, artefak build, dan screenshot dokumen terbatas.

## Verifikasi

Lihat `docs/RELEASE_CHECKLIST.md` untuk perintah dan hasil pemeriksaan tree
rilis (lint PHP/Python, `composer validate`, `bash -n`, suite terisolasi).
