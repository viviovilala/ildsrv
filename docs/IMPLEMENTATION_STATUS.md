# IMPLEMENTATION STATUS - JDIH UPNVJT (ildis_prod)

Last updated: 2026-12-21
Primary target: `C:\laragon\www\ildis_prod` - Deployment: `http://localhost:18080`
DB: `siridum` (container `ildis-prod-postgres`, user `ildis`)

## Checkpoint 2026-12-21 (YUPI / loading / a11y / skrip LXC)
- **Aset YUPI**: `scripts/assets/build-yupi-assets.php` membuat
  `frontend/assets/img/yupi/yupi-{avatar-128,mascot-151}.{png,webp}` dari close-up asli
  (151x148) dengan *contain* pada kanvas transparan persegi - tanpa crop/upscale. Poster
  referensi tidak dipakai, tidak disalin, tidak di-commit.
- **Splash + preloader satu overlay**: `frontend/views/layouts/_splash.php`,
  `frontend/assets/js/jdih-boot.js`, `frontend/assets/css/jdih-boot.css` via
  `frontend\assets\YupiAsset`. Kunci sesi berversi `jdih-upnvjt-splash-v2`, diset saat mulai;
  storage ditolak -> splash dilewati; reduced motion tanpa animasi; timeout visual 8 detik;
  `pageshow` bfcache; tanpa JS tidak tampil.
- **Tombol Tanya AI**: YUPI + label "Tanya AI" (desktop); lingkaran 44x44 dengan
  `aria-label="Buka Tanya AI"` (mobile); focus-visible; safe-area; fallback ikon.
- **Avatar balasan asisten**: YUPI pada panel jawaban dan ringkasan Tanya AI.
- **Skeleton**: `common/widgets/LoadingSkeleton.php`, `common/assets/{css,js}`,
  `frontend\assets\JdihUiAsset`, `backend\assets_b\SkeletonAsset`; dipasang pada fetch nyata
  (grafik laporan kunjungan) dan saat POST Tanya AI berjalan.
- **Skrip LXC baru**: `prepare-environment.sh` (`--check/--plan/--install/--verify`),
  `check-environment.sh`, `check-database.sh`, `verify-deployment.sh`, `selftest-linux.sh`.
- **Bug ditemukan saat uji dan diperbaiki**:
  - `jdih-theme.css`: media query reduced-motion tidak tertutup (sebagian besar tema
    terkurung di dalamnya) + satu `}` berlebih di akhir file.
  - `fonts-inter.css`: path font `fonts/inter/...` -> 404; diubah ke `../fonts/inter/...` (200).
  - `main.php`: `endBody()` hilang saat blok splash diganti -> dikembalikan.
  - `footer.php`: tautan "Peta Situs" menunjuk `/site/sitemap` (404) -> `/sitemap` (200).
- **Bukti uji**:
  - Playwright: 30/30 kombinasi 6 viewport x 5 halaman bersih (status 200, tanpa console
    error, tanpa aset 404, tanpa overflow horizontal, splash tidak tersisa).
  - State splash: tab baru tampil sekali lalu hilang; reload dan back/forward tidak
    menampilkannya lagi; storage ditolak -> dilewati; reduced motion ~935 ms tanpa animasi;
    JS mati -> konten tetap tampil tanpa overlay.
  - Skrip LXC: selftest di `ubuntu:22.04` 27/27 lolos (termasuk `finalize.sh`/`preflight-db.sh`).

## Current state: ACCEPTED for executed scope
See `docs/FINAL_ACCEPTANCE_REPORT.md`, `docs/TEST_REPORT.md`,
`docs/REQUIREMENT_TRACEABILITY_MATRIX.csv`.

## COMPLETED (all verified with real evidence)
### Design system + heritage identity
- `jdih-design-system.css` (green/gold/ivory tokens) + `catalog-fix.css` (page overrides, loads last).
- Campus wallpaper variants (desktop 255KB / tablet 149KB / mobile 87KB) from the internal
  UPN rektorat asset (1024x683).
- Kawung batik SVG (`kawung-gold.svg` dark heroes, `kawung-sage.svg` light ornaments).
- Bind-mounted (`docker-compose.yml`): `uploads/berita`, `images/campus`, `images/patterns`
  persist across container recreation.

### Pages (all verified, no overflow, desktop+mobile)
- **Homepage**: layered hero (campus photo ? green gradient ? shaded kawung ? content).
- **Produk Hukum**: compact heritage banner (was oversized green hero).
- **Document detail**: proportionate h1 (clamp 22-30), correct classification, PDF viewer,
  floating stack clean.
- **Informasi**: white heading (was gold-on-gold), eyebrow gold, whitespace 110?32px.
- **Berita**: real photos (5 uploads), campus hero, readable eyebrow, kawung watermark.
- **Tanya AI**: modern workspace, kawung ornament, AI FAB hidden on the AI page itself.
- **Footer**: gold batik strip, kawung watermark, logo on white plate.
- **Login**: rebuilt split layout with campus photo + gradient + kawung (was broken).
- **Navigation**: Tentang removed; `/site/about` ? 301 ? Informasi; mobile dropdown "Institusi".

### Floating widget / a11y
- AI FAB (compact, right), back-to-top (44px tap target), a11y widget (left) - no overlap,
  all =44px tap targets on mobile.

### Classification DB root-cause fix
- Migration `m261207_043000_reclassify_source_rektor_records` reclassified 5 institutional
  records (1025?159 Peraturan Rektor; 1978/2485/2934/4178?154 Keputusan Rektor) using the
  sanctioned `jdih.sync_worker='on'` session. Root cause: SIRIDUM bridge mapped source type 7
  ? `dokumen_type_id=11` (KEPPRES).

### Tanya AI (local Ollama, no HAROUTER)
- **ERR_CACHE_MISS fixed** via Post/Redirect/Get in `AiController::actionIndex` (one-shot
  session flash; reload ? 200).
- Search hybrid, chat grounded with [S#] citations, abstention (`insufficient_evidence`),
  summary grounded - all verified live on qwen3:8b + embeddinggemma (768-d).
- CSRF intact (POST without token ? 400).

### Evaluations (on ildis_prod)
- IR: hybrid Recall@5=0.75, MRR=0.75, nDCG@10=0.75 (`docs/IR_EVALUATION.md`).
- RAG: grounded chat + abstention + grounded summary (`docs/RAG_EVALUATION.md`).
- Index: 1403 chunks / 1263 docs / 768-d embeddings; HNSW cosine index; OCR ind+eng present.
- SIRIDUM live: `public.jdih_public_document_ids` = 1263.
- JDIHN feeds: `/feed/document.json` + `/feed/dokumen.json` ? 200 JSON, 1263 items each.

### Backend / RBAC / Ops
- `jdih_admin_test` (superadmin) login + CRUD edit + Master Data/Verifikasi/Akses Kontrol.
- RBAC enforcement verified (temp `pustakawan` probe ? 403; probe deleted after test).
- Original `admin` (178) untouched.
- Backup/restore: `pg_dump -Fc` ? temp DB restore matches (5186 docs, 2 users).
- Security: no secrets committed; performance: all key pages DCL < 1s.

## REMAINING / KNOWN LIMITS (documented, not defects)
- **PDF coverage 11/5186**: source-linked SIRIDUM metadata records without binaries here;
  UI correctly shows "PDF dokumen belum tersedia". Data gap.
- **IR gaps**: queries 41, 5183, 5184 miss top-5 (index coverage) - left as documented FAIL.
- **5 `pending` index records**: the reclassified docs await re-ingestion for full-text.
- **LXC deploy/rollback drill**: not run (needs a separate LXC target).
- **Backend inner pages**: consistent green/gold admin theme, not a full pixel re-skin.

## Rules honored
- No DB/volume/original data destroyed; original admin untouched; no secrets printed;
  no push to remote; HAROUTER not used at runtime.
