# PRD-015 — Modul Mitra (Pengelola Usaha di Pesantren)

- **Versi:** 0.8 (2026-12-29: MT-2 selesai; MT-3 dibangun, rincian §8b)
- **Versi sebelumnya:** 0.7 (OD-MT-10 diputuskan; rincian MT-2 §7.1), 0.6 (MT-1b dibangun; rincian akun §6.2), 0.5 (MT-1a dibangun; nama izin disesuaikan format katalog, §9; rincian data §5), 0.4 (OD-MT-09 kedudukan mitra di tingkat yayasan; aturan lihat per lembaga, §9), 0.3 (OD-MT-08 diputuskan; disetujui owner), 0.2 (OD-MT-06 diputuskan; komplain kinerja mitra, §8a), 0.1 (draf pertama)
- **Status:** **DISETUJUI (2026-12-27)**. Pembangunan dimulai 2026-12-28 [OWNER]. MT-1a (`110b5f6`) dan MT-1b (`8b92c47`) selesai, terpasang di server 2026-12-29. MT-2 selesai (`3336446`), terpasang di server 2026-12-29. MT-3 selesai (`eaadffd`, diuji owner 2026-12-30).
- **Bergantung pada:** PRD-000 (akun, akses, audit), PRD-004 (kas, pengeluaran), PRD-007 (pembukuan), ADR-001
- **Dipakai oleh:** PRD-014 (Laundry); nanti Kantin/Edumart (PRD sendiri)

Label: **[OWNER]** = keputusan owner · **[ASUMSI]** = usulan, perlu persetujuan.

> "Mitra" di sini = pihak luar yang mengelola usaha di pesantren. Berbeda dengan "aplikasi mitra" di PRD-011.

---

## 1. Tujuan

1. Mitra tercatat sebagai pihak luar, bukan pegawai.
2. Uang dari santri masuk ke pesantren; hak mitra dihitung lalu dibayarkan dari kas pesantren.
3. Mitra dan pegawainya bisa login, dan **tidak bisa melihat data mitra lain**.
4. Satu cara kerja dipakai semua jenis usaha: laundry sekarang, kantin/Edumart nanti.

## 2. Keputusan owner (2026-12-27)

| ID       | Topik                   | Keputusan                                                                                                                                                                     |
| -------- | ----------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-MT-01 | Kedudukan               | Mitra **bukan pegawai**; ia mengelola usahanya dan pegawainya sendiri [OWNER]                                                                                                 |
| OD-MT-02 | Batas kas               | Uang santri masuk pesantren, lalu hak mitra dibayarkan. **Gaji pegawai dan belanja mitra di luar Educore** [OWNER]                                                            |
| OD-MT-03 | Modul bersama           | Data mitra, hak, settlement, dan utang mitra dipisah dari Laundry [OWNER]                                                                                                     |
| OD-MT-04 | Login                   | Mitra dan pegawainya **perlu login**, terisolasi satu sama lain [OWNER]                                                                                                       |
| OD-MT-05 | Pembayaran              | Lewat pengajuan dan persetujuan Pengeluaran (sama dengan OD-LD-03) [OWNER]                                                                                                    |
| OD-MT-06 | Akun pegawai mitra      | **Dibuat mitra sendiri**; pesantren tidak ikut mengatur pegawai mitra [OWNER]                                                                                                 |
| OD-MT-07 | Pengawasan              | Pesantren hanya menangani **komplain kinerja mitra** dari santri, pengurus pesantren, dan orang tua/wali [OWNER]; alurnya di §8a                                              |
| OD-MT-08 | Jalur komplain          | Masuk ke **pesantren dulu**, baru diteruskan ke mitra [OWNER]                                                                                                                 |
| OD-MT-09 | Tingkat mitra           | Mitra berada **di bawah yayasan**, tidak terikat satu lembaga. Tempat usaha, tarif, tagihan, dan settlement tetap **per lembaga** [OWNER]                                     |
| OD-MT-10 | Tagihan dibayar di muka | Hak mitra baru bisa dibayarkan **mulai tanggal 1 bulan tagihannya**, supaya pesantren tidak telanjur membayar mitra bila santri berhenti atau ganti mitra [OWNER, 2026-12-29] |

## 3. Batas modul [ASUMSI]

```text
Partner (Mitra) → Core, kontrak Finance
Laundry         → Core, kontrak Academic, Finance, Partner
Kantin/Edumart  → menyusul, pola sama
```

- Nama kode `modules/Partner`, label UI **Mitra**.
- Finance tidak bergantung pada Partner; Partner tidak bergantung pada Laundry. Dijaga arch test.
- Modul usaha melaporkan hak mitra lewat kontrak Partner. Partner tidak perlu tahu isi usahanya.

## 4. Data [ASUMSI]

Semua tabel memakai UUIDv7 dan `tenant_id`.

Mitra **bukan node pohon lembaga** (PRD-000 §4): bukan LEMBAGA, UNIT, atau BIRO, sehingga tidak punya kas, siswa, atau pegawai HR, dan tidak mewarisi hak lihat dari pohon. Hubungannya dengan lembaga hanya lewat `pt_partner_units`.

| Tabel                 | Isi                                                                                                                        |
| --------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| `pt_partners`         | Nama usaha, nama penanggung jawab, No HP, bank, nomor rekening, pemilik rekening; alamat, email, catatan (opsional); aktif |
| `pt_partner_units`    | Mitra × jenis usaha (`LAUNDRY`) × lembaga; aktif. Satu mitra boleh punya beberapa                                          |
| `pt_partner_members`  | Mitra × keanggotaan orang; peran `PENANGGUNG_JAWAB` atau `PEGAWAI`; tanggal mulai dan selesai                              |
| `pt_entitlements`     | Hak mitra: mitra, lembaga, jenis usaha, rujukan sumber, uraian, bruto, fee, hak bersih, tanggal                            |
| `pt_settlements`      | Nomor, mitra, lembaga, cutoff, total, status, rujukan pengajuan pengeluaran                                                |
| `pt_settlement_items` | Settlement × hak mitra                                                                                                     |

Pengaman database: satu sumber = satu hak; hak bersih = bruto − fee dan tidak negatif; satu hak paling banyak di satu settlement aktif; satu orang paling banyak aktif di satu mitra.

## 5. Data mitra

1. Mitra tidak dihapus, hanya dinonaktifkan. Ditolak bila masih punya settlement yang belum selesai atau usahanya masih punya peserta [ASUMSI].
2. **Rekening hanya diubah petugas pesantren**, bukan oleh mitra, dan perubahannya tercatat di audit tanpa nomornya. Alasannya: ini tujuan transfer uang, sehingga rawan disalahgunakan [ASUMSI].
3. Nomor rekening tampil tersamar (`****1234`) kecuali bagi pengelola settlement [ASUMSI]. Pada MT-1a nomor lengkap hanya tampil bagi pengelola data mitra, karena dibutuhkan form Ubah; izin settlement menyusul di MT-2.
4. Nama usaha tidak boleh ganda dalam satu yayasan (huruf besar/kecil dianggap sama) [ASUMSI].
5. Tempat usaha hanya bisa di node **LEMBAGA** yang aktif, karena tagihan dan kas hanya ada di sana. Satu mitra tidak bisa punya jenis usaha yang sama dua kali di satu lembaga; tempat usaha dinonaktifkan, tidak dihapus [ASUMSI].
6. Penolakan pada butir 1 dipasang saat datanya ada: peserta di LD-1 (dibangun; berlaku juga untuk tempat usaha), settlement di MT-2.

## 6. Akun dan isolasi (OD-MT-04)

### 6.1 Cara kerja [ASUMSI]

- Akun mitra = orang + akun + keanggotaan yayasan (PRD-000 §5) yang ditautkan ke satu mitra. **Tidak masuk data pegawai/HR.**
- Hak akses muncul **dari tautan mitra, bukan role**; polanya sama dengan wali kamar (PRD-008 §6). Karena tidak punya role atau penugasan, mitra tidak bisa membuka menu Akademik, Keuangan, Asrama, Sarpras, atau HR.
- Mitra hanya mendapat menu **Usaha saya**.
- Id mitra selalu diambil server dari akun yang login, tidak dari alamat atau isian browser. Data mitra lain → **404**.
- Tautan diakhiri atau mitra dinonaktifkan → akses hilang di permintaan berikutnya. Akun login tetap diatur terpisah.
- Orang yang juga pegawai atau orang tua memakai akun yang sama; menu lamanya tidak berubah.

### 6.2 Siapa membuat akun

Aturan lama: hanya Admin Yayasan yang mengelola akun (OD-21), dan akun petugas hanya dari data pegawai (OD-22). Keduanya diperluas untuk mitra (OD-MT-06):

| Akun                   | Dibuat oleh                                                |
| ---------------------- | ---------------------------------------------------------- |
| Penanggung jawab mitra | Admin Yayasan [ASUMSI]                                     |
| Pegawai mitra          | Penanggung jawab, **hanya untuk mitranya sendiri** [OWNER] |

- Kata sandi sementara tampil sekali dan wajib diganti (PRD-000 §4.7).
- Penanggung jawab bisa menambah, mengakhiri, dan mengatur ulang sandi pegawainya. Ia tidak bisa mencari orang lain di yayasan. Bila orangnya sudah punya akun, tautannya dibuat Admin Yayasan.
- Atur ulang sandi oleh penanggung jawab hanya untuk akun yang ia buat dan yang tidak punya hak lain di Educore.

Rincian MT-1b [ASUMSI]:

- Isian akun baru hanya nama dan username. Bagian Akun mitra hanya tampil bagi Admin Yayasan, bukan Admin Keuangan.
- Tautkan akun yang ada: Admin Yayasan mengetik username atau email persis, lalu memilih perannya. Tidak ada pencarian nama.
- Satu mitra boleh punya lebih dari satu penanggung jawab. Penanggung jawab tidak bisa mengatur sesama penanggung jawab.
- Orang yang sudah diakhiri bisa dipasang lagi oleh Admin Yayasan lewat Tautkan akun yang ada.
- Orang tua yang juga orang mitra: sandinya hanya bisa diatur Admin Yayasan, tidak lagi dari halaman siswa.

### 6.3 Isi "Usaha saya"

| Isi                                                   | Penanggung jawab      | Pegawai |
| ----------------------------------------------------- | --------------------- | ------- |
| Data usaha dan daftar pegawai                         | Lihat; kelola pegawai | –       |
| Data operasional usahanya (untuk laundry: PRD-014 §9) | Lihat                 | Lihat   |
| Hak mitra dan settlement                              | Lihat                 | –       |
| Komplain yang diteruskan (§8a)                        | Lihat dan tanggapi    | –       |

Data santri yang tampil dibatasi pada yang diperlukan usaha itu. No HP, alamat, NIK, data orang tua, dan tunggakan lain **tidak pernah** tampil.

## 7. Hak mitra dan settlement

```text
Hak tercatat → masuk settlement: MENUNGGU → DISETUJUI → DIBAYAR
                                     └─ ditolak / dibatalkan → DIBATALKAN, haknya bebas lagi
```

1. Modul usaha mencatat hak sesudah uangnya diterima pesantren. Untuk laundry: tagihannya lunas.
2. Settlement dibuat per mitra per lembaga sampai tanggal cutoff; boleh memuat beberapa jenis usaha, dengan subtotal per usaha [ASUMSI].
3. Ada pratinjau; kosong → tidak bisa dibuat. Nomor `SET-YYYYMM-000012`, urut per yayasan per bulan [ASUMSI].
4. Menyimpan settlement otomatis membuat **pengajuan pengeluaran** di kas lembaga itu. Persetujuan mengikuti PRD-004 §14 dan §16.
5. Disetujui **penuh atau ditolak**; jumlahnya tidak bisa dikurangi supaya cocok dengan rinciannya [ASUMSI].
6. Direalisasi bendahara → **DIBAYAR**. Realisasi dibatalkan → kembali **DISETUJUI**.
7. **Kuitansi santri dibatalkan**: haknya ditarik bila belum masuk settlement. Bila sudah, pembatalan ditolak dengan urutan: batalkan realisasi → batalkan settlement → batalkan kuitansi [ASUMSI].
8. Jadwal bebas; disarankan mingguan.

### 7.1 Rincian MT-2 [ASUMSI kecuali disebut]

- Hak bisa dibayarkan sejak tanggal lunas atau tanggal 1 bulan tagihan, mana yang lebih akhir (OD-MT-10) [OWNER]. Tanggal cutoff tidak boleh melewati hari ini.
- Santri berhenti sesudah membayar di muka: hak untuk bulan yang tidak diikuti **ditahan**. Uangnya dikembalikan lewat pembatalan kuitansi, lalu tagihannya dibatalkan; utang mitranya ikut terbalik. Santri ikut lagi → haknya hidup kembali.
- Ganti mitra tidak mengubah hak yang sudah masuk settlement aktif.
- Tagihan Rp 0 karena potongan penuh tetap menimbulkan hak mitra (OD-LD-04). Fee = tarif → tidak ada hak.
- Status settlement mengikuti pengajuan pengeluarannya; tidak bisa diubah langsung. Settlement bisa dibatalkan selama uangnya belum keluar, dengan alasan 5–200 karakter.
- Pembuat settlement tidak bisa menyetujui pengajuannya sendiri (PRD-004 §14).
- Mitra dan tempat usaha dengan settlement yang belum selesai tidak bisa dinonaktifkan. Mitra nonaktif yang masih punya hak tetap bisa dibayar.
- Penanggung jawab mitra melihat tarif, fee, haknya, dan nama santrinya, tetapi tidak melihat alasan pembatalan.
- Nomor rekening lengkap tampil di detail settlement bagi pengelola settlement.

## 8. Pembukuan [ASUMSI rincian]

- Akun baru **Utang mitra** (liabilitas), dipakai semua jenis usaha; rincian per mitra dibaca dari modul Mitra.
- Settlement dibayar: Dr Utang mitra / Cr Kas atau bank.
- Kapan utang timbul diatur PRD tiap usaha (Laundry: PRD-014 §8).

## 8a. Komplain kinerja mitra (OD-MT-07) [ASUMSI alur]

```text
BARU → DITERUSKAN ke mitra → DITANGGAPI mitra → SELESAI (ditutup pesantren)
  └─ DITOLAK pesantren (alasan wajib)
```

1. Pelapor:

| Pelapor            | Cara                                                                             |
| ------------------ | -------------------------------------------------------------------------------- |
| Orang tua/wali     | Dari portal **Anak saya**, untuk mitra yang melayani anaknya                     |
| Pengurus pesantren | Dari halaman Komplain (`partner.complaints.create`)                              |
| Santri             | Dicatat pengurus atas nama santri, karena santri belum punya akun (PRD-002 §4.1) |

2. Isi: mitra, jenis usaha, santri terkait (opsional), uraian 10–500 karakter.
3. Pesantren memeriksa dulu, lalu meneruskan atau menolak. Mitra hanya melihat komplain yang diteruskan kepadanya, **tanpa nama pelapor**; nama santri terkait tampil bila memang diisi.
4. Pelapor melihat status dan tanggapannya. Komplain tidak bisa diubah atau dihapus.
5. Komplain tidak memotong hak mitra secara otomatis. Ringkasan jumlah per mitra per bulan menjadi bahan evaluasi.

Data: `pt_complaints` (mitra, jenis usaha, lembaga, pelapor, sumber, santri terkait, uraian, status, tanggapan, alasan tolak, penangan, waktu tiap langkah).

## 8b. Rincian MT-3 [ASUMSI]

- Wali bisa memilih mitra yang sedang melayani anaknya, atau yang berhenti melayani paling lama **30 hari** lalu.
- Komplain wali dan komplain atas nama santri selalu menyebut santrinya, dan namanya terlihat oleh mitra setelah diteruskan. Komplain pengurus boleh tanpa santri.
- Tanggapan mitra 10–500 karakter, sekali kirim, tidak bisa diubah. Alasan tolak 5–200 karakter dan terlihat oleh pelapor.
- Pesantren bisa menutup komplain yang sudah diteruskan walau mitra belum menanggapi, supaya tidak menggantung.
- Pencatat tanpa izin menangani (mis. Pengurus Asrama) hanya melihat komplain yang ia catat sendiri.
- Asal komplain (wali, pengurus, santri) juga tidak ditampilkan ke mitra, karena bisa mengungkap pelapornya.
- Ringkasan jumlah per mitra enam bulan terakhir tampil bagi penangani; yang ditolak tidak dihitung.
- Kartu Beranda **Komplain mitra perlu diperiksa** bagi penangani [OWNER, 2026-12-30].

## 9. Hak akses petugas pesantren [ASUMSI]

| Izin                         | Isi                                   | Role                                                               |
| ---------------------------- | ------------------------------------- | ------------------------------------------------------------------ |
| `partner.partners.view`      | Lihat mitra, hak, settlement          | Bendahara, Kepala Lembaga, Pimpinan, Admin Keuangan, Admin Yayasan |
| `partner.partners.manage`    | Kelola data mitra dan tempat usahanya | Admin Keuangan, Admin Yayasan                                      |
| `partner.settlements.manage` | Buat dan batalkan settlement          | Bendahara, Admin Keuangan, Admin Yayasan                           |
| `partner.complaints.create`  | Catat komplain, juga atas nama santri | Pengurus Asrama, Kepala Lembaga, Admin Yayasan                     |
| `partner.complaints.manage`  | Teruskan, tolak, tutup komplain       | Kepala Lembaga, Admin Yayasan                                      |

Akun penanggung jawab tetap hanya Admin Yayasan (OD-21). Di luar cakupan 404; tanpa izin 403.

**Siapa melihat mitra** [OWNER, 2026-12-27]:

- Petugas lembaga hanya melihat mitra yang punya usaha di lembaga dalam cakupannya, beserta hak dan settlement di lembaga itu saja.
- Data mitra dan tempat usahanya dikelola di tingkat Yayasan oleh Admin Keuangan dan Admin Yayasan.

Audit: `partner.partner_*`, `partner.unit_*`, `partner.member_*`, `partner.settlement_*`, `partner.complaint_*`, tanpa nomor rekening, isi alasan, dan uraian komplain.

## 10. Tahapan gabungan Mitra dan Laundry

| Urutan | Tahap     | Isi                                                  |
| ------ | --------- | ---------------------------------------------------- |
| 1      | **MT-1a** | Kerangka modul, izin, data mitra dan jenis usaha     |
| 2      | **MT-1b** | Akun mitra, pegawai mitra, isolasi, menu Usaha saya  |
| 3      | **LD-1**  | Peserta laundry, ganti mitra, impor                  |
| 4      | **LD-2**  | Tagihan khusus peserta, fee, jurnal tagihan          |
| 5      | **MT-2**  | Hak mitra, settlement, pengajuan pengeluaran, jurnal |
| 6      | **LD-3**  | Kartu Laundri dan laporan                            |
| 7      | **MT-3**  | Komplain kinerja mitra (§8a)                         |

## 11. Skenario uji wajib

| No.    | Skenario                                                            | Hasil                                                        |
| ------ | ------------------------------------------------------------------- | ------------------------------------------------------------ |
| MT-U1  | Mitra A membuka data, peserta, atau settlement Mitra B lewat alamat | 404                                                          |
| MT-U2  | Akun mitra membuka menu Akademik, Keuangan, Asrama, HR              | Ditolak                                                      |
| MT-U3  | Pegawai Mitra A membuka settlement mitranya                         | Ditolak                                                      |
| MT-U4  | Penanggung jawab A mengatur ulang sandi pegawai B                   | 404                                                          |
| MT-U5  | Tautan pegawai diakhiri saat ia sedang login                        | Permintaan berikutnya ditolak                                |
| MT-U6  | Mitra mencoba mengubah nomor rekeningnya                            | Ditolak                                                      |
| MT-U7  | Dua petugas membuat settlement mitra yang sama bersamaan            | Tidak ada hak yang masuk dua kali                            |
| MT-U8  | Pengajuan ditolak                                                   | Settlement batal; haknya bisa masuk settlement berikutnya    |
| MT-U9  | Batalkan kuitansi yang haknya ada di settlement aktif               | Ditolak dengan pesan urutannya                               |
| MT-U10 | Akun mitra dicari di daftar pegawai/HR                              | Tidak ada                                                    |
| MT-U11 | Arch test                                                           | Finance tidak memakai Partner; Partner tidak memakai Laundry |
| MT-U12 | Mitra membuka komplain yang belum diteruskan, atau milik mitra lain | 404                                                          |
| MT-U13 | Mitra membuka komplain yang diteruskan                              | Uraian tampil, nama pelapor tidak                            |
| MT-U14 | Orang tua mengirim komplain untuk santri yang bukan anaknya         | 404                                                          |
| MT-U15 | Bendahara KPS-3 membuka mitra yang melayani KPS-3 dan KPS-4         | Hanya hak dan settlement KPS-3 yang tampil                   |
| MT-U16 | Bendahara KPS-3 membuka mitra yang hanya melayani KPS-4             | 404                                                          |

## 12. Keputusan terbuka

Tidak ada. Butir berlabel [ASUMSI] disetujui bersama PRD ini.

## 13. Di luar ruang lingkup

Gaji, presensi, dan belanja mitra; pajak; sewa tempat; surat perjanjian; penjualan dan stok kantin/Edumart (PRD sendiri).

## 14. Dokumen lain yang perlu diperbarui bila disetujui

- **ADR-001 §2.2**: arah dependency Partner dan Laundry (§3).
- **PRD-000 §4.7**: OD-21 dan OD-22 diperluas untuk akun mitra (§6.2).
- **PRD-004**: pengajuan pengeluaran yang berasal dari settlement.
- **PRD-007**: akun Utang mitra.
- **STATUS**: tahapan §10 di Tugas berikutnya.
