# Notifikasi WhatsApp lewat Kapso — panduan penyiapan

- **Untuk:** PRD-010 §12 (DM-16) dan §13 (DM-17: WA Web lewat WAHA sebagai jalur utama, Kapso cadangan — lihat §8). Aplikasi sudah siap; pengiriman sungguhan menyala setelah langkah di bawah selesai.
- **Penyedia:** Kapso (mitra resmi Meta). API-nya berformat WhatsApp Cloud API, jadi bisa pindah ke Meta langsung dengan mengganti `KAPSO_BASE_URL` dan kunci.
- **Biaya:** paket Kapso (Free: 2.000 pesan/bulan; Pro: $25/bulan untuk 100.000 pesan) **ditambah** tarif template Meta per pesan yang ditagih Meta langsung ke akun Meta Business. Utility ke nomor Indonesia ±Rp 357/pesan (tarif 1 Okt 2026, bisa berubah tiap kuartal). Cek harga terbaru di situs Kapso dan Meta sebelum memilih paket.

Langkah di dashboard Kapso/Meta bisa berubah tampilannya. Bila berbeda, ikuti dokumentasi Kapso (`docs.kapso.ai`) untuk langkah yang sama.

## 1. Akun & nomor

1. Daftar di Kapso, buat satu **project** untuk EduCore.
2. Siapkan **nomor khusus** yang belum/tidak dipakai di aplikasi WhatsApp HP (nomor yang sudah dipakai di HP harus dihapus dari aplikasi dulu).
3. Hubungkan nomor itu ke project Kapso (alur pendaftaran Meta di dalam Kapso). Isi **nama tampilan** yayasan, mis. "Info Asrama Yayasan …".
4. Selesaikan **verifikasi bisnis** di Meta Business Manager (akta/NIB yayasan). Tanpa verifikasi, jumlah penerima per hari dibatasi kecil.
5. Isi **metode pembayaran** di Meta Business (untuk tarif template Meta).

## 2. Template (ajukan 8 template ini)

**Cara tercepat (DM-16b):** isi `KAPSO_BUSINESS_ACCOUNT_ID` (WABA ID) di `.env`, `config:clear`, lalu:

```bash
php artisan whatsapp:templates            # cek status 8 template di Meta
php artisan whatsapp:templates --ajukan   # ajukan yang belum ada (teks persis seperti tabel di bawah)
```

Atau ajukan manual di dashboard Kapso/WhatsApp Manager dengan teks berikut.

Semua: kategori **UTILITY**, bahasa **Indonesian (`id`)**, parameter **berurutan** `{{1}}`, `{{2}}`, …. Nama template harus **persis** seperti di bawah (huruf kecil, garis bawah). Contoh nilai diisi saat pengajuan agar Meta cepat menyetujui.

| Nama                                | Isi (body)                                                                                                                                                                          | Contoh nilai                                                                                      |
| ----------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------- |
| `educore_izin_menunggu`             | Pemberitahuan asrama: {{1}} untuk {{2}} ({{3}}, kamar {{4}}) menunggu persetujuan Anda. Rencana keluar {{5}}, wajib kembali {{6}}. Silakan buka menu Asrama → Perizinan di EduCore. | Izin keluar · Ahmad · Asrama Putra Unit 1 · A-101 · 1 Desember 2026 10.00 · 1 Desember 2026 13.00 |
| `educore_mutasi_menunggu`           | Pemberitahuan asrama: {{1}} diajukan pindah dari kamar {{2}} ke {{3}}, kamar {{4}}. Silakan buka menu Asrama → Mutasi di EduCore.                                                   | Ahmad · A-101 · Asrama Putra Unit 1 · A-102                                                       |
| `educore_kelebihan_muatan_menunggu` | Pemberitahuan asrama: {{1}} diajukan tinggal melebihi kapasitas di {{2}}, kamar {{3}}, sampai {{4}}. Silakan buka menu Asrama → Kelebihan muatan di EduCore.                        | Ahmad · Asrama Putra Unit 1 · A-102 · 15 Desember 2026                                            |
| `educore_santri_terlambat`          | Pemberitahuan asrama: {{1}} ({{2}}, kamar {{3}}) belum kembali dari {{4}}. Wajib kembali {{5}}. Silakan cek menu Asrama → Perizinan di EduCore.                                     | Ahmad · Asrama Putra Unit 1 · A-101 · izin keluar · 1 Desember 2026 13.00                         |
| `educore_izin_anak_disetujui`       | Kabar dari asrama: {{1}} untuk {{2}} dari {{3}} sudah disetujui. Rencana keluar {{4}}, wajib kembali {{5}}. Balas BERHENTI bila tidak ingin menerima pesan ini.                     | Izin pulang · Ahmad · Asrama Putra Unit 1 · 1 Desember 2026 10.00 · 3 Desember 2026 17.00         |
| `educore_izin_anak_berangkat`       | Kabar dari asrama: {{1}} berangkat dari {{2}} pada {{3}} ({{4}}). Wajib kembali {{5}}. Balas BERHENTI bila tidak ingin menerima pesan ini.                                          | Ahmad · Asrama Putra Unit 1 · 1 Desember 2026 10.05 · izin keluar · 1 Desember 2026 13.00         |
| `educore_izin_anak_kembali`         | Kabar dari asrama: {{1}} sudah kembali ke {{2}} pada {{3}}. Balas BERHENTI bila tidak ingin menerima pesan ini.                                                                     | Ahmad · Asrama Putra Unit 1 · 1 Desember 2026 12.15                                               |
| `educore_pelanggaran_anak`          | Kabar dari asrama: pada {{1}}, {{2}} tercatat melanggar aturan {{3}}: {{4}} ({{5}} poin). Total poin tahun ajaran {{6}}: {{7}}. Balas BERHENTI bila tidak ingin menerima pesan ini. | 1 Desember 2026 · Ahmad · Asrama Putra Unit 1 · Terlambat kembali · 5 · 2026/2027 · 15            |

- Teks template boleh disesuaikan (mis. nama yayasan), **asal jumlah & urutan parameter sama**. Template tidak boleh diawali/diakhiri parameter.
- Bila Meta menggolongkan template sebagai MARKETING, ajukan ulang dengan kalimat yang lebih "pemberitahuan" (bukan promosi) — tarif marketing lebih mahal.
- Template yang belum disetujui → pesan berstatus **GAGAL** dengan galat dari Kapso; email tetap terkirim.

## 3. Kunci di `.env` server

```dotenv
KAPSO_API_KEY=        # Project → API keys
KAPSO_PHONE_NUMBER_ID= # ID nomor WhatsApp yang terhubung (bukan nomor HP-nya)
KAPSO_WEBHOOK_SECRET= # kunci rahasia webhook (langkah 4)
KAPSO_BUSINESS_ACCOUNT_ID= # WABA ID, hanya untuk whatsapp:templates
WHATSAPP_PRICE_PER_MESSAGE=357 # perkiraan biaya per pesan di halaman Pemantauan WhatsApp
```

Lalu `php artisan config:clear` (Docker: `docker exec educore-app php artisan config:clear`). **Jangan pernah commit kunci ini.** Kosong = WhatsApp nonaktif (pesan tercatat NONAKTIF, aplikasi tetap jalan).

## 4. Webhook (status pesan & balasan BERHENTI)

Di Kapso, buat **webhook nomor WhatsApp** (jenis Kapso, bukan Meta):

- URL: `https://<domain>/webhook/kapso` (wajib https, sama dengan `APP_URL`).
- Event: `whatsapp.message.sent`, `whatsapp.message.delivered`, `whatsapp.message.read`, `whatsapp.message.failed`, `whatsapp.message.received`.
- Kunci rahasia: isi sama dengan `KAPSO_WEBHOOK_SECRET`.
- Matikan buffering pesan masuk (tidak diperlukan; bila aktif tetap didukung).

Tanpa webhook, pesan tetap terkirim, tetapi status berhenti di TERKIRIM dan balasan BERHENTI tidak tercatat.

## 5. Persetujuan penerima

- **Orang tua/wali:** Operator Akademik/Admin Yayasan membuka detail siswa → tab **Orang tua/wali** → **Catat persetujuan** (hanya bila orang tua sudah menyatakan bersedia, mis. di formulir pendaftaran). Nomor HP harus terisi.
- **Petugas & orang tua berakun:** Pengaturan → **Notifikasi** → **Terima lewat WhatsApp**; sakelar per jenis untuk Email dan WhatsApp.
- Balasan **BERHENTI** atau **STOP** dari nomor itu mencabut persetujuan otomatis.

## 6. Uji

0. Uji kirim cepat tanpa alur aplikasi: `php artisan whatsapp:test 08xxxxxxxxxx` (template bawaan `educore_izin_anak_kembali`, pilih lain dengan `--template=`). Galat dari Kapso ditampilkan apa adanya.
1. Pastikan cron `schedule:run` berjalan (README §7.5, Docker §7.7) — pesan WhatsApp dikirim lewat antrean yang sama dengan email.
2. Catat persetujuan untuk nomor Anda sendiri (sebagai orang tua uji atau lewat Pengaturan).
3. Lakukan aksi pemicu (mis. setujui izin santri), tunggu ±1 menit.
4. Cek tabel `whatsapp_messages` (status ANTRE → TERKIRIM → DITERIMA/DIBACA, atau GAGAL + galat). Pesan gagal karena antrean bermasalah: `php artisan queue:retry all`.

## 7. Pemantauan & batas biaya (DM-16b)

- **Pengaturan → Pemantauan WhatsApp** (Admin Yayasan): pemakaian bulan ini vs batas, perkiraan biaya, jumlah per status & jenis, pesan gagal/terkena batas + **Kirim ulang**.
- **Batas pesan per bulan** diatur di halaman itu (kosong = tanpa batas). Lewat batas: pesan WhatsApp dicatat "Terkena batas" dan tidak dikirim; email tetap. Kartu Beranda muncul saat pemakaian ≥ 80% dan saat batas tercapai.
- Catatan pesan dihapus otomatis setelah 180 hari (`notifications:prune-whatsapp`).

**Ingat:** setiap mengubah `.env` di server, jalankan `php artisan config:clear` (Docker: `docker exec educore-app php artisan config:clear`). Galat Kapso "Authorization header missing" biasanya berarti config lama masih ter-cache.

## 8. WA Web lewat WAHA sebagai jalur utama (DM-17)

Sejak DM-17 setiap pesan dikirim lewat **WA Web (WAHA)** dulu. Bila WA Web gagal (sesi terputus, galat kirim, WhatsApp melaporkan ERROR, atau batas harian tercapai), pesan otomatis dikirim lewat **Kapso** dengan template yang sama. Kosongkan `WAHA_BASE_URL` untuk kembali ke Kapso saja.

**Risiko:** WA Web tidak resmi dan nomornya bisa diblokir permanen. Pakai **nomor khusus EduCore** yang siap hilang, ganti nama profilnya menjadi nama yayasan, dan biarkan HP-nya sesekali online.

1. **Container WAHA terpisah** di network Docker yang sama dengan EduCore (mis. `waha-educore`, port host `127.0.0.1:3001`, network `educore_default`), sesi bernama `educore` berstatus **WORKING**. Jangan buka port WAHA ke internet; dashboard WAHA lewat Cloudflare Zero Trust wajib dilindungi Access.
    - Compose di server: `/home/emsabah/waha-educore/docker-compose.yml`, data sesi di folder `sessions/` (di-mount ke `/app/.sessions`).
    - **Mesin `GOWS`** (`WHATSAPP_DEFAULT_ENGINE=GOWS`): tanpa Chrome, tidak rusak saat tampilan WhatsApp Web berubah. Dipakai sejak 2026-12-12; sebelumnya WEBJS (lihat §8.1).
    - `WHATSAPP_SWAGGER_PASSWORD` (dan kunci WAHA lain) **disimpan** di compose/`.env` WAHA; bila kosong WAHA membuat nilai acak baru setiap start.
    - `shm_size: 1gb` (hanya berpengaruh bila kembali ke WEBJS).
2. **`.env` EduCore** (lalu `docker exec educore-app php artisan config:clear`):
    ```
    WAHA_BASE_URL=http://waha-educore:3000
    WAHA_API_KEY=<WAHA_API_KEY dari .env container WAHA>
    WAHA_SESSION=educore
    WAHA_WEBHOOK_SECRET=<string acak panjang, mis. openssl rand -hex 32>
    ```
3. **Webhook sesi WAHA** (dashboard WAHA → sesi `educore` → Configuration → Webhooks, lalu restart sesi):
    - URL: `http://educore-web/webhook/waha` (nama container nginx EduCore; lewat network Docker, tidak lewat internet).
    - Events: `message`, `message.ack`.
    - HMAC key: sama persis dengan `WAHA_WEBHOOK_SECRET`.
    - Cek jalur: `docker exec educore-app curl -s -o /dev/null -w "%{http_code}\n" -X POST http://educore-web/webhook/waha` harus menjawab **401** (tanpa tanda tangan ditolak — berarti alamatnya benar).
4. **Uji:** `docker exec educore-app php artisan whatsapp:test 08xxxxxxxxxx` (otomatis: WA Web dulu, Kapso bila gagal). Paksa saluran dengan `--saluran=waweb` atau `--saluran=kapso`.
5. **Pemantauan WhatsApp** menampilkan status sesi WA Web, pemakaian harian, jumlah per saluran, dan pesan yang dialihkan ke Kapso. Kartu Beranda **Sesi WA Web terputus** muncul bila sesi tidak WORKING.

Aturan pengaman (PRD-010 OD-DA-42 s.d. OD-DA-44):

- **Batas harian WA Web** bawaan 150 pesan, diubah di Pemantauan WhatsApp (tombol **Batas harian**). Sesudah tercapai, pesan hari itu lewat Kapso.
- **Jeda acak 5–15 detik** antar pesan WA Web (otomatis; antrean scheduler tetap tiap menit).
- **Batas bulanan** (§7) menghitung semua pesan, WA Web maupun Kapso. Perkiraan biaya hanya menghitung pesan Kapso.
- Balasan **BERHENTI** ke nomor WA Web juga mencabut persetujuan; pengirim beralamat `…@lid` diterjemahkan ke nomor HP lewat WAHA.

### 8.1 Sesi WA Web gagal terus (pemulihan)

Kejadian 2026-12-12: sesi FAILED terus walau container di-restart. Log WEBJS `Waiting failed: 30000ms exceeded` (`whatsapp-web.js … inject`), lalu sesudah image diperbarui scan QR diterima tetapi `Failed to re-inject after navigation auth timeout` → logout. Penyebab: mesin WEBJS tertinggal dari perubahan WhatsApp Web. Selama sesi tidak WORKING, pesan otomatis lewat Kapso (berbayar).

1. Cek server sehat (hanya membaca): `free -m`, `df -h /`, `docker inspect waha-educore --format 'OOM={{.State.OOMKilled}}'`, `docker logs --tail 80 waha-educore`.
2. Cadangkan sesi: `cd /home/emsabah/waha-educore && sudo tar czf ~/backup-waha-sessions-$(date +%F-%H%M).tgz sessions`.
3. Perbarui image & buat ulang container: `docker pull devlikeapro/waha:latest && docker compose up -d waha-educore`. Container `waha` milik layanan lain tidak ikut berubah.
4. Bila masih gagal: di HP nomor EduCore hapus sesi lama di **Perangkat tertaut**, lalu pakai mesin **GOWS**. Data sesi disimpan per mesin, jadi di dashboard WAHA buat ulang sesi bernama **`educore`** (sama dengan nilai `WAHA_SESSION`), isi webhook seperti langkah 3 di atas, Start, scan QR **dari dashboard** (bukan dari terminal).
5. Uji `whatsapp:test … --saluran=waweb`; galat `Session "educore" does not exist` berarti sesi belum dibuat atau namanya beda. Pastikan di Pemantauan WhatsApp sesi WORKING dan pesan uji naik ke Diterima/Dibaca (webhook terbaca).
6. Kembali ke WEBJS: hapus baris `WHATSAPP_DEFAULT_ENGINE`, `docker compose up -d waha-educore` (sesi WEBJS lama masih di `sessions/webjs`).
