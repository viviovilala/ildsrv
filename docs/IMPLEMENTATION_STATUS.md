# IMPLEMENTATION STATUS - JDIH UPNVJT (ildis_prod)

Last updated: 2026-12-26 (sesi aksesibilitas + otorisasi + LXC)
Primary target: `C:\laragon\www\ildis_prod` - Local: `http://localhost:18080` (Docker Desktop, PowerShell 5.1)
DB: `siridum` (container `ildis-prod-postgres`, user `ildis`)
Release worktree: `C:\laragon\www\ildis-release` (branch `release/jdih-final-acceptance`, PR #4)
Status release: commit sesi ini sudah di-cherry-pick ke branch rilis di atas `1977c82`.

## Ringkasan terverifikasi (2026-12-26)
| Area | Hasil | Bukti |
|---|---|---|
| Suite terisolasi (Codeception) | **121 tes, 558 asersi, OK** | `testing/run-tests.ps1` (Docker) |
| E2E 6 viewport x 5 halaman | **8 cek, 225 asersi, 0 gagal** | `testing/e2e/viewport-sweep.mjs` |
| Splash / reduced motion / storage / no-JS | **7/7 PASS** | `testing/e2e/splash-states.mjs` |
| Kontras WCAG 2.2 AA | **0 dari 311 node teks di bawah AA** | `testing/e2e/contrast-check.mjs` |
| Selftest skrip LXC (Debian 12) | **25 tes, 25 lulus** | `scripts/lxc/selftest-linux.sh` |
| Lint PHP / Python / composer | bersih / OK / valid | 35/35 file |
| Privasi lampiran (5181/5182/5183) | anonim -> 404, AI `restricted`, 0 chunk | `docs/TEST_REPORT.md` |
| RBAC backend (anonim) | 302 ke login, akses ditolak | probe live |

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
