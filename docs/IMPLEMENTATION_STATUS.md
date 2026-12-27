# IMPLEMENTATION STATUS - JDIH UPNVJT (ildis_prod)

Last updated: 2026-12-27 (putaran rilis final: rekonsiliasi rute, AI/IR/RAG, keamanan, drill LXC)
Primary target: `C:\laragon\www\ildis_prod` - Local: `http://localhost:18080` (Docker Desktop, PowerShell 5.1)
DB: `siridum` (container `ildis-prod-postgres`, user `ildis`)
Release worktree: `integration-2026-12-26` (branch `integration/release-2026-12-26`, sinkron dengan `origin/release/jdih-final-acceptance`, PR #4)
Status release: perubahan putaran ini ada di worktree; commit + push ke branch rilis belum dilakukan saat dokumen ini ditulis.

## Ringkasan terverifikasi (2026-12-27, angka nyata dari eksekusi)

| Area | Hasil | Bukti |
|---|---|---|
| Suite terisolasi (Codeception) | **127 tes, 571 asersi, OK (exit 0)** | `testing/run-tests.ps1` (Docker), termasuk 6 tes baru `ErrorPageStatusTest` |
| Acceptance AI / IR / RAG | **36/0/0** `accept_ai.py` (generation aktif), **11/0** `accept_semantic.py`, **6/0** `test_ingest_status.py` | `testing/acceptance/run-acceptance-ai.ps1` |
| Evaluasi IR held-out (embedding kueri nyata) | all-queries R@1 0.800 / R@5 1.000 / MRR 0.900 / nDCG@10 0.895; held-out n=8 R@1 0.625 / R@5 1.000 / P@5 0.350 / MRR 0.8125 / nDCG@10 0.851; abstention 3/3; p50 0.045s | `docs/IR_EVALUATION.md`, `docs/ir_eval_heldout_raw.json` |
| 11 controller backend tanpa view | 1 alias + 10 pensiun; 3 granted -> 410, 7 ungranted -> 403; route suite 28/0, alias-denial 6/0, `check-views.php` 49+1+10+0 | `testing/acceptance/backend-route-inventory.md` |
| Acceptance backend terautentikasi | admin 16/0, tanpa role 10/0, pustakawan CRUD 8/0 | stack terisolasi (port 18082) |
| Privasi lampiran | 5181/5182/5183/5191 preview+download 404 tanpa byte PDF; 5187 200 `application/pdf`; AI `has_file` false/true sesuai | probe live 18080 |
| Blackbox HTTP (LXC) | **31 PASS / 0 FAIL** | `scripts/lxc/blackbox-test.sh --url http://localhost:18080` |
| Sweep 6 viewport | **30/30 cek lulus di tiap viewport** (termasuk `float-hides-nothing`, `no-console-errors`, `tap-targets`) | `testing/e2e/viewport-sweep.mjs` di 18082 |
| Splash / reduced motion / storage / no-JS | **7/7 PASS** | `testing/e2e/splash-states.mjs` |
| Kontras WCAG 2.2 AA | **201 node teks, 0 di bawah AA** | `testing/e2e/contrast-check.mjs` |
| Selftest skrip LXC (Debian 12) | **27 tes, 27 lulus, 0 gagal** | `scripts/lxc/selftest-linux.sh` |
| Drill update instalasi lama | **33 pass / 0 fail** | `testing/acceptance/lxc-update-drill.sh` |
| Drill recovery / rollback | **16 pass / 0 fail** | `testing/acceptance/lxc-recovery-drill.sh` |
| Keamanan dependensi | **30 advisory / 8 paket -> 2 advisory / 1 paket (dev-only)**; `yiisoft/yii2` 2.0.55 -> 2.0.56 | `composer audit`, `docs/SECURITY_FINDINGS.md` |
| Lint PHP / Python / composer | 493 file PHP bersih / 8 file Python parse / `composer.json` valid | eksekusi langsung |
| RBAC backend (anonim) | 302 ke login, akses ditolak | probe live |

Semua angka di atas berasal dari eksekusi nyata hari ini. Tidak ada yang
diperkirakan. Area yang tidak diuji ditulis eksplisit sebagai NOT RUN di
`docs/SECURITY_FINDINGS.md` dan `docs/FINAL_ACCEPTANCE_REPORT.md`.

## Catatan putaran final (2026-12-27)
- **Rekonsiliasi rute**: 11 controller tanpa view dijelaskan seluruhnya di
  `testing/acceptance/backend-route-inventory.md`; tidak ada placeholder kosong,
  tidak ada catch-all, RBAC tidak dilewati.
- **Status ekstraksi**: 938 `failed/OllamaError` ternyata artefak ketersediaan
  Ollama, bukan kegagalan ekstraksi. `ai-service/app/ingest.py` sekarang
  memperlakukan embedding sebagai tahap terpisah yang boleh gagal dan
  `_record_error()` tidak lagi menimpa `restricted`/`ready`/`metadata_only`.
- **Halaman error**: `backend/views/site/error.php` dan `frontend/views/site/error.php`
  sekarang menampilkan status sebenarnya (410/403/404/500), bukan "404" untuk semua.
- **Tombol Tanya AI**: dinaikkan di atas footer (`--jdih-ai-float-lift`) saat footer
  terlihat, tidak pernah disembunyikan; 44x44 dari 900px ke bawah.
- **Dependensi**: `yiisoft/yii2` 2.0.55 -> 2.0.56 menutup 11 advisory termasuk bypass
  `AccessControl`/`VerbFilter` dan session fixation. Detail: `docs/SECURITY_FINDINGS.md`.

## Checkpoint terbaru (YUPI / loading / aksesibilitas)
- **Aset YUPI**: `scripts/assets/build-yupi-assets.php` membuat
  `frontend/assets/img/yupi/yupi-{avatar-128,mascot-151}.{png,webp}` dari close-up asli pengguna
  (`download (5).webp`, 151x148) dengan contain pada kanvas transparan persegi (tanpa crop/upscale).
  Poster referensi tidak dipakai dan tidak disalin.
- **Splash + preloader satu overlay**: `frontend/views/layouts/_splash.php`,
  `frontend/assets/js/jdih-boot.js`, `frontend/assets/css/jdih-boot.css` via `frontend\assets\YupiAsset`.
  Kunci sesi berversi `jdih-upnvjt-splash-v2`, diset saat mulai; storage ditolak -> splash dilewati;
  reduced motion; timeout visual 8 detik; `pageshow` bfcache; tanpa JS tetap tidak tampil.
- **Tombol Tanya AI**: YUPI + label "Tanya AI" (desktop), lingkaran 44x44 dengan
  `aria-label="Buka Tanya AI"` (mobile), focus-visible, safe-area, fallback ikon.
- **Avatar balasan asisten**: YUPI pada panel jawaban dan ringkasan Tanya AI.
- **Skeleton**: `common/widgets/LoadingSkeleton.php`, `common/assets/{css,js}`,
  `frontend\assets\JdihUiAsset`, `backend\assets_b\SkeletonAsset`. Dipasang pada fetch nyata
  (grafik laporan kunjungan) dan saat POST Tanya AI berjalan.
- **Perbaikan ditemukan saat uji**:
  - `jdih-theme.css`: media query reduced-motion tidak tertutup (sebagian besar tema
    terkurung di dalamnya) + kelebihan satu `}` di akhir file -> sudah diperbaiki.
  - `fonts-inter.css`: path font `fonts/inter/...` -> 404; diubah ke `../fonts/inter/...` (200).
  - `main.php`: `endBody()` hilang saat blok splash diganti -> dikembalikan.
- **Bukti browser (Playwright)**: splash tampil sekali per sesi tab, hilang < ~1.9 detik,
  tidak kembali setelah reload/navigasi; storage ditolak -> splash dilewati; reduced motion
  ~1.16 detik; tanpa JS konten tetap tampil; tombol 44x44 (mobile) / 48px berlabel (desktop).

## Catatan rilis 2026-12-21 (fakta yang hanya ada di branch rilis)
- **Skrip LXC**: `finalize.sh` (finalizer bertahap, dapat dilanjutkan) dan
  `preflight-db.sh` ada di branch rilis dan tetap dipertahankan.
- **`footer.php`**: tautan "Peta Situs" yang menunjuk `/site/sitemap` (404) diperbaiki
  ke `/sitemap` (200).
- **Selftest LXC**: pada branch rilis tercatat 27/27 lolos di `ubuntu:22.04`.
  Selftest terbaru setelah integrasi: `debian:12`, **27 tes, 27 lolos, 0 gagal**
  (18 skrip, termasuk `finalize.sh` dan `preflight-db.sh`).

## Current state: ACCEPTED for executed scope
See `docs/FINAL_ACCEPTANCE_REPORT.md`, `docs/TEST_REPORT.md`,
`docs/REQUIREMENT_TRACEABILITY_MATRIX.csv`.
