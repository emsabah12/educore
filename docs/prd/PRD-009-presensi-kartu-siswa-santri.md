# PRD-009 — Presensi Kartu Siswa & Santri (Kelas dan Asrama)

- **Versi:** 0.1 (2026-12-01: keputusan owner OD-KR-1 s.d. OD-KR-4; KR-1 dibangun)
- **Status:** **DISETUJUI (2026-12-01)**; KR-1 dibangun (menunggu uji owner); KR-2 dan KR-3 belum dibangun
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

## 3. KR-1 Kartu & kios bersama, kartu siswa/santri — DIBANGUN (menunggu uji owner)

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
    - Detail kelas → tombol **Kartu siswa** (`/kelas/{kelas}/kartu`, pengelola kelas).
    - Kelas saya → tombol **Kartu siswa** (`/kelas-saya/{kelas}/kartu`, wali kelas).
    - Halaman ini memuat anggota kelas saat ini, jumlah sudah/belum punya kartu, saringan "Hanya yang belum punya kartu", serta tombol daftarkan & cabut per siswa. Cocok untuk mendaftarkan satu kelas berurutan.
    - Detail siswa → tab **Kelas** → bagian **Kartu presensi**.
- Pop-up **Daftarkan kartu** sama dengan HR-11 (komponen bersama `components/attendance-cards.tsx`): pilih jenis (bawaan kartu pelajar/santri), tempel kartu, terkirim otomatis.
- Pada KR-1 siswa yang menempel kartu di kios **ditolak** dengan pesan umum di atas; pencatatan hadir dibuka di KR-2.
- **Uji**: `tests/Feature/Academic/Student/StudentAttendanceCardTest.php` (awalan `ksc`); test HR-11 disesuaikan ke tabel Core.

## 4. KR-2 Tap kelas harian — BELUM DIBANGUN (dirinci sebelum dibangun)

Garis besar dari keputusan owner:

- Kios **SEKOLAH** menerima tap siswa yang punya kelas berjalan di lembaga kios (atau di bawahnya) dengan mode presensi **HARIAN**; lembaga PER_PERTEMUAN → ditolak (OD-KR-2).
- Tap = **Hadir** di presensi harian kelasnya pada hari itu + **jam tap** dicatat; tap ulang tidak mengubah apa pun.
- Siswa yang belum tap tampil **Alpa** di form wali kelas (OD-KR-1). Wali kelas melengkapi (Izin/Sakit/koreksi) dan menyimpan seperti biasa. Status yang diisi wali tidak ditimpa tap berikutnya.
- Perlu dirinci: siswa yang juga pegawai, hari libur, tap sebelum tahun ajaran, tampilan jam tap di lembar dan rekap.

## 5. KR-3 Tap asrama — BELUM DIBANGUN (dirinci sebelum dibangun)

- Kios mode **ASRAMA** untuk satu asrama, didaftarkan pengurus asrama.
- Jenis absen (PRD-008 §22.1) diberi **jam buka**. Tap di dalam jam buka = Hadir untuk jenis absen itu, di kamar tempat santri aktif pada tanggal itu. Di luar semua jam buka → ditolak (OD-KR-3).
- Santri yang belum tap tampil **Tidak ada** di form wali kamar (OD-KR-1).

## 6. Catatan perangkat

Sama dengan PRD-001 §22: pembaca USB **13,56 MHz** mode keyboard, jenis & pengaturan sama di semua kios dan PC pendaftaran. Kartu pelajar/santri harus NFC 13,56 MHz (MIFARE dan sejenisnya); kartu 125 kHz tidak terbaca.
