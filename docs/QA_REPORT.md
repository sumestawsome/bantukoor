# QA & Verification Report — BantuKoor

Tanggal Pembaruan Terakhir: 12 Desember 2026 (WITA / Asia/Makassar)  
Lingkungan Uji: Windows + Laragon MySQL (`3306`) + Laravel (`http://127.0.0.1:8000`) + Vite React (`http://127.0.0.1:5173`)

---

## 1. Full Laravel PHPUnit Suite (Pasca-Perbaikan Terakhir)

- **Perintah:** `Set-Location backend; ./vendor/bin/phpunit` (seluruh suite, SQLite `:memory:` terisolasi)
- **Hasil:** **PASS — 17 tests, 116 assertions, 0 failures, 0 errors, 0 skipped** (durasi `41.34 s`).
  - `Unit/ExampleTest`: `PASS`
  - `Feature/AiParseAndArchiveTest`: `3/3 PASS` (diperbaiki agar kompatibel SQLite `:memory:`, terisolasi dari kredensial Firebase lokal dan API eksternal live)
  - `Feature/BantukoorPhaseNextTest`: `13/13 PASS` (mencakup 16 kasus matriks AI Dual Provider, keamanan webhook & identity/quoted-ID hardening, kalender WITA, multi-factor risk engine, export CSV/XLSX & formula defense, pembatasan secret non-super_admin, serta E2E lifecycle workflow lengkap).

---

## 2. Live AI Provider Health & WhatsApp Bot Checks

| Pengecekan | Hasil Teramati | Status |
|---|---|---|
| `php artisan ai:health-check --force` | Preferred: `GEMINI`, Active: `GEMINI` (`gemini-3.5-flash-lite` `READY`, `3.471 ms`), Fallback: `GROQ` (`openai/gpt-oss-120b` `READY`, `885 ms`) | PASS |
| UI `Test Connection` Gemini (`SettingsPage`) | HTTP `200`, `READY`, latensi `4.895 ms` (`gemini-3.5-flash-lite`) | PASS |
| UI `Test Connection` Groq (`SettingsPage`) | HTTP `200`, `READY`, latensi `931 ms` (`openai/gpt-oss-120b`) | PASS |
| UI `Check All Providers` (`SettingsPage`) | HTTP `200`, `preferred=gemini`, `active=gemini`, `fallback=groq` | PASS |
| Bot Simulator 14 command + 3 mode AI (`dry_run=true`, `send_to_whatsapp=false`) | `17/17` HTTP `200`; DB Task `#28` (`status`, `checklists`, `uploads`, `logs`, `wa_logs`) tetap 100% tidak berubah | PASS |

---

## 3. Browser UI QA (Playwright Chromium) & Reliabilitas Notifikasi

- Seluruh pengujian browser fungsional (`Login`, `PublicWorkspace`, `Dashboard + Risk Engine`, `Calendar`, `Job Desk`, `References`, `Settings AI`, dan `Export CSV/XLSX` dengan inspeksi XML `ZipArchive` + `SimpleXML`) tercatat **PASS** tanpa console error (`0` error, `0` warning).
- Seluruh 6 halaman pada 6 ukuran viewport (`1920x1080` hingga `360x800`) berstatus `overflow: false` pasca-perbaikan mobile overflow di `SettingsPage.jsx` & `TaskWorkspacePage.jsx`.
- **Reliabilitas `dispatch(...)->afterResponse()`:** Pada PHP-FPM / LiteSpeed cPanel, response HTTP dikirim ke klien lebih dulu sebelum HTTP Green-API (`connectTimeout(3)->timeout(8)`), seluruh percobaan pengiriman/error dicatat ke `whatsapp_logs`; pada Windows CLI `php artisan serve` tidak tersedia `fastcgi_finish_request()`.

---

## 4. Verifikasi Build, Lint, Route & Scheduler

- **PHP Syntax Lint (`php -l`):** `PASS` (`ALL_PHP_LINT_PASSED`)
- **API Routes (`php artisan route:list --path=api`):** `PASS` (`79` routes aktif terdaftar)
- **Scheduler (`php artisan schedule:list`):** `PASS` (`0 4 * * * php artisan bantukoor:send-reminders` & `*/15 * * * * php artisan ai:health-check`)
- **Frontend ESLint (`npm --prefix frontend run lint`):** **PASS** (`0` error, `0` warning)
- **Frontend Production Build (`npm --prefix frontend run build`):** **PASS** (`2208 modules transformed`, `dist/assets/index-BeKtWeRC.js 447.67 kB` / `137.92 kB` gzip, `0` error, `0` warning)
