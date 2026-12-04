# PRD-010 — Asrama Lanjutan: Profil, Portal, Perizinan, Kunjungan, Pelanggaran, Inventaris, Notifikasi

- **Versi:** 0.23 (2026-12-04: rincian DM-17 WA Web disetujui, OD-DA-39 s.d. OD-DA-44; dibangun)
- **Versi sebelumnya:** 0.22 (DM-16b SELESAI `516d734`; DM-16 selesai), 0.21 (rincian DM-16b disetujui, OD-DA-35 s.d. OD-DA-38), 0.20 (DM-16a SELESAI `ac2a92c`), 0.19 (rincian DM-16 disetujui; DM-16a dibangun), 0.18 (DM-15 SELESAI `df84df4`), 0.17 (rincian DM-15 disetujui & dibangun), 0.16 (DM-14 SELESAI `f1c09fa`), 0.15 (rincian DM-14 disetujui & dibangun), 0.14 (DM-13 SELESAI `6a221cc`), 0.13 (rincian DM-13 disetujui & dibangun), 0.12 (DM-12 SELESAI `9745d36`), 0.11 (rincian DM-12 disetujui & dibangun), 0.10 (DM-11 SELESAI `aabf235`), 0.9 (rincian DM-11 disetujui & dibangun), 0.8 (DM-10 SELESAI `fc83642`), 0.7 (rincian DM-10 disetujui & dibangun), 0.6 (DM-9 SELESAI `7b52a04`), 0.5 (DM-9a uji lancar; DM-9b dibangun), 0.4 (rincian DM-9 disetujui, OD-DA-06 s.d. OD-DA-08; DM-9a dibangun), 0.3 (DM-8 SELESAI `f746613`), 0.2 (OD-DA-05; DM-8 dibangun), 0.1 (urutan & keputusan awal owner; rincian DM-8 diusulkan)
- **Status:** **DISETUJUI bertahap** — urutan dan OD-DA-01 s.d. OD-DA-05 diputuskan owner; DM-8 SELESAI (`f746613`); DM-9 SELESAI (`7b52a04`); DM-10 SELESAI (`fc83642`); DM-11 SELESAI (`aabf235`); DM-12 SELESAI (`9745d36`); DM-13 SELESAI (`6a221cc`); DM-14 SELESAI (`f1c09fa`); DM-15 SELESAI (`df84df4`); DM-16a SELESAI (`ac2a92c`); DM-16b SELESAI (`516d734`) — semua tahap DM-8 s.d. DM-16 selesai; DM-17 WA Web dibangun, menunggu uji; tahap lain dirinci dan disetujui sebelum dibangun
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

| Tahap    | Isi                                                                                                                                                                | Status                                           |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------ |
| **DM-8** | Bagian Asrama di detail siswa & detail pegawai; portal orang tua: kamar & wali kamar anak                                                                          | **SELESAI `f746613` (§4)**                       |
| DM-9     | Perizinan keluar/pulang santri (OD-DA-02, OD-DA-06 s.d. OD-DA-08): **DM-9a** alur izin & absen; **DM-9b** surat izin + QR, kembali lewat tap kios                  | **SELESAI `7b52a04` (§5)**                       |
| DM-10    | Kunjungan wali santri (buku tamu kunjungan), OD-DA-09 s.d. OD-DA-12                                                                                                | **SELESAI `fc83642` (§6)**                       |
| DM-11    | Pelanggaran & poin asrama (OD-DA-03, OD-DA-13 s.d. OD-DA-15)                                                                                                       | **SELESAI `aabf235` (§7)**                       |
| DM-12    | Inventaris barang kamar (OD-DA-16 s.d. OD-DA-18)                                                                                                                   | **SELESAI `9745d36` (§8)**                       |
| DM-13    | Kelebihan muatan darurat dengan izin khusus (pengecualian aturan kapasitas PRD-008 §8.2), OD-DA-19 s.d. OD-DA-22                                                   | **SELESAI `6a221cc` (§9)**                       |
| DM-14    | Pindah asrama ke lembaga pemilik lain (pengecualian PRD-008 OD-DM-01), OD-DA-23 s.d. OD-DA-26                                                                      | **SELESAI `f1c09fa` (§10)**                      |
| DM-15    | Notifikasi email (Core, dipakai modul lain), WhatsApp menyusul (OD-DA-04)                                                                                          | **SELESAI `df84df4` (§11)**                      |
| DM-16    | Notifikasi WhatsApp lewat Kapso (OD-DA-04, OD-DA-31 s.d. OD-DA-34): **DM-16a** saluran, persetujuan, webhook, template asrama; **DM-16b** pemantauan & batas biaya | **SELESAI** (DM-16a `ac2a92c`, DM-16b `516d734`) |
| DM-17    | WhatsApp lewat WA Web (WAHA) sebagai jalur utama, Kapso cadangan otomatis (OD-DA-39 s.d. OD-DA-44)                                                                 | Dibangun, menunggu uji (§13)                     |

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

## 5. DM-9 Perizinan keluar/pulang santri [OWNER 2026-12-02 — rincian disetujui] — SELESAI (commit `7b52a04`)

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

### 5.5 DM-9b surat izin & kembali lewat kios — SELESAI (commit `7b52a04`, uji owner lancar)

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

## 6. DM-10 Kunjungan wali santri [OWNER 2026-12-02 — rincian disetujui] — SELESAI (commit `fc83642`)

| ID       | Topik      | Keputusan                                                                                                                                |
| -------- | ---------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| OD-DA-09 | Pengunjung | Dipilih dari **orang tua/wali tercatat** santri, **atau** tamu lain dengan nama & hubungan diketik                                       |
| OD-DA-10 | Pencatat   | **Pengurus Asrama** (izin baru `dormitory.visits.manage`, juga Admin Yayasan) dan **wali kamar** untuk santri kamarnya (dari Kamar saya) |
| OD-DA-11 | Jadwal     | Jadwal kunjungan **opsional per asrama** (hari + jam); kunjungan di luar jadwal **tetap bisa dicatat** dengan tanda **Di luar jadwal**   |
| OD-DA-12 | Portal     | Orang tua melihat **riwayat kunjungan** anaknya di portal Anak saya                                                                      |

### 6.1 Data & aturan [ASUMSI disetujui owner 2026-12-02]

- Tabel `dm_visits`: asrama, kamar & penempatan santri saat dicatat, santri, pengunjung tercatat (keanggotaan orang tua/wali, opsional), **nama pengunjung** (≤ 100), **hubungan** (`AYAH`/`IBU`/`WALI`/`KELUARGA`/`LAINNYA`), **jumlah orang** 1–20, **jam datang**, **jam pulang**, tanda **di luar jadwal**, catatan ≤ 200, pencatat datang & pulang. Tanpa nomor KTP/HP pengunjung.
- Pengunjung dari data wali: nama & hubungan diambil dari data orang tua/wali santri (kontrak Academic baru `ActiveStudents::guardiansOf`, hanya nama + hubungan, tanpa HP); tamu lain diketik.
- Alur: **Datang** (jam sekarang) → **Pulang** (jam sekarang). Hanya santri Aktif. **Satu kunjungan berlangsung per santri** (indeks unik parsial). Kunjungan yang belum dicatat pulang sampai berganti hari tetap di tab Berlangsung dengan tanda **Belum dicatat pulang**. Tidak ada ubah/hapus [ASUMSI MVP].
- **Jadwal kunjungan** (`dm_visit_schedules`): per asrama, baris hari (Senin–Ahad) + jam mulai–selesai, maks. 14 baris; diatur di Detail asrama → Pengaturan (`dormitory.facilities.manage`). Asrama tanpa jadwal = kapan saja. Pop-up Catat kunjungan menampilkan jadwal dan peringatan bila sekarang di luar jadwal.
- Hak: `dormitory.visits.manage` (Pengurus Asrama, Admin Yayasan) → catat & pulang di semua kamar asrama dalam cakupan; wali kamar aktif → santri kamarnya. Melihat halaman Kunjungan: `visits.manage` atau `residents.view`.
- Audit `dormitory.visit_recorded|ended` (santri, kamar, jumlah orang, di luar jadwal) — **tanpa** nama pengunjung & catatan. Audit `dormitory.visit_schedule_changed`.

### 6.2 Halaman

- Menu **Asrama → Kunjungan** (`/asrama/kunjungan`): tab **Berlangsung** dan **Riwayat** (50 per halaman); saringan asrama; tombol **Catat kunjungan** (pop-up: cari santri, pilih orang tua/wali tercatat atau **Tamu lain**, jumlah orang, catatan). Aksi **Pulang** lewat pop-up konfirmasi.
- **Kamar saya**: tombol **Catat kunjungan** per santri; kunjungan berlangsung tampil di santri itu dengan tombol **Pulang**.
- **Portal orang tua**: tombol **Kunjungan** di detail anak (bila anak pernah tinggal di asrama) → riwayat kunjungan: tanggal, jam datang–pulang, pengunjung, hubungan, jumlah orang. Tanpa catatan petugas.

### 6.3 Hasil pembangunan DM-10 (2026-12-02)

- Migrasi `2026_12_02_400010_create_dm_visit_tables` (`dm_visit_schedules`, `dm_visits`; indeks unik parsial satu kunjungan berlangsung per santri; CHECK hubungan, jumlah 1–20, nama ≥ 2 huruf, pulang ≥ datang).
- Izin baru `dormitory.visits.manage` (Pengurus Asrama, Admin Yayasan) → wajib `php artisan educore:sync-access`.
- `Domain/Visit/{Visit, VisitRelation, VisitException}`; `Application/Visit/{ManageVisits, VisitDirectory, VisitSchedules}`; `VisitController` (`GET asrama/kunjungan`, `GET asrama/kunjungan/calon`, `POST asrama/kunjungan`, `POST asrama/kunjungan/{kunjungan}/pulang`, `POST|DELETE asrama/{asrama}/jadwal-kunjungan`), `ChildVisitController` (`GET anak-saya/{siswa}/kunjungan`).
- Kontrak Academic baru `ActiveStudents::guardiansOf` (nama + hubungan); `GuardianChildren::child` kini juga mengirim `membership_id`. Registri Core `GuardianPortalLinks::register` menerima syarat tampil per anak (`for()`); tombol **Kunjungan** hanya untuk anak yang pernah tinggal di asrama.
- Halaman `pages/dormitory/visits.tsx`, `pages/dormitory/child-visits.tsx`; komponen `components/dormitory/visit-forms.tsx`, `visit-schedules.tsx`; Kamar saya & tab Pengaturan detail asrama diperbarui; menu **Kunjungan**.
- Keadaan jadwal (dalam/di luar) untuk peringatan pop-up dihitung server saat halaman dimuat; tanda tersimpan ditentukan server saat mencatat.
- Uji: `tests/Feature/Dormitory/VisitTest.php` (awalan `dmw`, 4 test); `AccessCatalogTest` (+1 permission).

## 7. DM-11 Pelanggaran & poin asrama [OWNER 2026-12-03 — rincian disetujui] — SELESAI (commit `aabf235`)

| ID       | Topik           | Keputusan                                                                                                                                                                                                                                                              |
| -------- | --------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-DA-13 | Cakupan katalog | Katalog jenis pelanggaran & batas sanksi **per lembaga pemilik asrama** (semua asrama milik lembaga itu memakai aturan yang sama)                                                                                                                                      |
| OD-DA-14 | Pencatat        | Dicatat **Pengurus Asrama** (izin baru `dormitory.violations.manage`, juga Admin Yayasan) dan **wali kamar** (santri kamarnya), langsung berlaku. **Batal** dengan alasan oleh Pengurus/Kepala Asrama (izin baru `dormitory.violations.cancel`), **bukan pencatatnya** |
| OD-DA-15 | Portal          | Orang tua melihat **total poin tahun ajaran, tanda sanksi, dan daftar pelanggaran** (tanggal, jenis, poin) — tanpa kronologi & nama pencatat                                                                                                                           |

### 7.1 Data & aturan [ASUMSI disetujui owner 2026-12-03]

- **Katalog** `dm_violation_types` per lembaga pemilik: nama (≤ 100, unik per lembaga tanpa beda huruf besar/kecil), kategori **Ringan/Sedang/Berat**, poin **1–100**, aktif/nonaktif. Jenis yang sudah dipakai tidak bisa dihapus, hanya dinonaktifkan. Tombol **Isi contoh** mengisi beberapa jenis umum bila katalog masih kosong. Diatur pemilik `dormitory.facilities.manage` di lembaga itu.
- **Batas sanksi** `dm_sanction_levels` per lembaga pemilik: maks. **5** baris, poin minimal (1–1.000, unik) + nama sanksi (≤ 60). Tanda sanksi santri = batas tertinggi yang poinnya sudah tercapai. **Tidak ada tindakan otomatis** (OD-DA-03).
- **Catatan pelanggaran** `dm_violations`: santri **Aktif** (kategori Penghuni), jenis aktif dari katalog lembaga pemilik asramanya, **tanggal kejadian** hari ini s.d. 30 hari ke belakang, **kronologi** opsional ≤ 300. Nama jenis, kategori, dan **poin disalin** saat dicatat, sehingga perubahan katalog tidak mengubah riwayat. **Tahun ajaran** = tahun ajaran kalender lembaga pemilik (atau lembaga di bawahnya) yang memuat tanggal kejadian; tanpa tahun ajaran → ditolak.
- **Batal**: alasan wajib (5–300); catatan batal tidak dihitung tetapi tetap di riwayat. Pembatal bukan pencatatnya.
- **Total poin** = jumlah poin catatan tidak batal per santri per lembaga pemilik per tahun ajaran. Tahun ajaran baru mulai dari 0.
- Audit `dormitory.violation_recorded|cancelled` (santri, jenis, poin, tahun ajaran) **tanpa** kronologi & alasan; `dormitory.violation_type_saved`, `dormitory.sanction_levels_changed`.

### 7.2 Halaman

- Menu **Asrama → Pelanggaran** (`/asrama/pelanggaran`), saringan lembaga pemilik: tab **Catatan** (50 per halaman, terbaru dulu; Batalkan lewat pop-up alasan), **Rekap poin** (tahun ajaran; santri dengan poin, urut poin tertinggi, jumlah catatan, tanda sanksi), **Pengaturan** (katalog & batas sanksi; pemilik `facilities.manage`). Tombol **Catat pelanggaran** (pop-up: cari santri, jenis, tanggal, kronologi).
- **Kamar saya**: poin tahun ini + tanda sanksi per santri, tombol **Catat pelanggaran**.
- Kartu Beranda **Santri mencapai batas sanksi** (tahun ajaran berjalan) bagi pemilik `violations.manage`.
- **Portal orang tua**: tombol **Pelanggaran** (anak yang pernah tinggal di asrama) → per tahun ajaran: total poin, tanda sanksi, daftar tanggal/jenis/poin.

### 7.3 Hasil pembangunan DM-11 (2026-12-03)

- Migrasi `2026_12_03_400011_create_dm_violation_tables` (`dm_violation_types` nama unik per lembaga tanpa beda huruf besar/kecil; `dm_sanction_levels` poin unik per lembaga; `dm_violations` dengan FK gabungan ke kamar & jenis lembaga yang sama, CHECK kategori/poin/batal).
- Izin baru `dormitory.violations.manage` (Pengurus Asrama, Admin Yayasan) dan `dormitory.violations.cancel` (Pengurus Asrama, Kepala Asrama, Admin Yayasan) → wajib `php artisan educore:sync-access`.
- `Domain/Violation/{ViolationCategory, ViolationException}`; `Application/Violation/{ViolationCatalog, ViolationYears, ManageViolations, ViolationDirectory}`; `ViolationController` (`GET asrama/pelanggaran`, `/calon`, `POST asrama/pelanggaran`, `POST /{catatan}/batalkan`, `POST|PATCH asrama/pelanggaran/lembaga/{lembaga}/jenis…`, `/jenis/contoh`, `POST|DELETE …/sanksi`), `ChildViolationController` (`GET anak-saya/{siswa}/pelanggaran`); kartu Beranda `dormitory.violations_sanction`; tombol portal `dormitory.violations`.
- Isi contoh katalog: 7 jenis (Terlambat kembali 5, Tidak ikut kegiatan wajib 5, Kebersihan kamar 3, Keluar tanpa izin 15, Barang terlarang 20, Berkelahi 40, Mencuri 50) [ASUMSI, bisa diubah].
- Halaman `pages/dormitory/violations.tsx`, `pages/dormitory/child-violations.tsx`; komponen `components/dormitory/violation-forms.tsx`; Kamar saya (poin + Catat pelanggaran); menu **Pelanggaran**.
- Uji: `tests/Feature/Dormitory/ViolationTest.php` (awalan `dmo`, 4 test); `AccessCatalogTest` (+2 permission).

## 8. DM-12 Inventaris barang kamar [OWNER 2026-12-04 — rincian disetujui] — SELESAI (commit `9745d36`)

| ID       | Topik       | Keputusan                                                                                                                                                       |
| -------- | ----------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-DA-16 | Jenis       | **Aset milik asrama** di tiap kamar (lemari, kasur, kipas, lampu, dll.), bukan barang pribadi santri                                                            |
| OD-DA-17 | Pengelola   | **Pengurus Asrama** (izin `dormitory.facilities.manage`) menambah/mengubah/menghapus barang; **wali kamar** melaporkan kondisi barang kamarnya lewat lembar cek |
| OD-DA-18 | Pemeriksaan | **Lembar cek inventaris per kamar**: semua barang kamar ditandai kondisinya sekaligus, tersimpan dengan tanggal & pemeriksa; tampil "terakhir dicek"            |

### 8.1 Data & aturan [ASUMSI disetujui owner 2026-12-04]

- **Barang** `dm_inventory_items` per kamar: nama (2–100), nomor inventaris opsional (≤ 40, unik per asrama tanpa beda huruf besar/kecil), catatan ≤ 200, dan **jumlah per kondisi**: **Baik**, **Rusak ringan**, **Rusak berat**, **Hilang** (masing-masing 0–500). Jumlah barang = total keempatnya (1–500). Kenapa per kondisi: "10 kursi, 2 rusak" cukup satu baris, tidak perlu dipecah per unit. Maks. 100 barang aktif per kamar.
- Tambah barang: semua unit berkondisi Baik. **Ubah** (pengurus): nama, nomor, catatan, dan jumlah per kondisi (total boleh berubah). **Hapus dari daftar** (pengurus): alasan wajib (mis. dipindah, dihapuskan); barang tidak dihapus permanen, hanya disembunyikan, riwayat tetap.
- **Lembar cek** (pengurus `facilities.manage` atau wali kamar aktif kamar itu): tanggal = hari ini, semua barang aktif kamar dengan jumlah per kondisi; **total tiap barang tidak boleh berubah** di lembar cek (tambah/kurang unit lewat Ubah oleh pengurus); catatan pemeriksaan ≤ 200. Tersimpan sebagai satu pemeriksaan (`dm_inventory_checks`: tanggal, pemeriksa, jumlah barang, jumlah unit bermasalah).
- **Riwayat** `dm_inventory_events`: tambah, ubah, ubah kondisi (dari lembar cek), hapus — jumlah per kondisi sebelum & sesudah, pelaku, waktu.
- Audit `dormitory.inventory_item_added|updated|removed`, `dormitory.inventory_checked` (kamar, barang, jumlah) tanpa isi catatan.

### 8.2 Halaman

- Halaman kamar → tab **Inventaris**: daftar barang (jumlah, rincian kondisi, nomor), "Terakhir dicek {tanggal} oleh {nama}", tombol **Tambah barang** & **Ubah/Hapus** (pengurus), **Cek inventaris** (lembar), dan riwayat 50 perubahan terakhir.
- Halaman **Cek inventaris** (`/asrama/kamar/{kamar}/cek-inventaris`): lembar isian semua barang (pola lembar isian, bukan pop-up).
- Menu **Asrama → Inventaris** (`/asrama/inventaris`, izin lihat fasilitas): ringkasan per asrama & kamar (barang, unit, unit bermasalah, terakhir dicek), saringan asrama & "Hanya kamar dengan barang bermasalah"; **Unduh .xlsx** semua barang.
- **Kamar saya**: ringkasan inventaris per kamar + tombol **Cek inventaris**.
- Tanpa izin akses baru.

### 8.3 Hasil pembangunan DM-12 (2026-12-04)

- Migrasi `2026_12_04_400012_create_dm_inventory_tables` (`dm_inventory_items` jumlah per kondisi + CHECK total 1–500, nomor inventaris unik per asrama untuk barang aktif; `dm_inventory_checks`; `dm_inventory_events`). **Tanpa izin akses baru.**
- `Domain/Inventory/{InventoryCondition, InventoryException}`; `Application/Inventory/{ManageInventory, InventoryDirectory, InventoryExport}`; `InventoryController` (`GET asrama/inventaris`, `/unduh`, `POST asrama/kamar/{kamar}/inventaris`, `PATCH …/inventaris/{barang}`, `POST …/inventaris/{barang}/hapus`, `GET|POST asrama/kamar/{kamar}/cek-inventaris`); `RoomController::show` prop `inventory` (tab Inventaris); `MyRoomsController` prop `inventory`.
- Halaman `pages/dormitory/inventory.tsx`, `pages/dormitory/inventory-check.tsx`; komponen `components/dormitory/inventory-forms.tsx`; tab **Inventaris** di halaman kamar (juga bagi pengguna yang hanya melihat fasilitas); Kamar saya (ringkasan + Cek inventaris); menu **Inventaris**.
- Uji: `tests/Feature/Dormitory/InventoryTest.php` (awalan `dmb`, 3 test).

## 9. DM-13 Kelebihan muatan darurat dengan izin khusus [OWNER 2026-12-04 — rincian disetujui] — SELESAI (commit `6a221cc`)

Pengecualian **terbatas** dari aturan kapasitas PRD-008 (§1 tujuan, §5.3, §8.2 "darurat bukan jalan pintas kapasitas"). Di luar jalur ini aturan kapasitas tetap 100%.

| ID       | Topik       | Keputusan                                                                                                                                                                                                          |
| -------- | ----------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| OD-DA-19 | Izin khusus | **Diajukan pengurus** (`dormitory.residents.manage`), **disetujui Kepala Asrama** (izin baru `dormitory.overflow.approve`, juga Admin Yayasan) yang **bukan pengajunya**; dilaksanakan saat disetujui              |
| OD-DA-20 | Batas       | Paling banyak **+2 santri** kelebihan muatan per kamar; **tanggal batas wajib**, paling lama **30 hari** dari hari diajukan                                                                                        |
| OD-DA-21 | Jalur       | **Tempatkan** santri (belum tinggal di asrama) dan **pindahkan** santri yang sedang tinggal (mutasi darurat ke kamar penuh)                                                                                        |
| OD-DA-22 | Pengaman    | Jenis kelamin & kelayakan **tidak pernah dikecualikan**; santri kelebihan muatan **tanpa bed/loker**; kategori + alasan + tanggal batas; tanda merah & kartu Beranda bila lewat batas; **tanpa tindakan otomatis** |

### 9.1 Data & aturan [ASUMSI disetujui owner 2026-12-04]

- Tabel `dm_overflow_requests`: kamar tujuan (asrama, lembaga pemilik), jenis `TEMPATKAN`/`PINDAH`, santri, penempatan asal (untuk pindah), kategori (Kesehatan, Keamanan, Konflik, Fasilitas, Lainnya — sama dengan mutasi darurat), alasan 10–500, **tanggal batas** (hari ini s.d. +30 hari), status `DIAJUKAN` → `DISETUJUI` / `DITOLAK` (alasan wajib) / `DIBATALKAN` (pengaju), pemutus, penempatan hasil. Satu pengajuan terbuka per santri.
- Pengajuan memeriksa langsung: kamar aktif, **jenis kelamin**, **kelayakan** (pendaftaran di lembaga di bawah pemilik), santri belum tinggal di asrama (tempatkan) atau sedang Aktif di kamar lain (pindah), dan **sisa slot kelebihan muatan** kamar (< 2). Hak pengaju: `residents.manage` di pemilik kamar tujuan (dan pemilik kamar asal untuk pindah).
- **Disetujui = langsung dilaksanakan** dalam satu transaksi berkunci (semua pemeriksaan diulang): penempatan Aktif baru **tanpa bed/loker** dengan `overflow_until` = tanggal batas; untuk pindah, penempatan lama Selesai (alasan Mutasi) dan pengajuan mutasi biasa santri itu gugur. Pengajuan yang tidak lagi sah (mis. santri sudah keluar) gagal disetujui dan bisa ditolak.
- Kamar dengan santri kelebihan muatan otomatis berstatus **Kelebihan muatan** (aturan lama), jadi penempatan biasa ke kamar itu tetap ditolak.
- **Keluar dari kelebihan muatan**: tombol **Ganti bed/loker** pada santri itu memberi bed/loker bila sudah ada slot kosong (pemeriksaan kapasitas biasa), lalu tandanya hilang; atau check-out / mutasi seperti biasa. Tidak ada tindakan otomatis saat lewat batas.
- Tanda **Kelebihan muatan darurat s.d. {tanggal}** (merah bila lewat batas) di daftar penghuni kamar & Kamar saya; kartu Beranda **Kelebihan muatan darurat lewat batas** (pengurus) dan **Pengajuan kelebihan muatan menunggu** (penyetuju).
- Audit `dormitory.overflow_requested|approved|rejected|cancelled` (santri, kamar, jenis, kategori, batas) tanpa isi alasan.

### 9.2 Halaman

- Menu **Asrama → Kelebihan muatan** (`/asrama/kelebihan-muatan`): tab **Menunggu persetujuan**, **Berjalan** (lewat batas di atas), **Riwayat**; tombol **Ajukan** (pop-up: jenis, kamar tujuan, cari santri, kategori, alasan, tanggal batas). Setujui / Tolak / Batalkan lewat pop-up konfirmasi.

### 9.3 Hasil pembangunan DM-13 (2026-12-04)

- Migrasi `2026_12_04_400013_create_dm_overflow_requests_table` (`dm_overflow_requests` + indeks unik parsial satu pengajuan DIAJUKAN per santri, CHECK jenis/kategori/status/alasan; `dm_placements.overflow_request_id` + `overflow_until` dengan CHECK: hanya penghuni, tanpa bed & loker).
- Izin baru `dormitory.overflow.approve` (Kepala Asrama, Admin Yayasan) → wajib `php artisan educore:sync-access`. Pengajuan memakai izin `dormitory.residents.manage` yang sudah ada.
- `ManagePlacements::placeOverflow` (maks. 2 per kamar, jenis kelamin & kelayakan tetap dicek, Pindah = mutasi) dan `changeResources` (keluar dari kelebihan muatan hanya bila ada slot biasa); `Domain/Overflow/OverflowException`; `Application/Overflow/{ManageOverflow, OverflowDirectory}`; `OverflowController` (`GET asrama/kelebihan-muatan`, `/calon`, `POST asrama/kelebihan-muatan`, `POST /{pengajuan}/setujui|tolak|batalkan`); kartu Beranda `dormitory.overflow_pending` & `dormitory.overflow_overdue`.
- Halaman `pages/dormitory/overflow.tsx`; tanda "Kelebihan muatan darurat s.d. …" di daftar penghuni kamar; menu **Kelebihan muatan**.
- Uji: `tests/Feature/Dormitory/OverflowTest.php` (awalan `dmc`, 2 test); `AccessCatalogTest` (+1 permission).

## 10. DM-14 Pindah asrama ke lembaga pemilik lain [OWNER 2026-12-04 — rincian disetujui] — SELESAI (commit `f1c09fa`)

Mencabut sebagian OD-DM-01 PRD-008 ("pemilik tidak bisa dipindah"): pemilik **bisa** dipindah lewat jalur ini saja; aturan LEMBAGA/UNIT aktif tetap.

| ID       | Topik        | Keputusan                                                                                                                                                                                                    |
| -------- | ------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| OD-DA-23 | Riwayat      | **Seluruh data asrama ikut pindah** ke pemilik baru dalam satu transaksi (gedung s.d. inventaris). Pemilik lama tidak lagi melihatnya; perpindahan tercatat di riwayat pemilik + log audit                   |
| OD-DA-24 | Penghuni     | Santri yang tidak terdaftar di lembaga di bawah pemilik baru (OD-DM-02) **tetap tinggal** dan otomatis bertanda **Perlu ditinjau**; jumlahnya tampil di pratinjau; tidak ada yang dikeluarkan                |
| OD-DA-25 | Pelanggaran  | Jenis pelanggaran yang dipakai catatan asrama ini **disalin** ke katalog pemilik baru: dicocokkan menurut nama, bila tidak ada dibuat baru **nonaktif**. Poin & riwayat utuh; batas sanksi ikut pemilik baru |
| OD-DA-26 | Hak & syarat | Butuh `dormitory.facilities.manage` di pemilik **lama dan baru** (praktisnya Admin Yayasan). Ditolak bila masih ada mutasi, kelebihan muatan, atau izin santri yang **menunggu persetujuan**                 |

### 10.1 Data & aturan [ASUMSI disetujui owner 2026-12-04]

- Tabel `dm_dormitory_owner_changes`: asrama, pemilik lama & baru, alasan (5–300, wajib), ringkasan jumlah (gedung, kamar, penghuni Aktif, Perlu ditinjau, jenis pelanggaran dicocokkan/dibuat), pelaku, waktu. Tidak bisa diubah/dihapus.
- Pemilik baru: LEMBAGA/UNIT **aktif**, bukan pemilik sekarang, dalam cakupan `facilities.manage` pengguna. Asrama nonaktif juga boleh dipindah.
- **Satu transaksi**, kunci baris asrama: semua tabel ber-`organization_id` milik asrama ini diperbarui (gedung, kamar, bed, loker, penempatan, wali kamar, mutasi — sisi asal & sisi tujuan, absen, jenis absen, izin, kunjungan & jadwal, pelanggaran, inventaris & pemeriksaan, kelebihan muatan, proses akhir tahun) beserta **kios asrama** (Core). FK pemilik dibuat DEFERRABLE; pemeriksaan ditunda selama pembaruan lalu dipaksa di akhir (`SET CONSTRAINTS ALL IMMEDIATE`), sehingga database tetap menjamin rantai pemilik konsisten.
- **Pengajuan terbuka** yang memblokir: mutasi Diajukan dari/ke asrama ini, kelebihan muatan Diajukan, izin santri Menunggu. Pesan menyebut jumlah dan arah ke halaman masing-masing.
- **Biaya asrama** (PRD-003 §20): tagihan yang sudah terbit tetap di lembaga lamanya; tagihan bulan berikutnya mengikuti jenis biaya lembaga pemilik baru. **Tahun ajaran** pelanggaran yang sudah tercatat tetap; catatan baru memakai kalender pemilik baru.
- Audit `dormitory.owner_changed` (kode asrama, pemilik lama & baru, ringkasan jumlah) tanpa isi alasan.

### 10.2 Halaman

- Detail asrama → tab **Pengaturan** → kotak pemilik: tombol **Pindahkan ke lembaga lain** (bila boleh) → pop-up: pilih lembaga pemilik baru → **pratinjau** dimuat otomatis (jumlah gedung, kamar, penghuni, santri yang akan Perlu ditinjau, jenis pelanggaran dicocokkan/dibuat, catatan biaya asrama, dan alasan bila diblokir) → alasan → **Pindahkan** (konfirmasi). Sesudah pindah, halaman tetap terbuka bila pengguna masih berhak melihat.
- Riwayat pemilik (tanggal, dari → ke, pelaku, alasan) di kotak yang sama.

### 10.3 Hasil pembangunan DM-14 (2026-12-04)

- Migrasi `2026_12_04_400014_create_dm_dormitory_owner_changes_table`: tabel riwayat pemilik + **22 FK berantai pemilik** antar-tabel Dormitory diubah menjadi `DEFERRABLE INITIALLY IMMEDIATE` (perilaku sehari-hari tetap diperiksa per perintah). **Tanpa izin akses baru.**
- `Application/Facility/MoveDormitoryOwner` (`preview`, `move`, `history`): pemetaan jenis pelanggaran, hitung santri yang akan Perlu ditinjau, pengajuan yang memblokir; Core `AttendanceKiosks::moveDormitoryKiosks`. `DormitoryController::movePreview` (`GET asrama/{asrama}/pindah-pemilik?lembaga=`, JSON, 60/menit) & `move` (`POST asrama/{asrama}/pindah-pemilik`); prop `ownerMove` & `ownerHistory` di detail asrama. Audit `dormitory.owner_changed`.
- Komponen `components/dormitory/owner-move.tsx` (kotak Lembaga pemilik + pop-up pindah dengan pratinjau) di tab Pengaturan.
- Pratinjau "akan Perlu ditinjau" menghitung santri **Aktif dan Direncanakan**, jadi bisa lebih besar dari jumlah penghuni aktif.
- Uji: `tests/Feature/Dormitory/OwnerMoveTest.php` (awalan `dmt`, 1 test skenario lengkap, termasuk pemeriksaan bahwa database tetap menolak pemilik asrama yang diubah tanpa turunannya).

## 11. DM-15 Notifikasi email [OWNER 2026-12-04 — rincian disetujui] — SELESAI (commit `df84df4`)

| ID       | Topik      | Keputusan                                                                                                                                                                                                                          |
| -------- | ---------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-DA-27 | Penerima   | **Petugas + orang tua/wali**. Petugas: izin, mutasi, dan kelebihan muatan yang menunggu persetujuan; santri terlambat kembali. Orang tua: izin anak disetujui/berangkat/kembali; pelanggaran anak dicatat. Hanya ke akun ber-email |
| OD-DA-28 | Pengiriman | **Antrean database, diproses scheduler tiap menit** (`queue:work --stop-when-empty`); tanpa queue worker terpisah; aksi pengguna tidak melambat walau SMTP bermasalah                                                              |
| OD-DA-29 | Pengaturan | Pengguna mematikan email **per jenis** di **Pengaturan → Notifikasi email** (bawaan semua aktif); tiap email memuat tautan ke halaman itu                                                                                          |
| OD-DA-30 | Waktu      | **Satu email per kejadian**; isi tanpa data pribadi sensitif (keperluan, tujuan, penjemput, alasan, kronologi), cukup ringkasan + tombol ke aplikasi                                                                               |

### 11.1 Aturan [ASUMSI disetujui owner 2026-12-04]

- **Core (dipakai modul lain)**: registri jenis email (`EmailNotificationKinds`, kelompok Untuk petugas / Untuk orang tua/wali, tampil sesuai peran), pencari penerima pemegang izin di satu lembaga (`EmailRecipients`: role tingkat Yayasan, atau penugasan aktif di lembaga itu/induknya; penugasan berfilter jenjang tidak ikut), pengirim (`SendEmailNotification`) dan email antrean (`EmailNotice`, dikirim sesudah transaksi selesai). Akun tanpa email atau nonaktif dilewati; satu email per alamat; **pelaku aksi tidak dikirimi** email tentang aksinya sendiri.
- **Penerima Asrama**: izin dicatat → `permits.approve` di pemilik asrama; mutasi biasa → `mutations.approve` di pemilik asal **dan** tujuan; kelebihan muatan → `overflow.approve`; terlambat kembali → `permits.manage`, pencatat izin, dan wali kamar aktif kamar itu (**sekali per izin**, perintah terjadwal `dormitory:notify-late` tiap 5 menit, kolom `dm_permits.late_notified_at`); izin & pelanggaran anak → orang tua/wali tercatat (kontrak Academic `GuardianChildren::guardiansOfMember`).
- Isi email pelanggaran: tanggal, jenis, poin, dan **total poin tahun ajaran**. Tombol ke Perizinan/Mutasi/Kelebihan muatan (petugas) atau Anak saya/Pelanggaran (orang tua).
- Kredensial SMTP hanya di `.env` (README §7.8). Kartu Beranda tetap ada; email hanya tambahan.
- WhatsApp: tahap terpisah (OD-DA-04), belum dirinci.

### 11.2 Hasil pembangunan DM-15 (2026-12-04)

- Migrasi Core `2026_12_04_000016_create_email_notification_opt_outs_table`; Dormitory `2026_12_04_400015_add_late_notified_at_to_dm_permits`. **Tanpa izin akses baru.**
- Core `Application/Notification/{EmailNotificationKinds, EmailRecipients, SendEmailNotification, EmailMessage, EmailNotice}`, `EmailNotificationSettingsController` (`GET|POST settings/notifikasi`), jadwal `queue:work --stop-when-empty --max-time=50 --tries=3` tiap menit. Kontrak Academic `GuardianChildren::guardiansOfMember`, `isGuardian`.
- Dormitory `Application/Notification/DormitoryEmails` (6 jenis), dipanggil dari `ManagePermits` (catat, setujui, berangkat, kembali — termasuk kembali lewat kios), `ManageMutations::request`, `ManageOverflow::request`, `ManageViolations::record`; perintah `dormitory:notify-late`.
- Halaman `pages/settings/notifications.tsx` + menu **Notifikasi email** di Pengaturan akun (peringatan bila akun belum punya email). README §7.3 (contoh `MAIL_*`), §7.7 (cron scheduler Docker), §7.8 (panduan SMTP).
- Uji: `tests/Feature/Dormitory/EmailNotificationTest.php` (awalan `dme`, 3 test).

## 12. DM-16 Notifikasi WhatsApp [OWNER 2026-12-04 — rincian disetujui] — SELESAI (DM-16a `ac2a92c`, DM-16b `516d734`)

| ID       | Topik       | Keputusan                                                                                                                                                                                                                                    |
| -------- | ----------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-DA-31 | Penyedia    | **Kapso** (mitra resmi Meta; API berformat WhatsApp Cloud API). Kredensial hanya di `.env`. Dibungkus satu antarmuka sehingga bisa pindah ke Meta langsung/penyedia resmi lain tanpa mengubah modul                                          |
| OD-DA-32 | Penerima    | **Orang tua + petugas**, keenam jenis seperti email (DM-15)                                                                                                                                                                                  |
| OD-DA-33 | Persetujuan | Orang tua: **dicatat petugas** (Operator Akademik/Admin Yayasan) di detail siswa → orang tua/wali; orang tua berakun juga bisa menyalakan/mematikan sendiri. Petugas: menyalakan sendiri di Pengaturan. Tanpa persetujuan tidak ada WhatsApp |
| OD-DA-34 | Urutan      | Dirinci & dibangun sekarang, diuji dengan **penyedia tiruan**; pengiriman sungguhan menyala setelah kredensial Kapso diisi. Disertai panduan akun & teks template untuk diajukan                                                             |

### 12.1 Aturan [ASUMSI disetujui owner 2026-12-04]

- **Saluran kedua di infrastruktur DM-15**: setiap jenis notifikasi punya email **dan** template WhatsApp. Penerima & aturan sama (pelaku aksi tidak dikirimi). WhatsApp hanya ke keanggotaan yang **punya persetujuan aktif** dan **nomor HP** di data orang; nomor `08…` diubah ke `628…`.
- **Persetujuan** (`whatsapp_consents`, per keanggotaan): sumber PETUGAS atau MANDIRI, waktu & pencatat; dicabut = disimpan waktu cabut (riwayat tetap). Balasan **BERHENTI** / **STOP** dari nomor itu mencabut persetujuan otomatis (lewat webhook pesan masuk). Pengguna berakun bisa mematikan WhatsApp **per jenis** (sama seperti email).
- **Template** utility berbahasa Indonesia, isi parameter saja (tanpa keperluan, tujuan, penjemput, alasan, kronologi); 8 template (izin menunggu, mutasi menunggu, kelebihan muatan menunggu, santri terlambat, izin anak disetujui/berangkat/kembali, pelanggaran anak). Teks persis di `docs/operations/WHATSAPP-KAPSO.md`.
- **Pengiriman**: catatan `whatsapp_messages` (penerima, nomor, jenis, template, parameter, status ANTRE → TERKIRIM → DITERIMA → DIBACA / GAGAL, kode pesan penyedia, galat) lalu job antrean (afterCommit, dicoba ulang 3 kali). Tanpa kredensial → status **NONAKTIF** (tidak dikirim, tidak error). Catatan dihapus otomatis sesudah **180 hari** (berisi nama santri).
- **Webhook** `POST /webhook/kapso` (tanpa CSRF), tanda tangan HMAC SHA256 `X-Webhook-Signature` dengan `KAPSO_WEBHOOK_SECRET`; status sent/delivered/read/failed memperbarui catatan; pesan masuk BERHENTI/STOP mencabut persetujuan.
- **DM-16b** (menyusul): halaman pemantauan (jumlah per status per bulan, perkiraan biaya, daftar gagal) dan batas pesan bulanan.

### 12.2 Halaman

- **Pengaturan → Notifikasi**: kolom **Email** dan **WhatsApp** per jenis; sakelar utama "Terima WhatsApp di 0812…" (persetujuan mandiri). Bila nomor HP kosong: arahan melengkapi data.
- **Detail siswa → Orang tua/wali**: tanda "WhatsApp: bersedia sejak … / belum" dan aksi **Catat persetujuan WhatsApp** / **Cabut** (pop-up konfirmasi) bagi pengelola data siswa.

### 12.3 Hasil pembangunan DM-16a (2026-12-04) — SELESAI (`ac2a92c`)

- Uji owner di server Debian (Docker): 8 template diajukan lewat API Kapso (`POST /{waba_id}/message_templates`) dengan skrip sekali pakai, lalu pengiriman template sungguhan berhasil. Pelajaran: sesudah mengubah `.env` di server wajib `php artisan config:clear`/`optimize:clear` — galat Kapso "Authorization header missing" ternyata karena config lama ter-cache.

- Migrasi Core `2026_12_04_000017_create_whatsapp_notification_tables` (`whatsapp_consents` dengan indeks unik satu persetujuan aktif per keanggotaan; `whatsapp_messages` dengan CHECK status & format nomor; `email_notification_opt_outs.channel` EMAIL/WHATSAPP). **Tanpa izin akses baru.**
- Core `Application/Notification/{WhatsAppGateway, KapsoWhatsAppGateway, WhatsAppTemplate, WhatsAppException, WhatsAppPhone, WhatsAppConsents, SendWhatsAppMessage}`; `SendEmailNotification::send(..., ?WhatsAppTemplate)` mengantrekan WhatsApp; `KapsoWebhookController` (`POST /webhook/kapso`); `EmailNotificationSettingsController::whatsapp` (`POST settings/notifikasi/whatsapp`); perintah `notifications:prune-whatsapp` (harian 02.15); audit `whatsapp.consent_granted|revoked`. Konfigurasi `services.kapso` + `KAPSO_*` di `.env.example`.
- Academic: `StudentProfile` baris orang tua/wali + `whatsapp_since`; `StudentGuardianController::whatsapp` (`POST siswa/{siswa}/orang-tua/{wali}/whatsapp`); komponen `components/academic/guardian-whatsapp.tsx`.
- Dormitory: `DormitoryEmails` mengirim 8 template (nama & teks di `docs/operations/WHATSAPP-KAPSO.md`).
- Halaman **Pengaturan → Notifikasi** (dulu "Notifikasi email"): kolom Email & WhatsApp per jenis, kotak persetujuan WhatsApp.
- Uji: `tests/Feature/Dormitory/WhatsAppNotificationTest.php` (awalan `dwa`, 4 test) dengan `tests/Support/FakeWhatsAppGateway.php`; format permintaan Kapso diuji dengan `Http::fake`.

### 12.4 DM-16b Pemantauan, batas, dan alat bantu [OWNER 2026-12-04 — rincian disetujui]

| ID       | Topik      | Keputusan                                                                                                                                                                      |
| -------- | ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| OD-DA-35 | Akses      | Halaman **Pemantauan WhatsApp** hanya **Admin Yayasan** (`core.settings.manage` di tingkat Yayasan), menu Pengaturan; tanpa izin baru                                          |
| OD-DA-36 | Batas      | **Batas pesan per bulan diatur di halaman** (tersimpan di database, diaudit; kosong = tanpa batas). Lewat batas: pesan dicatat **BATAS** (tidak dikirim), email tetap terkirim |
| OD-DA-37 | Biaya      | Perkiraan biaya bulan berjalan = pesan terkirim (TERKIRIM/DITERIMA/DIBACA) × `WHATSAPP_PRICE_PER_MESSAGE` di `.env` (bawaan Rp 357); ditandai "perkiraan"                      |
| OD-DA-38 | Alat bantu | `whatsapp:test {nomor}`, `whatsapp:templates` (cek status & ajukan template yang belum ada), tombol **Kirim ulang** untuk pesan GAGAL/BATAS, galat jelas bila kunci kosong     |

Aturan [ASUMSI disetujui owner 2026-12-04]:

- **Bulan** dihitung menurut zona waktu yayasan. **Terpakai** = pesan ANTRE + TERKIRIM + DITERIMA + DIBACA bulan itu (GAGAL, NONAKTIF, BATAS tidak dihitung). Pemeriksaan batas di dalam kunci per yayasan agar dua aksi bersamaan tidak melewati batas.
- **Kartu Beranda** Admin Yayasan: pemakaian ≥ 80% batas (kuning) dan batas tercapai (merah).
- **Kirim ulang**: pesan GAGAL/BATAS kembali ANTRE (tetap memeriksa batas); hanya pesan bulan berjalan.
- **Registri template** di Core: modul mendaftarkan nama, teks, dan contoh nilai template; dipakai `whatsapp:templates` (cek/ajukan lewat API Kapso, butuh `KAPSO_BUSINESS_ACCOUNT_ID`) dan `whatsapp:test` (kirim contoh). Teks di kode = teks di `docs/operations/WHATSAPP-KAPSO.md`.
- Halaman: status konfigurasi (aktif/nonaktif), pilihan bulan (12 bulan), pemakaian vs batas, perkiraan biaya, jumlah per status dan per jenis, daftar pesan gagal/terkena batas (waktu, penerima, nomor tersamar, jenis, galat) dengan Kirim ulang. Tanpa isi parameter pesan.

### 12.5 Hasil pembangunan DM-16b (2026-12-04) — SELESAI (`516d734`, diuji owner di server)

- Migrasi Core `2026_12_04_000018_create_whatsapp_settings_table` (batas per yayasan 1–1.000.000 atau kosong; status pesan **BATAS**). **Tanpa izin akses baru.**
- Core `Application/Notification/{WhatsAppUsage, WhatsAppTemplates}`; `WhatsAppGateway::templateStatuses|createTemplate` (Kapso `GET|POST /{waba_id}/message_templates`); `KapsoWhatsAppGateway::sendTemplate` menolak jelas bila kunci kosong; `SendEmailNotification` memeriksa batas di bawah kunci per yayasan; `WhatsAppMonitorController` (`GET pemantauan-whatsapp`, `POST …/batas`, `POST …/{pesan}/kirim-ulang`); kartu Beranda `core.whatsapp_quota`; perintah `whatsapp:test {nomor} {--template=}` dan `whatsapp:templates {--ajukan}`; audit `whatsapp.limit_changed`, `whatsapp.resent`. Konfigurasi baru `KAPSO_BUSINESS_ACCOUNT_ID`, `WHATSAPP_PRICE_PER_MESSAGE`.
- Dormitory: `DormitoryEmails::registerTemplates` (teks 8 template di kode, sama dengan panduan) — menggantikan skrip sekali pakai `ajukan-template-whatsapp.php`.
- Halaman `pages/core/whatsapp-monitor.tsx`, menu **Pengaturan → Pemantauan WhatsApp** (Admin Yayasan, lembaga kerja Seluruh Yayasan).
- Uji: `WhatsAppNotificationTest` +2 test (batas & kirim ulang & kartu Beranda; perintah & API template).

## 13. DM-17 WhatsApp lewat WA Web (WAHA), Kapso cadangan [OWNER 2026-12-04 — rincian disetujui]

Owner menambah jalur WA Web tidak resmi demi biaya, dengan Kapso tetap sebagai cadangan. **Risiko diterima owner**: WA Web melanggar ketentuan WhatsApp dan nomornya bisa diblokir permanen; dipakai **nomor terpisah** yang siap hilang, bukan nomor resmi yayasan.

| ID       | Topik          | Keputusan                                                                                                                                                |
| -------- | -------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-DA-39 | Penyedia utama | **WAHA** self-host (container `waha-educore` terpisah dari WAHA layanan lain, satu network Docker dengan EduCore). Kredensial hanya di `.env` (`WAHA_*`) |
| OD-DA-40 | Cadangan       | **Kapso**, otomatis **setiap kali WA Web gagal** (sesi tidak WORKING, galat kirim, waktu habis, laporan ERROR dari WhatsApp, batas harian tercapai)      |
| OD-DA-41 | Penerima       | **Semua** pesan (orang tua & petugas) lewat WA Web dulu                                                                                                  |
| OD-DA-42 | Batas bulanan  | Batas DM-16b berlaku untuk **semua pesan** (WA Web + Kapso). Perkiraan biaya hanya pesan Kapso                                                           |
| OD-DA-43 | Batas harian   | Batas harian WA Web **diatur di halaman Pemantauan** (bawaan **150**, 1–5.000); sesudah tercapai pesan hari itu lewat Kapso                              |
| OD-DA-44 | Jeda           | Jeda **acak 5–15 detik** antar pesan WA Web                                                                                                              |

### 13.1 Aturan [ASUMSI disetujui owner 2026-12-04]

- **Isi pesan WA Web** = teks template terdaftar (registri DM-16b) dengan parameter diisi; bila teksnya belum memuat BERHENTI, ditambah "Balas BERHENTI bila tidak ingin menerima pesan ini." Isi WA Web dan Kapso sama; tetap tanpa keperluan, tujuan, penjemput, alasan, kronologi.
- **Persetujuan & sakelar per jenis tidak berubah** (DM-16a): WA Web hanya ke nomor yang setuju.
- **Urutan kirim** (job antrean): WA Web bila diatur & batas harian belum tercapai → bila gagal, catat alasan lalu Kapso (template). Pesan yang sudah dialihkan tidak dicoba lewat WA Web lagi. Bila Kapso juga tidak diatur → GAGAL dengan alasan WA Web; bila keduanya tidak diatur → NONAKTIF.
- **Jeda**: slot kirim WA Web dipesan per yayasan di bawah kunci; job menunggu sampai slotnya (hanya di antrean sungguhan, tidak di antrean sync).
- **Batas harian** dihitung dari pesan saluran WA Web hari itu (zona waktu yayasan) yang terkirim atau sedang dikirim, di bawah kunci yang sama.
- **Catatan pesan**: kolom baru `channel` (WAWEB/KAPSO) dan `fallback_reason` (alasan pindah ke Kapso, ≤ 300). Pesan lama dengan kode penyedia ditandai KAPSO.
- **Webhook WAHA** `POST /webhook/waha` (tanpa login & CSRF; HMAC SHA512 hex atas isi mentah, header `X-Webhook-Hmac`, kunci `WAHA_WEBHOOK_SECRET`): `message.ack` SERVER/DEVICE/READ(PLAYED) → TERKIRIM/DITERIMA/DIBACA (tidak mundur); ERROR → dialihkan ke Kapso. `message` masuk berisi BERHENTI/STOP → cabut persetujuan; pengirim beralamat `@lid` diterjemahkan ke nomor HP lewat API WAHA. `session.status` diabaikan (status sesi dibaca langsung).
- **Pemantauan WhatsApp**: status sesi WA Web (WORKING / perlu scan QR / gagal / tidak terjangkau), jumlah per saluran, pemakaian harian vs batas harian (bisa diubah, diaudit `whatsapp.daily_limit_changed`), biaya hanya Kapso, daftar pesan bermasalah menampilkan saluran & alasan pindah. **Kartu Beranda** "Sesi WA Web terputus" untuk Admin Yayasan bila WAHA diatur tetapi sesinya tidak WORKING.
- **Alat bantu**: `whatsapp:test {nomor} --saluran=otomatis|waweb|kapso`.

### 13.2 Teknis

- Migrasi Core `2026_12_04_000019_add_channel_to_whatsapp_messages` (`whatsapp_messages.channel`, `fallback_reason`; `whatsapp_settings.web_daily_limit`, `web_next_slot_at`). Tanpa izin baru.
- Core `Application/Notification/{WhatsAppWebGateway, WahaWhatsAppWebGateway, WhatsAppWebPacer}`; `WhatsAppTemplates::render`; `SendWhatsAppMessage` (urutan WA Web → Kapso); `WahaWebhookController`; konfigurasi `services.waha` + `WAHA_BASE_URL`, `WAHA_API_KEY`, `WAHA_SESSION`, `WAHA_WEBHOOK_SECRET`.
- Panduan pasang & webhook WAHA: `docs/operations/WHATSAPP-KAPSO.md` §8.

## 14. Pertanyaan terbuka

| ID       | Topik                                 | Status                                         |
| -------- | ------------------------------------- | ---------------------------------------------- |
| OD-DA-05 | Kontak wali kamar di portal orang tua | **DIPUTUSKAN** — nama saja [OWNER, 2026-12-01] |
