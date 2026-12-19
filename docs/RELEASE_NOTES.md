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

- Suite Codeception terisolasi: `OK (110 tests, 468 assertions)`, 0 skip.
- Blackbox HTTP: 96/96 PASS (termasuk BB-32 yang disimulasikan terisolasi).
- Dokumentasi: acceptance report, blackbox report/cases, evaluasi IR/RAG,
  deployment LXC, release checklist/rollback.

## Hal yang sengaja TIDAK disertakan

`.env` dan rahasia, dump SQL/backup, PDF/upload, ekspor OCR/embedding, log,
cache, artefak build, dan screenshot dokumen terbatas.

## Verifikasi

Lihat `docs/RELEASE_CHECKLIST.md` untuk perintah dan hasil pemeriksaan tree
rilis (lint PHP/Python, `composer validate`, `bash -n`, suite terisolasi).
