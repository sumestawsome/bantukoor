# Panduan Deployment Produksi BantuKoor v1.0.0 (Master Guide)

Panduan ini memandu proses deployment BantuKoor dari repositori lokal hingga berjalan online di **Rumahweb Shared Hosting cPanel** (Backend API: `https://api-bantukoor.sumestawsome.xyz`) dan **Cloudflare Pages** (Frontend SPA: `https://bantukoor.sumestawsome.xyz`).

## Arsitektur Produksi Target

- **Frontend (React + Vite):** `https://bantukoor.sumestawsome.xyz` $\rightarrow$ di-host di **Cloudflare Pages** (otomatis build dari GitHub `main`, root directory `frontend`).
- **Backend (Laravel REST API):** `https://api-bantukoor.sumestawsome.xyz` $\rightarrow$ di-host di **Rumahweb cPanel** menggunakan paket `D:\Download\bantukoor\release\bantukoor-backend-v1.0.0-cpanel.zip` (tanpa Octane/Redis/Node daemon).
- **Database:** MySQL Rumahweb cPanel.
- **DNS:** Cloudflare (`sumestawsome.xyz`).

---

## Urutan Langkah Deployment (Ikuti Berurutan)

1. **Push GitHub oleh Pengguna (Manual):**
   - Jalankan `git push origin main` dari root `D:\Download\bantukoor` menggunakan akun GitHub yang berwenang.
   - *Expected result:* Branch `main` di `https://github.com/sumestawsome/bantukoor` berisi seluruh source code & dokumentasi tanpa `.env` maupun ZIP.
2. **Siapkan DNS Cloudflare:** Ikuti [CLOUDFLARE_DNS_GUIDE.md](CLOUDFLARE_DNS_GUIDE.md) untuk mengarahkan `bantukoor` ke Cloudflare Pages dan `api-bantukoor` ke IP cPanel Rumahweb.
3. **Siapkan Database & Upload Backend cPanel:** Ikuti [RUMAHWEB_CPANEL_GUIDE.md](RUMAHWEB_CPANEL_GUIDE.md), [PRODUCTION_ENV_GUIDE.md](PRODUCTION_ENV_GUIDE.md), dan [DATABASE_MIGRATION_GUIDE.md](DATABASE_MIGRATION_GUIDE.md).
4. **Deploy Frontend Cloudflare Pages:** Ikuti [CLOUDFLARE_PAGES_GUIDE.md](CLOUDFLARE_PAGES_GUIDE.md).
5. **Aktifkan Cron Job & Webhook Green-API:** Ikuti [CRON_AND_WEBHOOK_GUIDE.md](CRON_AND_WEBHOOK_GUIDE.md).
6. **Lakukan Smoke Test Produksi:** Ikuti [PRODUCTION_SMOKE_TEST.md](PRODUCTION_SMOKE_TEST.md) dan mulai dengan WhatsApp **Mode Sandbox** terlebih dahulu.

---

## Peringatan Keamanan Utama

- Jangan menimpa folder existing cPanel tanpa membackupnya terlebih dahulu.
- Jangan membiarkan `APP_DEBUG=true` atau memakai secret placeholder dev (`bantukoor-cron-2026`, `bantukoor-webhook-2026`) di server produksi.
- Pastikan Document Root `api-bantukoor.sumestawsome.xyz` hanya mengarah ke `public_html/api-bantukoor`, **bukan** ke folder `bantukoor-backend`.

## Rollback Singkat

- **Frontend:** Cloudflare Pages $\rightarrow$ **Deployments** $\rightarrow$ pilih deploy sebelumnya $\rightarrow$ **Rollback to this deployment**.
- **Backend & DB:** Restore backup MySQL di phpMyAdmin cPanel dan kembalikan folder `bantukoor-backend` + `public_html/api-bantukoor` dari arsip backup sebelum rilis.
