# Release Checklist - JDIH UPNVJT

Dipakai sebelum dan sesudah push branch `release/jdih-final-acceptance`.
Centang hanya bila ada bukti nyata (perintah + hasil).

## 1. Integritas tree rilis

- [ ] Tidak ada `.env`, file `*-local.php`, kunci/sertifikat, dump SQL/backup.
- [ ] Tidak ada PDF/upload, ekspor OCR/embedding, log, cache, atau artefak build.
- [ ] Screenshot dokumen terbatas tidak disertakan (mis. `detail-pdf-5181.png`
      sudah dihapus).
- [ ] `.gitignore` saja tidak diandalkan: isi commit ditinjau ulang
      (`git show --stat`, `git ls-tree -r --name-only HEAD`).
- [ ] Riwayat yang keluar ditinjau (`git log origin/main..HEAD --oneline`).

## 2. Build & statis

- [ ] `composer validate` (dari root rilis).
- [ ] Lint PHP semua file yang berubah: `php -l` per file.
- [ ] Compile Python: `python -m py_compile` per file di `ai-service/`.
- [ ] Skrip shell: `bash -n scripts/lxc/*.sh`.

## 3. Tes

- [ ] `vendor/bin/codecept run` (atau `testing/run-tests.ps1`) lulus penuh
      tanpa skip.
- [ ] Blackbox HTTP lulus (lihat `docs/BLACKBOX_TEST_REPORT.md`).
- [ ] Uji privasi dokumen terbatas: 404 tanpa byte PDF, tidak muncul di
      pencarian/ringkasan/sitasi.

## 4. Push & verifikasi remote

- [ ] `git push origin release/jdih-final-acceptance` (tanpa force).
- [ ] `git ls-remote origin refs/heads/release/jdih-final-acceptance` sama
      dengan hash lokal.
- [ ] Komponen wajib ada di remote: `AI-SERVICE`, `frontend/controllers/AiController.php`,
      `frontend/controllers/DokumenController.php`, `frontend/controllers/SitemapController.php`,
      `frontend/views/site/tanya-ai.php`, `scripts/lxc/`, migrasi di
      `console/migrations/`.
- [ ] PR ke `main` dibuat; **tidak** di-merge otomatis.

## 5. Deployment (operator, di LXC Console)

Deployment nyata hanya dijalankan administrator di LXC Console. Agen tidak
mengeksekusinya. Urutan operasi tetap terpisah:

1. Deploy kode (rsync/git di LXC) + `php init --env=Production --overwrite=n`.
2. Migrasi skema (`php yii migrate --interactive=0`).
3. Sinkronisasi data (hanya bila perlu; jangan pernah restore dump lokal ke DB
   produksi dan jangan drop/truncate DB produksi).
4. Sinkronisasi upload (dari sumber yang disetujui).
5. Indexing AI (`/api/ai/index/rebuild` dengan token admin, bila layanan AI
   aktif) - situs tetap berfungsi tanpa AI.

## 6. Setelah deployment

- [ ] Halaman publik utama 200 dan katalog tampil.
- [ ] Dokumen terbatas tetap 404 dan tidak terindeks.
- [ ] Layanan AI (bila ada) `/health` ok; bila tidak ada, halaman Tanya AI
      tetap menampilkan pesan yang jelas.
- [ ] Log tidak berisi error fatal berulang.
