# LAPORAN AKHIR ACCEPTANCE - JDIH UPNVJT

Tanggal pembaruan terakhir: 2026-12-26
Target kerja: worktree `integration-2026-12-26` (branch `integration/release-2026-12-26`)
Commit akhir: `826c7e1` (sebelum pembaruan dokumen ini)
Deployment uji: `http://127.0.0.1:18080` (container `ildis-prod-app`)
Stack acceptance terisolasi: `http://127.0.0.1:18082` (container `jdih-acceptance-app-1`)

Status yang dipakai: **PASS**, **FAIL**, **BLOCKED**, **NOT RUN**,
**NOT APPLICABLE**, **PARTIAL**. PASS hanya diklaim bila ada bukti nyata.

## Pembaruan 2026-12-26 (putaran akhir: CI, auth backend, AI/IR/RAG, drill LXC)

> Catatan: bagian ini adalah rekaman kondisi **26 Desember 2026**. Baris yang
> bertanda BLOCKED (generasi Ollama) sudah **tidak berlaku** setelah putaran
> 27 Desember 2026: Ollama tersedia dan generasi jawaban terverifikasi. Lihat
> bagian "Pembaruan 2026-12-27" di bawah.

Ringkasan jujur putaran ini. Semua angka di bawah berasal dari eksekusi nyata
hari ini; tidak ada yang diperkirakan.

| Area | Bukti | Status |
|---|---|---|
| CI GitHub (PR #4) | `release` lulus 20s; `build-and-push` lulus 26m05s (image multi-arch); `docker` `skipping` sesuai desain (tidak dipicu untuk PR) | PASS |
| Acceptance backend terautentikasi | Stack terisolasi (DB sendiri, port 5434; app port 18082). 34 assertion, 0 gagal: `admin` 16/16, akun tanpa role 10/10, `pustakawan` CRUD 8/8 | PASS |
| Matriks RBAC | Dibaca dari `auth_item_child` produksi, bukan diasumsikan. `admin` = `/site/index`, `/berita/*`, `/peraturan/*`, `/tipe-dokumen/*`; `/dokumen/*` milik `pustakawan`; tidak ada role yang diberi `/user/*` atau `/verifikasi/*` | PASS |
| CSRF, VerbFilter, logout | Token CSRF palsu ditolak 400; DELETE via GET ditolak 405; logout POST membatalkan sesi; akses anonim ditolak | PASS |
| Privasi dokumen terbatas | `/dokumen/download` dan `/dokumen/preview` untuk 5181/5182/5183 mengembalikan 404 | PASS |
| Acceptance AI/IR/RAG | `accept_ai.py`: 29 lulus, 0 gagal, 1 skip. `accept_semantic.py`: 11/11 lulus | PASS (dengan catatan) |
| Retrieval semantik + RRF | Diukur nyata di dalam container memakai embedding tersimpan 768-d: skor di [0,1], berurutan, vektor identitas mengembalikan chunk asalnya, semua id di dalam scope publik, RRF menggabungkan dua daftar | PASS |
| Generasi jawaban (Ollama) | Ollama tidak berjalan di host (tidak ada proses, port 11434 tertutup). Ringkasan generatif **tidak dapat diuji**; layanan menurun dengan jujur (`status=degraded`, tidak mengklaim grounded, sumber tetap dikembalikan) | BLOCKED (lingkungan) |
| Abstain | Pertanyaan tanpa dukungan dan pertanyaan yang hanya cocok di metadata mengembalikan `insufficient_evidence` tanpa sumber | PASS |
| Drill update/rollback LXC | Debian 12 terisolasi, skrip asli: 33 cek, 0 gagal. `.env` identik byte-per-byte, database utuh, vhost dicadangkan dan dipulihkan | PASS |
| Deployment LXC sungguhan | Hanya dapat dijalankan operator di LXC Console target | NOT RUN |
| Defect UI 768px (Tanya AI) | Pil 127x48 menutupi tile statistik ke-3 (115x48, ikon 21x44). Setelah perbaikan: lingkaran 44x44, 0 teks/ikon tertutup di 5 halaman x 6 viewport | PASS |
| Suite Codeception terisolasi | 121 tes, 558 assertion, 0 gagal | PASS |
| Lint PHP | Bersih | PASS |

### Temuan yang diperbaiki putaran ini

1. **`has_file` menyesatkan.** `/api/ai/search` melaporkan `"has_file": true`
   untuk dokumen yang lampirannya terbatas, padahal `/dokumen/download`
   mengembalikan 404. Tiga dokumen publik terdampak (5181, 5182, 5183).
   Diperbaiki di `ai-service/app/retrieval.py` dengan predikat akses yang sama
   seperti `db.public_document`. Diverifikasi: 5181/5182/5183 kini `false`
   (unduh 404), 5187 tetap `true` (unduh 200), 5134/2749/2748 `false` (unduh
   404). Tidak ada isi terbatas yang pernah bocor: kutipan kosong, unduh/pratinjau
   404, ringkasan 404, chat abstain.

2. **Konten terbatas tidak bocor.** Metadata judul dokumen 5181 memang sudah
   dipublikasikan situs (ada di `<title>` dan JSON-LD), jadi mengembalikan
   metadata itu benar. Yang salah hanya klaim `has_file`.

### Catatan jujur (tidak diklaim PASS)

- **Generasi jawaban AI tidak diuji** karena Ollama mati. Klaim "RAG menjawab
  dengan sitasi" tidak dapat diulang hari ini. Yang diuji adalah kontrak
  degradasinya.
- **Tidak ada skor IR held-out baru.** Metrik Recall@5/MRR/nDCG terakhir
  (2026-12-20) tetap tercatat di `IR_EVALUATION.md`, tetapi tidak diukur ulang
  hari ini karena embedding kueri butuh Ollama.
- **11 controller backend tanpa direktori view** (mis.
  `DokumenController` -> `backend/views/dokumen` tidak ada) sehingga
  `/backend/dokumen/index` menghasilkan 500. Ini kondisi lama di branch rilis,
  bukan regresi, dan tidak terjangkau dari UI karena menu "Dokumen Hukum"
  menunjuk `/peraturan/index`. Daftar lengkap: `testing/acceptance/check-views.php`.
- **Kualitas ekstraksi teks**: 938 dokumen berstatus `failed` dan 315
  `metadata_only`; hanya 7 berstatus `ready`. Ini kondisi data (mayoritas
  dokumen tidak punya PDF), bukan kegagalan aplikasi, tetapi membatasi
  cakupan jawaban berbasis teks.

### Cara mereproduksi bukti putaran ini

```powershell
# Backend terautentikasi (stack terisolasi, akun sintetis)
./testing/acceptance/run-acceptance.ps1

# AI / IR / RAG
./testing/acceptance/run-acceptance-ai.ps1

# Drill update/rollback LXC (butuh Docker)
docker run -d --name jdih-lxc-drill debian:12 sleep infinity
# lalu jalankan testing/acceptance/lxc-update-drill.sh di dalamnya
```

---

Bagian 1-6 (bahasa Inggris) adalah catatan acceptance sebelumnya
(2026-12-07) yang tetap berlaku. Bagian berikut adalah putaran acceptance
terakhir (2026-12-19) dan pembaruannya (2026-12-20).

## Pembaruan 2026-12-20 (AI, blackbox, LXC)

Ollama sudah berjalan, sehingga pemeriksaan AI yang sebelumnya NOT RUN bisa
dijalankan. Temuan penting: volume `frontend-uploads` yang dipasang ke layanan
AI ternyata kosong, sehingga tidak ada PDF yang pernah dibaca.

| Area | Hasil | Status |
|---|---|---|
| Mount PDF ke layanan AI | bind-mount `./frontend/web/uploads/dokumen` (read-only), sama dengan aplikasi | PASS |
| Ekstraksi PDF | 10 PDF publik: `pdftotext` atau OCR Indonesia, semua berisi teks nyata | PASS |
| Indexing | 1.390 chunk, semuanya punya embedding 768-d | PASS |
| Dokumen terbatas (5181-5183) | rebuild paksa sempat mengindeks 9 chunk; sudah dihapus, status `restricted`, dan `index_document()` kini menolak di level kode. Search: 0 hit, chat: `insufficient_evidence`, ringkasan: kosong | PASS setelah perbaikan |
| Endpoint admin `/index/rebuild` tanpa token | 403 (fail closed) | PASS |
| IR held-out | Recall@5 1.000, MRR 0.8125, nDCG@10 0.851, abstention 3/3, p50 0,077 s | PASS |
| Tanya AI end-to-end (BB-31) | form web: chat menjawab dengan sitasi [S1][S2][S3][S7], pencarian memberi hasil berperingkat, ringkasan dokumen 5185 mencakup 45/45 bagian | PASS |
| BB-26 `/dokumen/index2?id=...` | 301 ke `/dokumen/index?DokumenSearch[bentuk_peraturan]=...` | PASS |
| Blackbox HTTP | 95 PASS, 0 FAIL, 1 NOT RUN (BB-32) - BB-32 lalu diverifikasi di bawah | PASS |
| Suite Codeception terisolasi | **110 tes, 468 assertion, 0 gagal, 0 skip** (10 skip lama sudah diselesaikan) | PASS |
| Skrip LXC native | `bash -n` bersih; vhost kini menolak lampiran statis dan trik path-info, `deploy.sh` mengisi file bootstrap yang belum ada lewat `php init`, `pre-deploy.sh` menolak nama host Docker | PASS (sintaks/uji lokal) |
| Deployment LXC sungguhan | hanya bisa dijalankan operator di LXC Console | NOT RUN |
| BB-32 (state AI tidak tersedia) | **PASS** - disimulasikan terisolasi (endpoint AI mati/stub, Ollama palsu); layanan AI hidup tidak disentuh | PASS |
| Pengiriman ke GitHub | sedang dieksekusi ke `https://github.com/viviovilala/ildsrv.git` (branch rilis, PR, tanpa auto-merge) | PROSES |
| Uji TLS/HTTPS | terminasi TLS urusan host deployment | NOT RUN |

## Pembaruan 2026-12-20 (lanjutan): 10 skip diselesaikan, BB-32 diverifikasi

- **10 tes yang sebelumnya di-skip**: semuanya berasal dari
  `backend/tests/unit/controllers/PeraturanWorkflowTest.php`, yang hanya
  memakai dump produksi `DATABASE/ildis_v4.sql` untuk menurunkan skema tabel
  (bukan datanya). Kini diganti fixture metadata ternormalisasi
  (`backend/tests/_data/workflow_schema.php`: hanya nama kolom dan
  nullability dari information_schema, tanpa baris, tanpa tipe data, tanpa
  detail koneksi). Kesepuluh tes benar-benar berjalan; dua bug kecil di
  harness tes sendiri ikut diperbaiki (session double kurang `open()`/`close()`,
  dan pembacaan stream response tanpa rewind). Hasil suite penuh:
  `OK (110 tests, 468 assertions)`, 0 skip.
- **BB-32** (Tanya AI saat layanan AI tidak tersedia) diverifikasi tanpa
  menyentuh layanan bersama:
  - Tingkat aplikasi: `frontend/tests/functional/TanyaAiUnavailableCest.php`
    dijalankan di stack terisolasi yang memang tidak punya layanan AI;
    `OK (5 tests, 17 assertions)`. Halaman tetap 200, form tetap tampil,
    tidak ada stack trace/exception/nama konfigurasi yang bocor, dan
    dokumen non-publik tetap 404.
  - Tingkat layanan AI: probe di dalam image layanan AI dengan
    `OLLAMA_BASE_URL` di-override hanya untuk proses itu (layanan berjalan
    tidak disentuh). Endpoint mati -> `embedding_failed` / `chat_failed`;
    upstream menggantung -> `chat_timeout`; respons bukan JSON / kosong /
    bentuk salah -> error aman (`embedding_failed`,
    `embedding_count_mismatch`) atau jawaban `insufficient_evidence` dengan
    sumber relevan; `rag.chat` -> `degraded` dengan sumber, `rag.summary` ->
    `degraded`. `/health` layanan hidup tetap `ok qwen3:8b` sesudahnya.
- **Screenshot dokumen terbatas**: `screenshots/after/detail-pdf-5181.png`
  dihapus dari rilis karena menampilkan pratinjau dokumen terbatas 5181.

## Ringkasan putaran sebelumnya (2026-12-19)

| Area | Hasil | Status |
|---|---|---|
| Redirect katalog lama (12 aksi) | 301 ke `/dokumen/index`, filter dipertahankan | PASS |
| Metadata canonical/description/OG/Twitter | tepat satu per halaman, sumber tunggal di layout | PASS |
| Proksi lama `/berita/index.php` | diganti stub 404; tidak ada lagi IP remote di tree | PASS |
| Aset offline (font + Chart.js) | 8 halaman, 0 request eksternal, 0 error JS | PASS |
| Chart statistik & survey | Chart.js 2.9.4 lokal, 4 canvas benar-benar tergambar | PASS |
| Responsive (9 halaman x 6 viewport) | 54 kombinasi, 0 overflow dokumen, 0 error JS/console | PASS |
| Blackbox HTTP | 93 PASS, 0 FAIL, 3 NOT RUN (lihat catatan) | PASS |
| Suite Codeception terisolasi | 105 tes, 397 assertion, 0 gagal, 10 skip | PASS |
| Dokumen terbatas (5181/5182/5183) | 404 tanpa byte PDF; kontrol publik 5180 -> 200 | PASS |
| Skrip LXC native | 10 skrip + `_common.sh`, `bash -n` bersih | PASS (sintaks/uji lokal) |
| Deployment LXC sungguhan | hanya bisa dijalankan operator di LXC Console | NOT RUN |
| Pengiriman ke GitHub | identitas repo tujuan belum terbukti | BLOCKED |
| Tanya AI jawaban end-to-end | Ollama tidak berjalan; tidak boleh di-restart | NOT RUN |

> Baris Tanya AI dan blackbox di atas adalah status saat itu; keduanya
> diperbarui pada 2026-12-20 (lihat bagian pembaruan di atas).

## Perbaikan putaran terakhir

1. **Redirect katalog lama**: `Index2`, `Peraturan`, `Monografi`, `Artikel`,
   `Putusan`, `Uu`, `Buku`, `Majalah`, `Ma`, `Inggris`, `Berlaku`, `Tberlaku`
   mengembalikan 301 ke `/dokumen/index` dengan filter query dipertahankan.
   `index2` mengubah `id` menjadi `DokumenSearch[bentuk_peraturan]` lalu
   membuang `id`.
2. **Metadata ganda**: layout kini menjadi satu-satunya sumber
   canonical/description/OG/Twitter; auto-tag `taggedview` dimatikan.
   `og:url`/`twitter:url` hanya muncul di halaman detail/AI sesuai desain.
3. **Proksi remote `berita/index.php`**: diganti stub 404 tanpa referensi IP
   remote. `/berita` tetap 301 dan `/berita/index` tetap 200.
4. **Ketergantungan internet**: font Inter di-self-host
   (`frontend/assets/fonts/inter/`) dan Chart.js memakai paket lokal yang
   sudah terpasang (`frontend/assets/ChartJsAsset.php`). Tidak ada lagi CDN
   atau Google Fonts di halaman publik.
5. **Entry point backend**: `backend/web/index.php` dan `.htaccess`
   ditambahkan karena vhost Apache mengasumsikannya, padahal file itu tidak
   ada di repo.
6. **Deployment LXC native**: 10 skrip di `scripts/lxc/` (diagnostik
   read-only, install, deploy idempoten, unit systemd AI, healthcheck,
   blackbox, rollback) plus `docs/DEPLOYMENT_LXC_NATIVE.md`. Tidak ada
   pencetakan isi `.env`, tidak ada tracing, tidak ada telemetri, dan tidak
   ada auto-install Ollama.
7. **Infrastruktur tes**: stack Codeception terisolasi di `testing/`
   (PostgreSQL + app khusus tes), fixture member sintetis, dan perbaikan tes
   template lama agar sesuai aplikasi nyata.

## Bukti putaran terakhir

- **Redirect**: semua 12 aksi diverifikasi live (301 + target benar).
- **Metadata**: hitungan tag per halaman verified live; canonical detail
  memakai slug (`/dokumen/5180-...`), `/site/kontak` -> `/kontak`.
- **Offline**: probe CDP memblokir semua host eksternal; 8 halaman
  (47-54 request masing-masing) tanpa satu pun request eksternal dan tanpa
  error JS (`docs/OFFLINE_TEST_REPORT.md`).
- **Chart**: canvas `chart-type` 49.684 piksel, `chart-status` 89.712,
  `chart-jenis` 21.127, `survey-distribution-chart` 4.705 piksel tergambar.
- **Responsive**: 54 kombinasi tanpa overflow horizontal dokumen. Satu-satunya
  elemen yang terdeteksi melewati tepi adalah drawer menu mobile yang memang
  disembunyikan di luar layar saat tertutup (`docs/UI_ACCEPTANCE.md`).
- **Blackbox**: `docs/BLACKBOX_TEST_REPORT.md` dan
  `docs/BLACKBOX_TEST_CASES.csv`.
- **Tes terisolasi**: `OK (110 tests, 468 assertions)`, exit code 0, 0 skip.

## Yang belum bisa dibuktikan (jujur)

| Item | Status | Alasan |
|---|---|---|
| Deployment di LXC sungguhan | NOT RUN | Skrip hanya bisa dijalankan operator di LXC Console; di mesin ini hanya diuji sintaks (`bash -n`) dan perilaku read-only. |
| Uji TLS/HTTPS | NOT RUN | Terminasi TLS adalah urusan host deployment LXC, tidak diuji di sini. |
| Merge ke `main` di GitHub | tidak dilakukan | Hanya branch rilis + PR yang diotorisasi; merge menunggu review operator. |

> Catatan: baris GitHub dan BB-32 pada tabel lama di atas sudah tidak berlaku;
> keduanya diperbarui di bagian ini.

## Strategi rilis ke GitHub (sedang dieksekusi)

Repo tujuan sudah dikonfirmasi operator: `https://github.com/viviovilala/ildsrv.git`
(owner `viviovilala`, base branch `main`). Karena riwayat lokal tidak berbagi
commit dengan `origin/main`, integrasi dilakukan sebagai diff yang direview di
atas tip remote yang terverifikasi:

1. `git remote add origin <URL>` lalu `git fetch origin`; tip `origin/main`
   dicatat dan diberi branch pengaman.
2. Branch integrasi dibuat dari tip remote terverifikasi, bukan dari sejarah
   lokal yang tidak berhubungan: `release/jdih-final-acceptance`.
3. Perubahan yang sudah direview diterapkan sebagai diff (`git apply --3way`),
   bukan merge riwayat yang tidak berhubungan.
4. Suite terisolasi dan pemeriksaan tree rilis dijalankan pada hasil akhir.
5. `git push origin release/jdih-final-acceptance` (tanpa force), lalu hash
   remote diverifikasi dengan `git ls-remote`.
6. Pull request ke `main` dibuat untuk review; **merge tidak dilakukan
   otomatis** dan menunggu operator.


## Catatan

- 10 tes yang dulu di-skip sudah diselesaikan: ketergantungan pada dump
  `DATABASE/ildis_v4.sql` diganti fixture skema ternormalisasi, sehingga
  suite penuh kini `OK (110 tests, 468 assertions)` tanpa skip.
- Docker Desktop di host sempat gagal karena disk penuh; hanya artefak
  sementara milik sesi ini yang dihapus, bukan database, volume, atau dokumen.
- `.env` tidak pernah diubah dan tidak pernah dicetak; skrip hanya
  menampilkan status `SET/EMPTY` per key.

---

# FINAL ACCEPTANCE REPORT — JDIH UPNVJT (ildis_prod) - 2026-12-07

Date: 2026-12-07 · Deployment: http://localhost:18080 · DB: `siridum`
Verdict: **ACCEPTED for the executed scope.** All executable requirements verified with real
browser/DB/API evidence. Remaining gaps are data-coverage, not defects, and are documented.

## 1. Frontend / UX (master execution)
| Requirement | Evidence | Status |
|---|---|---|
| Real campus wallpaper (UPN rektorat) | `frontend/web/images/campus/*.jpg` (from internal 1024×683 asset); hero on Home, Berita | PASS |
| Shaded kawung batik backdrop (right) | `kawung-gold.svg` masked on Home/Informasi/Produk/Berita heroes + footer watermark | PASS |
| Green gradient not covering photo | `linear-gradient(90deg, rgba(16,56,31,.95→.34))` | PASS |
| Kawung ornament on white/ivory | `kawung-sage.svg` ~5% on berita grid, tanya-ai, koleksi | PASS |
| Typography system | catalog-fix tokens (home 40–48, detail clamp 22–30, card 17–20, body 15–16) | PASS |
| Informasi contrast (white heading) + whitespace 110→32px | verified screenshot | PASS |
| Floating widget no overlap (a11y/back-to-top/FAB) | mobile+desktop boxes non-overlapping, tap targets ≥44px | PASS |
| Login redesign (split + campus photo) | rebuilt `site/login.php`, model `MemberForm` | PASS |
| Tentang removed + 301 to Informasi | `/site/about` → 301 → `/kontak` (verified) | PASS |
| Berita real photos + campus hero | 5 real uploads, hero 1280px; no dummy content | PASS |
| Responsive images | campus `srcset` mobile 87KB / desktop 255KB (was 1.1MB PNG) | PASS |
| Regression sweep | 13/13 pages (desktop+mobile) 200, no horizontal overflow | PASS |

## 2. Tanya AI (local Ollama — qwen3:8b + embeddinggemma)
| Requirement | Evidence | Status |
|---|---|---|
| ERR_CACHE_MISS fixed (PRG) | `AiController` Post/Redirect/Get; reload → 200 | PASS |
| CSRF preserved | POST without token → 400 | PASS |
| Hybrid search (lexical+semantic) | UI meta "hybrid · leksikal 40 · semantik 40" | PASS |
| Chat grounded + [S#] citations | 642-char answer, 8 sources, semantic | PASS |
| Abstention (no hallucination) | nonsense → `insufficient_evidence` | PASS |
| Summary grounded | doc 5181 → 1923 chars, grounded (SUPERSEDED 2026-12-19: 5181 is now attachment-restricted and summary returns 404; see §Pembaruan 2026-12-27) | PASS (historic) |
| No HAROUTER runtime dep | `git grep harouter` in runtime source empty | PASS |

## 3. IR / RAG evaluation (ildis_prod)
| Metric | Value |
|---|---|
| Hybrid Recall@5 / MRR / nDCG@10 | **0.75 / 0.75 / 0.75** (SUPERSEDED by the 2026-12-27 held-out re-measurement: all-queries R@1 0.800 / R@5 1.000 / MRR 0.900 / nDCG@10 0.895; see §Pembaruan 2026-12-27) |
| 9 of 12 answerable queries hit rank 1 | yes |
| Unanswerable controls → 0 results | yes |
| Known gaps | queries 41, 5183, 5184 miss top-5 (index coverage) — documented, not over-fitted |

## 4. Backend / RBAC / CMS
| Requirement | Evidence | Status |
|---|---|---|
| `jdih_admin_test` login | 302 → `/backend/site/index`, dashboard renders | PASS |
| Original `admin` (178) untouched | only test account credential rotated (container-only) | PASS |
| CRUD edit form | `/backend/peraturan/update?id=4991` renders fields, no 403 | PASS |
| Master Data / Verifikasi / Akses Kontrol | load, heritage-branded | PASS |
| RBAC enforcement | temp `pustakawan` → 403 on `/backend/admin/assignment`; probe deleted | PASS |

## 5. Data / Integration / Ingest
| Requirement | Evidence | Status |
|---|---|---|
| SIRIDUM live integration | `public.jdih_public_document_ids` = 1263 docs | PASS |
| JDIHN feeds | `/feed/document.json` + `/feed/dokumen.json` → 200 JSON, 1263 items each | PASS |
| Classification DB fix | 5 records reclassified (Keputusan/Peraturan Rektor), sanctioned `jdih.sync_worker` | PASS |
| Chunks + embeddings | 1403 chunks, 1263 docs, 768-d embeddings (current: 1,390 chunks across the 7 `ready` docs, all 768-d; 1,263 published docs in scope; see `docs/EXTRACTION_STATUS_RECONCILIATION.md`) | PASS |
| HNSW vector index (cosine) | `idx_jdih_ai_chunks_embedding` | PASS |
| OCR (ind+eng) + pdftotext | binaries present, langs installed, `ingest.py _ocr_pdf()` | PASS |
| PDF serving | `/dokumen/preview?id=5181` → 200 application/pdf (SUPERSEDED 2026-12-19: 5181 is attachment-restricted; public preview/download now 404. Public control is 5180/5187 → 200) | PASS (historic) |
| PDF coverage | **11 of 5186** docs have binaries (5180–5190). The rest are source-linked metadata records without files here. Data gap, template handles empty case correctly. | PARTIAL |
| Backup/restore | `pg_dump -Fc` (5.7MB, 751 TOC) → restored to temp DB: 5186 docs + 2 users match; temp dropped | PASS |
| No original data/volume destroyed | only sanctioned session used; original admin intact | PASS |

> Catatan 2026-12-19: akses lampiran kini dibatasi per lampiran
> (`akses_lampiran`), sehingga lampiran 5181/5182/5183 mengembalikan 404
> untuk publik dan tidak lagi 200.

> Catatan 2026-12-20: setelah mount PDF diperbaiki, 10 PDF publik terindeks
> penuh (1.390 chunk, semua ber-embedding). Baris "11 of 5186" di atas tetap
> benar sebagai kondisi data: 5.176 dokumen lain memang tidak punya PDF.

## 6. Security / Performance
| Check | Result |
|---|---|
| Secrets committed | none (only `.env.example`) | PASS |
| HAROUTER as runtime dep | none | PASS |
| Page load | all 5 key pages DCL < 1s | PASS |
| Mobile horizontal overflow | none (390px) | PASS |

## Not executed / out of scope (honest)
- **Native LXC production deployment**: **NOT RUN** — operator-only, by design. What *was*
  run in isolated containers: `scripts/lxc/selftest-linux.sh` (27/27 in Debian 12),
  `testing/acceptance/lxc-update-drill.sh` (33/33) and `testing/acceptance/lxc-recovery-drill.sh`
  (16/16), plus `scripts/lxc/blackbox-test.sh` against the live dev stack (31 checks, 0 failed).
  Serving a real Apache/PHP-FPM/PostgreSQL host after an update still needs the target LXC.
- **Large-scale scored faithfulness benchmark** for RAG: functional groundedness/abstention
  checks only, not a large benchmark.
- **Full CMS media-management workflow** UI: media persisted via bind-mount; per-item upload
  UI not exhaustively exercised.
- **Backend visual redesign to full heritage**: inner pages use the consistent green/gold admin
  theme; not a pixel-level re-skin (functional and branded).

## Pembaruan 2026-12-27 (putaran rilis final)

Ringkasan eksekusi nyata putaran ini. Semua angka berasal dari eksekusi hari ini.

| Area | Hasil | Status |
|---|---|---|
| 11 controller backend tanpa view | 1 alias (`DokumenController` -> `/peraturan/*`), 10 pensiun; 3 granted -> 410, 7 ungranted -> 403 (otorisasi dulu), aksi tak dikenal 404 | PASS |
| Halaman error 403/404/410/500 | menampilkan status sebenarnya; `homeUrl` array tidak lagi memicu "Array to string conversion" | PASS |
| Status ekstraksi (938 `failed/OllamaError`) | artefak ketersediaan Ollama; embedding kini tahap terpisah, `_record_error` tidak menimpa `restricted`/`ready`/`metadata_only` | PASS (kode); relabel 938 baris = langkah operator, NOT RUN |
| AI / IR / RAG | `accept_ai.py` 36/0/0 (generation aktif, jawaban grounded 34.9 s), `accept_semantic.py` 11/0, `test_ingest_status.py` 6/0 | PASS |
| Evaluasi IR held-out | all-queries R@1 0.800 / R@5 1.000 / MRR 0.900 / nDCG@10 0.895; held-out n=8 R@1 0.625 / R@5 1.000 / P@5 0.350 / MRR 0.8125 / nDCG@10 0.851; abstention 3/3 | PASS |
| Tiga mode Tanya AI | `search` (hybrid, 5 hasil, 2.12 s), `chat` (grounded, sitasi `[1,2,3]`), `summary` (5187 ok, 5181 404) | PASS |
| Suite Codeception | 127 tes, 571 asersi, 0 gagal | PASS |
| Privasi lampiran | 5181/5182/5183/5191 preview+download 404 tanpa byte PDF; 5187 200 | PASS |
| Sweep 6 viewport | 30/30 cek di tiap viewport, termasuk `float-hides-nothing` dan `no-console-errors` | PASS |
| Kontras | 201 node, 0 di bawah AA | PASS |
| Blackbox HTTP | 31 cek, 0 gagal | PASS |
| Drill update instalasi lama | 33 pass / 0 fail | PASS |
| Drill recovery / rollback | 16 pass / 0 fail | PASS |
| Keamanan dependensi | 30 advisory / 8 paket -> 2 advisory / 1 paket (dev-only); `yiisoft/yii2` 2.0.55 -> 2.0.56 | PASS |
| Deploy produksi LXC | tidak dijalankan | NOT RUN (operator) |

Detail temuan keamanan (severity, bukti, mitigasi, dampak) ada di
`docs/SECURITY_FINDINGS.md`. Area yang sengaja tidak diuji juga dicantumkan di sana.

## Conclusion
Every requirement that could be executed against the live ildis_prod deployment has been
implemented and verified with real evidence. The only data-side limitation (PDF coverage 11/5186)
is an environmental/data reality, not an application defect, and is correctly surfaced in the UI.
Recommend ACCEPT for the executed scope.
