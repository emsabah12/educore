# Hapus Permanen Satu Yayasan

Acuan: PRD-000 §4.5 (data tidak dihapus dari aplikasi; pengecualian operasional ini), keputusan owner 2026-12-21 (pilihan 3: data yayasan lama dimusnahkan, yayasan lain di server yang sama tetap utuh).

Di aplikasi tidak ada tombol hapus yayasan. Penghapusan hanya bisa dilakukan oleh pemilik server lewat perintah `php artisan educore:purge-tenant`.

## 1. Apa yang dihapus

| Dihapus                                                                                                                                                                      | Tetap ada                                                                            |
| ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ |
| Semua baris ber-`tenant_id` yayasan itu di **semua modul** (lembaga, pegawai, siswa, asrama, tagihan, kuitansi, kas, jurnal, tabungan, sarpras, audit log, pengaturan, dst.) | Yayasan lain beserta seluruh datanya                                                 |
| Tabel anak tanpa `tenant_id` yang menempel ke data itu (mis. rincian peminjaman sarpras)                                                                                     | Akun & orang yang **masih anggota yayasan lain** atau masih dirujuk data lain        |
| **Orang & akun login** yang hanya dipakai yayasan itu (beserta sesi login, NIK terenkripsi, token reset sandi)                                                               | Akun **superadmin**                                                                  |
| File unggahan di `storage/app/private/tenants/<id-yayasan>/` (foto, dokumen pegawai, nota, logo, desain kartu)                                                               | Katalog peran & izin, migrasi, antrean/cache (dibersihkan terpisah, lihat langkah 7) |
| Baris yayasan di tabel `tenants`                                                                                                                                             |                                                                                      |

Satu catatan **dicatat** di audit log platform (`tenant.purged`, tanpa yayasan): kode, nama, jumlah baris/orang/akun/file. Catatan yang sama ditulis ke log aplikasi.

## 2. Pengaman

- Aplikasi **wajib** dalam mode pemeliharaan (`php artisan down`). Tanpa itu perintah ditolak.
- Tabel yang saling merujuk (mis. penempatan asrama ↔ pengajuan kelebihan muatan, pembayaran online ↔ setoran tabungan) dihapus bersama dalam satu perintah.
- Rencana hapus dibaca dari katalog database. Tabel tanpa `tenant_id` yang tidak dikenal → **ditolak sebelum menghapus apa pun** (tabel modul baru yang ber-`tenant_id` ikut terhapus otomatis).
- Semua penghapusan berjalan dalam **satu transaksi**. Trigger aplikasi (audit append-only, antrean jurnal, kunci periode/tutup buku) dimatikan sementara di dalam transaksi itu lalu dinyalakan lagi. Bila ada yang gagal, semuanya batal.
- Hasil (jumlah baris per tabel, orang, akun, file) **ditampilkan dulu**, baru disimpan setelah kode yayasan diketik ulang.
- `--dry-run` menjalankan seluruh penghapusan lalu membatalkannya: angka yang tampil sama persis dengan yang akan terhapus.

## 3. Langkah

**Server Docker (staging/produksi owner):** semua perintah `php artisan` wajib lewat container, bukan dari host (dari host, path cache `/var/www/html` dan host database `db` tidak dikenal → galat "storage/logs Permission denied"). Urutan lengkap:

```bash
docker exec educore-db sh -c 'pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB"' > ~/backup-educore-sebelum-hapus-$(date +%F).sql
ls -lh ~/backup-educore-sebelum-hapus-*.sql                      # pastikan ukurannya tidak 0
docker exec educore-app php artisan list educore | grep purge   # kode OPS-1 sudah ada di server
docker exec educore-app php artisan down
docker exec educore-app php artisan educore:purge-tenant KODE --dry-run
docker exec -it educore-app php artisan educore:purge-tenant KODE   # -it: perlu mengetik ulang kode
docker exec educore-app php artisan cache:clear
docker exec educore-app php artisan up
```

Tanpa Docker:

```bash
# 0. Pastikan kode yayasan yang benar (lihat juga Panel platform)
php artisan tinker --execute="Modules\Core\Domain\Tenancy\Tenant::query()->pluck('name', 'code')"

# 1. Backup database terbaru (WAJIB; satu-satunya jalan kembali)
bash scripts/backup/backup-db.sh            # Windows: powershell -ExecutionPolicy Bypass -File scripts\backup\backup-db.ps1

# 2. Hentikan akses pengguna (scheduler & queue juga berhenti selama mode pemeliharaan)
php artisan down

# 3. Uji coba: lihat apa saja yang akan terhapus, lalu dibatalkan otomatis
php artisan educore:purge-tenant KODE --dry-run

# 4. Hapus sungguhan: perintah meminta kode yayasan diketik ulang
php artisan educore:purge-tenant KODE

# 5. Periksa: yayasan lain masih bisa dibuka (login sebagai pengguna yayasan lain sesudah langkah 7)
# 6. Salin backup dari langkah 1 ke luar server bila data lama masih perlu disimpan sementara
#    (atau hapus backup itu juga bila tujuan penghapusan adalah pemusnahan data pribadi)

# 7. Bersihkan cache dan buka kembali aplikasi
php artisan cache:clear
php artisan up
```

**Sangat disarankan:** jalankan langkah 3–4 lebih dulu di **salinan database** (restore backup ke database lain, lihat BACKUP-RESTORE.md §3, lalu arahkan `.env` salinan aplikasi ke sana). Bila berhasil di salinan, baru jalankan di server.

## 4. Bila perintah menolak

| Pesan                                             | Arti & tindakan                                                                                                                           |
| ------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| "Jalankan `php artisan down` dulu"                | Aplikasi masih terbuka. Jalankan langkah 2.                                                                                               |
| "tabel tanpa tenant_id yang tidak dikenali"       | Ada tabel baru (mis. paket tambahan) yang belum dikenal aturan pembersihan. Tidak ada yang dihapus; laporkan nama tabelnya ke pengembang. |
| "saling merujuk dan tidak bisa dihapus berurutan" | Baris di satu tabel saling merujuk secara melingkar. Tidak ada yang dihapus; laporkan ke pengembang.                                      |
| "Gagal; tidak ada yang dihapus. …"                | Database menolak salah satu langkah (mis. hak akses user database untuk mematikan trigger). Tidak ada yang berubah.                       |

User database aplikasi harus **pemilik tabel** (biasanya sama dengan user yang menjalankan migrasi) agar boleh mematikan trigger sementara.

## 5. Mulai lagi dari awal

Yayasan kosong (tanpa pohon lembaga contoh) dibuat dengan `educore:create-tenant`. Kode yang sama dengan yayasan yang dihapus boleh dipakai lagi.

```bash
php artisan educore:create-tenant KODE "Yayasan Asshiddiqiyah"
php artisan db:seed --class="Modules\\HR\\Database\\Seeders\\HrCatalogSeeder" --force
php artisan db:seed --class="Modules\\HR\\Database\\Seeders\\HrLeaveTypeSeeder" --force
php artisan db:seed --class="Modules\\HR\\Database\\Seeders\\HrPayComponentSeeder" --force
php artisan db:seed --class="Modules\\Academic\\Database\\Seeders\\AcademicCalendarSeeder" --force
php artisan educore:create-admin KODE
```

Sesudah itu Admin Yayasan menyusun pohon lembaga sendiri di halaman **Lembaga**.

**Penting bila kodenya `YAYASAN`:** jangan menjalankan `FirstTenantSeeder` (atau `php artisan db:seed` tanpa `--class`) di server. Seeder itu membuat yayasan berkode `YAYASAN` lengkap dengan pohon contoh bila kode itu belum ada — misalnya di sela langkah hapus dan buat ulang.

- Akun yang dipakai bersama (anggota yayasan lain) tetap bisa login dan hanya melihat yayasan yang tersisa.
- Akun lama yang ikut terhapus harus dibuat ulang; email yang sama boleh dipakai lagi.
