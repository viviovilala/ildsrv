# Finalisasi rilis LXC - `scripts/lxc/finalize.sh`

Runner finalisasi bertahap dan dapat dilanjutkan untuk host LXC native. Ia
menggantikan deploy serba-bisa saat pergantian rilis: setiap fase yang
mengubah sistem dicatat (checkpoint) di direktori operasi privat sehingga run
yang terputus (terminal ditutup, SSH hilang) dilanjutkan dari langkah pertama
yang belum selesai, bukan diulang dari awal.

## Antarmuka

```bash
bash scripts/lxc/finalize.sh plan     /opt/ildsrv <SHA_MAIN_40>
bash scripts/lxc/finalize.sh run      /opt/ildsrv <SHA_MAIN_40>
bash scripts/lxc/finalize.sh verify   /opt/ildsrv <SHA_MAIN_40>
bash scripts/lxc/finalize.sh rollback /opt/ildsrv <SHA_MAIN_40>
```

`<SHA_MAIN_40>` adalah commit lengkap 40 karakter heksadesimal huruf kecil.
Jalankan sebagai **root** di host LXC. `plan` dan `verify` bersifat read-only.

| Kode keluar | Arti |
|---|---|
| `0` | sukses |
| `1` | ada pemeriksaan gagal |
| `2` | salah penggunaan (argumen) |
| `3` | pra-cek / diblokir (non-Linux, bukan root, bukan repo, SHA tidak ada, lock aktif) |
| `4` | perlu tindakan operator (konflik belum diputuskan, persetujuan aktivasi belum ada) |
| `5` | rollback diperlukan (aktivasi gagal atau verifikasi pasca-aktivasi gagal) |

## Fase `run`

| # | Fase | Sifat |
|---|---|---|
| 1 | `preflight` | read-only: argumen, repo, SHA, akses, kapasitas, layanan |
| 2 | `backup` | salinan privat: webroot, lokasi konfigurasi lokal, unggahan, vhost Apache, unit layanan, dump PostgreSQL (`pg_dump -Fc`) |
| 3 | `restore-drill` | restore dump ke database scratch terisolasi lalu bandingkan jumlah tabel |
| 4 | `stage` | ekspor rilis (`git archive`) ke direktori staging terpisah |
| 5 | `conflicts` | daftar perubahan lokal vs rilis; operator memutuskan tiap path |
| 6 | `resolutions` | terapkan keputusan operator ke kandidat |
| 7 | `candidate-test` | sintaks PHP/shell/Python kandidat |
| 8 | `activation` | gerbang persetujuan, lalu arahkan vhost ke kandidat dan reload Apache |
| 9 | `verify` | cek HTTP pasca-aktivasi |

Sebelum setiap fase yang mengubah sistem, dependensi fase itu divalidasi ulang
(repo, SHA, backup, kandidat) agar run yang dilanjutkan tidak memakai state
basi.

## Konflik lokal

`conflicts` menulis daftar `TYPE <path>` / `CONTENT <path>` ke direktori
operasi privat dan membuat `RESOLVE_INSTRUCTIONS.txt`. Tidak ada konflik yang
diselesaikan otomatis. Operator menulis `resolutions.conf`:

```
keep-local <path>
keep-release <path>
merged <path>
```

`merged` dibaca dari `resolved/<path>`. Setiap path wajib punya keputusan.
Nama path konfigurasi/data privat tidak dicetak ke layar.

## Persetujuan aktivasi

Aktivasi tidak pernah berjalan tanpa persetujuan tertulis:

```bash
touch /root/jdih-operations/<SHA>/APPROVE_ACTIVATION
touch /root/jdih-operations/<SHA>/APPROVE_MIGRATION   # hanya bila migrasi live diperlukan
```

Kemudian ulangi `run`. Tanpa file itu runner gagal-tertutup (exit `4`).

## Direktori operasi

`/root/jdih-operations/<SHA>/` (mode `0700`, umask `077`) berisi checkpoint
fase, backup, kandidat, laporan konflik, dan panduan. Direktori ini berada di
luar webroot.

## Rollback

```bash
bash scripts/lxc/finalize.sh rollback /opt/ildsrv <SHA_MAIN_40>
```

Rollback hanya mengembalikan vhost Apache dari `jdih.conf.previous` dan
idempoten (aman diulang). Database, unggahan, dan `.env` **tidak** disentuh.
Migrasi bersifat maju saja; rollback skema memerlukan restore backup database
yang sudah terverifikasi (lihat `docs/ROLLBACK.md`).

## Jaminan

- Direktori sumber diambil dari `BASH_SOURCE`, bukan dari direktori kerja.
- Git hanya dibaca dari `<APP_DIR>`.
- `.env` tidak pernah dibaca isinya (hanya nama database lewat satu grep), tidak pernah dicetak, dan tidak disalin.
- Kode aplikasi, Composer, dan pip tidak berjalan sebagai root.
- Tidak ada vhost Apache lain yang disentuh.
- Tidak ada `set -x`; keluaran hanya baris status yang sudah disanitasi.

## Pengujian

Runner diuji perilaku di container Linux sekali pakai (`ubuntu:22.04`, dengan
PostgreSQL dan Apache lokal di dalamnya), bukan pada proyek atau LXC lain.
Cakupan: validasi argumen, `plan` read-only, alur `run` penuh dengan operator
simulasi, checkpoint/resume, gerbang konflik, gerbang persetujuan, aktivasi,
verifikasi, rollback idempoten, kegagalan backup yang menghentikan run sebelum
aktivasi, dan drill restore yang gagal-tertutup. Hasil: 40 pemeriksaan, 0 gagal.

## Batas lingkungan

Deployment nyata, TLS, dan konfigurasi backup server hanya dapat dijalankan
operator di console LXC. Runner ini tidak dijalankan otomatis oleh aplikasi.

## Skrip pendamping

| Skrip | Mode | Fungsi |
|---|---|---|
| `prepare-environment.sh` | `--check` (default), `--plan`, `--install`, `--verify` | Satu perintah persiapan host: OS, resource, paket, ekstensi PHP, Apache, PostgreSQL. Hanya `--install` yang mengubah sistem, dan hanya menambah paket yang hilang (`--no-upgrade`, tidak pernah menghapus). |
| `check-environment.sh` | read-only | Alias selalu read-only dari `prepare-environment.sh --check`. |
| `check-database.sh` | read-only | Versi PostgreSQL, ketersediaan pgvector, dan status migrasi. Tidak pernah membuat/mengubah/menghapus database. |
| `verify-deployment.sh` | read-only | Verifikasi pasca-deploy lewat HTTP: halaman publik, aset (termasuk MIME WebP), bundle Yii ter-publish, endpoint AI, PostgreSQL. |
| `preflight-db.sh` | read-only | Pra-cek kompatibilitas migrasi database. |
| `selftest-linux.sh` | read-only | Uji perilaku skrip di Linux apa pun: sintaks, mode read-only tidak menjalankan `apt`, penanganan argumen. |

## Pengujian 2026-12-27 (container terisolasi)

| Uji | Hasil |
|---|---|
| `scripts/lxc/selftest-linux.sh` (Debian 12) | 27 tes, 27 lulus, 0 gagal |
| `testing/acceptance/lxc-update-drill.sh` (Debian 12) | 33 pass, 0 fail |
| `testing/acceptance/lxc-recovery-drill.sh` (postgres:16-alpine) | 16 pass, 0 fail |
| `scripts/lxc/blackbox-test.sh --url http://localhost:18080` | 31 cek, 0 gagal |

`lxc-update-drill.sh` menjalankan `deploy.sh`/`rollback.sh` sungguhan terhadap
instalasi lama simulasi: `.env` dipertahankan byte-per-byte, database tidak
disentuh, vhost lama disimpan lalu dipulihkan, dan penolakan tanpa `--yes` atau
tanpa `.env` berjalan.

`lxc-recovery-drill.sh` menjalankan `pg_dump -Fc` dan restore ke database
scratch terisolasi: jumlah tabel, baris dan isi cocok, dump terpotong ditolak
(`pg_restore --exit-on-error`), checksum salah ditolak, dan tidak ada database
tersisa. Ini mencerminkan jalur `backup_database`/`restore_drill` di
`finalize.sh`; `finalize.sh` sendiri butuh root dan host systemd penuh sehingga
tidak dijalankan di container.

Semua skrip memakai `set +x`, `set -euo pipefail`, `umask 077`, dan tidak
pernah mencetak isi `.env` atau kredensial.
