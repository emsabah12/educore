# EduCore

Sistem informasi yayasan pendidikan (lembaga formal, pesantren, dan nonformal) berbasis **Laravel 13 + Inertia + React + PostgreSQL**, dengan arsitektur modular monolith sederhana.

- Arsitektur: [`docs/adr/ADR-001-rebuild-simplified-modular-monolith.md`](docs/adr/ADR-001-rebuild-simplified-modular-monolith.md)
- Kebutuhan pondasi: [`docs/prd/PRD-000-platform-foundation.md`](docs/prd/PRD-000-platform-foundation.md)
- Status & keputusan terbaru: [`docs/STATUS.md`](docs/STATUS.md)
- Backup & uji restore: [`docs/operations/BACKUP-RESTORE.md`](docs/operations/BACKUP-RESTORE.md)

---

## 1. Prasyarat

| Kebutuhan  | Versi                                                | Catatan                          |
| ---------- | ---------------------------------------------------- | -------------------------------- |
| PHP        | 8.4+ dengan `pdo_pgsql`, `pgsql`, `mbstring`, `intl` | Laragon: Menu → PHP → Extensions |
| PostgreSQL | 16                                                   | Sama dengan CI dan production    |
| Composer   | 2.x                                                  |                                  |
| Node.js    | 22.18 atau lebih baru                                | Syarat `vite-plus` 1.x           |
| Git        | terbaru                                              |                                  |

## 2. Instalasi untuk developer (Windows + Laragon)

Jalankan **satu perintah per baris** di terminal Laragon, dari `C:\laragon\www`.

```bash
git clone <url-repo> educore
cd educore
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Buat dua database (aplikasi dan test):

```bash
psql -U postgres -c "CREATE DATABASE educore;"
psql -U postgres -c "CREATE DATABASE educore_testing;"
```

Isi `.env` sesuai PostgreSQL Anda. Password yang berisi spasi atau karakter khusus wajib diberi tanda kutip:

```dotenv
APP_URL=http://educore.test
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=educore
DB_USERNAME=postgres
DB_PASSWORD="isi-password-anda"
AUDIT_RETENTION_DAYS=365
EDUCORE_TIMEZONE=Asia/Jakarta
```

Siapkan database dan aset:

```bash
php artisan migrate --seed
npm run build
```

`--seed` membuat katalog akses, pohon yayasan pertama (PRD-000 §4.3), isi awal Katalog SDM (PRD-001 §4.3), dan **akun uji** (hanya di `local`/`testing`, OD-10).

## 3. Menjalankan saat development

```bash
composer run dev
```

Buka `http://educore.test`. Semua akun uji memakai password **`password`**:

| Username          | Peran                                                    |
| ----------------- | -------------------------------------------------------- |
| `superadmin`      | Superadmin platform (tanpa data yayasan)                 |
| `admin.yayasan`   | Admin Yayasan — seluruh pohon, kelola lembaga, log audit |
| `pimpinan.ponpes` | Pimpinan Pondok Pesantren (lihat saja)                   |
| `kepala.unit1`    | Kepala Unit 1                                            |
| `kepala.smk`      | Kepala SMK Unit 3                                        |
| `guru`            | Staf di MA Unit 1 dan MDA Unit 1                         |
| `koordinator.mda` | Staf Biro Pendidikan + Koordinator semua MDA             |
| `penguji`         | Akun tanpa yayasan                                       |

## 4. Sebelum commit

```bash
composer lint
composer test
npm run types:check
npm run check:fix
```

`composer test` menjalankan Pint, Larastan level 7, dan seluruh test Pest di PostgreSQL. Test arsitektur (batas modul) dijalankan di proses terpisah karena memakai banyak memori (±400 MB) yang tidak dilepas sampai proses selesai.

## 5. Struktur proyek

```text
app/                    # shell Laravel (auth Fortify, middleware global)
modules/
├── Core/               # tenant, pohon lembaga, identitas, RBAC, aturan berjenjang, audit
├── HR/                 # kepegawaian
└── Academic/           # akademik
    ├── Domain/         # entitas & aturan bisnis
    ├── Application/    # use case / service
    ├── Contracts/      # interface publik untuk modul lain
    ├── Http/           # controller, routes.php
    └── Database/       # migrasi & seeder
resources/js/           # halaman & komponen React (Inertia)
scripts/backup/         # backup & uji restore (Linux .sh, Windows .ps1)
tests/                  # Pest: Architecture + Feature
docs/                   # PRD, ADR, STATUS, operasional (sumber kebenaran)
```

Aturan dependency: `Core → (tidak ada)`, `HR → Core`, `Academic → Core + kontrak publik HR`. Pelanggaran otomatis membuat test gagal.

## 6. Operasional

| Hal           | Cara                                                                                                                                                                                               | Acuan        |
| ------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------ |
| Health check  | `GET /up` → 200 bila aplikasi & database sehat; 500 dengan pesan umum bila tidak                                                                                                                   | PRD-000 §9   |
| Katalog akses | `php artisan educore:sync-access` setiap ada permission/role baru (juga saat deploy)                                                                                                               | OD-11        |
| Akun pertama  | `php artisan educore:create-admin <KODE-YAYASAN>` dan `php artisan educore:create-superadmin`                                                                                                      | OD-19        |
| Katalog SDM   | Isi awal: `php artisan db:seed --class="Modules\\HR\\Database\\Seeders\\HrCatalogSeeder" --force` (hanya menambah kode yang belum ada; aman diulang). Selanjutnya dikelola di menu **Katalog SDM** | PRD-001 §4.3 |
| Audit log     | Halaman **Log audit** (Admin Yayasan, lembaga kerja Seluruh Yayasan). Log lama dihapus otomatis setiap hari pukul 02:00 sesuai `AUDIT_RETENTION_DAYS` (min. 30)                                    | OD-15–17     |
| Backup        | `scripts/backup/backup-db.sh` (Linux) atau `backup-db.ps1` (Windows), harian                                                                                                                       | PRD-000 §9   |
| Uji restore   | `scripts/backup/restore-test.sh` / `.ps1`, bulanan, catat hasilnya                                                                                                                                 | PRD-000 §9   |

Penghapusan log lama dan tugas terjadwal lain hanya berjalan bila `php artisan schedule:run` dipanggil setiap menit (cron di Linux, Task Scheduler di Windows).

## 7. Deploy ke VPS Linux

Asumsi (OD-18): Ubuntu 24.04 LTS, Nginx, PHP-FPM 8.4, PostgreSQL 16, satu server. Ganti `educore.example.id` dengan domain Anda.

### 7.1 Paket server (sekali)

```bash
sudo apt update
sudo apt install -y nginx postgresql-16 postgresql-client-16 git unzip \
  php8.4-fpm php8.4-cli php8.4-pgsql php8.4-mbstring php8.4-xml php8.4-intl php8.4-curl php8.4-zip php8.4-bcmath
```

Ubuntu 24.04 bawaannya PHP 8.3; untuk 8.4 tambahkan dulu `sudo add-apt-repository ppa:ondrej/php`.

Pasang Composer 2 dan Node.js 22 (minimal **22.18**, syarat `vite-plus` 1.x) sesuai panduan resmi masing-masing. Di server Debian jangan memakai paket `nodejs`/`npm` bawaan Debian (npm 9 punya bug `edgesOut`); pakai NodeSource atau nvm. Pasang paket dengan `npm ci`.

### 7.2 Database

```bash
sudo -u postgres createuser --pwprompt educore
sudo -u postgres createdb --owner=educore educore
sudo -u postgres psql -c "ALTER ROLE educore CREATEDB;"
```

`CREATEDB` dibutuhkan script uji restore untuk membuat database uji sementara.

### 7.3 Kode aplikasi

```bash
sudo mkdir -p /var/www/educore && sudo chown $USER:www-data /var/www/educore
git clone <url-repo> /var/www/educore
cd /var/www/educore
cp .env.example .env
```

Isi `.env` production — **jangan pernah commit file ini**:

```dotenv
APP_NAME=EduCore
APP_ENV=production
APP_DEBUG=false
APP_URL=https://educore.example.id
APP_LOCALE=id

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=educore
DB_USERNAME=educore
DB_PASSWORD="password-kuat"

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
AUDIT_RETENTION_DAYS=365
EDUCORE_TIMEZONE=Asia/Jakarta

# Notifikasi email (PRD-010 DM-15) — lihat §7.8
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.example.id
MAIL_PORT=465
MAIL_USERNAME=notifikasi@example.id
MAIL_PASSWORD="sandi-smtp"
MAIL_FROM_ADDRESS=notifikasi@example.id
MAIL_FROM_NAME="${APP_NAME}"

# Notifikasi WhatsApp lewat Kapso (PRD-010 DM-16) — panduan: docs/operations/WHATSAPP-KAPSO.md
KAPSO_API_KEY=
KAPSO_PHONE_NUMBER_ID=
KAPSO_WEBHOOK_SECRET=
KAPSO_BUSINESS_ACCOUNT_ID=
WHATSAPP_PRICE_PER_MESSAGE=357
```

Lalu:

```bash
composer install --no-dev --optimize-autoloader
php artisan key:generate
npm ci
npm run build
php artisan migrate --force
php artisan educore:sync-access
php artisan db:seed --class="Modules\\Core\\Database\\Seeders\\FirstTenantSeeder" --force
php artisan db:seed --class="Modules\\HR\\Database\\Seeders\\HrCatalogSeeder" --force
php artisan optimize
sudo chown -R $USER:www-data storage bootstrap/cache
sudo chmod -R ug+rwx storage bootstrap/cache
```

Seeder akun uji **tidak** berjalan di production (OD-10). Buat akun pertama dengan perintah interaktif (kata sandi ditanyakan tersembunyi, tidak pernah ditulis di perintah):

```bash
php artisan educore:create-admin YAYASAN
php artisan educore:create-superadmin
```

`create-admin` membuat akun + keanggotaan + role Admin Yayasan sekaligus. Bila emailnya sudah terdaftar, akun itu dijadikan Admin Yayasan setelah konfirmasi. Semua tercatat di audit log (OD-19).

### 7.4 Nginx

`/etc/nginx/sites-available/educore`:

```nginx
server {
    listen 80;
    server_name educore.example.id;
    root /var/www/educore/public;
    index index.php;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";
    client_max_body_size 20M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/educore /etc/nginx/sites-enabled/
sudo nginx -t
sudo systemctl reload nginx
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d educore.example.id
```

### 7.5 Tugas terjadwal, queue, dan backup

`crontab -e` sebagai user aplikasi:

```cron
* * * * * cd /var/www/educore && php artisan schedule:run >> /dev/null 2>&1
30 1 * * * bash /var/www/educore/scripts/backup/backup-db.sh >> /var/log/educore/backup.log 2>&1
0 3 1 * * bash /var/www/educore/scripts/backup/restore-test.sh >> /var/log/educore/restore-test.log 2>&1
```

Buat folder log & backup: `sudo mkdir -p /var/log/educore /var/backups/educore && sudo chown $USER /var/log/educore /var/backups/educore`.

Queue worker dengan systemd, `/etc/systemd/system/educore-queue.service`:

```ini
[Unit]
Description=EduCore queue worker
After=network.target postgresql.service

[Service]
User=www-data
WorkingDirectory=/var/www/educore
ExecStart=/usr/bin/php artisan queue:work --queue=default,massal --sleep=3 --tries=3 --max-time=3600
Restart=always

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl enable --now educore-queue
```

### 7.6 Update versi (setiap deploy)

```bash
cd /var/www/educore
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan educore:sync-access
php artisan db:seed --class="Modules\\HR\\Database\\Seeders\\HrCatalogSeeder" --force
php artisan optimize
sudo systemctl restart educore-queue
php artisan up
curl -fsS https://educore.example.id/up
```

Selalu pastikan ada backup terbaru sebelum `migrate --force`.

**Tampilan tidak berubah setelah deploy?** `public/build` tidak ikut Git, jadi wajib `npm run build` di server. Periksa: `npm run build` selesai tanpa error (butuh akses ke fonts.bunny.net untuk huruf Inter), tanggal `public/build/manifest.json` ikut baru, file `public/hot` tidak ada; lalu `php artisan optimize:clear && php artisan optimize`, restart PHP-FPM, dan Ctrl+F5 di browser. Bila lewat Cloudflare dan halaman masih lama, _purge cache_ di dashboard Cloudflare.

### 7.7 Deploy dengan Docker (staging)

Susunan: `compose.staging.yml` (tidak ikut Git) dengan container `educore-app` (PHP-FPM, image dari `docker/php`), `educore-web` (nginx) dan `educore-db` (PostgreSQL 16). Folder proyek di-_bind mount_ ke `/var/www/html`, jadi hasil `npm run build` di host langsung terbaca container.

Semua perintah `php artisan` dijalankan **di dalam container**. Dari host, nama host database `db` tidak dikenal, dan cache yang dibuat berisi path host yang salah bagi container.

```bash
cd ~/projects/educore
git status --short        # harus kosong
git log -1 --oneline      # catat, untuk jaga-jaga bila perlu mundur
docker exec educore-db sh -c 'pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB"' > ~/backup-educore-$(date +%F-%H%M).sql && chmod 600 ~/backup-educore-*.sql
tail -5 "$(ls -t ~/backup-educore-*.sql | head -1)"   # harus memuat "PostgreSQL database dump complete"
```

Lalu pasang. `&&` membuat proses berhenti di langkah yang gagal, dan situs tetap dalam mode pemeliharaan:

```bash
docker exec educore-app php artisan down &&
git pull --ff-only &&
docker exec educore-app composer install --no-dev --optimize-autoloader &&
docker exec educore-app php artisan migrate --force &&
docker exec educore-app php artisan educore:sync-access &&
npm ci && PATH="$HOME/php-container:$PATH" npm run build &&
docker exec educore-app php artisan optimize &&
docker restart educore-app && sleep 5 &&
docker exec educore-app php artisan up
```

- **Jangan lewati `composer install`** walau tidak ada paket baru: langkah ini menghapus cache konfigurasi. Tanpa itu modul baru tidak dikenali dan `migrate` menjawab "No pending migrations".
- **Build memakai PHP container** lewat `~/php-container/php`. Build menjalankan `php artisan wayfinder:generate`, yang menulis ke `resources/js/actions` dan `resources/js/routes`. Bila sebagian file di sana dibuat oleh container, PHP host ditolak menimpanya ("Permission denied") dan build gagal. Buat sekali saja di server:

    ```bash
    mkdir -p ~/php-container
    printf '#!/bin/sh\nexec docker exec educore-app php "$@"\n' > ~/php-container/php
    chmod +x ~/php-container/php
    ```

- **Jangan menyisipkan `npm audit &&` sebelum build.** `npm audit` dianggap gagal bila ada satu celah saja, sehingga build dilewati dan tampilan tertinggal dari kode server. Jalankan `npm audit` dan `composer audit` di laptop sebelum push.
- **Build gagal**: tampilan lama di `public/build` belum terhapus bila gagalnya di langkah Wayfinder. Lihat pesan aslinya dengan `docker exec educore-app php artisan wayfinder:generate --with-form`.

- **Versi PHP container minimal 8.4** (syarat `openspout` ≥ 5.20). Periksa: `docker exec educore-app php -v`. Bila masih 8.3, `composer install` menolak berjalan; naikkan image di `docker/php` dulu.

Cek tanpa lewat Cloudflare: nama `assets/app-…` di `public/build/manifest.json` harus sama dengan yang muncul di `curl -s http://localhost:3002/login`.

**Setiap kali `.env` diubah**: `docker exec educore-app php artisan config:clear` — tanpa ini nilai baru tidak terbaca bila config ter-cache (mis. kunci Kapso/Midtrans/SMTP).

**Tugas terjadwal di Docker**: tanpa ini jurnal otomatis, pembersihan, dan notifikasi email tidak berjalan. Tambahkan cron di host (`crontab -e`):

```cron
* * * * * docker exec educore-app php artisan schedule:run >> /dev/null 2>&1
```

Bila `php artisan optimize` terlanjur dijalankan di host: `rm -f bootstrap/cache/config.php bootstrap/cache/routes-v7.php bootstrap/cache/events.php`, lalu jalankan ulang lewat `docker exec`.

### 7.8 Notifikasi email (SMTP)

Sejak DM-15 aplikasi mengirim email pemberitahuan (izin, mutasi, kelebihan muatan, terlambat kembali, pelanggaran anak). Penerima mengatur jenis email yang diterimanya di **Pengaturan → Notifikasi email**.

1. Isi `MAIL_*` di `.env` server (contoh di §7.3). Kredensial **hanya** di `.env`, tidak pernah di kode atau commit. Port 465 memakai `MAIL_SCHEME=smtps`; port 587 memakai `MAIL_SCHEME=smtp` (STARTTLS otomatis).
2. `APP_URL` wajib alamat publik https, karena tombol di email memakai nilai itu.
3. Email masuk antrean database dan dikirim oleh `schedule:run` tiap menit (`queue:work --stop-when-empty`), jadi **cron scheduler wajib berjalan** (§7.5, Docker §7.7). Queue worker systemd boleh tetap dipakai; keduanya tidak bentrok.
4. Uji: `php artisan config:clear`, lalu lakukan aksi yang memicu email (mis. catat izin santri) dan tunggu ±1 menit. Email gagal tercatat di tabel `failed_jobs`; kirim ulang dengan `php artisan queue:retry all`.
5. Di laptop pengembangan biarkan `MAIL_MAILER=log`: email ditulis ke `storage/logs/laravel.log`, tidak terkirim.

### 7.9 Notifikasi WhatsApp (Kapso)

Sejak DM-16 notifikasi juga bisa dikirim lewat WhatsApp ke penerima yang menyetujui. Penyiapan akun Kapso/Meta, 8 template yang harus diajukan, kunci `.env`, dan webhook `https://<domain>/webhook/kapso`: lihat `docs/operations/WHATSAPP-KAPSO.md`. Tanpa kunci, WhatsApp nonaktif dan aplikasi tetap berjalan normal. Uji cepat: `php artisan whatsapp:test 08xxxxxxxxxx`; cek/ajukan template: `php artisan whatsapp:templates [--ajukan]`; pantau pemakaian & atur batas: menu **Pengaturan → Pemantauan WhatsApp**. Pesan WhatsApp memakai antrean yang sama dengan email, jadi cron scheduler wajib berjalan. Sejak DM-17 pesan dikirim lewat WA Web (WAHA self-host) dulu dan Kapso menjadi cadangan otomatis; isian `WAHA_*` dan webhook `http://educore-web/webhook/waha`: `WHATSAPP-KAPSO.md` §8.

### 7.10 Push notifikasi ke HP dan browser

Sejak NT-1 (PRD-016) semua jenis notifikasi juga masuk ke ikon lonceng dan, bila diaktifkan pengguna, muncul di HP. Situs wajib **https**. Sekali saja per server:

1. Buat kunci: `php artisan notifications:push-keys` (Docker: `docker exec educore-app php artisan notifications:push-keys`).
2. Salin dua baris `WEBPUSH_…` ke `.env` server, lalu `php artisan config:clear`. Jangan dibagikan atau di-commit. Jangan diganti tanpa perlu: semua perangkat harus mengaktifkan notifikasi lagi.
3. Uji: **Pengaturan → Notifikasi → Aktifkan notifikasi di perangkat ini → Kirim uji**.

Server harus boleh menghubungi `fcm.googleapis.com`, `*.push.services.mozilla.com`, `*.push.apple.com`, dan `*.notify.windows.com` lewat port 443. Push memakai antrean yang sama dengan email, jadi cron scheduler wajib berjalan. Tanpa kunci, push nonaktif dan ikon lonceng tetap berjalan.

**Laptop Windows (Laragon)**: membuat kunci dan mengirim push butuh `openssl.cnf`. Bila muncul "Unable to create the key", jalankan ini di Git Bash sebelum perintah `php`; tanpa itu satu tes push dilewati, dan push tidak terkirim dari laptop:

```bash
export OPENSSL_CONF="$(php -r 'echo dirname(PHP_BINARY)."/extras/ssl/openssl.cnf";')"
```
