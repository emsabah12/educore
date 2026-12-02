# PRD-010 — Asrama Lanjutan: Profil, Portal, Perizinan, Kunjungan, Pelanggaran, Inventaris, Notifikasi

- **Versi:** 0.2 (2026-12-01: OD-DA-05; rincian DM-8 disetujui & dibangun)
- **Versi sebelumnya:** 0.1 (urutan & keputusan awal owner; rincian DM-8 diusulkan)
- **Status:** **DISETUJUI bertahap** — urutan dan OD-DA-01 s.d. OD-DA-05 diputuskan owner; DM-8 dibangun (menunggu uji owner); tahap lain dirinci dan disetujui sebelum dibangun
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

| Tahap    | Isi                                                                                       | Status                                |
| -------- | ----------------------------------------------------------------------------------------- | ------------------------------------- |
| **DM-8** | Bagian Asrama di detail siswa & detail pegawai; portal orang tua: kamar & wali kamar anak | **Dibangun, menunggu uji owner (§4)** |
| DM-9     | Perizinan keluar/pulang santri (OD-DA-02)                                                 | Dirinci kemudian                      |
| DM-10    | Kunjungan wali santri (buku tamu kunjungan)                                               | Dirinci kemudian                      |
| DM-11    | Pelanggaran & poin asrama (OD-DA-03)                                                      | Dirinci kemudian                      |
| DM-12    | Inventaris barang kamar                                                                   | Dirinci kemudian                      |
| DM-13    | Kelebihan muatan darurat dengan izin khusus (pengecualian aturan kapasitas PRD-008 §8.2)  | Dirinci kemudian                      |
| DM-14    | Pindah asrama ke lembaga pemilik lain (PRD-008 OD-DM-01: saat ini tidak bisa)             | Dirinci kemudian                      |
| DM-15    | Notifikasi email (Core, dipakai modul lain), WhatsApp menyusul (OD-DA-04)                 | Dirinci kemudian                      |

## 4. DM-8 Bagian Asrama di detail siswa/pegawai & portal orang tua [ASUMSI disetujui owner 2026-12-01] — DIBANGUN (menunggu uji owner)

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

## 5. Pertanyaan terbuka

| ID       | Topik                                 | Status                                         |
| -------- | ------------------------------------- | ---------------------------------------------- |
| OD-DA-05 | Kontak wali kamar di portal orang tua | **DIPUTUSKAN** — nama saja [OWNER, 2026-12-01] |
