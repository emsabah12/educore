# Educore

**Status: SEMENTARA (v0.2, 11 Des 2026).** Pedoman ini disusun dari tema aplikasi yang sudah berjalan (UX-2, gaya Materio, commit `005016a`) dan dari pedoman tampilan di `docs/STATUS.md`. Bagian bertanda **[ASUMSI]** belum diputuskan owner dan boleh diubah.

**Perubahan v0.2 (UX-11, owner 2026-12-11):** logo resmi dari owner menggantikan logo sementara (§3); warna identitas berganti dari ungu ke **biru logo** (§4); penulisan nama diputuskan **Educore**.

Educore adalah aplikasi manajemen yayasan pendidikan: satu aplikasi untuk yayasan, pondok pesantren, dan semua lembaganya (MTs, MA, SMP, SMK, MDA, Bahasa, Al-Qur'an). Isinya kepegawaian, akademik, keuangan siswa, kas, pembukuan, dan asrama. Pengguna dan audiensnya adalah pimpinan yayasan, kepala lembaga, operator, bendahara, guru, dan orang tua/wali.

Pedoman ini dipakai untuk tiga hal:

1. **Aplikasi.** Semua halaman baru mengikuti token di sini (sumber kode: `resources/css/app.css`).
2. **Promosi.** Deck pengenalan, poster, dan unggahan media sosial.
3. **Tutorial.** Slide langkah demi langkah dan panduan pengguna.

---

## 1. Kepribadian merek

| Educore itu…                                                           | …bukan                                |
| ---------------------------------------------------------------------- | ------------------------------------- |
| **Tertata.** Satu tampilan untuk satu fungsi, rapi seperti buku induk. | Ramai dan penuh tombol                |
| **Amanah.** Data siswa dan uang dicatat jujur, ada jejak auditnya.     | Menjanjikan hal yang tidak ada        |
| **Membantu.** Bahasanya bisa dipahami operator dan wali santri.        | Teknis atau berjargon                 |
| **Hangat-profesional.** Sopan, tenang, tidak kaku.                     | Formal birokratis atau terlalu santai |

**Janji utama [ASUMSI]:** _Satu aplikasi untuk seluruh yayasan._
**Tagline pendek [ASUMSI]:** _Tertata dari yayasan sampai kelas._

## 2. Suara & tulisan

- **Bahasa Indonesia baku yang santai-profesional.** Sapa pengguna dengan "Anda" di materi promosi. Di aplikasi, teksnya langsung ke tindakan tanpa sapaan.
- **Pakai istilah sekolah dan pesantren, bukan istilah IT:** _lembaga, yayasan, santri/siswa, wali kelas, orang tua/wali, tahun ajaran, rapor, kuitansi_. Hindari _tenant, node, membership_ di materi untuk pengguna.
- **Huruf kapital di awal saja** untuk judul dan label ("Rekap penerimaan", bukan "Rekap Penerimaan"). Pengecualian: teks tombol di aplikasi ditampilkan huruf kapital oleh CSS (UX-2), dan label kelompok menu ("KEUANGAN SISWA").
- **Kata kerja di tombol:** Simpan, Ajukan, Setujui, Batalkan, Unduh .xlsx, Cetak slip.
- **Pesan galat itu ramah dan bisa ditindaklanjuti.** Contoh: "NIK sudah terdaftar." atau "Saldo tabungan tidak cukup." Jangan "Error 422".
- **Angka:** Rp12.450.000 (titik ribuan, tanpa spasi setelah Rp). Tanggal ditulis 20 November 2026, singkatnya 20 Nov 2026. Tanggal Hijriah ditulis 5 Muharam 1448 H.
- **Sebutan peserta didik mengikuti lembaga:** Siswa / Santri / Murid (format rapor AC-8c). Di materi umum pakai "siswa/santri".

**Contoh judul slide**

- ✓ "Bayar tagihan dari HP, kuitansi langsung terbit"
- ✗ "Fitur Payment Gateway Terintegrasi Midtrans API"

## 3. Logo (resmi, dari owner 2026-12-11)

Logo terdiri dari **tanda E** dan tulisan **ducore**, sehingga terbaca **Educore**. Tanda E tersusun dari batang biru tegak, dua lengkung abu gelap (atas dan bawah), dan segitiga biru muda di tengah. Huruf di wordmark sudah berupa garis (outline), jadi file SVG-nya langsung bisa dipakai untuk cetak.

**Berkas** (di repo, folder `public/brand/`):

| Berkas                                                                  | Isi                                      | Dipakai untuk                                 |
| ----------------------------------------------------------------------- | ---------------------------------------- | --------------------------------------------- |
| `educore-logo.svg`                                                      | Logo lengkap, lengkung & huruf abu gelap | Latar terang: dokumen, slide terang, poster   |
| `educore-logo-putih.svg`                                                | Logo lengkap, lengkung & huruf putih     | Latar gelap: sampul slide, media sosial gelap |
| `educore-mark.svg`                                                      | Tanda E saja                             | Ikon, avatar media sosial, pojok slide        |
| `favicon.svg`, `favicon.ico`, `apple-touch-icon.png` (folder `public/`) | Tanda E                                  | Ikon tab peramban & layar utama HP            |

**Warna logo**

| Bagian           | Warna                                            |
| ---------------- | ------------------------------------------------ |
| Batang E         | biru `#5A6BF2` (= token `brand`)                 |
| Segitiga         | biru muda `#96AFD8`                              |
| Lengkung & huruf | abu gelap `#3D3D39`; putih/terang di latar gelap |

**Aturan pakai**

- **Di aplikasi:** tanda E di pojok kiri atas menu samping, di sebelahnya nama aplikasi (teks). Saat menu diciutkan, hanya tanda E. Lengkung tanda E mengikuti warna teks (`text-foreground`), jadi otomatis terang di mode gelap.
- **Di atas blok biru** (panel halaman masuk, slide bersampul biru): taruh tanda E di atas kotak putih bersudut 8px supaya batang birunya tetap terlihat.
- **Ruang kosong:** minimal selebar batang biru E di semua sisi.
- **Ukuran minimum:** tanda E setinggi 24px di layar; wordmark lebar 96px.
- **Jangan** diputar, diberi bayangan atau gradasi, diubah warnanya, direnggangkan, atau diletakkan di atas foto yang ramai.
- **Penulisan nama:** **Educore** (E besar, sisanya kecil).

## 4. Warna

Biru logo itu identitas. Abu-lavender dan putih memberi ruang supaya isinya terbaca.

| Peran                                             | Token                          | Terang            | Gelap             |
| ------------------------------------------------- | ------------------------------ | ----------------- | ----------------- |
| Identitas (logo, ikon, gradasi menu, garis fokus) | `brand`                        | #5A6BF2           | #5A6BF2           |
| Tombol utama & teks aksen                         | `primary`                      | #4A5AE6           | #5A6BF2           |
| Tombol utama ditekan                              | `primary-active`               | #3B49C8           | #7584F5           |
| Latar lembut aksen (chip, sorotan)                | `accent` / `accent-foreground` | #ECEEFE / #3B49C8 | #323A63 / #C5CCFD |
| Latar halaman                                     | `background`                   | #F4F5FA           | #28243D           |
| Kartu                                             | `surface`                      | #FFFFFF           | #312D4B           |
| Teks                                              | `ink` / `ink-muted`            | #3A3541 / #6D6777 | #E7E3FC / #B5B0CC |
| Galat                                             | `destructive`                  | #D93A3F           | #FF6B6F           |

**Kontras (WCAG):** teks putih di atas `primary` terang 5,4:1 (AA). `brand` #5A6BF2 hanya 4,4:1 terhadap putih, jadi jangan dipakai untuk teks kecil atau latar tombol bertulisan di mode terang.

**Aturan pakai**

- **Satu aksi biru per tampilan.** Tombol `primary` hanya untuk aksi utama. Aksi lain memakai tombol garis (`outline`) atau `ghost` (STATUS § Pedoman tampilan, butir 5).
- **Teks biru kecil** memakai `primary` atau `accent-foreground`, bukan `brand`.
- **Merah hanya untuk galat dan angka negatif**, tidak pernah sebagai aksen dekorasi.
- **Kartu Beranda:** kotak ikon biru untuk normal, kuning `warning` untuk peringatan, merah untuk bahaya.
- **Gradasi** hanya untuk pil menu aktif (`brand-soft` #9BA6F8 → `brand`). Di slide, pakai blok warna solid, bukan gradasi.
- **Proporsi di slide/promosi:** sekitar 70% `background`/`surface`, 20% `ink`, dan 10% biru.

## 5. Tipografi

- **Satu keluarga huruf: Inter** (Google Fonts, gratis). Cadangannya Segoe UI, Roboto, Arial.
- **Aplikasi:** isi 14px, judul halaman 24px semibold, label menu 12px kapital.
- **Slide (1920×1080):** judul 40px bold, isi 24px, tidak ada teks di bawah 20px. Sampul memakai `slide-display` 64px.
- **Bobot:** 400 untuk isi, 500 untuk tombol dan label, 600 untuk judul, 700 untuk judul slide. Jangan pakai bobot 300 ke bawah di proyektor.
- Huruf di logo bukan Inter; jangan mengetik ulang wordmark, selalu pakai berkas SVG.

## 6. Bentuk, ruang, bayangan

- **Sudut:** tombol dan isian 8px (`radius-md`), kartu 10px (`radius-lg`), pil menu dan avatar penuh.
- **Kartu putih melayang** dengan `shadow-card` di atas latar abu-lavender adalah ciri visual utama. Kotak bersarang di dalam kartu cukup bergaris `border`, tanpa bayangan.
- **Grid jarak 4px:** 4 · 8 · 12 · 16 · 24 · 32 · 64.
- **Isian dan select** tingginya 40px, bergaris `border-input`, dan bercincin fokus biru.

## 7. Ikon & ilustrasi

- **Ikon:** set **Lucide** yang sudah dipakai aplikasi (starter kit Laravel React). Garis 2px, sudut membulat, ukuran 16/20/24px. Contoh ikon modul: `users` (Pegawai), `graduation-cap` (Siswa), `wallet` (Keuangan), `piggy-bank` (Tabungan), `bed` (Asrama), `book-open` (Pembukuan).
- **Kotak ikon:** ikon 20px di dalam kotak 40px `radius-sm`, berlatar `accent` dengan ikon `accent-foreground`.
- **Ilustrasi [ASUMSI]:** belum ada. Sementara pakai **tangkapan layar aplikasi asli** di dalam bingkai kartu. Jangan pakai foto stok orang. Tangkapan layar hanya boleh berisi data contoh (akun uji/seeder), tanpa nama atau NIK asli.

## 8. Penerapan: slide

Ukuran **16:9 (1920×1080)** dengan margin tepi 96px.

| Jenis deck               | Latar                                                                 | Isi tiap slide                                                                                                                                    |
| ------------------------ | --------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Promosi / pengenalan** | Sampul gelap `background` (dark) + blok biru, logo putih. Isi terang. | Satu pesan per slide, judul berupa manfaat, tangkapan layar di kartu.                                                                             |
| **Tutorial**             | Terang (`background` light)                                           | Eyebrow "MODUL · LANGKAH n", judul berupa tindakan ("Catat pembayaran di Kasir"), tangkapan layar dengan penanda bernomor biru, 1–3 poin singkat. |
| **Laporan internal**     | Terang                                                                | Angka besar `stat-number`, grafik biru + abu, sumber data disebut.                                                                                |

Aturan bersama:

- Tanda E di pojok kiri bawah setiap slide isi, tinggi 32px. Sampul memakai logo lengkap.
- Penanda tutorial berupa lingkaran 32px `primary` dengan angka putih. Panah atau kotak sorotan memakai garis `brand` 3px.
- Maksimal 3 poin per slide dan maksimal 12 kata per poin.

## 9. Yang belum ada (daftar kerja)

1. ~~Logo resmi~~ → selesai (UX-11, §3).
2. ~~Penulisan nama~~ → **Educore**.
3. Nilai persis bayangan dan gradasi dari `resources/css/app.css`.
4. Gaya ilustrasi atau foto, template slide, dan template media sosial (1080×1080, 1080×1920).
5. Kontras `border-input` terang (2,9:1) perlu dinaikkan ke ≥3:1.
6. Latar netral (abu-lavender) masih dari tema ungu lama; boleh disesuaikan ke abu kebiruan bila owner ingin [ASUMSI: dibiarkan dulu].
