# Panduan Deploy Frontend ke Cloudflare Pages

Repositori BantuKoor merupakan monorepo (`backend/`, `frontend/`, `docs/`). Panduan ini mengatur build otomatis direktori `frontend/`.

## Langkah 1 — Hubungkan Repositori GitHub

1. Pastikan Anda sudah menjalankan `git push origin main` secara lokal agar kode terbaru tersedia di `https://github.com/sumestawsome/bantukoor`.
2. Login ke **Cloudflare Dashboard** $\rightarrow$ menu **Workers & Pages** $\rightarrow$ klik **Create** $\rightarrow$ tab **Pages** $\rightarrow$ **Connect to Git**.
3. Pilih akun GitHub Anda dan repositori **`sumestawsome/bantukoor`** $\rightarrow$ klik **Begin setup**.

## Langkah 2 — Konfigurasi Build Settings

Isi seluruh kolom persis seperti berikut:

| Pengaturan | Nilai |
|---|---|
| **Project name** | `bantukoor` |
| **Production branch** | `main` |
| **Framework preset** | `React` (atau `Vite`) |
| **Root directory (Path)** | `frontend` |
| **Build command** | `npm run build` |
| **Build output directory** | `dist` |

## Langkah 3 — Environment Variables (WAJIB)

Buka bagian **Environment variables (advanced)** $\rightarrow$ tambahkan untuk **Production** (dan Preview jika dibutuhkan):

| Variable name | Value | Keterangan |
|---|---|---|
| `VITE_API_URL` | `https://api-bantukoor.sumestawsome.xyz/api` | URL base REST API (harus pakai HTTPS & akhiran `/api` tanpa trailing slash). |
| `NODE_VERSION` | `22.16.0` | Menyamakan versi Node terverifikasi saat build (`package-lock.json`). |

*Peringatan Keamanan:* JANGAN pernah menambahkan `GEMINI_API_KEY`, `GROQ_API_KEY`, `WA_WEBHOOK_SECRET`, `APP_KEY`, atau token rahasia ke Environment Variables Cloudflare Pages karena semua variabel `VITE_*` dapat dilihat oleh pengguna di browser.

## Langkah 4 — Verifikasi SPA Fallback & Custom Domain

1. Klik **Save and Deploy**.
2. File `frontend/public/_redirects` (`/* /index.html 200`) otomatis tersalin ke `dist/_redirects` saat build, sehingga refresh langsung pada `/dashboard/calendar` atau `/jobdesk/...` tidak menghasilkan error `404 Not Found`.
3. Pasang Custom Domain `bantukoor.sumestawsome.xyz` melalui tab **Custom domains** di project Pages.

## Expected Result, Troubleshooting & Rollback

- **Expected result:** Log build Cloudflare menampilkan `built in ...s`, `dist/_redirects` terdeteksi (*1 redirect rule*), dan membuka `https://bantukoor.sumestawsome.xyz/login` memuat halaman tanpa blok Quick Demo Login.
- **Error `404` saat refresh `/dashboard`:** Pastikan **Root directory** bernilai `frontend` dan `frontend/public/_redirects` ada di branch `main`.
- **Error `CORS` / `Network Error` saat login:** Pastikan `VITE_API_URL` memakai `https://api-bantukoor.sumestawsome.xyz/api` (bukan `http://` atau `/api/api`) dan di backend `.env` nilai `FRONTEND_URL=https://bantukoor.sumestawsome.xyz` sudah benar lalu jalankan `php artisan config:cache`.
- **Rollback:** Buka tab **Deployments** pada project Cloudflare Pages $\rightarrow$ klik menu titik tiga di versi sebelumnya $\rightarrow$ **Rollback to this deployment**.
