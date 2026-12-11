# Panduan Cron Job & Green-API Webhook (Produksi)

## 1. Scheduler Laravel & Cron Job cPanel

Hasil verifikasi `php artisan schedule:list` pada BantuKoor memiliki **2 jadwal independen** (zona waktu `Asia/Makassar` dengan `withoutOverlapping()`):
1. `0 4 * * * php artisan bantukoor:send-reminders` $\rightarrow$ Pengingat harian **pukul 12:00 WITA** (Silent Skip bila tidak ada tugas mendesak/SLA/digest).
2. `*/15 * * * * php artisan ai:health-check` $\rightarrow$ Pemeriksaan kesehatan Gemini & Groq tiap **15 menit** (tidak mengirim pesan WA dan tidak memotong kuota user).

### Menemukan Path PHP CLI Aktual di Rumahweb cPanel

Jangan menebak path PHP server. Di menu **Terminal** cPanel, jalankan:
```bash
which php
/usr/local/bin/ea-php83 -v
ls -la /usr/local/bin/*php*
```
Pilih binary PHP CLI yang versinya **PHP 8.3** dan cocok dengan ekstensi web (`pdo_mysql`, `zip`, `curl`, `openssl`, `mbstring`).

### Memasang Cron Job di cPanel

1. Buka cPanel $\rightarrow$ **Cron Jobs**.
2. Di **Add New Cron Job**, pilih **Common Settings: Once Per Minute (`* * * * *`)** (atau setiap 5–15 menit jika dibatasi oleh paket hosting; namun `* * * * *` dibutuhkan agar `dailyAt('12:00')` tepat waktu).
3. Isi **Command**:
   ```bash
   /PATH/TO/PHP /home/CPANEL_USERNAME/bantukoor-backend/artisan schedule:run >> /dev/null 2>&1
   ```
   Ganti `/PATH/TO/PHP` dengan path PHP 8.3 hasil `which` (misal `/usr/local/bin/ea-php83` jika tersedia di server Anda) dan ganti `CPANEL_USERNAME`.
4. Klik **Add New Cron Job**.

---

## 2. Konfigurasi Webhook Bot 2-Arah Green-API

- **Endpoint Aktual:** `https://api-bantukoor.sumestawsome.xyz/api/webhooks/whatsapp/green-api`
- **HTTP Method:** `POST`
- **Mekanisme Autentikasi:** Query string `?secret=<WA_WEBHOOK_SECRET>` atau header `X-Webhook-Secret: <WA_WEBHOOK_SECRET>` (atau `Authorization: Bearer <WA_WEBHOOK_SECRET>`). Perbandingan menggunakan `hash_equals` (constant-time). Jika secret kosong di mode `production`, endpoint mengembalikan HTTP `503`.
- **Proteksi Bawaan:** Rate limit `throttle:120,1`, validasi `typeWebhook=incomingMessageReceived`, anti-echo & anti-looping, deduplikasi `idMessage` (Cache 10 menit), **Group-Only (`@g.us`)**, **Strict Allowlist**, dan penolakan identitas ambigu / quoted multi-`#ID`.

### Pengaturan di Dashboard Green-API

1. Login ke Console **Green-API** $\rightarrow$ pilih instance aktif $\rightarrow$ buka **Settings** (Notifications):
   - **Incoming Webhook URL:** `https://api-bantukoor.sumestawsome.xyz/api/webhooks/whatsapp/green-api?secret=<WA_WEBHOOK_SECRET_ANDA>`
   - **Receive webhooks on incoming messages and files (`incomingWebhook`):** `Yes`
   - **Receive notifications on outgoing messages:** `No` (atau tetap aman berkat anti-echo `sender !== instanceData.wid`).
2. **Jangan aktifkan webhook produksi sebelum:** `.env` produksi mengisi `WA_WEBHOOK_SECRET` unik minimal 32 karakter dan mode uji coba `WA_SANDBOX_GROUP_ID` (`120363432766465224@g.us`) sudah terverifikasi.

## Troubleshooting & Rollback

- **Cron tidak mengirim reminder:** Periksa `bantukoor-backend/storage/logs/laravel-*.log`, pastikan token `CRON_SECRET_TOKEN` (bila pakai pemicu HTTP eksternal `cron-job.org`) cocok dan cek apakah `skipped: true` (Silent Skip normal saat 0 tugas mendesak).
- **Bot membalas 401/503:** Cocokkan ulang `WA_WEBHOOK_SECRET` di `.env` cPanel (lalu jalankan `php artisan config:cache`) dengan URL Webhook di Green-API.
- **Rollback Darurat Bot:** Kosongkan/nonaktifkan *Incoming Webhook URL* di dashboard Green-API atau ubah `WA_STRICT_ALLOWLIST_ENABLED=true` ke grup sandbox `120363432766465224@g.us`.
