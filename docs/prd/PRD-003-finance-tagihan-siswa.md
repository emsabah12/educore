# PRD-003 — Modul Finance (Keuangan): Tagihan & Pembayaran Siswa

- **Versi:** 0.42 (2026-12-29: jenis biaya khusus peserta usaha mitra, §29; PRD-014 LD-2)
- **Versi sebelumnya:** 0.41 (FN-12 SELESAI `194bf0c`), 0.40 (FN-11 SELESAI `3adc07b`; FN-12 dibangun, §27.8), 0.39 (rincian FN-11 & FN-12 disetujui; FN-11 dibangun, §26.6), 0.38 (FN-11 & FN-12 dirinci, §26–§28; OD-FN-28 s.d. 31), 0.37 (FN-10c SELESAI `77d86e1` — FN-10 SELESAI), 0.36 (FN-10c dibangun, §25.10), 0.35 (FN-10b SELESAI `7f5ce39`, `3d0aee5`), 0.34 (FN-10b-2 dibangun, §25.9), 0.33 (FN-10b-1 dibangun, §25.8; tanggal acuan diputuskan owner), 0.32 (FN-10a SELESAI `656162a`), 0.31 (rincian FN-10 disetujui; FN-10a dibangun), 0.30 (FN-10 dirinci, §25; OD-FN-24 s.d. 27), 0.29 (FN-7 SELESAI `bfe6e76`), 0.28 (FN-7b dibangun, §24.6), 0.27 (FN-7a SELESAI `a065db4`), 0.26 (FN-7 dirinci & disetujui, §24; OD-FN-20 s.d. 23; FN-7a dibangun), 0.25 (FN-9 SELESAI `b91409a`), 0.24 (FN-9b dibangun), 0.23 (FN-9a SELESAI `1965a53`), 0.22 (FN-9 dirinci & disetujui; OD-FN-16 s.d. 19), 0.21 (FN-8 SELESAI `c2cd284`), 0.20 (FN-8b-2 dibangun), 0.19 (FN-8b-1 SELESAI `619d94d`), 0.18 (FN-8b-1 dibangun), 0.17 (FN-8a SELESAI `6775ea9`), 0.16 (FN-8a dibangun), 0.15 (FN-8b dirinci dari contoh file Bank BJB & Sitrendi, §22.2; OD-FN-13 s.d. 15), 0.14 (FN-8 impor pembayaran, §22), 0.13 (UX-4b SELESAI `3d21e58`; UX-4c pintasan keyboard Kasir, §21.3), 0.12 (UX-4b, §21.2), 0.11 (UX-4 kuitansi & Kasir, §21), 0.10 (FN-6, §20), 0.9 (FN-5, §19), 0.8 (FN-4b, §18), 0.7 (FN-4a, §17), 0.6 (FN-3, §16), 0.5 (FN-2b, §15), 0.4 (FN-2a, §14), 0.3 (FN-1b potongan/beasiswa, §13), 0.2 (disetujui owner; FN-1a, §12), 0.1 (draf pertama)
- **Status:** **DISETUJUI (2026-10-28)**; FN-1a SELESAI (`a51468a`); FN-1b SELESAI (`518d374`); FN-2a SELESAI (`e2b07b6`); FN-2b SELESAI (`d4a46cb`); FN-3 SELESAI (`d610d32`); FN-4a SELESAI (`2fdf51f`); FN-4b SELESAI (`fc62e5b`); FN-5 SELESAI (`a167383`) — **tahap awal selesai**; FN-6 SELESAI (`3707717`); lanjutan kas umum & pengeluaran di PRD-004; UX-4a QR cek keaslian (§21) SELESAI (`79c9d47`); UX-4b struk termal SELESAI (`3d21e58`); UX-4c pintasan keyboard Kasir SELESAI (`b6d8d45`) — **UX-4 SELESAI**; **FN-8a impor pembayaran dari template (§22.1) SELESAI (`6775ea9`)**; **FN-8b-1 impor mutasi Bank BJB & Sitrendi (§22.2) SELESAI (`619d94d`)**; **FN-8b-2 saran BJB dari nama orang tua/wali SELESAI (`c2cd284`)** — **FN-8 SELESAI**; FN-9 tunggakan awal (§23) **disetujui 2026-12-19**; **FN-9a SELESAI (`1965a53`)**; **FN-9b impor massal SELESAI (`b91409a`)** — **FN-9 SELESAI**; FN-7 perbaikan potongan & batal massal (§24) **disetujui 2026-12-20**; **FN-7a SELESAI (`a065db4`)**; **FN-7b SELESAI (`bfe6e76`)** — **FN-7 SELESAI**; FN-10 tagihan pesantren terpusat (§25) **disetujui 2026-12-21**; **FN-10a SELESAI (`656162a`)**; **FN-10b SELESAI (`7f5ce39`, `3d0aee5`)**; **FN-10c SELESAI (`77d86e1`)** — **FN-10 SELESAI**
- **Bergantung pada:** PRD-000 (pondasi), PRD-002 (siswa, pendaftaran, kelas, orang tua/wali, portal Anak saya), PRD-008 (penghuni asrama untuk biaya asrama, §20), ADR-001
- **Referensi domain lama:** tidak ada. Dokumen lama `prd/billing/BILL-000` membahas **langganan platform** (yayasan membayar EduCore), bukan keuangan sekolah; istilah itu tetap dipisah (lihat §7).

Label: **[OWNER]** = keputusan owner · **[ASUMSI]** = usulan baru, perlu konfirmasi.

---

## 1. Tujuan

Setiap lembaga mencatat **tagihan siswa** (SPP bulanan, daftar ulang, seragam, dll.) dan **pembayarannya** di satu tempat: siapa sudah bayar, siapa menunggak, berapa uang masuk hari/bulan ini — dengan kuitansi bernomor dan jejak audit. Orang tua melihat tagihan & riwayat bayar anaknya di portal **Anak saya**.

Prinsip:

1. Mengikuti pondasi: data per yayasan (tenant), disaring per pohon lembaga (PRD-000 §7), katalog akses di kode, audit tanpa nominal pribadi yang tidak perlu.
2. **Uang tidak pernah dihapus.** Tagihan & pembayaran yang salah **dibatalkan dengan alasan** (tetap tersimpan, tercatat di audit), bukan dihapus.
3. **Rupiah bulat** (tanpa sen), disimpan sebagai bilangan bulat.
4. Tagihan melekat pada **pendaftaran** siswa di lembaga (PRD-002 §4): siswa SMP yang juga santri MDA punya tagihan terpisah di tiap lembaga.

## 2. Keputusan owner (2026-10-28)

| ID       | Topik              | Keputusan                                                                                                                                         |
| -------- | ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-FN-01 | Cakupan tahap awal | **Tagihan & pembayaran siswa**: jenis biaya, tarif, potongan/beasiswa, catat pembayaran + kuitansi, tunggakan, rekap, portal orang tua [OWNER]    |
| OD-FN-02 | Pengelola          | **Bendahara per lembaga** (role baru) mencatat pembayaran siswa lembaganya; tarif & laporan se-yayasan oleh Admin Yayasan + Biro Keuangan [OWNER] |
| OD-FN-03 | Cara bayar         | **Dicatat petugas** (tunai / transfer ke rekening yayasan) + kuitansi; payment gateway menyusul [OWNER]                                           |

## 3. Tahapan [ASUMSI — urutan usulan]

| Tahap     | Isi                                                                                                                                                                                                                                                                                                                                                               |
| --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **FN-1**  | Jenis biaya & tarif (per lembaga, tingkat, tahun ajaran) + potongan/beasiswa per siswa — dipecah **FN-1a** (kerangka modul, hak akses, jenis biaya, tarif) dan **FN-1b** (potongan/beasiswa)                                                                                                                                                                      |
| **FN-2**  | Buat tagihan: SPP bulanan otomatis per tahun ajaran, biaya sekali bayar per lembaga/kelas/siswa; batalkan tagihan; **jatuh tempo SPP** (aturan berjenjang, dipindah dari FN-1 karena baru dipakai saat menagih) — dipecah **FN-2a** (jatuh tempo, tagihan bulanan, daftar & batal tagihan) dan **FN-2b** (tagihan sekali bayar, batal otomatis saat siswa keluar) |
| **FN-3**  | Catat pembayaran (cicil boleh), kuitansi bernomor + cetak, batalkan pembayaran; halaman tagihan per siswa                                                                                                                                                                                                                                                         |
| **FN-4**  | Tunggakan per kelas/lembaga, rekap penerimaan harian/bulanan, unduh .xlsx, kartu Beranda — dipecah **FN-4a** (tunggakan + kartu Beranda) dan **FN-4b** (rekap penerimaan)                                                                                                                                                                                         |
| **FN-5**  | Portal orang tua: menu **Tagihan** di Anak saya (sisa tagihan, riwayat bayar, kuitansi)                                                                                                                                                                                                                                                                           |
| **FN-8**  | Impor pembayaran massal (§22): **FN-8a** dari template EduCore (migrasi data lama & transfer rutin), **FN-8b** langsung dari mutasi **Bank BJB** & buku besar **Sitrendi** dengan pencocokan siswa & pemetaan yang diingat                                                                                                                                        |
| **FN-9**  | Tunggakan awal (§23): tagihan dari masa sebelum memakai EduCore — **FN-9a** input per siswa, **FN-9b** impor massal dari template                                                                                                                                                                                                                                 |
| **FN-7**  | Perbaikan potongan & tagihan (§24): **FN-7a** bulan mulai berlaku potongan + terapkan ke tagihan yang sudah dibuat, **FN-7b** batal tagihan massal (pilih banyak)                                                                                                                                                                                                 |
| **FN-10** | Tagihan pesantren terpusat (§25): **FN-10a** tarif per angkatan, **FN-10b** sekolah/kelas & asrama/kamar pada tagihan + saringan, **FN-10c** hak lihat tagihan santri bagi kepala sekolah, koordinator, kepala & pengurus asrama                                                                                                                                  |
| Menyusul  | Payment gateway (VA/QRIS), kas umum & pengeluaran, pembukuan (COA, jurnal), tabungan siswa, notifikasi WA                                                                                                                                                                                                                                                         |

Setiap tahap dirinci teknis sebelum dibangun, lalu dipecah lagi (a/b) bila besar — sama dengan HR & Akademik.

## 4. Model data [ASUMSI]

```text
Jenis biaya (fn_fee_types)                 per yayasan: kode, nama, sifat BULANAN | SEKALI, aktif
  └─► Tarif (fn_fee_rates)                 jenis × lembaga × tahun ajaran × tingkat? → nominal
Potongan (fn_discounts)                    pendaftaran × jenis biaya × tahun ajaran → persen ATAU nominal, alasan
Tagihan (fn_invoices)                      pendaftaran × jenis × periode (bulan / sekali) → nominal, potongan,
                                           jatuh tempo, status TERBUKA | LUNAS | BATAL
Pembayaran (fn_payments)                   pendaftaran, tanggal, metode TUNAI | TRANSFER, jumlah, no. kuitansi,
                                           dicatat oleh, status SAH | BATAL (+ alasan)
  └─► Alokasi (fn_payment_allocations)     pembayaran × tagihan → jumlah (satu bayar bisa melunasi beberapa tagihan)
```

- **Tarif**: per lembaga dan tahun ajaran; boleh dibedakan per **tingkat** (mis. kelas 7 vs 9). Tarif tanpa tingkat = berlaku untuk semua tingkat; tarif bertingkat didahulukan.
- **Potongan/beasiswa**: per siswa (pendaftaran) per jenis biaya per tahun ajaran, persen (1–100) **atau** nominal, alasan wajib (mis. "Yatim", "Anak guru"). Berlaku untuk tagihan yang **dibuat sesudahnya**; tagihan lama tidak berubah otomatis.
- **Tagihan SPP**: satu per siswa per bulan tahun ajaran, untuk siswa yang **terdaftar aktif** di lembaga pada bulan itu; tingkat diambil dari kelasnya. Dibuat massal ("Buat tagihan SPP Juli–Juni") dan bisa diulang dengan aman (yang sudah ada dilewati). Siswa baru masuk di tengah tahun: tagihan mulai bulan masuknya. Siswa keluar: tagihan bulan sesudahnya yang belum dibayar dibatalkan otomatis dengan alasan "Siswa keluar".
- **Tagihan sekali bayar**: dibuat untuk satu lembaga, satu kelas, atau satu siswa.
- **Biaya asrama** (§20): jenis biaya bertanda **Hanya penghuni asrama** hanya ditagihkan kepada santri yang tinggal di asrama (PRD-008).
- **Jatuh tempo**: SPP tanggal 10 bulan itu (aturan berjenjang, bisa diubah per lembaga); sekali bayar diisi saat membuat.
- **Pembayaran**: jumlah dialokasikan ke tagihan **terlama dulu** atau ke tagihan yang dipilih; boleh **cicil** (tagihan tetap TERBUKA sampai lunas). **Kelebihan bayar ditolak** (belum ada saldo/deposit).
- **Kuitansi**: nomor urut per lembaga per tahun, mis. `SMP3/2026/000123`; berisi nama siswa, lembaga, kelas, rincian tagihan yang dibayar, jumlah, terbilang, metode, petugas, tanggal. Cetak lewat browser (A5/A4).
- **Batal**: pembatalan pembayaran membuka kembali tagihannya; pembatalan tagihan hanya bila belum ada pembayaran sah padanya. Keduanya wajib alasan.

## 5. Siapa melihat & mengelola [ASUMSI]

Permission baru (`finance.*`):

| Permission                     | Isi                                                                                                                         |
| ------------------------------ | --------------------------------------------------------------------------------------------------------------------------- |
| `finance.billing.view`         | Lihat tagihan, pembayaran, tunggakan, rekap (sesuai cakupan lembaga)                                                        |
| `finance.payments.manage`      | Catat & batalkan pembayaran, cetak kuitansi                                                                                 |
| `finance.invoices.manage`      | Buat & batalkan tagihan, atur potongan siswa                                                                                |
| `finance.settings.manage`      | Jenis biaya & tarif (tingkat Yayasan)                                                                                       |
| `finance.student_billing.view` | Lihat Tagihan & Tunggakan santri yang tercatat di sekolah/asrama dalam cakupan, di lembaga penagih mana pun (FN-10c, §25.5) |

| Role                                                             | Permission                                                                   | Cakupan                             |
| ---------------------------------------------------------------- | ---------------------------------------------------------------------------- | ----------------------------------- |
| **Bendahara** (baru, penugasan lembaga)                          | view, payments.manage, invoices.manage                                       | Lembaga penugasannya (+ turunannya) |
| **Admin Keuangan** (baru, tingkat Yayasan) — untuk Biro Keuangan | semua `finance.*`                                                            | Seluruh yayasan                     |
| Admin Yayasan                                                    | semua `finance.*`                                                            | Seluruh yayasan                     |
| Pimpinan, Kepala Lembaga                                         | `finance.billing.view` (+ Kepala Lembaga: `finance.student_billing.view`)    | Cakupannya                          |
| Koordinator, Kepala Asrama, Pengurus Asrama                      | `finance.student_billing.view`                                               | Cakupannya (FN-10c)                 |
| Operator Akademik, guru, wali kelas                              | — (tidak melihat keuangan)                                                   |                                     |
| Orang tua/wali                                                   | tanpa permission; tagihan anaknya sendiri lewat tautan orang tua/wali (FN-5) | Anaknya                             |

Admin Keuangan dibuat sebagai role terpisah dari Admin SDM agar petugas tagihan siswa tidak otomatis melihat gaji pegawai; satu orang boleh memegang keduanya.

## 6. Halaman (ringkas) [ASUMSI]

- **Keuangan → Pengaturan** (tingkat Yayasan): jenis biaya, tarif per lembaga/tahun ajaran/tingkat, jatuh tempo SPP.
- **Keuangan → Tagihan**: buat tagihan SPP/sekali bayar, daftar tagihan (saring lembaga, kelas, jenis, bulan, status).
- **Keuangan → Bayar** (layar kasir): cari siswa (nama/NISN/nomor induk) → tagihan terbuka → isi jumlah → simpan → kuitansi.
- **Keuangan → Tunggakan** & **Rekap penerimaan**: per lembaga/kelas, unduh .xlsx.
- **Detail siswa** (Akademik): tidak memuat keuangan; tautan "Lihat tagihan" hanya bagi pemilik `finance.billing.view`.
- **Anak saya → Tagihan** (FN-5).

## 7. Batas modul [ASUMSI]

- Modul baru `modules/Finance` (nama kode **Finance**, label UI **Keuangan**). Berbeda dari `Billing` (langganan platform, BILL-000) yang tidak dibangun di sini.
- Finance **membaca** siswa, pendaftaran, kelas, tingkat, tahun ajaran, dan tautan orang tua/wali lewat **kontrak** yang disediakan Akademik (`Modules\Academic\Contracts\…`), bukan query langsung ke tabel Akademik. Akademik tidak bergantung pada Finance (tombol/menu Finance dipasang lewat registri bersama, seperti kartu Beranda).
- Finance juga boleh membaca **kontrak publik Dormitory** (`Modules\Dormitory\Contracts\…`) untuk biaya asrama dan mendengar kejadian `ResidencyEnded` (§20). Dormitory tidak bergantung pada Finance.
- Gaji pegawai tetap di HR (PRD-001 §16); tidak dicampur dengan tagihan siswa.

## 8. Audit

`finance.fee_type_*`, `finance.fee_rate_set`, `finance.discount_set|removed`, `finance.invoices_generated` (jenis, periode, jumlah tagihan), `finance.invoice_voided` (alasan), `finance.payment_recorded` (no. kuitansi, jumlah), `finance.payment_voided` (no. kuitansi, alasan). Nominal pembayaran **boleh** dicatat di audit (bukti transaksi keuangan, berbeda dengan gaji) [ASUMSI].

## 9. Kebutuhan non-fungsional

- Semua perhitungan uang di server; bilangan bulat; transaksi database + kunci baris saat mencatat pembayaran agar tidak dobel.
- Nomor kuitansi tidak boleh lompat/dobel walau dua bendahara menyimpan bersamaan.
- Layar kasir nyaman di HP/tablet; kuitansi bisa dicetak/simpan PDF.
- Daftar besar memakai halaman (paging) dan saringan.

## 10. Open decisions

| ID       | Topik                                       | Usulan                                                                                   |
| -------- | ------------------------------------------- | ---------------------------------------------------------------------------------------- |
| OD-FN-04 | Tarif SPP berbeda per tingkat?              | **DIPUTUSKAN** — boleh (opsional), selain per lembaga & tahun ajaran [OWNER, 2026-10-28] |
| OD-FN-05 | Role Admin Keuangan terpisah dari Admin SDM | **DIPUTUSKAN** — ya [OWNER, 2026-10-28]                                                  |
| OD-FN-06 | Kelebihan bayar / deposit                   | **DIPUTUSKAN** — ditolak di tahap awal [OWNER, 2026-10-28]                               |
| OD-FN-07 | Siswa keluar → tagihan bulan berikutnya     | **DIPUTUSKAN** — dibatalkan otomatis bila belum dibayar [OWNER, 2026-10-28]              |
| OD-FN-08 | Denda keterlambatan                         | **DIPUTUSKAN** — tidak ada di tahap awal [OWNER, 2026-10-28]                             |

OD-FN-09 s.d. OD-FN-15 (impor pembayaran) ada di §22.3.

## 11. Di luar tahap awal

Payment gateway (VA/QRIS) & rekonsiliasi mutasi bank, kas umum/pengeluaran, pembukuan (COA, jurnal, neraca), tabungan siswa, denda, pengingat WA/SMS, integrasi akuntansi, pajak. (Impor pembayaran & pencocokan mutasi bank kini dirinci di §22.)

## 12. FN-1a Kerangka modul, hak akses, jenis biaya & tarif [ASUMSI disetujui 2026-10-28 — rincian teknis]

- **Modul** `modules/Finance` (`FinanceServiceProvider`, didaftarkan sesudah Academic). Arch test: Finance hanya memakai Core dan `Modules\Academic\Contracts`; Core, HR, Academic tidak memakai Finance.
- **Kontrak Academic baru** `Modules\Academic\Contracts\AcademicYears::forOrganization()` — tahun ajaran kalender yang dipakai lembaga (diisi `CalendarAcademicYears`). Foreign key database ke `ac_academic_years` boleh (preseden: Academic → `hr_employees`).
- **Hak akses** sesuai §5: permission `finance.billing.view`, `finance.payments.manage`, `finance.invoices.manage`, `finance.settings.manage`; role **Bendahara** (ditawarkan di penugasan lembaga) dan **Admin Keuangan** (ditawarkan sebagai role tingkat Yayasan); Admin Yayasan semua; Pimpinan & Kepala Lembaga lihat. Wajib `php artisan educore:sync-access` saat deploy.
- **Jenis biaya** (`fn_fee_types`): kode huruf besar/angka/"-" 2–30, unik per yayasan, tidak bisa diubah; nama maks. 100; **sifat** Bulanan / Sekali bayar, tidak bisa diubah; tidak dihapus, hanya nonaktif (tarif & tagihan lama tetap; tidak bisa diberi tarif baru).
- **Tarif** (`fn_fee_rates`): jenis × **lembaga aktif (node LEMBAGA)** × **tahun ajaran kalender lembaga itu** × tingkat (kosong = semua tingkat, 1–12 = khusus, didahulukan). Nominal **Rp 1 s.d. Rp 100.000.000** (format "150.000", "Rp 150000" diterima). Simpan kombinasi yang sudah ada = ubah nominal; hapus tarif boleh (tagihan yang sudah dibuat tidak ikut berubah, FN-2).
- **Halaman** `Keuangan → Pengaturan keuangan` (`/keuangan/pengaturan?lembaga=&tahun=`, menu tingkat Yayasan bagi `finance.settings.manage`): daftar jenis biaya + tambah/ubah nama/nonaktif; bagian **Tarif** dengan pilihan lembaga & tahun ajaran (bawaan tahun berjalan), baris "Semua tingkat" dan "Tarif khusus tingkat" per jenis biaya.
- **Audit**: `finance.fee_type_created|updated|deactivated|activated` (kode, nama, sifat), `finance.fee_rate_set|removed` (kode, lembaga, tahun ajaran, tingkat).

## 13. FN-1b Potongan/beasiswa siswa [ASUMSI — rincian teknis 2026-10-29]

- **Data** (`fn_discounts`): pendaftaran × jenis biaya × tahun ajaran, **satu potongan** per kombinasi (simpan ulang = ubah). Isinya **persen** (bulat 1–100) **atau** **nominal** (Rp 1 s.d. Rp 100.000.000 per tagihan), alasan wajib maks. 100 karakter. Database menjamin pendaftaran di lembaga yang sama dengan potongan.
- **Syarat**: pendaftaran masih aktif di lembaga itu; tahun ajaran dari kalender lembaga; jenis biaya aktif. Hapus boleh. Potongan hanya berlaku untuk tagihan yang dibuat **sesudahnya** (FN-2); tagihan lama tidak berubah.
- **Halaman** `Keuangan → Potongan siswa` (`/keuangan/potongan?lembaga=&tahun=`): pilih lembaga (yang terlihat dengan `finance.billing.view`) dan tahun ajaran (bawaan: berjalan); daftar potongan (siswa, kelas, NIS/NISN, jenis biaya, besar, alasan). **Tambah/ubah** & **hapus** hanya bagi `finance.invoices.manage` di lembaga itu (Bendahara lembaganya, Admin Keuangan, Admin Yayasan); Pimpinan & Kepala Lembaga hanya melihat. Lembaga di luar cakupan → 404; tanpa izin kelola → 403.
- **Cari siswa** (`/keuangan/siswa/cari?lembaga=&q=`, JSON, 30/menit): siswa **aktif** di lembaga itu, sebagian nama atau awal NISN / nomor induk, min. 2 huruf, maks. 10 hasil; data dasar saja (nama, NISN, nomor induk, kelas).
- **Kontrak Academic baru** `EnrolledStudents` (`search`, `describe`) diisi `AcademicEnrolledStudents` — Finance tidak membaca tabel siswa langsung.
- **Audit** `finance.discount_set|removed` pada pendaftaran (jenis biaya, tahun ajaran, besar potongan, baru/ubah). **Alasan tidak dicatat** di audit karena bisa memuat keadaan pribadi siswa (mis. yatim).

## 14. FN-2a Jatuh tempo, tagihan bulanan, daftar & batal tagihan [ASUMSI — rincian teknis 2026-10-29]

- **Jatuh tempo** tagihan bulanan: aturan berjenjang `finance.due_day` (tanggal **1–28** di bulan tagihan; bawaan **10**), se-yayasan / per jenjang / per lembaga-unit, bisa dikunci; diatur di Pengaturan keuangan oleh `finance.settings.manage`. Tampilan aturan berjenjang kini dari Core (`ScopedSettingOverview`, dipindah dari HR; komponen `components/core/scoped-rules`).
- **Tagihan** (`fn_invoices`): pendaftaran × jenis biaya × bulan (`period` = tanggal 1), keterangan "SPP — Oktober 2026", tingkat, **tarif, potongan (+ label), nominal akhir disalin saat dibuat**, jatuh tempo, status **Belum lunas / Lunas / Batal**, `paid_amount` (diisi FN-3). Database menjamin: nominal = tarif − potongan, satu tagihan bulanan yang belum batal per siswa × jenis × bulan, batal wajib beralasan.
- **Buat tagihan bulanan** (Keuangan → Tagihan → _Buat tagihan bulanan_): pilih jenis biaya **bulanan aktif** dan rentang bulan di dalam tahun ajaran → **Pratinjau** (jumlah siswa, tagihan baru, yang sudah ada, total, siswa tanpa tarif — tidak menyimpan) → **Buat**.
    - Siswa = pendaftaran di lembaga yang **aktif pada sebagian bulan itu** (masuk tengah tahun → mulai bulan masuknya; sudah keluar → tidak ditagih bulan sesudahnya).
    - Tarif = tarif **tingkat kelas** siswa di tahun ajaran itu; bila tidak ada, tarif **semua tingkat**; siswa tanpa tarif dilewati dan disebut namanya.
    - Potongan FN-1b disalin: persen **dibulatkan ke bawah** ke rupiah; nominal maks. sebesar tarif. Tagihan Rp 0 (potongan penuh) langsung **Lunas**.
    - **Aman diulang**: tagihan yang sudah ada (belum batal) dilewati — dipakai juga untuk menagih siswa baru. Dua petugas bersamaan tidak membuat tagihan ganda (kunci per lembaga × tahun × jenis).
- **Daftar tagihan** (`/keuangan/tagihan?lembaga=&tahun=&jenis=&bulan=&status=&q=`): urut nama siswa lalu bulan, 50 per halaman; ringkasan jumlah, total (tanpa yang batal), sudah dibayar, sisa; tanda **Lewat jatuh tempo** untuk yang belum lunas. Cari nama/NIS hanya siswa yang masih aktif di lembaga.
- **Batalkan tagihan**: alasan wajib 1–200 karakter; hanya bila **belum ada pembayaran** (FN-3: batalkan pembayarannya dulu). Tagihan batal tetap tampil (dicoret) dan tidak menghalangi tagihan baru untuk bulan yang sama.
- **Hak akses**: lihat `finance.billing.view`; buat & batalkan `finance.invoices.manage` di lembaga itu. Menu **Tagihan** bagi pemilik `finance.billing.view`.
- **Audit**: `finance.invoices_generated` (jenis biaya, lembaga, tahun ajaran, rentang bulan, jumlah, total), `finance.invoice_voided` (keterangan, nominal, alasan).

## 15. FN-2b Tagihan sekali bayar & batal otomatis saat siswa keluar [ASUMSI — rincian teknis 2026-10-30]

- **Tagihan sekali bayar** (Tagihan → _Buat tagihan sekali bayar_): jenis biaya **sekali bayar aktif**, sasaran **seluruh lembaga / satu kelas / satu siswa**, **jatuh tempo diisi** (tanggal apa pun yang benar) → **Pratinjau** → **Buat**.
    - Siswa = pendaftaran yang aktif pada **tanggal acuan**: hari ini, atau awal/akhir tahun ajaran bila hari ini di luar tahun itu. Sasaran kelas = siswa yang kelasnya (tahun itu) kelas tersebut; sasaran siswa dicari lewat pencarian siswa aktif lembaga.
    - Tarif & potongan sama dengan tagihan bulanan (tingkat dulu, lalu semua tingkat; persen dibulatkan ke bawah; Rp 0 langsung Lunas). Keterangan: "Seragam — 2026/2027".
    - **Satu tagihan sekali bayar yang belum batal per siswa × jenis biaya × tahun ajaran** (dijaga database); yang sudah ada dilewati, sehingga bisa dijalankan per kelas lalu seluruh lembaga tanpa dobel.
- **Batal otomatis saat siswa keluar** (OD-FN-07): ketika pendaftaran ditutup (keluar, pindah, lulus — termasuk lulus massal akhir tahun), tagihan **bulanan** untuk bulan **sesudah bulan keluarnya** yang **belum ada pembayarannya** dibatalkan dengan alasan "Siswa keluar (dibatalkan otomatis)". Tagihan bulan keluarnya dan tagihan sekali bayar **tidak** disentuh; tagihan yang sudah ada pembayarannya tetap (diselesaikan bendahara).
    - Mekanisme: Academic mengirim kejadian publik `Modules\Academic\Contracts\Events\EnrollmentClosed` di dalam transaksi penutupan; Finance mendengarkannya (Academic tetap tidak bergantung pada Finance). Bila Finance gagal, penutupan ikut batal.
    - Pendaftaran yang **dibuka kembali** (PRD-002 §18 P2) tidak memulihkan tagihan yang dibatalkan otomatis; buat ulang lewat _Buat tagihan bulanan_ (yang batal tidak menghalangi).
- **Audit**: `finance.invoices_generated` (juga untuk sekali bayar, dengan sasaran), `finance.invoices_voided_on_exit` (tanggal keluar, jumlah).

## 16. FN-3 Kasir, pembayaran, kuitansi [ASUMSI — rincian teknis 2026-10-30]

- **Halaman Kasir** (`/keuangan/kasir`, menu Keuangan → _Kasir_, untuk pemilik `finance.billing.view`): pilih lembaga → cari siswa (nama/NIS/NISN; **termasuk siswa yang sudah keluar**, ditandai "Sudah keluar", agar tunggakannya tetap bisa dibayar) → tampil tagihan belum lunas (jatuh tempo, nominal, sudah dibayar, sisa, tanda lewat jatuh tempo), total sisa, dan 30 pembayaran terakhir. Pemilik `finance.billing.view` tanpa `finance.payments.manage` (Pimpinan, Kepala Lembaga) hanya melihat.
- **Catat pembayaran** (`finance.payments.manage` di lembaga siswa): jumlah Rp 1–1.000.000.000, **tanggal bayar** (bawaan hari ini; tidak boleh di masa depan dan tidak lebih dari 1 tahun ke belakang), **cara bayar Tunai / Transfer bank**, catatan opsional (≤ 200 karakter, mis. nomor referensi transfer).
    - Tagihan yang dibayar: **dipilih** (centang), atau bila tidak dipilih = **semua tagihan belum lunas**. Uang dibagikan ke tagihan itu **mulai jatuh tempo terlama**; boleh **cicil** (tagihan terakhir yang tersentuh tetap Belum lunas dengan sisa berkurang).
    - **Kelebihan bayar ditolak** (OD-FN-06): jumlah tidak boleh melebihi sisa tagihan yang dipilih.
    - Tagihan yang menjadi lunas berstatus **Lunas**; tagihan yang sudah ada pembayarannya tidak bisa dibatalkan sebelum pembayarannya dibatalkan (§14).
- **Kuitansi** (`/keuangan/kuitansi/{id}`): nomor **`KODE-LEMBAGA/TAHUN/000001`** (urut per lembaga per tahun tanggal bayar, tidak dipakai ulang walau dibatalkan, unik), tanggal, nama siswa + kelas + NIS, cara bayar, rincian tagihan yang dibayar, total, **terbilang**, nama petugas. Cetak / simpan PDF lewat dialog cetak browser. Kuitansi pembayaran yang dibatalkan tetap bisa dibuka dengan tanda **BATAL** dan alasannya.
- **Batalkan pembayaran** (`finance.payments.manage`): alasan wajib 1–200 karakter; semua alokasinya dikembalikan sehingga tagihan terkait kembali **Belum lunas**. Pembayaran tidak bisa diubah; koreksi = batalkan lalu catat ulang.
- **Data**: `fn_payments` (siswa/pendaftaran, nomor kuitansi, tanggal, cara bayar, jumlah, catatan, status Sah/Batal, alasan & waktu & petugas pembatal, petugas pencatat) dan `fn_payment_allocations` (pembayaran × tagihan × jumlah). `fn_invoices.paid_amount` = jumlah alokasi pembayaran sah.
- **Audit**: `finance.payment_recorded` (kuitansi, jumlah, cara bayar, tanggal), `finance.payment_voided` (kuitansi, jumlah, alasan).

## 17. FN-4a Tunggakan & kartu Beranda [ASUMSI — rincian teknis 2026-10-30]

- **Definisi tunggakan**: sisa (nominal − dibayar) tagihan **Belum lunas** yang **jatuh temponya sebelum hari ini** — sama dengan tanda "Lewat jatuh tempo" di Kasir. Tagihan yang belum jatuh tempo tidak dihitung. Semua tahun ajaran dihitung, termasuk **siswa yang sudah keluar**.
- **Halaman Tunggakan** (`/keuangan/tunggakan`, menu Keuangan → _Tunggakan_, pemilik `finance.billing.view`):
    - **Ringkasan per lembaga** (hanya bila cakupan pengguna lebih dari satu lembaga): jumlah siswa menunggak & total, urut terbesar; klik untuk membuka lembaga itu.
    - Lembaga terpilih: siswa menunggak, jumlah tagihan lewat jatuh tempo, total tunggakan; **per kelas** (kartu yang bisa diklik); **per siswa** (kelas, NIS, jumlah tagihan, jatuh tempo terlama, total, tombol _Buka di kasir_), 50 per halaman.
    - Kelompok = **kelas berjalan**; siswa aktif tanpa kelas = "Tanpa kelas"; siswa yang sudah keluar = "Sudah keluar". Urutan: kelas (alami: 7A, 7B, 10A), Tanpa kelas, Sudah keluar, lalu nama. Saringan kelas memakai kelompok yang sama.
- **Unduh .xlsx** (`/keuangan/tunggakan/unduh`, saringan kelas ikut): lembar **Per siswa** (No, Nama, NIS, NISN, Kelas, Status, Tagihan, Tunggakan, Jatuh tempo terlama + Total), **Per kelas**, **Rincian** (setiap tagihan: nominal, dibayar, sisa). Nama file `tunggakan-<kode lembaga>-<tanggal>.xlsx`.
- **Kartu Beranda "Tunggakan siswa"**: untuk pemilik `finance.billing.view`, dihitung atas lembaga dalam cakupannya — jumlah siswa menunggak + total rupiah ("di N lembaga" bila lebih dari satu); kuning bila ada tunggakan; menuju halaman Tunggakan.
- Database: indeks parsial tagihan Belum lunas per lembaga × jatuh tempo (`fn_invoices_open_due_index`) agar Beranda tetap cepat.

## 18. FN-4b Rekap penerimaan [ASUMSI — rincian teknis 2026-10-30]

- **Halaman Rekap penerimaan** (`/keuangan/rekap-penerimaan`, menu Keuangan → _Rekap penerimaan_, pemilik `finance.billing.view`):
    - Saringan **lembaga** (bawaan **Semua lembaga** bila cakupan lebih dari satu lembaga) dan **bulan** (bulan ini dan 24 bulan ke belakang).
    - Periode menurut **tanggal bayar** di kuitansi (bukan tanggal input). Hanya pembayaran **Sah** yang dihitung; pembayaran yang dibatalkan disebut terpisah (jumlah & nominal) dan tetap tampil di daftar transaksi bertanda Batal. Pembatalan belakangan ikut mengubah rekap bulan pembayaran itu.
    - Ringkasan: total diterima, **Tunai**, **Transfer bank**, jumlah transaksi; **per hari** (rekap harian; klik tanggal untuk melihat transaksi hari itu); **per jenis biaya** (dari alokasi pembayaran ke tagihan); **per lembaga** (bila Semua lembaga).
    - **Daftar transaksi** bulan itu atau tanggal terpilih: siswa (+ kelas berjalan), lembaga, cara bayar, petugas, rincian tagihan, nomor kuitansi (tautan ke kuitansi), urut tanggal lalu nomor kuitansi; 50 per halaman.
- **Unduh .xlsx** (`/keuangan/rekap-penerimaan/unduh`, satu bulan penuh): lembar **Harian** (+ baris Total dan catatan pembayaran batal), **Per jenis biaya**, **Per lembaga** (bila lebih dari satu lembaga), **Transaksi** (semua kuitansi termasuk yang batal + alasan). Nama file `rekap-penerimaan-<kode lembaga | semua-lembaga>-<YYYY-MM>.xlsx`.
- Lembaga di luar cakupan diabaikan di halaman; unduhan untuk lembaga/bulan yang tidak sah → 404.

## 19. FN-5 Tagihan di portal orang tua/wali [ASUMSI — rincian teknis 2026-10-30]

- **Tombol Tagihan** di detail anak (Anak saya, PRD-002 §21.3), dipasang lewat registri Core `GuardianPortalLinks` (Academic tidak bergantung pada Finance, §7).
- **Halaman Tagihan** (`/anak-saya/{id}/tagihan`), hanya baca. Akses = tautan orang tua/wali (kontrak Academic `GuardianChildren`), tanpa role/izin; bukan anaknya → 404.
    - **Total sisa tagihan**, lalu per **lembaga** (pendaftaran; yang masih berjalan dulu): kelas berjalan, NIS, sisa.
    - **Belum lunas**: semua tagihan Belum lunas (termasuk yang belum jatuh tempo), jatuh tempo, "dibayar X dari Y" bila dicicil, tanda **Lewat jatuh tempo**, sisa.
    - **Riwayat pembayaran**: hanya pembayaran **Sah** (30 terakhir per lembaga): tanggal, cara bayar, rincian tagihan, jumlah, tautan kuitansi. Pembayaran yang dibatalkan petugas **tidak ditampilkan**.
    - Lembaga lama (anak sudah keluar) tampil bertanda "Sudah keluar" selama masih ada tagihan atau riwayat bayar di sana.
- **Kuitansi** (`/anak-saya/{id}/kuitansi/{pembayaran}`): halaman cetak yang sama dengan petugas (§16), tombol kembali "Kembali ke tagihan". Hanya kuitansi **Sah** milik pendaftaran anak itu; lainnya → 404.
- Pembayaran tetap dicatat petugas (OD-FN-03); portal tidak menerima pembayaran.

## 20. FN-6 Biaya asrama [ASUMSI disetujui owner 2026-11-17]

Mewujudkan PRD-008 OD-DM-10: biaya asrama (mis. uang makan & asrama) hanya ditagihkan kepada santri yang tinggal di asrama.

- **Jenis biaya bertanda "Hanya penghuni asrama"** (`fn_fee_types.dormitory_only`): dipilih saat membuat di Pengaturan keuangan, **tidak bisa diubah** (seperti sifat). Berlaku untuk jenis **Bulanan dan Sekali bayar** [OWNER]. Tarif & potongan memakai aturan biasa (lembaga × tahun ajaran × tingkat). Badge **Penghuni asrama** di daftar jenis biaya & tarif; pilihan jenis biaya di form tagihan diberi keterangan "(penghuni asrama)". Audit pembuatan mencatat `hanya_penghuni_asrama`.
- **Siapa santri penghuni** (kontrak `Dormitory\Contracts\DormitoryResidents::residentsDuring`): penempatan kategori **santri** (bukan pengawas) yang Aktif/Selesai — rencana tidak — di asrama yang **pemiliknya lembaga itu atau salah satu induknya** (asrama yang boleh dihuni santri lembaga itu, PRD-008 OD-DM-02). "Tinggal pada tanggal d" = masuk ≤ d dan keluar > d (mutasi tanggal d = sudah di kamar baru).
- **Tagihan bulanan**: santri yang **tinggal minimal 1 hari** di bulan itu [OWNER]. Yang lain dilewati; pratinjau menyebut "N tagihan dilewati karena siswanya tidak tinggal di asrama pada bulan itu".
- **Tagihan sekali bayar**: santri yang tinggal di asrama pada **tanggal acuan** (aturan FN-2b). Pratinjau menyebut jumlah yang dilewati.
- **Batal otomatis saat keluar asrama** [OWNER]: Dormitory mengirim kejadian publik `Dormitory\Contracts\Events\ResidencyEnded` (check-out, proses akhir tahun "Kosongkan", mutasi) di dalam transaksinya. Finance membatalkan tagihan **bulanan** bertanda untuk bulan **sesudah** bulan keluar yang **belum ada pembayarannya**, bila santri **tidak tinggal di asrama mana pun yang sah pada bulan itu** (dicek per bulan — mutasi ke kamar/asrama lain yang sah atau masuk lagi tidak membatalkan). Alasan "Keluar asrama (dibatalkan otomatis)". Tagihan sekali bayar, tagihan yang sudah dibayar sebagian, dan bulan yang sudah ditutup buku (PB-4) tidak disentuh. Masuk lagi tidak memulihkan tagihan yang sudah batal (buat ulang lewat _Buat tagihan bulanan_). Audit `finance.invoices_voided_on_dormitory_exit` (tanggal keluar asrama, jumlah) per pendaftaran.
- **Kontrak Academic**: `EnrolledStudents::activeBetween` kini juga mengembalikan `membership_id`; metode baru `enrollmentIdsOfMember`.
- **Batas modul** (ADR-001): Finance → kontrak publik Dormitory diizinkan; arch test diperbarui (kontrak Dormitory tidak boleh membuka isi modul Dormitory).
- **[ASUMSI] Belum termasuk**: tarif berbeda per asrama (sementara: buat jenis biaya terpisah).
- **Hasil pembangunan (2026-11-17)**: migrasi `2026_11_17_300019_add_dormitory_only_to_fn_fee_types`; `VoidDormitoryInvoicesAfterLeaving`; `Dormitory\Contracts\{DormitoryResidents, Events\ResidencyEnded}` + `PlacementDormitoryResidents`. Test `tests/Feature/Finance/DormitoryFeesTest.php` (awalan `fnd`, 4 test). Tanpa permission baru.

## 21. UX-4 Kuitansi & Kasir: QR cek keaslian, struk termal, pintasan keyboard [OWNER 2026-11-30; rincian teknis ASUMSI]

Asal: usulan dari mockup UX-3 (STATUS § Usulan, butir 1, 3, 4). Keputusan owner 2026-11-30: tiga tahap berurutan UX-4a → UX-4b → UX-4c; struk termal lewat **dialog cetak browser** (bukan Bluetooth langsung); nama siswa di halaman cek **disamarkan**; QR & struk termal untuk **kuitansi dan slip tabungan** (PRD-005 §17).

### 21.1 UX-4a QR cek keaslian — SELESAI (commit `79c9d47`)

- **Kode verifikasi**: kolom `verify_token` (32 heksadesimal, unik, CHECK format) di `fn_payments` dan `fn_savings_entries`, diisi database (`gen_random_uuid()` tanpa tanda "-", 122 bit acak) — kuitansi/slip lama ikut terisi saat migrasi `2026_11_30_300021`. Tidak bisa ditebak dari nomor kuitansi atau ID.
- **QR** di kuitansi (kiri bawah, sejajar tanda tangan petugas) dan slip tabungan (di bawah tanda tangan), berisi tautan `<APP_URL>/cek/<kode>` beserta teks "Pindai untuk cek keaslian". Tautan **selalu dari `APP_URL`**, bukan alamat yang sedang dibuka petugas, sehingga `APP_URL` di server wajib berisi domain publik (https). Gambar QR dibuat di server (SVG, `bacon/bacon-qr-code` yang sudah terpasang lewat Fortify, kini dicatat di `composer.json`).
- **Halaman cek** `GET /cek/{kode}` (tanpa login, 30 kali/menit per IP, `noindex`, tanpa cache): ✅ **ASLI dan berlaku** / ❌ **DIBATALKAN**, jenis dokumen (Kuitansi pembayaran / Slip setoran / penarikan / bayar tagihan dari tabungan), nomor, lembaga + yayasan, tanggal, jumlah, nama siswa disamarkan (kata ≤ 3 huruf → huruf pertama, lainnya 3 huruf pertama; "Ahmad Fauzi" → "Ahm** Fau**"). **Tidak** ditampilkan: NIS, kelas, rincian tagihan, catatan, alasan batal, petugas, saldo tabungan. Kode tidak dikenal → 404 "Dokumen tidak ditemukan".
- Tanpa izin baru; tanpa audit (halaman baca publik).
- **Uji**: `tests/Feature/Finance/DocumentVerificationTest.php` (awalan `fnu`).

### 21.2 UX-4b Struk termal 58/80 mm — SELESAI (commit `3d21e58`)

- Halaman **kuitansi** dan **slip tabungan** (petugas & portal orang tua) mendapat pilihan **Kertas: A4 · Struk 58 mm · Struk 80 mm** di atas tombol cetak. Pilihan **diingat di browser itu** (perangkat kasir); bawaan A4. Tombol berubah menjadi **Cetak struk**, dicetak lewat dialog cetak browser (OWNER: bukan Bluetooth langsung).
- **Tata letak struk**: satu kolom, huruf monospace, lebar area cetak **48 mm** (kertas 58) / **72 mm** (kertas 80), garis putus-putus antarbagian, margin halaman 0 (ukuran kertas mengikuti printer struk). Isi kuitansi: yayasan, lembaga, KUITANSI + nomor, tanggal, nama siswa (+ kelas), NIS, rincian tagihan + jumlah, **TOTAL**, cara bayar, catatan, alasan batal, petugas, **QR cek keaslian** (UX-4a) + tautan, "Terima kasih". Isi slip: judul slip + nomor, tanggal, siswa, jenis, cara, **JUMLAH**, saldo sesudahnya, diambil oleh, catatan, petugas, QR. Dokumen batal bertanda **\*\*\* BATAL \*\*\***. Terbilang hanya di versi A4.
- Di layar tampil pratinjau selebar kertas; petunjuk: pilih printer struk & ukuran kertasnya, margin _Tidak ada_, skala 100%.
- Tanpa perubahan server, data, maupun izin.

### 21.3 UX-4c Pintasan keyboard di Kasir — SELESAI (commit `b6d8d45`)

- `/` → kursor ke **cari siswa** (isi lama terpilih). Di kotak cari: **Enter** mencari; bila hasil sudah tampil, **Enter** memilih hasil yang disorot; **↑ / ↓** memindahkan sorotan (hasil pertama tersorot otomatis). Mengetik ulang menghapus hasil lama agar Enter tidak memilih hasil yang basi (berlaku juga di pencarian siswa Potongan & Tagihan sekali bayar).
- `B` → tab **Tagihan & bayar** dan kursor ke **Jumlah bayar**. _Penyesuaian dari rencana ("pop-up Bayar")_: formulir bayar di Kasir memang berada di halaman, bukan pop-up, jadi pintasan langsung ke isiannya.
- `S` → tab **Tabungan** (bila boleh melihat tabungan).
- `Esc` → menutup pop-up (bawaan pop-up), atau keluar dari kotak isian agar pintasan huruf aktif lagi.
- `?` atau tombol **Pintasan** (layar lebar) → pop-up daftar pintasan.
- Pintasan huruf **tidak aktif** saat kursor di kotak isian, saat ada pop-up terbuka, atau bila ditekan bersama Ctrl/Alt/⌘. Komponen `components/finance/cashier-shortcuts.tsx`. Tanpa perubahan server.

## 22. FN-8 Impor pembayaran [OWNER 2026-12-13: FN-8a & OD-FN-09 s.d. 15 disetujui; FN-8b dirinci dari contoh file; rincian teknis ASUMSI]

Asal: permintaan owner 2026-12-13. Dua kebutuhan [OWNER]: **(A) migrasi** pembayaran lama yang dicatat di luar EduCore (mis. Excel sebelum memakai aplikasi), dan **(B) transfer rutin** orang tua. Sumber data (B) [OWNER]: mutasi rekening **Bank BJB** (giro yayasan) dan buku besar dompet digital santri **Sitrendi**. Tahap dipecah: **FN-8a** (template EduCore, melayani A dan B) → **FN-8b** (membaca file BJB & Sitrendi langsung + pencocokan siswa).

### 22.1 FN-8a Impor pembayaran dari template — SELESAI (commit `6775ea9`, uji owner lancar 2026-12-16)

- **Halaman & akses**: tombol **Impor pembayaran** di Kasir (hanya bagi yang boleh mencatat pembayaran) → `/keuangan/pembayaran/impor`. Hanya bagi `finance.payments.manage` di lembaga yang dipilih (Bendahara lembaganya, Admin Keuangan, Admin Yayasan); lembaga di luar cakupan lihat tagihan → 404, terlihat tetapi tanpa izin kelola → 403. **Tanpa izin baru.**
- **Alur**: pilih lembaga → unduh template → unggah .xlsx/.csv (maks. 2 MB, 1.000 baris; pemisah `,`/`;`, seperti impor lain) → **pratinjau Siap / Peringatan / Salah** → **Simpan semua atau tidak sama sekali** / Batalkan.
- **Template** (`template-impor-pembayaran-<kode lembaga>.xlsx`): lembar **Pembayaran** (NIS/NISN, cara bayar, kode, bulan, referensi, catatan berformat Teks; tanggal berformat tanggal; jumlah angka) + lembar **Petunjuk** (arti kolom, aturan penting, kode jenis biaya aktif).

| Kolom              | Wajib | Isi                                                                                                                                       |
| ------------------ | ----- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| `nis_atau_nisn`    | ✔     | Siswa **aktif atau sudah keluar** di lembaga itu (sama dengan Kasir); dicocokkan persis (huruf besar, tanpa spasi); NISN didahulukan      |
| `tanggal_bayar`    | ✔     | Tidak di masa depan, **maks. 1 tahun ke belakang** (OD-FN-10); format `DD/MM/YYYY`, `YYYY-MM-DD`, atau sel tanggal Excel                  |
| `jumlah`           | ✔     | Rp 1 – 1.000.000.000 (format "150.000", "Rp 150000", "150000,00" diterima)                                                                |
| `cara_bayar`       | ✔     | `TUNAI` / `TRANSFER`                                                                                                                      |
| `kode_jenis_biaya` | –     | Kosong = semua tagihan belum lunas. Kode saja = tagihan belum lunas **jenis itu** (terlama dulu). Kode + `bulan` = tagihan bulan itu saja |
| `bulan`            | –     | `YYYY-MM`, `MM/YYYY`, atau "Agustus 2026"; hanya bersama `kode_jenis_biaya` bulanan                                                       |
| `no_referensi`     | –     | Nomor referensi transfer / nomor kuitansi lama (OD-FN-12), maks. 60 karakter; mencegah dobel                                              |
| `catatan`          | –     | ≤ 200 karakter                                                                                                                            |

- **Alokasi**: sama dengan Kasir — ke tagihan yang dituju mulai **jatuh tempo terlama**; cicil boleh. Baris siswa yang sama diproses **berurutan menurut tanggal bayar lalu nomor baris**, sehingga baris berikutnya memakai sisa tagihan sesudah baris sebelumnya; urutan yang sama dipakai saat menyimpan (nomor kuitansi urut tanggal bayar).
- **Salah** (baris ditolak, file tidak bisa disimpan sampai diperbaiki): siswa tidak dikenal / NIS dipakai lebih dari satu siswa; tidak ada tagihan belum lunas (yang dituju); **jumlah melebihi sisa tagihan** yang dituju (OD-FN-06, OD-FN-09; pesan menyebut sisanya); kode jenis biaya tidak dikenal; bulan tanpa kode / untuk jenis sekali bayar; tanggal di periode **tutup buku** (PRD-007 PB-4); `no_referensi` sudah dipakai pembayaran **Sah** lain di lembaga itu, atau muncul dua kali di file; isian wajib kosong / format salah. NIS/NISN yang tidak ditemukan dan berupa sel angka Excel diberi petunjuk (angka 0 di depan bisa hilang).
- **Peringatan** (wajib centang konfirmasi sebelum simpan): siswa sudah keluar; sudah ada pembayaran **Sah** siswa itu dengan tanggal bayar & jumlah yang sama; atau baris lain di file dengan siswa, tanggal & jumlah yang sama (kemungkinan dobel). Baris yang sudah Salah tidak ikut dibandingkan.
- **Pratinjau** tidak menulis apa pun dan dihitung ulang setiap halaman dibuka. **Simpan** membaca & memeriksa ulang file lalu menyimpan semua baris dalam **satu transaksi**; bila satu baris gagal saat disimpan (mis. kasir mencatat bersamaan), tidak ada yang tersimpan dan pesan menyebut barisnya.
- **Hasil simpan**:
    - **Satu baris = satu kuitansi** lewat `ManagePayments::record` yang sama dengan Kasir: nomor `KODE-LEMBAGA/TAHUN/000001` urut per tahun **tanggal bayar** (OD-FN-12: nomor baru dari sistem, nomor lama di `no_referensi`), petugas = pengimpor, QR cek keaslian, bisa dicetak A4/struk; audit `finance.payment_recorded` per kuitansi.
    - **Buku kas & jurnal** otomatis seperti Kasir: Tunai → Kas tunai, Transfer → rekening **penerima transfer siswa** (PRD-004 §13); kuitansi bertanggal **sebelum** tanggal saldo awal rekening tidak dicerminkan (sudah termasuk saldo awal), sehingga migrasi data lama tidak membuat saldo dobel. Jurnal mengikuti PRD-007.
    - Tagihan yang menjadi lunas berstatus **Lunas**; portal orang tua, Tunggakan, Rekap penerimaan ikut berubah.
- **Data baru** (migrasi `2026_12_13_300022_create_fn_payment_imports`): `fn_payment_imports` (lembaga, sumber TEMPLATE/BJB/SITRENDI, nama file asli, jumlah baris, jumlah kuitansi, total rupiah, pengimpor, waktu) dan kolom `fn_payments.import_id` (nullable, FK gabungan per yayasan) + `fn_payments.reference_no` (nullable, indeks unik parsial `fn_payments_reference_unique` per lembaga untuk pembayaran **Sah**; kuitansi yang dibatalkan melepas nomornya). `ManagePayments::record` menerima nomor referensi & id impor (Kasir belum mengisi nomor referensi [ASUMSI, di luar FN-8a]).
- **Riwayat impor** di halaman impor (20 terbaru per lembaga): nama file, waktu, jumlah kuitansi, total, **rentang nomor kuitansi** yang dihasilkan, pengimpor, dan jumlah kuitansi yang sudah dibatalkan sesudahnya. _Penyesuaian dari rencana_: tautan ke Rekap penerimaan tidak dibuat karena rekap bekerja per bulan sedangkan satu impor bisa melintasi bulan; nomor kuitansi bisa dicari di Rekap penerimaan / Kasir.
- **Koreksi** tetap **per kuitansi** (Batalkan di Kasir, §16). Batal massal per impor **belum termasuk** [ASUMSI].
- **Kontrak Academic baru** `EnrolledStudents::findByIdentifiers` (NISN atau nomor induk persis, termasuk pendaftaran yang sudah ditutup; satu siswa diwakili pendaftaran terbuka, kalau tidak yang terbaru).
- **Audit**: `finance.payments_imported` (sumber, nama file, baris, total) dengan subjek impor.
- **File sementara** di disk privat `finance-imports`, dihapus otomatis > 24 jam (`finance:prune-imports`, tiap jam).
- **Kode**: `modules/Finance/Application/Import/{PaymentImportColumns, PaymentImportReader, PaymentImportTemplate, PaymentImporter, PaymentImportHistory, PendingPaymentImport}`, `Http/Controllers/PaymentImportController`, `Console/PrunePaymentImportsCommand`, halaman `pages/finance/payment-import.tsx`.
- **Uji**: `tests/Feature/Finance/PaymentImportTest.php` (awalan `fpi`, 6 test): (1) NIS & NISN, tunai + transfer, jenis + bulan → 3 kuitansi urut, referensi, riwayat, audit, buku kas; (2) dua baris siswa yang sama dialokasikan urut tanggal; (3) kelebihan bayar, siswa/kode tidak dikenal, tanggal, cara bayar, referensi dobel (di file & sudah ada), bulan tanpa kode, tagihan dituju sudah lunas, tutup buku → Salah, tidak ada yang tersimpan; (4) siswa keluar & kemungkinan dobel → Peringatan, wajib konfirmasi; file yang sama diunggah ulang → Salah semua; (5) hak akses 403/404 & batal; (6) template.

### 22.2 FN-8b Impor langsung dari mutasi Bank BJB & buku besar Sitrendi [format diperiksa dari contoh file owner 2026-12-13; rincian teknis ASUMSI]

**Halaman & cakupan**

- Halaman yang sama dengan FN-8a; pilihan **Sumber**: _Template EduCore_ · _Mutasi Bank BJB_ · _Buku besar Sitrendi_. Jenis file dikenali dari **isinya**, bukan ekstensinya (contoh BJB berekstensi `.xls` tetapi isinya `.xlsx`); file yang tidak cocok dengan sumber yang dipilih ditolak dengan pesan jelas.
- Berbeda dengan FN-8a, satu file BJB/Sitrendi bisa memuat siswa **beberapa lembaga** (rekening yayasan). Pencocokan dilakukan di **semua lembaga tempat pengguna memegang `finance.payments.manage`**; kuitansi dibuat di lembaga pendaftaran siswa. Siswa yang punya lebih dari satu pendaftaran dalam cakupan (mis. SMP + MDA) → dipilih manual.

**Format Bank BJB** (unduhan _Account Activity_ internet banking corporate)

- Kepala file: _Period_, _Corporate_, _Account_ (nomor & nama rekening), _Print Date_. Nomor rekening ditampilkan di pratinjau agar tidak salah unggah file rekening lain.
- Tabel mulai baris berjudul `No | Posting Date | Effective Date | Narasi | Debit Transaction | Credit Transaction | Balance` (sel bergabung). Tanggal `01 Nov 2026`; nominal gaya Inggris `50,000.00` (desimal selalu `.00`, dibulatkan ke rupiah).
- Dipakai hanya baris **Credit > 0**; tanggal bayar = _Posting Date_; `no_referensi` = kata pertama narasi (mis. `FAST010490020588`, `MBL-M001-565636`).
- Narasi yang dikenali sebagai **calon pembayaran siswa**:
    - transfer: `TRF DARI <kode bank>/<nama pengirim> NO REK <nomor VA>`;
    - bayar VA: `PAY VA MBL <nomor VA>/<nama VA> …`.
- Lainnya otomatis **Bukan pembayaran siswa** (setor tunai, `KU Masuk RTGS`, bunga, transfer tanpa `NO REK`), bisa diubah bendahara. Baris debit (tarik cek, biaya administrasi) tidak ditampilkan, hanya disebut jumlahnya.
- **VA per santri belum ada** (OD-FN-13): nomor VA saat ini bisa milik perorangan atau kelompok (mis. VA bernama "MANTIQOH B"); karena itu nomor VA **tidak** dipakai sebagai pencocok otomatis kecuali sudah dipetakan bendahara.
- Berita transfer **tidak** ada di file BJB, sehingga NIS di berita tidak bisa dipakai.

**Format Sitrendi** (_Laporan Buku Besar_)

- Judul, baris periode, lalu kolom `TANGGAL TRANSAKSI | KODE | NO.BUKTI | DESKRIPSI | DEBIT | KREDIT | SALDO`; baris terakhir `JUMLAH` diabaikan. Tanggal `2026-12-12 04:21:45` (tanggal bayar = bagian tanggal); nominal gaya Indonesia `1.000.000`; `no_referensi` = `NO.BUKTI`.
- Dipakai baris **KREDIT > 0** yang masuk ke **Rekening SPP**:
    - `Mutasi dari Rekening Top Up - a.n <pembayar>, ke Rekening SPP - a.n <nama santri>`;
    - `Setoran [Tunai] <no. rekening Sitrendi> (2 - SPP) - a.n <nama santri>`.
- Uang masuk ke Rekening SPP Sitrendi **dianggap SPP lunas** (OD-FN-14) → dicatat sebagai **pembayaran tagihan**, bukan tabungan. Jenis biaya bawaan sumber Sitrendi = SPP (dipilih bendahara sekali, diingat per lembaga); cara bayar = Transfer.
- **Penarikan** dari Rekening SPP (debit) dan baris ke rekening Sitrendi selain SPP **tidak diimpor**; pratinjau menyebut jumlah & nominalnya agar bendahara bisa mengoreksi kuitansi terkait secara manual bila penarikan itu berarti pengembalian SPP [ASUMSI].

**Pencocokan siswa** (urut, berlaku untuk kedua sumber)

1. **Pemetaan tersimpan** → _Cocok_. Tabel baru `fn_payment_source_aliases`: yayasan, sumber (BJB / SITRENDI), jenis kunci (`VA_BJB`, `PENGIRIM_BJB`, `NAMA_SITRENDI`, `REKENING_SITRENDI`), nilai yang dirapikan (huruf besar, spasi tunggal), pendaftaran, dibuat oleh/kapan; unik per yayasan × sumber × jenis kunci × nilai.
2. **Sitrendi**: nama santri yang dirapikan **sama persis** dengan tepat satu siswa (aktif atau sudah keluar) dalam cakupan → _Cocok_. Nama kembar / tidak ditemukan → _Perlu dipilih_.
3. **BJB**: nama pengirim yang dirapikan sama dengan **tepat satu orang tua/wali tercatat** yang punya **tepat satu anak** dalam cakupan → _Saran_ (wajib dicentang konfirmasi, karena nama orang tua bisa kembar). Selain itu → _Perlu dipilih_. (Butuh kontrak Academic baru untuk mencari orang tua/wali berdasarkan nama beserta anaknya; Finance tetap tidak membaca tabel Akademik langsung.)
4. **Perlu dipilih**: bendahara mencari siswa (pencarian Kasir, lintas lembaga dalam cakupan) atau menandai _Bukan pembayaran siswa_ / _Lewati (selesaikan manual)_. Pilihan manual punya centang **Ingat untuk impor berikutnya** (bawaan aktif; untuk BJB bisa memilih mengingat **nama pengirim** atau **nomor VA**) dan disimpan sebagai pemetaan saat Simpan.

- Pemetaan bisa dilihat & dihapus di tab **Pemetaan** halaman impor. Audit `finance.payment_alias_saved|removed` (sumber, jenis kunci; tanpa nilai nama).
- Bila kelak yayasan menerapkan **VA per santri**, cukup petakan nomor VA sekali per santri; pencocokan berikutnya otomatis.

**Pemrosesan**

- Baris _Cocok_, _Saran_ yang dikonfirmasi, dan yang dipilih manual menjadi baris FN-8a (jenis biaya bawaan sumber bila diatur; lainnya ke tagihan terlama) lalu diperiksa dengan aturan §22.1: kelebihan bayar **Salah** (OD-FN-09), tutup buku **Salah**, kemungkinan dobel **Peringatan**.
- `no_referensi` yang **sudah pernah diimpor** (pembayaran Sah) → status **Sudah diimpor** dan dilewati otomatis, bukan Salah, sehingga file dengan rentang tanggal tumpang tindih aman diunggah ulang.
- Baris _Salah_ boleh diubah bendahara menjadi _Lewati (selesaikan manual)_; **Simpan** menyimpan semua baris yang tidak dilewati dalam satu transaksi (semua atau tidak sama sekali untuk baris yang dipilih). Pratinjau akhir menyebut jumlah baris disimpan, dilewati, sudah diimpor, bukan pembayaran siswa.
- File mutasi memuat transaksi lain milik yayasan → **tidak disimpan** sesudah selesai (aturan file sementara §22.1); yang tersimpan hanya kuitansi hasil dan pemetaan nama/nomor.

**Uji wajib** (memakai salinan contoh file yang disamarkan)

1. BJB: transfer `TRF DARI …` dan `PAY VA MBL …` terbaca sebagai calon; setor tunai, RTGS, bunga otomatis _Bukan pembayaran siswa_; baris debit tidak diimpor; nominal `1,600,000.00` → Rp 1.600.000.
2. Sitrendi: hanya kredit ke Rekening SPP yang terbaca; penarikan disebut tetapi tidak diimpor; nominal `1.000.000` → Rp 1.000.000; baris `JUMLAH` diabaikan.
3. Nama santri dengan spasi ganda tetap cocok; nama kembar → _Perlu dipilih_.
4. Pilihan manual dengan "Ingat" → unggahan kedua langsung _Cocok_.
5. File yang sama diunggah ulang → semua baris _Sudah diimpor_, tidak ada kuitansi baru.
6. Kelebihan bayar → _Salah_; diubah _Lewati_ → baris lain tersimpan.
7. Siswa di lembaga di luar cakupan pengguna tidak pernah dicocokkan.
8. File Sitrendi diunggah dengan sumber BJB → ditolak dengan pesan jelas.

**Yang dibangun di FN-8b-1 (SELESAI `619d94d`, 2026-12-19; lint & seluruh test lulus)** — perbedaan dari rincian di atas [ASUMSI, disampaikan ke owner sebelum dibangun; sahkan atau minta diubah]

- **Per lembaga**, sama dengan FN-8a: bendahara memilih lembaga lalu mengunggah file. Baris yang pemetaannya menunjuk siswa lembaga lain berstatus _Lembaga lain_ (tidak disimpan; impor dari lembaga itu). Pencocokan lintas lembaga dalam satu unggahan belum dibuat.
- **Tanpa pilihan sumber**: jenis file (BJB / Sitrendi) dikenali otomatis dari kepala kolomnya; file lain ditolak dengan pesan jelas (pengganti uji wajib 8).
- **Jenis biaya tujuan** dipilih setiap unggah (bawaan SPP), belum diingat per lembaga.
- **Kunci "ingat"**: BJB hanya **nama pengirim**; Sitrendi **nomor rekening** (baris setoran) atau **nama santri**. Nomor `NO REK` / `PAY VA` BJB **tidak** ditawarkan: di contoh file owner, nomor itu rekening tujuan lembaga yang dipakai banyak pengirim, bukan VA per santri. Jenis kunci `VA_BJB` tetap disiapkan untuk saat VA per santri ada (OD-FN-13).
- Status pratinjau: _Siap, Peringatan, Salah, Perlu dipilih, Bukan pembayaran siswa, Dilewati, Sudah diimpor, Lembaga lain_. _Perlu dipilih_ dan _Salah_ menahan Simpan; keduanya bisa diubah menjadi _Lewati_ (satu per satu atau massal untuk _Perlu dipilih_). Pilihan bendahara bisa dikembalikan ke otomatis.
- Nama santri Sitrendi dicocokkan dengan siswa aktif maupun yang sudah keluar (yang keluar → _Peringatan_).
- FN-8b-2 dikerjakan terpisah (di bawah).

**FN-8b-2 Saran BJB dari nama orang tua/wali — SELESAI (`c2cd284`, 2026-12-19; lint & seluruh test lulus)** — mewujudkan butir 3 pencocokan

- Berlaku untuk baris BJB yang masih _Perlu dipilih_ sesudah pilihan bendahara dan pemetaan tersimpan. Nama pengirim (dirapikan) dibandingkan dengan nama **orang tua/wali tercatat** (huruf besar, spasi tunggal, sama persis) yang punya anak terdaftar di **lembaga ini**.
- **Saran** hanya bila tepat **satu** orang tua/wali bernama itu dan ia punya tepat **satu** anak di lembaga ini (anak yang masih aktif didahulukan; anak yang sudah keluar dipakai hanya bila tidak ada yang aktif). Baris menjadi **Peringatan** dengan pesan "Saran: nama pengirim sama dengan Ayah/Ibu/Wali siswa ini…" sehingga wajib dicentang konfirmasi sebelum simpan (_penyesuaian_: tidak dibuat status tersendiri, memakai Peringatan yang sudah ada). Penanda di pratinjau: "saran dari nama orang tua/wali".
- Dua orang tua/wali atau lebih bernama sama → tetap _Perlu dipilih_ dengan pesan "Ada N orang tua/wali tercatat bernama sama…". Satu orang tua/wali dengan beberapa anak di lembaga ini → _Perlu dipilih_ dengan pesan jumlah anaknya.
- Saran yang diterima **tidak** otomatis menjadi pemetaan; untuk mengingat pengirim, bendahara memakai _Ganti siswa_ → pilih siswa → "Ingat".
- **Kontrak Academic baru** `EnrolledStudents::guardiansNamed` (nama → orang tua/wali bernama itu + anaknya di lembaga; satu baris per anak). Finance tetap tidak membaca tabel Akademik langsung.
- **Uji**: `MutationImportTest` test ke-4 (saran + wajib konfirmasi, orang tua dua anak, nama tidak dikenal, nama orang tua kembar).

### 22.3 Keputusan

| ID       | Topik                                        | Keputusan                                                                                                                                                                                  |
| -------- | -------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| OD-FN-09 | Kelebihan bayar di impor                     | **DIPUTUSKAN** — ditolak (baris Salah), konsisten OD-FN-06 [OWNER, 2026-12-13]                                                                                                             |
| OD-FN-10 | Tanggal bayar lebih dari 1 tahun ke belakang | **DIPUTUSKAN** — tetap maks. 1 tahun; data lebih lama lewat saldo awal pembukuan (PRD-007 PB-2a) [OWNER, 2026-12-13]                                                                       |
| OD-FN-11 | Sumber mutasi FN-8b                          | **DIPUTUSKAN** — Bank BJB (_Account Activity_) + Sitrendi (_Laporan Buku Besar_); contoh file diterima & diperiksa [OWNER, 2026-12-13]                                                     |
| OD-FN-12 | Nomor kuitansi lama (migrasi)                | **DIPUTUSKAN** — nomor baru dari sistem; nomor lama disimpan di `no_referensi` [OWNER, 2026-12-13]                                                                                         |
| OD-FN-13 | VA BJB per santri                            | **DIPUTUSKAN** — belum ada [OWNER, 2026-12-13]; pencocokan BJB lewat pemetaan tersimpan + saran dari nama orang tua/wali tercatat + pilihan manual                                         |
| OD-FN-14 | Arti uang masuk ke Rekening SPP Sitrendi     | **DIPUTUSKAN** — dianggap **SPP lunas** → pembayaran tagihan, bukan setoran tabungan [OWNER, 2026-12-13]                                                                                   |
| OD-FN-15 | Data induk rekening santri Sitrendi          | **TERBUKA** — ditanyakan owner ke tim pengembang Sitrendi: ekspor daftar rekening (no. rekening + nama + NIS/NISN) & cakupan lembaga per akun. Bila tersedia → impor pemetaan sekali jalan |

## 23. FN-9 Tunggakan awal [OWNER 2026-12-19: OD-FN-16 s.d. 19 disetujui; rincian teknis ASUMSI]

Asal: pertanyaan owner 2026-12-18 ("apakah sudah bisa input data tunggakan di periode yang sudah terlewat") dan jawabannya "keduanya" untuk dua kasus berikut.

### 23.1 Dua kasus

- **Kasus 1 — bulan yang sudah lewat di tahun ajaran yang ada di EduCore** (mis. sekarang Desember, SPP Juli–November belum pernah ditagihkan). **Sudah bisa tanpa fitur baru**: _Tagihan → Buat tagihan bulanan_, pilih rentang Juli–November (§14). Syarat: tahun ajaran & tarifnya ada, tanggal masuk pendaftaran siswa tidak sesudah bulan itu, dan bulan itu belum ditutup buku (PRD-007 PB-4). Tagihan langsung lewat jatuh tempo sehingga tampil di Tunggakan. Bila bulan yang dimaksud ada di **tahun ajaran sebelumnya** dan tahun itu terdaftar di kalender lembaga beserta tarifnya, cara yang sama berlaku dengan memilih tahun itu.
- **Kasus 2 — tunggakan dari sebelum memakai EduCore** (dicatat di buku/Excel lama, tahun ajaran atau tarifnya tidak ada di EduCore, atau nominalnya berupa total). **Belum bisa** → FN-9.

### 23.2 Tagihan "Tunggakan awal"

- Tagihan biasa (`fn_invoices`) bertanda **Tunggakan awal**, sehingga ikut di Kasir (bisa dibayar/dicicil), daftar Tagihan, Tunggakan, kartu Beranda, Rekap per jenis biaya, impor pembayaran, dan portal orang tua (§19) tanpa perubahan alur.
- Isian: **siswa** (aktif atau sudah keluar di lembaga itu, seperti Kasir), **jenis biaya** (jenis yang ada, aktif atau nonaktif — untuk pemetaan pendapatan & rekap), **keterangan** wajib 1–150 (mis. "SPP Jan–Jun 2026 (sebelum EduCore)"; terlihat orang tua), **nominal** Rp 1 – 100.000.000 (bebas, tanpa tarif & potongan), **tanggal tagihan** (wajib; tidak di masa depan; bawaan sehari sebelum tanggal mulai pembukuan bila ada, kalau tidak hari ini), **jatuh tempo** (bawaan = tanggal tagihan, sehingga langsung terhitung tunggakan).
- Tahun ajaran tagihan = tahun ajaran kalender lembaga yang memuat tanggal tagihan; bila tidak ada, tahun ajaran berjalan [ASUMSI] (kolom tahun ajaran wajib di database).
- **Boleh lebih dari satu** per siswa × jenis biaya (mis. per semester); aturan "satu tagihan sekali bayar per siswa × jenis × tahun" (§15) tidak berlaku untuk tunggakan awal. Peringatan bila sudah ada tunggakan awal siswa itu dengan jenis & nominal yang sama.
- **Batal** sama dengan tagihan lain (§14): alasan wajib, hanya bila belum ada pembayaran.
- Siswa yang sudah keluar **sebelum** memakai EduCore dan belum tercatat di EduCore harus ditambahkan dulu sebagai siswa (dengan pendaftaran yang sudah ditutup) — di luar FN-9.

### 23.3 Pembukuan (PRD-007, akrual OD-PB-03)

- Saat ini tanggal jurnal tagihan sekali bayar = tanggal dibuat. Untuk tunggakan awal dipakai **tanggal tagihan** (kolom baru), sehingga:
    - tanggal tagihan **sebelum tanggal mulai pembukuan** → tidak dijurnal sebagai pendapatan, melainkan masuk **saldo awal piutang siswa** (PB-2a: lawan Aset neto). Ini perlakuan yang benar untuk tunggakan lama: pendapatannya milik periode sebelum pembukuan.
    - tanggal tagihan **pada/sesudah** tanggal mulai → jurnal biasa (Dr Piutang siswa / Cr pendapatan jenis biaya) pada tanggal itu.
- Tanggal di periode **tutup buku** (PB-4) ditolak; tanggal sebelum tanggal mulai ditolak bila bulan tanggal mulai sudah dikunci (saldo awal ikut terkunci) [ASUMSI].

### 23.4 Tahap

- **FN-9a** — kolom & aturan di atas, form **Tambah tunggakan awal** per siswa (di Kasir pada siswa terpilih, dan di halaman Tagihan), label "Tunggakan awal" di semua daftar & kuitansi, pembukuan §23.3. Hak akses `finance.invoices.manage` di lembaga itu. Audit `finance.opening_invoice_created`.
- **FN-9b** — **impor massal** dari template (pola FN-8a): kolom `nis_atau_nisn`, `kode_jenis_biaya`, `keterangan`, `nominal`, `tanggal_tagihan`, `jatuh_tempo` (opsional); pratinjau Siap/Peringatan/Salah; simpan semua atau tidak; riwayat impor. Audit `finance.opening_invoices_imported`.

### 23.5 Yang dibangun di FN-9a — SELESAI (`0a5588e` + perbaikan Larastan `1965a53`, CI hijau 2026-12-19)

- **Kasir** → siswa terpilih → tombol **Tambah tunggakan awal** (hanya bagi `finance.invoices.manage` di lembaga itu) → pop-up: jenis biaya (aktif dulu, lalu nonaktif), keterangan, nominal, tanggal tagihan (bawaan sehari sebelum tanggal mulai pembukuan, kalau tidak hari ini), jatuh tempo (kosong = tanggal tagihan). Sesudah simpan kembali ke Kasir siswa itu. _Penyesuaian_: form di halaman Tagihan belum dibuat; Kasir dipilih karena bendahara langsung melihat sisa tagihan siswa.
- Tanggal tagihan: tidak di masa depan, paling lama **10 tahun** ke belakang [ASUMSI], bukan periode tutup buku. Nominal sama dengan tunggakan awal lain siswa itu untuk jenis yang sama → wajib centang **Tetap simpan**.
- Tanda **Tunggakan awal** tampil di daftar tagihan Kasir dan halaman Tagihan (beserta tanggal tagihan). Kuitansi, Tunggakan, dan portal orang tua menampilkan keterangannya seperti tagihan lain.
- Tunggakan awal tidak menghalangi _Buat tagihan sekali bayar_ untuk jenis yang sama di tahun berjalan; tidak disentuh batal otomatis saat siswa keluar (hanya tagihan bulanan).
- **Data**: migrasi `2026_12_19_300024_add_opening_to_fn_invoices` — `fn_invoices.is_opening`, `fn_invoices.billed_on` (CHECK: tunggakan awal wajib bertanggal tagihan, tanpa periode & potongan); indeks `fn_invoices_once_unique` mengecualikan tunggakan awal; fungsi database `fn_ledger_row_date` memakai tanggal tagihan.
- **Pembukuan**: `LedgerLock::invoiceDate` (periode → tanggal tagihan → tanggal dibuat) dipakai jurnal tagihan, saldo awal piutang, dan pembatalan.
- **Kode**: `Application/Invoice/ManageOpeningInvoices`, `Http/Controllers/OpeningInvoiceController` (route `finance.opening-invoices.store`, `POST /keuangan/tunggakan-awal`), komponen `components/finance/opening-invoice-dialog.tsx`. Audit `finance.opening_invoice_created` (siswa, jenis, nominal, tanggal; tanpa keterangan). Tanpa izin baru.
- **Uji**: `tests/Feature/Finance/OpeningInvoiceTest.php` (awalan `fna`, 2 test).

### 23.6 Yang dibangun di FN-9b — SELESAI (`05c42bc` + perbaikan `02a0ac2`, `b91409a`; CI hijau 2026-12-20)

- **Halaman** `Keuangan → Tagihan` → tombol **Impor tunggakan awal** (bagi `finance.invoices.manage`) → `/keuangan/tunggakan-awal/impor`. Lembaga di luar cakupan lihat tagihan → 404, terlihat tetapi tanpa izin kelola tagihan → 403. Tanpa izin baru.
- **Alur** sama dengan impor pembayaran FN-8a: pilih lembaga → unduh template (`template-impor-tunggakan-awal-<kode>.xlsx`, lembar **Tunggakan awal** + **Petunjuk** berisi kode jenis biaya aktif & nonaktif) → unggah .xlsx/.csv (maks. 2 MB, 1.000 baris) → **pratinjau Siap / Peringatan / Salah** → simpan semua atau tidak / batal.
- **Kolom** wajib: `nis_atau_nisn`, `kode_jenis_biaya`, `keterangan`, `nominal`, `tanggal_tagihan`; opsional: `jatuh_tempo` (kosong = tanggal tagihan). Aturan per baris sama dengan FN-9a (§23.5).
- **Salah**: siswa tidak dikenal / NIS ganda, kode jenis biaya kosong / tidak dikenal, keterangan kosong / > 150 karakter, nominal di luar Rp 1 – 100.000.000 / bukan rupiah bulat, tanggal tagihan kosong / tidak dikenali / di masa depan / > 10 tahun lalu / periode tutup buku, jatuh tempo tidak dikenali / sebelum tanggal tagihan.
- **Peringatan** (wajib centang konfirmasi): siswa sudah keluar; sudah ada tunggakan awal siswa itu dengan jenis & nominal sama; baris lain di file dengan siswa, jenis & nominal sama. Mengunggah ulang file yang sama → semua baris berperingatan dobel (_penyesuaian_: bukan Salah, karena tunggakan awal boleh lebih dari satu per jenis biaya dan tidak punya nomor referensi seperti FN-8a).
- **Hasil simpan**: satu baris = satu tagihan bertanda Tunggakan awal (tanpa audit per tagihan; satu audit `finance.opening_invoices_imported` per impor: file, baris, total). Bila penyimpanan gagal di tengah (mis. periode baru saja dikunci), tidak ada yang tersimpan.
- **Riwayat impor** (20 terbaru per lembaga): file, waktu, jumlah tagihan, total, pengimpor, jumlah yang sudah lunas & dibatalkan. Koreksi per tagihan lewat halaman Tagihan (Batalkan tagihan).
- **Data**: migrasi `2026_12_19_300025_create_fn_invoice_imports` — tabel `fn_invoice_imports` dan kolom `fn_invoices.import_id` (hanya untuk tunggakan awal, dijaga CHECK). File sementara di folder impor yang sama dengan FN-8a (disapu `finance:prune-imports`).
- **Kode**: `Application/Invoice/Import/{OpeningImportColumns, OpeningImportReader, OpeningImportTemplate, OpeningImportLine, OpeningImporter, OpeningImportHistory, PendingOpeningImport}`, `Http/Controllers/OpeningImportController` (route `finance.opening-import.{index,template,upload,save,cancel}`), halaman `pages/finance/opening-import.tsx`. `ManageOpeningInvoices` kini punya `insert()`, `yearFor()`, `earliestBilledOn()` yang dipakai bersama.
- **Uji**: `tests/Feature/Finance/OpeningImportTest.php` (awalan `fta`, 3 test).

### 23.7 Keputusan

| ID       | Topik                      | Keputusan                                                                                                                   |
| -------- | -------------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| OD-FN-16 | Jenis biaya tunggakan awal | **DIPUTUSKAN** — memakai jenis biaya yang ada (SPP, Seragam, …), bukan satu jenis khusus [OWNER, 2026-12-19]                |
| OD-FN-17 | Rincian                    | **DIPUTUSKAN** — bebas: per bulan atau total per jenis biaya; keterangan menjelaskan isinya [OWNER, 2026-12-19]             |
| OD-FN-18 | Perlakuan pembukuan        | **DIPUTUSKAN** — tanggal tagihan sebelum tanggal mulai pembukuan → saldo awal piutang, bukan pendapatan [OWNER, 2026-12-19] |
| OD-FN-19 | Urutan                     | **DIPUTUSKAN** — FN-9a (input per siswa) dulu, lalu FN-9b (impor massal) [OWNER, 2026-12-19]                                |

## 24. FN-7 Perbaikan potongan & batal tagihan massal [OWNER 2026-12-20: OD-FN-20 s.d. 23 disetujui; rincian teknis ASUMSI]

Asal: pertanyaan owner 2026-12-18 — (1) potongan/beasiswa hanya berlaku untuk tagihan yang dibuat **sesudahnya** (§13); (2) kasus "tagihan bulanan sudah berjalan 6 bulan, di bulan ke-7 siswa dapat beasiswa"; (3) batal tagihan masih satu per satu.

### 24.1 Keadaan sekarang

- Potongan per siswa × jenis biaya × tahun ajaran, **berlaku untuk seluruh tahun** dan hanya disalin saat tagihan **dibuat**. Tagihan yang sudah ada tidak berubah.
- Kasus bulan ke-7 hari ini: bendahara mengatur potongan, lalu **membatalkan satu per satu** tagihan bulan ke-7 s.d. akhir tahun yang sudah terlanjur dibuat, lalu _Buat tagihan bulanan_ lagi. Kalau potongan diatur tanpa membatalkan, tagihan yang sudah ada tetap bernominal penuh; kalau tagihan bulan ke-1 s.d. 6 belum dibuat, potongan ikut terpasang ke bulan-bulan itu padahal beasiswa baru mulai bulan ke-7.

### 24.2 FN-7a — Bulan mulai berlaku & terapkan ke tagihan yang sudah dibuat

- **Bulan mulai berlaku** (khusus jenis biaya **bulanan**): isian baru di form potongan, bawaan = awal tahun ajaran (sama dengan sekarang). _Buat tagihan bulanan_ hanya memasang potongan pada bulan **sejak** bulan itu; bulan sebelumnya bertarif penuh. Jenis sekali bayar tidak punya bulan mulai.
- **Terapkan ke tagihan yang sudah dibuat**: saat menyimpan, mengubah, atau menghapus potongan, bendahara bisa mencentang _Terapkan juga ke tagihan yang sudah dibuat_. Pratinjau dulu (berapa tagihan berubah, nominal lama → baru, yang dilewati beserta alasannya), lalu simpan dalam satu transaksi.
    - Tagihan yang disentuh: tagihan **belum batal** milik siswa itu untuk jenis biaya & tahun ajaran itu, **bulan sejak bulan mulai berlaku** (bulanan) atau tagihan sekali bayarnya; **bukan** tunggakan awal (§23).
    - Nominal baru dihitung ulang dari **tarif yang tersimpan di tagihan itu** (bukan tarif terbaru) dengan aturan §14: persen dibulatkan ke bawah, nominal maks. sebesar tarif. Hapus potongan = kembali ke tarif penuh.
    - Tagihan yang **sudah ada pembayarannya**: tetap disesuaikan bila nominal baru **tidak kurang** dari yang sudah dibayar; bila sama → **Lunas**. Bila nominal baru **lebih kecil** dari yang sudah dibayar → **dilewati** dan disebut di pratinjau (tidak ada pengembalian uang otomatis, OD-FN-06).
    - Tagihan Rp 0 sesudah dihitung ulang → **Lunas**. Tagihan Lunas yang potongannya dihapus kembali **Belum lunas** dengan sisa baru.
    - Bulan yang sudah **tutup buku** (PRD-007 PB-4) → dilewati.
    - Pembukuan: jurnal tagihan yang berubah ikut diperbarui otomatis (nomor jurnal tetap, PRD-007 §15).
- Kasus bulan ke-7 menjadi: atur potongan, bulan mulai berlaku = bulan ke-7, centang _Terapkan_ → tagihan bulan ke-7 s.d. akhir tahun langsung terpotong; bulan ke-1 s.d. 6 tidak berubah. Tanpa membatalkan dan membuat ulang tagihan.
- Audit: `finance.discount_set|removed` mencatat bulan mulai berlaku; baru `finance.discount_applied` (jumlah tagihan disesuaikan & dilewati, selisih total).

### 24.3 FN-7b — Batal tagihan massal

- Halaman **Tagihan**: kotak centang per tagihan yang **bisa dibatalkan** (belum batal, belum ada pembayaran, bukan periode tutup buku) dan _Pilih semua di halaman ini_; tombol **Batalkan terpilih (N)** → satu alasan untuk semuanya → konfirmasi → simpan.
- Maks. 50 tagihan per kali (satu halaman daftar). Tagihan yang berubah sejak halaman dibuka (mis. baru dibayar di Kasir) dilewati dan disebut jumlahnya; sisanya tetap dibatalkan.
- Hak akses sama dengan batal satuan (`finance.invoices.manage` di lembaga itu). Audit `finance.invoice_voided` per tagihan (seperti sekarang).

### 24.4 Yang dibangun di FN-7a (2026-12-20, SELESAI `a065db4`)

- **Form potongan** (Keuangan → Potongan siswa): pilihan **Mulai berlaku** (bulan-bulan tahun ajaran; bulan pertama = seluruh tahun, disimpan kosong) untuk jenis bulanan, dan centang **Terapkan juga ke tagihan yang sudah dibuat** dengan **pratinjau langsung** (jumlah tagihan berubah, nominal lama → baru, selisih, yang dilewati beserta alasannya). Daftar potongan menampilkan "mulai <bulan>".
- **Hapus potongan** kini lewat pop-up dengan centang **Kembalikan juga tagihan yang sudah dibuat ke tarif penuh** (sejak bulan mulai berlaku potongan itu) dan pratinjau yang sama.
- _Buat tagihan bulanan_ memasang potongan hanya pada bulan sejak bulan mulai berlaku.
- Dilewati saat menerapkan: nominal baru lebih kecil dari yang sudah dibayar, bulan tutup buku, dan tagihan yang sedang dalam **pembayaran online berstatus menunggu** (_tambahan_ [ASUMSI]: mencegah nominal berubah di tengah pembayaran Midtrans). Tagihan yang nominalnya tidak berubah tidak disentuh.
- **Data**: migrasi `2026_12_20_300026_add_starts_on_to_fn_discounts` (`fn_discounts.starts_on`, CHECK tanggal 1). Tanpa izin baru.
- **Kode**: `Application/Discount/DiscountApplier` (rencana & penerapan), `ManageDiscounts::set/remove` menerima bulan mulai & "terapkan", `previewSet/previewRemove`; `InvoicePricing::price(..., $period)` & `discounted()`; route `finance.discounts.preview` (`GET /keuangan/potongan/pratinjau`, JSON). Audit `finance.discount_applied` (jenis biaya, tahun ajaran, disesuaikan, dilewati, selisih); `finance.discount_set` mencatat bulan mulai.
- **Uji**: `tests/Feature/Finance/DiscountApplyTest.php` (awalan `fpd`, 3 test).

### 24.6 Yang dibangun di FN-7b (2026-12-20, SELESAI `bfe6e76`)

- **Halaman Tagihan**: kotak centang pada tagihan yang **bisa dibatalkan** (belum batal, belum ada pembayaran, bukan bulan tutup buku), baris _Pilih semua di halaman ini_, dan tombol **Batalkan terpilih (N)** → satu alasan → simpan. Pilihan kosong lagi saat pindah halaman atau saringan. Tombol _Batalkan_ satuan tetap ada.
- Maks. 50 tagihan sekali jalan (= satu halaman daftar). Tagihan yang sudah berubah sejak halaman dibuka (sudah batal, sudah ada pembayaran, tutup buku, atau bukan milik lembaga yang dipilih) dilewati dan disebut jumlahnya; bila tidak ada satu pun yang bisa dibatalkan, muncul pesan dan tidak ada yang berubah.
- **Kode**: `ManageInvoices::voidMany()` (aturan sama dengan batal satuan; baris dikunci dalam satu transaksi), daftar tagihan memberi tanda `voidable` per baris; route `finance.invoices.void-many` (`POST /keuangan/tagihan/batalkan-massal`). Hak akses `finance.invoices.manage` di lembaga itu. Audit `finance.invoice_voided` per tagihan. Tanpa migrasi & tanpa izin baru.
- **Uji**: `tests/Feature/Finance/InvoiceVoidManyTest.php` (awalan `fvm`, 2 test).

### 24.5 Keputusan

| ID       | Topik                                                    | Keputusan                                                                                                                                |
| -------- | -------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| OD-FN-20 | Bulan mulai berlaku potongan                             | **DIPUTUSKAN** — ya, untuk jenis bulanan; bawaan awal tahun ajaran [OWNER, 2026-12-20]                                                   |
| OD-FN-21 | Tagihan yang sudah dibayar sebagian saat potongan diubah | **DIPUTUSKAN** — disesuaikan bila nominal baru ≥ yang sudah dibayar; lebih kecil → dilewati, tanpa pengembalian uang [OWNER, 2026-12-20] |
| OD-FN-22 | Cakupan batal massal                                     | **DIPUTUSKAN** — per halaman daftar, maks. 50 tagihan sekali jalan [OWNER, 2026-12-20]                                                   |
| OD-FN-23 | Urutan                                                   | **DIPUTUSKAN** — FN-7a dulu, lalu FN-7b [OWNER, 2026-12-20]                                                                              |

## 25. FN-10 Tagihan pesantren terpusat [OWNER 2026-12-21: OD-FN-24 s.d. 27 diputuskan; rincian disetujui owner 2026-12-21] — SELESAI (`656162a`, `7f5ce39`, `3d0aee5`, `77d86e1`)

Asal: kebutuhan Yayasan Asshiddiqiyah 3 Karawang (diskusi owner 2026-12-20 s.d. 21). Keuangan santri terpusat di pesantren per cabang: **satu tagihan per santri** (tidak dipecah sekolah & asrama), tetapi pimpinan bisa melihatnya menurut **sekolah/kelas** maupun **asrama/kamar**, dan tarif bergantung pada **angkatan** santri.

### 25.1 Keputusan owner

| ID       | Topik                                     | Keputusan                                                                                                                                                                                                                                                                                                                                                                                                               |
| -------- | ----------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-FN-24 | Tempat tagihan santri                     | **DIPUTUSKAN** — di **lembaga Kepesantrenan** per cabang (LEMBAGA · Pesantren · PONPES, mis. `KPS-3`); kuitansi, tarif & kas **per cabang**; **satu bendahara** untuk putra & putri. Putra/putri dibedakan lewat asrama/gedung, bukan node lembaga [OWNER, 2026-12-21]                                                                                                                                                  |
| OD-FN-25 | Sekolah/kelas & asrama/kamar pada tagihan | **DIPUTUSKAN** — **direkam saat tagihan terbit**, sehingga laporan bulan lalu tidak berubah walau santri pindah kelas/kamar [OWNER, 2026-12-21]                                                                                                                                                                                                                                                                         |
| OD-FN-26 | Siapa melihat                             | **DIPUTUSKAN** — kepala lembaga, koordinator, kepala asrama, dan pengurus asrama **melihat** tagihan santrinya (tanpa mengubah) [OWNER, 2026-12-21]                                                                                                                                                                                                                                                                     |
| OD-FN-27 | Tarif per angkatan                        | **DIPUTUSKAN** — angkatan = tahun ajaran **paling akhir** di antara masuk Kepesantrenan dan masuk **sekolah formal yang sedang/terakhir dijalani**; tarif angkatan **dikunci** sampai angkatannya berganti (mis. lulus MTs lalu masuk MA → angkatan MA). Santri yang sudah lulus tetapi belum terdaftar di sekolah baru tetap memakai sekolah terakhir. Pengecualian per santri boleh diubah manual [OWNER, 2026-12-21] |

### 25.2 Susunan lembaga (contoh Asshiddiqiyah 3 Karawang)

```text
Yayasan
├── PONPES-3  Pondok Pesantren Asshiddiqiyah 3   (UNIT — wadah cabang, pemilik asrama Putra 3 & Putri 3)
│   ├── KPS-3   Kepesantrenan Asshiddiqiyah 3     (LEMBAGA · Pesantren · PONPES) ← pendaftaran santri, tarif, tagihan, kuitansi
│   ├── MI-3 · MTS-KRW · MA-KRW                   (LEMBAGA · Formal) ← data akademik
│   └── MDA-3                                     (LEMBAGA · Nonformal)
├── PONPES-4  (… KPS-4, SMP-MAARIF, SMK-KRW, STAI, MDA-4)
└── PONPES-5  (… KPS-5, MI-5, SMP-5, SMK-5)
```

- Setiap santri didaftarkan di `KPS-x` **dan** di sekolahnya (PRD-002: satu orang boleh punya banyak pendaftaran). Asrama milik `PONPES-x`, sehingga santri yang terdaftar di lembaga mana pun di cabang itu sah menghuni (PRD-011).
- Tagihan di `KPS-x` **tidak** ikut batal saat santri lulus/keluar sekolah formal; batal otomatis hanya saat pendaftaran Kepesantrenan ditutup (§15).
- Semua ini sudah bisa dijalankan **tanpa** FN-10 (tagihan Syahriah di `KPS-x` dengan satu tarif). FN-10 menambah tarif angkatan, saringan, dan hak lihat.

### 25.3 FN-10a — Tarif per angkatan

- **Tarif angkatan** (`fn_fee_cohort_rates`): jenis biaya × lembaga × **angkatan** (tahun ajaran kalender lembaga itu) → nominal (aturan nominal sama dengan tarif biasa, §12). Tidak terikat tahun ajaran tagihan: tarif angkatan 2023/2024 dipakai di tagihan 2023/2024, 2024/2025, dst.
- **Urutan tarif** saat membuat tagihan: bila jenis biaya itu **punya tarif angkatan di lembaga ini**, dipakai tarif angkatan santri; santri yang angkatannya **belum punya tarif** dilewati dan disebut namanya di pratinjau [ASUMSI — tidak jatuh ke tarif biasa, agar tidak salah tagih diam-diam]. Bila jenis biaya tidak punya tarif angkatan, aturan lama (tingkat → semua tingkat) tetap berlaku.
- **Angkatan santri** dihitung saat tagihan dibuat (OD-FN-27): tahun ajaran (kalender lembaga penagih) yang memuat tanggal paling akhir di antara (a) tanggal masuk pendaftaran di lembaga penagih dan (b) tanggal masuk pendaftaran **sekolah formal** (lembaga berkategori FORMAL) yang sedang berjalan; bila tidak ada yang berjalan, pendaftaran formal yang terakhir ditutup; bila beberapa berjalan, yang tanggal masuknya paling akhir. Santri tanpa sekolah formal → (a) saja. Dibaca lewat kontrak Academic baru (Finance tetap tidak membaca tabel Akademik).
- **Angkatan manual**: petugas (`finance.invoices.manage`) bisa menetapkan angkatan tarif satu santri di lembaga penagih (dengan alasan wajib), mengalahkan hitungan otomatis; bisa dihapus kembali. Audit `finance.cohort_override_set|removed` (tanpa isi alasan).
- **Tagihan menyimpan angkatan yang dipakai** (kolom baru), tampil di daftar Tagihan & Kasir sebagai "angkatan 2023/2024". Perubahan angkatan sesudahnya tidak mengubah tagihan yang sudah terbit (sama dengan tarif, §4).
- Potongan/beasiswa (§13, FN-7) tetap berlaku di atas tarif angkatan.
- **Halaman**: Pengaturan keuangan → tarif: bagian **Tarif per angkatan** per jenis biaya (tambah/ubah/hapus angkatan); detail santri di Kasir menampilkan angkatan tarifnya beserta asalnya (otomatis/manual).

### 25.4 FN-10b — Sekolah/kelas & asrama/kamar pada tagihan + saringan

- Saat tagihan dibuat (bulanan, sekali bayar, tunggakan awal), dicatat **lingkup** santri pada tanggal acuan tagihan (`fn_invoice_scopes`, boleh lebih dari satu baris per tagihan):
    - **Sekolah**: setiap pendaftaran berjalan santri di lembaga lain dalam yayasan (formal & nonformal, mis. MTs dan Diniyah) beserta **kelasnya** pada tahun ajaran itu;
    - **Asrama**: penempatan santri (asrama, gedung, kamar) — dibaca lewat kontrak Dormitory.
- **Tanggal acuan** [OWNER 2026-12-22]: tagihan bulanan = tanggal 1 bulan itu, atau **tanggal santri diterima** (tanggal masuk pendaftaran di lembaga penagih) bila masuk di tengah bulan; sekali bayar = tanggal acuan FN-2b (tanggal dibuat, dipotong ke tahun ajaran); tunggakan awal = tanggal tagihan.
- Tagihan yang sudah ada sebelum FN-10b diisi sekali lewat perintah `finance:record-invoice-scopes` memakai tanggal acuan yang sama, sehingga hasilnya mengikuti **riwayat** pendaftaran, kelas, dan penempatan asrama yang tercatat (_penyesuaian_: bukan data hari ini).
- **Saringan baru** di **Tagihan** dan **Tunggakan** (termasuk unduhan .xlsx): **Sekolah → Kelas** dan **Asrama → Gedung → Kamar**. Satu tagihan bisa muncul di saringan sekolah maupun asrama; jumlah per sekolah + per asrama **tidak** dijumlahkan menjadi total yayasan.
- Rekap penerimaan per sekolah/asrama **belum termasuk** [ASUMSI, bisa menyusul].

### 25.5 FN-10c — Hak lihat tagihan santri

- Izin baru **`finance.student_billing.view`** ("Lihat tagihan santri lembaga/asrama saya"), dipasang ke role **Kepala Lembaga**, **Koordinator**, **Kepala Asrama**, **Pengurus Asrama**. Hanya melihat **Tagihan** dan **Tunggakan** (+ unduhan); tidak melihat Kasir, kuitansi, Rekap penerimaan, kas, maupun pembukuan.
- Yang terlihat: tagihan (di lembaga penagih mana pun dalam yayasan) yang **lingkupnya** (§25.4) memuat lembaga atau asrama di dalam cakupan penugasan pengguna. Contoh: Kepala MTs melihat tagihan Syahriah santri MTs (tersimpan di `KPS-3`); pengurus Asrama Putri 3 melihat tagihan santri yang tercatat di asramanya. Koordinator MDA melihat santri semua MDA.
- Data yang tampil sama dengan daftar Tagihan saat ini (nama, NIS, kelas/kamar, keterangan, nominal, dibayar, sisa, jatuh tempo); tanpa data pribadi tambahan.
- Hak lihat lama (`finance.billing.view` per lembaga penagih) tidak berubah. Wajib `php artisan educore:sync-access` saat deploy.

### 25.6 Urutan & catatan

- Urutan usulan: **FN-10a** (dibutuhkan sebelum menagih Syahriah berangkatan) → **FN-10b** → **FN-10c** (bergantung pada lingkup FN-10b).
- Di luar FN-10: modul **mutasi & data alumni** lingkup yayasan (rencana owner) — angkatan & lingkup tagihan cukup membaca pendaftaran yang ada, sehingga tidak bergantung pada modul itu.

### 25.7 Yang dibangun di FN-10a (2026-12-22, SELESAI `656162a`)

- **Data** (migrasi `2026_12_21_300027_create_fn_cohort_rates`): `fn_fee_cohort_rates` (jenis biaya × lembaga × angkatan, nominal Rp 1 – 100 juta), `fn_cohort_overrides` (satu per pendaftaran: angkatan + alasan), kolom `fn_invoices.cohort`. **Angkatan disimpan sebagai angka tahun awal** (2023 = "2023/2024"), sehingga angkatan lama tidak perlu ada di kalender akademik; di luar kalender, batas awal tahun ajaran (bulan-tanggal) diambil dari tahun ajaran terbaru lembaga [penyesuaian dari §25.3 "tahun ajaran kalender"].
- **Pengaturan keuangan → Tarif**: di setiap jenis biaya ada kotak **Tarif per angkatan** (tambah lewat pop-up: angkatan + nominal; ubah nominal; hapus). Tampil untuk lembaga terpilih di tahun ajaran mana pun. Pilihan angkatan: tahun ajaran berikutnya s.d. 15 tahun ke belakang. Audit `finance.fee_cohort_rate_set|removed`.
- **Membuat tagihan** (bulanan & sekali bayar): jenis biaya yang punya tarif angkatan di lembaga itu memakai tarif angkatan santri; santri yang angkatannya belum bertarif dilewati dan disebut di pratinjau ("angkatan 2025/2026 belum bertarif"). Tarif biasa tidak dipakai lagi untuk jenis itu di lembaga itu; menghapus tarif angkatan terakhir mengembalikan tarif biasa. Tagihan menyimpan angkatannya.
- **Angkatan otomatis** dihitung sesuai OD-FN-27 lewat kontrak Academic baru `EnrolledStudents::formalEntryDates` (sekolah formal berjalan dengan tanggal masuk terakhir; bila tidak ada, yang terakhir ditutup) dan `EnrolledStudents::enrollmentEntries`.
- **Kasir**: bila lembaga punya tarif angkatan, kepala panel santri menampilkan **Angkatan tarif** + tanda Otomatis/Manual. Pengelola tagihan (`finance.invoices.manage`) bisa **Ubah angkatan** (pop-up: angkatan + alasan wajib) dan **Kembalikan ke otomatis**; route `finance.cohort-overrides.store|destroy` (`/keuangan/angkatan-tarif`). Alasan hanya tampil bagi pengelola dan tidak dicatat di audit (`finance.cohort_override_set|removed`). Tagihan yang sudah terbit tidak berubah.
- Tanda **Angkatan 2023/2024** di daftar Tagihan dan daftar tagihan Kasir.
- **Uji**: `tests/Feature/Finance/CohortRatesTest.php` (awalan `fca`, 2 test: lima pola santri — reguler, pindahan, lanjut sekolah baru, hanya nonformal, manual; pengaturan, isian, hak akses).

### 25.8 Yang dibangun di FN-10b-1 (2026-12-22, SELESAI `7f5ce39`)

- **Data** (migrasi `2026_12_22_300028_create_fn_invoice_scopes`): `fn_invoice_scopes` — nol atau lebih baris per tagihan, jenis **SEKOLAH** (lembaga + kelas) atau **ASRAMA** (pemilik, asrama, gedung, kamar). Id **dan nama saat itu** disalin, sehingga mengganti nama kelas/kamar atau pindah sesudahnya tidak mengubah tagihan lama, dan Finance tidak perlu membaca tabel Akademik/Asrama. Kolom `fn_invoices.scopes_recorded_at` menandai tagihan yang sudah direkam.
- **Direkam otomatis** saat tagihan bulanan, sekali bayar, tunggakan awal (satuan & impor) terbit, dalam transaksi yang sama, memakai tanggal acuan §25.4.
    - Sekolah = setiap pendaftaran santri yang berjalan pada tanggal acuan di **lembaga lain** dalam yayasan (formal & nonformal; lembaga penagih tidak dihitung). Kelas = keanggotaan kelas yang berlaku pada tanggal itu; bila belum ada, kelas terbaru di tahun ajaran yang memuat tanggal itu; bila tidak ada, "tanpa kelas".
    - Asrama = penempatan Penghuni (Aktif/Selesai) yang berlaku pada tanggal itu di asrama mana pun milik yayasan (masuk ≤ tanggal < keluar, sama dengan FN-6).
- **Kontrak baru**: `Academic\Contracts\EnrolledStudents::schoolsOn`, `Dormitory\Contracts\DormitoryResidents::placementsOn`.
- **Tagihan lama**: `php artisan finance:record-invoice-scopes` (sekali sesudah migrasi; aman diulang).
- **Tampilan**: daftar Tagihan menampilkan baris "Sekolah: MTS-KRW · 8A · Asrama: Asrama Putra 3 · Gedung A · Kamar 12" di setiap tagihan. Saringan & unduhan di **FN-10b-2** (§25.9).
- Tanpa izin baru, tanpa audit tambahan.
- **Uji**: `tests/Feature/Finance/InvoiceScopesTest.php` (awalan `fis`, 2 test: bulanan dengan santri pindah kelas & diterima tengah bulan, sekali bayar, tunggakan awal, nama yang diganti sesudahnya, tampilan; perintah isi tagihan lama + aman diulang).

### 25.9 Yang dibangun di FN-10b-2 (2026-12-22, SELESAI `3d0aee5`)

- **Saringan baru** di **Tagihan** dan **Tunggakan**: **Sekolah** → **Kelas di sekolah** dan **Asrama** → **Gedung** → **Kamar**. Tingkat bawah baru muncul setelah induknya dipilih. Sekolah dan asrama boleh dipakai bersamaan (keduanya harus cocok). Kotak saringan tidak tampil bila tagihan belum punya lingkup.
- **Pilihan** diambil dari lingkup tagihan yang sedang dilihat: di Tagihan dari semua tagihan lembaga × tahun ajaran itu; di Tunggakan dari tagihan lembaga yang menunggak. Sekolah ditampilkan sebagai "KODE — Nama"; santri yang tercatat di sekolah tanpa kelas punya pilihan **Tanpa kelas**.
- Isian URL: `sekolah`, `kelas_sekolah`, `asrama`, `gedung`, `kamar` (nama `kelas` di Tunggakan tetap untuk kelas berjalan di lembaga penagih). Nilai yang tidak ada di pilihan diabaikan; ganti lembaga atau tahun ajaran mengosongkan saringan lingkup.
- **Unduhan Tunggakan .xlsx** mengikuti saringan; judul lembar memuat saringannya, mis. "Tunggakan Kepesantrenan 3 per 2026-12-22 — sekolah MTS-KRW — MTs … kelas 8A, asrama Asrama Putra 3 · Gedung A".
- Ringkasan per lembaga di Tunggakan, Kasir, dan Rekap penerimaan **tidak** berubah.
- **Kode**: `Application/Invoice/ScopeFilter` (pilihan, saringan, teks judul), `InvoiceList::scopeOptions`, `Arrears::scopeOptions` + parameter saringan di `forOrganization`, komponen `components/finance/scope-filters.tsx`. Tanpa migrasi, tanpa izin baru.
- **Uji**: `InvoiceScopesTest` test ke-3 (pilihan, saringan bertingkat, sekolah + asrama sekaligus, nilai asing diabaikan, Tunggakan, unduhan).

### 25.10 Yang dibangun di FN-10c (2026-12-22, SELESAI `77d86e1`)

- **Izin baru** `finance.student_billing.view` ("Lihat tagihan santri lembaga/asrama saya"): Kepala Lembaga, Koordinator, Kepala Asrama, Pengurus Asrama (+ Admin Yayasan, Admin Keuangan). Izin untuk role Asrama dipasang sesudah semua modul terdaftar (role itu milik modul Asrama yang didaftarkan sesudah Finance; Finance tetap tidak bergantung pada Asrama). Wajib `php artisan educore:sync-access` saat deploy.
- **Yang terlihat**: di lembaga penagih tempat pengguna **tidak** memegang `finance.billing.view`, hanya tagihan yang punya lingkup (§25.4) di lembaga dalam cakupan izin baru — sekolah (lingkup SEKOLAH) atau **lembaga pemilik asrama** (lingkup ASRAMA). Lembaga penagih itu muncul di pilihan lembaga Tagihan & Tunggakan hanya bila punya tagihan semacam itu. Di lembaga yang ia pegang `finance.billing.view`, semuanya tetap seperti sebelumnya.
    - Contoh: Kepala MTs → tagihan santri MTs di `KPS-3`; Koordinator MDA (jenjang MDA) → tagihan santri semua MDA; Pengurus Asrama (penugasan di `PONPES-3`) → tagihan santri asrama milik `PONPES-3`.
    - [ASUMSI] Karena cakupan penugasan mengikuti pohon lembaga, Kepala/Pengurus Asrama yang ditugaskan di `PONPES-3` juga melihat tagihan santri yang tercatat di sekolah di bawah `PONPES-3` (mis. MTs), termasuk yang tidak tinggal di asrama. Bila perlu dibatasi ke asrama saja, butuh izin terpisah (menyusul bila diminta).
- **Halaman**: Tagihan & Tunggakan (+ unduhan .xlsx) menampilkan catatan "Anda melihat tagihan santri … dalam cakupan Anda saja (hanya baca)"; pilihan saringan Sekolah/Asrama hanya dari lingkup yang boleh dilihat; ringkasan per lembaga di Tunggakan ikut dibatasi; tombol **Buka di kasir**, buat/batal tagihan, dan impor tidak tampil. Kasir, kuitansi, Rekap penerimaan, kas, pembukuan tetap memakai izin lama (403/404). Menu samping menampilkan **Tagihan** & **Tunggakan** bagi pemegang izin baru saja.
- Kartu Beranda "Tunggakan siswa" belum ikut izin baru [ASUMSI, bisa menyusul].
- **Kode**: `Application/Invoice/StudentBillingAccess` (lembaga & batas lihat), `ScopeFilter::within`, `FinanceAccess::STUDENT_BILLING_VIEW` + `grantDormitoryRoles()`. Tanpa migrasi.
- **Uji**: `InvoiceScopesTest` test ke-4 (Koordinator MDA, Kepala SMK tanpa santri di tagihan, Pengurus Asrama, anggota tanpa izin; Kasir/rekap/membuat tagihan ditolak; unduhan dibatasi). `AccessCatalogTest` & `TreeAuthorizationTest` disesuaikan (+1 permission).

## 26. FN-11 Tarif angkatan per sekolah [OWNER 2026-12-26: OD-FN-28 & OD-FN-29 diputuskan; rincian disetujui owner 2026-12-26] — SELESAI (`3adc07b`)

Asal: backlog keuangan Asshiddiqiyah (2026-12-26). Biaya santri berbeda per **angkatan** dan per **sekolah**; sebagian nominal sama, sebagian berbeda. Tarif angkatan FN-10a (§25.3) hanya jenis biaya × lembaga penagih × angkatan, sehingga santri MTs dan MA angkatan yang sama di `KPS-3` pasti bertarif sama.

### 26.1 Keputusan owner

| ID       | Topik                                | Keputusan                                                                                                                                                                                                                         |
| -------- | ------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-FN-28 | Sekolah santri untuk mencari tarif   | **DIPUTUSKAN** — sekolah formal yang **dipakai menghitung angkatan** (OD-FN-27): yang sedang dijalani; bila beberapa, yang tanggal masuknya paling akhir; bila tidak ada yang berjalan, yang terakhir ditutup [OWNER, 2026-12-26] |
| OD-FN-29 | Sekolah itu belum punya tarif khusus | **DIPUTUSKAN** — jatuh ke tarif angkatan **semua sekolah**; bila itu juga kosong → santri dilewati dan disebut di pratinjau [OWNER, 2026-12-26]                                                                                   |

### 26.2 Data [ASUMSI]

- `fn_fee_cohort_rates` mendapat kolom **`school_organization_id`** (opsional; kosong = **semua sekolah**). Unik per jenis biaya × lembaga penagih × angkatan × sekolah (kosong dihitung satu nilai). Sekolah = lembaga **berkategori FORMAL** yang aktif di yayasan yang sama.
- `fn_invoices` mendapat kolom **`cohort_school_organization_id`**: sekolah santri yang dipakai saat tagihan terbit (kosong bila santri tanpa sekolah formal). Seperti angkatan (§25.3), perubahan sesudahnya tidak mengubah tagihan yang sudah terbit.
- Tarif angkatan yang sudah ada otomatis menjadi tarif **semua sekolah**; tagihan lama tidak diisi ulang.

### 26.3 Urutan tarif saat membuat tagihan

Hanya untuk jenis biaya yang punya tarif angkatan di lembaga penagih (aturan lain §25.3 tetap):

1. Tarif **sekolah santri + angkatan santri**;
2. bila tidak ada → tarif **angkatan semua sekolah** (OD-FN-29);
3. bila tidak ada → santri **dilewati**, disebut di pratinjau, mis. "angkatan 2025/2026 · MTS-KRW belum bertarif".

- Santri **tanpa sekolah formal** (mis. hanya mondok / hanya MDA) langsung ke langkah 2.
- **Angkatan manual** (§25.3) hanya mengganti angkatannya; **sekolah tetap dihitung otomatis** [ASUMSI]. Pengecualian sekolah per santri belum disediakan (bisa menyusul bila dibutuhkan).
- Potongan (§13, FN-7) tetap berlaku di atas tarif terpilih.
- Kontrak Academic `EnrolledStudents::formalEntryDates` diperluas (atau ditambah method baru) agar mengembalikan **sekolahnya** juga, bukan hanya tanggal masuk; Finance tetap tidak membaca tabel Akademik.

### 26.4 Tampilan [ASUMSI]

- **Pengaturan keuangan → Tarif → Tarif per angkatan**: pop-up tambah/ubah mendapat pilihan **Sekolah** (bawaan "Semua sekolah"; daftar lembaga formal aktif, "KODE — Nama"). Daftar dikelompokkan per angkatan: baris "Semua sekolah" lalu baris per sekolah.
- **Pratinjau buat tagihan**: alasan lewat menyebut angkatan dan sekolah.
- **Kasir**: kepala panel santri menampilkan **Angkatan tarif 2025/2026 · MTS-KRW** (+ tanda Otomatis/Manual seperti sekarang).
- **Daftar Tagihan & Kasir**: tanda angkatan menjadi "Angkatan 2025/2026 · MTS-KRW" bila tagihannya bersekolah.
- Hak akses sama dengan tarif angkatan sekarang. Audit `finance.fee_cohort_rate_set|removed` ikut mencatat sekolah.

### 26.5 Skenario uji wajib FN-11

| No.    | Skenario                                                                                                     | Hasil                                                    |
| ------ | ------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------- |
| FN11-1 | Syahriah KPS-3 angkatan 2025: semua sekolah Rp500.000, MA Rp600.000; santri MTs & MA angkatan 2025           | MTs Rp500.000, MA Rp600.000; tagihan mencatat sekolahnya |
| FN11-2 | Santri MA angkatan 2026, hanya ada tarif MTs 2026                                                            | Dilewati, pratinjau "angkatan 2026/2027 · MA-KRW"        |
| FN11-3 | Santri hanya mondok (tanpa sekolah formal) angkatan 2025                                                     | Tarif semua sekolah                                      |
| FN11-4 | Santri lulus MTs, belum terdaftar di MA                                                                      | Tetap sekolah MTs (sekolah terakhir)                     |
| FN11-5 | Angkatan manual 2024 untuk santri MA; ada tarif MA 2024                                                      | Tarif MA 2024, tanda Manual                              |
| FN11-6 | Tarif sekolah dua kali untuk jenis × angkatan × sekolah yang sama; sekolah nonformal/lembaga di luar yayasan | Ditolak                                                  |
| FN11-7 | Tarif angkatan lama (sebelum FN-11)                                                                          | Menjadi tarif semua sekolah, tagihan lama tidak berubah  |

### 26.6 Yang dibangun di FN-11 (2026-12-26)

- **Data** (migrasi `2026_12_26_300031_add_school_to_fn_cohort_rates`): `fn_fee_cohort_rates.school_organization_id` (FK lembaga per yayasan; unik jenis × lembaga × angkatan × sekolah dengan `NULLS NOT DISTINCT`, sehingga "semua sekolah" hanya satu), `fn_invoices.cohort_school_organization_id` (CHECK: hanya bila tagihan berangkatan). Tarif lama otomatis menjadi semua sekolah; tagihan lama tidak diisi ulang.
- **Kontrak Academic** `EnrolledStudents::formalEntryDates` diganti `formalSchools` (sekolah + tanggal masuk, aturan pemilihan sama).
- `CohortResolver` menambah sekolah (id & kode) ke `CohortOfStudent`, juga untuk angkatan manual; `InvoicePricing::price(..., $school)` mencari tarif sekolah lalu semua sekolah; tagihan bulanan & sekali bayar menyimpan sekolahnya; pesan lewat "angkatan 2026/2027 · U3-SMP belum bertarif".
- **Tampilan**: pop-up Tarif angkatan mendapat pilihan **Sekolah** (bawaan Semua sekolah; lembaga formal aktif); baris tarif "Angkatan 2026/2027 · Semua sekolah / KODE — Nama". Tanda angkatan di Tagihan, Kasir (daftar tagihan & kepala santri) menjadi "2026/2027 · U3-SMK". Di HP, label baris tarif angkatan pindah ke atas isian nominal.
- Audit `finance.fee_cohort_rate_set|removed` mencatat `sekolah` (kode atau "semua"). Tanpa izin baru.
- **Uji**: `CohortRatesTest` test ke-3 (FN11-1, 2, 3, 5, 6; FN11-4 & 7 tercakup test lama & migrasi).

## 27. FN-12 Impor potongan [OWNER 2026-12-26: OD-FN-30 & OD-FN-31 diputuskan; rincian disetujui owner 2026-12-26] — SELESAI (`194bf0c`)

Asal: backlog keuangan Asshiddiqiyah — sekitar **100 santri** penerima keringanan/beasiswa; potongan (§13, §24) hari ini diisi satu per satu.

### 27.1 Keputusan owner

| ID       | Topik                                          | Keputusan                                                                                                                                                                        |
| -------- | ---------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-FN-30 | Terapkan ke tagihan yang sudah terbit          | **DIPUTUSKAN** — **satu centang untuk seluruh impor**, dengan pratinjau jumlah tagihan berubah, selisih, dan yang dilewati; aturan sama dengan FN-7a (§24.2) [OWNER, 2026-12-26] |
| OD-FN-31 | Santri × jenis biaya yang sudah punya potongan | **DIPUTUSKAN** — **Peringatan** (nilai lama → baru, wajib centang konfirmasi), lalu potongannya **diganti** [OWNER, 2026-12-26]                                                  |

### 27.2 Alur [ASUMSI]

- **Halaman** `Keuangan → Potongan siswa` → tombol **Impor potongan** (bagi `finance.invoices.manage` di lembaga itu) → `/keuangan/potongan/impor`. Lembaga di luar cakupan lihat → 404; terlihat tetapi tanpa izin kelola → 403. Tanpa izin baru.
- Sama dengan impor tunggakan awal (§23.6): pilih **lembaga** dan **tahun ajaran** → unduh template (`template-impor-potongan-<kode>-<tahun>.xlsx`, lembar **Potongan** + **Petunjuk** berisi kode jenis biaya aktif beserta bulanan/sekali bayar dan bulan-bulan tahun ajaran) → unggah .xlsx/.csv (maks. 2 MB, 1.000 baris) → **pratinjau Siap / Peringatan / Salah** → simpan semua atau tidak / batal. File sementara disapu `finance:prune-imports`.

### 27.3 Kolom [ASUMSI]

| Kolom                | Aturan                                                                                                                                      |
| -------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| `nis_atau_nisn`\*    | Siswa dengan pendaftaran **aktif** di lembaga itu (aturan cari sama dengan §23.6)                                                           |
| `kode_jenis_biaya`\* | Jenis biaya aktif lembaga itu                                                                                                               |
| `jenis`\*            | `PERSEN` atau `NOMINAL`                                                                                                                     |
| `besar`\*            | PERSEN: bulat 1–100; NOMINAL: Rp 1 s.d. Rp 100.000.000 per tagihan, rupiah bulat (§13)                                                      |
| `mulai_berlaku`      | Hanya jenis **bulanan**: bulan dalam tahun ajaran itu (`2026-09`, `09/2026`, atau tanggal Excel → bulannya); kosong = seluruh tahun (§24.2) |
| `alasan`\*           | 1–100 karakter (§13)                                                                                                                        |

### 27.4 Pemeriksaan per baris [ASUMSI kecuali disebut]

- **Salah**: siswa tidak dikenal / NIS ganda / pendaftaran tidak aktif; kode jenis biaya kosong / tidak dikenal / nonaktif; jenis bukan PERSEN/NOMINAL; besar di luar batas / bukan angka bulat; `mulai_berlaku` diisi untuk jenis sekali bayar, tidak dikenali, atau di luar tahun ajaran; alasan kosong / > 100 karakter; **dua baris di file untuk siswa × jenis biaya yang sama**.
- **Peringatan** (OD-FN-31): siswa × jenis biaya sudah punya potongan di tahun ajaran itu → pratinjau menampilkan nilai lama → baru; potongan lama diganti saat disimpan.
- Hapus potongan **tidak** lewat impor (tetap satuan di halaman Potongan siswa).

### 27.5 Terapkan ke tagihan yang sudah terbit (OD-FN-30) [ASUMSI rincian]

- Satu centang **Terapkan juga ke tagihan yang sudah dibuat** di pratinjau. Bila dicentang, pratinjau menambah ringkasan: jumlah tagihan berubah, selisih total, dan yang dilewati beserta alasannya (nominal baru < sudah dibayar, bulan tutup buku, pembayaran online menunggu) — memakai `DiscountApplier` FN-7a apa adanya.
- Untuk potongan yang **diganti**, tagihan dihitung ulang dari tarif tersimpan dengan potongan baru sejak bulan mulai berlaku baru; bulan sebelum itu **tidak** dikembalikan ke tarif penuh [ASUMSI — sama dengan mengubah potongan satuan hari ini].
- Semua tersimpan dalam satu transaksi; gagal di tengah (mis. periode baru dikunci) → tidak ada yang berubah.

### 27.6 Riwayat & audit [ASUMSI]

- **Riwayat impor** (20 terbaru per lembaga): file, waktu, tahun ajaran, potongan baru / diganti, tagihan disesuaikan, pengimpor.
- Audit satu `finance.discounts_imported` per impor (tahun ajaran, baris, baru, diganti, tagihan disesuaikan & dilewati, selisih). **Alasan tidak dicatat** (§13).

### 27.7 Skenario uji wajib FN-12

| No.    | Skenario                                                                                                   | Hasil                                                                                |
| ------ | ---------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ |
| FN12-1 | Impor 3 baris: 50% Syahriah, Rp100.000 Syahriah mulai 2027-01, 100% Seragam (sekali bayar)                 | 3 potongan tersimpan; mulai berlaku hanya pada yang bulanan                          |
| FN12-2 | Baris NIS tidak dikenal; `mulai_berlaku` pada jenis sekali bayar; persen 120; dua baris siswa × jenis sama | Salah; Simpan tidak aktif                                                            |
| FN12-3 | Siswa sudah punya potongan 25%; file 50%                                                                   | Peringatan 25% → 50%; sesudah konfirmasi jadi 50%                                    |
| FN12-4 | Centang Terapkan; tagihan Jan–Jun sudah terbit, satu sudah dibayar penuh, Jan tutup buku                   | Tagihan sejak bulan mulai disesuaikan; yang dibayar penuh & Jan dilewati dan disebut |
| FN12-5 | Tanpa centang Terapkan                                                                                     | Potongan tersimpan, tagihan terbit tidak berubah                                     |
| FN12-6 | Pengguna lembaga lain; kepala (izin lihat) mengimpor                                                       | 404; 403                                                                             |

### 27.8 Yang dibangun di FN-12 (2026-12-27)

- **Halaman** `Keuangan → Potongan siswa` → tombol **Impor potongan** (bagi `finance.invoices.manage`) → `/keuangan/potongan/impor?lembaga=&tahun=`. Tahun ajaran dipilih di langkah 1 dan terkunci selama ada file yang sedang diperiksa (batalkan impor untuk mengganti).
- **Template** `template-impor-potongan-<kode>-<tahun>.xlsx`: lembar **Potongan** (semua kolom berformat Teks kecuali `besar`, supaya "2027-01" tidak diubah Excel menjadi tanggal) + **Petunjuk** (kolom, aturan, kode jenis biaya aktif beserta sifatnya, daftar bulan tahun ajaran).
- **Pemeriksaan** sesuai §27.4; tambahan: `besar` persen menerima "50" / "50%"; `mulai_berlaku` menerima `2027-01`, `01/2027`, atau sel tanggal; bulan pertama tahun ajaran disimpan sebagai "seluruh tahun" (sama dengan form). Siswa yang sudah keluar → **Salah** (potongan hanya untuk siswa aktif, §13).
- **Pratinjau** menampilkan potongan baru / diganti dan **akibat bila diterapkan** (tagihan berubah, selisih, yang dilewati beserta alasannya, maks. 30 tercantum), memakai `DiscountApplier` FN-7a. Centang **Terapkan juga ke tagihan yang sudah dibuat** di dekat tombol Simpan.
- **Data**: migrasi `2026_12_27_300032_create_fn_discount_imports` (riwayat: lembaga, tahun ajaran, file, baris, baru, diganti, diterapkan?, tagihan disesuaikan/dilewati, pengimpor). Potongan tetap di `fn_discounts`; impor tidak menulis audit `discount_set` per baris, hanya satu `finance.discounts_imported`.
- **Kode**: `Application/Discount/Import/{DiscountImportColumns, DiscountImportReader, DiscountImportLine, DiscountImporter, DiscountImportTemplate, DiscountImportHistory, PendingDiscountImport}`, `ManageDiscounts::importRow()` (+ `write()` bersama form), `Http/Controllers/DiscountImportController` (route `finance.discount-import.{index,template,upload,save,cancel}`), halaman `pages/finance/discount-import.tsx`. Tanpa izin baru.
- **Uji**: `tests/Feature/Finance/DiscountImportTest.php` (awalan `fdi`, 4 test: FN12-1/3/5, FN12-2, FN12-4, FN12-6).

## 28. Urutan sprint keuangan Asshiddiqiyah [ASUMSI]

1. **FN-11** (perlu migrasi; tarif harus benar sebelum tagihan Juli diterbitkan) → **FN-12** (tanpa migrasi kecuali riwayat impor).
2. Sesudah keduanya: isi tarif & impor potongan oleh owner, terbitkan tagihan Juli, periksa, lanjut s.d. Juni, lalu impor pembayaran (backlog §7).

## 29. Jenis biaya khusus peserta usaha mitra (PRD-014 LD-2) [ASUMSI rincian teknis; aturan jurnal disetujui akuntan 2026-12-29]

1. `fn_fee_types.audience` menandai sasaran yang ditentukan modul usaha (saat ini `LAUNDRY`). Selalu bulanan, satu jenis per yayasan per sasaran, dan tidak bisa dipilih di form **Tambah jenis biaya**; dibuat otomatis dari halaman tarif modulnya. Nama dan status aktif tetap diatur di Pengaturan keuangan.
2. Tarifnya hanya bisa dilihat di Pengaturan keuangan. Tarif per tingkat dan per angkatan ditolak.
3. **Buat tagihan bulanan** (§14) hanya menagih peserta minimal satu hari di bulan itu; pratinjau menyebut jumlah tagihan yang dilewati.
4. `fn_invoices.partner_amount` = hak mitra yang disalin saat tagihan terbit, dipakai jurnal (PRD-007 §20). Tidak tampil di tagihan, kuitansi, atau portal orang tua.
5. Tunggakan awal (§23) tidak bisa memakai jenis biaya ini, karena mitranya tidak diketahui.
6. Pembatalan kuitansi, perubahan potongan, atau pembatalan tagihan yang membuka kembali tagihan ditolak bila hak mitranya sudah masuk settlement (PRD-015 §7 butir 7).
7. Pembatalan otomatis: hanya tagihan tanpa pembayaran dan di luar bulan yang sudah tutup buku; tercatat di audit `finance.invoices_voided_on_audience_exit`.
