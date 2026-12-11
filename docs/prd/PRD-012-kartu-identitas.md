# PRD-012 — Kartu identitas siswa/santri & pegawai (foto + cetak kartu)

- **Versi:** 0.1 (2026-12-11: rancangan awal dari permintaan owner — menunggu persetujuan)
- **Status:** USULAN. Bagian bertanda **[ASUMSI]** belum diputuskan owner.
- **Terkait:** PRD-009 (kartu RFID presensi siswa/santri), PRD-001 §22 (kartu presensi pegawai, HR-11), PRD-002 §22.5 (logo lembaga di format rapor), PRD-003 §21.1 (QR cek keaslian kuitansi), PRD-000 §18 (menu Master data, UX-12).

## 1. Latar & keputusan owner

Permintaan owner (2026-12-11): **pembuatan/cetak kartu** masuk menu **Master data**, untuk siswa/santri dan pegawai.

| ID      | Topik      | Keputusan owner                                                                                                                                         |
| ------- | ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-KT-1 | Foto       | **Dengan foto.** Aplikasi belum menyimpan foto, jadi perlu fitur unggah foto siswa & pegawai lebih dulu.                                                |
| OD-KT-2 | Cara cetak | **Dua-duanya:** kertas **A4 berisi 10 kartu** ukuran KTP (85,6 × 54 mm) untuk digunting/dilaminasi, dan **printer kartu PVC** (satu kartu per halaman). |
| OD-KT-3 | Isi kartu  | Nama, lembaga, logo, foto, **nomor induk/NISN** (pegawai: nomor induk pegawai), **kelas/jabatan**, **QR cek keaslian**, **masa berlaku**.               |

Kartu cetak ini **terpisah** dari kartu RFID presensi (PRD-009/HR-11): nomor chip RFID tidak dicetak dan tidak disimpan mentah. Kartu cetak boleh dipakai sebagai kartu RFID bila kartunya kartu NFC kosong; pendaftarannya tetap lewat Master data → Kartu RFID.

## 2. Tahapan [ASUMSI]

| Tahap    | Isi                                                                                                     |
| -------- | ------------------------------------------------------------------------------------------------------- |
| **KT-1** | Foto siswa & pegawai: unggah satu per satu di detail siswa/pegawai, potong otomatis 3:4, simpan privat. |
| **KT-2** | Cetak kartu: Master data → **Cetak kartu** (tab Siswa / Pegawai), A4 10 kartu & PVC, QR cek keaslian.   |
| KT-3     | (opsional) Unggah foto massal lewat .zip (nama file = nomor induk).                                     |

## 3. KT-1 Foto siswa & pegawai [ASUMSI]

- **Tempat:** detail siswa (data diri) dan detail pegawai (data pribadi) → kotak foto dengan tombol **Unggah foto** / **Ganti** / **Hapus**. Bisa dari kamera HP (input file `accept="image/*" capture`).
- **Siapa:** yang boleh mengubah data diri siswa (AC-1c-b1) / data pribadi pegawai (`hr.employees.manage`). Melihat foto: yang boleh melihat data pribadi orang itu. Orang tua/wali melihat foto anaknya sendiri.
- **Berkas:** JPG/PNG/WEBP ≤ 5 MB; jenis dibaca dari isi file. Server memotong tengah ke rasio **3:4**, memperkecil ke **600 × 800 px**, menyimpan JPEG kualitas 85, **membuang metadata (EXIF, lokasi)**.
- **Penyimpanan:** disk privat (pola lampiran pengeluaran), keluar lewat controller setelah izin dicek; tidak ada URL publik. Satu foto per orang (`persons.photo_path`): siswa yang juga pegawai memakai foto yang sama.
- **Audit:** `person.photo_updated|removed` (tanpa isi berkas).

## 4. KT-2 Cetak kartu [ASUMSI]

### 4.1 Halaman

Master data → **Cetak kartu** (`/master/kartu`), dua tab:

- **Siswa:** pilih lembaga → kelas (tahun ajaran berjalan) → daftar siswa dengan centang (bawaan: semua), tanda "belum ada foto".
- **Pegawai:** pilih lembaga → daftar pegawai aktif berpenempatan di lembaga itu, centang.
- Pilihan **Format:** A4 (10 kartu/lembar) atau PVC (1 kartu/halaman, 85,6 × 54 mm). Tombol **Cetak** membuka halaman cetak (pola kuitansi, `print/*`); dicetak lewat dialog cetak peramban, skala 100%.
- Peringatan sebelum cetak bila ada yang belum berfoto (tetap bisa dicetak dengan kotak "Foto belum ada").
- **Siapa:** siswa: pengelola data siswa/kelas di lembaga itu; pegawai: `hr.employees.manage` di lembaga itu.

### 4.2 Isi & tata letak kartu (lanskap 85,6 × 54 mm)

- Kepala kartu: **logo lembaga** (dari format rapor AC-8c; bila kosong, tanda E Educore tidak dipakai — kosong saja) + nama lembaga + judul "KARTU PELAJAR" / "KARTU SANTRI" (mengikuti sebutan peserta didik AC-8c) / "KARTU PEGAWAI".
- Kiri: foto 3:4. Tengah: nama, **nomor induk** & **NISN** (siswa) atau **nomor induk pegawai** (pegawai), **kelas** (siswa, tahun berjalan) atau **jabatan utama** (pegawai).
- Kanan bawah: **QR cek keaslian** + teks "Berlaku s.d. {tanggal}".
- Warna: biru merek (BRAND-001 v0.2) untuk pita kepala kartu; teks gelap di latar putih.

### 4.3 Masa berlaku

- **Siswa:** sampai **tanggal akhir tahun ajaran berjalan**.
- **Pegawai:** [Perlu keputusan] sampai akhir tahun ajaran berjalan, atau tanggal tertentu yang diisi saat cetak.

### 4.4 QR cek keaslian

- Setiap orang punya kode acak sendiri (32 heksadesimal, pola `verify_token` kuitansi PRD-003 §21.1), dibuat saat kartu pertama kali dicetak; **Buat ulang kode** membatalkan kartu lama yang hilang.
- QR berisi `<APP_URL>/cek-kartu/{kode}` → halaman publik (tanpa login, `noindex`, 30 kali/menit): **ASLI / TIDAK BERLAKU**, jenis kartu, lembaga, **nama disamarkan** (mis. "Ah*** Fa***"), kelas/jabatan, masa berlaku. Tidak menampilkan foto, NIK, NISN, alamat, atau nomor HP.
- "TIDAK BERLAKU" bila siswa sudah keluar/lulus, pegawai berhenti, masa berlaku lewat, atau kode sudah dibuat ulang.

## 5. Privasi & keamanan

- Foto adalah data pribadi: disimpan privat, tidak di folder publik, tidak masuk log; halaman cek publik tidak menampilkan foto.
- Halaman cetak memuat foto, jadi hanya bisa dibuka pemilik izin; tidak di-cache peramban (`Cache-Control: no-store`).

## 6. Hal yang perlu keputusan owner

1. Masa berlaku kartu pegawai (§4.3).
2. Sisi belakang kartu (mis. alamat lembaga, tata tertib singkat): perlu atau tidak? [ASUMSI: tidak, satu sisi saja.]
3. Unggah foto massal (.zip) masuk tahap awal atau nanti (KT-3)?
