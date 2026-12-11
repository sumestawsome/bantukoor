# Performance Audit & Optimization Report — BantuKoor

Dokumen ini merangkum investigasi akar penyebab lambatnya loading serta hasil benchmark **sebelum vs sesudah optimasi** pada aplikasi BantuKoor (Laravel REST API + Vite React).

## 1. Akar Masalah yang Ditemukan (Profiling Aktual)

1. **SystemSettings 22-Query Per Request:**
   - `SystemSetting::get()` melakukan query DB satu per satu setiap kali `WhatsappGatewayService::getConfig()` dipanggil.
   - Endpoint `GET /api/settings/whatsapp` mengeksekusi **23 query SQL** per request sebelum optimasi.
2. **Payload Referensi Raksasa (`files` JSON Blob):**
   - `ReferenceController::index()` mengambil kolom `files` yang berisi lampiran base64/data besar (`files=275.520 bytes` pada 1 record) sehingga ukuran payload `GET /api/references` mencapai **265.770 bytes**.
3. **Mutasi Pada Endpoint Baca & Eager Load Berlebihan:**
   - `EventController::show()` menjalankan `recalculateProgress()` (2 query `COUNT(*)` + 1 `UPDATE`) pada request `GET`.
   - `SettingController::logs()` memuat relasi penuh `event`, `division`, dan `task` (**49.964 bytes**).
4. **Synchronous Outbound WhatsApp & Health Check Isolation:**
   - Notifikasi teks WhatsApp saat mutasi task dipanggil sinkron dengan timeout panjang (hingga 25 detik) sehingga UI terasa lambat ketika gateway bermasalah.
   - Solusi: notifikasi web dikirim via `dispatch(...)->afterResponse()` dengan `connectTimeout(3)->timeout(8)`, dan health check AI dijalankan terpisah via scheduler / aksi eksplisit `super_admin` (tidak pernah dijalankan otomatis pada `GET` dashboard/settings).
5. **Frontend Duplicate Fetches, Waterfall, & Monolithic Bundle:**
   - Navigasi antarhalaman memicu fetch ulang `/events`, `/divisions`, `/members`, serta duplikasi mount React StrictMode.
   - `DashboardPage` memicu request tambahan ke `/events/1` saat `designSystem` bernilai `null`.
   - `App.jsx` mengimpor seluruh halaman secara eager sehingga bundle utama mencapai **737.76 kB** (`204.89 kB` gzip).
   - Saat QA browser, `SettingsPage.jsx` masih memanggil `api.get('/settings/whatsapp')` dan `api.get('/whatsapp-logs')` langsung (4 XHR paralel pada StrictMode); diperbarui menjadi `cachedGet(..., { ttlMs: 10000 })` agar terdeduplikasi menjadi 2 XHR.
6. **Karakteristik Lingkungan Lokal Windows (`php artisan serve`):**
   - `php artisan serve` berjalan single-threaded di Windows (tanpa `pcntl` workers) dengan `opcache.enable_cli` nonaktif.
   - Saat Chromium membuka koneksi paralel/keep-alive ke `127.0.0.1:8000`, request CLI server terantre hingga soket browser selesai (teramati via `curl`: request #1 di belakang soket Chromium `8438 ms`, request #2 tepat setelahnya `291.9 ms`). Multi-worker Apache/Nginx di Laragon atau PHP-FPM + OPcache di cPanel menghilangkan antrean soket tersebut.

## 2. Optimasi yang Diterapkan

- **Backend:**
  - `backend/app/Models/SystemSetting.php`: cache map penuh (`Cache::rememberForever('bantukoor:system_settings_map')`) + cache in-request + enkripsi at-rest `Crypt::encryptString` (`enc::`) dan auto-invalidasi.
  - `backend/database/migrations/2026_12_11_000001_add_performance_indexes.php`: indeks komposit `tasks_active_event_status_idx`, `tasks_active_deadline_idx`, `task_status_logs_task_id_id_idx`, `whatsapp_logs_antispam_idx`.
  - `backend/app/Http/Controllers/Api/ReferenceController.php`: proyeksi ringkas daftar referensi + `COALESCE(JSON_LENGTH(files), 0) as files_count` + cache `bantukoor:references_filters` (TTL 300s) terinvalidasi saat mutasi.
  - `backend/app/Http/Controllers/Api/EventController.php`: hitung progres langsung dari relasi `$event->tasks` yang sudah dimuat pada `show()`.
  - `backend/app/Http/Controllers/Api/SettingController.php`: proyeksi kolom minimal `event:id,name`, `division:id,name`, `task:id,name` pada `logs()`.
  - `backend/app/Services/WhatsappGatewayService.php` & `TaskController.php`: isolasi timeout (`connectTimeout(3)`, `timeout(8)`) + `dispatch(...)->afterResponse()`.
- **Frontend:**
  - `frontend/src/lib/queryCache.js`: request deduplication + TTL response cache scoped ke sesi login; dibersihkan otomatis saat `login`, `logout`, `401`, dan mutasi `POST`/`PUT`/`PATCH`/`DELETE`.
  - `frontend/src/App.jsx`: code splitting berbasis `React.lazy()` + `Suspense` per halaman.
  - `frontend/src/pages/*` & `ReferenceDetailModal.jsx`: `cachedGet` pada Dashboard, Tasks, Events, Members, References, Calendar, Settings; lazy-load lampiran besar `files` pada modal referensi hanya saat dibuka.

## 3. Benchmark Sebelum vs Sesudah (Lokal `127.0.0.1:8000`)

| Endpoint / Metrik | Sebelum Optimasi | Sesudah Optimasi | Dampak |
|---|---|---|---|
| `GET /api/settings/whatsapp` (cold) | 3.982,2 ms | 378,7 ms | -90,5% waktu |
| `GET /api/settings/whatsapp` (warm) | 211,0 ms | 196,2 ms | Stabil ~196 ms |
| `GET /api/settings/whatsapp` (SQL queries) | 23 queries (5,28 ms) | 1 query (0,70 ms) | -95,7% query |
| `GET /api/references` (payload) | 265.770 bytes | 11.048 bytes | -95,8% ukuran |
| `GET /api/references` (warm / queries) | 233,9 ms / 4 queries | 198,6 ms / 2 queries | -50% query |
| `GET /api/whatsapp-logs` (payload) | 49.964 bytes | 24.837 bytes | -50,3% ukuran |
| `GET /api/events/1` (SQL queries) | 16 queries | 13 queries | -3 query write/count |
| `GET /api/auth/me` (cold / warm) | 2.802,2 ms / 211,9 ms | 2.177,5 ms / 197,3 ms | Session snapshot optimistik di UI |
| `GET /api/tasks?include_recent_logs=1` (warm) | 238,6 ms | 208,9 ms (25.002 bytes) | Lebih ringkas & cepat |
| Vite Production Bundle (`dist/assets`) | 737,76 kB monolitik (204,89 kB gzip) | Main `450,06 kB` (138,49 kB gzip) + lazy per halaman | -39,0% initial JS |

> Catatan kejujuran benchmark: pada Windows PHP CLI tanpa OPcache (`php artisan serve`), baseline minimum 1 request Laravel berkisar ~190–220 ms karena overhead parsing PHP CLI per request. Pada shared hosting cPanel (PHP-FPM + OPcache aktif) atau Laragon Nginx/Apache, TTFB backend jauh lebih rendah tanpa antrean soket browser.
