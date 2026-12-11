# Panduan Deploy Backend ke Rumahweb cPanel

Paket rilis yang digunakan: `D:\Download\bantukoor\release\bantukoor-backend-v1.0.0-cpanel.zip` (sudah berisi `vendor/` production tanpa perlu `composer install` ulang di hosting).

## Langkah 1 — Buat Subdomain API di cPanel

1. Login ke **cPanel Rumahweb**.
2. Buka menu **Domains** (atau **Subdomains** pada tema cPanel tertentu).
3. Klik **Create A New Domain**.
4. Isi Domain: `api-bantukoor.sumestawsome.xyz`.
5. Hapus centang *"Share document root"* lalu pastikan **Document Root** mengarah ke: `/home/CPANEL_USERNAME/public_html/api-bantukoor`.
6. Klik **Submit**.
   - *Expected result:* Subdomain tampil di daftar Domains dengan Document Root `public_html/api-bantukoor`.

## Langkah 2 — Periksa Versi PHP & Ekstensi (MultiPHP / Select PHP Version)

1. Buka menu **Select PHP Version** (atau **MultiPHP Manager**).
2. Pastikan subdomain `api-bantukoor.sumestawsome.xyz` memakai **PHP 8.3** (minimal `8.3` sesuai `composer.json`).
3. Di tab **Extensions**, pastikan ekstensi berikut aktif: `pdo_mysql`, `mbstring`, `openssl`, `curl`, `xml`, `zip` (`ZipArchive`), `fileinfo`, `ctype`, `json`.

## Langkah 3 — Upload & Ekstrak Paket ZIP Secara Aman

1. Buka menu **File Manager** $\rightarrow$ masuk ke direktori home `/home/CPANEL_USERNAME/` (satu tingkat di atas `public_html`).
2. **Peringatan sebelum ekstrak:** Periksa terlebih dahulu apakah folder `bantukoor-backend/` atau `public_html/api-bantukoor/` sudah berisi file aplikasi lama. Jika ada, arsipkan/backup atau pindahkan dahulu agar tidak tertimpa.
3. Klik **Upload** $\rightarrow$ pilih `bantukoor-backend-v1.0.0-cpanel.zip`.
4. Setelah 100% (hijau), kembali ke File Manager $\rightarrow$ klik kanan `bantukoor-backend-v1.0.0-cpanel.zip` $\rightarrow$ **Extract** $\rightarrow$ arahkan tujuan ekstrak ke `/home/CPANEL_USERNAME/`.
5. Verifikasi hasil ekstrak menghasilkan dua folder berikut:
   - `/home/CPANEL_USERNAME/bantukoor-backend/` (isi aplikasi Laravel + `vendor/`)
   - `/home/CPANEL_USERNAME/public_html/api-bantukoor/` (isi `index.php`, `.htaccess`, `robots.txt`)
   - *Catatan File Tersembunyi:* Klik **Settings** (pojok kanan atas File Manager) $\rightarrow$ centang **Show Hidden Files (dotfiles)** untuk memastikan `.htaccess` di `public_html/api-bantukoor/` dan `.env.production.example` di `bantukoor-backend/` terlihat.

## Langkah 4 — Siapkan `.env` & Permission Folder

1. Masuk ke `/home/CPANEL_USERNAME/bantukoor-backend/`.
2. Salin/rename `.env.production.example` menjadi `.env`, lalu isi seluruh nilai konfigurasi sesuai [PRODUCTION_ENV_GUIDE.md](PRODUCTION_ENV_GUIDE.md) dan jalankan langkah database di [DATABASE_MIGRATION_GUIDE.md](DATABASE_MIGRATION_GUIDE.md).
3. Pastikan permission folder `bantukoor-backend/storage` (dan seluruh subfoldernya) serta `bantukoor-backend/bootstrap/cache` adalah `0755`.

## Langkah 5 — Symlink Storage & Cache Laravel (via Terminal cPanel)

1. Buka menu **Terminal** di cPanel (atau SSH jika diaktifkan):
   ```bash
   cd /home/CPANEL_USERNAME/bantukoor-backend
   ln -s /home/CPANEL_USERNAME/bantukoor-backend/storage/app/public /home/CPANEL_USERNAME/public_html/api-bantukoor/storage
   php artisan config:cache
   php artisan route:cache
   ```
   *(Gunakan path PHP CLI versi 8.3 aktual jika default `php` berbeda versi — lihat cara mengecek di [CRON_AND_WEBHOOK_GUIDE.md](CRON_AND_WEBHOOK_GUIDE.md)).*
2. *Expected result:* Membuka `https://api-bantukoor.sumestawsome.xyz/up` menampilkan HTTP `200 OK`, sementara mengakses `https://api-bantukoor.sumestawsome.xyz/.env` mengembalikan `403`/`404`.

## Troubleshooting & Rollback

- **Error 500 saat akses `/up`:** Periksa `bantukoor-backend/storage/logs/laravel-*.log`, pastikan versi PHP domain `8.3` dan `.env` terisi benar (`APP_KEY`, `DB_*`).
- **404 pada `/api/*`:** Pastikan file tersembunyi `.htaccess` benar-benar ada di `/home/CPANEL_USERNAME/public_html/api-bantukoor/.htaccess`.
- **Rollback:** Hapus symlink `public_html/api-bantukoor/storage`, kembalikan folder backup sebelumnya, lalu jalankan `php artisan config:clear && php artisan route:clear`.
