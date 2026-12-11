# Panduan Production Smoke Test (Pasca-Deploy)

Jalankan verifikasi berikut **tanpa memicu pesan WhatsApp keluar massal** (pertahankan Mode **Sandbox** & Strict Allowlist `120363432766465224@g.us` di awal).

## 1. Smoke Test Backend (`https://api-bantukoor.sumestawsome.xyz`)

1. Buka `https://api-bantukoor.sumestawsome.xyz/up` $\rightarrow$ *Expected:* HTTP `200 OK` (Application up).
2. Buka `https://api-bantukoor.sumestawsome.xyz/.env` dan `https://api-bantukoor.sumestawsome.xyz/composer.json` $\rightarrow$ *Expected:* `403 Forbidden` atau `404 Not Found` (bukan isi file!).
3. Uji penolakan webhook tanpa secret:
   ```bash
   curl -i -X POST https://api-bantukoor.sumestawsome.xyz/api/webhooks/whatsapp/green-api
   ```
   *Expected:* HTTP `401 Unauthorized` (atau `503` bila secret belum diset).
4. Uji Artisan via Terminal cPanel:
   ```bash
   cd /home/CPANEL_USERNAME/bantukoor-backend
   php artisan migrate:status
   php artisan schedule:list
   php artisan ai:health-check --force
   ```
   *Expected:* Semua migrasi `[Ran]`, 2 jadwal cron tampil (`12:00` WITA & `*/15`), dan Gemini + Groq berstatus `READY` (atau Groq aktif bila Gemini tidak diisi).

## 2. Smoke Test Frontend (`https://bantukoor.sumestawsome.xyz`)

1. Buka `https://bantukoor.sumestawsome.xyz/login` (Ctrl+F5) $\rightarrow$ *Expected:* Halaman login tampil dengan gembok HTTPS, **tanpa** blok Quick Demo Login.
2. Refresh langsung (F5) pada URL `https://bantukoor.sumestawsome.xyz/dashboard/calendar` $\rightarrow$ *Expected:* Tidak muncul halaman `404 Not Found` Cloudflare (SPA `_redirects` bekerja).
3. Login sebagai `super_admin`:
   - Buka **Dashboard** $\rightarrow$ verifikasi KPI & Risk Engine termuat (Network tab DevTools semua mengarah ke `https://api-bantukoor.sumestawsome.xyz/api/...`, tanpa `127.0.0.1` atau `/api/api`).
   - Buka **Kalender** $\rightarrow$ uji Bulan/Minggu/Agenda & tombol Hari Ini.
   - Buka **Job Desk** $\rightarrow$ unduh **Export CSV** & **Export Excel (.xlsx)** dan buka di spreadsheet lokal.
   - Buka **Pengaturan WA** $\rightarrow$ klik **Check All Providers** dan jalankan **Simulator Bot** (`!bk bantu` & `!bk tanya ...`) dengan opsi *"Kirim juga balasan bot ke grup WA asli"* **TIDAK DICENTANG**.

## 3. Troubleshooting & Rollback Cepat

- Jika login gagal `419`/`CORS`: periksa `FRONTEND_URL=https://bantukoor.sumestawsome.xyz` & `SANCTUM_STATEFUL_DOMAINS` di `.env` backend, lalu jalankan `php artisan config:cache`.
- Jika export `.xlsx` gagal `500`: aktifkan ekstensi PHP `zip` di cPanel *Select PHP Version*.
- Jika perlu rollback cepat: gunakan tombol rollback deploy pada Cloudflare Pages dan restore arsip folder + DB cPanel pra-rilis.
