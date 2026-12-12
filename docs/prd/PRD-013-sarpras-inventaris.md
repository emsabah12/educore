# PRD-013 — Sarpras: Inventaris Aset & Barang Habis Pakai

- **Versi:** 0.1 (2026-12-12, draf pertama)
- **Status:** **DRAF**. OD-IV-01 s.d. OD-IV-03 sudah diputuskan owner (2026-12-12); sisanya usulan [ASUMSI] yang perlu persetujuan. **IV-1 dibangun di atas draf ini.**
- **Sumber:** catatan owner 2026-12-12 (struktur data, alur operasional, fitur pendukung, RBAC), analisis Claude 2026-12-12, prototipe Stitch "Inventaris Lembaga" (dianalisis, tata letak dipakai, gaya visual tidak), kanvas mockup "Mockup Sarpras Educore" (2026-12-12).
- **Acuan lain:** ADR-001 §2.2 (batas modul), PRD-000 §4 & §7 (pohon lembaga, RBAC), PRD-010 §8 (DM-12 inventaris kamar asrama), PRD-004 KS-3/KS-5 (pengeluaran & persetujuan berjenjang), PRD-007 §20 (penyusutan di luar ruang lingkup), PRD-012 (QR cek keaslian, cetak kartu), STATUS § Pedoman tampilan.

Label: **[OWNER]** = keputusan owner · **[ASUMSI]** = usulan, perlu persetujuan.

## 1. Tujuan

1. Semua barang milik yayasan dan lembaganya tercatat di satu tempat: **aset tetap** (per unit atau kolektif) dan **barang habis pakai** (stok).
2. Posisi fisik barang selalu jelas lewat **pohon lokasi** (gedung → lantai → ruangan) dan **PIC ruangan**.
3. Setiap gerakan barang (masuk, mutasi, pinjam, rusak, servis, opname, dihapuskan) punya **riwayat** yang tidak bisa dihapus.
4. Pimpinan melihat ringkasan aset, kondisi, dan nilai perolehan; penghapusan aset butuh persetujuan.

## 2. Keputusan

| ID       | Keputusan                                                                                                                                                                                                                        | Status   |
| -------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------- |
| OD-IV-01 | Inventaris kamar asrama DM-12 (`dm_inventory_items`) **disatukan ke Sarpras di tahap akhir (IV-10)**. Sampai saat itu keduanya berjalan terpisah                                                                                 | [OWNER]  |
| OD-IV-02 | Aset tetap boleh dicatat **per unit** (kode, nomor seri, label QR sendiri) **atau kolektif** (satu kode & label untuk sekelompok barang sejenis, jumlah per kondisi seperti DM-12). Barang kolektif tidak bisa dipinjam per unit | [OWNER]  |
| OD-IV-03 | **Tanpa alur pengadaan baru.** Penerimaan barang mencatat nomor nota/dokumen, sumber perolehan, dan nilai. Tautan ke Pengeluaran (PRD-004) serta penyusutan & jurnal otomatis (PRD-007) menjadi tahap terpisah sesudah IV-10     | [OWNER]  |
| OD-IV-04 | Modul baru `modules/Inventory`, nama menu **Sarpras**. Inventory → Core + kontrak HR/Academic; modul lain tidak bergantung ke Inventory                                                                                          | [ASUMSI] |
| OD-IV-05 | **Kode barang tidak memuat lokasi** dan tetap seumur hidup: `{kode lembaga}-{kode kategori}-{tahun masuk}-{urut 4 digit}`, mis. `MTS1-ELK-2026-0012`. Barang dimutasi → label QR tidak perlu dicetak ulang                       | [ASUMSI] |
| OD-IV-06 | **Kondisi** (Baik / Rusak ringan / Rusak berat) dipisah dari **status siklus** (Aktif / Dipinjam / Dalam perbaikan / Diajukan dihapus / Dihapuskan / Hilang)                                                                     | [ASUMSI] |
| OD-IV-07 | Pohon lokasi 3 tingkat: **Gedung → Lantai → Ruangan** (ruangan boleh langsung di bawah gedung, mis. Masjid). **Jenis ruang** adalah atribut ruangan, bukan tingkat pohon                                                         | [ASUMSI] |
| OD-IV-08 | Pohon lokasi dimiliki satu **node lembaga** (mis. Unit 1). Ruangannya boleh menampung barang milik node itu dan turunannya. Hak akses mengikuti node pemilik (di luar cakupan 404, tanpa izin 403)                               | [ASUMSI] |
| OD-IV-09 | **PIC ruangan tanpa role**: haknya dari data penugasan PIC aktif (pola wali kamar DM-3). **Satu PIC aktif per ruangan**. PIC = pegawai aktif                                                                                     | [ASUMSI] |
| OD-IV-10 | Role penugasan baru **Admin Sarpras**. Pimpinan & Kepala Lembaga: lihat + setujui penghapusan. Admin Yayasan: semua                                                                                                              | [ASUMSI] |
| OD-IV-11 | **Kategori barang** berlaku untuk seluruh yayasan (seperti Katalog SDM), dikelola dari lembaga kerja **Seluruh Yayasan**. Setiap kategori bertanda **Aset tetap** atau **Habis pakai** (tidak bisa diubah sesudah dipakai)       | [ASUMSI] |
| OD-IV-12 | Peminjam = pegawai atau siswa/santri yang aktif (penanggung jawab), dengan isian teks "untuk kegiatan". Peminjaman dicatat Admin Sarpras; PIC boleh **mengajukan**                                                               | [ASUMSI] |
| OD-IV-13 | Barang habis pakai berkurang lewat **barang keluar** (dicatat petugas) dan **permintaan barang** (diajukan pegawai, diserahkan petugas). Saldo dihitung dari riwayat, tidak boleh minus                                          | [ASUMSI] |
| OD-IV-14 | Penghapusan: pengaju ≠ penyetuju; berjenjang menurut nilai perolehan (aturan berjenjang, bawaan **Rp5.000.000** naik ke Yayasan), pola KS-5                                                                                      | [ASUMSI] |
| OD-IV-15 | Label QR berisi tautan `/cek/aset/{kode acak}` (pola UX-4a/KT-2): dipindai HP biasa → halaman publik berinformasi minimal; dipindai dari layar opname → barang langsung tercentang                                               | [ASUMSI] |

## 3. Tahapan

| Tahap | Isi                                                                                                                        | Status        |
| ----- | -------------------------------------------------------------------------------------------------------------------------- | ------------- |
| IV-1  | Kerangka modul, izin & role, **kategori barang**, **pohon lokasi**, **PIC ruangan** (§5)                                   | **Dibangun**  |
| IV-2  | Aset tetap: data barang (per unit & kolektif), kode, **penerimaan barang** (satu nota banyak baris), label QR, halaman cek | Dirinci nanti |
| IV-3  | Mutasi lokasi + riwayat per barang                                                                                         | Dirinci nanti |
| IV-4  | Habis pakai: stok per gudang, barang keluar, permintaan barang, stok minimum + kartu Beranda/notifikasi                    | Dirinci nanti |
| IV-5  | Peminjaman & pengembalian, tanda terlambat                                                                                 | Dirinci nanti |
| IV-6  | Laporan kerusakan (foto) & perawatan (riwayat servis, biaya)                                                               | Dirinci nanti |
| IV-7  | Penghapusan aset + persetujuan berjenjang                                                                                  | Dirinci nanti |
| IV-8  | Stok opname: sesi, lembar per ruangan di HP, pindai QR, tindak lanjut temuan                                               | Dirinci nanti |
| IV-9  | Dashboard & laporan, ekspor .xlsx, cetak/PDF                                                                               | Dirinci nanti |
| IV-10 | Penyatuan inventaris kamar asrama DM-12 (OD-IV-01)                                                                         | Dirinci nanti |

Tampilan setiap tahap mengikuti kanvas "Mockup Sarpras Educore" (gaya Educore: biru UX-11, Inter, Lucide, kartu putih, pop-up untuk tambah/ubah/hapus).

## 4. Hak akses

### 4.1 Izin

| Izin                          | Isi                                                                                    | Dipakai sejak |
| ----------------------------- | -------------------------------------------------------------------------------------- | ------------- |
| `inventory.items.view`        | Lihat lokasi, PIC, barang, stok, riwayat, laporan                                      | IV-1          |
| `inventory.items.manage`      | Kelola lokasi & PIC ruangan, data barang, penerimaan, mutasi, stok, peminjaman, opname | IV-1          |
| `inventory.categories.manage` | Kelola kategori barang (tingkat Yayasan)                                               | IV-1          |
| `inventory.writeoff.approve`  | Setujui/tolak penghapusan aset                                                         | IV-7          |

Izin lain (mis. memisah stok/peminjaman) ditambah bila tahapnya membutuhkan.

### 4.2 Role

| Role                                     | Izin                                             | Cakupan                        |
| ---------------------------------------- | ------------------------------------------------ | ------------------------------ |
| **Admin Sarpras** (baru, role penugasan) | view, manage                                     | Lembaga penugasan + turunannya |
| Admin Yayasan                            | semua                                            | Seluruh yayasan                |
| Pimpinan                                 | view, writeoff.approve                           | Cakupannya                     |
| Kepala Lembaga                           | view, writeoff.approve                           | Cakupannya                     |
| PIC ruangan                              | tanpa role; dari penugasan PIC aktif (IV-2 dst.) | Ruangan yang di-PIC-i saja     |

## 5. IV-1 — Kategori, pohon lokasi, PIC ruangan

### 5.1 Kategori barang (`inv_categories`)

| Kolom     | Aturan                                                                                 |
| --------- | -------------------------------------------------------------------------------------- |
| tenant_id | Kategori milik yayasan                                                                 |
| code      | 2–10 huruf besar/angka, unik per yayasan, **tetap** (dipakai di kode barang, OD-IV-05) |
| name      | Maks. 60, unik per yayasan (tanpa membedakan huruf besar/kecil)                        |
| kind      | `ASET` \| `HABIS_PAKAI`; tidak bisa diubah sesudah kategori dipakai barang (IV-2)      |
| is_active | Nonaktif = tidak bisa dipilih untuk barang baru; data lama tetap                       |

- Halaman **Pengaturan → Kategori barang** (lembaga kerja Seluruh Yayasan, `inventory.categories.manage`): tab Aset tetap · Habis pakai; Tambah/Ubah lewat pop-up; Nonaktifkan/Aktifkan dengan konfirmasi. Tidak ada hapus.
- Tombol **Isi contoh** mengisi kategori bawaan yang belum ada: Aset tetap — Elektronik (ELK), Komputer (KOM), Furnitur (FUR), Alat lab (LAB), Alat bengkel/praktik (PRK), Olahraga (OLR), Audio (AUD), Kendaraan (KND), Buku & perpustakaan (BUK); Habis pakai — ATK (ATK), Bahan praktik/lab (BHN), Kebersihan (KBR), Kesehatan/P3K (KES), Konsumsi & logistik (LOG). [ASUMSI]

### 5.2 Pohon lokasi (`inv_locations`)

| Kolom           | Aturan                                                                                                                                         |
| --------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| organization_id | Node lembaga pemilik pohon (aktif). Disalin ke semua turunan; FK gabungan `(tenant_id, organization_id, parent_id)` → induk                    |
| parent_id       | Kosong untuk Gedung                                                                                                                            |
| level           | `GEDUNG` \| `LANTAI` \| `RUANGAN`. Gedung tanpa induk; Lantai di bawah Gedung; Ruangan di bawah Lantai **atau** Gedung                         |
| code            | Huruf besar, angka, `-`, maks. 30; unik per induk (gedung: unik per lembaga pemilik)                                                           |
| name            | Maks. 100                                                                                                                                      |
| room_type       | Wajib untuk Ruangan, kosong untuk lainnya: `KELAS`, `KANTOR`, `LAB`, `BENGKEL`, `PERPUSTAKAAN`, `GUDANG`, `KAMAR`, `AULA`, `IBADAH`, `LAINNYA` |
| is_active       | Nonaktif disembunyikan kecuali diminta                                                                                                         |

Aturan:

1. Lokasi **tidak pernah dihapus** bila sudah punya turunan, penugasan PIC, atau barang (IV-2); yang ada **Nonaktifkan**. Lokasi kosong tanpa riwayat boleh dihapus.
2. Nonaktifkan ditolak bila masih ada turunan aktif. Aktifkan kembali / tambah turunan butuh induk aktif.
3. **Ubah**: nama, kode, jenis ruang. Tingkat tidak bisa diubah.
4. **Pindahkan** (dalam pohon lembaga yang sama): lantai ke gedung lain; ruangan ke lantai/gedung lain. Kode harus tetap unik di induk baru.
5. Kode dirapikan otomatis (huruf besar, spasi → `-`).
6. Halaman **Pengaturan → Lokasi & PIC ruangan** (`inventory.items.view` untuk lihat, `inventory.items.manage` untuk ubah): pilih lembaga pemilik (lembaga dalam cakupan yang punya izin), pohon di kiri, panel lokasi terpilih di kanan (data, PIC, aksi). Di HP pohon dan panel bertumpuk.

### 5.3 PIC ruangan (`inv_room_pics`)

| Kolom                | Aturan                                |
| -------------------- | ------------------------------------- |
| location_id          | Wajib tingkat **Ruangan**, aktif      |
| membership_id        | Pegawai aktif di yayasan (kontrak HR) |
| start_on             | ≤ hari ini, paling jauh 1 tahun lalu  |
| end_on               | Kosong = aktif; ≥ start_on            |
| note                 | Maks. 200, opsional                   |
| created_by, ended_by |                                       |

1. **Satu PIC aktif per ruangan** (partial unique). **Ganti PIC** = akhiri yang lama (tanggal mulai PIC baru) + mulai yang baru, satu transaksi.
2. Penugasan tidak dihapus, hanya **Akhiri**. Riwayat PIC tampil di panel ruangan.
3. Pegawai berhenti → tidak diakhiri otomatis; tampil tanda **Bukan pegawai aktif** (pola DM-3).
4. Hak PIC (lihat barang ruangannya, lapor kerusakan, ajukan peminjaman, bantu opname) mulai berlaku di tahap yang memakainya.

### 5.4 Audit

`inventory.category_created|updated|deactivated|reactivated`, `inventory.location_created|updated|moved|deactivated|reactivated|deleted`, `inventory.pic_assigned|ended`. Isi audit hanya ringkasan (kode, tingkat, lembaga), tanpa catatan.

### 5.5 Skenario uji wajib IV-1

| No.   | Skenario                                                                 | Hasil                             |
| ----- | ------------------------------------------------------------------------ | --------------------------------- |
| IV1-1 | Kategori kode ganda / nama ganda (beda huruf besar-kecil)                | Ditolak                           |
| IV1-2 | Admin Sarpras (bukan Seluruh Yayasan) membuka Kategori barang            | 403                               |
| IV1-3 | Lantai tanpa gedung; ruangan di bawah ruangan; ruangan tanpa jenis ruang | Ditolak aplikasi **dan** database |
| IV1-4 | Kode ruangan sama di lantai yang sama; sama di lantai berbeda            | Ditolak; boleh                    |
| IV1-5 | Nonaktifkan gedung yang masih punya lantai aktif                         | Ditolak                           |
| IV1-6 | Pindahkan ruangan ke lantai di pohon lembaga lain                        | Ditolak                           |
| IV1-7 | PIC kedua aktif di ruangan yang sama (dua permintaan)                    | Hanya satu tersimpan              |
| IV1-8 | Ganti PIC                                                                | Lama berakhir, baru aktif         |
| IV1-9 | Pengguna lembaga lain membuka lokasi di luar cakupannya                  | 404                               |

## 6. Di luar ruang lingkup PRD ini

- Penyusutan, nilai buku, jurnal otomatis aset (OD-IV-03, PRD-007 §20).
- Alur pengadaan/pembelian (OD-IV-03).
- Mode opname **offline** (tanpa sinyal); IV-8 memakai simpan otomatis saat online.
- Cetak buku inventaris format pemerintah (KIB) — dicatat sebagai usulan.

## 7. Riwayat versi

| Versi | Tanggal    | Perubahan                                                             |
| ----- | ---------- | --------------------------------------------------------------------- |
| 0.1   | 2026-12-12 | Draf pertama; OD-IV-01–03 diputuskan owner; IV-1 dirinci dan dibangun |
