# PERINTAH OPERATOR — Deploy ke LXC (native, Apache + PHP-FPM + PostgreSQL)

Dokumen ini adalah lembar perintah siap salin untuk operator di LXC Console.
**Deployment produksi belum dijalankan** oleh tim pengembangan. Semua langkah di
bawah adalah tindakan operator, dijalankan di host target, bukan di mesin
pengembangan.

Cabang rilis: `release/jdih-final-acceptance`
Commit yang diuji: `0919e446585c346dee66c4047f7fef1522bc8c46`

Setiap perintah diawali `cd /opt/ildsrv`. Jangan pernah menyalin nilai `.env`
ke tiket, chat, atau log. Skrip di `scripts/lxc/` tidak pernah mencetak isi
`.env`.

Batas yang perlu diketahui sebelum mulai:

- Migrasi hanya maju. `m261202_160000_live_siridum_bridge` **tidak punya
  method `down()`**, jadi tidak ada rollback migrasi otomatis. Satu-satunya
  jalan pulang adalah dump database dari langkah 7.
- `rollback.sh` **hanya** memulihkan konfigurasi Apache. Itu bukan rollback
  penuh untuk kode, database, atau indeks AI.
- Layanan AI mendengarkan di `127.0.0.1:8010` dan tidak diekspos ke web.
- Docker tidak dibutuhkan untuk produksi.

---

## Bagian A — Pemeriksaan awal (langkah 1-5)

### 1. Masuk ke direktori aplikasi

```bash
cd /opt/ildsrv
```

Semua perintah berikut dijalankan dari direktori ini.

### 2. Tentukan user web dari pemilik direktori

Skrip memakai pemilik `/opt/ildsrv` sebagai user web; jangan berasumsi
`www-data`:

```bash
cd /opt/ildsrv
WEBUSER="$(stat -c '%U' /opt/ildsrv)"
echo "user web: ${WEBUSER}"
```

### 3. Cek identitas repositori dan pastikan checkout bersih

```bash
cd /opt/ildsrv
sudo bash scripts/lxc/check-repository.sh
```

Ini memeriksa commit, remote, dan apakah ada perubahan lokal. Hasil yang
diharapkan: commit yang diuji, working tree bersih. Jika ada perubahan lokal,
**berhenti** dan koordinasikan dengan admin — jangan paksa.

### 4. Cek alat, sistem, dan lingkungan (semuanya hanya membaca)

```bash
cd /opt/ildsrv
sudo bash scripts/lxc/check-requirements.sh
sudo bash scripts/lxc/check-system.sh
sudo bash scripts/lxc/check-environment.sh
```

Tidak ada yang dipasang atau diubah. Lanjut hanya jika tidak ada `FAIL`.

### 5. Pre-flight sebelum deploy

```bash
cd /opt/ildsrv
sudo bash scripts/lxc/pre-deploy.sh
```

Hasil yang diharapkan diakhiri `RESULT: PASS`. Ini juga memastikan `.env` dan
database yang sudah ada tidak akan ditimpa, dan tidak ada hostname Docker yang
bocor ke konfigurasi native.

---

## Bagian B — Ambil kode rilis (langkah 6-8)

### 6. Periksa apa yang akan berubah sebelum menarik kode

Jangan jalankan `git pull` tanpa memeriksa dulu:

```bash
cd /opt/ildsrv
sudo -u "${WEBUSER}" git fetch origin
sudo -u "${WEBUSER}" git status --short
sudo -u "${WEBUSER}" git log --oneline HEAD..origin/release/jdih-final-acceptance
```

Pastikan `git status --short` **kosong**. Jika ada perubahan lokal, hentikan.

### 7. Fast-forward ke commit rilis (bukan merge, bukan reset)

```bash
cd /opt/ildsrv
sudo -u "${WEBUSER}" git merge --ff-only origin/release/jdih-final-acceptance
sudo -u "${WEBUSER}" git rev-parse HEAD
sudo -u "${WEBUSER}" git merge-base --is-ancestor 0919e446585c346dee66c4047f7fef1522bc8c46 HEAD && echo "TESTED COMMIT PRESENT"
```

`git rev-parse HEAD` harus mengembalikan tip cabang rilis (`origin/release/jdih-final-acceptance`,
sama dengan `git rev-parse origin/release/jdih-final-acceptance`). Perintah kedua harus mencetak
`TESTED COMMIT PRESENT`: commit yang diuji (`0919e446...`) adalah commit kode; tip cabang boleh
berisi commit dokumentasi tambahan di atasnya. Kode yang berjalan adalah kode di `0919e446...`.

### 8. Cadangkan database SEBELUM migrasi

Wajib, karena migrasi tidak bisa dibatalkan otomatis:

```bash
cd /opt/ildsrv
sudo -u postgres pg_dump -Fc siridum > /var/backups/jdih-siridum-$(date +%Y%m%d%H%M%S).dump
ls -lh /var/backups/jdih-siridum-*.dump | tail -n 1
```

Catat nama berkas dump. Berkas ini satu-satunya jalan pulang bila migrasi
bermasalah.

### 9. Pre-flight database (hanya membaca)

```bash
cd /opt/ildsrv
sudo bash scripts/lxc/preflight-db.sh
```

Tidak menulis, tidak memulihkan, tidak menghapus. Hanya melaporkan metadata
migrasi dan kesesuaian. Lanjut hanya jika tidak ada `FAIL`.

---

## Bagian C — Deploy dan migrasi (langkah 10-13)

### 10. Jalankan deploy (idempoten)

```bash
cd /opt/ildsrv
sudo bash scripts/lxc/deploy.sh --yes --hostname jdih.upnjatim.ac.id
```

Yang dilakukan (semua idempoten):

- mencadangkan vhost Apache lama ke `/var/backups/jdih/<timestamp>/`,
- menulis manifest (timestamp, hostname, commit),
- membuat direktori runtime dan aset,
- `composer install` dari `composer.lock`,
- membuat file bootstrap yang belum ada (`index.php`, `yii`, `.htaccess`),
- menulis vhost Apache yang diperketat,
- menautkan socket PHP-FPM,
- mengaktifkan modul Apache dan situs,
- `configtest` lalu reload Apache,
- menjalankan `php yii migrate --interactive=0` (maju saja),
- merestart layanan AI bila sudah terpasang.

`.env` **tidak pernah diubah**. Database **tidak pernah di-drop**. Hasil yang
diharapkan diakhiri `RESULT: PASS`.

### 11. Verifikasi migrasi yang diterapkan

```bash
cd /opt/ildsrv
sudo -u "${WEBUSER}" php yii migrate/history 5 --interactive=0
```

Pastikan migrasi terbaru tercatat diterapkan. Jangan menjalankan
`migrate/down`.

### 12. Pastikan database sehat

```bash
cd /opt/ildsrv
sudo bash scripts/lxc/check-database.sh
```

Hanya membaca versi PostgreSQL, ketersediaan pgvector, dan status migrasi.
Tidak mencetak baris tabel maupun nilai `.env`.

### 13. Verifikasi deployment

```bash
cd /opt/ildsrv
sudo bash scripts/lxc/verify-deployment.sh
```

Memeriksa Apache/PHP, aset (termasuk WebP), halaman publik, layanan AI, dan
database. Tidak mengubah konfigurasi dan tidak membaca nilai `.env`.

---

## Bagian D — Layanan AI dan indeks dokumen (langkah 14-19)

### 14. Periksa kesehatan layanan AI

```bash
cd /opt/ildsrv
sudo bash scripts/lxc/healthcheck.sh
```

Memeriksa Apache, beranda, katalog kanonik, layanan AI, dan PostgreSQL.

### 15. Cek endpoint layanan AI dari dalam host

Layanan AI hanya mendengar di `127.0.0.1:8010`, jadi uji dari dalam host:

```bash
cd /opt/ildsrv
curl -sS http://127.0.0.1:8010/health
curl -sS http://127.0.0.1:8010/ready
```

`/ready` melaporkan status database, Ollama, dan indeks. Bila Ollama tidak
tersedia, `/ready` tetap menjawab dan aplikasi menampilkan keadaan tidak
tersedia yang jujur.

### 16. Uji endpoint admin AI menolak tanpa token (harus 403)

```bash
cd /opt/ildsrv
curl -sS -o /dev/null -w 'ai rebuild tanpa token -> %{http_code}\n' \
  -X POST http://127.0.0.1:8010/api/ai/index/rebuild
```

Hasil yang diharapkan: `403`.

### 17. Periksa unit systemd layanan AI (non-root)

```bash
cd /opt/ildsrv
systemctl status jdih-ai.service --no-pager | head -n 12
```

Unit dijalankan sebagai pemilik `/opt/ildsrv` (bukan `root` bila pemiliknya
bukan root) dan mengikat ke loopback.

### 18. Setelah Ollama tersedia, jalankan indeks ulang yang disetujui

Indeks ulang **terpisah** dari deploy dan migrasi. Lakukan hanya setelah
Ollama (`qwen3:8b`, `embeddinggemma:latest`, dimensi 768) dapat dijangkau:

```bash
cd /opt/ildsrv
# gunakan token admin dari .env secara lokal, jangan dicetak ke log
read -r -s -p "JDIH_AI_ADMIN_TOKEN: " TOKEN; echo
curl -sS -X POST -H "X-Admin-Token: ${TOKEN}" \
  http://127.0.0.1:8010/api/ai/index/rebuild
unset TOKEN
```

Langkah ini memperbaiki baris berstatus `failed/OllamaError` menjadi status
ekstraksi yang benar. Tidak ada data palsu yang dibuat; dokumen tanpa PDF yang
berwenang tetap `metadata_only`.

### 19. Cek status indeks AI setelah indeks ulang

```bash
cd /opt/ildsrv
curl -sS http://127.0.0.1:8010/api/ai/index/status
```

Perhatikan `by_status`. Status `failed/OllamaError` seharusnya turun setelah
Ollama tersedia; `restricted` tetap `3` dan tanpa chunk.

---

## Bagian E — Smoke test pasca-deploy (langkah 20-23)

### 20. Uji dua halaman kritis dari luar host

```bash
curl -sS -o /dev/null -w '%{http_code}\n' https://jdih.upnjatim.ac.id/
curl -sS -o /dev/null -w '%{http_code}\n' https://jdih.upnjatim.ac.id/backend/site/login
```

Hasil yang diharapkan: `200` untuk keduanya.

### 21. Uji privasi lampiran terbatas (harus 404)

```bash
for id in 5181 5182 5183; do
  curl -sS -o /dev/null -w "dokumen $id download -> %{http_code}\n" \
    "https://jdih.upnjatim.ac.id/dokumen/download?id=$id"
done
```

Hasil yang diharapkan: `404` untuk ketiganya. Dokumen berhak publik 5187 harus
`200`:

```bash
curl -sS -o /dev/null -w 'dokumen 5187 download -> %{http_code}\n' \
  "https://jdih.upnjatim.ac.id/dokumen/download?id=5187"
```

### 22. Uji black-box HTTP

```bash
cd /opt/ildsrv
sudo bash scripts/lxc/blackbox-test.sh --url https://jdih.upnjatim.ac.id
```

Memeriksa status code, redirect permanen, tepat satu tag kanonik, dokumen
terbatas tetap privat, dan Tanya AI menurun dengan jujur.

### 23. Uji ulang kesehatan

```bash
cd /opt/ildsrv
sudo bash scripts/lxc/healthcheck.sh
```

---

## Bagian F — Bila gagal dan batas aman (langkah 24-25)

### 24. Rollback bila diperlukan (Apache saja) dan pemulihan database

Rollback skrip hanya memulihkan konfigurasi Apache. Database, dokumen
terunggah, dan `.env` **tidak disentuh**:

```bash
cd /opt/ildsrv
sudo bash scripts/lxc/rollback.sh --yes
```

Atau pilih cadangan tertentu:

```bash
cd /opt/ildsrv
ls -1d /var/backups/jdih/*/
sudo bash scripts/lxc/rollback.sh --backup /var/backups/jdih/<timestamp> --yes
```

Rollback **tidak** membatalkan migrasi. Bila migrasi bermasalah, hentikan
aplikasi lalu pulihkan database dari dump langkah 8:

```bash
cd /opt/ildsrv
sudo systemctl stop apache2
sudo -u postgres pg_restore -d siridum --clean --if-exists /var/backups/jdih-siridum-<timestamp>.dump
sudo systemctl start apache2
```

Ini adalah satu-satunya jalan pulang untuk migrasi.

### 25. Batas yang TIDAK boleh dilakukan

- Jangan `git pull` tanpa memeriksa `git status` lebih dulu.
- Jangan `git reset --hard` atau `git push --force` di host produksi.
- Jangan mengubah atau mencetak isi `.env`.
- Jangan menjalankan `migrate/down` untuk `m261202_160000_live_siridum_bridge`.
  Migrasi itu tidak punya method `down()`.
- Jangan me-restart Ollama bersama (`ollama serve` di host bersama).
- Jangan menghapus volume Docker atau database lama (`ildis_v4`).
- Jangan menganggap `rollback.sh` sebagai rollback kode/DB/AI penuh.
- Jangan menjalankan Docker sebagai kebutuhan produksi.

---

## Bukti uji yang sudah dilakukan

| Uji | Hasil | Catatan |
|---|---|---|
| Drill update + rollback LXC (Debian 12 terisolasi, skrip asli) | 33 cek, 0 gagal | `.env` identik byte-per-byte, database utuh, vhost dipulihkan |
| Acceptance backend terautentikasi (stack terisolasi) | 16 + 10 + 8 + 28 + 6 assertion, 0 gagal | akun sintetis, RBAC dibaca dari produksi |
| Inventaris rute backend (11 controller tanpa view) | 49 dengan view, 1 alias, 10 retired, 0 yatim | alias 302 + parameter terjaga, retired 410, tanpa grant 403 |
| AI/IR/RAG (black box + ingest + semantik) | 36 + 6 + 11 lulus, 0 gagal | Ollama hidup; generasi nyata dan abstain terverifikasi |
| IR held-out dengan query embedding nyata | MRR 0.8125, nDCG@10 0.851, Recall@5 1.000, abstain 3/3 | 8 held-out query, 3 kontrol tak terjawab |
| Suite Codeception terisolasi | 121 tes, 558 assertion | 0 gagal |
| Deployment LXC sungguhan | **NOT RUN** | tugas operator, lihat langkah 1-25 |
