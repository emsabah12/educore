# PRD-017 — Sesi Kasir (Buka dan Tutup Kas Harian)

- **Versi:** 1.2 (2026-12-31: TK-2 dibangun, rincian §10.2), 1.1 (2026-12-31: TK-1 dibangun, rincian §10.1), 1.0 (2026-12-31: disetujui owner), 0.1 (draf pertama)
- **Status:** **DISETUJUI** owner 2026-12-31. TK-1 selesai (`7059506`, diuji owner 2026-12-31). TK-2 selesai dibangun 2026-12-31, menunggu uji owner. Aturan jurnal selisih (OD-TK-04) belum dikonfirmasi akuntan.
- **Bergantung pada:** PRD-003 §16 (Kasir), PRD-004 (kas, pengeluaran), PRD-005 (tabungan), PRD-007 (pembukuan)
- **Dipakai oleh:** PRD-015 §7.2 (penarikan saldo mitra)
- **Asal:** permintaan owner 2026-12-31: "aturan saldo awal jaga, penerimaan dan pengeluaran kasir jadi bisa diaudit setiap hari".

Label: **[OWNER]** = keputusan owner · **[ASUMSI]** = usulan, perlu persetujuan.

## 1. Tujuan

Setiap hari bisa dijawab: kasir mulai dengan uang berapa, menerima dan mengeluarkan berapa, uang di laci seharusnya berapa, dan kenyataannya berapa.

## 2. Keputusan owner (2026-12-31)

| ID       | Topik           | Keputusan                                                                                                                                                 |
| -------- | --------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| OD-TK-01 | Orang           | Kasir **berbeda** dari bendahara [OWNER]                                                                                                                  |
| OD-TK-02 | Kontrol harian  | Ada saldo awal jaga, penerimaan, dan pengeluaran kasir yang bisa diaudit setiap hari [OWNER]                                                              |
| OD-TK-03 | Penarikan mitra | Kasir memeriksa rinciannya per santri dan mengeluarkan uangnya [OWNER]                                                                                    |
| OD-TK-04 | Selisih kas     | Kurang → beban **Selisih kas**; lebih → pendapatan **Selisih kas**; dijurnal saat bendahara menandai Diperiksa [OWNER]. Tunjukkan ke akuntan sebelum TK-2 |
| OD-TK-05 | Pemeriksa       | **Bendahara** memeriksa sesi kasir setiap hari [OWNER]                                                                                                    |

## 3. Keadaan sekarang (diperiksa di kode, 2026-12-31)

- Belum ada role Kasir. Halaman Kasir dipakai pemegang izin catat pembayaran (Bendahara, Admin Keuangan, Admin Yayasan).
- Tiap lembaga punya satu rekening **Kas tunai**. Tidak ada catatan uang mana yang dipegang siapa.
- Setoran dan penarikan tabungan dicatat di rekening **Titipan tabungan**, padahal uang tunainya masuk laci yang sama. Jadi saldo Kas tunai saja tidak bisa dipakai mencocokkan isi laci.

## 4. Alur [ASUMSI]

```text
Buka sesi (hitung modal awal) → terima & keluarkan tunai → tutup sesi (hitung fisik)
   → serahkan ke bendahara → bendahara menghitung ulang → DIPERIKSA
```

1. **Buka sesi**: kasir memilih lembaga dan mengisi modal awal yang diterima dari bendahara. Satu kasir punya paling banyak satu sesi terbuka per lembaga.
2. **Selama sesi**: setiap transaksi tunai kasir otomatis masuk sesinya. Tanpa sesi terbuka, kasir tidak bisa mencatat transaksi tunai.
3. **Tutup sesi**: kasir mengisi jumlah uang fisik per pecahan. Angka menurut sistem baru tampil **sesudah** hitungan disimpan, supaya hitungannya jujur.
4. **Selisih** bukan nol → alasan wajib diisi.
5. **Pemeriksaan**: bendahara menghitung uang yang diterima, lalu menandai **Diperiksa** atau mengembalikannya dengan catatan.
6. Sesi yang sudah ditutup tidak bisa diubah.

## 5. Rumus

| Bagian               | Isi                                                                              |
| -------------------- | -------------------------------------------------------------------------------- |
| Modal awal           | Dihitung kasir saat buka                                                         |
| + Penerimaan tunai   | Pembayaran siswa, setoran tabungan                                               |
| − Pengeluaran tunai  | Penarikan saldo mitra, pengeluaran lain yang sudah disetujui, penarikan tabungan |
| = Seharusnya di laci | Dihitung sistem                                                                  |
| Uang fisik           | Dihitung kasir saat tutup                                                        |
| **Selisih**          | Fisik − seharusnya                                                               |

Transfer, pembayaran online, dan bayar tagihan dari tabungan tampil terpisah dan **tidak** dihitung, karena uangnya tidak lewat laci.

Contoh: modal 1.000.000 + penerimaan 7.500.000 − penarikan mitra 2.400.000 = seharusnya 6.100.000. Fisik 6.090.000 → selisih **kurang 10.000**.

## 6. Aturan pengaman [ASUMSI]

- Transaksi tunai kasir selalu bertanggal hari itu. Tanggal mundur hanya lewat bendahara atau impor, dan tidak masuk sesi.
- Kasir hanya bisa membatalkan kuitansinya sendiri selama sesinya masih terbuka. Sesudah ditutup, pembatalan dilakukan bendahara dan tampil sebagai koreksi di laporan sesi itu.
- Pengeluaran tidak boleh melebihi uang di laci menurut sistem.
- Kasir hanya membayar pengajuan yang **sudah disetujui** (PRD-004 §14), dan tidak boleh membayar yang ia setujui sendiri.
- Bendahara tidak bisa memeriksa sesinya sendiri.
- Sesi yang belum ditutup sampai hari berganti: kasir harus menutupnya dulu sebelum mencatat transaksi baru, dan bendahara melihatnya di Beranda.
- Kewajiban membuka sesi **dinyalakan per lembaga**. Selama belum dinyalakan, cara kerja sekarang tidak berubah.

## 7. Pembukuan [ASUMSI]

- Modal awal dan penyerahan uang ke bendahara **tidak membuat jurnal**: uangnya tetap Kas tunai lembaga yang sama, hanya berpindah tangan.
- Setor ke bank tetap lewat Mutasi (PRD-004 §15).
- Selisih dicatat di sesi dan laporannya, lalu dijurnal menurut OD-TK-04.

## 8. Hak akses [ASUMSI]

| Izin                      | Isi                                                                               | Role                                                 |
| ------------------------- | --------------------------------------------------------------------------------- | ---------------------------------------------------- |
| `finance.cashier.operate` | Buka dan tutup sesi sendiri, bayarkan pengajuan yang sudah disetujui secara tunai | **Kasir** (role baru), Admin Keuangan, Admin Yayasan |
| `finance.cashier.verify`  | Lihat dan periksa sesi semua kasir di lembaganya                                  | Bendahara, Admin Keuangan, Admin Yayasan             |

Role **Kasir** juga mendapat: lihat tagihan, catat pembayaran siswa, lihat dan catat tabungan. Kasir **tidak** bisa mengajukan atau menyetujui pengeluaran, mengubah tarif dan tagihan, mencatat mutasi, atau membuka pembukuan.

Di luar cakupan 404; tanpa izin 403.

## 9. Halaman [ASUMSI]

- **Keuangan → Sesi kasir**: buka, isi berjalan, tutup; daftar sesi per tanggal dan kasir bagi pemeriksa.
- **Laporan harian kasir**: satu sesi satu lembar, berisi rumus §5, rincian transaksi, pecahan uang, selisih, serta tanda tangan kasir dan bendahara. Cetak dan unduh .xlsx.
- Beranda bendahara: sesi yang menunggu diperiksa atau lupa ditutup.

Audit: `finance.cashier_session_opened|closed|returned|verified`.

## 10. Tahapan

| Tahap    | Isi                                                         |
| -------- | ----------------------------------------------------------- |
| **TK-1** | Role Kasir, buka dan tutup sesi, transaksi tunai masuk sesi |
| **TK-2** | Pemeriksaan bendahara, laporan harian, kartu Beranda        |

Urutan gabungan dengan Mitra ada di PRD-015 §10.

### 10.1 Rincian TK-1 [ASUMSI]

- **Siapa yang terikat sesi**: petugas yang boleh mencatat pembayaran tetapi tidak boleh mengelola kas, yaitu role Kasir. Bendahara, Admin Keuangan, dan Admin Yayasan tidak wajib memakai sesi. Bila Admin membuka sesi, transaksi tunainya hari itu ikut masuk. Tunai yang dicatat bendahara tanpa sesi tidak tampil di sesi mana pun.
- Kewajibannya diatur di **Pengaturan keuangan → Sesi kasir**, per yayasan, jenjang, atau lembaga. Bawaan: tidak wajib.
- Transfer dan bayar dari tabungan tetap bisa dicatat tanpa sesi, karena tidak lewat laci. Pembayaran online tidak tampil di sesi, karena tidak dicatat kasir.
- **Impor pembayaran tidak dibuka untuk role Kasir**, karena bisa memuat tunai bertanggal mundur.
- Hitungan cocok → sesi langsung ditutup. Berbeda → isi alasan (5–200 karakter), atau **Lanjutkan sesi** untuk mencatat yang lupa lalu menghitung lagi. Hitungan pertama dan jumlah percobaannya tetap tersimpan dan terlihat.
- Selama uangnya dihitung, transaksi tunai dan pembatalan di sesi itu berhenti.
- Pesan "uang di laci tidak cukup" sengaja tidak menyebut jumlahnya.
- Membatalkan penerimaan tunai juga butuh uang di laci, karena uangnya dikembalikan. Batal realisasi pengeluaran hanya oleh pengelola kas; bila sesinya masih terbuka, uangnya kembali ke laci.
- Pengajuan yang siap dibayar tampil di halaman sesi kasir, jadi kasir tidak perlu membuka menu Pengeluaran. Yang menyetujui tidak bisa membayarnya dari sesi.
- Pecahan yang dihitung: Rp100.000 sampai Rp100. Alasan selisih tidak masuk audit.
- Pemegang izin periksa bisa melihat semua sesi di lembaganya.

### 10.2 Rincian TK-2 [ASUMSI]

```text
DITUTUP ("Menunggu diperiksa") → DIPERIKSA
        ⇅ DIKEMBALIKAN (kasir menghitung ulang)
```

- **Periksa**: bendahara mengisi jumlah uang yang ia terima, termasuk saldo awal. Bila berbeda dari hitungan kasir, catatan wajib diisi. **Hitungan bendahara yang dipakai** untuk selisih akhir.
- **Selisih akhir** = uang yang diterima − angka sistem **saat diperiksa**. Transaksi yang dibatalkan sesudah sesi ditutup sudah mengurangi buku kas, jadi tidak dibebankan lagi sebagai selisih. Halaman menampilkannya sebagai **Koreksi sesudah ditutup**. Batalkan transaksi yang salah **sebelum** menandai diperiksa.
- **Kembalikan**: catatan wajib. Kasir menghitung ulang per pecahan tanpa bisa menambah transaksi, dan boleh membuka sesi baru sementara itu. Sesi yang dikembalikan tampil di halaman Sesi kasir miliknya.
- **Buku kas**: selisih bukan nol menjadi satu baris di Kas tunai lembaga, bertanggal **hari pemeriksaan**, dengan kategori sistem **Selisih kas lebih** atau **Selisih kas kurang**. Baris ini tidak bisa dibatalkan dari buku kas. Ditolak bila membuat Kas tunai minus.
- **Jurnal** (OD-TK-04): kurang → Dr **5-9200 Beban selisih kas** / Cr Kas tunai; lebih → Dr Kas tunai / Cr **4-9200 Pendapatan selisih kas**.
- Sesi yang sudah diperiksa tidak bisa diubah. Bila kemudian ternyata ada kuitansi yang salah, batalkan kuitansinya lalu catat uang selisihnya sebagai pemasukan lain di Kas, supaya tidak terhitung dua kali.
- **Laporan harian kasir** (cetak A4 dan .xlsx) baru tersedia sesudah sesi ditutup, untuk kasirnya sendiri dan pemeriksa.
- **Saringan** bagi pemeriksa: tanggal, kasir, status; **Perlu ditindaklanjuti** = menunggu diperiksa atau lupa ditutup, kecuali sesi sendiri. Kartu Beranda memakai hitungan yang sama dan hanya tampil bila ada.

## 11. Skenario uji wajib

| No.    | Skenario                                                | Hasil                                        |
| ------ | ------------------------------------------------------- | -------------------------------------------- |
| TK-U1  | Kasir menerima tunai tanpa sesi terbuka                 | Ditolak dengan petunjuk membuka sesi         |
| TK-U2  | Contoh §5                                               | Selisih −10.000; alasan wajib                |
| TK-U3  | Pembayaran transfer dan online di tengah sesi           | Tampil terpisah, tidak dihitung              |
| TK-U4  | Setoran dan penarikan tabungan tunai                    | Ikut dihitung                                |
| TK-U5  | Kuitansi dibatalkan saat sesi terbuka                   | Penerimaan berkurang                         |
| TK-U6  | Kasir membatalkan kuitansi dari sesi yang sudah ditutup | Ditolak                                      |
| TK-U7  | Kasir membuka sesi kasir lain                           | 404                                          |
| TK-U8  | Bendahara memeriksa sesi miliknya sendiri               | Ditolak                                      |
| TK-U9  | Dua transaksi keluar bersamaan melebihi isi laci        | Salah satu ditolak                           |
| TK-U10 | Lembaga yang belum menyalakan kewajiban sesi            | Cara kerja lama tetap jalan                  |
| TK-U11 | Diperiksa dengan selisih kurang 10.000                  | Kas tunai −10.000; Beban selisih kas         |
| TK-U12 | Kuitansi ganda dibatalkan sebelum diperiksa             | Selisih akhir 0; tidak dijurnal              |
| TK-U13 | Bendahara mengembalikan sesi                            | Kasir menghitung ulang, tanpa transaksi baru |
| TK-U14 | Sesi yang sama diperiksa dua kali                       | Yang kedua ditolak                           |

## 12. Keputusan terbuka

Tidak ada. Butir berlabel [ASUMSI] disetujui bersama PRD ini.

## 13. Di luar ruang lingkup

Laci otomatis, mesin EDC, batas uang di laci, dan pergantian kasir di tengah sesi.
