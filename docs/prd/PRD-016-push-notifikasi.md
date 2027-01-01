# PRD-016 — Push Notifikasi

- **Versi:** 1.4 (2027-01-01: dua kabar penarikan mitra, PRD-015 MT-6), 1.3 (2026-12-31: NT-3 selesai; kabar cuti dibatalkan ditambahkan), 1.2 (2026-12-30: NT-2 selesai, NT-3 dibangun), 1.1 (2026-12-30: NT-1 selesai, NT-2 dibangun), 1.0 (disetujui owner, NT-1 dibangun), 0.1 (draf pertama)
- **Status:** **DISETUJUI** owner 2026-12-30 (OD-NT-01 s.d. OD-NT-03 sesuai usulan). **NT-1 s.d. NT-3 SELESAI.** Tambahan NT-2b (cuti dibatalkan, disetujui owner 2026-12-31) selesai dibangun, menunggu uji owner.
- **Bergantung pada:** PRD-000 (akun, akses), PRD-010 §11–§13 (email DM-15, WhatsApp DM-16/17), ADR-001
- **Asal:** catatan owner 2026-12-30: "push notifikasi aplikasi sepertinya belum ada di terkait semuanya".

Label: **[OWNER]** = keputusan owner · **[ASUMSI]** = pilihan saat membangun, bisa diubah.

## 1. Tujuan

Orang yang perlu bertindak atau perlu tahu mendapat pemberitahuan di HP-nya, tanpa harus membuka Educore dulu.

## 2. Keadaan sebelum NT-1 (diperiksa di kode, 2026-12-30)

| Saluran         | Keadaan                                                            |
| --------------- | ------------------------------------------------------------------ |
| Push HP/browser | Belum ada. PWA tercatat di luar ruang lingkup UX-7 (PRD-000 §13.5) |
| Email           | 18 jenis, hanya Asrama (6) dan Sarpras (12)                        |
| WhatsApp        | Hanya Asrama, untuk yang menyetujui                                |
| Kartu Beranda   | Ada, tetapi hanya terlihat saat aplikasi dibuka                    |

Modul HR, Akademik, Keuangan, Mitra, dan Laundry belum mengirim pemberitahuan apa pun ke pengguna. Itu dikerjakan di NT-2 dan NT-3.

## 3. Cara kerja [OWNER]

- **Web Push** (standar browser), bukan aplikasi Play Store/App Store. Educore bisa dipasang ke layar utama HP (PWA) dengan ikon sendiri.
- Push menjadi saluran **ketiga** di infrastruktur DM-15: jenis notifikasi, penerima, antrean, dan sakelar per jenis dipakai bersama, jadi 18 jenis lama ikut mendapat push.
- Pengguna menyalakan sendiri lewat tombol **Aktifkan notifikasi di perangkat ini**; berlaku per perangkat.
- **Kotak notifikasi**: ikon lonceng dengan angka belum dibaca, berisi riwayat.
- Dikirim lewat antrean yang diproses scheduler tiap menit, jadi jedanya bisa sampai sekitar satu menit.
- Keluar dari akun → perangkat itu berhenti menerima push akun tersebut. Perangkat yang sudah tidak berlaku dihapus otomatis.

### Batasan

- **iPhone/iPad**: perlu iOS/iPadOS 16.4 ke atas, dan Educore harus dipasang ke layar utama dulu. Halaman pengaturan memuat panduannya.
- Wajib alamat **https** (kecuali `localhost`).
- Push bisa terlewat (HP mati lama, izin dicabut, mode hemat baterai), jadi email, WhatsApp, kotak notifikasi, dan kartu Beranda tetap ada.

## 4. Keamanan dan privasi [OWNER]

- Isi push bisa terbaca di layar terkunci. Isinya hanya **nama jenis notifikasi** (mis. "Izin santri menunggu persetujuan"), tanpa nama santri, nominal, alasan, diagnosis, atau uraian komplain. Rinciannya di kotak notifikasi, setelah masuk.
- Mitra tidak pernah menerima nama pelapor komplain (PRD-015 §8a).
- Kunci push (VAPID) hanya di `.env`, tidak di kode.
- Halaman yang dibuka dari push tetap memeriksa hak akses seperti biasa.
- Tidak ada penyimpanan halaman untuk dipakai offline, supaya data santri tidak tertinggal di perangkat.
- Server hanya menghubungi layanan push yang dikenal (Google, Mozilla, Apple, Microsoft), karena alamatnya dikirim oleh browser pengguna.

## 5. Data dan dependensi

- `user_notifications`: kotak notifikasi per keanggotaan (jadi per yayasan); jenis, judul, isi, alamat halaman, waktu dibaca.
- `push_subscriptions`: perangkat per akun; alamat push unik, kunci enkripsi, nama perangkat, terakhir dikirimi.
- Saluran `PUSH` di `email_notification_opt_outs`.
- Library `minishlink/web-push` ^11, untuk enkripsi pesan sesuai standar. Menulis enkripsinya sendiri terlalu berisiko.

## 6. Kejadian baru [OWNER, urutan = prioritas]

| Modul    | Kejadian                                                          | Penerima                                   |
| -------- | ----------------------------------------------------------------- | ------------------------------------------ |
| Keuangan | Pengajuan pengeluaran menunggu persetujuan; disetujui; ditolak    | Penyetuju; pengaju dan bendahara           |
| Keuangan | Tagihan baru terbit; pembayaran diterima                          | Orang tua/wali                             |
| HR       | Cuti diajukan; disetujui; ditolak                                 | Penyetuju; pegawai                         |
| HR       | Cuti yang sudah disetujui dibatalkan Admin SDM [OWNER 2026-12-31] | Pegawai                                    |
| Mitra    | Komplain baru; diteruskan; ditanggapi atau ditolak                | Penangani; penanggung jawab mitra; pelapor |
| Mitra    | Settlement dibayar                                                | Penanggung jawab mitra                     |
| Akademik | Anak tercatat tidak hadir                                         | Orang tua/wali                             |

Tagihan yang dibuat untuk beberapa bulan sekaligus → **satu** push per orang tua, bukan satu per tagihan. Siapa yang dikirimi email untuk kejadian baru ini mengikuti sakelar per jenis.

## 7. Tahapan

| Tahap    | Isi                                                                                                                                   | Status                                          |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------- |
| **NT-1** | Pemasangan ke layar utama, aktifkan per perangkat, saluran push untuk 18 jenis yang sudah ada, tombol **Kirim uji**, kotak notifikasi | **SELESAI** 2026-12-30, diuji owner di HP       |
| **NT-2** | Kejadian Keuangan dan HR                                                                                                              | **SELESAI** 2026-12-30 (`42e1364`), diuji owner |
| **NT-3** | Kejadian Mitra dan Akademik                                                                                                           | **SELESAI** 2026-12-31 (`0f55801`), diuji owner |

### 7.1 Rincian NT-1 [ASUMSI]

- Kotak notifikasi selalu terisi, apa pun sakelar email, WhatsApp, atau HP-nya. Penerima tanpa akun login tidak punya kotak notifikasi.
- Isi kotak notifikasi disimpan **180 hari** (sama dengan catatan WhatsApp), dihapus harian lewat `notifications:prune-inbox`.
- Kejadian sebelum NT-1 tidak dimasukkan ke kotak notifikasi.
- Notifikasi yang sudah dibaca di kotak sebelum gilirannya dikirim tidak dikirim lagi sebagai push.
- Satu perangkat milik satu akun: akun terakhir yang menyalakan yang menerima. Masuk dengan akun lain di perangkat yang sama melepas akun sebelumnya.
- Maksimal 10 perangkat per akun; yang terlama dilepas.
- Setelah keluar lalu masuk lagi, notifikasi di perangkat itu perlu diaktifkan lagi.
- Ketukan push membuka jendela baru, supaya isian yang belum disimpan di jendela lama tidak hilang.
- Push yang gagal sementara dicoba 3 kali; push yang belum sampai setelah 24 jam dibuang oleh layanan push.
- Kunci dibuat sekali per server dengan `php artisan notifications:push-keys`. Bila diganti, semua perangkat harus mengaktifkan lagi.
- Tanpa kunci, push nonaktif dan kotak notifikasi tetap berjalan.

### 7.2 Rincian NT-2 [ASUMSI]

Delapan jenis baru, masing-masing punya sakelar HP dan email sendiri:

| Jenis                                      | Penerima                                                                                                                                  |
| ------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------- |
| Pengeluaran menunggu persetujuan           | Pemegang izin setujui di kas itu, selain pengaju. Bila naik ke Yayasan (PRD-004 §16): penyetuju tingkat Yayasan, selain penyetuju pertama |
| Pengeluaran disetujui; Pengeluaran ditolak | Pengaju dan pemegang izin kelola kas itu (bendahara)                                                                                      |
| Tagihan baru; Pembayaran diterima          | Orang tua/wali tercatat                                                                                                                   |
| Cuti menunggu persetujuan                  | Penyetuju tahap lembaga, lalu Admin SDM saat naik ke tahap SDM                                                                            |
| Cuti saya disetujui; Cuti saya ditolak     | Pegawai itu. Cuti yang dicatat Admin SDM atas namanya dianggap disetujui                                                                  |

- Satu kali membuat tagihan = **satu** notifikasi per orang tua, berapa pun bulan dan anaknya di lembaga itu. Jenis biaya lain yang dibuat terpisah mengirim notifikasi sendiri.
- Tidak diberitahukan: tagihan Rp 0, tunggakan awal (data lama), dan tagihan atau pembayaran yang dibatalkan sebelum gilirannya dikirim.
- Pembayaran dari impor hanya diberitahukan bila tanggal bayarnya paling lama **7 hari** lalu, supaya impor data lama tidak mengirim ratusan kabar.
- Nominal, jatuh tempo, dan nomor kuitansi ada di lonceng dan email, **tidak** di push. Alasan penolakan, alasan cuti, dan jenis cuti tidak ada di saluran mana pun.
- Pelaku aksi tidak diberi tahu tentang aksinya sendiri. Pembayaran online tetap dikabarkan ke orang tua yang membayar.
- Kiriman ke banyak orang memakai antrean `massal`, diproses sesudah antrean biasa, supaya persetujuan tidak ikut menunggu.
- **Cuti saya dibatalkan** (NT-2b, 2026-12-31): cuti yang sudah disetujui lalu dibatalkan Admin SDM (PRD-001 §13.5) dikabarkan ke pegawainya, termasuk bila tanggalnya sudah lewat, karena jatahnya berubah. Alasannya hanya di halaman Cuti saya.
- Belum termasuk: setoran tabungan.

### 7.3 Rincian NT-3 [ASUMSI]

Enam jenis baru, masing-masing punya sakelar HP dan email sendiri:

| Jenis                                           | Penerima                                                                                                                       |
| ----------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| Komplain mitra perlu diperiksa                  | Pemegang izin menangani komplain di lembaga itu, selain pelapornya                                                             |
| Komplain untuk usaha saya                       | Penanggung jawab mitra yang masih aktif. Pegawai mitra tidak, karena halaman komplain tidak dibuka untuk mereka (PRD-015 §6.3) |
| Komplain saya ditanggapi; Komplain saya ditolak | Pelapor: orang tua/wali atau petugas yang mencatatnya                                                                          |
| Penarikan dibayar                               | Penanggung jawab mitra, saat uangnya keluar dari kas                                                                           |
| Pengingat konfirmasi uang diterima              | Penanggung jawab mitra, sekali, 3 hari setelah dibayar bila belum dijawab (PRD-015 §7.4)                                       |
| Uang penarikan belum diterima mitra             | Pengelola penarikan di lembaga itu, tanpa alasannya (PRD-015 §7.4)                                                             |
| Anak tidak hadir                                | Orang tua/wali tercatat                                                                                                        |

**Mitra**

- Kabar ke mitra tidak menyebut pelapor maupun santrinya (PRD-015 §8a). Uraian, tanggapan, dan alasan penolakan hanya dibaca di aplikasi.
- Komplain yang ditutup tidak dikabarkan, karena tidak ada di §6.
- Settlement yang pembayarannya dibatalkan lalu dibayar lagi dikabarkan lagi.

**Anak tidak hadir**

- Berlaku untuk **sakit, izin, dan alpa**. Statusnya ada di lonceng dan email; keterangan guru tidak.
- Hanya dari presensi yang **disimpan guru atau operator**. Alpa bawaan kios (PRD-009 OD-KR-1) belum diperiksa siapa pun, jadi tidak dikabarkan. Akibatnya, bila guru tidak menyimpan presensi hari itu, orang tua tidak mendapat kabar.
- Dikirim **15 menit** sesudah disimpan, dengan status terakhir. Salah pencet yang segera dikoreksi tidak sampai ke orang tua.
- Paling banyak **satu kabar per anak per hari per lembaga**, juga pada presensi per pertemuan. Koreksi sesudah kabar terkirim tidak mengirim kabar baru; halaman presensi selalu menampilkan status terbaru.
- Hanya untuk tanggal **7 hari terakhir**, supaya pengisian presensi lama tidak mengirim kabar basi.
- Presensi asrama tidak termasuk.

## 8. Keputusan

| ID       | Pertanyaan                                               | Keputusan owner 2026-12-30                                |
| -------- | -------------------------------------------------------- | --------------------------------------------------------- |
| OD-NT-01 | Web Push (PWA) atau aplikasi Play Store/App Store?       | Web Push                                                  |
| OD-NT-02 | Daftar kejadian dan urutannya?                           | Sesuai §6: NT-2 Keuangan & HR, lalu NT-3 Mitra & Akademik |
| OD-NT-03 | Perlu kotak notifikasi (ikon lonceng) di dalam aplikasi? | Ya, masuk NT-1                                            |

## 9. Di luar ruang lingkup

Aplikasi native, pemakaian offline, pengumuman massal, dan jadwal jam tenang.
