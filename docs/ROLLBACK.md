# Rollback - JDIH UPNVJT

Rollback dijalankan oleh administrator di LXC Console. Agen tidak
mengeksekusinya di LXC nyata.

## Level 0: Rollback konfigurasi Apache (otomatis)

`deploy.sh` menyimpan konfigurasi lama di `/var/backups/jdih/<timestamp>/`.
`rollback.sh` memulihkan **konfigurasi saja** - database, dokumen, dan `.env`
tidak disentuh:

```bash
sudo bash scripts/lxc/rollback.sh                 # lihat backup terakhir, tanpa mengubah apa pun
sudo bash scripts/lxc/rollback.sh --yes            # pulihkan konfigurasi Apache
sudo bash scripts/lxc/rollback.sh --backup /var/backups/jdih/<timestamp> --yes
sudo apache2ctl configtest && sudo systemctl reload apache2
```

## Level 1: Rollback kode (paling umum)

Simpan hash rilis sebelumnya sebelum deploy. Di LXC:

1. Catat hash sekarang: `git -C <app-dir> rev-parse HEAD`.
2. Kembali ke rilis sebelumnya: `git -C <app-dir> checkout <hash-sebelumnya>`
   (atau `git reset --hard <hash>` hanya bila tree bersih dan disetujui
   operator - tanpa menyentuh data).
3. Jalankan ulang langkah bootstrap bila perlu:
   `php init --env=Production --overwrite=n`.
4. Bersihkan cache runtime aplikasi (`runtime/` aplikasi, bukan data).
5. Restart layanan web/AI sesuai prosedur LXC.

Tidak ada migrasi yang perlu dibatalkan untuk rollback kode biasa karena
migrasi rilis ini bersifat aditif (kolom/tabel baru). Kode lama tetap berjalan
dengan skema yang lebih baru.

## Level 2: Rollback skema (hanya bila operator memutuskan)

Bila migrasi baru benar-benar harus dibatalkan:

1. Ambil backup penuh dan terverifikasi lebih dulu.
2. `php yii migrate/down <jumlah>` untuk migrasi rilis ini saja - jangan
   pernah drop/truncate database produksi.
3. Ulangi health check aplikasi dan AI.

## Level 3: Rollback data / upload

- Data dan upload dipulihkan hanya dari backup yang disetujui operator.
- **Jangan** me-restore dump lokal ke DB LXC produksi.
- Sinkronisasi upload dilakukan dari sumber yang sama dengan deploy.

## Level 4: Rollback AI indexing

Indexing AI bersifat turunan dari data publik:

1. Hentikan indexing (jangan kirim index baru).
2. Jalankan rebuild dari korpus publik saat ini:
   `/api/ai/index/rebuild?force=true` dengan token admin.
3. Dokumen yang dibatasi tidak akan diindeks ulang karena guard kod
   (`index_document()` + `has_restricted_annex()`).

## Level 5: Rollback GitHub (branch rilis)

- Branch rilis tidak perlu dihapus; PR bisa ditutup tanpa merge.
- Jangan force push ke `main`; riwayat remote tidak ditulis ulang.

## Verifikasi setelah rollback

- `bash scripts/lxc/verify-deployment.sh --base-url http://127.0.0.1` => semua PASS.
- Halaman publik utama 200, katalog tampil.
- Dokumen terbatas 404 tanpa byte PDF.
- Tanya AI: bila layanan AI mati, halaman tetap 200 dengan pesan jelas.
- Log tidak berisi error fatal berulang.
