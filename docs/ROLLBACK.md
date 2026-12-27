# Rollback - JDIH UPNVJT (native LXC)

Rollback dijalankan oleh administrator di LXC Console. Agen tidak
mengeksekusinya di LXC nyata.

Tujuan: mengembalikan sistem ke keadaan sebelum perubahan tanpa pernah
menghapus data. Tidak ada langkah di bawah ini yang menjalankan `git reset`,
`git clean`, `DROP`, `TRUNCATE`, atau memulihkan dump secara otomatis ke
database live.

## Prinsip

- **Konfigurasi** (vhost Apache, unit systemd) dapat di-rollback otomatis.
- **Kode** di-rollback dengan kembali ke commit/tag yang tercatat
  (fast-forward ke versi sebelumnya), bukan dengan menulis ulang sejarah.
- **Database, dokumen unggahan, dan `.env` tidak pernah disentuh** oleh skrip
  rollback. Migrasi bersifat maju saja (forward-only).
- Selalu ambil bukti (output skrip) sebelum dan sesudah rollback.

## Level 0: Rollback konfigurasi Apache (otomatis)

`deploy.sh` menyimpan konfigurasi lama di `/var/backups/jdih/<timestamp>/`.
`rollback.sh` memulihkan **konfigurasi saja** - database, dokumen, dan `.env`
tidak disentuh:

```bash
cd /opt/ildsrv
sudo bash scripts/lxc/rollback.sh                 # lihat backup terakhir, tanpa mengubah apa pun
sudo bash scripts/lxc/rollback.sh --yes            # pulihkan konfigurasi Apache
sudo bash scripts/lxc/rollback.sh --backup /var/backups/jdih/<timestamp> --yes
sudo apache2ctl configtest && sudo systemctl reload apache2
```

## Level 1: Rollback kode (paling umum)

Simpan hash rilis sebelumnya sebelum deploy. Di LXC:

```bash
cd /opt/ildsrv
git status --short          # pastikan tidak ada perubahan lokal
git log --oneline -5        # catat SHA saat ini dan SHA tujuan
git checkout <SHA_SEBELUMNYA>
composer install --no-dev --optimize-autoloader
php yii cache/flush-all
```

Lalu jalankan ulang langkah bootstrap bila perlu
(`php init --env=Production --overwrite=n`) dan restart layanan web/AI sesuai
prosedur LXC.

Jangan gunakan `git reset --hard`, `git clean -fd`, atau force push.

Tidak ada migrasi yang perlu dibatalkan untuk rollback kode biasa karena
migrasi rilis ini bersifat aditif (kolom/tabel baru). Kode lama tetap berjalan
dengan skema yang lebih baru.

## Level 2: Rollback skema (hanya bila operator memutuskan)

Bila migrasi baru benar-benar harus dibatalkan:

1. Ambil backup penuh dan terverifikasi lebih dulu.
2. `php yii migrate/down <jumlah>` untuk migrasi rilis ini saja - jangan
   pernah drop/truncate database produksi.
3. Ulangi health check aplikasi dan AI.

Migrasi `m261202_160000_live_siridum_bridge` **tidak memiliki rollback
otomatis**; pembatalannya memerlukan keputusan eksplisit administrator.

## Level 3: Rollback layanan AI

```bash
cd /opt/ildsrv
sudo systemctl stop jdih-ai.service
# Kembalikan kode AI ke SHA sebelumnya, lalu:
sudo bash scripts/lxc/setup-ai-service.sh --yes --port 8010
sudo systemctl start jdih-ai.service
```

## Level 4: Rollback database / upload

- Data dan upload dipulihkan hanya dari backup yang disetujui operator.
- **Jangan** me-restore dump lokal ke DB LXC produksi.
- Jika migrasi baru merusak data: hentikan aplikasi, ambil backup terbaru dari
  database yang ada (bukan menimpa dump ke database live), lalu pulihkan ke
  database **terpisah** untuk diuji.
- Kembalikan aplikasi ke SHA sebelumnya agar kode cocok dengan skema lama
  (kolom baru tambahan umumnya aman untuk kode lama).
- Pemulihan database produksi hanya dilakukan oleh administrator setelah
  verifikasi backup, bukan oleh skrip otomatis.
- Sinkronisasi upload dilakukan dari sumber yang sama dengan deploy.

### Drill recovery/rollback yang sudah diuji (2026-12-27)

`testing/acceptance/lxc-recovery-drill.sh` (dijalankan di `postgres:16-alpine`
terhadap database uji terpisah, 16 pass / 0 fail) membuktikan jalur yang sama
dengan `finalize.sh`:

- `pg_dump -Fc` menghasilkan dump yang lolos verifikasi checksum;
- dump dipulihkan ke database scratch **terpisah dan kosong** dengan
  `pg_restore --exit-on-error --no-owner`, jumlah tabel, jumlah baris dan isi
  cocok dengan sumber;
- database sumber tidak berubah selama drill;
- dump yang terpotong ditolak (fail-closed), checksum yang salah ditolak;
- database scratch selalu dihapus lagi.

Yang **tidak** dibuktikan oleh drill ini: bahwa host LXC produksi punya ruang
dan hak akses yang cukup untuk restore. Itu tetap langkah operator.

`rollback.sh` hanya memulihkan konfigurasi Apache (`--backup`, `--yes`). Ia
**bukan** rollback sumber, database, atau index AI.

## Level 5: Rollback AI indexing

Indexing AI bersifat turunan dari data publik:

1. Hentikan indexing (jangan kirim index baru).
2. Jalankan rebuild dari korpus publik saat ini:
   `/api/ai/index/rebuild?force=true` dengan token admin.
3. Dokumen yang dibatasi tidak akan diindeks ulang karena guard kode
   (`index_document()` + `has_restricted_annex()`).

## Level 6: Rollback GitHub (branch rilis)

- Branch rilis tidak perlu dihapus; PR bisa ditutup tanpa merge.
- Jangan force push ke `main`; riwayat remote tidak ditulis ulang.

## Checklist pasca-rollback

- [ ] `sudo apache2ctl configtest` => Syntax OK
- [ ] `bash scripts/lxc/verify-deployment.sh --base-url http://127.0.0.1` => semua PASS
- [ ] Halaman utama, katalog, berita, dan Tanya AI dapat dibuka
- [ ] Dokumen terbatas 404 tanpa byte PDF
- [ ] Tanya AI: bila layanan AI mati, halaman tetap 200 dengan pesan jelas
- [ ] `git -C /opt/ildsrv rev-parse HEAD` sama dengan SHA yang direncanakan
- [ ] Log tidak berisi error fatal berulang
- [ ] Tidak ada file backup/dump yang ditinggal di webroot
