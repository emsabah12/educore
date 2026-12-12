# PRD-012 — Kartu identitas siswa/santri & pegawai (foto + cetak kartu)

- **Versi:** 0.3 (2026-12-12: KT-1 selesai; rincian KT-2 sesuai yang dibangun — alamat halaman, pilihan kertas di halaman cetak, kode baru, desain bawaan tanpa logo)
- **Versi sebelumnya:** 0.2 (2026-12-11: keputusan OD-KT-4 s.d. OD-KT-6; rincian KT-1 & desain unggahan), 0.1 (rancangan awal)
- **Status:** DISETUJUI owner 2026-12-11; KT-1 SELESAI (`3ec692a`); KT-2 SELESAI (`a3040e8`). Bagian bertanda **[ASUMSI]** boleh diubah owner.
- **Terkait:** PRD-009 (kartu RFID presensi siswa/santri), PRD-001 §22 (kartu presensi pegawai, HR-11), PRD-002 §22.5 (logo lembaga di format rapor), PRD-003 §21.1 (QR cek keaslian kuitansi), PRD-000 §18 (menu Master data, UX-12).

## 1. Latar & keputusan owner

Permintaan owner (2026-12-11): **pembuatan/cetak kartu** masuk menu **Master data**, untuk siswa/santri dan pegawai.

| ID      | Topik      | Keputusan owner                                                                                                                                         |
| ------- | ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-KT-1 | Foto       | **Dengan foto.** Aplikasi belum menyimpan foto, jadi perlu fitur unggah foto siswa & pegawai lebih dulu.                                                |
| OD-KT-2 | Cara cetak | **Dua-duanya:** kertas **A4 berisi 10 kartu** ukuran KTP (85,6 × 54 mm) untuk digunting/dilaminasi, dan **printer kartu PVC** (satu kartu per halaman). |
| OD-KT-3 | Isi kartu  | Nama, lembaga, logo, foto, **nomor induk/NISN** (pegawai: nomor induk pegawai), **kelas/jabatan**, **QR cek keaslian**, **masa berlaku**.               |

| OD-KT-4 | Masa berlaku pegawai | **Tanggal diisi saat mencetak** (siswa tetap akhir tahun ajaran berjalan). |
| OD-KT-5 | Desain kartu | **Desain diunggah sendiri** (gambar latar dari aplikasi desain); sistem hanya menyediakan **format letak** isian (foto, nama, nomor, QR, dll.). |
| OD-KT-6 | Unggah foto massal | **Dibuat sekarang** (bersama KT-1). |

Kartu cetak ini **terpisah** dari kartu RFID presensi (PRD-009/HR-11): nomor chip RFID tidak dicetak dan tidak disimpan mentah. Kartu cetak boleh dipakai sebagai kartu RFID bila kartunya kartu NFC kosong; pendaftarannya tetap lewat Master data → Kartu RFID.

## 2. Tahapan

| Tahap    | Isi                                                                                                                             |
| -------- | ------------------------------------------------------------------------------------------------------------------------------- |
| **KT-1** | Foto siswa & pegawai: unggah/ganti/hapus di halaman detail + **unggah foto massal** per lembaga.                                |
| **KT-2** | Desain kartu (unggah latar depan/belakang per lembaga & jenis kartu, format letak dari sistem) + cetak kartu + QR cek keaslian. |

## 3. KT-1 Foto siswa & pegawai

### 3.1 Foto per orang

- **Tempat:** detail siswa dan detail pegawai → kotak **Foto** (di samping nama) dengan tombol **Unggah foto** / **Ganti** / **Hapus**. Di HP bisa langsung dari kamera.
- **Pengolahan di peramban [ASUMSI]:** foto dipotong tengah ke rasio **3:4**, diperkecil ke **600 × 800 px**, dan disimpan ulang sebagai JPEG sebelum dikirim (±60 KB). Alasannya: foto HP 3–8 MB melebihi batas unggah server, dan simpan ulang lewat kanvas peramban otomatis **membuang metadata (EXIF, lokasi GPS)**. Pratinjau tampil sebelum disimpan.
- **Pemeriksaan di server:** jenis file dibaca dari isi file (JPEG/PNG/WEBP), ≤ 2 MB, ukuran gambar 150–2000 px. Bila ekstensi GD tersedia, server menyimpan ulang sebagai JPEG 600 × 800 (potong 3:4) sehingga foto dari luar aplikasi pun tetap bersih dari metadata.
- **Penyimpanan:** disk privat `local` (`tenants/{yayasan}/core/person-photos/…`), kolom `persons.photo_path` & `photo_updated_at` (migrasi Core). **Satu foto per orang**: siswa yang juga pegawai memakai foto yang sama. Foto lama dihapus dari disk saat diganti/dihapus.
- **Melihat foto:** lewat controller (`/siswa/{id}/foto`, `/pegawai/{id}/foto`) setelah izin dicek; tidak ada alamat publik. Siswa: yang boleh melihat **data pribadi** siswa itu (`academic.students.view_personal`); pegawai: `hr.employees.view_personal` atas pegawai itu. Selain itu → tanda inisial nama.
- **Mengubah foto:** siswa — yang boleh mengubah data diri siswa (AC-1c-b1); pegawai — `hr.employees.manage` (Admin SDM / Admin Yayasan).
- **Audit:** `person.photo_updated` / `person.photo_removed` (subjek orang; tanpa isi berkas).
- Portal orang tua belum menampilkan foto [ASUMSI: menyusul bila diminta].

### 3.2 Unggah foto massal

- **Tempat:** Data siswa → tombol **Unggah foto massal** (`/siswa/foto-massal?lembaga=`), Pegawai → **Unggah foto massal** (`/pegawai/foto-massal?lembaga=`).
- **Cara [ASUMSI, pengganti .zip]:** pilih **banyak file foto sekaligus** (Ctrl+A di folder) atau **satu folder**; nama file (tanpa ekstensi) = **nomor induk** siswa (atau **NISN**) / **nomor induk pegawai**, huruf besar-kecil & spasi di tepi diabaikan. File .zip **tidak** dipakai karena ratusan foto asli (100–200 MB) melewati batas unggah server dan Cloudflare (100 MB); bila foto sudah dalam .zip, ekstrak dulu (Windows: klik kanan → Extract All).
- **Pratinjau** sebelum unggah: tiap file → **Cocok** (nama siswa/pegawai), **Sudah ada foto** (diganti bila "Ganti foto yang sudah ada" dicentang; bawaan tidak), **Tidak cocok**, **Bukan gambar**, **Dobel** (dua file untuk orang yang sama → hanya yang pertama).
- **Unggah:** satu per satu ke alamat simpan foto per orang (aturan & izin sama dengan §3.1), dengan bilah kemajuan; gagal per foto dicatat dan bisa diulang; menutup halaman menghentikan sisa antrean (yang sudah terunggah tetap tersimpan). Tidak ada batas waktu permintaan karena tiap foto dikirim terpisah.
- **Siswa yang dicocokkan:** yang punya pendaftaran berjalan di lembaga terpilih dan boleh diubah data dirinya oleh pengguna. **Pegawai:** yang berpenempatan aktif di lembaga terpilih (pengguna `hr.employees.manage`).
- Batas satu kali pilih: **1.000 file** [ASUMSI].

## 4. KT-2 Cetak kartu

### 4.1 Halaman

Master data → **Cetak kartu**, dua tab (tampil sesuai izin):

- **Kartu siswa** (`/kartu/siswa`): pilih lembaga → kelas (tahun ajaran berjalan) → daftar siswa dengan centang (bawaan: semua), tanda **Belum berfoto** dan **Dicetak {tanggal}**.
- **Kartu pegawai** (`/kartu/pegawai`): pilih lembaga → daftar pegawai aktif berpenempatan di lembaga itu, isi **Berlaku sampai**, centang.
- Tombol **Cetak N kartu** membuka halaman cetak di tab baru (pola kuitansi, `print/*`). **Pilihan kertas ada di halaman cetak** [ASUMSI]: A4 (10 kartu/lembar) atau printer kartu PVC (1 kartu/halaman, 85,6 × 54 mm); dicetak lewat dialog cetak peramban, skala 100%.
- Peringatan bila ada yang belum berfoto (tetap bisa dicetak dengan kotak "Foto belum ada").
- **Siapa [ASUMSI]:** siswa: pengelola data siswa (`academic.students.manage`) di lembaga itu; pegawai: `hr.employees.manage` di lembaga itu. Menu tampil bila punya salah satunya.

### 4.2 Desain kartu (OD-KT-5) [ASUMSI rincian]

- Bagian **Desain kartu lembaga ini** di **atas daftar** (urutan kerja: desain dulu, lalu pilih & cetak; owner 2026-12-12): per **lembaga** dan **jenis** (Siswa / Pegawai) unggah **latar depan** (wajib untuk memakai desain sendiri) dan **latar belakang** (opsional, dicetak apa adanya). PNG/JPG, lanskap 85,6 × 54 mm, disarankan **1011 × 638 px (300 dpi)**, ≤ 2 MB.
- Sistem menyediakan **format letak**: unduhan **panduan letak** (PNG 1011 × 638 dengan garis aman 2 mm) yang menandai kotak foto, nama, nomor, kelas/jabatan, lembaga, QR, dan masa berlaku, untuk dipakai sebagai lapisan acuan di aplikasi desain (CorelDRAW/Canva). Letak isian **tetap** (tidak bisa digeser) [ASUMSI].
- Pilihan **warna teks**: gelap / putih (untuk latar gelap).
- Tanpa desain unggahan: dipakai desain bawaan sederhana (pita biru merek + nama lembaga + judul kartu; **tanpa logo** [ASUMSI] — logo dimasukkan lewat desain unggahan).
- Sisi belakang (bila ada desainnya): pada cetak A4 halaman kedua berisi sisi belakang dengan urutan kolom dibalik supaya pas saat dicetak bolak-balik; pada PVC tiap kartu dua halaman (depan, belakang).

### 4.3 Isi & tata letak kartu (lanskap 85,6 × 54 mm)

- Kepala kartu (desain bawaan): nama lembaga + judul "KARTU PELAJAR" / "KARTU SANTRI" (mengikuti sebutan peserta didik AC-8c) / "KARTU PEGAWAI".
- Kiri: foto 3:4. Tengah: nama, **No. induk** & **NISN** (siswa) atau **No. induk** pegawai, **Kelas** (siswa, tahun berjalan) atau **Jabatan** (penempatan utama di lembaga itu).
- Kanan bawah: **QR cek keaslian** + teks "Berlaku s.d. {tanggal}".
- Warna: biru merek (BRAND-001 v0.2) untuk pita kepala kartu; teks gelap di latar putih.

### 4.4 Masa berlaku

- **Siswa:** sampai **tanggal akhir tahun ajaran berjalan**.
- **Pegawai:** **tanggal yang diisi saat mencetak** (OD-KT-4), wajib, tidak boleh sebelum hari ini.

### 4.5 QR cek keaslian

- Setiap orang punya kode acak sendiri (32 heksadesimal, pola `verify_token` kuitansi PRD-003 §21.1), dibuat saat kartu pertama kali dicetak; cetak ulang memakai kode yang sama. Tombol **Kode baru** (kartu hilang) menandai kartu lama **diganti**; cetak berikutnya membuat kode baru. Gambar QR dibuat server (`/kartu/qr/{kode}`, wajib login).
- QR berisi `<APP_URL>/cek-kartu/{kode}` → halaman publik (tanpa login, `noindex`, 30 kali/menit): **ASLI / TIDAK BERLAKU**, jenis kartu, lembaga, **nama disamarkan** (mis. "Ah*** Fa***"), kelas/jabatan, masa berlaku. Tidak menampilkan foto, NIK, NISN, alamat, atau nomor HP.
- "TIDAK BERLAKU" bila siswa sudah keluar/lulus, pegawai berhenti, masa berlaku lewat, atau kode sudah dibuat ulang.

## 5. Privasi & keamanan

- Foto adalah data pribadi: disimpan privat, tidak di folder publik, tidak masuk log; halaman cek publik tidak menampilkan foto.
- Halaman cetak memuat foto, jadi hanya bisa dibuka pemilik izin; tidak di-cache peramban (`Cache-Control: no-store`).
- Audit: `id_card.design_saved`, `id_card.printed` (jumlah kartu), `id_card.replaced`.

## 6. Hal yang perlu keputusan owner

Semua sudah diputuskan (OD-KT-4 s.d. OD-KT-6). Rincian bertanda [ASUMSI] boleh diubah owner sebelum tiap tahap.
