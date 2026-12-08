# PANDUAN UX-6a — Rapikan halaman Data siswa

Acuan: PRD-002 §6 (daftar siswa, AC-1c-a), BRAND-001 (ungu #8C57FF/#7E4EE6, Inter, Lucide, huruf kalimat), keputusan pemilik: "Tetap ungu, ambil tata letaknya" dan "Rapikan halaman yang sudah ada".

## Yang berubah

- **Tampilan daftar siswa** mengikuti tata letak prototipe Stitch, tetapi memakai warna dan huruf EduCore:
    - Kartu saringan dengan ikon cari di dalam isian.
    - Desktop: tabel dengan lingkaran inisial, nama tebal dan jenis kelamin di bawahnya, kolom NISN, kolom "Lembaga & kelas", status bertitik, dan tombol **Detail**.
    - HP: kartu berisi inisial, nama, jenis kelamin · NISN, status, lalu lembaga, kelas, dan NIS.
    - Kondisi kosong memakai ikon dan pesan.
    - Penomoran halaman menampilkan "Menampilkan 1–8 dari 8 siswa" dan "2 / 5".
- **Data yang ditampilkan tidak bertambah.** Jenis kelamin dan kelas yang sedang diikuti memang sudah tersimpan; keduanya hanya ikut dikirim ke halaman daftar (`StudentDirectory`). Kelas hanya muncul untuk pendaftaran yang masih aktif.
- Tidak ada migrasi, rute, atau izin baru.

## File

| File                                                        | Perubahan                                                               |
| ----------------------------------------------------------- | ----------------------------------------------------------------------- |
| `modules/Academic/Application/Student/StudentDirectory.php` | Kirim `gender` (label) per siswa dan `class_name` per pendaftaran aktif |
| `resources/js/pages/academic/students/index.tsx`            | Tata letak baru                                                         |
| `tests/Feature/Academic/Student/StudentDirectoryTest.php`   | +1 tes: label jenis kelamin dan kelas per lembaga                       |

## Pasang

1. Salin isi paket ke akar repo (timpa file yang ada).
2. `npm run build` (atau `composer run dev` saat pengembangan).
3. Tidak perlu `migrate`.

## Uji manual

| No  | Langkah                                  | Hasil yang diharapkan                                                                        |
| --- | ---------------------------------------- | -------------------------------------------------------------------------------------------- |
| 1   | Buka **Akademik → Siswa** di desktop     | Judul "Data siswa", tombol Impor dan Tambah siswa di kanan, kartu saringan, tabel berinisial |
| 2   | Lihat siswa yang sudah masuk kelas       | Kolom "Lembaga & kelas" menampilkan lembaga, label kelas (mis. VII-A), dan NIS               |
| 3   | Lihat siswa yang belum masuk kelas       | Hanya lembaga dan NIS, tanpa label kelas                                                     |
| 4   | Saring status **Keluar/lulus**           | Siswa alumni tampil abu-abu, tanpa kelas, dengan alasan keluar                               |
| 5   | Ketik nama yang tidak ada, lalu Terapkan | Kotak "Tidak ada yang cocok" dan tombol Reset                                                |
| 6   | Buka di HP (lebar ±390 px)               | Kartu per siswa, tombol Impor dan Tambah berdampingan, tanpa geser ke samping                |
| 7   | Tekan **Detail** atau kartu siswa        | Halaman detail siswa terbuka seperti biasa                                                   |
| 8   | Masuk sebagai Koordinator MDA            | Daftar tetap hanya memuat siswa yang memang boleh dilihat (cakupan tidak berubah)            |

## Pemeriksaan yang sudah dijalankan

- Pest: `tests/Feature/Academic/Student` dan `tests/Feature/Academic/Classroom` → 127 lolos.
- Pint, PHPStan, `tsc --noEmit`, `vp check`: bersih.
- `npm run build`: berhasil.

## Pesan commit

```
UX-6a: rapikan tampilan Data siswa (tata letak prototipe, warna BRAND-001)

- Daftar siswa: kartu saringan dengan ikon cari, tabel berinisial
  (nama + jenis kelamin, NISN, lembaga & kelas, status bertitik, Detail),
  kartu di HP, kondisi kosong, penomoran halaman.
- StudentDirectory mengirim label jenis kelamin dan kelas yang sedang
  diikuti per pendaftaran aktif (data yang sudah ada, tanpa migrasi).
- Tes: label jenis kelamin dan kelas per lembaga.

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01KrABp93awD7N2FiixeBKbj
```

## Baris STATUS (usulan)

| UX-6a | Rapikan Data siswa mengikuti tata letak prototipe (ungu BRAND-001); tampilkan jenis kelamin & kelas saat ini | SELESAI setelah "lancar" |

## Berikutnya

- **UX-6b**: Detail siswa.
- Sesudah itu: Lembar nilai, Mata pelajaran, Presensi mengajar, Format rapor.
- **Perlu rincian PRD dulu** (fitur baru dari prototipe, belum dibangun): Dashboard Akademik, Agenda di kalender, Menu bawah di HP.
