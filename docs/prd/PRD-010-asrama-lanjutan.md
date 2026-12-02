# PRD-010 — Asrama Lanjutan: Profil, Portal, Perizinan, Kunjungan, Pelanggaran, Inventaris, Notifikasi

- **Versi:** 0.5 (2026-12-02: DM-9a uji owner lancar; DM-9b dibangun)
- **Versi sebelumnya:** 0.4 (rincian DM-9 disetujui, OD-DA-06 s.d. OD-DA-08; DM-9a dibangun), 0.3 (DM-8 SELESAI `f746613`), 0.2 (OD-DA-05; DM-8 dibangun), 0.1 (urutan & keputusan awal owner; rincian DM-8 diusulkan)
- **Status:** **DISETUJUI bertahap** — urutan dan OD-DA-01 s.d. OD-DA-05 diputuskan owner; DM-8 SELESAI (`f746613`); DM-9a uji owner lancar; DM-9b dibangun (menunggu uji owner); tahap lain dirinci dan disetujui sebelum dibangun
- **Bergantung pada:** PRD-000 (akses, registri Core, audit), PRD-002 §21 (portal orang tua), PRD-008 (Asrama DM-1 s.d. DM-7), PRD-009 (kios), ADR-001

Label: **[OWNER]** = keputusan owner · **[ASUMSI]** = usulan rincian, perlu konfirmasi bila berbeda dengan kebutuhan.

---

## 1. Latar belakang

PRD-008 §14 mencatat fitur asrama yang di luar tahap DM-1 s.d. DM-7. Owner memilih semuanya untuk dikerjakan (2026-12-01).

## 2. Keputusan owner (2026-12-01)

| ID       | Topik      | Keputusan                                                                                                                                                                                         |
| -------- | ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-DA-01 | Urutan     | Mulai dari yang ringan (tabel §3)                                                                                                                                                                 |
| OD-DA-02 | Perizinan  | **Dicatat pengurus/wali kamar**, disetujui Kepala Asrama; jam kembali dicatat, terlambat ditandai; selama izin, absen asrama otomatis **Izin**. Belum ada pengajuan dari portal orang tua         |
| OD-DA-03 | Poin       | **Poin bertambah**: katalog jenis pelanggaran berpoin, dijumlah per tahun ajaran, batas poin memberi tanda sanksi (mis. 25 teguran, 50 panggil orang tua, 100 skors), **tanpa tindakan otomatis** |
| OD-DA-04 | Notifikasi | **Email dulu** (SMTP; kredensial hanya di `.env`); WhatsApp dirinci saat tahapnya                                                                                                                 |

## 3. Tahapan

| Tahap    | Isi                                                                                                                                               | Status                                    |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------- |
| **DM-8** | Bagian Asrama di detail siswa & detail pegawai; portal orang tua: kamar & wali kamar anak                                                         | **SELESAI `f746613` (§4)**                |
| DM-9     | Perizinan keluar/pulang santri (OD-DA-02, OD-DA-06 s.d. OD-DA-08): **DM-9a** alur izin & absen; **DM-9b** surat izin + QR, kembali lewat tap kios | **DM-9a uji lancar; DM-9b dibangun (§5)** |
| DM-10    | Kunjungan wali santri (buku tamu kunjungan)                                                                                                       | Dirinci kemudian                          |
| DM-11    | Pelanggaran & poin asrama (OD-DA-03)                                                                                                              | Dirinci kemudian                          |
| DM-12    | Inventaris barang kamar                                                                                                                           | Dirinci kemudian                          |
| DM-13    | Kelebihan muatan darurat dengan izin khusus (pengecualian aturan kapasitas PRD-008 §8.2)                                                          | Dirinci kemudian                          |
| DM-14    | Pindah asrama ke lembaga pemilik lain (PRD-008 OD-DM-01: saat ini tidak bisa)                                                                     | Dirinci kemudian                          |
| DM-15    | Notifikasi email (Core, dipakai modul lain), WhatsApp menyusul (OD-DA-04)                                                                         | Dirinci kemudian                          |

## 4. DM-8 Bagian Asrama di detail siswa/pegawai & portal orang tua [ASUMSI disetujui owner 2026-12-01] — SELESAI (commit `f746613`)

Ini mencabut penundaan PRD-008 §16.8 [OWNER, 2026-12-01].

### 4.1 Batas modul

Academic dan HR tidak boleh memakai Dormitory (ADR-001), jadi dipakai **registri Core baru `ProfileSections`** (pola `DashboardCards`/`GuardianPortalLinks`): modul mendaftarkan penyedia bagian; halaman detail siswa, detail pegawai, dan detail anak di portal meminta bagian untuk keanggotaan orang itu. Dormitory mendaftarkan bagian **Asrama**. Tanpa modul Dormitory, halaman tetap seperti sekarang.

### 4.2 Detail siswa & detail pegawai

- Bagian **Asrama** (tab Kelas di detail siswa; tab Data diri di detail pegawai) hanya tampil bila pengguna punya `dormitory.residents.view` di lembaga pemilik asrama tempat orang itu pernah/sedang tinggal (aturan PRD-008 §7). Tanpa izin itu bagian tidak tampil sama sekali.
- Isi: penempatan **Aktif** dan **Direncanakan** (asrama, gedung, kamar, bed/loker, kategori santri/pengawas, sejak/rencana tanggal), tanda **Perlu ditinjau** bila ada, wali kamar kamar itu, jumlah riwayat hunian, dan tautan **Riwayat hunian** ke `/asrama/penghuni/{keanggotaan}`.
- Pegawai yang menjadi **wali kamar** juga melihat daftar kamar yang diawasinya di bagian yang sama (detail pegawai).
- Hanya baca. Semua aksi tetap di menu Asrama.

### 4.3 Portal orang tua (Anak saya)

- Detail anak menampilkan kotak **Asrama** bila anak punya penempatan Aktif atau Direncanakan: nama asrama, gedung, kamar, tanggal masuk (atau rencana masuk), dan **nama wali kamar**. Bed/loker dan nama penghuni lain tidak ditampilkan [ASUMSI: privasi santri lain].
- Akses sama dengan portal (PRD-002 §21.2): hanya anak yang tertaut ke orang tua/wali itu; selain itu 404.
- Kontak wali kamar: **nama saja** (OD-DA-05); orang tua menghubungi lewat kantor asrama.

### 4.4 Teknis (usulan)

- Core `Application/Profile/ProfileSections` (singleton): `register(key, Closure(membershipId, viewer: 'staff'|'guardian'): ?Section)`; data bagian berbentuk umum (judul, baris label–nilai, tanda, tautan) sehingga halaman tidak perlu tahu modul pemiliknya.
- Dormitory `Application/Profile/DormitoryProfileSection` (memeriksa izin `residents.view` untuk `staff`; pemanggil portal sudah memeriksa tautan orang tua).
- Halaman: komponen umum `components/profile-sections.tsx`, dipakai `academic/students/show`, `hr/employees/show`, `academic/my-children/show`.
- Tanpa migrasi, tanpa izin baru. Uji Feature: tampil/tidak tampil per izin, portal hanya anaknya, tanpa bed/loker & penghuni lain di portal.

### 4.5 Hasil pembangunan (2026-12-01)

- Core `Application/Profile/ProfileSections` (singleton, `VIEWER_STAFF` / `VIEWER_GUARDIAN`); Dormitory `Application/Profile/DormitoryProfileSection` didaftarkan di `DormitoryServiceProvider` (kunci `dormitory`).
- Prop `profileSections` di `StudentController::show` (tab **Kelas**), `EmployeeController::show` (tab **Data diri**), `MyChildrenController::show` (di atas Profil); komponen `components/profile-sections.tsx`.
- Petugas: penempatan Aktif dulu lalu Direncanakan, tiap item bertaut ke halaman kamar; tanda Pengawas & Perlu ditinjau; "Riwayat hunian (n selesai)" ke `/asrama/penghuni/{keanggotaan}`. Orang yang hanya punya riwayat: "Tidak sedang tinggal di asrama." + tautan riwayat. Kamar yang diawasi tampil bila pengguna punya `dormitory.facilities.view` di lembaga asrama itu.
- Uji: `tests/Feature/Dormitory/ProfileSectionTest.php` (awalan `dmv`, 3 test).

## 5. DM-9 Perizinan keluar/pulang santri [OWNER 2026-12-02 — rincian disetujui]

| ID       | Topik            | Keputusan                                                                                                                                      |
| -------- | ---------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-DA-06 | Jenis izin       | **Keluar** (kembali di hari yang sama) dan **Pulang** (menginap). Keduanya: keperluan, tujuan, rencana keluar & kembali                        |
| OD-DA-07 | Pencatat         | **Pengurus Asrama** (semua santri asramanya) dan **wali kamar** (santri kamarnya, dari Kamar saya). Disetujui Kepala Asrama, bukan pencatatnya |
| OD-DA-08 | Mencatat kembali | **Manual** (tombol Kembali) **dan otomatis lewat tap kartu di kios asrama** saat izin masih berjalan (DM-9b)                                   |

Dipecah [ASUMSI, alur kerja bertahap]: **DM-9a** (§5.1–§5.4) dan **DM-9b** (§5.5).

### 5.1 Data & aturan (DM-9a)

- Tabel `dm_permits`: asrama, kamar & penempatan santri saat dicatat, jenis `KELUAR`/`PULANG`, keperluan (3–300, wajib), tujuan (≤ 150, opsional), rencana keluar & kembali (jam yayasan), penjemput nama & hubungan (opsional, hanya izin pulang), status, pencatat, pemutus + catatan, berangkat (jam, oleh), kembali (jam, oleh; kosong = otomatis).
- Status: **Menunggu** → **Disetujui** / **Ditolak** (alasan wajib) / **Dibatalkan** (selama belum berangkat); Disetujui → **Keluar** (tombol Berangkat, jam sekarang) → **Kembali** (tombol Kembali, jam sekarang).
- Hanya santri (kategori Penghuni) yang sedang Aktif. **Satu izin terbuka** (Menunggu/Disetujui/Keluar) per santri (indeks unik parsial).
- Rencana keluar tidak sebelum hari ini; rencana kembali sesudah rencana keluar; izin keluar kembali di hari yang sama; izin pulang paling lama **30 hari** [ASUMSI].
- **Terlambat kembali**: sedang Keluar dan sudah lewat rencana kembali (tanda merah + kartu Beranda). Kembali sesudah rencana → tanda "Kembali terlambat" di riwayat. Tidak ada tindakan otomatis.
- Izin baru: `dormitory.permits.manage` (catat, berangkat, kembali, batal; Pengurus Asrama, Admin Yayasan) dan `dormitory.permits.approve` (setujui/tolak; Kepala Asrama, Admin Yayasan) → wajib `php artisan educore:sync-access`. Wali kamar memakai data penugasannya (tanpa role). Di luar cakupan 404, tanpa hak 403.
- Audit `dormitory.permit_requested|approved|rejected|cancelled|departed|returned` (santri, kamar, jenis) — **tanpa** keperluan, tujuan, penjemput, dan catatan.

### 5.2 Absen asrama otomatis Izin (OD-DA-02)

- Santri tercakup izin pada tanggal D bila izinnya sudah **berangkat** paling lambat D dan belum kembali sebelum D.
- Bila jenis absen punya jam buka (KR-3): berangkat **sesudah** jam selesai pada hari itu, atau kembali **sebelum** jam mulai pada hari itu → tidak tercakup. Tanpa jam buka, hari kembali dianggap sudah hadir.
- Lembar absen: santri tercakup diberi tanda **Sedang izin pulang/keluar** dan bawaannya **Izin** (bila belum ada catatan). Sesi dari kios (KR-3) juga mencatat mereka Izin, bukan Tidak ada. Absen yang sudah disimpan tidak diubah.

### 5.3 Halaman

- Menu **Asrama → Perizinan** (`/asrama/izin`, pemilik izin catat/setujui atau lihat penghuni): tab **Berjalan** (terlambat kembali di atas, lalu sedang keluar, lalu disetujui belum berangkat), **Menunggu persetujuan**, **Riwayat** (50 per halaman); saringan asrama; tombol **Catat izin** (pop-up: cari santri min. 2 huruf, jenis, keperluan, tujuan, rencana keluar & kembali, penjemput untuk izin pulang). Aksi per izin: Setujui (catatan opsional) / Tolak (alasan) / Berangkat / Kembali / Batalkan — semua lewat pop-up konfirmasi.
- **Kamar saya**: tiap santri Aktif tanpa izin terbuka punya tombol **Catat izin**; santri dengan izin terbuka menampilkan ringkasan izin + aksi yang boleh (berangkat, kembali, batal).
- Kartu Beranda: **Izin santri menunggu** (penyetuju) dan **Santri terlambat kembali** (pencatat).

### 5.4 Hasil pembangunan DM-9a (2026-12-02)

- Migrasi `2026_12_02_400008_create_dm_permits_table`; `Domain/Permit/{Permit, PermitKind, PermitStatus, PermitException}`; `Application/Permit/{ManagePermits, PermitDirectory}`; `PermitController` (`GET asrama/izin`, `GET asrama/izin/calon`, `POST asrama/izin`, `POST asrama/izin/{izin}/setujui|tolak|batalkan|berangkat|kembali`); `ManageDormitoryAttendance` memakai `PermitDirectory::onLeave`.
- Halaman `pages/dormitory/permits.tsx`, komponen `components/dormitory/permit-forms.tsx`, Kamar saya & lembar absen diperbarui, menu **Perizinan**.
- Uji: `tests/Feature/Dormitory/PermitTest.php` (awalan `dmz`, 3 test); `AccessCatalogTest` (+2 permission).

### 5.5 DM-9b surat izin & kembali lewat kios (dibangun 2026-12-02)

- **Surat izin** (tombol **Surat izin** di Perizinan & Kamar saya; `GET asrama/izin/{izin}/surat`): siapa pun yang boleh melihat izin itu; hanya izin **Disetujui / Keluar / Kembali** (lainnya 404). Kertas **A5** atau struk **58/80 mm** (pola UX-4b, pilihan kertas sama dengan kuitansi di perangkat itu). Isi: yayasan, lembaga, asrama, judul "Surat izin keluar/pulang santri", nama, kamar, keperluan, tujuan, rencana keluar, **wajib kembali**, penjemput, catatan persetujuan, jam berangkat/kembali bila ada, penyetuju, QR. Izin yang sudah kembali diberi tanda **SELESAI**.
- **QR cek keaslian** `/cek/izin/{kode}` (kode acak 32 heksadesimal dibuat database, kolom `verify_token`; tanpa login; 30 kali/menit; `noindex`). Isi minimal: keadaan, jenis, yayasan, lembaga, asrama, nama santri **disamarkan**, rencana keluar & wajib kembali — **tanpa** keperluan, tujuan, penjemput, kamar, catatan. Keadaan [ASUMSI]:
    - **ASLI dan berlaku** (Disetujui belum lewat rencana kembali, atau Keluar belum lewat);
    - **ASLI, lewat jam kembali** (Keluar dan sudah lewat);
    - **Sudah selesai** (Kembali);
    - **Tidak berlaku lagi** (Disetujui tetapi tidak berangkat sampai rencana kembali lewat);
    - **Belum disetujui** (Menunggu);
    - **TIDAK berlaku** (Ditolak/Dibatalkan).
- **Kembali otomatis**: santri yang sedang Keluar di asrama itu menempel kartu di kios asrama → izin ditutup **Kembali** (pencatat kosong = otomatis; audit `dormitory.permit_returned`) lebih dulu, **kapan pun** — di luar jam absen pun kepulangan tetap dicatat (hasil kios MASUK, pesan "Selamat datang kembali, izin … selesai." + keterangan jam absen) [ASUMSI]. Lalu tap absen berjalan biasa.
- **Izin → Hadir** [ASUMSI]: santri yang kembali dari izin pada hari itu (otomatis atau tombol Kembali) dan menempel kartu saat absen buka → catatan **Izin** di absen itu berganti **Hadir**. Sakit dan Tidak ada tetap mengikuti aturan KR-3.
- Teknis: migrasi `2026_12_02_400009_add_verify_token_to_dm_permits`; helper Core baru `Application/Verification/VerificationLinks` (tautan APP_URL, QR, penyamaran nama — kini juga dipakai kuitansi Keuangan); `Application/Permit/PermitLetters`; `PermitController::letter`; `PermitVerificationController`; `ManagePermits::returnFromKiosk`; `PermitDirectory::returnedOn`; `DormitoryKioskTap` & `ManageDormitoryAttendance::kioskTap($backFromLeave)`. Halaman `pages/print/permit-letter.tsx`, `pages/public/verify-permit.tsx`; `PaperToolbar` menerima `sheetLabel` (A5).
- Uji: `tests/Feature/Dormitory/PermitLetterTest.php` (awalan `dmy`, 4 test). Tanpa izin akses baru.

## 6. Pertanyaan terbuka

| ID       | Topik                                 | Status                                         |
| -------- | ------------------------------------- | ---------------------------------------------- |
| OD-DA-05 | Kontak wali kamar di portal orang tua | **DIPUTUSKAN** — nama saja [OWNER, 2026-12-01] |
