# PRD-009 — Presensi Kartu Siswa & Santri (Kelas dan Asrama)

- **Versi:** 0.6 (2026-12-01: KR-3 SELESAI `cac798b` — PRD-009 selesai)
- **Versi sebelumnya:** 0.5 (OD-KR-8 s.d. OD-KR-10; KR-3 dibangun), 0.4 (KR-2 SELESAI `387e9be`), 0.3 (OD-KR-5 s.d. OD-KR-7; KR-2 dibangun), 0.2 (KR-1 SELESAI `1122000`), 0.1 (keputusan owner OD-KR-1 s.d. OD-KR-4; KR-1 dibangun)
- **Status:** **DISETUJUI (2026-12-01)**; KR-1 SELESAI (`1122000`, uji owner lancar); KR-2 SELESAI (`387e9be`, uji owner lancar); KR-3 SELESAI (`cac798b`, uji owner lancar)
- **Bergantung pada:** PRD-000 (pohon lembaga, akses, audit), PRD-001 §22 (HR-11 kartu & kios pegawai), PRD-002 §17 (AC-4 presensi siswa harian/per pertemuan), PRD-008 §22 (DM-7 absen asrama), ADR-001

Label: **[OWNER]** = keputusan owner · **[ASUMSI]** = usulan rincian, perlu konfirmasi bila berbeda dengan kebutuhan.

---

## 1. Latar belakang

Permintaan owner (2026-12-01): presensi siswa/santri dengan kartu, **memakai kios yang sama dengan HR-11**, untuk absen **kelas** atau **asrama**.

HR-11 menyimpan kartu dan kios di modul HR. Modul Academic dan Dormitory tidak boleh bergantung pada HR (ADR-001, arch test), jadi kartu dan kios **dipindah ke Core** dan dipakai bersama. Pemilik kartu adalah **keanggotaan** (membership): pegawai, siswa, dan santri sama-sama punya keanggotaan di yayasan.

## 2. Keputusan owner

| ID      | Topik                                  | Keputusan                                                                                                                                                |
| ------- | -------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-KR-1 | Siswa/santri yang tidak menempel kartu | Di form wali, bawaannya **Alpa / Tidak ada**. Tap kartu hanya mengisi **Hadir**; wali kelas/wali kamar melengkapi sisanya (Izin, Sakit, koreksi) [OWNER] |
| OD-KR-2 | Mode presensi kelas                    | Kartu hanya untuk lembaga dengan mode **HARIAN** (PRD-002 §17). Di lembaga **PER_PERTEMUAN**, kios menolak tap siswa [OWNER]                             |
| OD-KR-3 | Absen asrama                           | **Jam buka per jenis absen** (mis. Subuh 04.00–05.30). Tap di luar semua jam buka ditolak [OWNER]                                                        |
| OD-KR-4 | Tahapan                                | **KR-1** kartu & kios pindah ke Core + pendaftaran kartu siswa/santri + mode kios → **KR-2** tap kelas harian → **KR-3** tap asrama [OWNER]              |

**Jenis kartu** [OWNER]: kartu pelajar/santri NFC 13,56 MHz atau e-KTP (santri dewasa), **maks. 2 kartu aktif** per orang. Privasi sama dengan HR-11 (PRD-001 §22): nomor chip tidak disimpan mentah, hanya sidik digital HMAC + 4 karakter terakhir, tidak masuk audit, log, maupun sesi.

## 3. KR-1 Kartu & kios bersama, kartu siswa/santri — SELESAI (commit `1122000`)

### 3.1 Pindah ke Core

- Tabel baru **`attendance_cards`** (pemilik `membership_id`, jenis `EKTP`/`LAINNYA`, `fingerprint`, `hint`, status `AKTIF`/`DICABUT` + petugas & waktu) dan **`attendance_kiosks`** (lembaga, **mode `SEKOLAH`/`ASRAMA`**, `dormitory_id` wajib untuk ASRAMA dan kosong untuk SEKOLAH, nama, hash kode aktivasi, hash token, status). Migrasi Core `2026_12_02_000015`.
- Migrasi HR `2026_12_02_100027` **memindahkan data HR-11** (kartu pegawai → keanggotaan pegawai; kios → mode SEKOLAH) dengan id dan hash yang sama, lalu menghapus `hr_attendance_cards` dan `hr_attendance_kiosks`. **Tidak bisa dibatalkan** (cadangkan database dulu). Kartu dan kios yang sudah dipakai tetap jalan tanpa didaftarkan ulang (sidik digital, cookie `educore_kiosk`, dan alamat `/kios-presensi` tidak berubah).
- Satu kartu aktif hanya milik **satu orang** per yayasan, baik pegawai maupun siswa ("Kartu ini sudah terdaftar atas nama …").
- Kios tap: kartu dikenali → **penangan tap** per modul dicoba berurutan (registri `KioskTapHandlers` di Core). HR mendaftarkan penangan pegawai (kios SEKOLAH, pegawai berpenempatan di lembaga kios atau di bawahnya; aturan HR-11 tidak berubah). Bila tidak ada yang menerima: "Kartu ini tidak bisa dipakai absen di kios {lembaga}. Absen di kios lembaga Anda atau hubungi petugas presensi."
- Audit pindah ke Core: `attendance_card.registered|revoked` (subjek keanggotaan; jenis & 4 karakter terakhir saja) dan `kiosk.created|code_issued|activated|revoked`.
- Halaman pengelola kios pegawai (`/pegawai/presensi/kios`) tetap di HR dan membuat kios mode SEKOLAH. Pembuatan kios ASRAMA menyusul di KR-3.

### 3.2 Kartu siswa/santri

- **Siapa yang boleh mendaftarkan/mencabut** [ASUMSI]: pengelola data siswa (yang boleh mengubah data diri, AC-1c-b1), **pengelola kelas** (`academic.classes.manage`) di lembaga kelas tempat siswa sedang tercatat, dan **wali kelas** dari kelas itu. Siswa yang tidak terlihat → 404; terlihat tapi tidak berhak → 403. Tanpa izin baru.
- Hanya siswa yang punya **pendaftaran berjalan**.
- **Tempat**:
    - Detail kelas → tombol **Kartu siswa** (`/kelas/{kelas}/kartu`, pengelola kelas). **Sejak UX-12 (PRD-000 §18):** dibuka dari Master data → **Kartu RFID siswa** (pilih kelas); tombol di detail kelas dihapus.
    - Kelas saya → tombol **Kartu siswa** (`/kelas-saya/{kelas}/kartu`, wali kelas).
    - Halaman ini memuat anggota kelas saat ini, jumlah sudah/belum punya kartu, saringan "Hanya yang belum punya kartu", serta tombol daftarkan & cabut per siswa. Cocok untuk mendaftarkan satu kelas berurutan.
    - Detail siswa → tab **Kelas** → bagian **Kartu presensi**.
- Pop-up **Daftarkan kartu** sama dengan HR-11 (komponen bersama `components/attendance-cards.tsx`): pilih jenis (bawaan kartu pelajar/santri), tempel kartu, terkirim otomatis.
- Pada KR-1 siswa yang menempel kartu di kios **ditolak** dengan pesan umum di atas; pencatatan hadir dibuka di KR-2.
- **Uji**: `tests/Feature/Academic/Student/StudentAttendanceCardTest.php` (awalan `ksc`); test HR-11 disesuaikan ke tabel Core.

## 4. KR-2 Tap kelas harian — SELESAI (commit `387e9be`)

Keputusan tambahan [OWNER, 2026-12-01]:

| ID      | Topik                               | Keputusan                                                                                                                    |
| ------- | ----------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| OD-KR-5 | Tap sesudah wali kelas menyimpan    | Tap selalu mengubah **Alpa → Hadir** hari itu (jam tap tercatat). **Sakit/Izin** dari wali kelas tidak pernah ditimpa        |
| OD-KR-6 | Siswa terdaftar di beberapa lembaga | Hanya kelas di **lembaga kios** (dan lembaga di bawahnya). Lembaga yang jamnya berbeda (mis. MDA sore) memasang kios sendiri |
| OD-KR-7 | Tap di hari libur                   | **Ditolak** di kios ("Hari ini libur sekolah …"); tidak ada presensi yang dibuat                                             |

**Aturan tap** (kios mode SEKOLAH):

- Penangan siswa dicoba **sesudah** penangan pegawai: orang yang juga pegawai di lembaga kios diproses sebagai pegawai.
- Siswa = punya pendaftaran berjalan di lembaga kios atau di bawahnya; selain itu pesan umum kios (KR-1).
- Kelas = keanggotaan kelas berjalan pada hari itu, kelas aktif, tahun ajaran memuat hari ini. Tidak ada → "Anda belum tercatat di kelas mana pun tahun ajaran ini. Hubungi wali kelas."
- Ditolak bila lembaga kelas memakai presensi **per pertemuan** (OD-KR-2) atau hari itu **libur** kalender akademik (libur mingguan/tanggal merah, OD-KR-7).
- **Tap pertama hari itu** di sebuah kelas membuat sesi presensi harian **dari kios** (pencatat kosong): siswa yang tap **Hadir**, siswa lain di kelas pada tanggal itu **Alpa** (OD-KR-1).
- Tap berikutnya: Alpa → Hadir (OD-KR-5); siswa yang belum punya catatan (mis. baru masuk kelas) → Hadir; sudah Hadir → "Sudah tercatat hadir … pukul 06.52"; Sakit/Izin → "Hari ini sudah dicatat wali kelas … Lapor ke wali kelas bila keliru." Tap ulang tidak pernah mengubah apa pun selain Alpa.
- Jam & perangkat tap pertama disimpan di catatan (`tapped_at`, `tapped_kiosk_id`) dan **tetap ada** saat wali kelas menyimpan ulang lembar presensi.
- Layar kios: **MASUK 06.52** + nama + "Hadir di kelas X-A." (tanpa terlambat/pulang).

**Lembar presensi wali kelas/operator**:

- Sesi dari kios: keterangan "Dari tap kartu di kios (n siswa tap). Belum diperiksa wali kelas." + kotak penjelasan (yang belum tap = Alpa). Siswa tanpa catatan ditampilkan Alpa.
- Setiap siswa yang tap menampilkan **Tap kartu 06.52**.
- Wali kelas memeriksa (ubah Sakit/Izin) lalu **Simpan** seperti biasa; sesudahnya sesi tercatat atas nama wali kelas.
- Bila hari itu tidak ada satu pun tap (mis. kios mati), lembar tetap seperti sebelumnya (bawaan Hadir).
- Rekap presensi tidak berubah; sesi dari kios dihitung sebagai hari yang sudah diisi.

**Teknis**: migrasi Academic `2026_12_02_200018` (kolom `tapped_at`, `tapped_kiosk_id` di `ac_attendance_records`); `Application/Attendance/StudentKioskTap` (didaftarkan di `AcademicServiceProvider` ke registri Core `KioskTapHandlers` dengan kunci `academic.student`), `ManageAttendance::kioskTap` (kunci baris kelas, sama dengan simpan wali kelas). Tap tidak dicatat satu per satu di audit [ASUMSI]: datanya sudah tersimpan di catatan presensi (jam + perangkat). Tanpa izin baru.

**Uji**: `tests/Feature/Academic/Attendance/StudentKioskTapTest.php` (awalan `kst`, 3 test).

## 5. KR-3 Tap asrama — SELESAI (commit `cac798b`)

Keputusan tambahan [OWNER, 2026-12-01]:

| ID       | Topik                   | Keputusan                                                                                                                                                     |
| -------- | ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-KR-8  | Jam buka bertumpuk      | **Tidak boleh**: jam buka jenis absen aktif di satu asrama tidak boleh bertumpuk (menit batas yang sama juga dianggap bertumpuk); tidak melewati tengah malam |
| OD-KR-9  | Yang diabsen lewat kios | **Santri dan pengawas** (sama dengan DM-7); pengawas memakai kartu pegawainya                                                                                 |
| OD-KR-10 | Tempat & pengelola kios | **Detail asrama → tab Pengaturan → Kios presensi**, oleh pemilik `dormitory.facilities.manage` (Pengurus Asrama, Admin Yayasan)                               |

**Jam buka per jenis absen** (OD-KR-3): pop-up Tambah/Ubah jenis absen mendapat **Jam buka kios — mulai / selesai** (opsional, JJ:MM; keduanya kosong = hanya absen manual). Daftar jenis absen menampilkan "Kios 04.00–05.30" atau "Tanpa jam kios". Mengaktifkan kembali jenis yang jamnya bertumpuk ditolak. Audit perubahan jenis absen mencatat jam buka.

**Kios asrama**: mode ASRAMA, satu asrama per perangkat, alamat & cara aktivasi sama dengan kios sekolah (`/kios-presensi`). Tambah perangkat → kode aktivasi sekali tampil; **Kode baru** dan **Cabut** seperti HR-11b. Halaman Kios presensi pegawai tidak menampilkan dan tidak bisa mengubah kios asrama.

**Aturan tap**:

- Hanya orang dengan penempatan **Aktif** di asrama kios (santri atau pengawas); selain itu "Anda tidak tercatat sebagai penghuni yang diabsen di kios ini (…)". Kios asrama tidak mencatat presensi kerja pegawai.
- Jenis absen = jenis aktif yang jam bukanya memuat jam sekarang (mulai ≤ sekarang ≤ selesai). Di luar semua jam buka → "Di luar jam absen. Absen berikutnya: Malam 20.00–21.00." (atau "besok: Subuh …"). Belum ada jam buka sama sekali → "Belum ada jam absen untuk kios di asrama ini. Hubungi pengurus asrama."
- Tap pertama di sebuah kamar untuk jenis itu hari itu membuat sesi **dari kios**: yang tap **Hadir**, penghuni lain kamar itu **Tidak ada** (OD-KR-1). Tap berikutnya: Tidak ada → Hadir (juga sesudah wali kamar/pengurus menyimpan); sudah Hadir → "Sudah tercatat hadir absen Subuh pukul 04.42."; Izin/Sakit → "Untuk absen Subuh Anda sudah dicatat izin oleh wali kamar/pengurus."
- Jam & perangkat tap pertama disimpan dan tetap ada saat lembar absen disimpan ulang. Layar kios: **MASUK 04.42** + nama + "Hadir absen Subuh · kamar A-101."

**Lembar absen & Absen asrama**: sesi dari kios bertanda "Dari tap kartu di kios (n penghuni tap). Belum diperiksa wali kamar." + kotak penjelasan; tiap penghuni yang tap menampilkan "Tap kartu 04.42"; daftar kamar di Absen asrama menulis "Dari tap kartu di kios, belum diperiksa". Batas tanggal wali kamar (7 hari) tidak berubah.

**Teknis**: migrasi `2026_12_02_400007` (`dm_attendance_kinds.open_from/open_until` + CHECK, `dm_attendance_records.tapped_at/tapped_kiosk_id`); `DormitoryKioskTap` (registri Core, kunci `dormitory.resident`), `ManageDormitoryAttendance::kioskTap` (kunci baris kamar), `ManageAttendanceKinds` (jam buka, cek bertumpuk), `DormitoryKioskController` (`POST asrama/{asrama}/kios`, `asrama/kios/{kios}/kode-baru|cabut`); Core `AttendanceKiosks::forDormitory|describe`; komponen bersama `components/attendance-kiosks.tsx` (dipakai juga halaman kios pegawai). Tap tidak diaudit satu per satu [ASUMSI, sama dengan KR-2]. Tanpa izin baru.

**Uji**: `tests/Feature/Dormitory/DormitoryKioskTest.php` (awalan `dmk`, 3 test).

## 6. Catatan perangkat

Sama dengan PRD-001 §22: pembaca USB **13,56 MHz** mode keyboard, jenis & pengaturan sama di semua kios dan PC pendaftaran. Kartu pelajar/santri harus NFC 13,56 MHz (MIFARE dan sejenisnya); kartu 125 kHz tidak terbaca.
