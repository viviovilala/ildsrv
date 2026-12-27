# JDIH UPNVJT — UI/UX Progress Checkpoint

Last updated: 2026-12-06

## Environment
- Project: `C:\laragon\www\ildis_prod`
- Frontend URL: `http://localhost:18080`
- Backend login: `http://localhost:18080/backend/site/login`
- DB: `siridum` (PostgreSQL, container `ildis-prod-postgres`)
- App container: `ildis-prod-app`. Views + CSS are bind-mounted (live).
  `frontend/web/images/` is baked into image -> new images need `docker cp`.

## Admin test account
- Username: `jdih_admin_test` (id 182), role `superadmin`.
- Password was rotated via container-only `php yii qa-admin/rotate` (now removed).
  Password plaintext never stored in transcript. Rotate again to set a new one.

## Completed (PASS, verified in browser)

### Classification DB root-cause fix
- Migration `m261207_043000_reclassify_source_rektor_records`.
- Root cause: SIRIDUM bridge maps source type 7 -> `dokumen_type_id=11` (KEPPRES).
- Fixed 5 institutional rows (1025->159 Peraturan Rektor; 1978/2485/2934/4178->154
  Keputusan Rektor) using sanctioned `jdih.sync_worker='on'` session.
- Also fixed `jenis_peraturan` column (was still KEPUTUSAN PRESIDEN).
- Audit trail in `deskripsi_fisik`; AI index invalidated.

### Typography
- Catalog hero h1: 30px (was 56). Document detail h1: clamp(22,2vw,30)px (was 48 serif).

### Design system + heritage assets
- `frontend/assets/css/jdih-design-system.css` — tokens (green/gold/ivory), buttons, badges.
- `frontend/assets/css/catalog-fix.css` — page-level overrides (loads last).
- Campus photos optimized: `frontend/web/images/campus/campus-rektorat-{desktop,tablet,mobile}.jpg`
  (255KB/149KB/87KB) from internal asset `upnvjt-building.png` (1024x683). SHA-256 dup of hero-bg.
- Kawung batik SVG: `frontend/web/images/patterns/kawung-gold.svg`, `kawung-sage.svg`.

### Layered hero (wallpaper + gradient + kawung + content)
- Homepage: dedicated `.hero-kawung` layer on right, masked. Photo visible.
- Path convention: CSS in `frontend/assets/css/` must use web-root `/images/...`.

### Informasi page
- Contrast fixed: white heading, gold eyebrow (overrode gold-on-gold pill from redesign.css).
- Whitespace between hero and cards reduced 110px -> 32px.
- Kawung backdrop on hero right.

### Produk Hukum
- Compact heritage banner hero with readable breadcrumb/title/desc.

### Tanya AI
- Kawung ornament on workspace, aligned search input+button (48px), modern heading.
- Floating AI button hidden on AI page itself (controller is `ai/index`, not `site/tanya-ai`).

### Footer
- Gold batik divider strip, faint kawung watermark, logo on white plate, gold headings.

### Login
- Rebuilt: split layout, campus photo + gradient + kawung (left), clean form (right).
- Fixed broken `upnvjt-logo-yell.png`, orphan ActiveForm::end, default Bootstrap.
- Model is `MemberForm` (ids `memberform-*`).

### Navigation
- Removed "Tentang" from desktop navbar. Mobile dropdown renamed "Institusi".
- `/site/about` now 301-redirects to `/site/kontak`.

## Verification
- 10 pages (desktop+mobile) return 200, no horizontal overflow.
- Floating AI: tanya-ai=0, home/dokumen=1.
- Screenshots: `screenshots/before/`, `screenshots/after/`.

## Remaining / Next
- Berita editorial redesign, backend polishing, CMS media mgmt.
- Floating widget spacing (accessibility + back-to-top separation).
- SIRIDUM live integration status (source DB reachability unknown).
- Full IR/RAG evaluation on ildis_prod deployment.
- ERR_CACHE_MISS investigation on AI form.
- Mobile variants of new images served (currently desktop used everywhere).
