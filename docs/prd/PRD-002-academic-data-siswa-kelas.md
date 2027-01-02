# PRD-002 — Modul Academic (Akademik)

- **Versi:** 3.22 (2027-01-02: AC-16a-2 SELESAI; AC-16a-3 kesehatan santri, alamat sekolah asal, keterangan hubungan wali, email dibangun — §29)
- **Versi sebelumnya (terbaru):** 3.21 (2027-01-02: AC-16a-1 SELESAI; AC-16a-2 master data orang tua/wali dibangun — §29.2; daftar kolom Dapodik/EMIS — §30.1)
- **Versi sebelumnya:** 3.20 (2027-01-02: AC-15 SELESAI; AC-16 kelengkapan data & AC-9 Dapodik/EMIS disetujui — §29, §30; AC-16a-1 dibangun)
- **Versi sebelumnya:** 3.19 (2027-01-02: AC-15 penyusun jadwal & rekap jam — §28)
- **Versi sebelumnya:** 3.18 (2027-01-02: **AC-14 metode jadwal & periode jadwal khusus SELESAI** — §27)
- **Versi sebelumnya:** 3.17 (2026-12-11: AC-13b SELESAI; AC-13c impor jadwal pelajaran dibangun — §26), 3.16 (2026-12-11: AC-13a SELESAI; AC-13b dibangun — §26), 3.15 (2026-12-11: AC-13a impor kelas & mata pelajaran dibangun — §26), 3.14 (2026-12-11: AC-12 SELESAI; AC-13 disetujui — §26), 3.13 (AC-12c — §25.5, SELESAI `ef2b20b`), 3.12 (AC-12b — §25.4, SELESAI `125907c`), 3.11 (2026-12-10: AC-12 Jadwal gabungan disetujui — §25; AC-12a), 3.10 (menu Kalender akademik → Pengaturan akademik — §6, SELESAI `c0a6799`), 3.9 (2026-12-08: AC-11a SELESAI `8f87e2a`, AC-11b agenda di Dashboard/Kelas saya/portal SELESAI `95d3b43` — §24; AC-11 selesai), 3.8 (AC-11 disetujui, AC-11a dibangun), 3.7 (usulan rincian AC-11), 3.6 (AC-10 Dashboard Akademik SELESAI — AC-10a `8d5486e`, AC-10b `b002fef`), 3.5 (AC-10 disetujui, AC-10a dibangun), 3.4 (usulan rincian AC-10, §23), 3.3 (AC-8d-2 ekstrakurikuler, kepribadian & peringkat di halaman nilai anak — §22.6), 3.2 (AC-8d disetujui & dibangun — §22.6; OD-AC-29 s.d. OD-AC-31), 3.1 (usulan rincian AC-8d), 3.0 (AC-8c format rapor per lembaga — §22.5; OD-AC-27, OD-AC-28), 2.8 (AC-8b kelompok mapel, skala predikat, nilai huruf — §22.4; OD-AC-25, OD-AC-26), 2.6 (AC-8 Penilaian & rapor per lembaga — rincian AC-8a aspek penilaian, §22; OD-AC-11 direvisi), 2.5 (tombol modul lain di detail anak — Tagihan dari Keuangan, §21.3; kontrak `GuardianChildren`), 2.4 (AC-7b — presensi, nilai final, rapor anak, §21.3), 2.3 (HP orang tua/wali unik & pencarian nama/HP, §21.5), 2.2 (rincian AC-7, §21; AC-7a), 2.1 (AC-6c — rekap presensi mengajar bulanan, §20.4), 2.0 (AC-6b-2 — tugas pengganti, presensi siswa oleh pengganti, catatan otomatis), 1.9 (AC-1g-b — kolom NIK di impor siswa), 1.8 (AC-1g-a — NIK siswa & orang tua/wali di form), 1.7 (OD-AC-02 direvisi — NIK siswa & orang tua/wali disimpan, opsional), 1.6 (rincian AC-6 Presensi mengajar & guru pengganti — §20; rencana lama AC-6 jadi AC-7), 1.5 (rincian AC-5 Penilaian & rapor, §19), 1.4 (penyempurnaan P1–P4, §18), 1.3 (rincian AC-4, §17), 1.2 (rincian AC-3, §16; §7 akses wali kelas/guru), 1.1 (rincian AC-2, §15), 1.0 (rincian AC-1e impor siswa), 0.9 (rincian AC-1d-b anggota kelas), 0.8 (AC-1d dipecah d-a/d-b; aturan tahun ajaran lewat & tingkat kelas), 0.7 (rincian AC-1c-b2; kontrak HR `EmployeeLookup`), 0.6 (AC-1c-b dipecah b1/b2; ubah pendaftaran; pencarian orang tua lewat HP), 0.5 (AC-1c dipecah AC-1c-a/b; siswa alumni per lembaga; OD-AC-09 ubah data diri), 0.4 (rincian AC-1b), 0.3 (rincian teknis AC-1a), 0.2 (owner menyetujui semua usulan v0.1; OD-AC-04 s.d. OD-AC-07 diputuskan), 0.1 (draf pertama)
- **Status:** **AC-1 SELESAI (2026-10-20)** — AC-1a `ccc183b`, AC-1b & AC-1c-a `759ac3d`, AC-1c-b1 `1b572e8`, AC-1c-b2 `dd5744d`, AC-1d-a `0fb2643`, AC-1d-b `c7f7dd8`, AC-1e `e09a3f3` + `1938694`; **AC-2 SELESAI (2026-10-21, commit `ece7aa6`)**; **AC-3 SELESAI (2026-10-21)** — AC-3a `9a0b128`, AC-3b `26d3594`, AC-3c `2e58909`, AC-3d `6878d84` (§16); **AC-4 SELESAI (2026-10-21)** — AC-4a `5fceb18`, AC-4b `887a384`, AC-4c `98a3aac` (§17); **Penyempurnaan P1–P4 SELESAI (2026-10-22, §18)** — P1 `3027bb4`, P2 `1d076ba`, P3 `84a5053`, P4a `b7683df`, P4b `e00cad0`; **AC-5 SELESAI (2026-10-22, §19)** — AC-5a `eb9a8a8`, AC-5b `1842b9a`, AC-5c `8f7c63e`, AC-5d `d233839`; **AC-6 dirinci & disetujui (§20, 2026-10-23)**: AC-6a SELESAI (`a69c50a`), AC-6b-1 SELESAI (`443a98d`), AC-6b-2 & AC-6c dibangun 2026-10-24; **AC-1g SELESAI (2026-10-24, commit `6360f6a`)**; **AC-7 dirinci & disetujui (§21, 2026-10-28)**: **AC-7 SELESAI (2026-10-28)** — AC-7a `db7f755` + `1e17de5`, AC-7b `b51efe5`; **AC-8 dirinci (§22, 2026-11-10)**: AC-8a–AC-8c selesai (2026-11-11), rincian AC-8d menunggu persetujuan; ekspor Dapodik/EMIS, PPDB, asrama hanya digariskan
- **Bergantung pada:** PRD-000 (pondasi, F5 Kelola akses SELESAI), PRD-001 (HR-1 SELESAI — sumber data wali kelas), ADR-001
- **Referensi domain lama:** `architecture/current-architecture.md` §9–§11 (Student, Guardian, Teacher), ADR-013 (identitas manusia) di `docs.zip`

Label: **[LAMA]** = dari dokumen lama · **[OWNER]** = keputusan owner · **[ASUMSI]** = usulan baru, perlu konfirmasi.

---

## 1. Tujuan

Setiap lembaga (SMP, MTs, MA, SMK, MDA, Bahasa, Al-Qur'an) punya **data siswa/santri yang rapi dan satu sumber**: siapa siswanya, terdaftar di lembaga mana, di kelas apa pada tahun ajaran berjalan, dan siapa orang tua/walinya. Pimpinan dan koordinator melihat siswa di cakupannya tanpa melihat lembaga lain.

Prinsip:

1. Mengikuti pondasi: data disaring per pohon lembaga (PRD-000 §7), tercatat di audit log, katalog akses di kode.
2. **Satu orang, banyak pendaftaran.** Siswa SMP Unit 3 yang sore harinya santri MDA Unit 3 adalah **satu orang** dengan **dua pendaftaran** (PRD-000 §12).
3. Dibangun bertahap. PRD ini merinci **AC-1 Data Siswa & Kelas** [OWNER, OD-AC-01]. Tahap berikutnya hanya digariskan (§3).
4. Polanya sama dengan HR-1 supaya mudah dipelajari dan dirawat: Person → Membership → profil modul → riwayat bertanggal.

## 2. Pengguna

| Peran                              | Kebutuhan di AC-1                                                                              | Sumber            |
| ---------------------------------- | ---------------------------------------------------------------------------------------------- | ----------------- |
| **Operator Akademik** (role baru)  | Menambah siswa, mendaftarkan ke lembaga, mengatur kelas & anggota kelas, mencatat lulus/pindah | [OWNER, OD-AC-04] |
| Admin Yayasan                      | Semua hak Academic di seluruh yayasan; mengatur kalender akademik yayasan                      | [ASUMSI]          |
| Pimpinan Yayasan / Pimpinan Ponpes | Melihat siswa & kelas di cakupannya                                                            | [ASUMSI]          |
| Kepala Lembaga / Kepala Unit       | Melihat siswa & kelas di lembaganya beserta turunan                                            | [ASUMSI]          |
| Koordinator (mis. MDA)             | Melihat siswa & kelas di lembaga binaannya; boleh menetapkan kalender untuk jenjangnya (§4.4)  | [ASUMSI]          |
| Wali kelas / guru                  | Belum ada fitur khusus di AC-1; melihat siswa kelasnya sendiri menyusul di AC-3                | [OWNER, OD-AC-06] |
| Orang tua / wali                   | Belum login. Datanya dicatat sebagai kontak (§4.5)                                             | [OWNER]           |

## 3. Tahapan modul Academic [OWNER, 2026-10-17]

| Tahap                                       | Isi                                                                                                                                                  | Catatan                                     |
| ------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------- |
| **AC-1 Data Siswa & Kelas**                 | Kalender akademik (tahun ajaran, semester), siswa, pendaftaran per lembaga, orang tua/wali, kelas/rombel, anggota kelas, wali kelas, daftar & detail | **Dirinci di PRD ini** [OWNER, OD-AC-01]    |
| AC-1e Impor siswa                           | Impor siswa baru dari Excel/CSV, pola sama dengan HR-1e                                                                                              | Sesudah AC-1 [OWNER, OD-AC-07]              |
| AC-2 Kenaikan kelas & kelulusan             | Proses akhir tahun ajaran: naik kelas massal, tinggal kelas, lulus massal                                                                            | Dirinci di §15 [OWNER, 2026-10-20]          |
| AC-3 Mata pelajaran & jadwal                | Mapel per lembaga/tingkat, guru pengampu (pegawai HR), jadwal; wali kelas/guru melihat siswa kelasnya                                                | [OWNER, OD-AC-06]; dirinci di §16           |
| AC-4 Presensi siswa                         | Presensi harian/per pertemuan                                                                                                                        | Dirinci di §17 [OWNER, 2026-10-21]          |
| AC-5 Penilaian & rapor                      | Nilai, KKM (aturan berjenjang PRD-000 §8), rapor                                                                                                     | [LAMA §11: guru = Employee]; dirinci di §19 |
| **AC-6 Presensi mengajar & guru pengganti** | Presensi mengajar per pertemuan di tiap lembaga, jadwal piket, guru pengganti saat guru cuti/tidak hadir, rekap                                      | Dirinci di §20 [OWNER, 2026-10-23]          |
| **AC-7 Akun & portal orang tua/wali**       | Akun login orang tua/wali (dibuat operator), menu Anak saya: profil, kelas, jadwal, kalender, presensi, nilai & rapor                                | Dirinci di §21 [OWNER, 2026-10-28]          |
| **AC-8 Penilaian & rapor per lembaga**      | Aspek penilaian (tulis/praktik) per mapel, kelompok mapel & skala predikat, format rapor per lembaga, ekstrakurikuler & kepribadian                  | Dirinci di §22 [OWNER, 2026-11-10]          |
| AC-9                                        | Kelengkapan & pencocokan data Dapodik/EMIS (§30). PPDB pindah ke PRD-020, asrama ke PRD-008                                                          |                                             |

## 4. Model data AC-1

### 4.1 Konsep

```text
Person ──► Membership (orang × yayasan)
              └──► Siswa (ac_students)                     satu per membership; menyimpan NISN
                     └──► Pendaftaran (ac_enrollments)      "terdaftar di Lembaga X"
                            │                               boleh lebih dari satu lembaga sekaligus
                            └──► Anggota kelas (ac_class_members) ──► Kelas (ac_classes)
                                                                     └──► Tahun ajaran (ac_academic_years)

Person (orang tua/wali) ──► Membership ──► ac_student_guardians ◄── Siswa
```

- Nama, jenis kelamin, dan data pribadi tetap di **Person** (sama seperti pegawai). Academic tidak menyimpan nama sendiri. [LAMA ADR-013]
- Siswa **tidak otomatis punya akun login**. [LAMA §9]
- **Status siswa ada di pendaftaran, bukan di profil.** Orang yang lulus SMP tetapi masih santri MDA tetap "aktif" di MDA. Ini menjawab catatan PRD-000 §12: profil siswa hanya satu per orang dan isinya NISN saja; semua hal per lembaga ada di pendaftaran. [ASUMSI]
- Satu orang boleh sekaligus pegawai dan siswa (mis. ustadz yang juga belajar di program Bahasa) karena keduanya profil terpisah di atas Membership yang sama. [ASUMSI]

### 4.2 Tabel

Semua tabel memakai UUIDv7, `tenant_id` dengan FK gabungan per yayasan, dan prefiks `ac_`. [ASUMSI]

**`ac_students`** — profil siswa

| Field         | Aturan                                                                                     |
| ------------- | ------------------------------------------------------------------------------------------ |
| membership_id | Wajib, unik (satu profil siswa per orang per yayasan)                                      |
| nisn          | Opsional; tepat **10 digit**; unik per yayasan bila diisi [OWNER, OD-AC-02; format ASUMSI] |

**`ac_enrollments`** — pendaftaran di lembaga

| Field           | Aturan                                                                                                                                                                                                                                                                           |
| --------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| student_id      | Wajib                                                                                                                                                                                                                                                                            |
| organization_id | Wajib; node bertipe **LEMBAGA**, aktif, di yayasan yang sama (bukan Unit/Biro)                                                                                                                                                                                                   |
| student_number  | Nomor induk siswa di lembaga itu (NIS/nomor induk santri); opsional; unik **per lembaga** bila diisi (database menjaga di antara pendaftaran terbuka; service menolak nomor yang pernah dipakai siswa lain di lembaga itu) [ASUMSI]; huruf besar, angka, `.`, `/`, `-`, maks. 30 |
| start_date      | Tanggal masuk; wajib; tidak di masa depan                                                                                                                                                                                                                                        |
| entry_type      | `BARU` (siswa baru) \| `PINDAHAN` (dari sekolah lain)                                                                                                                                                                                                                            |
| end_date        | Kosong = masih terdaftar; ≥ start_date                                                                                                                                                                                                                                           |
| end_reason      | Wajib saat ditutup: `LULUS`, `PINDAH`, `MENGUNDURKAN_DIRI`, `DIKELUARKAN`, `MENINGGAL`, `LAINNYA` (+ catatan)                                                                                                                                                                    |

- Maksimal **satu pendaftaran terbuka per siswa per lembaga** (partial unique index). Lembaga berbeda boleh bersamaan (SMP + MDA).
- Daftar ulang setelah keluar = pendaftaran baru; riwayat lama tetap.

**`ac_academic_calendars`**, **`ac_academic_years`**, **`ac_terms`** — kalender akademik (§4.4)

| Tabel                   | Field utama                                                                     | Aturan                                                                                            |
| ----------------------- | ------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------- |
| `ac_academic_calendars` | name, is_default                                                                | Satu kalender **default** per yayasan (dibuat otomatis); kalender lain opsional                   |
| `ac_academic_years`     | calendar_id, name (mis. `2026/2027`), start_date, end_date, is_current          | Tidak tumpang tindih dalam satu kalender; maksimal satu `is_current` per kalender                 |
| `ac_terms`              | academic_year_id, name (mis. `Semester Ganjil`), sequence, start_date, end_date | 1–4 per tahun ajaran (semester, catur wulan); di dalam rentang tahun ajaran, tidak tumpang tindih |

**`ac_classes`** — kelas / rombongan belajar

| Field                | Aturan                                                                                                                 |
| -------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| organization_id      | Wajib; lembaga aktif                                                                                                   |
| academic_year_id     | Wajib; tahun ajaran dari kalender yang **berlaku** untuk lembaga itu (§4.4)                                            |
| grade                | Tingkat, angka 1–12 (SMP/MTs 7–9, MA/SMK 10–12, MDA Ula 1–4, dst.)                                                     |
| name                 | Nama rombel, mis. `VII-A`, `Ula 2 Putri`; wajib, maks. 50; unik per lembaga per tahun ajaran                           |
| homeroom_employee_id | Wali kelas; opsional; **pegawai aktif yang punya penempatan berjalan di lembaga itu** (dibaca lewat kontrak publik HR) |
| is_active            | Tidak dihapus bila sudah punya anggota; nonaktif = tidak bisa diisi siswa baru                                         |

**`ac_class_members`** — anggota kelas

| Field                 | Aturan                                                                                  |
| --------------------- | --------------------------------------------------------------------------------------- |
| class_id              | Wajib                                                                                   |
| enrollment_id         | Wajib; pendaftaran **terbuka** di lembaga yang sama dengan kelas                        |
| start_date / end_date | Kosong = masih di kelas ini; pindah kelas = tutup lama + buka baru dalam satu transaksi |

- Satu pendaftaran hanya boleh berada di **satu kelas terbuka per tahun ajaran**.
- Pendaftaran ditutup (lulus/pindah/…) → keanggotaan kelas yang terbuka ikut ditutup di tanggal yang sama.

### 4.3 Invarian

1. Tambah siswa baru = Person + Membership + Siswa + pendaftaran pertama (+ kelas bila dipilih), **dalam satu transaksi**. Bila satu langkah gagal, semuanya batal. (Pola HR-1 §4.4.)
2. Menutup pendaftaran **tidak** menghapus Person, Membership, akun, profil pegawai, maupun pendaftaran di lembaga lain.
3. Tidak ada hapus permanen untuk siswa, pendaftaran, dan anggota kelas. Salah input diperbaiki lewat ubah; tercatat di audit.
4. Kelas dan siswanya selalu di lembaga yang sama; database menjaga lewat FK gabungan bila memungkinkan, sisanya diperiksa di service.

### 4.4 Tahun ajaran: default yayasan, lembaga boleh beda [OWNER, OD-AC-03]

Mekanisme [ASUMSI]:

- Tiap yayasan punya **Kalender Yayasan** (default). Admin Yayasan boleh membuat kalender lain, mis. **Kalender MDA** bila MDA memakai periode berbeda.
- Kalender yang dipakai sebuah lembaga ditentukan oleh **aturan berjenjang** `academic.calendar` (PRD-000 §8, sudah ada): kosong = Kalender Yayasan. Admin Yayasan atau Koordinator MDA bisa menetapkan "Kalender MDA" untuk **jenjang MDA**, dan Yayasan bisa **mengunci**-nya.
- Keuntungan: tidak ada mekanisme baru; urutan "terdekat menang, kecuali dikunci" sudah teruji.
- **Tahun ajaran berjalan** sebuah lembaga = tahun `is_current` di kalender yang berlaku untuknya. Halaman kelas dan siswa menampilkan tahun ini secara default.
- Kalender, tahun ajaran, dan semester hanya dikelola di lembaga kerja **Seluruh Yayasan** (seperti Katalog SDM).

Rincian AC-1a [disetujui owner 2026-10-17]:

- **Kalender Yayasan** dibuat otomatis (seeder, dan saat halaman Kalender akademik pertama kali dibuka). Kalender tidak dihapus dan tidak dinonaktifkan di AC-1; namanya boleh diubah.
- **Tahun ajaran** dibuat bersama semesternya dalam satu form: nama `YYYY/YYYY` (tahun kedua = tahun pertama + 1), tanggal mulai & selesai (maks. 18 bulan), 1–4 semester berurutan yang tidak tumpang tindih dan berada di dalam rentang tahun ajaran. Nama semester bebas (mis. `Semester Ganjil`, `Caturwulan 1`). Tahun ajaran & semester boleh diubah; tidak dihapus.
- **Jadikan tahun berjalan**: memindahkan tanda berjalan di kalender itu (tetap maksimal satu). Tidak otomatis berganti menurut tanggal.
- **Pemakaian kalender**: di halaman Kalender akademik, Admin Yayasan menetapkan kalender untuk **jenjang** tertentu (mis. semua MDA → Kalender MDA) atau untuk **lembaga** tertentu, opsional dikunci. Disimpan sebagai aturan `academic.calendar` lewat mekanisme aturan berjenjang (PRD-000 §8, termasuk audit nilai lama & baru). Halaman yang sama menampilkan tabel ringkas: tiap lembaga aktif → kalender yang berlaku & tahun ajaran berjalannya.
- Halaman umum untuk Kepala Lembaga/Koordinator mengubah aturan berjenjang belum ada; sampai ada, pemakaian kalender diatur Admin Yayasan. [ASUMSI]

Keputusan teknis AC-1a [ASUMSI, 2026-10-17]:

- Nama tahun ajaran juga boleh tahun Hijriah (mis. `1447/1448`); tanggal mulai tidak harus di tahun yang tertulis di nama.
- Tahun ajaran **pertama** di sebuah kalender otomatis menjadi tahun berjalan.
- Mengubah jumlah semester: semester yang ada diperbarui sesuai urutan, kelebihannya dihapus. Kelak (nilai/rapor) foreign key akan menolak penghapusan semester yang sudah dipakai.
- Pemakaian kalender tidak bisa "dihapus"; untuk kembali, tetapkan target itu ke Kalender Yayasan.
- Aturan pemakaian di tingkat Yayasan tanpa jenjang tidak dipakai (sama dengan Kalender Yayasan).
- **Contoh tahun ajaran** (Juli–Juni, dua semester) hanya dibuat seeder data uji (local/testing). Di production, Admin Yayasan mengisi tahun ajaran sendiri sesuai keputusan yayasan.
- Anggota kelas menyimpan `organization_id` & `academic_year_id` kelasnya sehingga **database** menjamin kelas & pendaftaran di lembaga yang sama dan satu kelas terbuka per tahun ajaran (diuji langsung di PostgreSQL 16).

### 4.5 Data pribadi siswa & orang tua/wali [OWNER, OD-AC-02]

Prinsip yang sama dengan pegawai (PRD-001 §4.5): **minimal**, dengan tambahan NISN dan kontak orang tua/wali. **Revisi 2026-10-23 [OWNER]:** NIK disimpan sebagai penanda unik orang (lihat "NIK" di bawah).

| Data                                    | Tempat                | Aturan                                       |
| --------------------------------------- | --------------------- | -------------------------------------------- |
| name, gender                            | `persons`             | **Nama dan jenis kelamin wajib** untuk siswa |
| birth_place, birth_date, phone, address | `persons` (sudah ada) | Opsional, aturan sama dengan pegawai         |
| nisn                                    | `ac_students`         | §4.2                                         |
| student_number                          | `ac_enrollments`      | §4.2                                         |

**Orang tua/wali** dicatat sebagai **Person + Membership** (bukan teks bebas di siswa) [OWNER, OD-AC-05]:

- Alasannya: kakak-adik berbagi orang tua yang sama tanpa input ulang, dan akun orang tua (AC-7) kelak tinggal ditambahkan pada Person yang sama. [LAMA §9–§10]
- Isian: nama (wajib), jenis kelamin (opsional), nomor HP (opsional), hubungan.
- **`ac_student_guardians`**: student_id, guardian_membership_id, relation `AYAH` \| `IBU` \| `WALI` \| `LAINNYA`, is_primary_contact. Satu siswa maksimal 4 orang tua/wali; maksimal satu kontak utama; orang yang sama tidak dobel untuk satu siswa.
- Membuat orang tua/wali **tidak** membuat akun login dan **tidak** memberi akses apa pun.
- Pekerjaan, penghasilan, pendidikan orang tua, dan No. KK **tidak** disimpan di AC-1 (dibutuhkan ekspor Dapodik/EMIS kelak). **Diperbarui AC-16 (§29)** [OWNER, 2027-01-02].
- **NIK [OWNER, 2026-10-23]** — AC-1g-a (form) dan AC-1g-b (impor siswa) dibangun 2026-10-24: siswa dan orang tua/wali boleh punya NIK, disimpan lewat Core `person_identifiers` (terenkripsi, unik di seluruh EduCore; aturan sama dengan pegawai, PRD-001 §4.5). **Opsional** untuk siswa & orang tua [ASUMSI, disetujui 2026-10-23] karena data lama belum lengkap. Isian: form tambah/ubah siswa, form orang tua/wali, dan impor siswa. Orang tua dengan NIK yang sudah tercatat = **orang yang sama** (dipakai ulang, mis. kakak-adik), lebih pasti daripada pencocokan HP. NIK anak tampil tersamar dan hanya bagi yang boleh melihat data pribadi siswa; yayasan disarankan mencantumkannya di persetujuan pendaftaran (UU PDP).
    - Rincian AC-1g-a [ASUMSI, mengikuti aturan pegawai]:
        - **Tambah siswa**: NIK siswa opsional. Bila sudah milik anggota yayasan ini, pemiliknya ikut di kotak "mungkin orang yang sama" (bertanda "NIK sama", walau namanya beda) dan simpan ditolak sampai operator memilih orang itu atau memperbaiki NIK — pilihan "Orang berbeda" tidak berlaku untuk NIK yang sama. Milik orang di yayasan lain → pesan umum tanpa nama. Orang lama dengan nama sama yang sudah ber-NIK (pasti beda) hanya menjadi calon bila tanggal lahirnya juga sama.
        - **Memilih orang yang sama**: NIK yang diisi melengkapi NIK kosong; bila berbeda dari yang tercatat, ditolak (sama dengan aturan NISN).
        - **Orang tua/wali (form tambah siswa & tambah di detail)**: NIK opsional. Urutan pencocokan: NIK tercatat di yayasan ini → orang itu dipakai ulang (nama/HP lama tidak ditimpa); nama + HP sama dan orang lama belum ber-NIK → dipakai ulang dan NIK-nya dilengkapi; orang lama ber-NIK lain → orang baru. NIK milik orang di yayasan lain → ditolak di isiannya.
        - **Ubah data diri siswa**: NIK lengkap tampil di form; boleh dilengkapi/diperbaiki, tidak bisa dikosongkan. Detail siswa: NIK tersamar + peringatan bila digit tanggal lahir/jenis kelamin di NIK tidak cocok.
        - **Ubah orang tua/wali**: NIK lengkap tidak dikirim ke browser; kolom kosong = tetap, diisi = melengkapi/memperbaiki. Orang yang juga pegawai/siswa: NIK-nya diubah dari menu masing-masing. Daftar orang tua/wali di detail menampilkan NIK tersamar.
        - Audit hanya mencatat nama field `nik`.
    - Rincian AC-1g-b (impor siswa) [ASUMSI, mengikuti aturan NISN & form]:
        - Kolom baru (semua opsional, format Teks): `nik` (setelah `nisn`), `nik_ayah`, `nik_ibu`, `nik_wali` (setelah HP masing-masing).
        - **NIK siswa**: milik anggota yayasan dengan **nama sama** → orang itu, hanya didaftarkan ke lembaga ini (mode "LAMA", sama dengan kecocokan NISN); nama lain → Salah (nama pemilik tidak disebut); milik orang di luar yayasan → Salah (pesan umum); sudah terdaftar aktif di lembaga ini → Salah; NISN baris berbeda dari NISN orang itu → Salah. Siswa lama lewat NISN: NIK harus milik orang itu atau orang itu belum ber-NIK.
        - **NIK ayah/ibu/wali**: milik anggota yayasan → orang itu dipakai ulang saat simpan; milik orang di luar yayasan → Salah; sama dengan NIK siswa atau orang tua lain di baris yang sama → Salah; NIK tanpa nama → Salah.
        - Salah juga: NIK bukan 16 angka, tersimpan sebagai angka Excel, NIK siswa dobel di file. Peringatan: NIK siswa tidak cocok dengan tanggal lahir/jenis kelamin.
        - Peringatan nama sama dilewati bila kedua orang ber-NIK dan tanggal lahirnya beda.

Siswa umumnya **anak di bawah umur**, maka:

- Tempat/tanggal lahir, HP, alamat siswa, serta seluruh data orang tua/wali hanya tampil bagi pemilik `academic.students.view_personal`.
- Audit log hanya mencatat **nama field** yang berubah, bukan nilainya.
- Data pribadi tidak masuk log aplikasi maupun pesan error.

**Mencegah orang ganda**: sama dengan HR [OWNER, 2026-10-17] — peringatan bila **nama sama** dengan anggota yayasan ini (tanggal lahir orang lama ditampilkan), admin boleh lanjut dengan konfirmasi. Untuk siswa, NISN yang sama **ditolak** (bukan peringatan). Saat memilih orang tua/wali, form menawarkan orang tua yang sudah ada (pencarian nama atau nomor HP, §21.5) sebelum membuat yang baru [OWNER, 2026-10-28].

Rincian AC-1b [OWNER, 2026-10-17 — usulan A, B, C disetujui]:

- **A. Orang yang sama** (mis. santri MDA yang mendaftar SMP): form **tidak** menampilkan daftar seluruh anggota yayasan. Bila nama yang diketik sama (tanpa beda huruf besar/kecil & spasi ganda) dengan anggota aktif yayasan ini, muncul maks. 5 calon dengan keterangan peran Academic dan tanggal lahir, mis. _"Ahmad Fauzi — siswa MDA Unit 3, lahir 2013-04-12"_. Operator memilih **"Ini orang yang sama"** (hanya pendaftaran baru; profil siswa dibuat bila belum ada) atau **"Orang berbeda"** (orang baru). ID calon yang dikirim browser diperiksa ulang: wajib termasuk orang dengan nama itu.
- Untuk orang yang sama: nama **tidak** diubah; data pribadi yang diisi hanya **melengkapi yang masih kosong** (data yang dicatat lembaga lain tidak tertimpa); NISN yang diisi harus sama dengan yang tercatat, atau melengkapi bila masih kosong.
- **B. Orang tua yang sudah ada**: bila **nama dan nomor HP** sama persis dengan anggota yayasan, orang itu dipakai ulang (kakak-adik berbagi orang tua); pesan berhasil menyebutnya. Nama sama tetapi HP berbeda/kosong = orang baru. **Nama berbeda dengan HP yang sudah dipakai orang tua/wali lain = ditolak** (HP unik, OD-AC-19). Pencarian & pemilihan orang tua di form Tambah siswa dan detail siswa (§21.5).
- Kontak utama hanya dipasang bila siswa **belum** punya kontak utama, agar kontak yang dicatat lembaga lain tidak berubah diam-diam; orang tua yang sudah tertaut ke siswa itu tidak dibuat ulang. [ASUMSI]
- Gagal di langkah mana pun (mis. orang tua ditulis dua kali) → tidak ada yang tersimpan, termasuk orang & keanggotaan baru.
- **Pesan kesalahan jelas** [OWNER, 2026-10-18]: sebelum membuat orang baru, semua masalah dikumpulkan **sekaligus** dan ditandai di isiannya masing-masing (jenis kelamin kosong, NISN terpakai, nomor induk terpakai) bersama kotak peringatan nama sama. Bila NISN yang diisi milik salah satu calon nama sama, pesan NISN menunjuk ke kotak peringatan (kemungkinan orang yang sama) tanpa membuka data orang lain. Di atas tombol Simpan tampil ringkasan "Ada N isian yang perlu diperbaiki" beserta nama isiannya.
- ~~Pencarian orang tua lewat nomor HP yang cocok persis, tanpa nama anak~~ (AC-1c-b2, [OWNER, 2026-10-18]) — **diganti 2026-10-28** dengan pencarian nama/HP, §21.5 (OD-AC-20).
- **C. Menu sementara**: menu **Siswa** (pemilik `academic.students.manage`) mengarah ke `/siswa/tambah`; setelah simpan, form kosong kembali dengan notifikasi. Daftar siswa menyusul di AC-1c. Pilihan kelas di form menyusul setelah kelas ada (AC-1d).

## 5. Siapa melihat apa

### 5.1 Permission baru (di modul Academic, disinkronkan lewat `educore:sync-access`) [ASUMSI]

| Permission                        | Isi                                                                                    |
| --------------------------------- | -------------------------------------------------------------------------------------- |
| `academic.students.view`          | Daftar & detail siswa: nama, NISN, nomor induk, lembaga, kelas, status, riwayat        |
| `academic.students.view_personal` | Data pribadi siswa + data orang tua/wali (§4.5)                                        |
| `academic.students.manage`        | Tambah siswa, ubah profil, pendaftaran (tambah/tutup), orang tua/wali                  |
| `academic.classes.manage`         | Buat/ubah/nonaktifkan kelas, wali kelas, masukkan/pindahkan/keluarkan siswa dari kelas |
| `academic.calendar.manage`        | Kalender, tahun ajaran, semester (hanya di tingkat Yayasan)                            |

Melihat kelas cukup dengan `academic.students.view`.

### 5.2 Role [OWNER, OD-AC-04]

| Role                                              | Permission Academic                                  | Lingkup                                       |
| ------------------------------------------------- | ---------------------------------------------------- | --------------------------------------------- |
| **Operator Akademik** (baru, `operator-akademik`) | students.view, view_personal, manage, classes.manage | Penugasan di lembaga (atau unit) + turunannya |
| Admin Yayasan                                     | kelimanya                                            | Seluruh yayasan                               |
| Pimpinan                                          | students.view + view_personal                        | Cakupan penugasannya                          |
| Kepala Lembaga                                    | students.view + view_personal                        | Lembaganya + turunan                          |
| Koordinator                                       | students.view                                        | Lembaga binaannya                             |
| Staf                                              | —                                                    | —                                             |

**Beda dengan HR**: data siswa dikelola **di tiap lembaga** oleh operator/TU lembaga itu, bukan satu pintu di pusat, karena siswa masuk dan keluar di lembaga dan jumlahnya jauh lebih banyak dari pegawai. Diputuskan owner (OD-AC-04).

Role **Operator Akademik** ditawarkan sebagai role penugasan di halaman Kelola akses (F5b) lewat `AccessCatalog::offerAsAssignmentRole`. Mengatur kalender (`academic.calendar.manage`) tetap hanya Admin Yayasan, sedangkan aturan `academic.calendar` per jenjang mengikuti hak aturan berjenjang yang sudah ada (PRD-000 §8.3).

### 5.3 Aturan penyaringan

Siswa terlihat bila **salah satu pendaftarannya** ada di `visibleNodeIds('academic.students.view')` dan di dalam lembaga kerja aktif (PRD-000 §7.2):

- Siswa **aktif**: pendaftaran yang masih terbuka.
- Siswa yang sudah **keluar/lulus**: pendaftaran yang sudah ditutup **tetap dihitung**, sehingga setiap lembaga melihat alumni/riwayat siswanya — termasuk siswa yang lulus MDA tetapi masih aktif di SMP (MDA tetap melihatnya sebagai alumni). [tafsiran 2026-10-18: aturan "pendaftaran terakhir" ala HR tidak cocok karena status siswa per lembaga, bukan per orang]
- **Status di daftar dihitung terhadap lembaga yang terlihat** (dan saringan lembaga): _Aktif_ = punya pendaftaran terbuka di sana; _Keluar/lulus_ = pernah terdaftar di sana tetapi tidak ada lagi yang terbuka. Admin Yayasan melihat status seluruh yayasan.
- Di detail, **semua** pendaftaran siswa yang terlihat ikut tampil (mis. Kepala SMP Unit 3 melihat bahwa siswanya juga santri MDA Unit 3). [ASUMSI]
- **Kelas** terlihat bila lembaganya di dalam cakupan.
- **Mengelola** siswa/kelas hanya pada lembaga di dalam cakupan izin kelola. Operator SMP tidak bisa menutup pendaftaran MDA siswa yang sama.

Saringan dijalankan di query database sebelum paginasi. Di luar cakupan → **404**; di dalam cakupan tanpa izin aksi → **403** (OD-13).

## 6. Halaman AC-1

Menu baru **Siswa** (`/siswa`) dan **Kelas** (`/kelas`) bagi pemilik `academic.students.view`; menu **Kalender akademik** (`/akademik/kalender`) bagi pemilik `academic.calendar.manage`, hanya di lembaga kerja Seluruh Yayasan. [ASUMSI]

> **Ganti nama [OWNER, 2026-12-09]:** menu & halaman **Kalender akademik** sekarang bernama **Pengaturan akademik** (kelompok Pengaturan), agar tidak tertukar dengan **Agenda akademik** (§24). Isi, alamat (`/akademik/kalender`), izin, dan tab-nya (Tahun ajaran, Pemakaian kalender, Mode presensi, Penilaian) tetap. Istilah _kalender akademik_ tetap dipakai untuk datanya (kalender → tahun ajaran → semester → hari libur); semua petunjuk "atur di …" di aplikasi menyebut **Pengaturan akademik**. Di PRD ini, "halaman Kalender akademik" = halaman Pengaturan akademik.

| Halaman           | Isi                                                                                                                                                                                                                                       |
| ----------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Kalender akademik | Daftar kalender; per kalender: tahun ajaran (tambah, ubah, jadikan berjalan) dan semesternya                                                                                                                                              |
| Daftar siswa      | Cari nama/NISN/nomor induk; filter lembaga (ikut turunan), kelas, tingkat, status (default: aktif), tahun ajaran; 25 per halaman; tabel di desktop, kartu di HP                                                                           |
| Tambah siswa      | **Siswa baru** atau **anggota yayasan yang sudah ada**; nama, L/P, data pribadi, NISN; pendaftaran pertama (lembaga, nomor induk, tanggal masuk, baru/pindahan); kelas (opsional); orang tua/wali (opsional, bisa memilih yang sudah ada) |
| Detail siswa      | Profil; pendaftaran per lembaga (aktif & riwayat); kelas per tahun ajaran; orang tua/wali                                                                                                                                                 |
| Aksi di detail    | Ubah profil, Daftarkan ke lembaga lain, Tutup pendaftaran (lulus/pindah/…), Pindah kelas, Tambah/ubah/lepas orang tua/wali                                                                                                                |
| Daftar kelas      | Per lembaga & tahun ajaran (default: tahun berjalan): nama rombel, tingkat, wali kelas, jumlah siswa (L/P)                                                                                                                                |
| Detail kelas      | Anggota kelas; **Masukkan siswa** (pilih banyak dari siswa lembaga itu yang belum punya kelas di tahun tersebut); keluarkan/pindahkan; ganti wali kelas; nonaktifkan                                                                      |

Semua halaman punya kondisi kosong, loading, dan error. Pesan validasi berbahasa Indonesia. Deretan tombol/tab memakai grid yang turun baris di HP (aturan UI proyek).

## 7. Batas modul

- Arah dependency: `Academic → Core, HR` (ADR-001 §2.2). Academic hanya memakai **kontrak publik HR** (arch test sudah ada).
- Kontrak HR `Modules\HR\Contracts\EmployeeLookup` (AC-1c-b2): membership mana yang punya profil pegawai; dipakai untuk mengunci data diri orang tua/wali yang juga pegawai. Tidak membuka data kepegawaian; AC-3d menambah `employeeIdForMembership` untuk menu Kelas saya.
- Kontrak HR baru [ASUMSI]: `Modules\HR\Contracts\ActiveEmployees` — daftar pegawai aktif yang punya penempatan berjalan di sebuah lembaga (id, nama) dan pemeriksaan "pegawai X aktif di lembaga Y". Dipakai untuk memilih dan memvalidasi wali kelas.
- **Jabatan "Wali Kelas" di HR tidak otomatis menjadi wali kelas** di Academic (jabatan bukan hak akses, PRD-001 §4.1). [LAMA]
- **Wali kelas & guru pengampu** hanya melihat kelas yang ia pegang di menu **Kelas saya** (AC-3d, §16). Hak ini tidak berlaku di menu Siswa/Kelas biasa dan berakhir saat penugasannya selesai atau ia tidak aktif lagi di lembaga itu. [OWNER, 2026-10-21 — memperbarui aturan lama "menjadi wali kelas tidak memberi hak akses apa pun"]
- Wali kelas yang berhenti/dimutasi tetap tercatat di kelas lama; kelas aktif menampilkan tanda "wali kelas tidak aktif lagi di lembaga ini" agar operator menggantinya. [ASUMSI]

## 8. Audit

Dicatat: kalender/tahun ajaran/semester dibuat/diubah/dijadikan berjalan; siswa dibuat; profil diubah (nama field saja); pendaftaran dibuka/ditutup; orang tua/wali ditambah/dilepas; kelas dibuat/diubah/nonaktif; wali kelas diganti; siswa masuk/pindah/keluar kelas. Label Bahasa Indonesia didaftarkan lewat `AuditAction::registerLabels()`.

## 9. Kebutuhan non-fungsional

| Area               | Target                                                                                                                             |
| ------------------ | ---------------------------------------------------------------------------------------------------------------------------------- |
| Volume             | Ribuan s.d. puluhan ribu siswa per yayasan; daftar ≤ 500 ms p95 dengan index `(organization_id, end_date)` di pendaftaran [ASUMSI] |
| Paginasi           | 25 default, maks. 100 (PRD-000 §9)                                                                                                 |
| Data pribadi       | Tidak masuk log aplikasi, audit log, maupun pesan error; data anak & orang tua diperlakukan CONFIDENTIAL                           |
| Masuk kelas massal | Memasukkan 40 siswa ke kelas dalam satu simpan, satu transaksi                                                                     |

## 10. Uji wajib AC-1

| Skenario                                                            | Hasil                                                                             |
| ------------------------------------------------------------------- | --------------------------------------------------------------------------------- |
| Operator SMP Unit 3 menambah siswa baru + pendaftaran + kelas VII-A | Person, Membership, Siswa, pendaftaran, anggota kelas tercipta; tercatat di audit |
| Siswa SMP Unit 3 didaftarkan juga ke MDA Unit 3                     | Satu orang, dua pendaftaran; tidak ada Person baru                                |
| Kepala SMP Unit 3 membuka detail siswa tersebut                     | Melihat kedua pendaftaran; tidak bisa menutup pendaftaran MDA                     |
| Kepala MTs Unit 1 membuka siswa SMP Unit 3                          | 404                                                                               |
| Koordinator MDA membuka siswa MDA Unit 2 / siswa SMP                | Boleh / 404 (kecuali siswa itu juga terdaftar di MDA)                             |
| Pendaftaran SMP ditutup "LULUS"                                     | Kelas SMP ikut tertutup; pendaftaran MDA tetap aktif                              |
| Dua pendaftaran terbuka di lembaga yang sama / NISN dobel           | Ditolak dengan pesan ramah; database menolak                                      |
| Siswa dimasukkan ke dua kelas pada tahun ajaran yang sama           | Ditolak                                                                           |
| Wali kelas bukan pegawai aktif di lembaga itu                       | Ditolak                                                                           |
| Kakak-adik memakai orang tua yang sama                              | Satu Person orang tua, dua relasi                                                 |
| MDA memakai Kalender MDA lewat aturan berjenjang                    | Kelas MDA memakai tahun ajaran Kalender MDA; SMP tetap Kalender Yayasan           |
| Data pribadi siswa & orang tua                                      | Tidak tampil tanpa `view_personal`; tidak ada di audit log                        |
| Yayasan lain                                                        | 404                                                                               |

## 11. Rencana pengerjaan AC-1 [OWNER, 2026-10-17]

| Sub-tahap | Isi                                                                                                                                                                                     |
| --------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| AC-1a     | Skema semua tabel, permission & role Operator Akademik, kalender akademik + aturan `academic.calendar`, halaman Kalender akademik                                                       |
| AC-1b     | Tambah siswa (orang baru / anggota), pendaftaran pertama, orang tua/wali, peringatan orang ganda                                                                                        |
| AC-1c-a   | Daftar & detail siswa (penyaringan §5.3); menu **Siswa** → `/siswa`; setelah tambah siswa langsung ke detail                                                                            |
| AC-1c-b1  | Aksi di detail: ubah data diri (OD-AC-09), daftarkan ke lembaga lain, **ubah pendaftaran** (nomor induk, tanggal masuk, jenis masuk), tutup pendaftaran [OWNER, 2026-10-18]             |
| AC-1c-b2  | Orang tua/wali di detail: tambah (baru atau cari lewat nomor HP), ubah, lepas, ganti kontak utama                                                                                       |
| AC-1d-a   | Kontrak HR `ActiveEmployees`, menu **Kelas** (`/kelas`): daftar per lembaga & tahun ajaran, tambah/ubah kelas, wali kelas, nonaktifkan/aktifkan, hapus kelas kosong [OWNER, 2026-10-20] |
| AC-1d-b   | Detail kelas, masukkan siswa massal, pindah/keluarkan, kelas di detail siswa, pilihan kelas di form tambah siswa [OWNER, 2026-10-20]                                                    |

Rincian AC-1c-b1 [OWNER, 2026-10-18 — usulan disetujui]:

- **Ubah data diri** (nama, L/P, tempat/tanggal lahir, HP, alamat, NISN): Operator Akademik di lembaga mana pun tempat siswa **aktif** + Admin Yayasan (OD-AC-09), dan wajib berhak melihat data pribadi. Kolom yang dikosongkan = datanya dihapus. Data diri milik Person, jadi perubahan nama ikut berlaku di data pegawai/akun login bila orang itu juga punya. Audit hanya nama field.
- **Daftarkan ke lembaga lain**: lembaga aktif di cakupan izin kelola yang belum mencatat siswa sebagai siswa aktif; daftar ulang setelah keluar = pendaftaran baru, riwayat lama tetap. Nomor induk yang sama boleh dipakai lagi oleh siswa yang sama.
- **Ubah pendaftaran**: memperbaiki nomor induk, tanggal masuk, jenis masuk, baik pendaftaran berjalan maupun riwayat; tanggal masuk tidak boleh sesudah tanggal keluar atau sesudah siswa masuk kelas pertamanya. Hanya di lembaga yang dikelola.
- **Tutup pendaftaran**: tanggal keluar (tidak sebelum tanggal masuk, tidak di masa depan, tidak sebelum siswa masuk kelasnya), alasan, keterangan (wajib bila "Lainnya", maks. 500). Kelas terbuka di lembaga itu ikut ditutup di tanggal yang sama. Audit tidak menyimpan isi keterangan. Membatalkan penutupan belum tersedia (lihat §14).
- Audit baru: `academic.student_updated`, `academic.enrollment_updated`, `academic.enrollment_closed`.

Rincian AC-1c-b2 [OWNER, 2026-10-19 — usulan disetujui]:

- **Siapa boleh**: sama dengan ubah data diri (OD-AC-09): Operator Akademik di lembaga mana pun tempat siswa aktif + Admin Yayasan; wajib berhak melihat data pribadi.
- **Orang yang sudah ada** (revisi 2026-10-28, §21.5): cari sebagian nama atau HP, hanya di antara orang yang **sudah tercatat sebagai orang tua/wali** (bukan seluruh anggota yayasan, agar HP pegawai tidak bisa dicari dari halaman siswa); maks. 10 hasil; dibatasi 30 pencarian/menit per pengguna. ID orang yang dipilih diperiksa ulang (wajib orang tua/wali aktif di yayasan ini).
- **Tambah orang baru**: aturan B AC-1b (nama + HP sama → dipakai ulang); HP milik orang tua/wali lain ditolak (OD-AC-19). Orang tua/wali pertama otomatis menjadi kontak utama; pilihan "Jadikan kontak utama" memindah tanda. Maks. 4, tidak dobel, bukan siswa itu sendiri.
- **Ubah**: hubungan + nama, L/P, HP. Bila orangnya juga **pegawai atau siswa**, hanya hubungan yang bisa diubah (data diri dari menu Pegawai/Siswa). Form memberi tahu jumlah siswa lain yang memakai orang tua/wali yang sama (tanpa nama).
- **Lepas**: hanya tautan yang dihapus; orangnya tetap. Kontak utama yang dilepas wajib diganti bila masih ada orang tua/wali lain; bila tidak ada, siswa boleh tanpa kontak utama.
- **Ganti kontak utama**: dari orang tua/wali yang sudah tertaut.
- Audit baru: `academic.guardian_updated`, `academic.guardian_unlinked`, `academic.primary_contact_changed` (tanpa nilai data pribadi).

Rincian AC-1d-a [OWNER, 2026-10-20 — usulan disetujui]:

- **Tahun ajaran**: kelas dibuat untuk tahun berjalan atau yang akan datang, dari kalender yang berlaku untuk lembaga itu. Kelas tahun ajaran yang **sudah lewat** (bukan tahun berjalan dan tanggal selesainya lewat) hanya bisa dilihat: tidak bisa diubah, dinonaktifkan, maupun dihapus.
- **Tingkat** 1–12 untuk semua lembaga; belum dibatasi per jenjang (penomoran MDA/Bahasa/Al-Qur'an bisa berbeda).
- **Wali kelas**: pegawai aktif dengan penempatan berjalan di lembaga itu sendiri (kontrak HR `ActiveEmployees`); opsional; boleh memegang lebih dari satu kelas [ASUMSI]. Wali kelas yang berhenti/dimutasi tetap tercatat dan ditandai "tidak aktif lagi di lembaga ini" sampai diganti.
- **Hapus** hanya untuk kelas yang belum pernah punya anggota; selain itu nonaktifkan.
- Daftar kelas: saringan lembaga (yang terlihat) & tahun ajaran (bawaan: tahun berjalan); nama, tingkat, wali kelas, jumlah siswa L/P yang masih di kelas.
- Audit baru: `academic.class_created`, `class_updated` (termasuk tanda wali kelas diganti), `class_deactivated`, `class_reactivated`, `class_deleted`.

Rincian AC-1d-b [OWNER, 2026-10-20 — usulan disetujui]:

- **Detail kelas** (`/kelas/{id}`): anggota yang masih di kelas, yang pernah di kelas ini, wali kelas, jumlah L/P. Dibuka pemilik izin lihat siswa di lembaga kelas.
- **Masukkan siswa**: pilih (centang, cari, pilih semua) dari siswa dengan pendaftaran terbuka di lembaga kelas yang belum punya kelas terbuka di tahun ajaran itu; maks. 100 per simpan; **semua atau tidak sama sekali**, masalah tiap siswa disebut sekaligus. Kelas nonaktif tidak bisa diisi.
- **Tanggal masuk kelas**: tahun berjalan → dipilih (bawaan hari ini), tidak sebelum awal tahun ajaran maupun tanggal masuk siswa ke lembaga, tidak di masa depan. Tahun ajaran yang belum mulai → otomatis tanggal mulai tahun ajaran itu (menyiapkan rombel tahun depan).
- **Pindah kelas**: hanya ke kelas aktif di lembaga & tahun ajaran yang sama; keanggotaan lama ditutup dan yang baru dibuka pada tanggal yang sama, satu transaksi.
- **Keluarkan dari kelas**: hanya menutup keanggotaan kelas; pendaftaran di lembaga tetap aktif (untuk keluar sekolah pakai Tutup pendaftaran).
- **Detail siswa**: bagian Kelas per tahun ajaran; Pindah/Keluarkan bagi pengelola kelas di lembaga itu (tahun belum lewat).
- **Tambah siswa**: pilihan kelas opsional (kelas aktif tahun berjalan di lembaga terpilih, bila boleh mengelola kelas di sana); tanggal masuk kelas = tanggal masuk lembaga, atau awal tahun ajaran bila lebih awal [ASUMSI disetujui]. Gagal masuk kelas → tidak ada yang tersimpan.
- Audit baru: `academic.class_members_added` (jumlah per simpan), `class_member_moved`, `class_member_removed`.

### AC-1e Impor siswa [OWNER, 2026-10-20 — usulan disetujui]

Pola sama dengan impor pegawai (PRD-001 §6.2): template `.xlsx` → unggah `.xlsx`/`.csv` (maks. 1.000 baris, 2 MB) → pratinjau Siap/Peringatan/Salah per kolom (tidak ada yang disimpan) → Simpan semua dalam satu transaksi, hanya bila tidak ada baris Salah; Peringatan wajib dikonfirmasi. Dipecah **AC-1e-a** (template, unggah, pratinjau) dan **AC-1e-b** (simpan).

- **Siapa**: pemegang `academic.students.manage` (Operator Akademik di lembaganya, Admin Yayasan) — data siswa dikelola per lembaga (OD-AC-04).
- **Satu file = satu lembaga**, dipilih dari lembaga aktif yang boleh dikelola saat unggah; tidak ada kolom kode lembaga. Template diunduh per lembaga dan memuat daftar kelas aktif tahun ajaran berjalan lembaga itu.
- **Isi per baris** = form Tambah siswa: data diri, NISN, pendaftaran (nomor induk, tanggal masuk, jenis masuk — kosong = BARU), kelas (opsional, nama kelas aktif tahun berjalan; butuh izin kelola kelas), ayah/ibu/wali (nama + HP; nama + HP sama dengan orang tua tercatat = orang yang sama, aturan B), kontak utama (AYAH/IBU/WALI; kosong = orang tua pertama yang diisi).
- **Siswa yang sudah tercatat**: NISN sama dengan siswa yang **namanya juga sama** → hanya didaftarkan ke lembaga ini (bukan orang baru); NISN milik nama lain → Salah (nama pemiliknya tidak disebut); sudah aktif di lembaga ini → Salah. Tanpa kecocokan NISN, nama sama dengan anggota yayasan atau baris lain → Peringatan; setelah dikonfirmasi menjadi orang baru.
- **Salah** juga untuk: NISN/nomor induk dobel di dalam file, nomor induk milik siswa lain di lembaga ini, NISN/HP yang tersimpan sebagai angka di Excel (0 di depan hilang), HP orang tua tanpa nama.
- File sementara di penyimpanan privat (`storage/app/private/academic-imports`), dihapus saat batal/simpan dan disapu `academic:prune-imports` bila tertinggal lebih dari 24 jam. Pratinjau tidak mengirim data pribadi selain tanggal lahir; orang tua/wali hanya jumlahnya.
- **Simpan (AC-1e-b)**: file dibaca & diperiksa ulang; semua baris lewat CreateStudent (aturan & audit sama dengan form, termasuk orang tua/wali dan kelas) dalam satu transaksi. Gagal → pesan "Baris N: alasan", tidak ada yang tersimpan, file tetap ada. Berhasil → file dihapus, diarahkan ke daftar siswa lembaga itu dengan jumlah siswa (dan berapa siswa lama). Audit `academic.students_imported` (lembaga, jumlah, siswa lama; tanpa nama file & data pribadi). Batas waktu proses 5 menit.
- **Teknis**: cara membaca file (openspout) dipindah ke Core (`Modules\Core\Support\Import`) dan dipakai bersama impor pegawai; perilaku impor pegawai tidak berubah.

## 12. Di luar AC-1

Kenaikan kelas massal (kini AC-2, §15), mata pelajaran, jadwal, presensi, nilai, rapor, akun orang tua, PPDB, asrama, ekspor pemerintah, NIK/No. KK, dan data sosial-ekonomi orang tua.

## 13. Open decisions

| ID       | Topik                                                                         | Status                                                                                                                                                                                                                |
| -------- | ----------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-AC-01 | Cakupan tahap pertama                                                         | **DIPUTUSKAN** — data siswa + pendaftaran + tahun ajaran + kelas/rombel + wali kelas; jadwal, presensi, nilai menyusul [OWNER, 2026-10-17]                                                                            |
| OD-AC-02 | Data pribadi siswa                                                            | **DIPUTUSKAN** — minimal seperti pegawai + NISN + kontak orang tua/wali [OWNER, 2026-10-17]. **Direvisi 2026-10-23:** NIK siswa & orang tua/wali disimpan terenkripsi, opsional (AC-1g, §4.5)                         |
| OD-AC-03 | Tahun ajaran & semester                                                       | **DIPUTUSKAN** — default yayasan, lembaga boleh beda [OWNER, 2026-10-17]; mekanismenya kalender + aturan berjenjang (§4.4) **[ASUMSI]**                                                                               |
| OD-AC-04 | Siapa mengelola data siswa & kelas                                            | **DIPUTUSKAN** — role baru Operator Akademik per lembaga (+ Admin Yayasan); Kepala Lembaga hanya melihat [OWNER, 2026-10-17]                                                                                          |
| OD-AC-05 | Orang tua/wali sebagai Person                                                 | **DIPUTUSKAN** — Person + Membership tanpa akun; tanpa pekerjaan/penghasilan/NIK [OWNER, 2026-10-17] **Direvisi 2026-10-28:** orang tua/wali boleh diberi akun login oleh Operator Akademik/Admin Yayasan (AC-7, §21) |
| OD-AC-06 | Wali kelas/guru melihat siswa kelasnya sendiri                                | **DIPUTUSKAN** — ditunda ke AC-3 (butuh hak akses berbasis kelas, bukan pohon lembaga) [OWNER, 2026-10-17]                                                                                                            |
| OD-AC-07 | Impor siswa dari Excel/CSV                                                    | **DIPUTUSKAN** — AC-1e sesudah AC-1, memakai pola HR-1e [OWNER, 2026-10-17]                                                                                                                                           |
| OD-AC-09 | Siapa boleh mengubah data diri siswa yang terdaftar di beberapa lembaga       | **DIPUTUSKAN** — Operator Akademik dari lembaga mana pun tempat siswa masih aktif, dan Admin Yayasan; setiap perubahan tercatat di audit [OWNER, 2026-10-18]                                                          |
| OD-AC-08 | Model data, permission, penyaringan, kalender lewat aturan berjenjang (§4–§5) | **DISETUJUI** — owner menyetujui semua usulan v0.1 [OWNER, 2026-10-17]                                                                                                                                                |

## 14. Saran tambahan (di luar ruang lingkup)

- ~~Ekspor daftar siswa per kelas~~ dan ~~Buka kembali pendaftaran~~ — diminta owner, kini dirinci di §18 (P1, P2).

## 15. AC-2 Kenaikan kelas & kelulusan [OWNER, 2026-10-20 — usulan disetujui]

Proses akhir tahun ajaran **per kelas**, dari detail kelas (`/kelas/{id}` → tombol **Proses akhir tahun** → `/kelas/{id}/akhir-tahun`).

- **Siapa**: `academic.classes.manage` di lembaga kelas (Operator Akademik, Admin Yayasan); di luar cakupan 404, tanpa izin 403. Pilihan **Lulus** juga butuh `academic.students.manage` di lembaga itu (lulus menutup pendaftaran); tanpa izin itu pilihan Lulus tidak muncul dan dikirim paksa → 403.
- **Tahun ajaran tujuan** = tahun ajaran berikutnya di kalender yang sama dengan tahun ajaran kelas (tanggal mulai paling awal sesudah tahun kelas) [ASUMSI]. Belum ada → halaman memberi tahu agar ditambahkan di Kalender akademik; menyimpan ditolak. Kelas tahun tujuan disiapkan lebih dulu di daftar kelas (AC-1d-a).
- **Siswa** = yang masih tercatat di kelas ini. Tiap siswa dipilihkan satu: **Naik ke** kelas aktif tahun tujuan bertingkat lebih tinggi, **Tinggal di** kelas aktif tahun tujuan bertingkat sama, **Lulus**, atau **Tidak diproses**.
- **Pilihan bawaan** (operator boleh mengubah tiap siswa): kelas pertama bertingkat +1 (urut nama); bila tahun tujuan sudah punya kelas aktif tetapi tidak ada yang bertingkat lebih tinggi → Lulus (hanya bagi yang boleh mencatat lulus); selain itu Tidak diproses. Siswa yang **sudah punya kelas di tahun tujuan** ditampilkan dengan nama kelasnya dan tidak diproses.
- **Naik/tinggal**: masuk kelas tujuan mulai **tanggal mulai tahun tujuan** (sama dengan aturan tahun yang belum mulai di AC-1d-b; bila siswa masuk lembaga sesudahnya, tanggal masuk lembaga). Keanggotaan kelas lama **tidak ditutup**, tetap sebagai riwayat [OWNER].
- **Lulus**: pendaftaran di lembaga ditutup dengan alasan `LULUS` pada **tanggal lulus** yang sama untuk semua siswa lulus di proses itu (bawaan: akhir tahun ajaran kelas, atau hari ini bila belum lewat; tidak di masa depan). Kelas yang masih terbuka ikut ditutup (aturan §4.2). Tidak ada pembatalan dari aplikasi (lihat saran "Batalkan penutupan pendaftaran" §14).
- **Semua atau tidak sama sekali**, satu transaksi; masalah tiap siswa disebut sekaligus dengan namanya (bukan siswa aktif, sudah punya kelas di tahun tujuan, kelas tujuan tidak tersedia). Maks. 200 siswa sekali proses.
- **Tahun ajaran kelas yang sudah lewat** tetap bisa diproses: kelas lama hanya dibaca.
- **Audit**: `academic.class_year_end_processed` satu catatan per proses (kelas, tahun ajaran, tahun tujuan, jumlah naik/tinggal/lulus, tanggal lulus) + `academic.enrollment_closed` per siswa lulus.

## 16. AC-3 Mata pelajaran & jadwal [OWNER, 2026-10-21 — usulan disetujui]

Dipecah empat bagian, dikerjakan berurutan. Mapel, pengampu, dan jadwal dikelola dengan izin yang sudah ada, `academic.classes.manage` (Operator Akademik, Admin Yayasan); melihatnya cukup `academic.students.view` [ASUMSI disetujui]. Di luar cakupan 404, tanpa izin 403.

### AC-3a Mata pelajaran

- **Tabel `ac_subjects`**: lembaga (wajib, lembaga aktif), nama (wajib, maks. 100, unik per lembaga tanpa beda huruf besar/kecil), kode singkat (opsional, maks. 20, huruf besar, unik per lembaga), rentang tingkat `grade_min`–`grade_max` (keduanya kosong = semua tingkat; bila diisi 1–12 dan min ≤ maks), aktif/nonaktif.
- **Halaman** `/akademik/mapel`, menu **Mata pelajaran** bagi pemilik `academic.students.view`: saringan lembaga (yang terlihat), daftar urut nama berisi kode, tingkat, status. Tambah, ubah, nonaktifkan/aktifkan kembali, hapus.
- **Nonaktif** = tidak bisa dipilih untuk kelas (AC-3b); yang sudah dipakai tetap tercatat. **Hapus** hanya untuk mapel yang belum pernah dipakai di kelas.
- Audit baru: `academic.subject_created`, `subject_updated`, `subject_deactivated`, `subject_reactivated`, `subject_deleted`.

### AC-3b Mapel kelas & guru pengampu

- Di detail kelas, bagian **Mata pelajaran**: pilih mapel aktif lembaga itu yang rentang tingkatnya memuat tingkat kelas; tiap mapel paling banyak sekali per kelas.
- **Satu guru pengampu per mapel per kelas** [ASUMSI disetujui; belum ada team teaching]; opsional; pegawai aktif yang ditempatkan di lembaga itu (kontrak HR `ActiveEmployees`, sama dengan wali kelas). Pengampu yang berhenti/dimutasi tetap tercatat dan ditandai sampai diganti.
- Karena kelas berlaku per tahun ajaran, mapel & pengampu otomatis per tahun ajaran. Kelas tahun yang sudah lewat hanya bisa dilihat.
- Tambah mapel: centang banyak sekaligus, semua atau tidak sama sekali (masalah tiap mapel disebut). **Lepas** mapel dari kelas hanya menghapus kaitannya; mapelnya tetap. Mapel yang sudah dipakai di kelas tidak bisa dihapus dari menu Mata pelajaran (nonaktifkan saja). Kelas kosong yang dihapus ikut menghapus mapel kelasnya.
- Audit baru: `academic.class_subjects_added` (jumlah & nama mapel), `class_subject_teacher_changed` (tanda pengampu diisi), `class_subject_removed`.

### AC-3c Jadwal pelajaran

- **Jadwal mingguan per kelas** dengan **jam bebas per baris** [OWNER, 2026-10-21; direvisi OD-AC-41: lembaga bisa memilih metode Slot, yang disimpan tetap jam mulai–selesai — §27]: hari (Senin–Ahad), jam mulai–selesai (jam selesai sesudah jam mulai), mapel kelas itu.
- **Bentrok ditolak**: (1) kelas yang sama punya dua baris yang jamnya beririsan di hari yang sama; (2) guru pengampu yang sama mengajar di dua tempat yang jamnya beririsan di hari yang sama, **di seluruh yayasan** (mis. guru MA pagi dan MDA sore) pada tahun ajaran yang tanggalnya beririsan. Pesan bentrok menyebut kelas & mapel lawannya.
- Mengganti pengampu di AC-3b juga diperiksa bentroknya terhadap jadwal guru baru.
- Jam yang hanya bersambung (07.00–08.00 lalu 08.00–09.00) tidak dianggap bentrok. Jam ditulis HH:MM.
- Di detail kelas: bagian **Jadwal pelajaran**, dikelompokkan per hari, urut jam mulai, menampilkan mapel & pengampu. Tambah/ubah/hapus per baris bagi pengelola kelas; jadwal hanya bisa diisi dari mapel yang sudah ada di kelas.
- **Lepas mapel** dari kelas ikut menghapus jadwal mapel itu (jumlahnya tercatat di audit). Kelas kosong yang dihapus ikut menghapus jadwalnya.
- Audit baru: `academic.schedule_entry_added`, `schedule_entry_updated`, `schedule_entry_removed` (kelas, mapel, hari, jam).

### AC-3d Kelas saya (OD-AC-06)

- Menu **Kelas saya** untuk pengguna yang akunnya tertaut ke profil pegawai (kontrak HR baru: pegawai milik keanggotaan yang sedang login) dan saat ini menjadi **wali kelas** atau **guru pengampu** di kelas tahun ajaran berjalan, selama ia masih pegawai aktif yang ditempatkan di lembaga kelas itu.
- Isi: daftar kelas yang ia pegang (sebagai wali kelas dan/atau mapel yang diampu), siswa di kelas itu, dan **jadwal mengajar** mingguan. Hanya bisa dilihat.
- **Data yang terlihat** [OWNER, 2026-10-21]: semua guru melihat nama, L/P, NISN, nomor induk. **Wali kelas** juga melihat **kontak utama orang tua/wali** (nama + HP) siswa kelasnya. Data pribadi lain (alamat, tanggal lahir, orang tua lain) tidak terlihat.
- Hak ini tidak membuka menu Siswa/Kelas biasa (tetap mengikuti §5).
- **Mencakup semua kelas yang ia pegang di yayasan ini, tidak dibatasi lembaga kerja aktif** [ASUMSI]: guru SMP pagi & MDA sore melihat satu jadwal gabungan. Kelas di lembaga tempat ia tidak lagi ditempatkan aktif tidak tampil.
- Tanpa permission baru: akses ditentukan data penugasan (wali kelas/pengampu); kelas yang tidak ia pegang → 404. Menu muncul hanya bila ia memegang kelas. Akun yang tidak tertaut ke pegawai diberi tahu di halaman.
- Kontrak HR: `EmployeeLookup::employeeIdForMembership` (hanya ID pegawai; status & penempatan lewat `ActiveEmployees::describe`).

## 17. AC-4 Presensi siswa [OWNER, 2026-10-21 — usulan disetujui]

Dikerjakan bertahap: **AC-4a** presensi harian, **AC-4b** rekap, **AC-4c** presensi per pertemuan.

**Tap kartu siswa di kios** (2026-12-01): lihat PRD-009 — kartu siswa (KR-1) dan tap = Hadir di presensi harian (KR-2, hanya lembaga mode HARIAN; yang tidak tap = Alpa di form wali).

### Keputusan

- **Mode** [OWNER]: harian dan per pertemuan, **dipilih per lembaga** lewat aturan berjenjang (PRD-000 §8). Aturan `academic.attendance_mode` (HARIAN / PER_PERTEMUAN, bawaan HARIAN) dibuat di AC-4c; sampai itu semua lembaga memakai presensi harian.
- **Kode** [OWNER]: **H** Hadir, **S** Sakit, **I** Izin, **A** Alpa. Keterangan opsional, maks. 200 karakter; isi keterangan tidak dicatat di audit (hanya jumlah per kode).
- **Siapa mengisi & mengoreksi** [OWNER]: wali kelas (harian) / guru pengampu (per pertemuan) sampai **7 hari ke belakang** (hari ini termasuk); Operator Akademik (`academic.classes.manage`) kapan saja di dalam tahun ajaran yang belum lewat. Semua pengisian & koreksi tercatat di audit.
- **Siapa melihat rekap** [OWNER]: pemilik `academic.students.view` di lembaga kelas (Kepala Lembaga, Pimpinan, Koordinator, operator); wali kelas untuk kelasnya di Kelas saya; pengampu untuk pertemuan mapelnya. Orang tua belum (AC-7).

### Aturan bersama [ASUMSI disetujui]

- Satu **sesi presensi** = kelas + tanggal (+ baris jadwal untuk per pertemuan) berisi status tiap siswa. Tanggal di dalam tahun ajaran kelas dan tidak di masa depan.
- **Daftar siswa pada tanggal itu** = yang tercatat di kelas pada tanggal tersebut (masuk kelas ≤ tanggal, dan belum keluar/pindah pada tanggal itu). Siswa yang masuk/keluar di tengah tahun hanya muncul di tanggal ia memang ada di kelas.
- Form dibuka dengan semua siswa **Hadir** (atau status tersimpan bila sudah pernah diisi); simpan = semua siswa sekaligus.
- Belum ada kalender libur: hari tanpa sesi = "belum diisi", bukan alpa.

### AC-4a Presensi harian

- Tabel `ac_attendance_sessions` (kelas, tanggal, pengisi terakhir; satu sesi harian per kelas per tanggal) dan `ac_attendance_records` (sesi, pendaftaran, status H/S/I/A, keterangan).
- **Wali kelas**: dari Kelas saya → kelas yang ia walikan → **Presensi** (`/kelas-saya/{kelas}/presensi?tanggal=`), tanggal hari ini s.d. 7 hari ke belakang.
- **Operator**: dari detail kelas → **Presensi** (`/kelas/{kelas}/presensi?tanggal=`), tanggal mana pun di tahun ajaran (tidak di masa depan, tahun belum lewat).
- Halaman: pilih tanggal, daftar siswa dengan pilihan H/S/I/A dan keterangan, jumlah per kode, tanda "sudah diisi oleh … pada …" bila sesi sudah ada.
- Simpan semua siswa sekaligus; daftar siswa diperiksa ulang saat simpan (siswa yang tidak ada di kelas pada tanggal itu ditolak, yang belum diberi status ditolak).
- Audit baru: `academic.attendance_recorded` (kelas, tanggal, jumlah H/S/I/A, tanda koreksi).

### AC-4b Rekap presensi

- **Periode**: seluruh tahun ajaran, tiap semester (dari kalender), atau tiap bulan yang sudah mulai; bawaan bulan berjalan.
- **Per siswa**: jumlah H/S/I/A, hari tercatat, dan **% hadir = Hadir ÷ hari tercatat** untuk siswa itu (kosong bila belum ada yang tercatat; bukan 0). Baris jumlah di bawah. Juga jumlah hari yang sudah diisi untuk kelas pada periode itu.
- **Siswa** = yang pernah tercatat di kelas dalam periode itu; siswa yang pindah kelas tetap tampil dengan presensi selama di kelas tersebut.
- Hanya presensi harian (per pertemuan direkap di AC-4c). Hari tanpa sesi tidak dihitung alpa.
- **Siapa**: dari detail kelas (`/kelas/{kelas}/rekap-presensi`) bagi pemilik `academic.students.view` di lembaga kelas; dari Kelas saya (`/kelas-saya/{kelas}/rekap-presensi`) bagi wali kelasnya. Tahun ajaran yang sudah lewat tetap bisa direkap.

### AC-4c Per pertemuan [OWNER, 2026-10-21 — usulan disetujui]

- **Aturan mode** `academic.attendance_mode` (HARIAN / PER_PERTEMUAN, bawaan HARIAN), diatur **Admin Yayasan saja** di halaman Kalender akademik (bagian **Mode presensi**), pola sama dengan pemakaian kalender: per jenjang (seluruh yayasan) atau per lembaga/unit, bisa dikunci. Ringkasan mode yang berlaku di tiap lembaga aktif ikut tampil.
- **Lembaga PER_PERTEMUAN**: presensi harian **ditutup** (tombol Isi presensi/Presensi diganti keterangan); data harian lama tetap terlihat di rekap. **Lembaga HARIAN**: presensi per pertemuan tidak dibuka.
- **Yang mengisi**: guru pengampu mapel itu (7 hari terakhir, hari ini termasuk) dari Kelas saya → Jadwal mengajar; Operator (`academic.classes.manage`) sepanjang tahun ajaran dari baris jadwal di detail kelas. Wali kelas tidak mengisi pertemuan mapel guru lain kecuali ia pengampunya; mapel tanpa pengampu hanya bisa diisi operator.
- **Tanggal** wajib jatuh pada hari jadwal itu (jadwal Senin → tanggal Senin), di dalam tahun ajaran, tidak di masa depan. Satu sesi per baris jadwal per tanggal; daftar siswa = yang tercatat di kelas pada tanggal itu (sama dengan harian).
- Sesi pertemuan menyimpan **mapel kelas & jam** saat diisi [ASUMSI disetujui], sehingga riwayat tidak berubah bila jadwal diubah/dihapus. Mapel yang **sudah punya presensi tidak bisa dilepas** dari kelas (hapus jadwalnya saja).
- **Rekap**: pilihan **Harian / Per pertemuan**; per pertemuan bisa disaring per mapel; % hadir = Hadir ÷ pertemuan tercatat. Bawaan mengikuti mode lembaga. Pengampu (bukan wali kelas) melihat rekap pertemuan mapelnya sendiri dari Kelas saya.
- Audit: `academic.attendance_recorded` ditambah mapel & jam untuk pertemuan; perubahan mode lewat audit aturan berjenjang Core.

## 18. Penyempurnaan [OWNER, 2026-10-21 — diminta owner, usulan disetujui]

Empat fitur kecil yang sebelumnya saran (§14 dan saran sesudah AC-2/AC-4), dikerjakan berurutan P1 → P4.

### P1 Ekspor daftar siswa per kelas

- Tombol **Unduh daftar (.xlsx)** di detail kelas (pemilik `academic.students.view` di lembaga kelas) dan di Kelas saya (wali kelas).
- Kolom: No, Nama, L/P, NISN, Nomor induk, Tanggal masuk kelas — siswa yang masih di kelas, urut nama. Tempat & tanggal lahir serta kontak utama orang tua/wali (nama, hubungan, HP) hanya bagi pemilik `academic.students.view_personal`; wali kelas mendapat kontak utama (sama dengan layar Kelas saya, §16 AC-3d) tanpa tempat/tanggal lahir.
- Nama file `daftar-siswa-{kelas}-{tahun ajaran}.xlsx`; memakai pustaka xlsx yang sudah ada (openspout). Pengunduhan tidak dicatat di audit [ASUMSI].

### P2 Buka kembali pendaftaran

- **Admin Yayasan saja** [OWNER], dari riwayat pendaftaran yang sudah ditutup di detail siswa; **alasan wajib** (maks. 500; audit hanya mencatat ada/tidaknya).
- Syarat: belum ada pendaftaran terbuka lain milik siswa itu di lembaga yang sama; lembaga masih aktif. (Nomor induk juga diperiksa ulang sebagai pengaman, walau aturan AC-1c-b1 sudah melarang nomor induk dipakai siswa lain.)
- Tanggal keluar, alasan keluar, dan keterangannya dikosongkan. Keanggotaan kelas yang ditutup **pada tanggal keluar yang sama** dibuka lagi bila kelasnya masih aktif, tahun ajarannya belum lewat, dan siswa belum punya kelas terbuka lain di tahun ajaran itu; selain itu dibiarkan (operator memasukkan ke kelas secara manual).
- Audit baru: `academic.enrollment_reopened` (lembaga, tanggal keluar lama, alasan keluar lama, jumlah kelas yang dibuka lagi).

### P3 Salin mapel & pengampu dari kelas lain

- Tombol **Salin dari kelas lain** di bagian Mata pelajaran detail kelas (pengelola kelas, tahun belum lewat). Kelas sumber: kelas mana pun di lembaga yang sama (tahun mana pun); saran bawaan = kelas setingkat dari tahun ajaran sebelumnya.
- Yang disalin: mapel yang **aktif dan cocok dengan tingkat kelas tujuan** dan belum ada di kelas tujuan, beserta pengampunya bila masih pegawai aktif yang ditempatkan di lembaga itu (selain itu pengampu dikosongkan). **Jadwal tidak disalin.** Hasil menyebut jumlah yang disalin dan yang dilewati.
- Halaman proses akhir tahun (§15) menampilkan tautan ke kelas tujuan untuk menyalin mapel.
- Bila tidak ada satu pun mapel yang bisa disalin, permintaan ditolak dengan pesan alasannya (tidak ada perubahan) [ASUMSI]. Pilihan kelas sumber hanya kelas yang punya mapel [ASUMSI].
- Audit memakai `academic.class_subjects_added` dengan tanda sumber salinan.

### P4 Kalender hari libur

- Per **kalender akademik** (Admin Yayasan, halaman Kalender akademik): **hari libur mingguan** (pilih hari; bawaan Ahad) dan **daftar hari libur** per tahun ajaran (nama, tanggal mulai–selesai, di dalam tahun ajaran).
- **Hari efektif** = hari di dalam periode yang bukan libur mingguan dan bukan hari libur.
- Rekap presensi harian menampilkan jumlah hari efektif dan **hari efektif yang belum diisi** (sampai hari ini).
- Mengisi presensi di hari libur **boleh, dengan peringatan** "Tanggal ini hari libur: …" [OWNER]; hari itu tetap tidak dihitung hari efektif.
- Audit baru: perubahan hari libur mingguan dan tambah/ubah/hapus hari libur.
- Dikerjakan dua tahap: **P4a** data hari libur & pengelolaannya di halaman Kalender akademik; **P4b** hari efektif di rekap presensi harian dan peringatan saat mengisi presensi di hari libur.
- Rincian P4a [ASUMSI]: libur mingguan 0–6 hari (minimal satu hari sekolah sepekan; tanpa centang = tanpa libur mingguan) dan berlaku untuk semua tahun ajaran kalender itu; nama hari libur maks. 100 karakter; paling banyak 200 hari libur per tahun ajaran; hari libur boleh tumpang tindih; tanggal tahun ajaran tidak bisa diubah bila ada hari libur yang jadi berada di luarnya.
- Audit: `academic.weekly_off_days_changed` (sebelum/sesudah), `academic.holiday_added|updated|removed` (nama, mulai, selesai; ubah hanya mencatat yang berubah).
- Rincian P4b [ASUMSI]: hari efektif hanya untuk rekap **harian** (rekap per pertemuan tidak berubah); persentase hadir tetap Hadir ÷ hari yang diisi. Rekap menampilkan hari efektif periode, hari efektif sampai hari ini, jumlah yang belum diisi, dan paling banyak 31 tanggal belum diisi yang terbaru; tanggal itu bisa diklik ke lembar presensi hanya bagi yang boleh mengisinya pada tanggal tersebut (operator: seluruh tahun ajaran; wali kelas: 7 hari terakhir). Peringatan hari libur muncul di lembar presensi harian dan per pertemuan, menyebut nama hari libur atau "Ahad (libur mingguan)".

## 19. AC-5 Penilaian & rapor [OWNER, 2026-10-22 — 3 keputusan + usulan rincian disetujui; SELESAI]

### Keputusan owner

| ID       | Topik              | Keputusan                                                                                                                                                                               |
| -------- | ------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-AC-10 | Cara mengisi nilai | **Komponen + bobot** (mis. Harian 40%, PTS 30%, PAS 30%); nilai akhir dihitung otomatis; bobot diatur per jenjang/lembaga [OWNER]                                                       |
| OD-AC-11 | Format rapor       | **Format umum** untuk semua jenjang: nilai angka + predikat + deskripsi + KKM [OWNER]. **Direvisi 2026-11-10 (OD-AC-21):** format rapor bisa diatur per lembaga, bertahap di AC-8 (§22) |
| OD-AC-12 | Kunci nilai        | Pengampu **Finalkan**; sesudahnya hanya Operator Akademik/Admin Yayasan yang bisa membuka lagi (tercatat di audit). Rapor memakai nilai final [OWNER]                                   |

### Dasar

- Nilai diisi per **mapel kelas** (AC-3b) per **semester** tahun ajaran kelas. Guru = pengampu mapel itu (pegawai HR), lewat **Kelas saya** seperti presensi (§17).
- Hak akses [ASUMSI]: melihat = `academic.students.view` di lembaga kelas (sama dengan rekap presensi); mengisi = `academic.classes.manage` di lembaga kelas atau pengampu mapel itu; catatan rapor = wali kelas atau `academic.classes.manage`. Belum ada permission baru. Di luar cakupan 404, tanpa izin 403; pintu Kelas saya: bukan kelas/mapel yang ia pegang → 404.
- Kelas tahun ajaran yang sudah lewat hanya bisa dilihat (aturan sama dengan AC-3/AC-4).

### AC-5a Aturan penilaian

- Aturan berjenjang **`academic.grading`** (PRD-000 §8) per jenjang atau lembaga/unit, opsional dikunci; diatur **Admin Yayasan** di halaman Kalender akademik, bagian **Aturan penilaian** (pola sama dengan Mode presensi, AC-4c) [ASUMSI].
- Isi aturan [ASUMSI]:
    - **KKM** 0–100, bawaan **75**;
    - **Komponen** 1–6, masing-masing kode singkat (huruf besar, maks. 10, unik), nama (maks. 50), bobot bilangan bulat 1–100; **jumlah bobot = 100**. Bawaan: `HARIAN` Nilai harian 40, `PTS` Penilaian tengah semester 30, `PAS` Penilaian akhir semester 30;
    - **Predikat**: A ≥ batas A (bawaan 90), B ≥ batas B (bawaan 80), C ≥ KKM, D < KKM; syarat batas A > batas B > KKM.
- Halaman menampilkan aturan yang berlaku di tiap lembaga aktif (seperti Kalender per lembaga).
- Audit: perubahan aturan berjenjang dicatat Core (nilai lama & baru).
- Rincian teknis AC-5a [ASUMSI]: kode komponen diubah ke huruf besar dan nama dirapikan spasinya sebelum disimpan; aturan tersimpan yang rusak dibaca sebagai bawaan; form bisa diisi dari aturan yang sudah ada ("Pakai sebagai dasar"). Route `POST akademik/kalender/aturan-penilaian`.

### AC-5b Lembar nilai

- **Tabel `ac_grade_sheets`** [ASUMSI]: mapel kelas × semester (unik), status `DRAFT` | `FINAL`, **salinan aturan** (komponen & bobot, KKM, batas predikat) yang diambil saat lembar pertama kali disimpan, difinalkan oleh/kapan.
    - Aturan yang berubah sesudah lembar dibuat **tidak** mengubah lembar itu; operator bisa **Terapkan aturan terbaru** selama lembar masih DRAFT (nilai komponen yang kodenya sama dipertahankan) [ASUMSI].
- **Tabel `ac_grades`**: lembar × pendaftaran siswa (unik): nilai per komponen (0–100, maks. 2 desimal, boleh kosong), **nilai akhir** (otomatis = Σ nilai × bobot ÷ 100, dibulatkan ke bilangan bulat terdekat; kosong bila ada komponen kosong), deskripsi (opsional, maks. 300).
- **Siswa** = yang tercatat di kelas pada semester itu (pernah aktif di kelas antara tanggal mulai–selesai semester); siswa yang pindah keluar tetap tampil dengan tanda.
- **Halaman** dari baris mapel di detail kelas (operator) dan dari Kelas saya (pengampu): pilih semester (bawaan semester berjalan), tabel siswa × komponen, nilai akhir & predikat & tanda "di bawah KKM" dihitung langsung saat diketik; **Simpan** (semua siswa sekaligus) dan **Finalkan**.
- **Finalkan**: semua siswa wajib punya nilai akhir. Lembar FINAL hanya dibaca; **Buka kembali** hanya bagi `academic.classes.manage` (alasan wajib, audit tanpa isi alasan).
- Semester yang sudah punya lembar nilai tidak bisa dihapus dari Kalender akademik (janji §4.4); mapel kelas yang punya lembar nilai tidak bisa dilepas.
- Audit [ASUMSI]: `academic.grades_saved` (kelas, mapel, semester, jumlah siswa; tanpa angka nilai), `academic.grade_sheet_finalized`, `academic.grade_sheet_reopened`.
- Rincian teknis AC-5b [ASUMSI]: koma atau titik sama-sama diterima sebagai tanda desimal; nilai akhir dihitung dalam perseratus lalu dibulatkan setengah ke atas (sama di layar dan server). Simpan hanya mengubah siswa yang dikirim. Siswa yang keluar dari kelas sebelum semester berakhir tetap tampil ("sudah keluar dari kelas") dan tidak wajib dinilai untuk Finalkan. Finalkan dinonaktifkan selama ada perubahan yang belum disimpan. Pengampu (Kelas saya) mengisi & memfinalkan; membuka kembali & menerapkan aturan terbaru hanya pintu operator. Audit tambahan `academic.grade_sheet_rules_applied` (ringkasan aturan sebelum/sesudah). Route: `kelas/mapel/{id}/nilai` (+ `/final`, `/buka-kembali`, `/aturan-terbaru`) dan `kelas-saya/mapel/{id}/nilai` (+ `/final`), semester lewat `?semester=`.

### AC-5c Leger nilai kelas

- Per kelas per semester: siswa × mapel berisi **nilai akhir** (lembar DRAFT ditandai), rata-rata per siswa & per mapel, jumlah nilai di bawah KKM per siswa, dan daftar mapel yang lembarnya belum ada/belum final.
- Dibuka wali kelas (Kelas saya) dan pemilik `academic.students.view`; unduh **.xlsx** (openspout yang sudah ada).
- Rincian AC-5c [ASUMSI]: rata-rata siswa, mapel, dan kelas dihitung dari nilai akhir yang sudah ada (lembar draf ikut, ditandai *), dibulatkan 1 desimal; "di bawah KKM" memakai KKM salinan aturan lembar mapel itu (mapel tanpa lembar: aturan yang berlaku). Mapel urut nama, judul kolom memakai kode mapel bila ada. Di layar besar tabel bisa digeser di dalam kotaknya bila mapel banyak; di HP satu kartu per siswa. Pemantau/pengelola mendapat tautan ke lembar nilai tiap mapel; wali kelas tidak. File `leger-{kelas}-{semester}-{tahun ajaran}.xlsx` berisi baris KKM, satu baris per siswa, dan baris rata-rata mapel; judul mapel bertanda "(draf)"/"(belum ada)". Route `kelas/{id}/leger` (+ `/unduh`) dan `kelas-saya/{id}/leger` (+ `/unduh`).

### AC-5d Rapor

- Per siswa per semester, dibuka wali kelas & operator dari leger: identitas (nama, NISN, nomor induk, kelas, semester, tahun ajaran, lembaga), tabel mapel (KKM, nilai akhir, predikat, deskripsi), **rekap presensi harian semester itu** (S/I/A dari AC-4), **catatan wali kelas** (maks. 1000), tempat untuk tanda tangan wali kelas & kepala lembaga (nama kepala diketik di halaman cetak) [ASUMSI].
- Hanya mapel dengan lembar **FINAL** yang masuk rapor; yang belum final disebut di atas halaman sebagai peringatan.
- **Cetak lewat browser** (halaman khusus cetak, A4), satu siswa atau semua siswa kelas sekaligus — **tanpa pustaka PDF baru** [ASUMSI].
- **Tabel `ac_report_notes`**: kelas × semester × pendaftaran siswa (unik), catatan wali kelas. Audit `academic.report_notes_saved` (kelas, semester, jumlah catatan yang berubah; tanpa isi catatan).
- Rincian AC-5d [ASUMSI]: halaman **Rapor** per kelas & semester (detail kelas: pemilik izin lihat siswa, catatan oleh pengelola kelas; Kelas saya: wali kelas) berisi ringkasan tiap siswa dan catatan wali kelas yang disimpan sekaligus (kosong = dihapus). Halaman cetak memakai tata letak khusus tanpa menu, satu halaman A4 per siswa: identitas, tabel mapel final (KKM, nilai, predikat, deskripsi) + jumlah & rata-rata, ketidakhadiran (harian; lembaga mode per pertemuan memakai jumlah pertemuan), catatan wali kelas, tempat/tanggal, tanda tangan orang tua/wali, wali kelas (nama pegawai), dan kepala lembaga (nama diketik di halaman cetak, tidak disimpan). Semester yang punya catatan rapor juga tidak bisa dihapus. Route `kelas/{id}/rapor` (+ `/catatan`, `/cetak?semester=&siswa=`) dan `kelas-saya/{id}/rapor` (sama).

### Di luar AC-5

Nilai sikap/spiritual-sosial, ekstrakurikuler, prestasi, rapor P5 (Kurikulum Merdeka), format resmi K13/Merdeka, impor nilai dari Excel, remedial/nilai perbaikan, nilai per pertemuan, akses orang tua.

## 20. AC-6 Presensi mengajar & guru pengganti [OWNER, 2026-10-23 — usulan disetujui]

Latar: guru bisa mengajar di beberapa lembaga (mis. penempatan utama Al-Qur'an Unit 1, juga mengajar di SMP Unit 3). Kehadiran kerja harian tetap di HR-4 (PRD-001 §14); **presensi mengajar per jadwal** dicatat di Akademik karena jadwal, kelas, dan presensi siswa milik Akademik (ADR-001: HR tidak bergantung pada Academic).

| ID       | Keputusan        | Isi                                                                                                                                                 |
| -------- | ---------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-AC-13 | Guru piket       | **Jadwal piket per hari** per lembaga & tahun ajaran; guru piket hari itu disarankan pertama sebagai pengganti [OWNER]                              |
| OD-AC-14 | Pencatat         | **Guru** menandai "Sudah mengajar"; **guru piket / Operator Akademik / Kepala Lembaga** mencatat yang kosong/digantikan & mengoreksi [OWNER]        |
| OD-AC-15 | Cuti & pengganti | Cuti/izin tetap **per hari** (HR-3); pertemuan terdampak otomatis "Perlu pengganti"; pengganti **ditunjuk** dengan saran yang tidak bentrok [OWNER] |

### 20.1 Aturan dasar

- **Pertemuan** = satu baris jadwal pada satu tanggal: kelas aktif, tanggal di dalam tahun ajaran kelas, hari efektif sekolah (bukan libur kalender akademik), hari jadwal = hari tanggal itu.
- **Presensi mengajar** = satu catatan per pertemuan, di **lembaga kelasnya** (guru yang mengajar di dua lembaga tercatat di keduanya). Status: **Mengajar**; **Digantikan** (guru pengganti + alasan guru tidak hadir); **Kosong** (alasan). Alasan: Cuti, Sakit, Izin, Dinas luar, Alpa, Lainnya; keterangan opsional maks. 300.
- Pengampu & jam pertemuan disalin ke catatan agar riwayat tetap bila jadwal diubah/dihapus.
- Pertemuan yang lewat tanpa catatan = **"Belum dicatat"**, tidak otomatis Alpa [ASUMSI].

### 20.2 AC-6a Jadwal piket, Presensi mengajar, "Sudah mengajar"

- Permission baru **`academic.teaching.manage`** (Kelola presensi mengajar & jadwal piket): Operator Akademik, Admin Yayasan, **Kepala Lembaga** [ASUMSI].
- **Jadwal piket** (`/akademik/jadwal-piket`): per lembaga × tahun ajaran (berjalan atau yang belum lewat) × hari (Senin–Ahad); guru piket = pegawai aktif lembaga itu (kontrak HR), maks. 20 per hari [ASUMSI]. Pemilik `academic.teaching.manage`.
- **Presensi mengajar** (`/akademik/presensi-mengajar?lembaga=&tanggal=`, menu bagi pemilik izin dan guru yang piket hari ini): daftar pertemuan lembaga pada tanggal itu, pengampu, status; catat Mengajar/Digantikan/Kosong. Pemilik izin: tanggal mana pun di tahun ajaran yang belum lewat, tidak di masa depan; **guru piket: hanya lembaga & hari piketnya, tanggal hari ini** [ASUMSI]. Pilihan pengganti di AC-6a = pegawai aktif lembaga itu (guru piket hari itu di atas); saran tidak bentrok di AC-6b.
- **Kelas saya**: bagian "Mengajar 7 hari terakhir" — pertemuan miliknya beserta status; tombol **Sudah mengajar** untuk yang belum dicatat, paling cepat saat jam pelajaran mulai, paling lama 7 hari ke belakang [ASUMSI]. Pertemuan yang sudah dicatat petugas tidak bisa diubah guru.
- Mapel kelas yang sudah punya presensi mengajar tidak bisa dilepas dari kelas.
- Audit `academic.duty_roster_updated` (hari, jumlah guru) dan `academic.teaching_recorded` (tanggal, jam, mapel, status, pengganti diisi ya/tidak; tanpa keterangan).

### 20.3 AC-6b Cuti & guru pengganti

- Kontrak HR baru (cuti disetujui per pegawai & tanggal): pertemuan guru yang cuti ditandai **"Perlu pengganti"** di semua lembaga.
- Halaman **Perlu pengganti** per lembaga: hari ini s.d. 7 hari ke depan (cuti) + pertemuan bertanda Kosong.
- **Tunjuk pengganti** (boleh sebelum hari-H): saran = guru piket hari itu, lalu pegawai aktif lembaga yang tidak bentrok jadwal mengajar di semua lembaga dan tidak cuti.
- Pengganti melihat tugasnya di Kelas saya dan boleh mengisi presensi siswa pertemuan itu saja; lembaga mode per pertemuan: mengisi presensi siswa otomatis mencatat Mengajar (pengampu) / Digantikan (pengganti).
- Dikerjakan dua bagian [ASUMSI]: **AC-6b-1** kontrak cuti, Perlu pengganti, tunjuk/batalkan pengganti dengan saran; **AC-6b-2** tugas pengganti di Kelas saya, akses presensi siswa untuk pengganti, pencatatan otomatis dari presensi per pertemuan.
- Rincian teknis AC-6b-1 [ASUMSI]:
    - Kontrak HR `ApprovedLeaves` (pegawai → tanggal → nama jenis cuti; setiap tanggal di rentang cuti disetujui). Pertemuan menampilkan "Pengampu cuti (jenis)"; di Kelas saya tampil "Cuti".
    - Halaman `/akademik/perlu-pengganti?lembaga=` (tombol dari Presensi mengajar): pemilik izin melihat hari ini s.d. 7 hari ke depan; guru piket hari ini saja. Isinya pertemuan yang pengampunya cuti (termasuk yang sudah punya pengganti, untuk ditinjau) atau tercatat Kosong.
    - Calon pengganti = pegawai aktif lembaga kelas selain pengampu. **Tidak tersedia** bila cuti disetujui hari itu, punya jadwal mengajar sendiri yang beririsan (semua lembaga; libur sekolah tidak diperhitungkan), atau sudah menggantikan pertemuan lain yang beririsan. Urutan: piket & tersedia, tersedia, tidak tersedia (tetap tampil dengan alasannya, tidak bisa dipilih). Pemeriksaan yang sama dilakukan server saat menyimpan, termasuk dari halaman Presensi mengajar.
    - Penunjukan sebelum hari-H hanya oleh pemilik izin (maks. 7 hari ke depan) dan hanya status Digantikan; alasan bawaan "Cuti" bila pengampu cuti. Penunjukan hari ini/yang akan datang bisa dibatalkan (catatan dihapus, tercatat di audit).
- Rincian teknis AC-6b-2 [ASUMSI]:
    - **Kelas saya → "Tugas menggantikan"**: pertemuan berstatus Digantikan dengan pengguna sebagai pengganti, 6 hari terakhir s.d. 7 hari ke depan; tampil kelas, mapel, jam, lembaga, guru yang digantikan, dan alasannya. Menu Kelas saya juga muncul bagi pegawai yang punya tugas menggantikan walau tidak memegang kelas.
    - **Presensi siswa oleh pengganti** (`/kelas-saya/menggantikan/{jadwal}/{tanggal}/presensi`): hanya pertemuan yang ia gantikan, hanya tanggal itu, pada hari-H s.d. 6 hari sesudahnya (sama dengan batas pengampu), hanya di lembaga yang memakai presensi per pertemuan. Selain itu 404 / terkunci dengan pesan. Lembaga mode harian: presensi tetap oleh wali kelas.
    - **Catatan otomatis**: pengampu yang menyimpan presensi siswa per pertemuan miliknya (lewat Kelas saya) tercatat **Mengajar** dengan sumber **OTOMATIS** ("otomatis dari presensi siswa"), bila pertemuan itu belum punya catatan dan jam pelajarannya sudah mulai. Catatan yang sudah ada (mis. petugas mencatat Kosong) tidak diubah. Pengganti sudah tercatat Digantikan sejak ditunjuk. Presensi yang diisi operator tidak membuat catatan otomatis.

### 20.4 AC-6c Rekap

- Rekap bulanan per lembaga per guru: terjadwal, mengajar, digantikan, kosong, belum dicatat, dan jumlah **menggantikan**; unduh .xlsx.
- Rincian AC-6c [ASUMSI]:
    - Halaman `/akademik/rekap-mengajar?lembaga=&bulan=YYYY-MM` (tombol **Rekap** di Presensi mengajar), hanya pemilik `academic.teaching.manage` di lembaga itu (guru piket tidak). Bulan yang akan datang → bulan berjalan.
    - Dihitung sampai hari ini untuk bulan berjalan; pertemuan yang belum terjadi tidak dihitung. Pertemuan = sama dengan §20.1 (hari libur kalender akademik tidak dihitung).
    - Guru sebuah pertemuan = pengampu yang tercatat (bila belum dicatat: pengampu sekarang); tanpa pengampu → baris "(tanpa pengampu)". **Menggantikan** = jumlah pertemuan di lembaga ini yang ia gantikan; guru yang hanya menggantikan ikut tampil. **% Mengajar** = Mengajar ÷ Terjadwal. Baris **Jumlah** di bawah.
    - Unduh `.xlsx` dua lembar: **Rekap** (seperti halaman) dan **Rincian** (satu baris per pertemuan: tanggal, jam, kelas, mapel, pengampu, status, pengganti, alasan, dicatat oleh — **tanpa keterangan**).

### 20.5 Di luar AC-6

Izin per jam pelajaran (bukan sehari penuh), honor/insentif piket, notifikasi ke guru pengganti, tukar jadwal permanen.

## 21. AC-7 Akun & portal orang tua/wali [OWNER, 2026-10-28 — usulan disetujui]

Keputusan owner (2026-10-28):

| ID       | Topik              | Keputusan                                                                                                      |
| -------- | ------------------ | -------------------------------------------------------------------------------------------------------------- |
| OD-AC-16 | Siapa membuat akun | **Operator Akademik** lembaga siswa (pemilik izin kelola orang tua/wali siswa itu, OD-AC-09) dan Admin Yayasan |
| OD-AC-17 | Cara login         | **Nomor HP** sebagai username + **kata sandi sementara** yang wajib diganti saat pertama masuk                 |
| OD-AC-18 | Isi portal         | Profil & kelas, presensi, nilai & rapor, kalender akademik — **hanya baca**                                    |

Tahapan: **AC-7a** akun + Anak saya (profil, kelas & wali kelas, jadwal, kalender) · **AC-7b** presensi anak (rekap bulanan + rincian), nilai final & rapor per semester.

### 21.1 AC-7a Akun login orang tua/wali

- Tempat: detail siswa → **Orang tua/wali** → blok **Akun login** di tiap orang tua/wali. Hak akses sama dengan kelola orang tua/wali: siswa tidak terlihat → 404, tidak boleh mengelola → 403.
- **Buat akun**: username = nomor HP orang tua/wali yang tercatat, tanpa tanda `+` **[ASUMSI disetujui]**. HP kosong → ditolak dengan pesan "Isi dulu nomor HP…". HP sudah dipakai sebagai username akun lain → ditolak, operator memeriksa HP-nya.
- Kata sandi sementara tampil **sekali** (dialog: Salin / **Cetak kartu akun** / Sudah saya catat), tidak disimpan dan tidak masuk audit; wajib diganti saat pertama masuk (Core, OD-20). Kartu akun dicetak dari browser (berisi alamat aplikasi, username, kata sandi sementara); kata sandi tidak pernah masuk URL.
- **Atur ulang sandi** (sesi lama diakhiri), **Nonaktifkan**, **Aktifkan** — semua lewat layanan akun Core, tercatat di audit Core.
- Satu orang = satu akun: orang tua/wali dari beberapa anak (kakak-adik) cukup satu akun; dari detail anak lain akun itu tampil sebagai sudah ada.
- **Pengaman** **[ASUMSI disetujui]**: akun hanya bisa dibuat/diatur dari halaman siswa bila orangnya **murni orang tua/wali** — bukan pegawai, bukan siswa, tanpa penugasan & role, tidak terdaftar di yayasan lain, bukan Superadmin. Selain itu blok menampilkan alasannya dan akunnya diatur Admin Yayasan lewat Kelola akses. Tujuannya: operator tidak bisa mengatur ulang sandi pegawai/admin. Orang tua yang **sudah punya akun** (mis. juga pegawai) tidak dibuatkan akun baru; menu Anak saya muncul otomatis di akunnya.
- Orang tua/wali tanpa penugasan otomatis bekerja di "Seluruh Yayasan" (OD-09) tanpa izin apa pun; yang terlihat hanya Beranda, Profil, dan Anak saya.

### 21.2 AC-7a Anak saya (portal, hanya baca)

- Menu **Anak saya** (`/anak-saya`) muncul bila akun yang login tercatat sebagai orang tua/wali siswa mana pun. **Tanpa izin/role**: akses dari tautan orang tua/wali saja; tautan dilepas → akses hilang seketika. Siswa yang bukan anaknya → 404.
- **Daftar**: nama anak, kelas berjalan (atau lembaga + "belum masuk kelas"), hubungan.
- **Detail anak** (dengan pemilih anak bila lebih dari satu):
    - Profil ringkas: nama, jenis kelamin, NISN, tempat & tanggal lahir — **tanpa NIK, HP, alamat** **[ASUMSI]**.
    - Lembaga yang masih aktif + NIS + tanggal masuk.
    - Kelas tahun ajaran berjalan + **wali kelas** + **jadwal pelajaran** (hari, jam, mapel, guru pengampu).
    - **Kalender akademik** lembaganya: tahun ajaran berjalan, semester, libur mingguan, hari libur (yang sudah lewat diredupkan).

### 21.3 AC-7b Presensi, nilai, rapor anak

Dari detail anak: tombol **Presensi** dan **Nilai & rapor**. Akses sama dengan §21.2 (tautan orang tua/wali; bukan anaknya → 404). Pilihan **kelas** = semua kelas yang pernah diikuti anak (terbaru dulu); kelas yang bukan kelas anaknya di URL diabaikan (presensi/nilai) atau 404 (cetak rapor).

- **Presensi** (`/anak-saya/{id}/presensi`): pilih bulan (bulan tahun ajaran kelas yang sudah mulai, default bulan terakhir); rekap **Hadir/Sakit/Izin/Alpa** + rincian per tanggal. Mengikuti mode presensi lembaga (harian, atau per pertemuan dengan jam & mapel, §17). Hari yang belum diisi sekolah tidak ditampilkan (tidak dianggap alpa). **Keterangan dari guru tidak ditampilkan** [ASUMSI].
- **Nilai** (`/anak-saya/{id}/nilai`): pilih semester (default semester berjalan); hanya mapel dengan lembar nilai **FINAL** (nilai akhir, predikat, deskripsi, KKM; nilai di bawah KKM ditandai merah), rata-rata nilai final, ketidakhadiran S/I/A semester itu; mapel yang belum final disebut namanya.
- **Rapor** (`/anak-saya/{id}/rapor?kelas=&semester=`): halaman cetak rapor yang sama dengan sekolah (§19 AC-5d), hanya untuk anak itu, dan **hanya bila semua mapel kelas semester itu sudah final** [ASUMSI] — selain itu tombolnya tidak muncul dan alamatnya 404.
- **Tombol modul lain** (2026-10-30): detail anak juga menampilkan tombol yang didaftarkan modul lain lewat registri Core `GuardianPortalLinks` (alamat `/anak-saya/{id}/{suffix}`), mis. **Tagihan** dari Keuangan (PRD-003 §19). Academic tidak bergantung pada modul pemilik tombol; modul itu memeriksa tautan orang tua/wali lewat kontrak Academic `GuardianChildren` (anak + semua pendaftarannya, null bila bukan anaknya).

### 21.4 Di luar AC-7

Pendaftaran mandiri orang tua, lupa sandi lewat SMS/WhatsApp, notifikasi, pesan ke wali kelas, pembayaran online (melihat tagihan & kuitansi ada di PRD-003 FN-5).

### 21.5 Nomor HP unik & pencarian orang tua/wali [OWNER, 2026-10-28 — dari uji manual AC-7a]

| ID       | Topik                  | Keputusan                                                                                                                                                                 |
| -------- | ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-AC-19 | HP orang tua/wali unik | **Satu HP = satu orang tua/wali** di yayasan (HP dipakai sebagai username). Ayah & ibu yang berbagi satu HP keluarga: hanya satu yang diisi HP-nya                        |
| OD-AC-20 | Pencarian orang tua    | Cari **sebagian nama atau HP**; hasil: nama, HP tersamar, **nama anak + lembaganya**; dipakai **Admin Yayasan & Operator Akademik** di form Tambah siswa dan detail siswa |

- **Unik antar-orang tua/wali**: berlaku untuk orang yang sudah tertaut sebagai orang tua/wali siswa mana pun di yayasan ini; pembanding mengabaikan tanda `+` di depan. HP pegawai/siswa yang bukan orang tua/wali tidak ikut dibandingkan. Diperiksa saat: tambah orang baru (form Tambah siswa, detail siswa, impor), dan ubah HP orang tua/wali. Pesan menyebut nama pemilik HP dan menyarankan memilih orang itu lewat pencarian.
- Nama + HP sama persis tetap = orang yang sama (dipakai ulang, aturan B). NIK lain dengan HP yang sama → ditolak (sebelumnya menjadi orang baru).
- **Data lama** yang sudah dobel tidak diubah otomatis; mengubah orang tua/wali tanpa mengganti HP tetap boleh. Akun login belum bisa dibuat untuk HP yang dobel sampai salah satunya diperbaiki (pesan menyebut nama orang tua/wali lainnya).
- **Pencarian**: min. 3 huruf nama atau 4 angka HP; maks. 10 hasil; hanya orang tua/wali yang sudah tercatat & keanggotaannya aktif; anak ditampilkan maks. 3 (sisanya dihitung) dengan lembaga aktifnya. Route `orang-tua/cari` (form Tambah siswa, pengelola siswa di lembaga mana pun; lainnya 403) dan `siswa/{id}/orang-tua/cari` (detail siswa, menandai yang sudah tertaut). Throttle 30/menit.
- Form Tambah siswa: tiap baris orang tua/wali punya tombol **Cari yang sudah ada**; orang yang dipilih dikirim sebagai `membership_id` (data dirinya tidak diisi ulang/ditimpa), diperiksa ulang server.

## 22. AC-8 Penilaian & rapor per lembaga [OWNER, 2026-11-10 — arah & rincian AC-8a disetujui]

Latar: lembaga seperti MDA/pesantren menilai satu mapel dari **dua sisi** — ujian tulis (pengetahuan & pemahaman konsep) dan ujian praktik (keterampilan) — dan rapornya menampilkan angka + predikat tiap sisi serta rata-ratanya. Ada mapel yang hanya dinilai praktik (mis. Mutholaah, Qiroatul Kutub), kegiatan di luar kelas yang dinilai dengan huruf, mapel yang dikelompokkan (Pelajaran Madrasah, Keahlian Tambahan, Kepesantrenan), ekstrakurikuler, kepribadian, dan peringkat kelas. Contoh: rapor MDA yang dilampirkan owner 2026-11-10 (tidak disimpan di dokumen karena memuat data santri).

### 22.1 Keputusan owner

| ID       | Topik                        | Keputusan                                                                                                                                            |
| -------- | ---------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-AC-21 | Format rapor                 | Merevisi OD-AC-11: penilaian & rapor **bisa diatur per lembaga** (aturan berjenjang `academic.grading`), dibangun bertahap AC-8a–AC-8d [OWNER]       |
| OD-AC-22 | Nilai akhir mapel            | **Rata-rata biasa** dari nilai aspek yang dipakai mapel itu (seperti contoh: (98 + 75) ÷ 2 = 86,5), tanpa bobot antar-aspek [OWNER]                  |
| OD-AC-23 | Nilai huruf                  | **Ada**: kegiatan di luar kelas/ekstra dinilai huruf langsung tanpa angka → dirinci di AC-8b/AC-8d [OWNER]                                           |
| OD-AC-24 | Cakupan tahap pertama        | **AC-8a saja** (aspek penilaian per mapel; lembar nilai, leger, rapor menampilkan per aspek); AC-8b–AC-8d menyusul [OWNER]                           |
| OD-AC-25 | Rata-rata rapor beraspek     | **Rata-rata dari rata-rata tiap aspek** (contoh: (90,4 + 75,0) ÷ 2 = 82,7), bukan rata-rata kolom Rata-rata semua mapel [OWNER, 2026-11-10]          |
| OD-AC-26 | Jumlah & rata-rata rapor     | Hanya dari mapel bernilai angka di kelompok yang **ikut jumlah & rata-rata**; angka jumlah di contoh rapor owner dihitung manual [OWNER, 2026-11-10] |
| OD-AC-27 | Pengatur format rapor        | **Operator Akademik tiap lembaga dan Admin Yayasan** (`academic.classes.manage` di lembaga itu) [OWNER, 2026-11-11]                                  |
| OD-AC-28 | Logo kop rapor               | **Dibuat di AC-8c** (unggah PNG/JPG) [OWNER, 2026-11-11]                                                                                             |
| OD-AC-29 | Pengisi ekskul & kepribadian | **Wali kelas** dan **pengelola kelas** (Operator Akademik lembaga/Admin Yayasan) [OWNER, 2026-11-11]                                                 |
| OD-AC-30 | Peringkat kelas              | **Urut tanpa kembar** (1, 2, 3): rata-rata rapor ↓, lalu jumlah ↓, lalu nama A–Z [OWNER, 2026-11-11]                                                 |
| OD-AC-31 | Keterangan kepribadian       | **Otomatis per huruf** (diatur per butir per huruf di Format rapor); boleh diganti per siswa [OWNER, 2026-11-11]                                     |

### 22.2 Tahapan AC-8

| Tahap     | Isi                                                                                                                                                                  |
| --------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **AC-8a** | Aspek penilaian (mis. Tulis & Praktik) di aturan penilaian; mapel memilih aspek yang dipakai; lembar nilai, leger, rapor, dan portal orang tua menampilkan per aspek |
| AC-8b     | Kelompok mapel & urutannya; skala predikat yang bisa diatur (jumlah tingkat, batas, sebutan mis. A Sangat Baik … E Perlu Perbaikan); mapel bernilai huruf            |
| AC-8c     | Format rapor per lembaga: kop (logo, nama, alamat), judul, label kolom, penanda tangan tambahan (mis. Khodimul Ma'had), tanggal Hijriah                              |
| AC-8d     | Bagian tambahan rapor: ekstrakurikuler (predikat), kepribadian/sikap (predikat + keterangan), jumlah nilai, peringkat kelas                                          |

### 22.3 AC-8a Aspek penilaian [ASUMSI disetujui owner 2026-11-10]

**Aturan penilaian (memperluas AC-5a)**

- Aturan `academic.grading` mendapat **aspek**: 1–3 aspek, masing-masing kode singkat (huruf besar, maks. 10, unik), nama (maks. 50, mis. "Pengetahuan & pemahaman konsep", "Praktik/keterampilan"), dan **komponen sendiri** 1–6 berbobot dengan jumlah bobot **100 per aspek**. Kode komponen unik di seluruh aturan (mis. `TULIS_UTS`, `PRAKTIK`).
- KKM dan batas predikat A/B tetap satu per aturan, berlaku untuk tiap aspek dan rata-rata (skala predikat baru di AC-8b).
- **Aturan lama tetap sah**: aturan tanpa aspek dibaca sebagai **satu aspek** `NILAI` ("Nilai") berisi komponen lamanya. Selama aturan hanya punya satu aspek, semua tampilan sama persis seperti sekarang (nama aspek tidak ditampilkan).
- Form **Aturan penilaian** (Kalender akademik): tombol **Tambah aspek**; tiap aspek berisi daftar komponen & bobotnya sendiri. Tombol **Isi contoh: Tulis + Praktik** mengisi Pengetahuan & pemahaman konsep (Harian 40 / PTS 30 / PAS 30) dan Praktik / keterampilan (Ujian praktik 100). Kiriman lama tanpa aspek (`components`) tetap diterima sebagai satu aspek.
- Rincian teknis [ASUMSI]: form Mata pelajaran mengirim `grading_aspects_set=1` + `grading_aspects[]` hanya bila pilihan aspek tampil; tanpa penanda itu pilihan aspek mapel tidak diubah. Aspek yang dicentang harus ada di aturan yang berlaku di lembaga mapel; semua dicentang disimpan `null` (ikut aspek baru yang ditambah kelak).

**Aspek per mapel**

- Di menu **Mata pelajaran** (AC-3a), mapel mendapat pilihan **Aspek yang dinilai** (centang, minimal satu), hanya muncul bila aturan yang berlaku di lembaga mapel itu punya lebih dari satu aspek. Kosong/tidak diatur = **semua aspek**. Disimpan sebagai kode aspek di `ac_subjects.grading_aspects` (jsonb, boleh kosong).
- Kode aspek yang tidak ada di aturan yang dipakai lembar diabaikan; bila tidak ada yang tersisa → semua aspek.
- Pilihan aspek **disalin ke lembar nilai** saat lembar pertama kali disimpan: salinan aturan lembar hanya memuat aspek yang dinilai pada mapel itu. Mengubah aspek mapel sesudahnya hanya berlaku untuk lembar baru, atau lewat **Terapkan aturan terbaru** selama lembar masih DRAFT.

**Lembar nilai (memperluas AC-5b)**

- Tabel siswa × komponen dikelompokkan per aspek (judul kolom bertingkat: aspek → komponen), lalu **nilai aspek** (angka + predikat) dan **nilai akhir**.
- **Nilai aspek** = Σ nilai komponen × bobot ÷ 100, dibulatkan ke bilangan bulat (cara pembulatan sama dengan AC-5b); kosong bila ada komponen aspek itu yang kosong.
- **Nilai akhir mapel** = rata-rata nilai aspek yang dipakai mapel (OD-AC-22), **1 desimal**, dibulatkan setengah ke atas (mis. 86,5; mapel satu aspek: 75 → 75,0). Kosong bila ada nilai aspek yang kosong. Predikat & tanda "di bawah KKM" untuk nilai akhir memakai nilai 1 desimal ini.
- Kolom `ac_grades.final_score` diubah menjadi desimal `numeric(4,1)`. Nilai aspek **tidak disimpan terpisah**; dihitung dari nilai komponen + salinan aturan lembar setiap kali dibutuhkan (lembar, leger, rapor) agar tidak bisa berbeda dari komponennya [keputusan teknis saat membangun]. Data lama tidak berubah nilainya (bilangan bulat = x,0).
- **Finalkan**: semua siswa wajib punya nilai akhir (artinya semua aspek mapel itu lengkap). Aturan lain (buka kembali, audit) tetap sama.

**Leger, rapor, portal**

- **Leger** (AC-5c): tetap satu kolom per mapel berisi **nilai akhir** (1 desimal); rata-rata tetap 1 desimal. Unduhan .xlsx mendapat lembar kedua **Per aspek** (siswa × mapel–aspek) bila lembaga memakai lebih dari satu aspek.
- **Rapor** (AC-5d): bila gabungan aspek mapel-mapel final lebih dari satu, tabel mapel menjadi: Mata pelajaran · KKM · per aspek (Angka · Predikat) · Rata-rata; aspek yang tidak dipakai mapel ditulis "–". **Deskripsi** pindah ke daftar di bawah tabel (hanya mapel yang deskripsinya diisi) supaya tabel muat di A4. Baris **Jumlah** dan **Rata-rata** per aspek dan nilai akhir. Satu aspek → tampilan rapor sama seperti sekarang.
- **Portal orang tua** (AC-7b, Nilai): menampilkan nilai per aspek + nilai akhir dengan aturan yang sama.

**Di luar AC-8a**: kelompok mapel, skala predikat 5 tingkat & sebutan kata, nilai huruf (AC-8b); kop/penanda tangan/tanggal Hijriah (AC-8c); ekstrakurikuler, kepribadian, peringkat kelas (AC-8d); bobot antar-aspek (OD-AC-22: tidak dipakai).

### 22.4 AC-8b Kelompok mapel, skala predikat & nilai huruf [ASUMSI disetujui owner 2026-11-10]

Acuan contoh rapor owner: mapel dikelompokkan bernomor (1 Pelajaran Madrasah, 2 Keahlian Tambahan, 3 Pelajaran Kepesantrenan) dengan sub-huruf a, b, c; predikat ditulis dengan kata (Sangat Baik, Baik, Cukup Baik) dan ada kotak **Keterangan predikat** A–E; mapel kegiatan (mis. Riyadhah) bernilai huruf; mapel kepesantrenan tidak ikut kolom rata-rata.

**Kelompok mapel**

- **Tabel `ac_subject_groups`**: per lembaga — nama (maks. 60, unik di lembaga), urutan (bilangan bulat), **ikut jumlah & rata-rata rapor** (ya/tidak, bawaan ya).
- Dikelola di menu **Mata pelajaran** (bagian **Kelompok mapel**: tambah, ubah, hapus bila belum dipakai mapel), oleh pemegang `academic.classes.manage` di lembaga itu.
- Mapel mendapat **Kelompok** (opsional) dan **Urutan** (bilangan bulat, opsional) di form-nya. Urutan tampil di mana pun: kelompok (urutan, nama) → mapel (urutan, nama); mapel tanpa kelompok di akhir.
- Lembaga **tanpa kelompok** → rapor, leger, dan halaman lain tampil seperti sekarang (urut nama).
- **Rapor**: baris judul kelompok bernomor (1, 2, 3 …), mapel di bawahnya bersub-huruf (a, b, c …); mapel tanpa kelompok di bawah judul "Lainnya" (hanya bila lembaga punya kelompok). Mapel di kelompok yang **tidak ikut jumlah & rata-rata** tetap tampil lengkap, tetapi kolom Rata-rata-nya "–" dan nilainya tidak masuk baris Jumlah/Rata-rata.
- **Leger**: kolom mapel mengikuti urutan kelompok; rata-rata siswa/kelas juga hanya dari kelompok yang ikut rata-rata.

**Skala predikat (menggantikan batas A/B tetap)**

- Aturan penilaian `academic.grading` mendapat **daftar predikat** 2–6 tingkat, urut dari tertinggi: huruf (1–2 huruf besar, unik), **sebutan** (opsional, maks. 30, mis. "Sangat Baik"), **nilai minimal** (0–100, menurun tegas; tingkat terakhir otomatis 0).
- KKM tetap terpisah (dipakai untuk tanda "di bawah KKM").
- **Aturan lama tetap sah**: batas A/B dibaca sebagai A ≥ batas A, B ≥ batas B, C ≥ KKM, D ≥ 0 tanpa sebutan → tampilan sama seperti sekarang.
- Tombol **Isi contoh 5 tingkat**: A Sangat Baik ≥ 90 · B Baik ≥ 75 · C Cukup Baik ≥ 60 · D Kurang Baik ≥ 40 · E Perlu Perbaikan ≥ 0 (cocok dengan contoh rapor: 98 Sangat Baik, 88/75 Baik, 70 Cukup Baik).
- Tampilan: bila tingkat punya sebutan, kolom Predikat rapor menulis **sebutannya** dan rapor mendapat kotak **Keterangan predikat** (huruf — sebutan); lembar nilai, leger, dan portal menulis huruf + sebutan. Tanpa sebutan → huruf saja seperti sekarang.
- Lembar nilai menyimpan skala predikat di salinan aturannya (sama seperti KKM & komponen).

**Mapel bernilai huruf**

- Mapel mendapat **Jenis nilai**: **Angka** (bawaan) atau **Huruf** — untuk kegiatan di luar kelas/ekstra yang dinilai langsung dengan huruf (OD-AC-23).
- Lembar nilai mapel huruf: per siswa memilih **huruf dari skala predikat** untuk tiap aspek yang dinilai mapel itu (pilihan, bukan ketik), plus deskripsi. Tidak ada komponen & nilai akhir angka.
- Disimpan di kolom baru `ac_grades.letters` (jsonb, kode aspek → huruf); jenis nilai disalin ke lembar (`ac_grade_sheets.grade_type`) saat lembar pertama kali disimpan. Mengganti jenis nilai mapel hanya berlaku untuk lembar baru, atau lewat **Terapkan aturan terbaru** selama DRAFT — nilai yang tidak cocok dengan jenis baru dikosongkan (ada peringatan sebelum menerapkan).
- **Finalkan**: semua siswa wajib punya huruf di setiap aspek.
- **Rapor**: kolom Angka berisi huruf, Predikat berisi sebutannya; Rata-rata "–"; tidak masuk Jumlah/Rata-rata. **Leger**: sel berisi huruf, tidak masuk rata-rata & hitungan di bawah KKM. **Portal orang tua**: huruf + sebutan.

**Rincian teknis AC-8b** [keputusan saat membangun]:

- Route kelompok: `POST akademik/mapel/kelompok`, `PATCH|DELETE akademik/mapel/kelompok/{id}` (izin `academic.classes.manage` di lembaga kelompok). Audit `academic.subject_group_created|updated|deleted`. Urutan kelompok & mapel 0–999.
- Form mapel mengirim `group_id`, `sort_order`, `grade_type`; kelompok/urutan/jenis nilai hanya diubah bila `grade_type` ikut terkirim (kiriman lama tetap aman). Kelompok harus milik lembaga mapel (dijaga juga oleh foreign key gabungan).
- Aturan penilaian menyimpan `predicates` (huruf, sebutan, min); form lama `grade_a`/`grade_b` tetap diterima. Nilai minimal tingkat terakhir dipaksa 0 oleh server.
- Rapor: kolom KKM mapel huruf "–"; kolom Angka mapel huruf berisi hurufnya; kolom Predikat berisi sebutan (atau huruf bila tanpa sebutan); kolom Rata-rata mapel di kelompok yang tidak ikut rata-rata "–". Kotak **Keterangan predikat** memakai skala lembar final pertama. Leger: sel mapel huruf berisi huruf (aspek digabung "A / B"); judul kolom "tak ikut rata-rata" untuk mapel angka di kelompok yang tidak ikut.

**Di luar AC-8b**: kop/penanda tangan/tanggal Hijriah (AC-8c); ekstrakurikuler, kepribadian, peringkat kelas, presensi gaya baru (AC-8d); nilai huruf yang dihitung dari angka (predikat sudah melakukannya).

### 22.5 AC-8c Format rapor per lembaga [ASUMSI disetujui owner 2026-11-11]

Acuan contoh rapor owner: kop berlogo (nama pondok, nama madrasah, alamat, kode pos), judul "LAPORAN HASIL BELAJAR SANTRI", sebutan "Santri"/"Wali Santri", tanggal Hijriah di atas tanggal Masehi ("5 Muharram 1448 H / 20 Juni 2026"), penanda tangan Wali Santri, Wali Kelas, Kepala Madrasah, dan "Mengetahui, Khodimul Ma'had".

**Data**

- **Tabel `ac_report_formats`**: satu baris per lembaga (boleh tidak ada → tampilan rapor sekarang). Isi:
    - **Kop**: baris 1 (mis. nama yayasan/pondok, maks. 120), baris 2 (nama lembaga, bawaan = nama lembaga), baris 3–4 (alamat, telepon/kode pos; masing-masing maks. 160), **logo** (opsional).
    - **Judul rapor** (bawaan "LAPORAN HASIL BELAJAR", maks. 80).
    - **Sebutan peserta didik**: Siswa (bawaan) / Santri / Murid → dipakai di judul tanda tangan ("Orang tua/wali siswa" → "Wali Santri") dan label identitas.
    - **Tempat** (bawaan tempat tanggal rapor, mis. "Karawang"; maks. 60) dan **tampilkan tanggal Hijriah** (ya/tidak).
    - **Kepala lembaga**: jabatan (bawaan "Kepala lembaga", mis. "Kepala Madrasah") dan nama (opsional; tetap bisa diganti saat cetak).
    - **Penanda tangan "Mengetahui"** (opsional, 0–1 orang): jabatan (mis. "Khodimul Ma'had") dan nama.
- **Logo**: PNG/JPG maks. 1 MB, disimpan di disk privat (pola sama dengan lampiran pengeluaran, jenis file dari isi file), keluar lewat controller setelah izin dicek; tidak ada URL publik.

**Pengelolaan**

- Halaman **Format rapor** per lembaga (`/akademik/format-rapor?lembaga=`), dibuka dari tombol **Atur format rapor** di halaman Rapor dan dari menu Mata pelajaran. Diubah oleh pemegang `academic.classes.manage` di lembaga itu (Operator Akademik / Admin Yayasan) [ASUMSI]; pratinjau kop langsung di halaman.
- Audit `academic.report_format_saved` (lembaga, field yang berubah; tanpa isi logo).

**Rapor cetak**

- Kop berlogo di atas (logo kiri, teks rata tengah, garis ganda di bawah), lalu judul.
- Tanggal Hijriah dihitung **di browser** dari tanggal rapor (kalender Umm al-Qura, bahasa Indonesia, mis. "5 Muharam 1448 H") tanpa pustaka baru; bisa diketik ulang di halaman cetak bila perlu penyesuaian (rukyat/ketetapan lembaga).
- Tanda tangan: baris pertama Wali {sebutan} · Wali kelas · {jabatan kepala lembaga}; bila ada penanda tangan "Mengetahui", baris kedua di tengah: "Mengetahui," + jabatan + nama.
- Lembaga tanpa format → rapor sama seperti sekarang.

**Rincian teknis AC-8c** [keputusan saat membangun]:

- Route: `GET akademik/format-rapor?lembaga=` dan `POST akademik/format-rapor/{lembaga}` (multipart). Pilihan lembaga = lembaga aktif yang boleh dikelola kelasnya; lembaga di luar cakupan → 404, tanpa izin kelola → 403.
- Logo tidak punya alamat sendiri: dikirim sebagai data URI ke halaman Format rapor dan halaman cetak rapor (sekolah, wali kelas, portal orang tua) yang izinnya sudah dicek. Jenis file dibaca dari isi file (finfo); logo lama dihapus saat diganti/dihapus.
- Baris kop yang kosong tidak ditampilkan. Isian tempat, tanggal Hijriah, dan nama kepala di halaman cetak terisi dari format dan tetap bisa diubah sebelum cetak (tidak disimpan).
- Halaman Rapor menampilkan tombol **Atur format rapor** bagi pengelola kelas di lembaga itu.

**Di luar AC-8c**: stempel/tanda tangan gambar, catatan kaki rapor (mis. "SKBM"), format kertas selain A4, tahun pelajaran Hijriah otomatis (nama tahun ajaran sudah bisa "1447/1448"); ekstrakurikuler, kepribadian, peringkat kelas (AC-8d).

### 22.6 AC-8d Ekstrakurikuler, kepribadian & peringkat kelas [DISETUJUI OWNER 2026-11-11 — OD-AC-29 s.d. OD-AC-31]

Acuan contoh rapor owner: bagian **Kegiatan ekstrakurikuler** (daftar a–j dengan kolom Pred: huruf atau "-" bila tidak ikut), **Kepribadian diri** (Kelakuan, Kerajinan, Kerapihan, Kebersihan, Kedisiplinan, Ketaatan — huruf + keterangan, mis. "Kepribadian baik, sopan, dan jujur"), **Jumlah presensi** (sudah ada, AC-5d), dan **Peringkat kelas** ("1 dari 12 Santri").

**Daftar butir per lembaga**

- **Tabel `ac_report_items`**: per lembaga — jenis **EKSKUL** atau **KEPRIBADIAN**, nama (maks. 60, unik per lembaga & jenis), urutan, **keterangan per huruf** (khusus kepribadian, maks. 100 per huruf, mis. Kelakuan B → "Kepribadian baik, sopan, dan jujur"; OD-AC-31), aktif/nonaktif. Hapus hanya bila belum pernah dinilai; selain itu nonaktifkan.
- Dikelola di halaman **Format rapor** (AC-8c), bagian baru **Ekstrakurikuler** dan **Kepribadian**, oleh pemegang `academic.classes.manage` di lembaga itu. Tombol **Isi contoh 6 aspek** mengisi butir kepribadian seperti contoh rapor beserta keterangan A–E (nama yang sudah ada dilewati).
- Lembaga tanpa butir → bagian itu tidak tampil di rapor.

**Penilaian per siswa**

- **Tabel `ac_report_item_grades`**: kelas × semester × pendaftaran siswa × butir — huruf (dari skala predikat lembaga, AC-8b) dan keterangan pengganti (kepribadian, maks. 100; kosong = keterangan otomatis menurut huruf).
- Ekstrakurikuler tanpa huruf = siswa **tidak ikut** → "-" di rapor.
- Diisi di halaman baru **Ekstrakurikuler & kepribadian** per kelas per semester (tabel siswa × butir, simpan sekaligus), dibuka dari halaman Rapor. Pengisi: **wali kelas** (Kelas saya) dan **pengelola kelas** (Operator Akademik/Admin Yayasan) — sama seperti catatan wali kelas (OD-AC-29). Kelas tahun lewat hanya dibaca. Audit `REPORT_ITEMS_GRADED` (kelas, semester, jumlah siswa; tanpa isi nilai). Semester yang sudah punya nilai ekskul/kepribadian tidak bisa dihapus.

**Peringkat kelas**

- Pilihan **Tampilkan peringkat kelas** (ya/tidak) di Format rapor.
- Dihitung otomatis dari **rata-rata rapor** (OD-AC-25: rapor beraspek = rata-rata dari rata-rata aspek) di antara siswa kelas itu yang punya rata-rata pada semester tersebut; siswa yang keluar dari kelas tidak ikut. Peringkat **urut tanpa kembar** (OD-AC-30): rata-rata ↓, jumlah ↓, nama A–Z.
- Rapor menulis "{peringkat} dari {jumlah} {sebutan}" (mis. "1 dari 12 Santri"); daftar rapor juga menampilkan "peringkat X dari N" bila pilihan aktif. Leger **tidak** menampilkan peringkat (keputusan saat membangun: leger tetap data mentah nilai).

**Rapor cetak**

- Di bawah tabel nilai: tabel **Kegiatan ekstrakurikuler** (dua kolom berdampingan bila butir > 5: nama · predikat) dan tabel **Kepribadian diri** (nama · huruf · keterangan); di bawah kotak **Ketidakhadiran** ada **Peringkat kelas**. Layout tetap muat satu halaman A4 untuk ±20 mapel [ASUMSI].
- Portal orang tua (AC-7b): rapor cetak sama (data ekskul, kepribadian & peringkat ikut terbawa).
- **AC-8d-2 — halaman nilai anak** (`/anak-saya/{id}/nilai`):
    - **Ekstrakurikuler**: hanya kegiatan yang diikuti (punya huruf); bila lembaga punya daftar tapi anak belum dinilai → "Belum ada nilai ekstrakurikuler semester ini".
    - **Kepribadian**: semua aspek, huruf ("–" bila belum dinilai) + keterangan (otomatis per huruf atau tulisan wali kelas).
    - Keduanya tampil langsung tanpa menunggu nilai final, seperti ketidakhadiran [ASUMSI].
    - **Peringkat kelas** ("1 dari 12 santri") hanya bila lembaga mengaktifkan peringkat **dan** rapor semester itu lengkap (semua mapel final), agar angkanya tidak berubah-ubah selama nilai belum final [ASUMSI].

**Teknis (dibangun)**

- Migrasi `2026_11_11_200017_create_ac_report_items_tables` (`ac_report_items`, `ac_report_item_grades`, kolom `ac_report_formats.show_rank`).
- `Application/Grading/ReportItems` (kelola butir), `ReportItemGrades` (lembar & simpan nilai), `ReportCards` (ekskul, kepribadian, `ranks()`).
- Rute: `POST akademik/format-rapor/{organization}/butir`, `POST …/butir/contoh`, `PATCH|DELETE akademik/format-rapor/butir/{item}`, `GET|POST kelas/{class}/rapor/ekskul-kepribadian`, `GET|POST kelas-saya/{class}/rapor/ekskul-kepribadian`.
- Halaman: `academic/grades/report-items`, bagian baru di `academic/grades/report-format`, tabel baru di `print/report-cards`.

**Di luar AC-8d**: prestasi, catatan per ekstrakurikuler, nilai ekstrakurikuler oleh pembina kegiatan (bukan wali kelas), peringkat paralel antar-kelas, deskripsi sikap Kurikulum Merdeka.

## 23. AC-10 Dashboard Akademik [OWNER, 2026-12-08 — 3 keputusan + rincian disetujui]

Asal: prototipe Stitch "Dashboard Akademik" (UX-6, 2026-12-08). Tata letak diambil, warna & huruf tetap BRAND-001. Nomor **AC-10** karena AC-9 sudah dicadangkan untuk ekspor Dapodik/EMIS & PPDB.

### 23.1 Keputusan owner

| No       | Keputusan                                                                                                                                                                                           |
| -------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-AC-32 | **Halaman sendiri** di menu **Akademik → Dashboard akademik**. Beranda tidak berubah.                                                                                                               |
| OD-AC-33 | **Empat kartu angka**: siswa aktif (+ baru tahun ajaran ini), kelas (+ tanpa wali kelas aktif), kesiapan nilai rapor (% lembar Final), presensi mengajar hari ini (% terlaksana + perlu pengganti). |
| OD-AC-34 | **Perlu tindak lanjut**: kelas tanpa wali kelas aktif, lembar nilai belum Final menjelang akhir semester, pertemuan perlu guru pengganti, siswa aktif belum masuk kelas.                            |

### 23.2 Siapa & cakupan [ASUMSI]

- Halaman terbuka bagi pemilik **`academic.students.view`** (Admin Yayasan, Pimpinan, Kepala Lembaga, Koordinator, Operator Akademik). **Tanpa izin baru.**
- Semua angka & daftar dihitung **hanya dari lembaga yang terlihat** pengguna di lembaga kerja aktif (cakupan sama dengan daftar siswa, §5.3). Koordinator dengan filter jenjang hanya melihat jenjangnya.
- Saringan **Lembaga** di kepala halaman: "Semua lembaga (n)" (bawaan) atau satu lembaga. Tidak ada saringan tahun: selalu **tahun ajaran berjalan** kalender tiap lembaga dan **semester yang mencakup hari ini** (bila hari ini di luar semester: semester terakhir yang sudah lewat).
- Guru biasa / wali kelas tanpa izin di atas tidak melihat menu ini (mereka memakai **Kelas saya**).

### 23.3 Isi halaman [ASUMSI]

**Kepala halaman**: judul "Dashboard akademik", keterangan "Ringkasan {lembaga/semua lembaga} · Semester {nama} {tahun ajaran}", saringan Lembaga, tombol **Tambah siswa** (hanya bila boleh `academic.students.manage`).

**Kartu angka** (satu baris; HP 2×2), masing-masing bisa diklik ke halaman asalnya:

| Kartu                      | Angka besar                                                                                                                 | Baris kecil                                                                                | Tautan                           |
| -------------------------- | --------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------ | -------------------------------- |
| Siswa aktif                | Jumlah **siswa** (bukan pendaftaran) dengan pendaftaran terbuka di lembaga terlihat                                         | "+x baru tahun ajaran ini" = pendaftaran dengan tanggal masuk ≥ awal tahun ajaran berjalan | Data siswa                       |
| Kelas                      | Jumlah kelas **aktif** tahun ajaran berjalan                                                                                | "x belum punya wali kelas aktif" (oranye bila > 0)                                         | Kelas                            |
| Kesiapan nilai rapor       | % lembar nilai **Final** dari seluruh mapel kelas aktif × semester berjalan (mapel kelas tanpa lembar = belum)              | "x masih Draf/belum diisi"                                                                 | — (rincian per lembaga di tabel) |
| Presensi mengajar hari ini | % pertemuan hari ini yang tercatat **Mengajar/Digantikan** dari seluruh pertemuan terjadwal hari ini (hari libur → "Libur") | "x dari y sudah dicatat · z perlu pengganti"                                               | Presensi mengajar                |

**Tabel "Sebaran siswa & kesiapan rapor per lembaga"** (HP: kartu per lembaga): Lembaga · Siswa aktif · Kelas · Progres nilai (badge "86% Final" ungu bila semua Final, abu bila belum) · Presensi mengajar hari ini (%) · tombol **Kelola** (→ daftar Kelas lembaga itu). Hanya lembaga jenis LEMBAGA yang punya tahun ajaran berjalan.

**Panel "Perlu tindak lanjut"** (kanan di layar lebar, di bawah tabel di HP), maks. 10 butir terbaru dengan jumlah di judul dan tautan "Lihat semua" bila lebih:

| Butir                          | Muncul bila                                                                                                                                                                        | Tautan                           |
| ------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------- |
| Kelas tanpa wali kelas aktif   | Kelas aktif tahun berjalan dengan `homeroom_employee_id` kosong **atau** pegawainya tidak aktif / tidak ditempatkan lagi di lembaga itu                                            | Detail kelas                     |
| Lembar nilai belum Final       | Dalam **30 hari terakhir** semester berjalan (atau sudah lewat akhir semester) masih ada mapel kelas yang belum Final — **dikelompokkan per kelas** ("VII-A: 3 mapel belum Final") | Detail kelas, tab Mata pelajaran |
| Pertemuan perlu guru pengganti | Pengampu cuti disetujui pada pertemuan **hari ini s.d. 7 hari ke depan** dan belum ada catatan/pengganti (sama dengan halaman Perlu pengganti, AC-6b)                              | Perlu pengganti                  |
| Siswa aktif belum masuk kelas  | Pendaftaran terbuka tanpa keanggotaan kelas terbuka di tahun ajaran berjalan — **satu butir per lembaga** ("MTs Unit 1: 4 siswa")                                                  | Data siswa lembaga itu           |

Kosong → "Tidak ada yang perlu ditindaklanjuti." dengan ikon centang.

### 23.4 Teknis (usulan)

- Tanpa migrasi & tanpa izin baru; tanpa data baru — semua dihitung dari tabel yang ada (`ac_enrollments`, `ac_classes`, `ac_class_members`, `ac_class_subjects`, `ac_grade_sheets`, `ac_schedule_entries`, `ac_teaching_records`) + kontrak HR yang sudah ada (`ActiveEmployees`, `ApprovedLeaves`).
- `Application/Dashboard/AcademicDashboard` (satu kelas, query per kelompok angka, disaring `StudentVisibility`/node terlihat); presensi mengajar memakai `Lessons::forOrganization` yang sudah dipakai Presensi mengajar agar angkanya sama persis.
- Rute `GET akademik/dashboard` (`academic.dashboard`), halaman `academic/dashboard.tsx`, menu Akademik paling atas.
- Kinerja: satu muat halaman ≤ ±15 query; tidak di-cache (data berubah sepanjang hari) [ASUMSI].
- Test: cakupan (Koordinator tidak melihat lembaga lain), tiap angka kartu, tiap jenis butir tindak lanjut, hari libur.

### 23.5 Tahapan

- **AC-10a**: kartu angka + tabel per lembaga — **SELESAI (`8d5486e`, uji owner lancar)**. Catatan tampilan: lembaga diurut siswa terbanyak; lembaga tanpa siswa & kelas disembunyikan di balik tombol "Tampilkan n lembaga…".
- **AC-10b**: panel Perlu tindak lanjut — **SELESAI (`b002fef`, uji owner lancar)**. Catatan: butir nilai = mendesak (merah) bila semester tinggal ≤ 7 hari atau sudah lewat; butir pengganti = mendesak bila mulai hari ini; kelas tanpa wali selalu mendesak. Pengganti dihitung bila pengampu cuti dan pertemuan belum berstatus Digantikan.

### 23.6 Di luar AC-10

Grafik tren (presensi/nilai per bulan), agenda kalender (menunggu fitur **Agenda di kalender akademik**), ekspor dashboard, dashboard untuk guru/wali kelas (sudah ada **Kelas saya**), angka keuangan/asrama (ada di Beranda masing-masing modul).

## 24. AC-11 Agenda kalender akademik [OWNER, 2026-12-08 — 3 keputusan + rincian disetujui]

Asal: prototipe Stitch "Kalender Akademik" (kalender bulanan + daftar agenda semester). Tata letak diambil, warna & huruf tetap BRAND-001.

### 24.1 Keputusan owner

| No       | Keputusan                                                                                                                                                                                                                                                          |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| OD-AC-35 | Agenda dikelola **Admin Yayasan** (semua agenda) dan **Operator Akademik** (hanya agenda lembaganya sendiri).                                                                                                                                                      |
| OD-AC-36 | Agenda berlaku untuk **seluruh lembaga pemakai kalender** atau **lembaga tertentu** (boleh beberapa sekaligus).                                                                                                                                                    |
| OD-AC-37 | Agenda tampil di halaman kalender/agenda, **Dashboard akademik**, **Kelas saya** (guru & wali kelas), dan **portal orang tua (Anak saya)**. (Pilihan "hanya halaman kalender" ikut dicentang bersama yang lain; dibaca sebagai: halaman agenda + tiga tempat itu.) |

### 24.2 Data agenda [ASUMSI]

| Isian                      | Aturan                                                                                                                                               |
| -------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| Judul                      | wajib, maks. 100 karakter                                                                                                                            |
| Jenis                      | daftar tetap: **Ujian**, **Praktik**, **Kegiatan**, **Batas waktu**, **Rapor**, **Lainnya** — menentukan warna penanda                               |
| Tanggal mulai – selesai    | wajib; selesai ≥ mulai; maks. **31 hari**; harus di dalam satu tahun ajaran kalender itu (agenda ikut tahun ajaran, seperti hari libur §18 P4)       |
| Keterangan                 | opsional, maks. 300 karakter                                                                                                                         |
| Berlaku untuk              | **Semua lembaga pemakai kalender ini** (hanya Admin Yayasan) **atau** daftar lembaga (centang; Operator hanya bisa memilih lembaga dalam cakupannya) |
| Tampil di portal orang tua | ya/tidak, bawaan **tidak** — agenda internal (mis. "Batas input nilai") tidak terlihat orang tua kecuali dicentang                                   |

- Tabel baru `ac_agenda_events` (tenant, kalender, tahun ajaran, judul, jenis, mulai, selesai, keterangan, semua lembaga ya/tidak, tampil ke orang tua, dibuat oleh) + `ac_agenda_event_organizations` (agenda × lembaga). Audit `academic.agenda_added|updated|removed` (judul, tanggal, lembaga; tanpa keterangan).
- **Ubah/hapus**: Admin Yayasan semua agenda; Operator Akademik hanya agenda yang **semua** lembaganya ada di cakupannya (agenda seluruh kalender tidak bisa diubah Operator).
- Hari libur & libur mingguan (§18 P4) **tidak** dipindah ke agenda; keduanya tetap di Kalender akademik dan hanya **ikut ditampilkan** (abu-abu) di tampilan bulan.

### 24.3 Halaman Agenda akademik [ASUMSI]

- Halaman baru **Akademik → Agenda akademik** (`/akademik/agenda`), bisa dibuka dari lembaga kerja mana pun oleh pemilik izin lihat siswa. Halaman **Kalender akademik** (pengaturan tahun ajaran, Admin Yayasan) tetap seperti sekarang dan mendapat tautan ke Agenda.
- Kepala: saringan **Lembaga** ("Semua lembaga" atau satu), tombol **Tambah agenda** (bila berhak).
- **Tampilan bulan** (desktop): judul bulan + rentang bulan Hijriah (dihitung browser, Umm al-Qura — sama dengan rapor AC-8c), tombol bulan sebelum/sesudah & **Hari ini**; kotak tanggal berisi pita agenda berwarna menurut jenis, hari libur/libur mingguan abu-abu, hari ini disorot ungu. Klik agenda → pop-up rincian (dengan Ubah/Hapus bila berhak).
- **Daftar agenda semester** di kanan (desktop) / di bawah kalender (HP): agenda semester berjalan urut tanggal, dengan jenis, tanggal, dan lembaga.
- **HP**: kalender ringkas (titik warna per tanggal) + daftar agenda.
- Tambah/ubah lewat pop-up `FormDialog`, hapus lewat `ConfirmAction` (pedoman UX-3).

### 24.4 Tampil di tempat lain [ASUMSI]

| Tempat             | Isi                                                                                                           |
| ------------------ | ------------------------------------------------------------------------------------------------------------- |
| Dashboard akademik | Bagian **Agenda 14 hari ke depan** (maks. 5, tautan ke Agenda akademik), lembaga sesuai saringan dashboard    |
| Kelas saya         | Bagian **Agenda** 14 hari ke depan untuk lembaga tempat guru mengajar/menjadi wali kelas                      |
| Anak saya (portal) | Bagian **Agenda** 30 hari ke depan untuk lembaga anak, **hanya agenda bertanda "tampil di portal orang tua"** |

### 24.5 Akses & teknis [ASUMSI]

- Izin baru **`academic.agenda.manage`** untuk Admin Yayasan dan Operator Akademik → wajib `php artisan educore:sync-access`. Melihat: pemilik `academic.students.view`; guru lewat Kelas saya; orang tua lewat tautan orang tua/wali (AC-7).
- `Application/Calendar/ManageAgenda` (tambah/ubah/hapus + pemeriksaan cakupan), `AgendaQuery` (agenda per rentang tanggal & lembaga, dipakai keempat tempat).

### 24.6 Tahapan

- **AC-11a**: data, izin, halaman Agenda akademik (bulan + daftar), tambah/ubah/hapus — **SELESAI (`8f87e2a`, uji owner lancar)**. Teknis: migrasi `2026_12_08_200019` (`ac_agenda_events`, `ac_agenda_event_organizations`; CHECK jenis & rentang ≤ 31 hari), `Domain/Calendar/AgendaCategory`, `Application/Calendar/{AgendaData, ManageAgenda, AgendaQuery}`, `AgendaController` (`GET|POST akademik/agenda`, `PATCH|DELETE akademik/agenda/{event}`), halaman `academic/agenda`, menu **Akademik → Agenda akademik**, tombol **Lihat agenda akademik** di Kalender akademik. Libur mingguan hanya diarsir bila lembaga yang ditampilkan memakai satu kalender.
- **AC-11b**: tampil di Dashboard akademik, Kelas saya, dan portal orang tua — **SELESAI (`95d3b43`, uji owner lancar)**. `AgendaQuery::upcoming`; Dashboard: bagian di bawah tabel per lembaga (maks. 5, tautan Lihat agenda, ikut saringan lembaga); Kelas saya: di atas tab, hanya bila ada agenda (lembaga tempat guru memegang kelas, maks. 10, tanpa tautan karena guru belum tentu punya izin lihat siswa); detail anak di portal: bagian **Agenda sekolah** (lembaga tempat anak terdaftar aktif, 30 hari, maks. 10, hanya agenda bertanda, dengan keterangan), disembunyikan bila kosong.

### 24.7 Di luar AC-11

Agenda berulang (mingguan/bulanan), pengingat email/WhatsApp, impor/ekspor iCal/Google Calendar, agenda per kelas atau per guru, lampiran file.

## 25. AC-12 Jadwal gabungan [OWNER, 2026-12-10 — 3 keputusan + usulan disetujui]

Kasus: satu pelajaran diikuti beberapa kelas sekaligus di satu tempat & waktu, oleh satu guru (mis. Aswaja tingkat 9: 9A, 9B, 9C bersama, Senin 07.00–08.30). Sebelum AC-12 hal ini tidak bisa dijadwalkan: baris kedua ditolak sebagai **bentrok guru** (§16 AC-3c); jalan pintas mengosongkan pengampu membuat guru tidak bisa mengisi nilai/presensi kelas lain, dan bila dipaksa honor JP terhitung berkali-kali.

### 25.1 Keputusan owner

| No       | Keputusan                                                                                                                                           |
| -------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-AC-38 | Untuk guru, pertemuan gabungan dihitung **sekali**: presensi mengajar, rekap mengajar, dan honor JP (jam mati & jam hidup).                         |
| OD-AC-39 | Presensi siswa pertemuan gabungan diisi dalam **satu lembar** berisi siswa semua kelas, dikelompokkan per kelas; tersimpan per kelas seperti biasa. |
| OD-AC-40 | Gabungan hanya untuk **kelas di lembaga yang sama** (dan tahun ajaran yang sama). Lintas lembaga tidak didukung.                                    |

### 25.2 Aturan gabungan [ASUMSI]

- **Gabungan** = 2–12 baris jadwal di kelas berbeda yang **digabung**: lembaga & tahun ajaran sama, **mapel sama** (mapel lembaga yang sama, sudah ditambahkan di tiap kelas), **hari & jam sama**, **pengampu sama** (boleh sama-sama belum diisi). Satu kelas hanya punya satu baris dalam satu gabungan.
- Data: kolom `schedule_group_id` (penanda gabungan) di `ac_schedule_entries`; disalin ke catatan presensi mengajar dan sesi presensi siswa saat dicatat, sehingga riwayat tetap walau gabungan diubah.
- **Bentrok**: bentrok kelas tetap diperiksa per kelas; bentrok guru **mengecualikan baris dalam gabungan yang sama**, tetapi tetap diperiksa terhadap jadwal guru yang lain.
- Nilai & rapor **tidak berubah**: tetap per mapel kelas, per kelas.

### 25.3 AC-12a Mengatur jadwal gabungan [ASUMSI]

- Dialog **Tambah/Ubah jadwal** di detail kelas mendapat pilihan **Gabung dengan kelas lain**: daftar kelas aktif di lembaga & tahun ajaran yang sama yang punya mapel itu, beserta pengampunya. Kelas yang pengampunya berbeda tampil tetapi tidak bisa dipilih ("pengampu berbeda").
- Menyimpan membuat/mengubah baris jadwal di **semua kelas sekaligus** (semua atau tidak sama sekali; masalah tiap kelas disebut). Pengelola harus berhak mengelola kelas di lembaga itu (izin `academic.classes.manage` yang sudah ada).
- **Ubah** hari/jam dari kelas mana pun berlaku untuk seluruh gabungan. Daftar kelas gabungan bisa ditambah/dikurangi dari dialog yang sama. Mapel tidak bisa diganti pada baris gabungan (hapus lalu buat baru).
- **Hapus** dari satu kelas hanya mengeluarkan kelas itu; bila tinggal satu kelas, barisnya menjadi jadwal biasa.
- **Ganti pengampu** mapel di salah satu kelas ikut mengganti pengampu mapel itu di kelas lain yang tergabung (diperiksa bentroknya); pesan hasil menyebut kelas yang ikut berubah.
- **Lepas mapel** dari kelas menghapus barisnya di kelas itu saja (aturan "tinggal satu kelas" berlaku).
- Tampilan: jadwal kelas, Kelas saya, dan halaman mengajar menandai baris dengan label **Gabungan: 9B, 9C**.
- Audit: `academic.schedule_entry_added|updated|removed` ditambah isian `gabungan` (daftar kelas).

### 25.4 AC-12b Sisi guru: presensi mengajar, pengganti, rekap & honor [ASUMSI]

- Pertemuan gabungan tampil **satu baris** ("Aswaja — 9A, 9B, 9C") di Presensi mengajar, Perlu pengganti, Kelas saya (jadwal mengajar, Mengajar 7 hari terakhir, Tugas menggantikan).
- Mencatat Mengajar/Digantikan/Kosong, tombol **Sudah mengajar**, serta tunjuk/batalkan pengganti berlaku untuk **semua kelas dalam gabungan sekaligus** (tetap tersimpan satu catatan per kelas, bertanda gabungan).
- Rekap mengajar (AC-6c) dan honor JP (PRD-001 §16.2, jam mati & jam hidup) menghitung pertemuan gabungan **sekali** (OD-AC-38).

### 25.5 AC-12c Presensi siswa gabungan [ASUMSI]

- Lembaga mode **per pertemuan**: pengampu (atau pengganti) membuka **satu lembar** berisi siswa semua kelas gabungan, dikelompokkan per kelas, dengan tombol "Hadir semua" per kelas; simpan membuat/mengubah sesi presensi tiap kelas sekaligus. Rekap presensi per kelas tidak berubah.
- Lembaga mode **harian**: tidak berubah (presensi harian oleh wali kelas).

### 25.6 Tahapan

- **AC-12a**: data, bentrok, dialog jadwal gabungan, pengampu ikut, label — SELESAI (`13a866d`). Honor JP (jam mati & jam hidup) **sudah dihitung sekali** di tahap ini agar tidak ada kelebihan bayar sebelum AC-12b; tampilan sisi guru (satu baris) menyusul di AC-12b.
- **AC-12b**: sisi guru (satu baris, catat sekaligus, rekap & honor dihitung sekali) — SELESAI (`125907c`). Rincian [ASUMSI]: pertemuan gabungan diwakili baris jadwal pertama (urut tingkat & nama kelas); `class_name` berisi semua kelas; catatan tetap satu per kelas bertanda `schedule_group_id`; "Sudah mengajar" ditolak bila salah satu kelas sudah tercatat; mengisi presensi siswa satu kelas mencatat Mengajar otomatis untuk seluruh gabungan; Dashboard akademik ikut menghitung sekali.
- **AC-12c**: lembar presensi siswa gabungan — SELESAI (`ef2b20b`). Rincian [ASUMSI]: berlaku di ketiga pintu presensi per pertemuan (operator dari detail kelas, pengampu dari Kelas saya, pengganti); hanya kelas gabungan yang masih aktif; simpan semua kelas atau tidak sama sekali, galat menyebut kelasnya ("Kelas IX-C: …"); sesi menyimpan `schedule_group_id`; ringkasan per kelas + tombol **Hadir semua** per kelas dan **Semua kelas hadir**.

### 25.7 Di luar AC-12

Gabungan lintas lembaga atau lintas tahun ajaran, dua guru dalam satu pertemuan (_team teaching_), lembar nilai gabungan, ruang/tempat sebagai data tersendiri.

## 26. AC-13 Impor kelas, mata pelajaran, mapel kelas & jadwal [OWNER, 2026-12-11 — disetujui, rincian ASUMSI]

Permintaan owner: kelas dan pelajaran bisa ditambah massal lewat impor; owner memilih keempat impor berikut.

### 26.1 Aturan umum (semua jenis)

- Pola sama dengan impor siswa (AC-1e): halaman `/akademik/impor/{jenis}` → pilih **lembaga** → unduh template `.xlsx` (lembar data + lembar **Petunjuk** berisi arti kolom & daftar rujukan lembaga itu) → unggah `.xlsx`/`.csv` → **pratinjau** → simpan / batal.
- **Satu file = satu lembaga**, dipilih saat unggah (tanpa kolom kode lembaga, sama dengan impor siswa). Kelas, mapel kelas, dan jadwal memakai **tahun ajaran berjalan** lembaga itu; tanpa tahun berjalan unggah ditolak.
- Status baris: **Siap**, **Dilewati** (data sudah ada — tidak diubah), **Salah** (alasan per kolom). Data yang sama muncul dua kali di satu file → baris kedua **Salah** ("sudah ada di baris sebelumnya di file ini"), bukan Dilewati.
- Pemeriksaan = **simulasi** penyimpanan lewat service yang sama dengan tambah satu per satu, lalu dibatalkan; jadi semua aturan (nama/kode unik, bentrok jadwal, dobel di file yang sama) persis sama dengan simpan.
- **Simpan semua atau tidak sama sekali**: hanya bila tidak ada baris Salah dan ada baris Siap. File diperiksa ulang saat simpan.
- Pegawai (wali kelas, pengampu) diisi **nomor induk pegawai atau nama** pegawai aktif lembaga itu (nama ganda → wajib nomor induk). Kontrak HR baru `ActiveEmployees::lookupInOrganization` (id, nama, nomor induk).
- Siapa: pemilik `academic.classes.manage` di lembaga itu (Operator Akademik, Admin Yayasan); lembaga di luar cakupan 404, tanpa izin 403.
- Batas: 1.000 baris, 2 MB. File sementara dihapus otomatis setelah 24 jam (`academic:prune-imports`).
- Audit: aksi tambah yang sudah ada, per baris yang disimpan.

### 26.2 Tahapan & kolom

| Tahap  | Impor                          | Kolom                                                                                   | Tombol di      |
| ------ | ------------------------------ | --------------------------------------------------------------------------------------- | -------------- |
| AC-13a | **Kelas**                      | nama_kelas*, tingkat* (1–12), wali_kelas                                                | Kelas          |
| AC-13a | **Mata pelajaran**             | nama*, kode_singkat, tingkat_min, tingkat_maks, kelompok (harus sudah ada)              | Mata pelajaran |
| AC-13b | **Mapel per kelas + pengampu** | kelas*, mapel* (nama atau kode singkat), pengampu                                       | Kelas          |
| AC-13c | **Jadwal pelajaran**           | kelas*, mapel*, hari*, jam_mulai*, jam_selesai*, gabung_dengan (nama kelas, pisah koma) | Kelas          |

- AC-13a: SELESAI (`55acf72`).
- AC-13b: SELESAI (`f0d2b50`). Kelas dicari menurut nama di tahun ajaran berjalan; mapel menurut nama lalu kode singkat (hanya mapel aktif). Mapel yang sudah ada di kelas **dilewati**, kecuali pengampunya masih kosong dan kolom pengampu diisi → pengampu diisi (baris Siap dengan keterangan) [ASUMSI AC-13b]. Pengampu yang sudah terisi tidak diganti lewat impor (Dilewati, dengan saran ganti di halaman kelas). Pengampu diisi lewat aturan ganti pengampu yang sama (ikut ke kelas gabungan, cek bentrok jadwal). Tombol **Impor mapel kelas** di halaman Kelas.
- AC-13c: SELESAI (`221ce63`). **AC-13 selesai.** Satu baris = satu jam pelajaran di satu kelas; mapel harus sudah ada di kelas itu. Hari: Senin–Ahad ("Minggu", "Jum'at", dan angka 1–7 juga diterima). Jam: `JJ:MM` atau `JJ.MM`, termasuk sel jam Excel. **Jadwal gabungan ditulis sekali** di salah satu kelas, kelas lain di `gabung_dengan` (pisah koma); menulis ulang baris kelas anggota → Salah ("sudah dibuat oleh baris sebelumnya"). Bentrok kelas/guru (termasuk dengan baris lain di file) dan aturan gabungan (mapel & pengampu sama, maks. kelas) dari `ManageSchedule`. Jadwal yang persis sama (kelas, mapel, hari, jam) dilewati; jadwal yang sudah ada tidak diubah atau dihapus. Tombol **Impor jadwal** di halaman Kelas.

## 27. AC-14 Metode jadwal & periode jadwal khusus [OWNER, 2027-01-01 — disetujui, rincian ASUMSI]

Kasus: sebagian lembaga memakai jam pelajaran baku (jam ke-1, ke-2, …), sebagian mengetik jam sendiri; saat Ramadan jam pelajaran dipendekkan atau memakai jadwal khusus.

### 27.1 Keputusan owner

| No       | Keputusan                                                                                                                                                                     |
| -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-AC-41 | Ada pilihan metode jadwal per jenjang/lembaga: **Jam bebas** (bawaan) atau **Slot** [OWNER, 2026-12-29]                                                                       |
| OD-AC-42 | **1 slot = 1 JP**, berapa pun menitnya [OWNER, 2026-12-29]                                                                                                                    |
| OD-AC-43 | Mapel yang terpotong istirahat = **dua pertemuan**, dua baris jadwal [OWNER, 2026-12-29]                                                                                      |
| OD-AC-44 | Saat Ramadan jam pelajaran umumnya **dipendekkan**; sebagian pesantren punya **jadwal khusus** [OWNER, 2026-12-29]                                                            |
| OD-AC-45 | Honor saat periode khusus bisa diatur per jenjang/lembaga: **Tetap** (bawaan, ikut jadwal reguler) atau **Ikut jadwal khusus** [OWNER, 2026-12-29; tempat & bawaannya ASUMSI] |
| OD-AC-46 | Periode jadwal khusus dibangun lebih dulu, baru metode slot [OWNER, 2027-01-01]                                                                                               |

### 27.2 Periode jadwal khusus (AC-14c)

- **Periode** = jadwal kedua milik satu lembaga pada rentang tanggal tertentu, mis. "Ramadan 1448". Selama periode **aktif**, jadwal reguler lembaga itu tidak berlaku; sesudah tanggal selesai jadwal reguler berlaku lagi otomatis. Jadwal reguler tidak pernah diubah.
- Isian: nama, tanggal mulai–selesai di dalam satu tahun ajaran; periode satu lembaga tidak boleh tumpang tindih. Berlaku untuk semua kelas lembaga itu. Dikelola pemilik `academic.classes.manage`.
- Cara mengisi: **Dipendekkan** (salin jadwal reguler lalu ganti jam lewat tabel "jam lama → jam baru" sekali untuk semua kelas; lembaga Slot menurut nomor slot) atau **Jadwal khusus** (dari kosong atau salinan, diisi per kelas; jumlah jam, hari, dan mapel boleh berbeda). Jadwal gabungan disalin sebagai gabungan baru.
- Hari tanpa baris di periode itu = tidak ada pelajaran.
- **Draf → Aktif**: draf boleh bentrok (peringatan) dan tidak dipakai modul mana pun. Mengaktifkan memeriksa semua bentrok, semua atau tidak sama sekali; Admin Yayasan bisa mengaktifkan beberapa lembaga sekaligus. Yang belum mulai bisa dikembalikan ke draf; yang berjalan boleh digeser tanggal selesainya, tidak sebelum hari ini.
- **Bentrok guru** hanya bila jamnya beririsan **dan** ada tanggal ketika kedua jadwal sama-sama berlaku. **Bentrok kelas** hanya di dalam jadwal yang sama (reguler atau periode itu).
- **Honor**: isian baru di `hr.teaching_pay`. Tetap = jam mati dari jadwal reguler, jam hidup memakai JP reguler asal salinan. Ikut jadwal khusus = jam mati dari jadwal yang berlaku di akhir rentang hitung, jam hidup JP pertemuan khusus. Perhitungan bulan yang hanya sebagian Ramadan masih menunggu konfirmasi bagian keuangan.

### 27.3 Metode slot (AC-14a, 14b, 14d)

- Aturan berjenjang `academic.schedule_mode` (`BEBAS` | `SLOT`), pola sama dengan `academic.attendance_mode` (§17); diatur Admin Yayasan. MTs boleh Slot sementara MDA Jam bebas.
- **Paket jam** per lembaga (mis. Reguler, Ramadan) berisi slot bernomor per hari; istirahat = jeda antar-slot. Dikelola pemilik `academic.classes.manage`.
- Isi jadwal: **Dari jam ke** – **Sampai jam ke** = **satu baris** jadwal dengan jam mulai–selesai (bukan satu baris per slot); blok yang melewati istirahat ditolak. Jumlah JP = jumlah slot, disimpan di baris jadwal dan disalin ke catatan mengajar.
- Pindah metode tidak mengubah jadwal lama; yang tidak cocok bertanda "Di luar slot". Tombol **Cocokkan jadwal lama** mengisi JP setelah pratinjau.

### 27.4 Tahapan

- **AC-14c-1a**: data periode, layanan `EffectiveSchedule` ("jadwal yang berlaku pada tanggal X"), semua pembaca jadwal memakainya — SELESAI (`769293f`). Tanpa halaman baru: selama belum ada periode, perilaku aplikasi sama. Rincian: detail kelas dan impor tetap jadwal reguler; Kelas saya dan portal orang tua menampilkan jadwal yang berlaku **hari ini**; jam mati memakai jadwal reguler (bawaan Tetap); presensi pertemuan di tanggal yang jadwalnya tidak berlaku ditolak, kecuali mengoreksi yang sudah tersimpan; catatan mengajar yang jadwalnya tidak berlaku lagi tetap tampil sebagai riwayat.
- **AC-14c-1b**: SELESAI (`f0da2bf`). Menu Akademik → **Jadwal khusus** (`/akademik/jadwal-khusus`, izin `academic.classes.manage`). Rincian [ASUMSI]:
    - Tahun ajaran ditentukan dari tanggalnya. Periode satu lembaga tidak boleh tumpang tindih, termasuk sesama draf.
    - **Salin jadwal reguler**: satu baris "jam lama → jam baru" untuk tiap jam berbeda yang dipakai kelas aktif, berlaku di semua kelas dan hari; **Lewati** = pelajaran ditiadakan. Jam baru yang beririsan di kelas yang sama ditolak. Salin ulang mengganti seluruh isi draf dan mengingat jam sebelumnya (`source_start_time`, `source_end_time` di baris jadwal).
    - Draf menampilkan peringatan bentrok guru. Aktivasi ditolak bila periode kosong, ada bentrok, atau presensi/penunjukan pengganti dari jadwal lama sudah ada di rentangnya.
    - Aktif: tanggal mulai terkunci; tanggal selesai bisa digeser (tidak sebelum hari ini) dan bentroknya diperiksa lagi. Kembali ke draf hanya sebelum mulai.
    - Detail kelas → tab Jadwal memberi tahu bila ada periode yang sedang/akan berlaku. Di lembaga mode per pertemuan, operator membuka presensi dari halaman periode.
    - Tanggal tahun ajaran tidak bisa diubah sampai ada periode yang jatuh di luarnya.
- **AC-14c-1c**: SELESAI (`109761d`). Pilihan **Honor saat jadwal khusus** di Pengaturan gaji → Honor mengajar (PRD-001 §16.2). Jam hidup Tetap memakai durasi reguler asal salinan, yang disalin ke catatan presensi mengajar (`source_start_time`, `source_end_time`); pelajaran yang Dilewati tidak terlaksana, jadi tidak dihitung pada jam hidup.
- **AC-14c-2**: SELESAI (`cf85562`). Detail periode → **Atur jadwal** di tiap kelas (`/akademik/jadwal-khusus/{periode}/kelas/{kelas}`). Rincian [ASUMSI]:
    - Mulai dari kosong atau dari salinan; tambah, ubah, hapus, dan gabungkan kelas dengan form jadwal yang sama dengan detail kelas.
    - Draf: bentrok guru hanya peringatan; bentrok kelas tetap ditolak. Periode aktif: semua bentrok ditolak. Periode selesai hanya dibaca.
    - Jam reguler asal salinan tetap menempel saat hari/jam digeser (honor Tetap), dan dikosongkan bila mapelnya diganti. Jadwal yang dibuat baru memakai durasinya sendiri.
    - Kelas tanpa jadwal disebut saat mengaktifkan, tetapi tidak menghalangi.
- **AC-14a**: SELESAI (`f47faaa`). Rincian [ASUMSI]:
    - Pengaturan akademik → tab **Metode jadwal** (Admin Yayasan): Jam bebas / Slot jam pelajaran per jenjang atau lembaga, bisa dikunci.
    - Menu Akademik → **Jam pelajaran** (`/akademik/jam-pelajaran`, izin `academic.classes.manage`): paket jam per lembaga. Paket pertama menjadi paket reguler; selalu tepat satu yang reguler. Paket baru bisa menyalin paket lain.
    - Slot disimpan per hari (maks. 20), nomornya mengikuti urutan jam, dan isian yang sama bisa disimpan ke beberapa hari. Slot beririsan ditolak; jeda antar-slot dibaca sebagai istirahat.
    - Paket boleh disiapkan sebelum metode Slot dipilih. Form jadwal baru memakai slot di AC-14b.
- **AC-14b-1** (isi lewat slot, JP & honor): SELESAI (`13e004a`). Rincian [ASUMSI]:
    - Lembaga bermetode Slot: form jadwal (detail kelas dan jadwal khusus) meminta hari, **Dari jam ke**, **Sampai jam ke**. Pilihan terakhir berhenti di istirahat; server menolak blok yang melewatinya. Setiap jeda antar-slot dianggap istirahat. Hari tanpa slot menampilkan tautan ke Jam pelajaran.
    - JP disimpan di baris jadwal (`jp_count`) dan disalin ke catatan presensi mengajar saat dicatat. Honor memakai JP tersimpan; tanpa JP tetap dihitung dari durasi (PRD-001 §16.2).
    - Daftar jadwal menampilkan "Jam ke-1–2 · 2 JP", atau **Di luar slot** bila jamnya bukan tepat satu blok slot. Mengubah paket jam tidak mengubah jadwal maupun JP yang sudah tersimpan.
    - Jadwal khusus: **Paket jam pelajaran periode ini** dipilih di detail periode (kosong = paket reguler); paket yang dipakai periode tidak bisa dihapus. Salin jadwal reguler memberi JP bila jam barunya tepat satu blok slot, dan mengingat JP reguler asalnya untuk honor Tetap.
    - Lembaga kembali ke Jam bebas: JP tersimpan bertahan sampai jam jadwal itu diubah. Impor di lembaga Slot memakai nomor jam (AC-14d).
    - Jadwal "Di luar slot" boleh diganti mapelnya tanpa mengubah jam; mengubah hari atau jam wajib memakai slot.
- **AC-14b-2** (cocokkan jadwal lama, salin menurut nomor jam): SELESAI (`6897f3a`). Rincian [ASUMSI]:
    - Menu Jam pelajaran → **Cocokkan jadwal** (lembaga Slot, izin `academic.classes.manage`): jadwal yang jamnya tepat satu blok slot diisi JP-nya; hari dan jam tidak berubah. Pratinjau menampilkan JP per minggu tiap guru sebelum/sesudah (sebelum = JP tersimpan, atau durasi ÷ menit per JP). Nominal honor tidak ditampilkan.
    - Cakupan: kelas aktif di tahun ajaran yang belum berakhir, jadwal reguler dan periode khusus yang belum selesai. Jadwal yang JP-nya berbeda karena paket jam diubah ikut ditawarkan. Di luar slot dibiarkan dan disebut per kelas. Catatan presensi mengajar lama tidak berubah.
    - Ditolak bila jadwal, jam pelajaran, atau menit per JP berubah sejak pratinjau dibuka.
    - Jadwal khusus di lembaga Slot: **Salin jadwal reguler** menurut nomor jam (jam ke-1 reguler → jam ke-1 paket periode, hari yang sama), menggantikan tabel jam lama → jam baru. Yang tidak bisa disalin (di luar slot, nomor tidak ada, terpotong istirahat) didaftar; operator memperbaiki atau sengaja melewatinya.
- **AC-14d** (impor jadwal dengan nomor jam): SELESAI (`ba54bf3`). **AC-14 selesai.** Rincian [ASUMSI]:
    - Di lembaga Slot, kolom `jam_mulai` & `jam_selesai` diganti `jam_ke_mulai` & `jam_ke_selesai` (keduanya wajib). Lembaga Jam bebas tidak berubah (§26). Daftar kolom di halaman mengikuti lembaga yang dipilih.
    - Lembar Petunjuk template memuat jam pelajaran paket reguler per hari. Impor tetap hanya untuk jadwal reguler.
    - Pratinjau menampilkan jam dan JP tiap baris. Blok melewati istirahat, nomor yang tidak ada, dan hari tanpa slot ditandai Salah. Jadwal yang sama persis dilewati, termasuk yang belum punya JP (pakai Cocokkan jadwal).

### 27.5 Di luar AC-14

Penyusunan jadwal otomatis, ruang kelas, dua guru dalam satu pertemuan, periode khusus untuk sebagian kelas, riwayat perubahan jadwal reguler dengan tanggal berlaku.

## 28. AC-15 Penyusun jadwal & rekap jam [OWNER, 2027-01-02 — disetujui, rincian ASUMSI]

Kasus: menyusun jadwal dari daftar sulit karena jam kosong tidak terlihat; jam mengajar tiap guru belum bisa direkap dari jadwal.

### 28.1 Keputusan owner

| No       | Keputusan                                                                                                                                |
| -------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| OD-AC-47 | Ada menu **Jadwal pelajaran** berbentuk tabel, per kelas dan per guru, ditambah **rekap jam** [OWNER, 2027-01-02]                        |
| OD-AC-48 | Tab Jadwal di detail kelas memakai tabel yang sama [OWNER, 2027-01-02]                                                                   |
| OD-AC-49 | Jenis mengajar Asistensi/Tambahan **tidak dibuat**: penggantian sudah diatur lewat guru pengganti & guru piket (§20) [OWNER, 2027-01-02] |

### 28.2 Per kelas (AC-15a)

- Menu Akademik → **Jadwal pelajaran**: pilih lembaga, tahun ajaran, jadwal (Reguler atau periode jadwal khusus), dan kelas. `?kelas=` cukup untuk membuka kelas tertentu.
- Lembaga **Slot**: tabel jam ke- × hari. Blok beberapa jam menyatu, jam ditulis di tiap sel karena bisa berbeda per hari, istirahat ditandai, hari tanpa jam pelajaran tidak tampil. Jadwal **Di luar slot** didaftar di bawah tabel; jam yang dipakainya ditandai terpakai.
- Lembaga **Jam bebas**: kartu per hari dengan tombol Tambah di tiap hari.
- Menekan jam kosong membuka form tambah dengan hari & jam terisi. Semua aturan (bentrok, istirahat, gabungan) tetap di `ManageSchedule`.
- Ruang sempit (HP): satu hari sekali lihat.
- Melihat: `academic.students.view`. Mengubah: `academic.classes.manage`. Periode draf hanya terlihat pengelola; periode selesai dan tahun ajaran lewat hanya dibaca.
- Tabel yang sama dipakai di detail kelas dan jadwal khusus per kelas.

### 28.3 Per guru (AC-15b)

- Tab **Per guru**: pilih guru (yang mengampu minimal satu mapel di kelas aktif lembaga itu) → jadwalnya di lembaga itu, di tabel yang sama dengan per kelas. Jadwal gabungan tampil satu baris.
- Jamnya di lembaga lain ditandai **Sibuk** dan tidak bisa diubah dari sini. Hanya jam dan nama lembaga yang tampil, tanpa kelas atau mapelnya. Perhitungannya sama dengan bentrok guru (§27.2): hanya bila ada tanggal ketika kedua jadwal sama-sama berlaku.
- Tambah hanya untuk kelas & mapel yang sudah ia ampu di lembaga itu. Saat mengubah, kelasnya tidak bisa diganti. Kelas yang sudah terisi guru lain di jam itu ditolak saat disimpan.

### 28.4 Rekap jam & cetak (AC-15c)

- Per guru per minggu: mapel, kelas, hari, pertemuan, JP; rincian per kelas & mapel; JP di lembaga lain; unduh .xlsx. Gabungan dihitung sekali; tanpa nominal honor.
- JP = JP tersimpan (Slot) atau durasi ÷ menit per JP (Jam bebas), sama dengan honor (PRD-001 §16.2).
- Rekap ini dari **jadwal**; rekap Presensi mengajar (§20) tetap menghitung pertemuan terlaksana.
- Tab **Rekap jam**. Jadwal gabungan: satu pertemuan, tetapi semua kelasnya dihitung di kolom Kelas. Pengampu yang belum punya jadwal tampil dengan angka 0. Jadwal yang mapelnya belum punya pengampu dijumlah di baris terakhir "Belum ada pengampu" [ASUMSI].
- **JP di lembaga lain** hanya berupa angka, memakai menit per JP lembaga masing-masing. Rekap reguler membandingkan dengan jadwal reguler lembaga lain; rekap periode khusus memakai jadwal yang berlaku di lembaga lain pada pertengahan periode itu [ASUMSI].
- .xlsx berisi dua lembar: Rekap dan Rincian.
- Cetak jadwal per kelas dan per guru lewat tombol **Cetak** di tab masing-masing: A4 mendatar, tabel yang sama dengan layar; jam bebas = satu baris per rentang jam. Cetakan guru memuat jamnya di lembaga lain. Jadwal draf ditandai DRAF.
- Hak akses sama dengan tab lain: `academic.students.view`; periode draf hanya untuk pengelola.

### 28.5 Tahapan

- **AC-15a**: SELESAI (`fc7876c`). Tanpa migrasi.
- **AC-15b**: SELESAI (`ff0c647`). Tanpa migrasi.
- **AC-15c**: SELESAI (`b50572b`). Tanpa migrasi. **AC-15 selesai.**

### 28.6 Di luar AC-15

Hapus seluruh jadwal satu kelas/guru sekaligus, jadwal per semester (satu jadwal reguler per tahun ajaran), seret-lepas, penyusunan otomatis, target JP per mapel atau per guru.

## 29. AC-16 Kelengkapan data santri dan orang tua/wali [OWNER, 2027-01-02 — disetujui, rincian ASUMSI]

Data cukup lengkap untuk pelaporan pemerintah, pendaftaran (PRD-020), dan keadaan darurat, tanpa membuka data sensitif ke semua orang. Memperbarui OD-AC-02 dan OD-AC-05.

### 29.1 Isian santri

| Isian                                                           | Aturan                                                                          | Disimpan di      |
| --------------------------------------------------------------- | ------------------------------------------------------------------------------- | ---------------- |
| Agama                                                           | Pilihan, sama dengan formulir F-PD Dapodik                                      | `persons`        |
| RT, RW, desa/kelurahan, kecamatan, kab/kota, provinsi, kode pos | RT/RW maks. 3 angka, kode pos 5 angka. Kolom alamat lama menjadi jalan/dusun    | `persons`        |
| No. KK                                                          | 16 angka, terenkripsi, boleh sama sekeluarga, tidak boleh sama dengan NIK siswa | `ac_students`    |
| Nomor akta lahir, nomor KIP                                     | Terenkripsi                                                                     | `ac_students`    |
| Anak ke-, jumlah saudara kandung                                | 1–30 dan 0–30                                                                   | `ac_students`    |
| Tempat tinggal                                                  | Pilihan F-PD. Siswa yang tercatat tinggal di asrama otomatis **Asrama**         | `ac_students`    |
| Ukuran seragam                                                  | XS–XXXL                                                                         | `ac_students`    |
| Sekolah asal, NPSN, nomor ijazah                                | Per pendaftaran; NPSN 8 angka                                                   | `ac_enrollments` |

- **Tidak disimpan** [OWNER, 2027-01-02]: tinggi, berat, lingkar kepala, jarak, waktu tempuh, transportasi, hobi, cita-cita. EduCore tidak memakainya; operator mengisinya langsung di Dapodik.
- Semua opsional. Form **Tambah siswa** tidak berubah; isian ini dilengkapi di detail siswa lewat **Ubah data pelengkap**, dan sekolah asal lewat **Ubah pendaftaran**.
- **Data belum lengkap**: detail siswa menyebut isian yang kosong. NISN dan sekolah asal dihitung hanya untuk siswa lembaga formal. RT/RW, kode pos, akta, KIP, ijazah, dan seragam tidak dihitung. Tidak ada proses yang terhenti.

### 29.2 Orang tua/wali (AC-16a-2) dan kesehatan (AC-16a-3)

**Master data → Orang tua/wali** [OWNER, 2027-01-02 — diminta; rincian ASUMSI]

- Daftar orang tua/wali dari siswa yang terlihat: cari nama, HP, atau nama anak; saringan lembaga anak dan **Data belum lengkap**. Anak di lembaga yang tidak terlihat hanya dihitung, tanpa nama.
- **Tambah** dari menu ini, dengan **minimal satu siswa**; kakak-adik bisa dipilih sekaligus (maks. 10). Sebabnya: di EduCore orang tua/wali = orang yang tertaut ke siswa, dan HP unik (OD-AC-19), pencarian, serta hak lihat operator bergantung pada tautan itu.
- Orang yang sudah tercatat (NIK sama, atau nama + HP sama) hanya ditautkan; data lamanya tidak ditimpa.
- **Detail**: ubah data, dan **Tautkan siswa** untuk adiknya yang baru masuk. Ganti kontak utama, lepas tautan, akun, dan WhatsApp tetap di halaman siswa.
- Cara lama (form Tambah siswa, detail siswa, impor) tetap berlaku.

| Isian (`ac_guardian_details`, satu baris per orang) | Pilihan                                                                              |
| --------------------------------------------------- | ------------------------------------------------------------------------------------ |
| Keadaan                                             | Masih hidup, Sudah meninggal, Tidak diketahui (mengikuti formulir PSB, PRD-020 §7.1) |
| Pendidikan terakhir                                 | 11 pilihan F-PD                                                                      |
| Pekerjaan                                           | 12 pilihan F-PD + Lainnya                                                            |
| Penghasilan per bulan                               | 7 rentang F-PD                                                                       |

- Tempat dan tanggal lahir memakai kolom `persons`. Orang yang juga pegawai/siswa: data dirinya diubah dari menu masing-masing, isian tabel di atas tetap bisa diisi di sini.
- Yang **meninggal atau tidak diketahui** tidak bisa menjadi kontak utama dan tidak bisa dibuatkan akun. Bila ia kontak utama dan siswanya punya orang tua/wali lain, penggantinya dipilih dulu; bila tidak ada, siswanya tanpa kontak utama. Akun yang sudah aktif tidak dimatikan otomatis, hanya diberi tanda.
- Data belum lengkap: NIK, tempat & tanggal lahir, keadaan, pendidikan, pekerjaan, penghasilan (bagi yang berhak). Untuk yang meninggal/tidak diketahui tidak ada yang dihitung kurang.

**Kesehatan** (`ac_student_health`, AC-16a-3): golongan darah, alergi (≤ 300), riwayat penyakit (≤ 500), kebutuhan khusus (daftar F-PD, boleh lebih dari satu). Alergi dan riwayat penyakit disimpan terenkripsi. Kebutuhan khusus kosong = belum diisi; "Tidak ada" tidak bisa digabung dengan pilihan lain.

**Tambahan dari formulir PSB** [OWNER, 2027-01-02], AC-16a-3:

| Isian                          | Aturan                                                                                                                                                             |
| ------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Alamat sekolah asal            | ≤ 300 karakter, di pendaftaran (`ac_enrollments`)                                                                                                                  |
| Keterangan hubungan            | ≤ 50 karakter, mis. Paman; hanya untuk Wali dan Lainnya, per siswa. Diisi di detail siswa dan Master data orang tua/wali; form Tambah siswa tidak berubah [ASUMSI] |
| Email siswa dan orang tua/wali | `persons.contact_email`, opsional, boleh sama. **Hanya kontak**: bukan email akun login dan tidak dipakai mengirim pemberitahuan [ASUMSI]                          |

### 29.3 Hak akses

| Data                                                                                   | Lihat                                                                                                   | Ubah                              |
| -------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------- | --------------------------------- |
| Data pelengkap, sekolah asal, pendidikan & pekerjaan orang tua                         | `academic.students.view_personal`; nomor dokumen tersamar                                               | Aturan data diri (OD-AC-09)       |
| Kesehatan (semua isian)                                                                | `academic.students.view_health` (baru): Operator Akademik, Admin Yayasan                                | Sama, ditambah hak ubah data diri |
| **Alergi & riwayat penyakit** santri yang sedang tinggal di asrama [OWNER, 2027-01-02] | Pengurus Asrama (`dormitory.residents.view_health`, baru) di halaman penghuni; wali kamar di Kamar saya | —                                 |
| Penghasilan                                                                            | `academic.students.view_economic` (baru): Operator Akademik, Admin Yayasan                              | Sama                              |

Audit mencatat nama isian saja. Golongan darah dan kebutuhan khusus tidak dikirim ke halaman asrama. Kepala Asrama belum diberi izin, karena keputusan owner hanya menyebut pengurus dan wali kamar. Begitu santri keluar dari asrama, catatannya tidak terlihat lagi di sana.

### 29.4 Tahapan

- **AC-16a-1** data pelengkap santri & sekolah asal: SELESAI (`01a3d9f`).
- **AC-16a-2** master data orang tua/wali: SELESAI (`102b3f7`).
- **AC-16a-3** kesehatan santri & tambahan formulir PSB: DIBANGUN, menunggu uji owner. Dua migrasi, dua izin baru.
- **AC-16b** impor pelengkap (NIS/NISN + kolom yang ingin diisi; kolom kosong tidak menghapus; nilai berbeda = Peringatan) dan kolom baru di impor siswa.

## 30. AC-9 Persiapan data Dapodik/EMIS [OWNER, 2027-01-02 — disetujui, rincian ASUMSI]

Operator tetap bekerja di Dapodik/EMIS. EduCore membantu menemukan data yang kosong, janggal, atau berbeda. Dikerjakan sesudah AC-16.

| Tahap     | Isi                                                                                                                                                                                                           |
| --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **AC-9a** | **Kelengkapan data siswa** per lembaga: isian kosong atau janggal (mis. NIK tidak cocok dengan tanggal lahir), unduh .xlsx. Pola Rekap PTK (PRD-001 §21.2). Menambah **NSM** di data resmi lembaga            |
| **AC-9b** | **Cocokkan dengan Dapodik/EMIS**: unggah daftar siswa dari sana. Tampil siswa yang hanya ada di satu sisi dan yang NIK, NISN, nama, tanggal lahir, atau kelasnya berbeda. Tidak ada data yang diubah otomatis |
| **AC-9c** | Isi template EMIS GTK, bila dipakai                                                                                                                                                                           |

- AC-9b memakai daftar kolom §30.1. Sebelum AC-9b dibangun perlu **satu file asli** per sistem (baris siswanya dihapus), karena letak baris judul dan ejaan kolom harus persis. AC-9c menunggu contoh template. EMIS pesantren/MDA juga menunggu contoh.
- Data pribadi di unduhan hanya terisi bagi yang berhak melihatnya; unduhan dicatat di audit. File unggahan dan unduhan tidak disimpan di server.

### 30.1 Kolom Dapodik & EMIS [daftar dari owner, 2027-01-02; belum dicocokkan dengan file asli]

| Kelompok          | Sudah ada di EduCore                                                                         | Tidak disimpan                                                                               |
| ----------------- | -------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| Identitas         | Nama, NIS/NIPD, NISN, NIK, L/P, tempat & tanggal lahir, agama, anak ke-, jumlah saudara      | Hobi, cita-cita                                                                              |
| Alamat            | Jalan/dusun, RT, RW, desa/kelurahan, kecamatan, kab/kota, provinsi, kode pos, tempat tinggal | Lintang, bujur, jarak, waktu tempuh, transportasi                                            |
| Dokumen & bantuan | No. KK, akta lahir, nomor KIP, nomor ijazah, kebutuhan khusus                                | SKHUN, nomor UN, KPS, KKS, PKH, nama di KIP, layak PIP, yang membiayai, nama kepala keluarga |
| Akademik          | Lembaga, tingkat, rombel, status, tanggal masuk, sekolah asal, NPSN                          | —                                                                                            |
| Ayah, ibu, wali   | Nama, NIK, tempat & tanggal lahir, keadaan, pendidikan, pekerjaan, penghasilan, HP           | —                                                                                            |
| Fisik & kontak    | HP siswa, email                                                                              | Berat, tinggi, lingkar kepala, telepon rumah                                                 |

**Pencocokan AC-9b** memakai NISN, lalu NIK, lalu nama + tanggal lahir. Yang dibandingkan hanya kolom tengah; kolom kanan diabaikan.
