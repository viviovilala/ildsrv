# Deployment Native LXC - JDIH UPNVJT (Apache2 + PHP-FPM + PostgreSQL)

Panduan ini untuk container **LXC Debian/Ubuntu** tanpa Docker. Semua
perintah dijalankan **manual** oleh operator di LXC Console. Skrip di
`scripts/lxc/` tidak pernah dijalankan otomatis oleh aplikasi.

> **Penting:** skrip deploy tidak pernah mengubah `.env`, tidak pernah
> menghapus database, dokumen unggahan, atau backup. `.env` yang sudah ada
> selalu dipertahankan.

## Ringkasan stack

| Komponen | Paket / layanan native |
|---|---|
| Web server | Apache2 (`mod_rewrite`, `mod_headers`, `mod_proxy_fcgi`) |
| PHP | PHP-FPM 8.x + ekstensi `pgsql`, `pdo_pgsql`, `mbstring`, `intl`, `gd`, `zip`, `curl`, `xml`, `opcache` |
| Database | PostgreSQL (database yang sudah ada dipertahankan) |
| Dependensi PHP | Composer (`composer install` dari `composer.lock`) |
| Layanan AI | Python3 + venv + FastAPI/uvicorn (`jdih-ai.service`) |
| Ollama | **Tidak** dipasang otomatis (backend AI terpisah dan opsional) |

Docker **tidak dibutuhkan**. Konfigurasi Apache dan Docker bersifat
independen: `docker/nginx/default.conf` tetap ada untuk deployment Docker,
sedangkan `scripts/lxc/deploy.sh` menulis vhost Apache sendiri.

## Daftar skrip

| Skrip | Sifat | Fungsi |
|---|---|---|
| `prepare-environment.sh` | read-only kecuali `--install` | Satu perintah persiapan: OS, resource, paket, ekstensi PHP, Apache, PostgreSQL. Mode `--check` (default), `--plan`, `--install`, `--verify` |
| `check-environment.sh` | read-only | Alias selalu read-only dari `prepare-environment.sh --check` |
| `check-database.sh` | read-only | Versi PostgreSQL, ketersediaan pgvector, status migrasi (tanpa mengubah DB) |
| `verify-deployment.sh` | read-only | Pasca-deploy: halaman HTTP, aset (WebP), bundle Yii, layanan AI, DB |
| `selftest-linux.sh` | read-only | Uji perilaku skrip di Linux mana pun (sintaks, mode read-only, penanganan argumen) |
| `check-system.sh` | read-only | OS, resource, disk, service, port, status Ollama |
| `check-repository.sh` | read-only | Struktur repo, file wajib, `.env` (hanya status key), direktori runtime |
| `check-requirements.sh` | read-only | PHP + ekstensi, Composer, PostgreSQL, Python, Apache |
| `install-dependencies.sh` | **mengubah sistem** | `apt install` paket native (idempoten) |
| `setup-ai-service.sh` | **mengubah sistem** | venv AI + unit `jdih-ai.service` |
| `pre-deploy.sh` | read-only | Pra-cek sebelum deploy (`.env`, URL AI lokal, DB) |
| `preflight-db.sh` | read-only | Cek kompatibilitas migrasi/DB (hanya metadata, tanpa dump/restore) |
| `finalize.sh` | **mengubah sistem** | Finalisasi rilis bertahap & dapat dilanjutkan: `plan`/`run`/`verify`/`rollback` (lihat `docs/LXC_FINAL.md`) |
| `deploy.sh` | **mengubah sistem** | Composer, vhost Apache, migrasi, reload |
| `healthcheck.sh` | read-only | Status layanan, endpoint HTTP, DB, AI |
| `blackbox-test.sh` | read-only | Uji perilaku publik via HTTP |
| `rollback.sh` | **mengubah sistem** | Kembalikan konfigurasi Apache dari backup |

Setiap skrip mencetak baris `PASS`/`FAIL`/`CHECK`/`INFO` yang sudah
disanitasi dan keluar dengan kode yang bermakna (`0` sukses, `1` ada
kegagalan, `2` salah penggunaan, `3` pra-cek gagal).

## Privasi keluaran

- Tidak ada `set -x` (tracing) dan tidak ada telemetri.
- `.env` **tidak pernah** dicetak; skrip hanya menampilkan `KEY: SET/EMPTY`.
- Tidak ada token, password, atau URL berkredensial yang ditampilkan.

## 1. Persiapan

> **Urutan penting untuk host baru:** `php init` menulis `index.php`, `yii`,
> `.htaccess` dan konfigurasi `main-local.php`. Karena itu jalankan
> `deploy.sh` pada clone yang belum punya `.env`, **baru** buat `.env`.
> `deploy.sh` hanya mengisi file yang belum ada; file yang sudah ada
> (termasuk `.env` dan konfigurasi lokal) tidak pernah ditimpa.

Sebelum mulai, siapkan file `.env` dari contoh:

```bash
cp .env.example .env
# Edit .env: isi DB_*, COOKIE_VALIDATION_KEY_*, dan endpoint AI
```

Untuk deployment native, endpoint AI **wajib** diarahkan ke host lokal:

```dotenv
JDIH_AI_URL=http://127.0.0.1:8010
OLLAMA_BASE_URL=http://127.0.0.1:11434
```

`pre-deploy.sh` akan menolak nilai Docker seperti `http://ai-service:8010`
atau `http://host.docker.internal:11434` karena tidak dapat di-resolve di
host native.

> Jangan commit `.env`. File ini sudah dikecualikan dari Git.

## 2. Pemeriksaan awal (read-only)

```bash
# Semua sekaligus: satu perintah, tidak mengubah apa pun
bash scripts/lxc/prepare-environment.sh --check

# Lihat tepatnya tindakan apa yang akan dilakukan --install
bash scripts/lxc/prepare-environment.sh --plan

# Detail per area (read-only)
bash scripts/lxc/check-system.sh
bash scripts/lxc/check-repository.sh
bash scripts/lxc/check-requirements.sh
bash scripts/lxc/check-database.sh
```

`prepare-environment.sh` tidak meng-upgrade OS, tidak menghapus paket, dan
tidak mengganti instalasi PHP/Apache/PostgreSQL yang sudah ada.

## 3. Install dependensi

```bash
# Hanya paket yang belum terpasang; paket lama tidak di-upgrade
sudo bash scripts/lxc/prepare-environment.sh --install
# atau daftar paket eksplisit:
sudo bash scripts/lxc/install-dependencies.sh --yes

# Verifikasi ulang setelah instalasi
bash scripts/lxc/prepare-environment.sh --verify
```

## 4. Deployment aplikasi

```bash
bash scripts/lxc/pre-deploy.sh

# Read-only migration/DB compatibility check (metadata only).
bash scripts/lxc/preflight-db.sh

sudo bash scripts/lxc/deploy.sh --yes --hostname jdih.upnvjt.ac.id
```

`deploy.sh`:
1. Membackup konfigurasi Apache lama ke `/var/backups/jdih/<timestamp>/`.
2. Membuat direktori runtime dan assets milik user web.
3. Menjalankan `composer install`.
4. Mengisi file bootstrap yang belum ada (`index.php`, `yii`, `.htaccess`)
   lewat `php init --env=Production --overwrite=n`. File yang sudah ada tidak
   disentuh.
5. Menulis vhost Apache (`/etc/apache2/sites-available/jdih.conf`) dan
   memvalidasinya dengan `apache2ctl configtest` sebelum reload.
6. Menjalankan migrasi database **maju saja** (tidak pernah drop).
7. Reload Apache dan restart layanan AI bila sudah terpasang.

## 5. Layanan AI (opsional)

```bash
sudo bash scripts/lxc/setup-ai-service.sh --yes --port 8010
```

Skrip ini **tidak** memasang atau menjalankan Ollama. Jika Ollama tidak
berjalan, halaman **Tanya AI** tetap tampil dengan status "tidak tersedia"
yang terbaca (bukan halaman error).

## 6. Verifikasi

```bash
bash scripts/lxc/healthcheck.sh
bash scripts/lxc/blackbox-test.sh --url http://127.0.0.1/
bash scripts/lxc/verify-deployment.sh --base-url http://127.0.0.1
```

`verify-deployment.sh` memeriksa halaman utama, aset CSS/JS dan maskot YUPI
(termasuk MIME `image/webp`), bundle aset Yii yang ter-publish, endpoint AI
yang (bila tidak tercapai) harus terdegradasi dengan rapi, dan PostgreSQL.
Port AI/Ollama yang terbuka ke publik dilaporkan sebagai FAIL tanpa diubah.

Status yang digunakan: **PASS**, **FAIL**, **BLOCKED**, **NOT RUN**,
**NOT APPLICABLE**. PASS hanya dilaporkan bila ada bukti nyata.

## 7. Rollback

```bash
# Melihat backup terakhir tanpa mengubah apa pun
sudo bash scripts/lxc/rollback.sh

# Benar-benar mengembalikan konfigurasi Apache
sudo bash scripts/lxc/rollback.sh --yes
```

`rollback.sh` hanya memulihkan **konfigurasi**. Database, dokumen, dan `.env`
tidak disentuh.

## Troubleshooting

| Gejala | Pemeriksaan |
|---|---|
| 502 Bad Gateway | `systemctl status php*-fpm`; socket `/run/php/php-fpm.sock` |
| Halaman tanpa CSS | `frontend/web/assets` harus writable oleh user web |
| Tanya AI "tidak tersedia" | `curl http://127.0.0.1:11434/api/tags`; `JDIH_AI_URL` |
| DB tidak terhubung | `pg_isready`; cek `DB_*` di `.env` (jangan dicetak) |
| Permission denied runtime | `chown -R <webuser> frontend/runtime backend/runtime` |

## Catatan keamanan

- Hanya `/index.php` dan `/backend/index.php` yang boleh mengeksekusi PHP;
  trik path-info seperti `/index.php/foo` ditolak.
- Direktori internal (`vendor`, `console`, `testing`, `DATABASE`, `.git`,
  `runtime`, `config`, dll.) ditolak vhost.
- File `.env`, backup, log, dan SQL ditolak Apache.
- Lampiran dokumen di `uploads/dokumen` dan `common/dokumen` hanya boleh
  dilayani lewat controller Yii yang memeriksa `akses_lampiran`; akses file
  statis langsung ditolak Apache maupun nginx.

## Bukti uji (2026-12-27)

| Uji | Hasil |
|---|---|
| `scripts/lxc/selftest-linux.sh` (Debian 12) | 27 tes, 27 lulus, 0 gagal |
| `testing/acceptance/lxc-update-drill.sh` (Debian 12) | 33 pass, 0 fail |
| `testing/acceptance/lxc-recovery-drill.sh` (postgres:16-alpine) | 16 pass, 0 fail |
| `scripts/lxc/blackbox-test.sh --url http://localhost:18080` | 31 cek, 0 gagal |

Semua dijalankan di container terisolasi, bukan di host produksi. Deploy
produksi ke LXC tetap **NOT RUN** (langkah operator). Ikuti
`docs/PERINTAH_OPERATOR_LXC.md`.
