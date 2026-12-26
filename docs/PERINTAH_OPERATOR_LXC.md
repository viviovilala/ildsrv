# PERINTAH OPERATOR — Deploy ke LXC (native, Apache + PHP-FPM + PostgreSQL)

Dokumen ini adalah lembar perintah siap salin untuk operator di LXC Console.
**Deployment produksi belum dijalankan** oleh tim pengembangan. Semua langkah di
bawah adalah tindakan operator, dijalankan di host target, bukan di mesin
pengembangan.

Cabang rilis: `release/jdih-final-acceptance`
Commit yang diuji: `1053521`

Setiap perintah diawali `cd /opt/ildsrv`. Jangan pernah menyalin nilai `.env`
ke tiket, chat, atau log.

---

## 0. Prasyarat (sekali saja, sebelum deploy)

```bash
cd /opt/ildsrv
sudo bash scripts/lxc/pre-deploy.sh
```

Perintah ini hanya membaca dan melaporkan. Hasil yang diharapkan diakhiri
`RESULT: PASS`. Jika ada `FAIL`, jangan lanjutkan.

Cek ketersediaan alat:

```bash
cd /opt/ildsrv
sudo bash scripts/lxc/check-requirements.sh
sudo bash scripts/lxc/check-system.sh
sudo bash scripts/lxc/check-environment.sh
```

---

## 1. Ambil kode terbaru (tanpa `git pull` buta)

Jangan jalankan `git pull` tanpa memeriksa dulu. Periksa apa yang akan berubah.
Skrip deploy memakai pemilik direktori `/opt/ildsrv` sebagai user web, jadi
tentukan dulu user tersebut (biasanya `www-data`):

```bash
cd /opt/ildsrv
WEBUSER="$(stat -c '%U' /opt/ildsrv)"
echo "user web: ${WEBUSER}"
```

Periksa apa yang akan berubah:

```bash
cd /opt/ildsrv
sudo -u "${WEBUSER}" git fetch origin
sudo -u "${WEBUSER}" git status --short
sudo -u "${WEBUSER}" git log --oneline HEAD..origin/release/jdih-final-acceptance
```

Pastikan `git status --short` **kosong** (tidak ada perubahan lokal yang akan
tertimpa). Jika ada perubahan lokal, hentikan dan koordinasikan dengan admin.

Bila bersih, fast-forward saja (bukan merge, bukan reset):

```bash
cd /opt/ildsrv
sudo -u "${WEBUSER}" git merge --ff-only origin/release/jdih-final-acceptance
sudo -u "${WEBUSER}" git rev-parse HEAD
```

Hasil yang diharapkan: commit `1053521` (atau lebih baru yang sudah diuji).

---

## 2. Cadangkan database SEBELUM migrasi

Migrasi berjalan maju saja. **Tidak ada rollback otomatis** untuk migrasi
`m261202_160000_live_siridum_bridge` (migrasi itu tidak punya method `down()`
sama sekali). Karena itu cadangan ini wajib.

```bash
cd /opt/ildsrv
sudo -u postgres pg_dump -Fc siridum > /var/backups/jdih-siridum-$(date +%Y%m%d%H%M%S).dump
ls -lh /var/backups/jdih-siridum-*.dump | tail -n 1
```

Catat nama berkas dump-nya. Berkas ini satu-satunya jalan pulang bila migrasi
bermasalah.

---

## 3. Jalankan deploy

```bash
cd /opt/ildsrv
sudo bash scripts/lxc/deploy.sh --yes --hostname jdih.upnjatim.ac.id
```

Yang dilakukan skrip (semua idempoten):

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

`.env` **tidak pernah diubah**. Database **tidak pernah di-drop**.

Hasil yang diharapkan diakhiri `RESULT: PASS`.

---

## 4. Verifikasi setelah deploy

```bash
cd /opt/ildsrv
sudo bash scripts/lxc/verify-deployment.sh
sudo bash scripts/lxc/healthcheck.sh
sudo bash scripts/lxc/check-database.sh
```

Uji dari luar host:

```bash
curl -sS -o /dev/null -w '%{http_code}\n' https://jdih.upnjatim.ac.id/
curl -sS -o /dev/null -w '%{http_code}\n' https://jdih.upnjatim.ac.id/backend/site/login
```

Hasil yang diharapkan: `200` untuk keduanya.

Uji privasi lampiran terbatas (harus `404`, bukan `200`):

```bash
for id in 5181 5182 5183; do
  curl -sS -o /dev/null -w "dokumen $id download -> %{http_code}\n" \
    "https://jdih.upnjatim.ac.id/dokumen/download?id=$id"
done
```

Uji endpoint admin AI harus menolak tanpa token (harus `403`). Layanan AI
hanya mendengar di `127.0.0.1:8010`, jadi uji dari dalam host:

```bash
# port default dari setup-ai-service.sh adalah 8010
curl -sS -o /dev/null -w 'ai rebuild tanpa token -> %{http_code}\n' \
  -X POST http://127.0.0.1:8010/api/ai/index/rebuild
```

Hasil yang diharapkan: `403`. Layanan AI tidak diekspos ke web
(nginx menolak `/ai-service/` dengan 404 dan uvicorn mengikat ke loopback saja).
Bila `JDIH_AI_URL` di `.env` memakai port lain, ganti `8010` sesuai nilai itu.

Cek kesiapan layanan AI dari host:

```bash
curl -sS http://127.0.0.1:8010/health
curl -sS http://127.0.0.1:8010/ready
```

---

## 5. Bila ada yang gagal: rollback

Rollback hanya memulihkan konfigurasi Apache. Database, dokumen terunggah dan
`.env` **tidak disentuh**.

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

Rollback **tidak** membatalkan migrasi. Bila migrasi bermasalah, pulihkan
database dari dump langkah 2:

```bash
cd /opt/ildsrv
sudo -u postgres pg_restore -d siridum --clean --if-exists /var/backups/jdih-siridum-<timestamp>.dump
```

Hentikan dulu aplikasi selama restore:

```bash
cd /opt/ildsrv
sudo systemctl stop apache2
# ... pg_restore di sini ...
sudo systemctl start apache2
```

---

## 6. Yang TIDAK boleh dilakukan

- Jangan `git pull` tanpa memeriksa `git status` lebih dulu.
- Jangan `git reset --hard` atau `git push --force` di host produksi.
- Jangan mengubah atau mencetak isi `.env`.
- Jangan menjalankan `migrate/down` untuk `m261202_160000_live_siridum_bridge`.
  Migrasi itu **tidak punya method `down()`** sama sekali, jadi tidak bisa
  dibatalkan. Satu-satunya jalan pulang adalah dump database dari langkah 2.
- Jangan me-restart Ollama bersama (`ollama serve` di host bersama).
- Jangan menghapus volume Docker atau database lama (`ildis_v4`) bila masih ada.

---

## 7. Bukti uji yang sudah dilakukan (2026-12-26)

| Uji | Hasil | Catatan |
|---|---|---|
| Drill update + rollback LXC (Debian 12 terisolasi, skrip asli) | 33 cek, 0 gagal | `.env` identik byte-per-byte, database utuh, vhost dipulihkan |
| Acceptance backend terautentikasi (stack terisolasi) | 34 assertion, 0 gagal | akun sintetis, RBAC dibaca dari produksi |
| AI/IR/RAG (black box + semantik) | 29 + 11 lulus, 0 gagal, 1 skip | Ollama mati; kontrak degradasi diuji |
| Suite Codeception terisolasi | 121 tes, 558 assertion | 0 gagal |
| CI GitHub PR #4 | `release` PASS; `build-and-push` PASS (multi-arch) | `docker` skipped sesuai desain |
| Deployment LXC sungguhan | **NOT RUN** | tugas operator, lihat langkah 1-4 |
