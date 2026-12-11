# Panduan Environment Variables Produksi (`PRODUCTION_ENV_GUIDE`)

Dokumentasi ini memisahkan konfigurasi rahasia di **Backend `.env` cPanel** (`/home/CPANEL_USERNAME/bantukoor-backend/.env`) dengan konfigurasi publik di **Cloudflare Pages**.

## 1. Backend Laravel `.env` (Rumahweb cPanel)

Salin `bantukoor-backend/.env.production.example` menjadi `.env`.

| Variable | Lokasi | Nilai yang diisi | Required | Penjelasan |
|---|---|---|---|---|
| `APP_NAME` | Backend `.env` | `BantuKoor` | Ya | Nama aplikasi pada notifikasi dan session cookie. |
| `APP_ENV` | Backend `.env` | `production` | Ya | Mengaktifkan mode produksi dan menonaktifkan fallback secret development. |
| `APP_KEY` | Backend `.env` | `base64:<KEY_32_BYTE>` | Ya | Kunci enkripsi AES-256 Laravel (`Crypt`). Lihat aturan APP_KEY di bawah! |
| `APP_DEBUG` | Backend `.env` | `false` | Ya | Mencegah stack trace & variabel sensitif bocor saat terjadi error. |
| `APP_URL` | Backend `.env` | `https://api-bantukoor.sumestawsome.xyz` | Ya | Base URL backend untuk generator link API/storage. |
| `FRONTEND_URL` | Backend `.env` | `https://bantukoor.sumestawsome.xyz` | Ya | Base URL frontend untuk CORS & tautan Public Task Workspace di pesan WA. |
| `LOG_CHANNEL` / `LOG_LEVEL` | Backend `.env` | `daily` / `warning` | Opsional | Rotasi log harian tanpa memicu ukuran log terlalu besar di cPanel. |
| `DB_CONNECTION` | Backend `.env` | `mysql` | Ya | Driver database MySQL Rumahweb. |
| `DB_HOST` | Backend `.env` | `127.0.0.1` | Ya | Host MySQL cPanel lokal (atau host spesifik dari Rumahweb). |
| `DB_PORT` | Backend `.env` | `3306` | Ya | Port standar MySQL. |
| `DB_DATABASE` | Backend `.env` | `<NAMA_DB_CPANEL>` | Ya | Nama database MySQL hasil pembuatan di menu MySQL Databases cPanel. |
| `DB_USERNAME` | Backend `.env` | `<USER_DB_CPANEL>` | Ya | Username database cPanel dengan All Privileges. |
| `DB_PASSWORD` | Backend `.env` | `<PASSWORD_DB_KUAT>` | Ya | Password user MySQL cPanel. |
| `SESSION_DRIVER` | Backend `.env` | `file` | Default | Kompatibel shared hosting tanpa Redis/daemon. |
| `CACHE_STORE` | Backend `.env` | `file` | Default | Menyimpan health status AI, dedupe WA, dan kuota harian secara persisten. |
| `QUEUE_CONNECTION` | Backend `.env` | `sync` | Default | Eksekusi standar + `afterResponse()` tanpa daemon queue worker tambahan. |
| `SESSION_SECURE_COOKIE` | Backend `.env` | `true` | Ya (HTTPS) | Menjamin cookie sesi hanya dikirim melalui HTTPS. |
| `SANCTUM_STATEFUL_DOMAINS` | Backend `.env` | `bantukoor.sumestawsome.xyz,api-bantukoor.sumestawsome.xyz` | Ya | Domain frontend & API untuk autentikasi Sanctum. |
| `CRON_SECRET_TOKEN` | Backend `.env` | `<RANDOM_32_CHAR_TOKEN>` | Ya (HTTP Cron) | Token otorisasi endpoint `POST/GET /api/cron/reminders`. Tanpa ini di produksi, endpoint menolak (`503`). |
| `WA_WEBHOOK_SECRET` | Backend `.env` | `<RANDOM_32_CHAR_SECRET>` | Ya (Bot WA) | Secret webhook `POST /api/webhooks/whatsapp/green-api`. Tanpa ini di produksi, webhook menolak (`503`). |
| `WA_GATEWAY_PROVIDER` | Backend `.env` | `green_api` | Ya / UI DB | Provider gateway aktif (`green_api`, `gowa`, `fonnte`, `simulation`). |
| `WA_ENV_MODE` | Backend `.env` | `sandbox` (awal) / `production` | Ya / UI DB | Gunakan `sandbox` saat uji coba awal sebelum grup resmi dibuka. |
| `WA_SANDBOX_GROUP_ID` | Backend `.env` | `120363432766465224@g.us` | Default / UI DB | ID grup uji coba sandbox. |
| `WA_STRICT_ALLOWLIST_ENABLED` | Backend `.env` | `true` / `false` | Default / UI DB | Kunci target hanya ke `WA_ALLOWED_TARGETS` selama masa pengujian. |
| `WA_ALLOWED_TARGETS` | Backend `.env` | `120363432766465224@g.us` | Default / UI DB | Daftar ID grup WA yang diizinkan (pisahkan koma untuk banyak grup resmi). |
| `WA_REMINDER_ENABLED` / `WA_REMINDER_HOUR` | Backend `.env` | `true` / `12:00` | Default / UI DB | Pengaktifan & jam target pengingat WITA. |
| `GREEN_API_URL` / `GREEN_API_MEDIA_URL` | Backend `.env` | `https://7107.api.greenapi.com` | Sesuai Instance | Host API instance Green-API Anda. |
| `GREEN_API_ID_INSTANCE` | Backend `.env` | `<ID_INSTANCE_GREEN_API>` | Sesuai Instance | ID instance Green-API (diperlukan jika `WA_GATEWAY_PROVIDER=green_api`). |
| `GREEN_API_TOKEN_INSTANCE` | Backend `.env` | `<TOKEN_GREEN_API>` | Opsional (.env/UI) | API token instance Green-API (boleh diisi via UI Super Admin Settings agar terenkripsi di DB). |
| `AI_PREFERRED_PROVIDER` | Backend `.env` | `gemini` | Default | Provider AI utama (`gemini` $\rightarrow$ fallback `groq`). |
| `AI_CONNECT_TIMEOUT` / `AI_REQUEST_TIMEOUT` | Backend `.env` | `3` / `8` | Default | Batas waktu koneksi & request AI (detik) agar webhook tetap responsif. |
| `AI_HEALTH_CHECK_INTERVAL` | Backend `.env` | `15` | Default | Interval health check AI terjadwal (menit). |
| `GEMINI_ENABLED` / `GEMINI_CHAT_MODEL` | Backend `.env` | `true` / `gemini-3.5-flash-lite` | Default / UI DB | Pengaktifan & model Gemini. |
| `GEMINI_API_KEY` | Backend `.env` | `<API_KEY_GEMINI>` | Opsional (.env/UI) | Boleh dikosongkan di `.env` dan dimasukkan lewat UI Super Admin Settings (tersimpan terenkripsi `enc::`). |
| `GROQ_ENABLED` / `GROQ_CHAT_MODEL` | Backend `.env` | `true` / `openai/gpt-oss-120b` | Default / UI DB | Pengaktifan & model Groq fallback. |
| `GROQ_API_KEY` | Backend `.env` | `<API_KEY_GROQ>` | Opsional (.env/UI) | Boleh dikosongkan di `.env` dan dimasukkan lewat UI Super Admin Settings (tersimpan terenkripsi `enc::`). |
| `GROQ_STT_MODEL` | Backend `.env` | `whisper-large-v3-turbo` | Opsional | Model transkripsi audio AI pada modal Voice Job Desk. |
| `DEEPSEEK_API_KEY` | Backend `.env` | *(kosong atau key DeepSeek)* | Opsional | Provider opsional ekstraksi transkrip rapat. |
| `FIREBASE_*` | Backend `.env` | *(kosong)* | Opsional | Hanya diperlukan jika menjalankan command CLI `firebase:extract-references`. |

---

## 2. Cloudflare Pages Environment Variables (Frontend)

Diatur pada menu **Cloudflare Pages $\rightarrow$ Settings $\rightarrow$ Environment variables**:

| Variable | Lokasi | Nilai yang diisi | Required | Penjelasan |
|---|---|---|---|---|
| `VITE_API_URL` | Cloudflare Pages | `https://api-bantukoor.sumestawsome.xyz/api` | **Ya** | Endpoint dasar REST API (wajib HTTPS dan berakhir `/api`, tanpa trailing slash). |
| `NODE_VERSION` | Cloudflare Pages | `22.16.0` | Disarankan | Menjaga konsistensi build Vite dengan `package-lock.json`. |

---

## 3. Aturan Kritis `APP_KEY` & Kredensial Terenkripsi

BantuKoor mengenkripsi `gemini_api_key`, `groq_api_key`, `green_api_token_instance`, `fonnte_api_token`, dan `gowa_basic_pass` di tabel `system_settings` menggunakan `Illuminate\Support\Facades\Crypt` berbasis `APP_KEY`:

- **Skenario A (Fresh Production DB):** Generate satu `APP_KEY` baru menggunakan `php artisan key:generate`, lalu masukkan seluruh API key/token melalui halaman **Pengaturan WA (`super_admin`)**.
- **Skenario B (Migrasi DB Existing):** **WAJIB salin `APP_KEY` yang sama persis** dari `.env` asal ke `.env` cPanel (atau bersihkan baris rahasia di `system_settings` lalu simpan ulang lewat UI Settings bila mengganti `APP_KEY`).
- **Akibat jika `APP_KEY` berubah:** Nilai `enc::` di `system_settings` akan gagal didekripsi (`DecryptException`), sementara `SystemSetting::getSecret()` akan menganggap key kosong/fallback ke `.env`.
- **Peringatan Keamanan:** JANGAN pernah mengunggah `.env` maupun `APP_KEY` ke GitHub atau ZIP rilis.
