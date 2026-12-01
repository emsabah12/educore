# PRD-003 — Modul Finance (Keuangan): Tagihan & Pembayaran Siswa

- **Versi:** 0.13 (2026-12-01: UX-4b SELESAI `3d21e58`; UX-4c pintasan keyboard Kasir dibangun, §21.3)
- **Versi sebelumnya:** 0.12 (UX-4b, §21.2), 0.11 (UX-4 kuitansi & Kasir, §21), 0.10 (FN-6, §20), 0.9 (FN-5, §19), 0.8 (FN-4b, §18), 0.7 (FN-4a, §17), 0.6 (FN-3, §16), 0.5 (FN-2b, §15), 0.4 (FN-2a, §14), 0.3 (FN-1b potongan/beasiswa, §13), 0.2 (disetujui owner; FN-1a, §12), 0.1 (draf pertama)
- **Status:** **DISETUJUI (2026-10-28)**; FN-1a SELESAI (`a51468a`); FN-1b SELESAI (`518d374`); FN-2a SELESAI (`e2b07b6`); FN-2b SELESAI (`d4a46cb`); FN-3 SELESAI (`d610d32`); FN-4a SELESAI (`2fdf51f`); FN-4b SELESAI (`fc62e5b`); FN-5 SELESAI (`a167383`) — **tahap awal selesai**; FN-6 SELESAI (`3707717`); lanjutan kas umum & pengeluaran di PRD-004; UX-4a QR cek keaslian (§21) SELESAI (`79c9d47`); UX-4b struk termal SELESAI (`3d21e58`); **UX-4c pintasan keyboard Kasir — dibangun, menunggu uji owner**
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

| Tahap    | Isi                                                                                                                                                                                                                                                                                                                                                               |
| -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **FN-1** | Jenis biaya & tarif (per lembaga, tingkat, tahun ajaran) + potongan/beasiswa per siswa — dipecah **FN-1a** (kerangka modul, hak akses, jenis biaya, tarif) dan **FN-1b** (potongan/beasiswa)                                                                                                                                                                      |
| **FN-2** | Buat tagihan: SPP bulanan otomatis per tahun ajaran, biaya sekali bayar per lembaga/kelas/siswa; batalkan tagihan; **jatuh tempo SPP** (aturan berjenjang, dipindah dari FN-1 karena baru dipakai saat menagih) — dipecah **FN-2a** (jatuh tempo, tagihan bulanan, daftar & batal tagihan) dan **FN-2b** (tagihan sekali bayar, batal otomatis saat siswa keluar) |
| **FN-3** | Catat pembayaran (cicil boleh), kuitansi bernomor + cetak, batalkan pembayaran; halaman tagihan per siswa                                                                                                                                                                                                                                                         |
| **FN-4** | Tunggakan per kelas/lembaga, rekap penerimaan harian/bulanan, unduh .xlsx, kartu Beranda — dipecah **FN-4a** (tunggakan + kartu Beranda) dan **FN-4b** (rekap penerimaan)                                                                                                                                                                                         |
| **FN-5** | Portal orang tua: menu **Tagihan** di Anak saya (sisa tagihan, riwayat bayar, kuitansi)                                                                                                                                                                                                                                                                           |
| Menyusul | Payment gateway (VA/QRIS), kas umum & pengeluaran, pembukuan (COA, jurnal), tabungan siswa, notifikasi WA                                                                                                                                                                                                                                                         |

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

| Permission                | Isi                                                                  |
| ------------------------- | -------------------------------------------------------------------- |
| `finance.billing.view`    | Lihat tagihan, pembayaran, tunggakan, rekap (sesuai cakupan lembaga) |
| `finance.payments.manage` | Catat & batalkan pembayaran, cetak kuitansi                          |
| `finance.invoices.manage` | Buat & batalkan tagihan, atur potongan siswa                         |
| `finance.settings.manage` | Jenis biaya & tarif (tingkat Yayasan)                                |

| Role                                                             | Permission                                                                   | Cakupan                             |
| ---------------------------------------------------------------- | ---------------------------------------------------------------------------- | ----------------------------------- |
| **Bendahara** (baru, penugasan lembaga)                          | view, payments.manage, invoices.manage                                       | Lembaga penugasannya (+ turunannya) |
| **Admin Keuangan** (baru, tingkat Yayasan) — untuk Biro Keuangan | semua `finance.*`                                                            | Seluruh yayasan                     |
| Admin Yayasan                                                    | semua `finance.*`                                                            | Seluruh yayasan                     |
| Pimpinan, Kepala Lembaga                                         | `finance.billing.view`                                                       | Cakupannya                          |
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

## 11. Di luar tahap awal

Payment gateway (VA/QRIS) & rekonsiliasi mutasi bank, kas umum/pengeluaran, pembukuan (COA, jurnal, neraca), tabungan siswa, denda, pengingat WA/SMS, integrasi akuntansi, pajak.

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

### 21.3 UX-4c Pintasan keyboard di Kasir — DIBANGUN 2026-12-01, menunggu uji owner

- `/` → kursor ke **cari siswa** (isi lama terpilih). Di kotak cari: **Enter** mencari; bila hasil sudah tampil, **Enter** memilih hasil yang disorot; **↑ / ↓** memindahkan sorotan (hasil pertama tersorot otomatis). Mengetik ulang menghapus hasil lama agar Enter tidak memilih hasil yang basi (berlaku juga di pencarian siswa Potongan & Tagihan sekali bayar).
- `B` → tab **Tagihan & bayar** dan kursor ke **Jumlah bayar**. _Penyesuaian dari rencana ("pop-up Bayar")_: formulir bayar di Kasir memang berada di halaman, bukan pop-up, jadi pintasan langsung ke isiannya.
- `S` → tab **Tabungan** (bila boleh melihat tabungan).
- `Esc` → menutup pop-up (bawaan pop-up), atau keluar dari kotak isian agar pintasan huruf aktif lagi.
- `?` atau tombol **Pintasan** (layar lebar) → pop-up daftar pintasan.
- Pintasan huruf **tidak aktif** saat kursor di kotak isian, saat ada pop-up terbuka, atau bila ditekan bersama Ctrl/Alt/⌘. Komponen `components/finance/cashier-shortcuts.tsx`. Tanpa perubahan server.
