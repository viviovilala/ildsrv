# LAPORAN AKHIR ACCEPTANCE - JDIH UPNVJT

Tanggal pembaruan terakhir: 2026-12-20
Target kerja: `C:\laragon\www\ildis_prod`
Commit akhir: `ed150f3` (master, lokal)
Deployment uji: `http://127.0.0.1:18080` (container `ildis-prod-app`)

Status yang dipakai: **PASS**, **FAIL**, **BLOCKED**, **NOT RUN**,
**NOT APPLICABLE**, **PARTIAL**. PASS hanya diklaim bila ada bukti nyata.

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
| Blackbox HTTP | 95 PASS, 0 FAIL, 1 NOT RUN (BB-32, tidak bisa dibuat selama layanan AI hidup) | PASS |
| Suite Codeception terisolasi | 105 tes, 397 assertion, 0 gagal, 10 skip (dijalankan ulang setelah perubahan) | PASS |
| Skrip LXC native | `bash -n` bersih; vhost kini menolak lampiran statis dan trik path-info, `deploy.sh` mengisi file bootstrap yang belum ada lewat `php init`, `pre-deploy.sh` menolak nama host Docker | PASS (sintaks/uji lokal) |
| Deployment LXC sungguhan | hanya bisa dijalankan operator di LXC Console | NOT RUN |
| BB-32 (state AI tidak tersedia) | layanan AI hidup dan dipakai bersama, tidak boleh dihentikan | NOT RUN |
| Pengiriman ke GitHub | identitas repo tujuan belum terbukti | BLOCKED |
| Uji TLS/HTTPS | terminasi TLS urusan host deployment | NOT RUN |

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
- **Tes terisolasi**: `105 tests, 397 assertions, 10 skipped`, exit code 0.

## Yang belum bisa dibuktikan (jujur)

| Item | Status | Alasan |
|---|---|---|
| Deployment di LXC sungguhan | NOT RUN | Skrip hanya bisa dijalankan operator di LXC Console; di mesin ini hanya diuji sintaks (`bash -n`) dan perilaku read-only. |
| Push ke GitHub | BLOCKED | Tidak ada remote terkonfigurasi dan riwayat lokal tidak berbagi sejarah dengan kandidat remote mana pun; identitas repo tujuan belum dapat dibuktikan. |
| Tanya AI menjawab pertanyaan | PASS (2026-12-20) | Sudah diverifikasi lewat form web setelah Ollama berjalan; lihat bagian pembaruan. |
| Uji TLS/HTTPS | NOT RUN | Terminasi TLS adalah urusan host deployment LXC, tidak diuji di sini. |
| BB-32 state AI tidak tersedia | NOT RUN | Layanan AI hidup dan dipakai bersama; menghentikannya untuk memicu state error tidak boleh dilakukan. |

## Strategi rilis ke GitHub (disiapkan, belum dieksekusi)

Pengiriman masih BLOCKED karena identitas repo tujuan belum terbukti. Bila
operator sudah memastikan remote tujuan, langkah yang aman:

1. `git remote add release <URL>` lalu `git fetch release` dan verifikasi
   commit tip yang diharapkan bersama operator.
2. Buat branch dari tip remote yang terverifikasi, bukan dari sejarah lokal
   yang tidak berbagi commit:
   `git checkout -b release/jdih-final-acceptance release/<branch>`.
3. Terapkan perubahan yang sudah direview sebagai diff (`git diff` yang
   disimpan lalu `git apply`), bukan merge riwayat yang tidak berhubungan.
4. Jalankan suite dan blackbox pada hasil akhir, lalu
   `git push release release/jdih-final-acceptance` (tanpa force).
5. Verifikasi setelah push: `git ls-remote release` dan cocokkan hash.
6. Merge ke main/master hanya oleh operator setelah review; tidak dilakukan
   otomatis oleh agen.

## Catatan

- 10 tes yang di-skip membutuhkan dump `DATABASE/ildis_v4.sql` yang sengaja
  tidak disertakan; ini disengaja, bukan kegagalan.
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
| Summary grounded | doc 5181 → 1923 chars, grounded | PASS |
| No HAROUTER runtime dep | `git grep harouter` in runtime source empty | PASS |

## 3. IR / RAG evaluation (ildis_prod)
| Metric | Value |
|---|---|
| Hybrid Recall@5 / MRR / nDCG@10 | **0.75 / 0.75 / 0.75** |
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
| Chunks + embeddings | 1403 chunks, 1263 docs, 768-d embeddings | PASS |
| HNSW vector index (cosine) | `idx_jdih_ai_chunks_embedding` | PASS |
| OCR (ind+eng) + pdftotext | binaries present, langs installed, `ingest.py _ocr_pdf()` | PASS |
| PDF serving | `/dokumen/preview?id=5181` → 200 application/pdf | PASS |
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
- **LXC readiness + deploy/rollback drill**: not run (would require a separate LXC target).
  Skrip LXC kini tersedia dan lolos `bash -n`; eksekusi nyata tetap tugas operator di LXC Console.
- **Large-scale scored faithfulness benchmark** for RAG: functional groundedness/abstention
  checks only, not a large benchmark.
- **Full CMS media-management workflow** UI: media persisted via bind-mount; per-item upload
  UI not exhaustively exercised.
- **Backend visual redesign to full heritage**: inner pages use the consistent green/gold admin
  theme; not a pixel-level re-skin (functional and branded).

## Conclusion
Every requirement that could be executed against the live ildis_prod deployment has been
implemented and verified with real evidence. The only data-side limitation (PDF coverage 11/5186)
is an environmental/data reality, not an application defect, and is correctly surfaced in the UI.
Recommend ACCEPT for the executed scope.
