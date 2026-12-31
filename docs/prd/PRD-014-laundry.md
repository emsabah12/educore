# PRD-014 — Modul Laundry Santri

- **Versi:** 1.0 (2026-12-31: tanggal penarikan mitra di Kartu Laundri, §10.1; PRD-015 MT-5)
- **Versi sebelumnya:** 0.9 (2026-12-29: LD-2 selesai; LD-3 dibangun, rincian §10.1), 0.8 (LD-1 selesai; aturan jurnal disetujui akuntan; rincian LD-2 §6.3), 0.7 (LD-1 dibangun; rincian peserta §5), 0.6 (nama izin disesuaikan format katalog, §9; pembangunan dimulai), 0.5 (OD-LD-07 dan OD-LD-08 diputuskan; disetujui owner), 0.4 (tarif dan fee diisi dalam satu form; cara tagihan bulanan terbit, §6), 0.3 (data vendor dan settlement pindah ke modul Mitra, PRD-015), 0.2 (OD-LD-01, 04, 05 diputuskan owner), 0.1 (draf pertama)
- **Status:** **DISETUJUI (2026-12-27)**. Pembangunan dimulai 2026-12-28 dari modul Mitra (PRD-015 §10) [OWNER]. **LD-1 SELESAI** (`840018a`, `751deac`; terpasang di server 2026-12-29). **LD-2 SELESAI** (`f16b23b`; terpasang di server 2026-12-29). **LD-3 SELESAI** (`ac28c0b`, diuji owner 2026-12-29).
- **Bergantung pada:** PRD-015 (mitra, akun, settlement), PRD-000, PRD-002 (siswa, pendaftaran), PRD-003 (tagihan, kuitansi), PRD-007 (pembukuan), ADR-001
- **Sumber:** tiga dokumen "Sistem Manajemen Laundry Pesantren" (PRD, Arsitektur, Desain; as-built Desember 2026, aplikasi Firebase terpisah). Aturan bisnisnya dipakai; kode, arsitektur, dan desainnya tidak.

Label: **[OWNER]** = keputusan owner · **[LAUNDRY]** = dari dokumen Laundry · **[ASUMSI]** = usulan, perlu persetujuan. "Vendor" di dokumen Laundry = **mitra** di sini.

---

## 1. Tujuan

1. Tercatat santri mana yang memakai laundry, dikelola mitra mana, dan sejak kapan.
2. Biaya laundry ditagihkan pesantren hanya kepada pesertanya, lewat tagihan Keuangan yang sudah ada.
3. Hak mitra dihitung dari tagihan yang sudah lunas, lalu dibayarkan lewat PRD-015.
4. Pergantian mitra, tarif, atau fee tidak mengubah riwayat [LAUNDRY].

## 2. Keputusan owner (2026-12-27)

| ID       | Topik                | Keputusan                                                                                                                   |
| -------- | -------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| OD-LD-01 | Cara santri membayar | **Semua pembayaran lewat sistem Educore** (Kasir, transfer, online); tagihan dan penerimaan uang tetap di pesantren [OWNER] |
| OD-LD-02 | Fee pesantren        | Fee Rp10.000 **sudah termasuk** dalam tarif Rp130.000 [OWNER]                                                               |
| OD-LD-03 | Pembayaran ke mitra  | Lewat pengajuan dan persetujuan Pengeluaran [OWNER]; aturannya di PRD-015 §7                                                |
| OD-LD-04 | Potongan laundry     | Ditanggung **pesantren**; hak mitra tetap tarif − fee. Saat ini tidak ada kasusnya, jadi tidak dibuat fitur khusus [OWNER]  |
| OD-LD-05 | Pembukuan            | **Titipan**: pendapatan pesantren hanya fee, bagian mitra dicatat sebagai utang (§8) [OWNER]                                |
| OD-LD-06 | Pengelola            | Mitra bukan pegawai; data mitra, akun, dan settlement ada di modul Mitra [OWNER]                                            |
| OD-LD-07 | Hubungan dengan SPP  | Laundry punya **tarif dan tagihan tersendiri**, tidak digabung dengan tagihan lain [OWNER]                                  |
| OD-LD-08 | Tarif antar mitra    | Tarif dan fee **sama untuk semua** mitra laundry di satu lembaga [OWNER]                                                    |

Contoh: santri membayar Rp130.000 → fee pesantren Rp10.000 → hak mitra **Rp120.000**, apa pun cara bayarnya.

### 2.1 Yang berubah dari dokumen Laundry

| Dokumen Laundry                                                  | Di sini                                              | Sebab                                              |
| ---------------------------------------------------------------- | ---------------------------------------------------- | -------------------------------------------------- |
| CASH diterima vendor (PRD §6 butir 3, FR-072)                    | Dihapus                                              | OD-LD-01                                           |
| Settlement CASH_FEE (FR-080, BR-09)                              | Dihapus; tinggal satu arah, pesantren → mitra        | OD-LD-01                                           |
| Transfer dibayar ke vendor sebesar gross penuh (PRD §10 butir 4) | Dibayar tarif dikurangi fee                          | OD-LD-02                                           |
| Admin langsung mencatat pembayaran settlement (FR-082)           | Lewat Pengeluaran                                    | OD-LD-03                                           |
| Bayar settlement sebagian (FR-082)                               | Dihapus; satu settlement dibayar penuh [ASUMSI]      | Satu pengajuan = satu realisasi                    |
| Pencegah ganda per pembayaran (Arsitektur §9)                    | Per **tagihan**                                      | Satu pembayaran bisa memuat tagihan beberapa mitra |
| Tagihan harus dibayar penuh (FR-071)                             | Boleh dicicil, mengikuti PRD-003 §16                 | Aturan Educore                                     |
| Adjustment bertanda (FR-083)                                     | Dihapus; koreksi = batalkan lalu buat ulang [ASUMSI] | Nominal selalu berasal dari tagihan                |
| Impor vendor (FR-090)                                            | Dihapus; mitra diisi lewat form [ASUMSI]             | Jumlah mitra sedikit                               |

## 3. Batas modul [ASUMSI]

- Modul baru `modules/Laundry`, menu **Laundry**. Laundry → Core serta kontrak publik Academic, Finance, dan Partner. Finance dan Partner tidak bergantung pada Laundry; dijaga arch test.
- Kontrak Finance yang perlu ditambah:

| Kebutuhan                           | Isi                                                                                          |
| ----------------------------------- | -------------------------------------------------------------------------------------------- |
| Penentu sasaran jenis biaya         | Laundry mendaftarkan "siapa peserta pada bulan ini"; Finance memakainya saat membuat tagihan |
| Simpan tarif                        | Form tarif laundry (§6.1) menyimpan tarif ke Finance dan fee ke Laundry dalam satu transaksi |
| Kejadian tagihan terbit/batal       | Laundry merekam mitra dan fee di transaksi yang sama                                         |
| Kejadian tagihan lunas/terbuka lagi | Laundry mencatat atau menarik hak mitra lewat kontrak Partner                                |

## 4. Data [ASUMSI]

Semua tabel memakai UUIDv7, `tenant_id`, dan `organization_id` (lembaga penagih, mis. `KPS-3`, sesuai OD-FN-24).

| Tabel                 | Isi                                                                       |
| --------------------- | ------------------------------------------------------------------------- |
| `ld_participants`     | Pendaftaran santri, mitra, tanggal mulai, tanggal selesai, alasan selesai |
| `ld_fees`             | Fee per tagihan, per lembaga × tahun ajaran (sama dengan tarif Keuangan)  |
| `ld_invoice_partners` | Per tagihan: mitra, tarif, fee, dan hak mitra yang disalin                |

Pengaman database: satu kepesertaan berjalan per pendaftaran; periode tidak tumpang tindih; hak mitra = tarif − fee dan tidak negatif.

## 5. Peserta

1. Peserta = santri dengan pendaftaran terbuka di lembaga penagih. Satu santri punya paling banyak satu mitra laundry berjalan [LAUNDRY BR-02].
2. Mitra yang bisa dipilih: mitra aktif dengan jenis usaha Laundry di lembaga itu (PRD-015 §4).
3. **Ganti mitra**: isi tanggal efektif; yang lama selesai sehari sebelumnya [LAUNDRY FR-040].
4. **Berhenti**: tanggal dan alasan wajib. Pendaftaran santri ditutup → kepesertaannya ikut berakhir [ASUMSI].
5. **Impor peserta** dari .xlsx/.csv: template → pratinjau → simpan semua atau tidak (pola impor Educore).
6. Peserta dikelola petugas pesantren, bukan mitra, karena menentukan siapa yang ditagih [ASUMSI].

Rincian LD-1 [ASUMSI]:

- Tanggal berhenti = **hari terakhir** menjadi peserta. Selama belum lewat, tanggalnya masih bisa digeser. Alasan 5–200 karakter, tidak terlihat oleh mitra.
- Tanggal mulai tidak boleh sebelum santri masuk lembaga itu; semua tanggal paling jauh satu tahun ke depan.
- **Batalkan**: hanya untuk kepesertaan yang belum berjalan atau baru mulai hari ini; statusnya "Batal" dan dianggap tidak pernah berlaku. Ganti mitra tepat di tanggal mulai juga membuat periode lama "Batal".
- Pendaftaran yang dibuka kembali tidak menghidupkan lagi kepesertaannya; tambahkan ulang.
- Kolom impor: `nisn_atau_nis`, `mitra` (nama usaha), `tanggal_mulai`; maksimal 1.000 baris per file.
- Daftar dilengkapi pencarian nama, NISN, atau NIS.

## 6. Tarif dan tagihan

### 6.1 Tarif [ASUMSI]

Satu form **Tarif laundry** per lembaga × tahun ajaran:

| Isian                            | Contoh  | Sifat                                     |
| -------------------------------- | ------- | ----------------------------------------- |
| Tarif per bulan (dibayar santri) | 130.000 | Diisi                                     |
| Fee pesantren                    | 10.000  | Diisi, tidak boleh melebihi tarif         |
| Hak mitra                        | 120.000 | **Dihitung otomatis**, tidak bisa diketik |

- Tarif tersimpan di Keuangan (PRD-003 §12), fee di Laundry. Di Pengaturan keuangan, tarif jenis biaya ini hanya bisa dilihat dan diarahkan ke form ini, supaya tarif dan fee tidak berbeda.
- Tarif dan fee sama untuk semua mitra laundry di satu lembaga; tidak dibedakan per angkatan atau tingkat.
- Perubahan hanya berlaku untuk tagihan yang terbit **sesudahnya**.
- Orang tua hanya melihat total Rp130.000; pembagian fee dan hak mitra tidak tampil di tagihan maupun kuitansi.
- Tarif SPP dan jenis biaya lain tidak berubah.

### 6.2 Tagihan bulanan

1. Jenis biaya bulanan **Laundry** bertanda **Hanya peserta laundry**. Potongan, jatuh tempo, kuitansi, tunggakan, dan portal orang tua mengikuti PRD-003. Petugas menerbitkannya lewat **Buat tagihan bulanan** (PRD-003 §14): pilih bulan → pratinjau → buat; aman diulang untuk peserta baru.
2. Yang ditagih: santri yang menjadi peserta minimal satu hari di bulan itu [ASUMSI, pola biaya asrama PRD-003 §20]. Tidak ada proration [LAUNDRY].
3. Mitra bulan itu = mitra pada akhir bulan, atau mitra terakhirnya bila ia berhenti di tengah bulan [LAUNDRY, dirinci ASUMSI].
4. **Tagihan yang dibuat jauh hari**: Educore bisa menerbitkan setahun sekaligus. Bila mitra diganti, catatan mitra pada tagihan yang belum masuk settlement ikut diperbarui untuk bulan yang terpengaruh. Nominal tidak berubah [ASUMSI].
5. Peserta berhenti → tagihan bulan sesudahnya yang belum ada pembayarannya dibatalkan otomatis [ASUMSI].
6. Tarif, fee, dan mitra disalin saat tagihan terbit.

### 6.3 Rincian LD-2 [ASUMSI]

- Jenis biaya **Laundry** dibuat otomatis saat tarif pertama disimpan. Bila kode `LAUNDRY` sudah dipakai jenis biaya biasa, dipakai `LAUNDRY-2`; jenis biaya lama tidak diubah.
- Halaman Tarif laundry hanya terlihat oleh pemilik izin `laundry.fees.manage`. Fee boleh Rp 0.
- Tunggakan awal (PRD-003 §23) tidak bisa memakai jenis biaya ini, karena mitranya tidak diketahui.
- Pembatalan otomatis (§6.2 butir 5) juga berlaku saat kepesertaan dibatalkan atau pendaftaran santri ditutup. Tagihan yang sudah dibayar sebagian atau bulannya sudah tutup buku tidak ikut batal.
- Santri ikut lagi sesudah tagihannya batal: jalankan ulang Buat tagihan bulanan.

## 7. Hak mitra

Tagihan laundry **lunas** → hak mitra dicatat ke modul Mitra sebesar tarif − fee. Tagihan yang baru dicicil belum menimbulkan hak [ASUMSI]. Tagihan yang dibayar di muka: haknya baru bisa dibayarkan mulai tanggal 1 bulan tagihannya (OD-MT-10) [OWNER]. Settlement, persetujuan, dan pembatalan kuitansi mengikuti PRD-015 §7.

## 8. Pembukuan (OD-LD-05)

| Kejadian           | Debit                 | Kredit                                             |
| ------------------ | --------------------- | -------------------------------------------------- |
| Tagihan terbit     | Piutang siswa 130.000 | Utang mitra 120.000; Pendapatan fee laundry 10.000 |
| Santri membayar    | Kas/bank 130.000      | Piutang siswa 130.000                              |
| Settlement dibayar | Utang mitra 120.000   | Kas/bank 120.000                                   |

- Bila ada potongan, selisihnya didebit ke akun Potongan & beasiswa (PRD-007 OD-PB-06); utang mitra tidak berkurang (OD-LD-04).
- Perlu dua akun baru (Utang mitra dari PRD-015 §8, Pendapatan fee laundry) serta perubahan jurnal tagihan dan pemetaan akun di Finance, karena sekarang jenis biaya hanya bisa dipetakan ke satu akun pendapatan (PRD-007 §15) [ASUMSI rincian].
- **Disetujui akuntan yayasan (2026-12-29)** [OWNER]: (a) pendapatan pesantren hanya fee; (b) utang mitra dicatat saat tagihan terbit; (c) tagihan yang tidak pernah dibayar cukup dibatalkan, sehingga piutang, utang mitra, dan fee ikut terbalik.
- Kode akun: 2-1200 Utang mitra, 4-1800 Pendapatan fee laundry (PRD-007 §20).

## 9. Hak akses [ASUMSI]

| Izin                          | Isi                           | Role                                                                                 |
| ----------------------------- | ----------------------------- | ------------------------------------------------------------------------------------ |
| `laundry.participants.view`   | Lihat peserta, kartu, laporan | Pengurus Laundry, Bendahara, Kepala Lembaga, Pimpinan, Admin Keuangan, Admin Yayasan |
| `laundry.participants.manage` | Kelola peserta, impor         | Pengurus Laundry (role baru, pegawai pesantren), Admin Keuangan, Admin Yayasan       |
| `laundry.fees.manage`         | Atur tarif dan fee laundry    | Admin Keuangan, Admin Yayasan                                                        |

Di luar cakupan 404; dalam cakupan tanpa izin 403 (PRD-000 §7).

**Mitra** (menu Usaha saya, PRD-015 §6) hanya melihat, dan hanya pesertanya sendiri: nama, NIS, kelas, tanggal mulai/selesai, serta Kartu Laundri. Status lunas hanya untuk tagihan laundry; tagihan lain tidak tampil.

## 10. Halaman

- **Peserta**: saringan mitra, sekolah/kelas, status; tambah, ganti mitra, berhenti, impor.
- **Tarif laundry**: tarif, fee, dan hak mitra otomatis (§6.1).
- **Kartu Laundri**: per mitra per tahun ajaran, baris santri × 12 bulan, simbol lunas, terlambat, dan batal; cetak lanskap [LAUNDRY FR-101].
- **Laporan**: tagihan dan tunggakan laundry per mitra; unduh .xlsx.

Tampilan mengikuti pedoman Educore (STATUS § Pedoman tampilan), bukan dokumen Desain Laundry.

### 10.1 Rincian LD-3 [ASUMSI]

- Simbol kartu: ✓ lunas, ⚠ lewat jatuh tempo, ○ belum jatuh tempo, ✕ tagihan dibatalkan, · peserta tetapi belum ditagih, kosong = bukan peserta mitra itu. Simbol ○ dan · tidak ada di dokumen Laundry; ditambahkan supaya bulan yang belum jatuh tempo dan yang lupa ditagih bisa dibedakan.
- Di bawah ✓ tampil keadaan penarikan hak mitra (PRD-015 §7.2, OD-MT-13): tanggal bila uangnya sudah keluar, **proses**, atau **belum**. Kosong bila bulan itu tidak punya hak mitra.
- Kartu tidak memuat nominal. Bulan pergantian mitra hanya tampil di mitra yang tercatat pada tagihannya.
- Mitra yang sudah berhenti tetap bisa dipilih petugas, karena kartunya masih riwayat.
- Laporan bisa per tahun ajaran atau per bulan. Tagihan batal tidak dihitung; tunggakan = belum lunas dan lewat jatuh tempo (PRD-003 §17). Santri yang ganti mitra dihitung di kedua mitra, tetapi satu orang di total.
- Fee dan hak mitra tidak ada di laporan ini, karena izinnya berbeda; keduanya ada di Penarikan mitra.

Audit: `laundry.participant_*`, `laundry.fee_set`, tanpa isi alasan.

## 11. Tahapan

Urutan gabungan dengan modul Mitra ada di PRD-015 §10.

| Tahap    | Isi                                                                            | Syarat mulai            |
| -------- | ------------------------------------------------------------------------------ | ----------------------- |
| **LD-1** | Kerangka modul, akses, peserta, impor                                          | MT-1a dan MT-1b selesai |
| **LD-2** | Jenis biaya khusus peserta, fee, mitra direkam di tagihan, jurnal tagihan (§8) | LD-1 selesai            |
| **LD-3** | Kartu Laundri dan laporan                                                      | MT-2 selesai            |

## 12. Skenario uji wajib

| No.    | Skenario                                                                                   | Hasil                                                 |
| ------ | ------------------------------------------------------------------------------------------ | ----------------------------------------------------- |
| LD-U1  | 3 peserta dan 2 bukan peserta; buat tagihan bulan ini dua kali                             | 3 tagihan, tidak ganda                                |
| LD-U2  | Tarif 130.000, fee 10.000, lunas lewat transfer; satu lagi tunai                           | Hak mitra masing-masing 120.000                       |
| LD-U3  | Ganti mitra mulai 15 Januari; tagihan Januari–Juni sudah terbit dan belum masuk settlement | Mitra Januari–Juni menjadi mitra baru; Desember tetap |
| LD-U4  | Satu kuitansi melunasi dua bulan dengan dua mitra                                          | Masing-masing mitra mendapat haknya                   |
| LD-U5  | Tagihan baru dicicil 50.000                                                                | Belum ada hak mitra                                   |
| LD-U6  | Tagihan Januari terbit, lalu fee diubah menjadi 15.000, lalu tagihan Februari terbit       | Januari tetap 10.000; Februari 15.000                 |
| LD-U7  | Mitra A membuka peserta atau kartu Mitra B                                                 | 404                                                   |
| LD-U8  | Mitra mencoba menambah peserta                                                             | Ditolak                                               |
| LD-U9  | Pengurus lembaga lain membuka peserta                                                      | 404                                                   |
| LD-U10 | Arch test                                                                                  | Finance dan Partner tidak memakai Laundry             |
| LD-U11 | Fee 140.000 untuk tarif 130.000                                                            | Ditolak                                               |
| LD-U12 | Tagihan SPP santri peserta laundry                                                         | Nominalnya tidak berubah                              |

Skenario settlement ada di PRD-015 §11.

## 13. Keputusan terbuka

Tidak ada. Butir berlabel [ASUMSI] disetujui bersama PRD ini.

## 14. Di luar ruang lingkup

Penerimaan dan pengambilan cucian, berat, barang hilang atau tertukar, proration, denda. Dokumen Laundry tidak memuat alur operasional cucian.

## 15. Dokumen lain yang perlu diperbarui bila disetujui

- **PRD-003**: jenis biaya "Hanya peserta laundry" dan kontrak §3.
- **PRD-007**: akun Pendapatan fee laundry dan jurnal §8.
- Lainnya (ADR-001, PRD-000, PRD-004, STATUS) tercantum di PRD-015 §14.
