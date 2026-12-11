# Deployment Checklist & Rollback Plan — BantuKoor (Rumahweb cPanel + Cloudflare Pages + Lokal)

## 1. Lingkungan Lokal (Windows + Laragon)

1. Pastikan MySQL Laragon berjalan pada `127.0.0.1:3306`.
2. Backend Laravel (`D:\Download\bantukoor\backend\public` sebagai root HTTP):
   ```bash
   cd backend
   php artisan migrate
   php artisan serve --host=127.0.0.1 --port=8000
   ```
3. Frontend Vite React:
   ```bash
   cd frontend
   npm run dev
   ```
4. Pastikan `frontend/.env` mengarah ke `VITE_API_URL=http://127.0.0.1:8000/api` agar tidak terjadi fallback ke API produksi atau resolusi `localhost` IPv6 (`::1`).
5. **Rekomendasi Virtual Host Apache Laragon (Opsional / Manual):**
   - `php artisan serve` di Windows bersifat single-threaded (tidak mendukung `PHP_CLI_SERVER_WORKERS`) dan tanpa OPcache CLI aktif (`~186 ms` overhead boot per request serta antrean soket keep-alive browser).
   - Jika menginginkan respons lokal setara multi-worker tanpa mengubah `.env` secara berisiko, tambahkan VirtualHost Apache Laragon secara manual dengan `DocumentRoot "D:/Download/bantukoor/backend/public"` (JANGAN pernah mengarahkan document root ke folder root proyek `D:\Download\bantukoor\backend`) dan aktifkan ekstensi `zend_extension=opcache` pada `C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64\php.ini`.

---

## 2. Production Backend (Shared Hosting Rumahweb cPanel)

1. **Kompatibilitas Runtime:**
   - PHP `>= 8.2 / 8.3` (PHP-FPM / LiteSpeed standar).
   - Ekstensi wajib aktif: `pdo_mysql`, `mbstring`, `openssl`, `curl`, `tokenizer`, `xml`, `ctype`, `json`, dan **`zip` (`ZipArchive`)** untuk export `.xlsx`.
   - Tidak memerlukan Laravel Octane, Swoole, FrankenPHP, Redis, maupun daemon Node.js.
2. **Keamanan Document Root & Storage:**
   - Arahkan subdomain/domain API backend HANYA ke folder `backend/public`.
   - Verifikasi file berikut **tidak** dapat diakses via HTTP (`403`/`404`): `/.env`, `/composer.json`, `/storage/`, `/app/`, dan `/database/`.
   - Pastikan folder `backend/storage` & `backend/bootstrap/cache` memiliki permission tulis (`755` / sesuai standar cPanel).
3. **Database & Migrasi:**
   - Buat **backup penuh database MySQL** via phpMyAdmin / cPanel Backup sebelum migrasi.
   - Jalankan migrasi non-destruktif:
     ```bash
     /path/to/php /path/to/backend/artisan migrate --force
     ```
   - Dilarang menjalankan `migrate:fresh` atau `db:wipe` pada database produksi.
4. **Konfigurasi `.env` Produksi:**
   - **PERINGATAN KRITIS `APP_KEY`:** Pertahankan `APP_KEY` yang sama dengan tempat API key Gemini/Groq/WA dienkripsi. Mengganti `APP_KEY` akan menyebabkan nilai terenkripsi (`enc::`) di `system_settings` gagal didekripsi (`DecryptException`).
   - Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_TIMEZONE=Asia/Makassar`, `APP_URL=https://<DOMAIN_API>`.
   - `SESSION_DRIVER=file`, `CACHE_STORE=file` (atau `database`), `SANCTUM_STATEFUL_DOMAINS=bantukoor.sumestawsome.xyz`.
   - Pastikan CORS (`backend/config/cors.php` / `.env` `FRONTEND_URL`) mengizinkan `https://bantukoor.sumestawsome.xyz` dengan HTTPS.
   - **Ganti Secret Default Sebelum Live:** Pastikan `WA_WEBHOOK_SECRET` dan `CRON_SECRET_TOKEN` diisi nilai acak kuat minimal 32 karakter (jangan memakai string placeholder pengembangan).
   - Isi konfigurasi provider (`GREEN_API_URL`, `GREEN_API_ID_INSTANCE`, `GREEN_API_TOKEN_INSTANCE`, `GROQ_API_KEY`, `GEMINI_API_KEY`) via `.env` atau via UI Settings (otomatis terenkripsi at-rest).
5. **Optimasi Cache Laravel Produksi:**
   ```bash
   /path/to/php /path/to/backend/artisan config:cache
   /path/to/php /path/to/backend/artisan route:cache
   ```

---

## 3. Production Frontend (Cloudflare Pages)

- **Target Domain:** `bantukoor.sumestawsome.xyz` (HTTPS).
- **Root Directory:** `frontend`
- **Build Command:** `npm run build`
- **Output Directory:** `dist`
- **SPA Routing:** `frontend/public/_redirects` berisi `/* /index.html 200` (mencegah 404 saat refresh rute React Router `/dashboard/...` & `/jobdesk/...`).
- **Environment Variable Cloudflare Pages:** `VITE_API_URL=https://<DOMAIN_BACKEND>/api`

---

## 4. Scheduler cPanel & Webhook Green-API

- Verifikasi jadwal Laravel internal dengan `php artisan schedule:list`:
  - `0 4 * * * php artisan bantukoor:send-reminders` (`12:00` WITA `Asia/Makassar`, `withoutOverlapping`)
  - `*/15 * * * * php artisan ai:health-check` (tiap 15 menit `Asia/Makassar`, `withoutOverlapping`)
- **Cron Job cPanel Standar** (isi sesuai path absolut PHP & direktori backend aktual di Rumahweb):
  ```bash
  * * * * * /absolute/path/to/php /absolute/path/to/backend/artisan schedule:run >> /dev/null 2>&1
  ```
- **Webhook Green-API:**
  - Pasang Incoming Webhook URL: `https://<DOMAIN_BACKEND>/api/webhooks/whatsapp/green-api?secret=<WA_WEBHOOK_SECRET>` (atau header `X-Webhook-Secret`).

---

## 5. Prosedur Rollback Darurat

1. **Database:** Restore dump MySQL pre-deploy dari cPanel/phpMyAdmin jika terjadi gangguan skema; migrasi `2026_12_12_000001_encrypt_existing_system_secrets` bersifat non-destruktif sehingga `SystemSetting::getSecret()` tetap kompatibel bila migrasi di-rollback.
2. **Backend Source Code & Cache:** Kembalikan release backend sebelumnya, lalu jalankan `php artisan config:clear && php artisan route:clear && php artisan config:cache`.
3. **Kredensial Terenkripsi:** Jika `APP_KEY` sempat berubah atau DB di-restore, simpan ulang API key Gemini/Groq/WA secara bersih melalui Pengaturan (`super_admin`) untuk memicu re-enkripsi & invalidasi health cache otomatis.
4. **Frontend Cloudflare Pages:** Lakukan *Rollback to previous deployment* dari dashboard Cloudflare Pages (zero downtime).
5. **Webhook Recovery:** Nonaktifkan sementara webhook masuk di panel Green-API atau putar nilai `WA_WEBHOOK_SECRET` di Settings & Green-API secara bersamaan apabila terjadi indikasi abuse.
